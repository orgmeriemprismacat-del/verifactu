<?php
declare(strict_types=1);

final class IntranetPendingNoticeObservationPolicy
{
    public const MAX_BYTES = 16384;

    public static function mayWrite(mixed $roles, string $acl): bool
    {
        if (!is_array($roles)) return false;
        $valid = static fn ($value): bool => (is_string($value) || is_int($value))
            && preg_match('/^[1-9][0-9]{0,9}$/D', (string)$value) === 1
            && (float)$value <= 2147483647;
        $allowed = array_map('trim', explode('|', $acl));
        foreach ($roles as $role) {
            if ($valid($role) && in_array((string)$role, array_filter($allowed, $valid), true)) return true;
        }
        return false;
    }

    public static function version(?string $observations): string
    {
        // Compare the exact stored bytes, including whitespace and NULL vs empty.
        return hash('sha256', $observations === null ? "\x00" : "\x01" . $observations);
    }

    public static function input(array $input): array
    {
        $keys = array_keys($input);
        sort($keys);
        if ($keys !== ['any','curs','id_insc','mes','observacions','version']) {
            throw new RuntimeException('NOTICE_OBSERVATIONS_INPUT_INVALID', 422);
        }
        $id = $input['id_insc'];
        if ((!is_int($id) && !is_string($id))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string)$id) !== 1
            || (float)$id > 2147483647
            || !is_string($input['curs']) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D', $input['curs']) !== 1
            || str_contains($input['curs'], '0')
            || (!is_int($input['any']) && !is_string($input['any']))
            || preg_match('/^20[0-9]{2}$/D', (string)$input['any']) !== 1
            || !is_string($input['mes']) || preg_match('/^[A-Za-z0-9._-]{1,24}$/D', $input['mes']) !== 1
            || !is_string($input['version']) || preg_match('/^[a-f0-9]{64}$/D', $input['version']) !== 1
            || !is_string($input['observacions']) || strlen($input['observacions']) > self::MAX_BYTES
            || preg_match('//u', $input['observacions']) !== 1
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $input['observacions']) !== 0) {
            throw new RuntimeException('NOTICE_OBSERVATIONS_INPUT_INVALID', 422);
        }
        $input['id_insc'] = (int)$id;
        $input['any'] = (int)$input['any'];
        return $input;
    }

    public static function assertFits(string $value, int $maxChars, int $maxBytes): void
    {
        if ($maxChars < 1 || $maxBytes < 1) throw new RuntimeException('NOTICE_OBSERVATIONS_SCHEMA_UNAVAILABLE', 503);
        $count = preg_match_all('/./us', $value);
        if ($count === false || $count > $maxChars || strlen($value) > $maxBytes) {
            throw new RuntimeException('NOTICE_OBSERVATIONS_TOO_LONG', 422);
        }
    }

    public static function assertCurrent(?string $current, string $version): void
    {
        if (!hash_equals(self::version($current), $version)) {
            throw new RuntimeException('NOTICE_OBSERVATIONS_CONFLICT', 409);
        }
    }
}
