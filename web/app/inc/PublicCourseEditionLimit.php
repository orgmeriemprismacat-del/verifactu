<?php
declare(strict_types=1);

/**
 * Validate the legacy params.VALOR for "limit-editions".
 *
 * A MySQL prepared-statement LIMIT marker must receive an integer,
 * not a floating point bind ("d"). Never synthesize a default if
 * the migrated parameter is missing or invalid.
 */
final class PublicCourseEditionLimit
{
    public static function parse($raw): int
    {
        if (!is_string($raw) && !is_int($raw)) {
            throw new RuntimeException('WEB_COURSE_EDITION_LIMIT_INVALID', 714);
        }

        $digits = trim((string) $raw);
        if ($digits === '' || !ctype_digit($digits)) {
            throw new RuntimeException('WEB_COURSE_EDITION_LIMIT_INVALID', 714);
        }

        // Accept zero-padded legacy values, without accepting zero itself.
        $normalized = ltrim($digits, '0');
        if ($normalized === '') {
            throw new RuntimeException('WEB_COURSE_EDITION_LIMIT_INVALID', 714);
        }

        $limit = filter_var($normalized, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($limit === false) {
            throw new RuntimeException('WEB_COURSE_EDITION_LIMIT_INVALID', 714);
        }
        return $limit;
    }
}
