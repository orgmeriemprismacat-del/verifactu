<?php

declare(strict_types=1);

/**
 * Server-to-server client for UC-018.
 *
 * The caller sends only the committed legacy enrollment ID and the gift code.
 * Canonical participant identity and price/tax context are resolved inside the
 * SIF boundary; this client must never forward browser identity or amounts.
 */
final class SifGiftRedemptionClient
{
    private string $baseUrl;
    private string $signedPath;
    private string $notificationSignedPath;
    private string $keyId;
    private string $secret;
    private string $actorId;
    private array $roles;
    private int $timeout;

    public function __construct(int $timeout = 10)
    {
        $this->baseUrl = rtrim(
            trim((string) (getenv('SIF_INTERNAL_API_BASE_URL') ?: '')),
            '/'
        );
        $this->signedPath = trim((string) (
            getenv('SIF_INTERNAL_GIFT_REDEMPTION_SIGNED_PATH')
                ?: '/api/gifts/redemption/redeem.php'
        ));
        $this->notificationSignedPath = trim((string) (
            getenv('SIF_INTERNAL_GIFT_REDEMPTION_NOTIFICATION_SIGNED_PATH')
                ?: '/api/gifts/redemption/notifications.php'
        ));
        $this->keyId = trim((string) (getenv('SIF_INTERNAL_API_KEY_ID') ?: ''));
        $this->secret = trim((string) (getenv('SIF_INTERNAL_API_SECRET') ?: ''));
        $this->actorId = trim((string) (
            getenv('SIF_GIFT_REDEMPTION_ACTOR_ID') ?: 'web-prisma-cat'
        ));
        $this->roles = array_values(array_unique(array_filter(array_map(
            static fn (string $role): string => strtoupper(trim($role)),
            explode(',', (string) (getenv('SIF_GIFT_REDEMPTION_ACTOR_ROLES') ?: ''))
        ))));
        $this->timeout = max(1, min(30, $timeout));

        if ($this->baseUrl === ''
            || $this->signedPath === ''
            || !str_starts_with($this->signedPath, '/')
            || $this->notificationSignedPath === ''
            || !str_starts_with($this->notificationSignedPath, '/')
            || $this->keyId === ''
            || $this->secret === ''
            || $this->actorId === ''
            || $this->roles === []
        ) {
            throw new RuntimeException('SIF gift redemption API is not configured');
        }

        $this->assertSecureBaseUrl($this->baseUrl);
    }

    /** Read-only, authenticated eligibility check. Never claims or consumes a code. */
    public function isAvailableForNewRedemption(string $giftCode, int $giftId): bool
    {
        $giftCode = trim($giftCode);
        if ($giftCode === '' || strlen($giftCode) > 200 || $giftId <= 0) {
            return false;
        }
        $decoded = $this->postSigned($this->signedPath, [
            'action' => 'preview',
            'gift_code' => $giftCode,
            'gift_id' => $giftId,
        ], true);
        if (!is_bool($decoded['available'] ?? null)) {
            throw new RuntimeException('Incomplete SIF gift availability response');
        }
        return $decoded['available'];
    }

    /** Server-side preflight for the exact course and edition of a new enrollment. */
    public function isDestinationAvailable(
        string $giftCode, int $giftId, string $course, int $year, string $month
    ): bool {
        $giftCode = trim($giftCode);
        $course = trim($course);
        $month = trim($month);
        if ($giftCode === '' || strlen($giftCode) > 200 || $giftId <= 0
            || $course === '' || $year <= 0 || $month === ''
        ) {
            return false;
        }
        $decoded = $this->postSigned($this->signedPath, [
            'action' => 'preview_destination',
            'gift_code' => $giftCode,
            'gift_id' => $giftId,
            'course' => $course,
            'year' => $year,
            'month' => $month,
        ], true);
        if (!is_bool($decoded['available'] ?? null)) {
            throw new RuntimeException('Incomplete SIF gift destination response');
        }
        return $decoded['available'];
    }

    public function redeemCommittedEnrollment(array $trustedPayload): array
    {
        $this->validatePayload($trustedPayload);
        $decoded = $this->postSigned($this->signedPath, $trustedPayload);

        if (!is_array($decoded['redemption'] ?? null)
            || !is_array($decoded['legacy_reconciliation'] ?? null)
        ) {
            throw new RuntimeException('Incomplete SIF gift redemption response');
        }

        // Academic ACK and mail preparation are independent. The caller
        // still checks CONSUMED, RECONCILED and the exact enrollment/gift IDs.
        if (!is_array($decoded['notification_bundle'] ?? null)) {
            $decoded['notification_bundle'] = [
                'status' => 'REVIEW_REQUIRED',
                'notifications' => [],
            ];
        }

        return $decoded;
    }

    public function claimNotificationBundle(string $uuidNotification, string $messageCode, string $recipient): array
    {
        $uuidNotification = $this->uuid($uuidNotification, 'notification');
        $recipient = strtolower(trim($recipient));
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid gift notification recipient');
        }
        $decoded = $this->postSigned(
            $this->notificationSignedPath,
            [
                'action' => 'claim',
                'uuid_notification' => $uuidNotification,
                'message_code' => $messageCode,
                'recipient_hash' => hash('sha256', $recipient),
            ]
        );

        if (!is_array($decoded['claim'] ?? null)
            || !array_key_exists('should_send', $decoded['claim'])
        ) {
            throw new RuntimeException('Incomplete SIF notification claim response');
        }

        return $decoded['claim'];
    }

    public function completeNotificationBundle(
        string $uuidNotification,
        string $uuidDeliveryAttempt,
        bool $accepted
    ): array {
        $decoded = $this->postSigned(
            $this->notificationSignedPath,
            [
                'action' => 'complete',
                'uuid_notification' => $this->uuid(
                    $uuidNotification,
                    'notification'
                ),
                'uuid_delivery_attempt' => $this->uuid(
                    $uuidDeliveryAttempt,
                    'delivery attempt'
                ),
                'accepted' => $accepted,
                'error_code' => $accepted ? null : 'SMTP_SEND_FAILED',
            ]
        );

        if (!is_array($decoded['delivery'] ?? null)) {
            throw new RuntimeException(
                'Incomplete SIF notification completion response'
            );
        }

        return $decoded['delivery'];
    }

    private function postSigned(string $signedPath, array $payload, bool $allowUnavailable = false): array
    {
        $body = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION
        );
        if ($body === false) {
            throw new RuntimeException('Could not encode SIF gift request');
        }

        $timestamp = (string) time();
        $requestId = $this->uuidV4();
        $roles = implode(',', $this->roles);
        $canonical = implode("\n", [
            'POST',
            $signedPath,
            $timestamp,
            strtolower($requestId),
            $this->actorId,
            $roles,
            hash('sha256', $body),
        ]);
        $signature = hash_hmac('sha256', $canonical, $this->secret);

        [$status, $response] = $this->send(
            $this->baseUrl . $signedPath,
            [
                'Content-Type: application/json; charset=utf-8',
                'Accept: application/json',
                'X-SIF-Key-Id: ' . $this->keyId,
                'X-SIF-Timestamp: ' . $timestamp,
                'X-SIF-Request-Id: ' . strtolower($requestId),
                'X-SIF-Actor-Id: ' . $this->actorId,
                'X-SIF-Actor-Roles: ' . $roles,
                'X-SIF-Signature: ' . $signature,
            ],
            $body
        );

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid SIF gift response');
        }

        if ($allowUnavailable && in_array($status, [404, 409], true)
            && ($decoded['ok'] ?? null) === false
        ) {
            return ['available' => false];
        }

        if ($status < 200
            || $status >= 300
            || ($decoded['ok'] ?? false) !== true
        ) {
            throw new RuntimeException(
                'SIF gift request was rejected: HTTP ' . $status
            );
        }

        return $decoded;
    }

    private function validatePayload(array $payload): void
    {
        $enrollmentId = $payload['enrollment_id'] ?? null;
        if (!is_numeric($enrollmentId) || (int) $enrollmentId <= 0) {
            throw new InvalidArgumentException('Invalid trusted enrollment ID');
        }

        $giftCode = trim((string) ($payload['gift_code'] ?? ''));
        if ($giftCode === '' || strlen($giftCode) > 200) {
            throw new InvalidArgumentException(
                'Invalid trusted gift redemption field: gift_code'
            );
        }

        foreach (['holder_party_key', 'trusted_price_snapshot'] as $forbidden) {
            if (array_key_exists($forbidden, $payload)) {
                throw new InvalidArgumentException(
                    'Gift redemption authority must be resolved inside SIF: ' . $forbidden
                );
            }
        }
    }

    private function uuid(string $value, string $label): string
    {
        $value = trim($value);
        if (preg_match(
            '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-4[0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$/D',
            $value
        ) !== 1) {
            throw new InvalidArgumentException('Invalid SIF ' . $label . ' UUID');
        }

        return strtolower($value);
    }

    private function send(string $url, array $headers, string $body): array
    {
        if (function_exists('curl_init')) {
            $curl = curl_init($url);
            if ($curl === false) {
                throw new RuntimeException(
                    'Could not initialize SIF gift redemption client'
                );
            }

            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => min(5, $this->timeout),
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_FOLLOWLOCATION => false,
            ]);

            $response = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            curl_close($curl);

            if (!is_string($response)) {
                throw new RuntimeException(
                    $error !== ''
                        ? 'Could not reach SIF gift redemption API: ' . $error
                        : 'Could not reach SIF gift redemption API'
                );
            }

            return [$status, $response];
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => $this->timeout,
                'ignore_errors' => true,
                'follow_location' => 0,
            ],
        ]);
        $response = file_get_contents($url, false, $context);
        if ($response === false) {
            throw new RuntimeException('Could not reach SIF gift redemption API');
        }

        return [$this->httpStatus($http_response_header ?? []), $response];
    }

    private function assertSecureBaseUrl(string $url): void
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new RuntimeException('Invalid SIF gift redemption base URL');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme === 'https') {
            return;
        }

        $allowLocal = filter_var(
            getenv('SIF_INTERNAL_API_ALLOW_HTTP') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        );
        if ($allowLocal
            && $scheme === 'http'
            && in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
        ) {
            return;
        }

        throw new RuntimeException('SIF gift redemption API requires HTTPS');
    }

    private function httpStatus(array $headers): int
    {
        foreach ($headers as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', (string) $header, $matches) === 1) {
                return (int) $matches[1];
            }
        }

        return 0;
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}
