<?php
declare(strict_types=1);

require_once __DIR__ . '/ExistingCoursePaymentAccess.php';

/**
 * UC106: keep the ORIGINAL automatic Moodle.username ↔ inscripcions.USUARI.
 * The username must come exclusively from the live Moodle server-side session.
 * No new per-enrollment VERIFIED table, manual secretary verification, DNI
 * supplied by the browser, or Moodle numerical user.id is required.
 *
 * MySQL's numeric/case-insensitive comparison is only a candidate filter.
 * Exact PHP comparison of WEB.USUARI to Moodle.username is mandatory.
 */
final class Uc106VerifiedCampusAccess
{
    // Alias retained so existing consumers can keep calling this adapter.
    public const COURSES_SQL = ExistingCoursePaymentAccess::COURSES_SQL;
    public const PAYABLE_SQL = ExistingCoursePaymentAccess::OWNED_COURSE_SQL;

    public const CONFIRMATION_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.CURS, i.A_PAGAR, i.PAGAMENT,
       i.`INSC CURS`, i.TIPUS_INSC, i.TIPUS_DESC, i.VALID_DESC, i.ANY, i.MES
FROM inscripcions i
WHERE i.ID = ? AND i.USUARI = ? AND i.USUARI <> 0
  AND i.`INSC CURS` IN ('0', '1')
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2
SQL;

    /** @return list<array<string,mixed>> */
    public static function courses(mysqli $db, array $principal): array
    {
        $username = self::principalUsername($principal);
        // ExistingCoursePaymentAccess checks literal PHP owner identity after
        // SQL candidate selection, even with nonbinary MySQL collations.
        return ExistingCoursePaymentAccess::courses($db, $username);
    }

    /** Preserve the original enrollment and IDPAG. A handoff is not payment. */
    public static function link(mysqli $db, array $principal, mixed $rawIdpag): string
    {
        $username = self::principalUsername($principal);
        return ExistingCoursePaymentAccess::link($db, $username, $rawIdpag);
    }

    /**
     * UC107 rechecks the *same original automatic ownership* under its WEB
     * transaction lock, independently of confirmation eligibility.
     */
    public static function assertBoundEnrollment(
        mysqli $db, array $principal, mixed $rawId, bool $lockForUpdate = false
    ): void {
        $username = self::principalUsername($principal);
        $id = ExistingCoursePaymentAccess::idpag($rawId);
        $sql = self::CONFIRMATION_SQL . ($lockForUpdate ? "\nFOR UPDATE" : '');
        $stmt = $db->prepare($sql);
        if ($stmt === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        try {
            if (!$stmt->bind_param('ss', $id, $username) || !$stmt->execute()
                || !$stmt->store_result()) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            }
            if ($stmt->num_rows !== 1
                || !$stmt->bind_result($rowId, $idpag, $owner, $course, $total,
                    $paid, $state, $type, $discount, $valid, $year, $month)) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            if ($stmt->fetch() !== true || (string) $rowId !== $id
                || !self::ownerMatches($owner, $username)
                || !in_array((string) $state, ['0', '1'], true)
                || !in_array($type, [null, '', 'I', 'R', 'T'], true)) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            ExistingCoursePaymentAccess::idpag((string) $idpag);
        } finally {
            $stmt->close();
        }
    }

    private static function principalUsername(array $principal): string
    {
        $origin = $principal['origin'] ?? null;
        $id = $principal['user_id'] ?? null;
        $username = $principal['username'] ?? null;
        $parts = is_string($origin) ? parse_url($origin) : false;
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || !is_string($parts['host'] ?? null) || $parts['host'] === ''
            || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || !is_string($id) || preg_match('/^[1-9][0-9]*$/D', $id) !== 1
            || (string) (int) $id !== $id
            || !is_string($username) || preg_match('/^[1-9][0-9]*$/D', $username) !== 1
            || (string) (int) $username !== $username) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 401);
        }
        return $username;
    }

    private static function ownerMatches(mixed $owner, string $username): bool
    {
        return (is_int($owner) || is_string($owner))
            && (string) $owner === $username;
    }
}
