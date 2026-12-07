<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Exact wire contract: proof bytes never become document paths or actor claims. */
final class LateDiscountPostpaymentProofHttpPolicy
{
    public const MAX_BODY_BYTES = 2900000;
    public const MAX_EVIDENCE_BYTES = 2097152;

    public static function parse(string $raw): array
    {
        if (strlen($raw) < 2 || strlen($raw) > self::MAX_BODY_BYTES) {
            throw new \InvalidArgumentException('UC090 invalid private proof body size.');
        }
        try {
            $payload = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new \InvalidArgumentException('UC090 proof JSON invalid.', 0, $error);
        }
        if (!is_array($payload) || array_is_list($payload)) {
            throw new \InvalidArgumentException('UC090 proof request must be a JSON object.');
        }
        $action = $payload['action'] ?? null;
        $fields = match ($action) {
            'upload' => ['action', 'content_base64', 'request_id', 'upload_id'],
            'attach', 'preview', 'download' => ['action', 'request_id'],
            'review' => ['action', 'content_hash', 'eligibility', 'reason_code',
                'request_id', 'retroactivity', 'subject'],
            default => throw new \InvalidArgumentException('UC090 unknown private proof action.'),
        };
        $actual = array_keys($payload);
        sort($actual, SORT_STRING);
        if ($fields !== $actual) {
            throw new \InvalidArgumentException('UC090 private proof has unexpected or missing fields.');
        }
        $payload['request_id'] = self::uuid($payload['request_id'] ?? null);
        if ($action === 'upload') {
            $payload['upload_id'] = self::uuid($payload['upload_id']);
            $b64 = $payload['content_base64'];
            if (!is_string($b64) || $b64 === '' || strlen($b64) > 2796204
                || strlen($b64) % 4 !== 0
                || preg_match('~^[A-Za-z0-9+/]+={0,2}$~D', $b64) !== 1) {
                throw new \InvalidArgumentException('UC090 private evidence encoding invalid.');
            }
        } elseif ($action === 'review') {
            if (!is_string($payload['content_hash'])
                || preg_match('/^[a-f0-9]{64}$/D', $payload['content_hash']) !== 1
                || !is_string($payload['reason_code'])
                || preg_match('/^[A-Z][A-Z0-9_.:-]{2,79}$/D', $payload['reason_code']) !== 1
                || $payload['eligibility'] !== true
                || $payload['retroactivity'] !== true
                || $payload['subject'] !== true) {
                throw new \InvalidArgumentException('UC090 explicit human review evidence invalid.');
            }
        }
        return $payload;
    }

    public static function evidenceBytes(array $payload): string
    {
        if (($payload['action'] ?? null) !== 'upload') {
            throw new \InvalidArgumentException('UC090 only upload can contain private bytes.');
        }
        $bytes = base64_decode((string) ($payload['content_base64'] ?? ''), true);
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_EVIDENCE_BYTES
            || base64_encode($bytes) !== $payload['content_base64']) {
            throw new \InvalidArgumentException('UC090 private file too large or malformed.');
        }
        return $bytes;
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new \InvalidArgumentException('UC090 expected UUIDv4 request identity.');
        }
        return strtolower($value);
    }
}
