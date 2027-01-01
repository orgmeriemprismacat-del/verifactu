<?php

/** Server-only, signed PAY to SIF bridge for a previously confirmed gift purchase. */
final class SifRedsysGiftIntentClient
{
    public function create(int $giftId, string $requestedAmount, string $terminal, array $billingConfirmation): array
    {
        // The SIF amount is an exact decimal contract, never rewrite commas.
        $requestedAmount = trim($requestedAmount);
        if ($giftId < 1 || !preg_match('/^\\d{1,10}\\.\\d{2}$/D', $requestedAmount) || $requestedAmount === '0.00') {
            throw new RuntimeException('Invalid Redsys gift intent input');
        }

        // Capture accepts UC087's declared document format up to 30, but
        // commercial PAYER storage still has the authorized 20-char boundary.
        // Fail before signing/transmitting; never truncate or substitute it.
        $payerDocument = $billingConfirmation['payer']['document'] ?? null;
        if (!is_string($payerDocument) || preg_match('/^[A-Z0-9.\\/\\- ]{3,30}$/D', $payerDocument) !== 1) {
            throw new RuntimeException('GIFT_DECLARED_PAYER_INVALID');
        }
        if (strlen($payerDocument) > 20) {
            throw new RuntimeException('GIFT_PAYER_STORAGE_CAPACITY');
        }

        $baseUrl = rtrim((string) getenv('SIF_INTERNAL_API_BASE_URL'), '/');
        $keyId = trim((string) getenv('SIF_INTERNAL_API_KEY_ID'));
        $secret = trim((string) getenv('SIF_INTERNAL_API_SECRET'));
        $path = '/api/redsys/gift-intent.php';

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
            'gift_id' => $giftId,
            'charge_amount' => $requestedAmount,
            'terminal' => $terminal,
            'billing_confirmation' => $billingConfirmation,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new RuntimeException('Could not encode SIF gift intent request');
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
            CURLOPT_TIMEOUT => (getenv('SIF_ENV') === 'production'
                    && $expectedHost === 'pay.prisma.cat'
                    && getenv('SIF_AEAT_ENABLED') === '0' && getenv('SIF_FISCAL_QR_ENABLED') === '0') ? 30 : 10,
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
            throw new RuntimeException('SIF gift intent request failed: ' . $error);
        }

        $response = json_decode($raw, true);
        if ($status < 200 || $status >= 300 || !is_array($response) || ($response['ok'] ?? false) !== true) {
            $message = is_array($response) ? (string) ($response['error'] ?? 'Unknown SIF error') : 'Invalid SIF response';
            throw new RuntimeException('SIF gift intent rejected: ' . $message);
        }

        $intent = $response['intent'] ?? null;
        if (!is_array($intent)) {
            throw new RuntimeException('SIF gift intent response is incomplete');
        }

        $responseAmount = trim((string) ($intent['amount'] ?? ''));
        $dsOrder = trim((string) ($intent['ds_order'] ?? ''));
        $responseGiftId = $intent['gift_id'] ?? null;
        $responseTerminal = trim((string) ($intent['terminal'] ?? ''));
        if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)
            || !preg_match('/^\\d{1,10}\\.\\d{2}$/D', $responseAmount)
            || $responseAmount === '0.00'
            || !hash_equals($requestedAmount, $responseAmount)
            || !is_numeric($responseGiftId) || (int) $responseGiftId !== $giftId
            || !hash_equals($terminal, $responseTerminal)
        ) {
            throw new RuntimeException('SIF gift intent identity or amount mismatch');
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
