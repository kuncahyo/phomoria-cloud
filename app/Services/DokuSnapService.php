<?php

namespace App\Services;

use App\Models\PaymentAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DokuSnapService
{
    private const TOKEN_PATH = '/authorization/v1/access-token/b2b';
    private const QR_GENERATE_PATH = '/snap-adapter/b2b/v1.0/qr/qr-mpm-generate';
    private const QR_QUERY_PATH = '/snap-adapter/b2b/v1.0/qr/qr-mpm-query';
    private const QR_EXPIRE_PATH = '/snap-adapter/b2b/v1.0/qr/qr-expire';

    public function __construct(private PaymentAccount $account) {}

    private function baseUrl(): string
    {
        return $this->account->environment === 'production'
            ? 'https://api.doku.com'
            : 'https://api-sandbox.doku.com';
    }

    private function timestampUtc(): string
    {
        return now('UTC')->format('Y-m-d\TH:i:s\Z');
    }

    private function timestampLocal(): string
    {
        return now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
    }

    private function signToken(string $timestamp): string
    {
        $privateKeyPem = $this->account->merchant_private_key;
        if (!$privateKeyPem) {
            throw new RuntimeException('Merchant Private Key SNAP belum dikonfigurasi.');
        }

        // Accept both multiline PEM and PEM text pasted with literal \\n.
        $privateKeyPem = str_replace('\\n', "\n", trim($privateKeyPem));
        $privateKey = openssl_pkey_get_private($privateKeyPem);
        if ($privateKey === false) {
            throw new RuntimeException('Merchant Private Key tidak dapat dibaca. Pastikan format PEM PKCS#8/PKCS#1 benar.');
        }

        $stringToSign = $this->account->client_id . '|' . $timestamp;
        if (!openssl_sign($stringToSign, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Gagal membuat RSA-SHA256 signature DOKU.');
        }
        return base64_encode($signature);
    }

    private function token(): string
    {
        $cacheKey = 'doku_snap_b2b_token_' . $this->account->id . '_' . $this->account->environment . '_' . sha1((string) $this->account->client_id);
        return Cache::remember($cacheKey, now()->addSeconds(840), function (): string {
            $timestamp = $this->timestampUtc();
            $response = Http::timeout(20)->acceptJson()->withHeaders([
                'X-CLIENT-KEY' => $this->account->client_id,
                'X-TIMESTAMP' => $timestamp,
                'X-SIGNATURE' => $this->signToken($timestamp),
                'Content-Type' => 'application/json',
            ])->post($this->baseUrl() . self::TOKEN_PATH, ['grantType' => 'client_credentials']);

            if (!$response->successful() || !$response->json('accessToken')) {
                throw new RuntimeException(
                    'DOKU B2B token gagal: HTTP ' . $response->status() . ' '
                    . ($response->json('responseMessage') ?? $response->body())
                );
            }
            return (string) $response->json('accessToken');
        });
    }

    private function externalId(): string
    {
        return now('Asia/Jakarta')->format('YmdHis')
            . str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
    }

    private function signedRequest(string $method, string $path, array $body): array
    {
        if (!$this->account->client_id || !$this->account->client_secret) {
            throw new RuntimeException('DOKU Client ID dan Client Secret belum dikonfigurasi.');
        }

        $token = $this->token();
        $timestamp = $this->timestampLocal();
        $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('Gagal membuat request JSON DOKU.');
        }

        $bodyHash = strtolower(hash('sha256', $json));
        $stringToSign = strtoupper($method) . ':' . $path . ':' . $token . ':' . $bodyHash . ':' . $timestamp;
        $signature = base64_encode(hash_hmac('sha512', $stringToSign, $this->account->client_secret, true));

        $response = Http::timeout(30)->acceptJson()->withHeaders([
            'X-PARTNER-ID' => $this->account->client_id,
            'X-EXTERNAL-ID' => $this->externalId(),
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => $signature,
            'Authorization' => 'Bearer ' . $token,
            'CHANNEL-ID' => $this->account->channel_id ?: 'H2H',
            'Content-Type' => 'application/json',
        ])->withBody($json, 'application/json')->send($method, $this->baseUrl() . $path);

        $result = $response->json() ?? [];
        if (!$response->successful()) {
            throw new RuntimeException(
                'DOKU SNAP API gagal: HTTP ' . $response->status() . ' '
                . ($result['responseMessage'] ?? $response->body())
            );
        }

        $responseCode = (string) ($result['responseCode'] ?? '');
        if ($responseCode !== '' && !str_starts_with($responseCode, '200')) {
            throw new RuntimeException('DOKU SNAP menolak request (' . $responseCode . '): '
                . ($result['responseMessage'] ?? 'Tidak ada keterangan.'));
        }
        return $result;
    }

    public function generate(string $partnerReferenceNo, int $amount, int $validMinutes = 15): array
    {
        if (!$this->account->merchant_id || !$this->account->terminal_id || !$this->account->postal_code) {
            throw new RuntimeException('Merchant ID, Terminal ID, dan Postal Code SNAP wajib dikonfigurasi.');
        }
        if ($amount < 1) {
            throw new RuntimeException('Nominal pembayaran harus lebih dari nol.');
        }

        $validity = now('Asia/Jakarta')->addMinutes($validMinutes)->format('Y-m-d\TH:i:sP');
        $result = $this->signedRequest('POST', self::QR_GENERATE_PATH, [
            'partnerReferenceNo' => $partnerReferenceNo,
            'amount' => [
                'value' => number_format($amount, 2, '.', ''),
                'currency' => $this->account->currency ?: 'IDR',
            ],
            'merchantId' => $this->account->merchant_id,
            'terminalId' => $this->account->terminal_id,
            'validityPeriod' => $validity,
            'additionalInfo' => [
                'postalCode' => $this->account->postal_code,
                'feeType' => '1',
            ],
        ]);

        if (empty($result['qrContent']) || empty($result['referenceNo'])) {
            throw new RuntimeException('Respons DOKU SNAP tidak berisi qrContent atau referenceNo.');
        }
        return $result;
    }

    public function query(string $referenceNo, string $partnerReferenceNo): array
    {
        return $this->signedRequest('POST', self::QR_QUERY_PATH, [
            'originalReferenceNo' => $referenceNo,
            'originalPartnerReferenceNo' => $partnerReferenceNo,
            'merchantId' => $this->account->merchant_id,
            'serviceCode' => '47',
        ]);
    }

    public function expire(string $referenceNo, string $partnerReferenceNo): array
    {
        return $this->signedRequest('POST', self::QR_EXPIRE_PATH, [
            'partnerReferenceNo' => $partnerReferenceNo,
            'referenceNo' => $referenceNo,
            'merchantId' => $this->account->merchant_id,
            'reason' => 'Phomoria payment cancelled',
        ]);
    }

    public static function statusFromQuery(array $result): string
    {
        return match ((string) ($result['latestTransactionStatus'] ?? '')) {
            '00' => 'PAID',
            '05' => 'CANCELLED',
            '06' => 'FAILED',
            '01', '02', '03' => 'PENDING',
            default => 'PENDING',
        };
    }
}
