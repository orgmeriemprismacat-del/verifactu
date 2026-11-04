<?php
declare(strict_types=1);

/**
 * Human-readable, HTML-safe description for the internal WEB enrollment mail.
 * A canonical coupon is issued by the server PriceGuard, not by the browser.
 * This formatter does not decide money, eligibility, billing or fiscal text.
 */
final class CoursePromotionMailDescription
{
    public static function unique(string $canonical): string
    {
        $parts = explode('|', $canonical);
        if (count($parts) !== 3 || !self::isCode($parts[0])) {
            throw new RuntimeException('COURSE_PROMOTION_EMAIL_INVALID');
        }
        [$code, $display, $mode] = $parts;
        $escaped = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        if ($mode === '0') {
            $percent = self::percentage($display);
            return '<p><strong>Codi promocional d\'un ' . $percent
                . '%:</strong> ' . $escaped . '</p>';
        }
        $amount = self::money($display);
        if ($mode === '1') {
            if ($amount === '0.00') {
                throw new RuntimeException('COURSE_PROMOTION_EMAIL_INVALID');
            }
            return '<p><strong>Codi promocional de ' . $amount
                . '€:</strong> ' . $escaped . '</p>';
        }
        if ($mode === '2') {
            return '<p><strong>Codi promocional amb preu final de ' . $amount
                . '€:</strong> ' . $escaped . '</p>';
        }
        throw new RuntimeException('COURSE_PROMOTION_EMAIL_INVALID');
    }

    public static function meeting(string $canonical): string
    {
        $parts = explode('|', $canonical);
        if (count($parts) !== 3 || !self::isCode($parts[0])
            || !self::isCode($parts[2])) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_EMAIL_INVALID');
        }
        try {
            $percent = self::percentage($parts[1]);
        } catch (RuntimeException) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_EMAIL_INVALID');
        }
        $code = htmlspecialchars($parts[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<p><strong>Codi descompte del ' . $percent
            . '% per una trobada:</strong> ' . $code . '</p>';
    }

    private static function isCode(string $code): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $code) === 1;
    }

    private static function percentage(string $value): int
    {
        if (preg_match('/^[1-9][0-9]{0,2}$/D', $value) !== 1
            || (int) $value > 100) {
            throw new RuntimeException('COURSE_PROMOTION_EMAIL_INVALID');
        }
        return (int) $value;
    }

    private static function money(string $value): string
    {
        if (preg_match('/^(0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $value) !== 1) {
            throw new RuntimeException('COURSE_PROMOTION_EMAIL_INVALID');
        }
        return $value;
    }
}
