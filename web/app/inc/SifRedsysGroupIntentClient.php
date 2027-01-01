<?php
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/RedsysExactMoney.php');

final class SifRedsysGroupIntentClient
{
    public function create(int $idPag, string $requestedAmount, string $terminal, ?array $billingConfirmation = null): array
    {
        $requestedAmount = trim(str_replace(',', '.', $requestedAmount));
        if ($idPag < 1
            || !preg_match('/^\d{1,10}\.\d{2}$/D', $requestedAmount)
            || $requestedAmount === '0.00'
        ) {
            throw new RuntimeException('Invalid Redsys group intent input');
        }

        $baseUrl = rtrim((string) getenv('SIF_INTERNAL_API_BASE_URL'), '/');
        $keyId = trim((string) getenv('SIF_INTERNAL_API_KEY_ID'));
        $secret = trim((string) getenv('SIF_INTERNAL_API_SECRET'));
        $path = '/api/redsys/group-intent.php';

        if ($baseUrl === '' || $keyId === '' || $secret === '') {
            throw new RuntimeException('SIF internal API is not configured');
        }
        if (!str_starts_with($baseUrl, 'https://')) {
            $allowLocal = filter_var(
                getenv('SIF_INTERNAL_API_ALLOW_HTTP') ?: '0',
                FILTER_VALIDATE_BOOLEAN
            );
            $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
            if (!$allowLocal
                || !str_starts_with($baseUrl, 'http://')
                || !in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
            ) {
                throw new RuntimeException('SIF internal API must use HTTPS');
            }
        }

        $expectedHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
        if ($expectedHost !== '') {
            $baseHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
            if ($baseHost === '' || !hash_equals($expectedHost, $baseHost)) {
                throw new RuntimeException('SIF internal API host mismatch');
            }
        }

        $request = [
            'idpag' => $idPag,
            'requested_amount' => $requestedAmount,
            'terminal' => $terminal,
        ];
        if ($billingConfirmation !== null) {
            $request['billing_confirmation'] = $billingConfirmation;
        }
        $access=$GLOBALS['prisma_payment_verified_payer']['grouped_payment_access']??null;
        if ($access!==null) $request['payment_access']=$access;
        $body = json_encode($request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new RuntimeException('Could not encode SIF group intent request');
        }

        $timestamp = (string) time();
        $requestId = $this->uuidV4();
        $actorId = 'pay-prisma-cat';
        $roles = 'PAYMENT_CHANNEL';
        $canonical = implode("\n", [
            'POST',
            $path,
            $timestamp,
            strtolower($requestId),
            $actorId,
            $roles,
            hash('sha256', $body),
        ]);
        $signature = hash_hmac('sha256', $canonical, $secret);

        $ch = curl_init($baseUrl . $path);
        if ($ch === false) {
            throw new RuntimeException('Could not initialize SIF group intent request');
        }

        // A partially configured cURL handle must never submit a signed intent.
        if (curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => (getenv('SIF_ENV') === 'production'
                    && $expectedHost === 'pay.prisma.cat'
                    && getenv('SIF_AEAT_ENABLED') === '0' && getenv('SIF_FISCAL_QR_ENABLED') === '0') ? 30 : 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-SIF-Key-Id: ' . $keyId,
                'X-SIF-Timestamp: ' . $timestamp,
                'X-SIF-Request-Id: ' . strtolower($requestId),
                'X-SIF-Actor-Id: ' . $actorId,
                'X-SIF-Actor-Roles: ' . $roles,
                'X-SIF-Signature: ' . $signature,
            ],
        ]) !== true) {
            curl_close($ch);
            throw new RuntimeException('Could not configure SIF group intent request');
        }

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $error !== '') {
            throw new RuntimeException('SIF group intent request failed: ' . $error);
        }

        $response = json_decode($raw, true);
        if ($status < 200
            || $status >= 300
            || !is_array($response)
            || ($response['ok'] ?? false) !== true
            || !is_array($response['intent'] ?? null)
        ) {
            $message = is_array($response)
                ? (string) ($response['error'] ?? 'Unknown SIF error')
                : 'Invalid SIF response';
            throw new RuntimeException('SIF group intent rejected: ' . $message);
        }

        $intent = $response['intent'];
        $dsOrder = $intent['ds_order'] ?? null;
        if (!is_string($dsOrder) || $dsOrder === '') {
            throw new RuntimeException('SIF group intent response is incomplete');
        }
        // Never display a contradictory total or open Redsys with an amount
        // that differs from the confirmed, immutable SIF receipt. The web
        // exact-money helper already enforces canonical decimal cents.
        $cents = [];
        foreach (['expected_amount', 'amount', 'total_amount', 'paid_before', 'pending_before'] as $field) {
            $value = $intent[$field] ?? null;
            if (!is_string($value)) {
                throw new RuntimeException('SIF group intent monetary response is not canonical');
            }
            try {
                $cents[$field] = RedsysExactMoney::cents($value);
            } catch (RuntimeException $error) {
                throw new RuntimeException('SIF group intent monetary response is not canonical', 0, $error);
            }
        }
        if ($cents['amount'] <= 0
            || $cents['expected_amount'] !== $cents['amount']
            || $cents['amount'] !== RedsysExactMoney::cents($requestedAmount)
            || $cents['total_amount'] <= 0
            || $cents['pending_before'] <= 0
            || $cents['amount'] > $cents['pending_before']
            || $cents['total_amount'] !== $cents['paid_before'] + $cents['pending_before']
        ) {
            throw new RuntimeException('SIF group intent amount or balance mismatch');
        }
        $billing = $intent['billing'] ?? null;
        if (!is_array($billing)
            || trim((string) ($billing['name'] ?? '')) === ''
            || trim((string) ($billing['nif'] ?? '')) === ''
        ) {
            throw new RuntimeException('SIF group billing response is incomplete');
        }
        if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', (string) $intent['ds_order'])) {
            throw new RuntimeException('SIF group intent returned invalid DS_ORDER');
        }

        return $intent;
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-'
            . substr($hex, 8, 4) . '-'
            . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-'
            . substr($hex, 20, 12);
    }
}
