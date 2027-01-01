<?php

/** Server-only, signed bridge from PAY to the canonical SIF course-intent endpoint. */
final class SifRedsysCourseIntentClient
{
    public function create(int $idPag, string $requestedAmount, string $terminal, array $billingConfirmation): array
    {
        $requestedAmount = trim(str_replace(',', '.', $requestedAmount));
        if ($idPag < 1 || !$this->isPositiveAmount($requestedAmount)
            || !preg_match('/^[0-9]{1,3}$/D', $terminal)) {
            throw new RuntimeException('Invalid Redsys course intent input');
        }

        $baseUrl = rtrim((string) getenv('SIF_INTERNAL_API_BASE_URL'), '/');
        $keyId = trim((string) getenv('SIF_INTERNAL_API_KEY_ID'));
        $secret = trim((string) getenv('SIF_INTERNAL_API_SECRET'));
        $path = '/api/redsys/course-intent.php';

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

        // The canonical owner may commit after the old 10s deadline.
        // Match the bounded DEV window on canonical transitional PROD;
        // never retry an ambiguous POST or extend noncanonical origins.
        $timeoutSeconds = self::responseWindowSeconds($expectedHost);
        $qualifiedPay = $timeoutSeconds === 30;

        $body = json_encode([
            'idpag' => $idPag,
            'requested_amount' => $requestedAmount,
            'terminal' => $terminal,
            'billing_confirmation' => $billingConfirmation,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new RuntimeException('Could not encode SIF course intent request');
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

        $configured = curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeoutSeconds,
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
        if ($configured !== true) {
            curl_close($ch);
            throw new RuntimeException('Could not configure SIF course intent transport');
        }

        $startedAt = hrtime(true);
        $raw = curl_exec($ch);
        $elapsedMs = (int) round((hrtime(true) - $startedAt) / 1000000);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        $errno = ($raw === false || $error !== '') ? curl_errno($ch) : 0;
        curl_close($ch);

        if ($raw === false || $error !== '') {
            // Numeric diagnostics only. A timeout does not establish that the
            // SIF transaction failed; do not generate or resend another order.
            error_log('UC014_SIF_INTENT_TRANSPORT_FAILED request_id=' . $requestId
                . ' status=' . $status . ' curl_errno=' . $errno
                . ' elapsed_ms=' . $elapsedMs . ' timeout_s=' . $timeoutSeconds);
            throw new RuntimeException('SIF course intent request failed: transport error ' . $errno);
        }
        if ($qualifiedPay && $elapsedMs >= 5000) {
            error_log('UC014_SIF_INTENT_SLOW_RESPONSE request_id=' . $requestId
                . ' status=' . $status . ' elapsed_ms=' . $elapsedMs);
        }

        $response = json_decode($raw, true);
        if ($status < 200 || $status >= 300 || !is_array($response) || ($response['ok'] ?? false) !== true) {
            $message = is_array($response) && is_string($response['error'] ?? null)
                ? $response['error'] : 'Invalid SIF response';
            error_log('UC014_SIF_INTENT_HTTP_REJECTED request_id=' . $requestId . ' status=' . $status);
            throw new RuntimeException('SIF course intent rejected: ' . $message, $status);
        }

        $intent = $response['intent'] ?? null;
        if (!is_array($intent)) {
            throw new RuntimeException('SIF course intent response is incomplete');
        }

        // Validate the raw wire values, not coerced copies: the caller uses
        // this same intent to construct the signed Redsys form. In particular,
        // 12.9 is not IDPAG 12 and EUR must match the form's currency 978.
        $responseAmount = $intent['amount'] ?? null;
        $dsOrder = $intent['ds_order'] ?? null;
        $responseIdpag = $intent['idpag'] ?? null;
        $responseTerminal = $intent['terminal'] ?? null;
        if (!is_string($dsOrder) || !preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)
            || !$this->isPositiveAmount($responseAmount)
            || !hash_equals($requestedAmount, $responseAmount)
            || (!is_int($responseIdpag) && !is_string($responseIdpag))
            || !hash_equals((string) $idPag, (string) $responseIdpag)
            || !is_string($responseTerminal) || !hash_equals($terminal, $responseTerminal)
            || ($intent['currency'] ?? null) !== 'EUR'
        ) {
            throw new RuntimeException('SIF course intent identity or amount mismatch');
        }

        return $intent;
    }

    /** A verified 409 from the internal checkout, never an arbitrary raw error. */
    public static function priorIntentReviewReason(Throwable $error): ?string
    {
        if (!$error instanceof RuntimeException || $error->getCode() !== 409) {
            return null;
        }
        return match ($error->getMessage()) {
            'SIF course intent rejected: Previous course checkout intent is not pending' => 'PRIOR_CHECKOUT_NOT_PENDING',
            'SIF course intent rejected: Previous course checkout bank order is invalid' => 'PRIOR_CHECKOUT_ORDER_INVALID',
            'SIF course intent rejected: Previous course checkout intent has no UTC deadline' => 'PRIOR_CHECKOUT_DEADLINE_MISSING',
            'SIF course intent rejected: Previous course checkout intent has an invalid UTC deadline' => 'PRIOR_CHECKOUT_DEADLINE_INVALID',
            'SIF course intent rejected: Previous course checkout intent has expired; bank verification required' => 'PRIOR_CHECKOUT_EXPIRED',
            'SIF course intent rejected: Unresolved or expired course intent requires reconciliation' => 'UNRESOLVED_OR_EXPIRED_INTENT',
            default => null,
        };
    }

    private function isPositiveAmount(mixed $amount): bool
    {
        return is_string($amount)
            && preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) === 1
            && $amount !== '0.00';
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
    private static function responseWindowSeconds(string $expectedHost): int
    {
        $qualifiedPay = (getenv('SIF_ENV') === 'development' && $expectedHost === 'pay-dev.prisma.cat')
            || (getenv('SIF_ENV') === 'production' && $expectedHost === 'pay.prisma.cat'
                && getenv('SIF_AEAT_ENABLED') === '0' && getenv('SIF_FISCAL_QR_ENABLED') === '0');
        return $qualifiedPay ? 30 : 10;
    }

}
