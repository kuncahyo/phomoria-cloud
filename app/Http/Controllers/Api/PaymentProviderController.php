<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentAccount;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentProviderController extends Controller
{
    public function show(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => [
                'provider' => $request->user()->payment_provider ?: 'midtrans',
            ],
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(['midtrans', 'doku'])],
        ]);

        if ($data['provider'] === 'doku') {
            $hasActiveDoku = PaymentAccount::query()
                ->where('user_id', $request->user()->id)
                ->where('provider', 'doku')
                ->where('environment', 'production')
                ->where('is_active', true)
                ->whereNotNull('client_id')
                ->where('client_id', '!=', '')
                ->whereNotNull('client_secret')
                ->where('client_secret', '!=', '')
                ->whereNotNull('merchant_private_key')
                ->where('merchant_private_key', '!=', '')
                ->whereNotNull('merchant_id')
                ->where('merchant_id', '!=', '')
                ->whereNotNull('terminal_id')
                ->where('terminal_id', '!=', '')
                ->whereNotNull('postal_code')
                ->where('postal_code', '!=', '')
                ->exists();

            if (!$hasActiveDoku) {
                return response()->json([
                    'success' => false,
                    'message' => 'Konfigurasi DOKU SNAP QRIS belum lengkap. Lengkapi Client ID, Client Secret, Merchant Private Key, Merchant ID, Terminal ID, dan Postal Code terlebih dahulu.',
                ], 422);
            }
        }

        $user = $request->user();
        $user->payment_provider = $data['provider'];
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Provider pembayaran akun berhasil diperbarui.',
            'data' => [
                'provider' => $user->payment_provider,
            ],
        ]);
    }
}
