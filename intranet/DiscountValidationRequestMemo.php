<?php

declare(strict_types=1);

/** Pure session memo checks; SIF responses must already be authenticated by the caller. */
final class DiscountValidationRequestMemo
{
    public static function record(string $requestId, string $actorId, int $idInsc,
        int $verificat, string $message, bool $requiresSif): array
    {
        if ($requestId === '' || $actorId === '' || $idInsc < 1 || !in_array($verificat, [0, 1], true)) {
            throw new RuntimeException('Invalid discount validation memo context', 409);
        }
        return compact('requestId', 'actorId', 'idInsc', 'verificat', 'message', 'requiresSif');
    }

    public static function assertBinding(mixed $cached, string $requestId, string $actorId,
        int $idInsc, int $verificat): void
    {
        if (!is_array($cached) || !isset($cached['requestId'], $cached['actorId'],
            $cached['idInsc'], $cached['verificat'], $cached['message'], $cached['requiresSif'])
            || !is_string($cached['requestId']) || !is_string($cached['actorId'])
            || $actorId === '' || !hash_equals($requestId, $cached['requestId'])
            || !hash_equals($actorId, $cached['actorId'])
            || $cached['idInsc'] !== $idInsc || $cached['verificat'] !== $verificat
            || !is_string($cached['message']) || !is_bool($cached['requiresSif'])) {
            throw new RuntimeException('Discount validation requestId binding mismatch', 409);
        }
    }

    public static function assertCommitted(array $decision, string $requestId,
        int $idInsc, int $desiredValidDesc): void
    {
        if (($decision['tracked'] ?? false) !== true
            || ($decision['request_id'] ?? null) !== $requestId
            || ($decision['id_insc'] ?? null) !== $idInsc
            || ($decision['desired_valid_desc'] ?? null) !== $desiredValidDesc
            || ($decision['state'] ?? '') !== 'COMMITTED'
            || ($decision['should_apply_legacy'] ?? true) !== false) {
            throw new RuntimeException('USOC decision is not durably reconciled', 409);
        }
    }

    public static function replayMessage(mixed $cached, string $requestId, string $actorId,
        int $idInsc, int $verificat, array $decision): string
    {
        self::assertBinding($cached, $requestId, $actorId, $idInsc, $verificat);
        if ($cached['requiresSif']) {
            self::assertCommitted($decision, $requestId, $idInsc, $verificat === 1 ? 1 : 2);
        } elseif (($decision['tracked'] ?? true) !== false) {
            throw new RuntimeException('Discount tracking changed since memo creation', 409);
        }
        return $cached['message'];
    }
}
