<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentAccount;
use App\Models\PaymentTransaction;
use App\Services\DokuSnapService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;
use Throwable;

class PaymentController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'device_uuid' => ['required', 'string', 'max:100'],
            'client_session_id' => ['required', 'uuid'],
        ]);

        $user = $request->user();
        if (($user->payment_provider ?: 'midtrans') !== 'doku') {
            return response()->json(['success' => false, 'message' => 'Provider pembayaran akun saat ini bukan DOKU.'], 409);
        }

        $device = $user->devices()->where('device_uuid', $data['device_uuid'])->first();
        if (!$device) return response()->json(['success' => false, 'message' => 'Device tidak ditemukan.'], 404);
        if ($device->status !== 'ACTIVE') return response()->json(['success' => false, 'message' => 'Device tidak aktif.'], 422);
        if (!$device->session_price || $device->session_price < 1) {
            return response()->json(['success' => false, 'message' => 'Harga sesi perangkat belum dikonfigurasi.'], 422);
        }

        $existing = PaymentTransaction::query()
            ->where('user_id', $user->id)
            ->where('device_id', $device->id)
            ->where('client_session_id', $data['client_session_id'])
            ->latest('id')->first();

        if ($existing) {
            if (in_array($existing->status, ['PENDING', 'PAID', 'CREATING', 'CREATION_UNKNOWN'], true)) {
                return $this->present($existing);
            }
            return response()->json([
                'success' => false,
                'message' => 'Sesi ini sudah memiliki transaksi dengan status ' . $existing->status . '. Mulai sesi foto baru untuk membuat transaksi baru.',
                'transaction_id' => $existing->public_id,
            ], 409);
        }

        $account = PaymentAccount::query()
            ->where('user_id', $user->id)
            ->where('provider', 'doku')
            ->where('environment', 'production')
            ->where('is_active', true)->first();

        if (!$account || !$account->client_id || !$account->client_secret
            || !$account->merchant_private_key || !$account->merchant_id
            || !$account->terminal_id || !$account->postal_code) {
            return response()->json([
                'success' => false,
                'message' => 'Konfigurasi DOKU SNAP QRIS belum lengkap. Periksa Client ID, Client Secret, Merchant Private Key, Merchant ID, Terminal ID, dan Postal Code.',
            ], 422);
        }

        $invoice = 'PHO' . now()->format('ymdHis') . strtoupper(Str::random(8));
        try {
            $transaction = PaymentTransaction::create([
                'user_id' => $user->id,
                'device_id' => $device->id,
                'payment_account_id' => $account->id,
                'client_session_id' => $data['client_session_id'],
                'merchant_reference' => $invoice,
                'amount' => (int) $device->session_price,
                'currency' => 'IDR',
                'description' => 'Phomoria Photo Session',
                'status' => 'CREATING',
                'expires_at' => now()->addSeconds(600),
            ]);
        } catch (QueryException $e) {
            $raced = PaymentTransaction::query()
                ->where('user_id', $user->id)
                ->where('device_id', $device->id)
                ->where('client_session_id', $data['client_session_id'])->first();
            if ($raced) return $this->present($raced);
            throw $e;
        }

        try {
            $result = app(DokuSnapService::class, ['account' => $account])
                ->generate($invoice, (int) $transaction->amount, 10);

            DB::transaction(function () use ($transaction, $result) {
                $tx = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
                $tx->status = 'PENDING';
                $tx->qr_content = $result['qrContent'];
                $tx->provider_reference = $result['referenceNo'];
                $tx->provider_response = $result;

                $validity = data_get($result, 'additionalInfo.validityPeriod');
                if ($validity) {
                    try { $tx->expires_at = \Carbon\Carbon::parse($validity)->utc(); }
                    catch (Throwable) { /* Keep locally calculated expiry. */ }
                }

                $tx->save();
                $tx->events()->create([
                    'source' => 'doku_snap_qris_generate',
                    'status' => 'PENDING',
                    'metadata' => $result,
                ]);
            });

            return $this->present($transaction->fresh(), 201);
        } catch (Throwable $e) {
            report($e);
            // A timeout can happen after DOKU generated a QR. Never create a second QR blindly.
            $transaction->update(['status' => 'CREATION_UNKNOWN']);
            return $this->present($transaction->fresh(), 202);
        }
    }

    public function show(Request $request, string $publicId)
    {
        $transaction = PaymentTransaction::query()
            ->where('public_id', $publicId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
        return $this->present($transaction);
    }

    public function refresh(Request $request, string $publicId)
    {
        $transaction = PaymentTransaction::query()
            ->where('public_id', $publicId)
            ->where('user_id', $request->user()->id)
            ->with('paymentAccount')
            ->firstOrFail();

        $recoveringUnknown = $transaction->status === 'CREATION_UNKNOWN' && !$transaction->provider_reference;
        if (!in_array($transaction->status, ['PENDING', 'CREATION_UNKNOWN'], true)
            || $transaction->updated_at->gt(now()->subSeconds(10))) {
            return $this->present($transaction);
        }

        $referenceNo = $transaction->provider_reference ?: $transaction->merchant_reference;
        try {
            // DOKU returns the provider reference in Generate QRIS. If the original
            // create request timed out after DOKU accepted it, the partner reference
            // is also used to reconcile that same transaction instead of generating
            // another QR.
            $result = app(DokuSnapService::class, ['account' => $transaction->paymentAccount])
                ->query($referenceNo, $transaction->merchant_reference);
            $providerStatus = DokuSnapService::statusFromQuery($result);

            if ($providerStatus === 'PAID') {
                $reportedAmount = data_get($result, 'amount.value');
                $reportedCurrency = data_get($result, 'amount.currency');
                if ($reportedAmount === null
                    || (int) round((float) $reportedAmount) !== (int) $transaction->amount
                    || strtoupper((string) $reportedCurrency) !== (string) $transaction->currency) {
                    throw new \RuntimeException('Nominal atau mata uang pada status DOKU tidak cocok dengan transaksi.');
                }
            }

            // If QR creation timed out and DOKU confirms an unpaid QR exists,
            // expire that orphan QR before allowing the user to start a new session.
            if ($recoveringUnknown && $providerStatus === 'PENDING') {
                try {
                    app(DokuSnapService::class, ['account' => $transaction->paymentAccount])
                        ->expire($referenceNo, $transaction->merchant_reference);
                    $providerStatus = 'CANCELLED';
                    $result['recoveryAction'] = 'EXPIRED_UNKNOWN_QR';
                } catch (Throwable $expireError) {
                    report($expireError);
                    // Keep CREATION_UNKNOWN. Never create another QR while the old
                    // provider transaction cannot be conclusively expired.
                }
            }

            DB::transaction(function () use ($transaction, $result, $providerStatus, $referenceNo) {
                $tx = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
                if (in_array($tx->status, ['PENDING', 'CREATION_UNKNOWN'], true)) {
                    $tx->provider_reference = $tx->provider_reference ?: (string) data_get($result, 'originalReferenceNo', $referenceNo);
                    if ($providerStatus !== 'PENDING') {
                        $tx->status = $providerStatus;
                        if ($providerStatus === 'PAID') $tx->paid_at = now();
                        if (in_array($providerStatus, ['CANCELLED', 'FAILED'], true)) $tx->cancelled_at = now();
                    }
                    $tx->provider_response = $result;
                    $tx->save();
                    $tx->events()->create([
                        'source' => 'doku_snap_qris_query',
                        'status' => $tx->status,
                        'metadata' => $result,
                    ]);
                }
            });
        } catch (Throwable $e) {
            report($e);
        }

        return $this->present($transaction->fresh());
    }

    public function cancel(Request $request, string $publicId)
    {
        $transaction = PaymentTransaction::query()
            ->where('public_id', $publicId)
            ->where('user_id', $request->user()->id)
            ->with('paymentAccount')
            ->firstOrFail();

        if ($transaction->status === 'CANCELLED') return $this->present($transaction);
        if ($transaction->status !== 'PENDING' || !$transaction->provider_reference) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak berada pada status yang dapat dibatalkan.',
            ], 409);
        }

        try {
            $result = app(DokuSnapService::class, ['account' => $transaction->paymentAccount])
                ->expire($transaction->provider_reference, $transaction->merchant_reference);

            $cancelled = DB::transaction(function () use ($transaction, $result) {
                $tx = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
                if ($tx->status === 'PENDING') {
                    $tx->status = 'CANCELLED';
                    $tx->cancelled_at = now();
                    $tx->provider_response = $result;
                    $tx->save();
                    $tx->events()->create([
                        'source' => 'doku_snap_qris_expire',
                        'status' => 'CANCELLED',
                        'metadata' => $result,
                    ]);
                }
                return $tx->status === 'CANCELLED';
            });

            if (!$cancelled) {
                return response()->json([
                    'success' => false,
                    'message' => 'Transaksi sudah berubah status dan tidak dapat dipakai untuk voucher. Periksa status pembayaran terlebih dahulu.',
                ], 409);
            }
            return $this->present($transaction->fresh());
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'DOKU belum mengonfirmasi pembatalan QRIS. Voucher tidak dapat melanjutkan sesi agar tidak terjadi dua pembayaran aktif.',
            ], 502);
        }
    }

    private function present(PaymentTransaction $transaction, int $httpStatus = 200)
    {
        return response()->json(['success' => true, 'data' => [
            'transaction_id' => $transaction->public_id,
            'merchant_reference' => $transaction->merchant_reference,
            'provider_reference' => $transaction->provider_reference,
            'amount' => (int) $transaction->amount,
            'currency' => $transaction->currency,
            'status' => $transaction->status,
            'qr_content' => $transaction->qr_content,
            'expires_at' => $transaction->expires_at?->toIso8601String(),
            'paid_at' => $transaction->paid_at?->toIso8601String(),
        ]], $httpStatus);
    }
}
