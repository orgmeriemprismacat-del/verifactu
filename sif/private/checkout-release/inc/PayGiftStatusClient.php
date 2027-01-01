<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

/** Signed server-only read of the EXISTING canonical gift-status API. */
final class PayGiftStatusClient
{
    private const PATH = '/api/redsys/gift-status.php';
    private const STATES = ['PENDING', 'PROCESSING', 'CONFIRMED', 'PARTIAL_CONFIRMED', 'REJECTED', 'REVIEW', 'CANCELLED'];
    private readonly Closure $transport;

    /** Optional transport is only a dependency seam for offline tests. */
    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport === null ? self::send(...) : Closure::fromCallable($transport);
    }

    /** @return array{status:string,document_status:string} Never expose fiscal IDs or PII. */
    public function read(string $order, int $gift_id): array
    {
        if ($gift_id < 1 || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw new RuntimeException('STATUS_IDENTITY_INVALID', 410);
        }
        $base = rtrim((string) getenv('SIF_INTERNAL_API_BASE_URL'), '/');
        $origin = PrismaPayUrls::base();
        $key = (string) getenv('SIF_INTERNAL_API_KEY_ID');
        $secret = (string) getenv('SIF_INTERNAL_API_SECRET');
        if ($base !== $origin || (string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST') !== parse_url($origin, PHP_URL_HOST)
            || $key === '' || preg_match('/[\x00-\x20\x7f]/', $key) || $secret === '') {
            throw new RuntimeException('STATUS_CONFIGURATION_INVALID', 503);
        }
        $body = json_encode(['ds_order' => $order, 'gift_id' => $gift_id], JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        $requestId = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-'
            . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
        $canonical = implode("\n", ['POST', self::PATH, $timestamp, $requestId,
            'pay-prisma-cat', 'PAYMENT_CHANNEL', hash('sha256', $body)]);
        $headers = ['Content-Type: application/json', 'Accept: application/json',
            'X-SIF-Key-Id: ' . $key, 'X-SIF-Timestamp: ' . $timestamp,
            'X-SIF-Request-Id: ' . $requestId, 'X-SIF-Actor-Id: pay-prisma-cat',
            'X-SIF-Actor-Roles: PAYMENT_CHANNEL',
            'X-SIF-Signature: ' . hash_hmac('sha256', $canonical, $secret)];
        try {
            $response = ($this->transport)($base . self::PATH, $body, $headers);
        } catch (Throwable $error) {
            throw new RuntimeException('STATUS_UNAVAILABLE', 503);
        }
        if (!is_array($response) || ($response['status'] ?? null) !== 200
            || !is_string($response['body'] ?? null) || strlen($response['body']) > 32768) {
            throw new RuntimeException('STATUS_UNAVAILABLE', 503);
        }
        try { $result = json_decode($response['body'], true, 16, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new RuntimeException('STATUS_RESPONSE_INVALID', 502); }
        $payment = is_array($result) ? ($result['payment'] ?? null) : null;
        if (($result['ok'] ?? null) !== true || !is_array($payment)
            || ($payment['ds_order'] ?? null) !== $order
            || !in_array($payment['gift_id'] ?? null, [$gift_id, (string) $gift_id], true)
            || !in_array($payment['status'] ?? null, self::STATES, true)) {
            throw new RuntimeException('STATUS_RESPONSE_INVALID', 502);
        }
        if (in_array($payment['status'], ['CONFIRMED','PARTIAL_CONFIRMED'], true)) {
            foreach (['uuid_payment', 'uuid_factura'] as $field) {
                if (!is_string($payment[$field] ?? null)
                    || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $payment[$field])) {
                    throw new RuntimeException('STATUS_RESPONSE_INCOMPLETE', 502);
                }
            }
        }
        // The canonical endpoint has no PDF availability field. Do not invent one.
        return ['status' => $payment['status'], 'document_status' => 'NOT_CHECKED']
            + (in_array($payment['return_state']??null,['BANK_CANCELLED','DENIED_VERIFIED','SUPERSEDED','EXPIRED_LOCAL','PENDING_LOCAL'],true) ? ['return_state'=>$payment['return_state']] : []);
    }

    private static function send(string $url, string $body, array $headers): array
    {
        if (!function_exists('curl_init')) throw new RuntimeException('CURL_UNAVAILABLE');
        $curl = curl_init($url);
        if ($curl === false) throw new RuntimeException('CURL_UNAVAILABLE');
        $raw = '';
        try {
            if (!curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$raw): int {
                    if (strlen($raw) + strlen($chunk) > 32768) return 0;
                    $raw .= $chunk;
                    return strlen($chunk);
                }])) throw new RuntimeException('STATUS_TRANSPORT_CONFIGURATION_FAILED');
            if (curl_exec($curl) === false || curl_errno($curl) !== 0) {
                throw new RuntimeException('STATUS_TRANSPORT_FAILED');
            }
            return ['status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'body' => $raw];
        } finally { curl_close($curl); }
    }
}
