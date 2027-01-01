<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/RecipientScopedCheckout.php');

/** Authenticated PAY backend client. No credentials or bank identifiers go in URLs. */
final class SifRecipientPaymentIntentClient
{
    private readonly Closure $transport;

    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport === null ? self::send(...) : Closure::fromCallable($transport);
    }

    public function scope(string $sourceType, int $idpag, ?array $verifiedAccess = null): array
    {
        self::identity($sourceType, $idpag);
        $result = $this->request('/api/redsys/recipient-scope.php', ['source_type' => $sourceType, 'idpag' => $idpag], $verifiedAccess);
        if (!is_array($result['scope'] ?? null)) throw new RuntimeException('RECIPIENT_SCOPE_RESPONSE_INVALID', 502);
        return RecipientScopedCheckout::scope($result['scope'], $sourceType, $idpag);
    }

    public function create(array $request): array
    {
        self::identity($request['source_type'] ?? '', $request['idpag'] ?? 0);
        if (!is_string($request['request_key'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $request['request_key'])
            || !is_string($request['requested_amount'] ?? null)
            || !is_array($request['selected_inscription_ids'] ?? null)
            || !is_array($request['billing_confirmation'] ?? null)) {
            throw new RuntimeException('RECIPIENT_INTENT_REQUEST_INVALID', 409);
        }
        RedsysExactMoney::cents($request['requested_amount']);
        $result = $this->request('/api/redsys/recipient-intent.php', $request);
        $intent = $result['intent'] ?? null;
        if (!is_array($intent) || ($intent['source_type'] ?? null) !== $request['source_type']
            || ($intent['idpag'] ?? null) !== $request['idpag']
            || ($intent['currency'] ?? null) !== 'EUR'
            || ($intent['request_key'] ?? null) !== $request['request_key']
            || !is_string($intent['uuid_intent'] ?? null)
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $intent['uuid_intent'])
            || !is_string($intent['ds_order'] ?? null)
            || !preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $intent['ds_order'])
            || !in_array($intent['status'] ?? null, ['PENDING', 'PROCESSING', 'PROCESSED', 'SETTLED', 'CONFIRMED', 'REJECTED', 'CANCELLED', 'REVIEW'], true)
            || ($intent['selected_inscription_ids'] ?? null) !== $request['selected_inscription_ids']
            || ($intent['recipient_key'] ?? null) !== ($request['billing_confirmation']['recipient_payment_scope']['recipient_key'] ?? null)
            || ($intent['expected_amount'] ?? null) !== $request['requested_amount']) {
            throw new RuntimeException('RECIPIENT_INTENT_RESPONSE_INVALID', 502);
        }
        return $intent;
    }

    /** Only this whitelisted result crosses from the PAY server to its browser. */
    public function status(array $identity): array
    {
        self::identity($identity['source_type'] ?? '', $identity['idpag'] ?? 0);
        foreach (['uuid_intent', 'ds_order'] as $field) {
            if (!is_string($identity[$field] ?? null)) throw new RuntimeException('RECIPIENT_STATUS_IDENTITY_INVALID', 410);
        }
        $result = $this->request('/api/redsys/recipient-status.php', $identity);
        $payment = $result['payment'] ?? null;
        if (!is_array($payment) || ($payment['source_type'] ?? null) !== $identity['source_type']
            || ($payment['idpag'] ?? null) !== $identity['idpag']
            || ($payment['uuid_intent'] ?? null) !== $identity['uuid_intent']
            || ($payment['ds_order'] ?? null) !== $identity['ds_order']
            || !in_array($payment['status'] ?? null,
                ['PENDING', 'PROCESSING', 'CONFIRMED', 'REJECTED', 'CANCELLED', 'REVIEW'], true)
            || (!is_string($payment['receipt_amount'] ?? null)
                && !(($payment['status'] ?? null) === 'REVIEW' && ($payment['receipt_amount'] ?? null) === null))
            || !in_array($payment['document_status'] ?? null, ['NOT_CHECKED', 'READY', 'PENDING'], true)) {
            throw new RuntimeException('RECIPIENT_STATUS_RESPONSE_INVALID', 502);
        }
        if (is_string($payment['receipt_amount']) && RedsysExactMoney::cents($payment['receipt_amount']) <= 0) {
            throw new RuntimeException('RECIPIENT_STATUS_RESPONSE_INVALID', 502);
        }
        if ($payment['status'] === 'CONFIRMED'
            && (!is_int($payment['invoice_count'] ?? null) || $payment['invoice_count'] < 1
                || !is_string($payment['uuid_payment'] ?? null)
                || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $payment['uuid_payment']))) {
            throw new RuntimeException('RECIPIENT_STATUS_RESPONSE_INCOMPLETE', 502);
        }
        if ($payment['status'] !== 'CONFIRMED'
            && (($payment['uuid_payment'] ?? null) !== null || ($payment['invoice_count'] ?? 0) !== 0)) {
            throw new RuntimeException('RECIPIENT_STATUS_RESPONSE_INVALID', 502);
        }
        return [
            'status' => $payment['status'], 'receipt_amount' => $payment['receipt_amount'],
            'invoice_count' => $payment['status'] === 'CONFIRMED' ? $payment['invoice_count'] : null,
            'document_status' => $payment['document_status'],
            'retry_verified' => $payment['status'] === 'CANCELLED' && ($payment['retry_verified'] ?? false) === true,
        ] + (in_array($payment['return_state']??null,['BANK_CANCELLED','DENIED_VERIFIED','SUPERSEDED','EXPIRED_LOCAL','PENDING_LOCAL'],true) ? ['return_state'=>$payment['return_state']] : []);
    }

    private function request(string $path, array $payload, ?array $verifiedAccess = null): array
    {
        if (in_array($path,['/api/redsys/recipient-scope.php','/api/redsys/recipient-intent.php'],true)) {
            $access=$verifiedAccess ?? $GLOBALS['prisma_payment_verified_payer']['grouped_payment_access']??null;
            if ($access!==null) $payload['payment_access']=$access;
        }
        if (!RecipientScopedCheckout::enabled()) throw new RuntimeException('RECIPIENT_CHECKOUT_DISABLED', 503);
        $base = rtrim(trim((string) getenv('SIF_INTERNAL_API_BASE_URL')), '/');
        $key = (string) getenv('SIF_INTERNAL_API_KEY_ID');
        $secret = (string) getenv('SIF_INTERNAL_API_SECRET');
        $expected = PrismaPayUrls::base();
        $parsed = parse_url($base);
        $local = getenv('SIF_ENV') !== 'production' && getenv('SIF_INTERNAL_API_ALLOW_HTTP') === '1'
            && is_array($parsed) && ($parsed['scheme'] ?? null) === 'http'
            && in_array($parsed['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true)
            && !isset($parsed['user']) && !isset($parsed['pass'])
            && !isset($parsed['query']) && !isset($parsed['fragment'])
            && in_array($parsed['path'] ?? '', ['', '/'], true);
        if ((!$local && $base !== $expected) || $key === '' || $secret === ''
            || preg_match('/[\x00-\x20\x7f]/', $key)) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_CONFIGURATION_INVALID', 503);
        }
        $configuredHost = trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST'));
        if (!$local && ($configuredHost === '' || $configuredHost !== parse_url($expected, PHP_URL_HOST))) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_CONFIGURATION_INVALID', 503);
        }
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $requestId = self::uuid(); $timestamp = (string) time();
        $canonical = implode("\n", ['POST', $path, $timestamp, $requestId,
            'pay-prisma-cat', 'PAYMENT_CHANNEL', hash('sha256', $body)]);
        $headers = [
            'Content-Type: application/json', 'Accept: application/json',
            'X-SIF-Key-Id: ' . $key, 'X-SIF-Timestamp: ' . $timestamp,
            'X-SIF-Request-Id: ' . $requestId, 'X-SIF-Actor-Id: pay-prisma-cat',
            'X-SIF-Actor-Roles: PAYMENT_CHANNEL',
            'X-SIF-Signature: ' . hash_hmac('sha256', $canonical, $secret),
        ];
        try { $response = ($this->transport)($base . $path, $body, $headers); }
        catch (Throwable $e) { throw new RuntimeException('RECIPIENT_CHECKOUT_SIF_UNAVAILABLE', 503, $e); }
        if (!is_array($response) || !is_int($response['status'] ?? null)
            || !is_string($response['body'] ?? null) || strlen($response['body']) > 1048576) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_SIF_UNAVAILABLE', 503);
        }
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_SIF_REJECTED',
                in_array($response['status'], [403, 409, 410, 422], true) ? $response['status'] : 503);
        }
        try { $decoded = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR); }
        catch (JsonException $e) { throw new RuntimeException('RECIPIENT_CHECKOUT_RESPONSE_INVALID', 502, $e); }
        if (!is_array($decoded) || ($decoded['ok'] ?? null) !== true) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_RESPONSE_INVALID', 502);
        }
        return $decoded;
    }

    private static function identity(mixed $sourceType, mixed $idpag): void
    {
        if (!in_array($sourceType, ['PACK', 'GRUP'], true) || !is_int($idpag) || $idpag < 1) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_IDENTITY_INVALID', 409);
        }
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16); $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80); $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
            . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    private static function send(string $url, string $body, array $headers): array
    {
        if (!function_exists('curl_init')) throw new RuntimeException('CURL_UNAVAILABLE');
        $curl = curl_init($url);
        if ($curl === false) throw new RuntimeException('CURL_UNAVAILABLE');
        $raw = '';
        try {
            $protocol = str_starts_with($url, 'https://') ? CURLPROTO_HTTPS : CURLPROTO_HTTP;
            if (!curl_setopt_array($curl, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
                CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 12, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => $protocol,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$raw): int {
                    if (strlen($raw) + strlen($chunk) > 1048576) return 0;
                    $raw .= $chunk; return strlen($chunk);
                },
            ])) throw new RuntimeException('RECIPIENT_CHECKOUT_TRANSPORT_INVALID');
            if (curl_exec($curl) === false || curl_errno($curl) !== 0) {
                throw new RuntimeException('RECIPIENT_CHECKOUT_TRANSPORT_FAILED');
            }
            return ['status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'body' => $raw];
        } finally { curl_close($curl); }
    }
}
