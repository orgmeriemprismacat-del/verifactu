<?php
declare(strict_types=1);

/**
 * UC-118: escape untrusted text only at the HTML rendering boundary.
 * Never alter the session's commercial snapshot or the accepted quote hash.
 */
final class Uc118GroupSummaryHtml
{
    public static function escape($value): string
    {
        if ($value === null) {
            return '';
        }
        if (!is_scalar($value) && !($value instanceof Stringable)) {
            throw new InvalidArgumentException('UC118_GROUP_SUMMARY_VALUE_INVALID');
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
