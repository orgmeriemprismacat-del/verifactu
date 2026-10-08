<?php

final class GroupedPaymentLegacyCompatibility
{
    public static function isAllowed(?DateTimeImmutable $now = null): bool
    {
        $enabled = filter_var(
            getenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        );
        if (!$enabled) {
            return false;
        }

        $untilRaw = trim((string) (
            getenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL') ?: ''
        ));
        if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $untilRaw) !== 1) {
            return false;
        }

        $timezone = new DateTimeZone('Europe/Madrid');
        $until = DateTimeImmutable::createFromFormat('!Y-m-d', $untilRaw, $timezone);
        if (!$until instanceof DateTimeImmutable
            || $until->format('Y-m-d') !== $untilRaw
        ) {
            return false;
        }

        $today = ($now ?? new DateTimeImmutable('now', $timezone))
            ->setTimezone($timezone)
            ->format('Y-m-d');

        return $today <= $untilRaw;
    }

    public static function isTokenAllowed(
        string $token,
        ?DateTimeImmutable $now = null
    ): bool {
        $token = trim($token);
        if ($token === ''
            || strlen($token) > 2048
            || !self::isAllowed($now)
        ) {
            return false;
        }

        $configured = trim((string) (
            getenv('GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST') ?: ''
        ));
        if ($configured === '') {
            return false;
        }

        $hash = hash('sha256', $token);
        $entries = preg_split('/[\s,;]+/', strtolower($configured)) ?: [];
        foreach ($entries as $entry) {
            $entry = trim($entry);
            if (preg_match('/^[a-f0-9]{64}$/D', $entry) !== 1) {
                continue;
            }

            if (hash_equals($entry, $hash)) {
                return true;
            }
        }

        return false;
    }
}
