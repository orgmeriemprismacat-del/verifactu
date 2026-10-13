<?php

/** Server-only, signed bridge from PAY to the canonical SIF workshop-intent endpoint. */
final class SifRedsysTallerIntentClient
{
    public function create(int $idPag, string $requestedAmount, string $terminal, array $billingConfirmation): array
    {
        $requestedAmount = trim(str_replace(',', '.', $requestedAmount));
        if ($idPag < 1 || !preg_match('/^\\d{1,10}\\.\\d{2}$/D', $requestedAmount) || $requestedAmount === '0.00') {
            throw new RuntimeException('Invalid Redsys course intent input');
        }

        $baseUrl = rtrim((string) getenv('SIF_INTERNAL_API_BASE_URL'), '/');
        $keyId = trim((string) getenv('SIF_INTERNAL_API_KEY_ID'));
        $secret = trim((string) getenv('SIF_INTERNAL_API_SECRET'));
        $path = '/api/redsys/taller-intent.php';

        if ($baseUrl === '' || $keyId === '' || $secret === '') {
            throw new RuntimeException('SIF internal API is not configured');
        }
        if (!str_starts_with($baseUrl, 'https://')) {
            throw new RuntimeException('SIF internal API must use HTTPS');
        }
        $expectedHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
        if ($expectedHost === '') {
            throw new RuntimeException('SIF expected pay host is not configured');
        }
        $baseParts = parse_url($baseUrl);
        $baseHost = is_array($baseParts) ? strtolower((string) ($baseParts['host'] ?? '')) : '';
        if (!is_array($baseParts) || ($baseParts['scheme'] ?? '') !== 'https'
            || $baseHost === '' || !hash_equals($expectedHost, $baseHost)
            || isset($baseParts['user']) || isset($baseParts['pass'])
            || isset($baseParts['port']) || isset($baseParts['query'])
            || isset($baseParts['fragment'])
            || !in_array((string) ($baseParts['path'] ?? ''), ['', '/'], true)
        ) {
            throw new RuntimeException('SIF internal API origin mismatch');
        }

        $body = json_encode([
            'idpag' => $idPag,
            'requested_amount' => $requestedAmount,
            'terminal' => $terminal,
            'billing_confirmation' => $billingConfirmation,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new RuntimeException('Could not encode SIF workshop intent request');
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
            throw new RuntimeException('Could not initialize SIF request');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-SIF-Key-Id: ' . $keyId,
                'X-SIF-Timestamp: ' . $timestamp,
                'X-SIF-Request-Id: ' . strtolower($requestId),
                'X-SIF-Actor-Id: ' . $actorId,
                'X-SIF-Actor-Roles: ' . $roles,
                'X-SIF-Signature: ' . $signature,
            ],
        ]);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $error !== '') {
            throw new RuntimeException('SIF workshop intent request failed: ' . $error);
        }

        $response = json_decode($raw, true);
        if ($status < 200 || $status >= 300 || !is_array($response) || ($response['ok'] ?? false) !== true) {
            $message = is_array($response) ? (string) ($response['error'] ?? 'Unknown SIF error') : 'Invalid SIF response';
            throw new RuntimeException('SIF workshop intent rejected: ' . $message);
        }

        $intent = $response['intent'] ?? null;
        if (!is_array($intent)) {
            throw new RuntimeException('SIF workshop intent response is incomplete');
        }

        $responseAmount = trim((string) ($intent['amount'] ?? ''));
        $dsOrder = trim((string) ($intent['ds_order'] ?? ''));
        $responseIdpag = $intent['idpag'] ?? null;
        $responseTerminal = trim((string) ($intent['terminal'] ?? ''));
        if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)
            || !preg_match('/^\\d{1,10}\\.\\d{2}$/D', $responseAmount)
            || $responseAmount === '0.00'
            || !hash_equals($requestedAmount, $responseAmount)
            || !is_numeric($responseIdpag) || (int) $responseIdpag !== $idPag
            || !hash_equals($terminal, $responseTerminal)
        ) {
            throw new RuntimeException('SIF workshop intent identity or amount mismatch');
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
