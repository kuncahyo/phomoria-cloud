<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentAccount;
use App\Models\PaymentTransaction;
use App\Services\DokuSnapService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class DokuPaymentController extends Controller
{
    private function account(Request $request, string $environment): ?PaymentAccount
    {
        return PaymentAccount::query()
            ->where('user_id', $request->user()->id)
            ->where('provider', 'doku')
            ->where('environment', $environment)
            ->first();
    }

    public function index(Request $request)
    {
        $environment = old('environment', $request->query('environment', 'sandbox'));
        if (!in_array($environment, ['sandbox', 'production'], true)) {
            $environment = 'sandbox';
        }

        return view('admin.doku.index', [
            'environment' => $environment,
            'account' => $this->account($request, $environment),
            'devices' => $request->user()->devices()->orderBy('computer_name')->get(),
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'environment' => ['required', 'in:sandbox,production'],
            'client_id' => ['required', 'string', 'max:128'],
            'client_secret' => ['nullable', 'string', 'max:5000'],
            'merchant_id' => ['required', 'string', 'max:64'],
            'terminal_id' => ['required', 'string', 'max:16'],
            'postal_code' => ['required', 'string', 'max:16'],
        ]);

        $account = $this->account($request, $data['environment'])
            ?? new PaymentAccount(['user_id' => $request->user()->id, 'provider' => 'doku']);

        $secret = trim((string) ($data['client_secret'] ?? ''));
        unset($data['client_secret']);

        if (!$account->exists && $secret === '') {
            return back()->withErrors([
                'client_secret' => 'Active Secret Key wajib diisi untuk konfigurasi pertama.',
            ])->withInput($request->except(['client_secret']));
        }

        if (!$account->exists || $secret !== '') {
            $account->client_secret = $secret;
        }

        $account->fill($data);
        $account->channel_id = 'H2H';
        $account->is_active = true;
        $account->currency = 'IDR';

        // Create the merchant RSA key pair on the server. Keep the private key
        // encrypted in the database and expose only the public key for DOKU registration.
        if (!$account->merchant_private_key || !$account->merchant_public_key) {
            $privateKey = $account->merchant_private_key
                ? openssl_pkey_get_private($account->merchant_private_key)
                : false;

            if ($privateKey === false) {
                $privateKey = openssl_pkey_new([
                    'private_key_type' => OPENSSL_KEYTYPE_RSA,
                    'private_key_bits' => 2048,
                ]);

                if ($privateKey === false || !openssl_pkey_export($privateKey, $privatePem)) {
                    throw new \RuntimeException('Gagal membuat Merchant RSA Private Key untuk DOKU SNAP.');
                }

                $account->merchant_private_key = $privatePem;
            }

            $keyDetails = openssl_pkey_get_details($privateKey);
            if (!$keyDetails || empty($keyDetails['key'])) {
                throw new \RuntimeException('Gagal mengambil Merchant RSA Public Key.');
            }
            $account->merchant_public_key = $keyDetails['key'];
        }

        $account->save();

        return redirect()->route('admin.doku.index', ['environment' => $account->environment])
            ->with('success', 'Konfigurasi DOKU SNAP QRIS tersimpan. Secret dan private key dienkripsi dan tidak ditampilkan kembali.');
    }

    public function testGenerate(Request $request)
    {
        $data = $request->validate([
            'device_id' => ['required', 'integer'],
            'environment' => ['required', 'in:sandbox,production'],
        ]);
        $device = $request->user()->devices()->whereKey($data['device_id'])->firstOrFail();
        if (!$device->session_price || $device->session_price < 1) {
            return back()->withErrors(['device_id' => 'Harga sesi perangkat belum ditentukan.'])->withInput(['environment' => $data['environment']]);
        }

        $account = $this->account($request, $data['environment']);
        if (!$account || !$account->is_active
            || !$account->client_secret || !$account->merchant_private_key
            || !$account->merchant_id || !$account->terminal_id || !$account->postal_code) {
            return back()->withErrors(['device_id' => 'Konfigurasi DOKU SNAP QRIS untuk environment '.strtoupper($data['environment']).' belum lengkap.'])->withInput(['environment' => $data['environment']]);
        }

        $invoice = 'PHOTEST' . now()->format('ymdHis') . strtoupper(Str::random(6));
        $transaction = PaymentTransaction::create([
            'user_id' => $request->user()->id,
            'device_id' => $device->id,
            'payment_account_id' => $account->id,
            'client_session_id' => (string) Str::uuid(),
            'merchant_reference' => $invoice,
            'amount' => (int) $device->session_price,
            'currency' => 'IDR',
            'description' => 'Phomoria DOKU SNAP QRIS Test',
            'status' => 'CREATING',
            'expires_at' => now()->addMinutes(15),
        ]);

        try {
            $result = app(DokuSnapService::class, ['account' => $account])
                ->generate($invoice, (int) $transaction->amount);

            DB::transaction(function () use ($transaction, $result) {
                $tx = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
                $tx->status = 'PENDING';
                $tx->qr_content = $result['qrContent'];
                $tx->provider_reference = $result['referenceNo'];
                $tx->provider_response = $result;
                $validity = data_get($result, 'additionalInfo.validityPeriod');
                if ($validity) {
                    try { $tx->expires_at = \Carbon\Carbon::parse($validity)->utc(); }
                    catch (Throwable) { /* Keep local expiry. */ }
                }
                $tx->save();
                $tx->events()->create(['source' => 'doku_snap_qris_test', 'status' => 'PENDING', 'metadata' => $result]);
            });

            return redirect()->route('admin.doku.test', $transaction->public_id);
        } catch (Throwable $e) {
            report($e);
            $transaction->update(['status' => 'CREATION_UNKNOWN']);
            return back()->withErrors([
                'device_id' => 'DOKU SNAP tidak mengonfirmasi pembuatan QRIS. Periksa log dan status DOKU sebelum mencoba ulang.',
            ])->withInput(['environment' => $data['environment']]);
        }
    }

    public function showTest(Request $request, string $publicId)
    {
        $transaction = PaymentTransaction::query()
            ->where('public_id', $publicId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
        return view('admin.doku.test', compact('transaction'));
    }

    public function status(Request $request, string $publicId)
    {
        $transaction = PaymentTransaction::query()
            ->where('public_id', $publicId)
            ->where('user_id', $request->user()->id)
            ->with('paymentAccount')
            ->firstOrFail();

        if ($transaction->status === 'PENDING' && $transaction->provider_reference
            && $transaction->created_at->lte(now()->subSeconds(10))) {
            try {
                $result = app(DokuSnapService::class, ['account' => $transaction->paymentAccount])
                    ->query($transaction->provider_reference, $transaction->merchant_reference);
                $providerStatus = DokuSnapService::statusFromQuery($result);
                $reportedAmount = data_get($result, 'amount.value');
                $reportedCurrency = data_get($result, 'amount.currency');
                if ($providerStatus === 'PAID'
                    && ($reportedAmount === null
                        || (int) round((float) $reportedAmount) !== (int) $transaction->amount
                        || strtoupper((string) $reportedCurrency) !== (string) $transaction->currency)) {
                    throw new \RuntimeException('Nominal pada status DOKU tidak cocok dengan transaksi.');
                }

                DB::transaction(function () use ($transaction, $result, $providerStatus) {
                    $tx = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
                    if ($tx->status === 'PENDING') {
                        $tx->status = $providerStatus;
                        if ($providerStatus === 'PAID') $tx->paid_at = now();
                        if ($providerStatus === 'CANCELLED') $tx->cancelled_at = now();
                        $tx->provider_response = $result;
                        $tx->save();
                        $tx->events()->create([
                            'source' => 'doku_snap_qris_query',
                            'status' => $providerStatus,
                            'metadata' => $result,
                        ]);
                    }
                });
            } catch (Throwable $e) {
                report($e);
            }
        }

        $transaction->refresh();
        return response()->json([
            'status' => $transaction->status,
            'paid_at' => $transaction->paid_at?->toIso8601String(),
        ]);
    }
}
