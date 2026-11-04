<?php
declare(strict_types=1);

/**
 * UC-118: escape untrusted text only at the HTML rendering boundary.
 * Never alter the session's commercial snapshot or the accepted quote hash.
 */
final class Uc118GroupSummaryHtml
{
    /**
     * Replace the legacy dates label (fed by GET text) with the exact WEB
     * academic edition that will be bound to the confirmation bearer.
     * The returned HTML must show authoritative dates, hours and resolution;
     * never let free-form browser dates masquerade as server-confirmed data.
     *
     * @param array{0:string,1:string,2:int|float|string,3:?string} $academic
     */
    public static function withAuthoritativeAcademicDates(
        string $html, string $legacyDateText, array $academic
    ): string {
        if (!array_is_list($academic) || count($academic) !== 4
            || !is_string($academic[0]) || $academic[0] === ''
            || !is_string($academic[1]) || $academic[1] === ''
            || !(is_string($academic[2]) || is_int($academic[2]) || is_float($academic[2]))
            || ($academic[3] !== null && !is_string($academic[3]))) {
            throw new DomainException('UC118_GROUP_SUMMARY_ACADEMIC_INVALID');
        }
        // The legacy renderer uses ENT_QUOTES without ENT_SUBSTITUTE here.
        // An absent/changed/duplicated target fails closed rather than silently
        // appending a second, contradictory set of dates to the summary.
        $old = '<p>Dates: <strong>'
            . htmlspecialchars($legacyDateText, ENT_QUOTES, 'UTF-8')
            . '</strong></p>';
        if (substr_count($html, $old) !== 1) {
            throw new DomainException('UC118_GROUP_SUMMARY_ACADEMIC_MARKUP_CHANGED');
        }
        $new = '<p>Inici del curs: <strong>' . self::escape(self::longCatalanDate($academic[0])) . '</strong></p>'
            . '<p>Final del curs: <strong>' . self::escape(self::longCatalanDate($academic[1])) . '</strong></p>'
            . '<p>Durada: <strong>' . self::escape($academic[2]) . ' hores</strong></p>';
        if ($academic[3] !== null && $academic[3] !== '') {
            $new .= '<p>Resolució: <strong>' . self::escape(self::longCatalanDate($academic[3])) . '</strong></p>';
        }
        return str_replace($old, $new, $html);
    }

    /**
     * Academic dates come from the authoritative WEB reader, never from GET.
     * Reuse PrisMa's original Date.php month names for HTML only; never
     * change the values stored in the accepted academic offer.
     */
    private static function longCatalanDate(string $value): string
    {
        $date = substr($value, 0, 10);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D', $date)
            || $parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new DomainException('UC118_GROUP_SUMMARY_ACADEMIC_INVALID');
        }
        require_once PrismaWebLayout::path('Date.php');
        // Original Date::getDataLlarga returns "del 2027".
        // The desired public style is "de 2027".
        return str_replace(' del ', ' de ', (new Date($date))->getDataLlarga());
    }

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
