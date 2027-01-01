<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('CourseCheckoutToken.php');
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');

/** Select-only bridge from authenticated campus username to existing CURS. */
final class ExistingCoursePaymentAccess
{
    public const SECRETARY_COURSE_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.CURS, i.A_PAGAR, i.PAGAMENT,
       i.`INSC CURS`, i.TIPUS_INSC, i.TIPUS_DESC, i.VALID_DESC, i.ANY, i.MES
FROM inscripcions i
WHERE i.ID = ? AND i.`INSC CURS` IN ('0', '1', 'M')
  AND (
    (UPPER(COALESCE(i.`INSC CURS`, '')) <> 'R' AND UPPER(COALESCE(i.TIPUS_INSC, '')) <> 'R' AND UPPER(COALESCE(i.OBSERVACIONS, '')) NOT LIKE '%CURS REGAL%')
    OR (
      (SELECT COUNT(*) FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions) = 1
      AND EXISTS (SELECT 1 FROM regal g
                  WHERE BINARY g.CODI = BINARY i.pag_observacions
                    AND g.USAT = i.ID AND g.FACT_REL <=> i.FACTURA_RELACIONADA)
      AND i.A_PAGAR = 0
    )
  )
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID
                    AND other.`INSC CURS` IN ('0', '1', 'M'))
LIMIT 2
SQL;

    public const OWNED_COURSE_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.CURS, i.A_PAGAR, i.PAGAMENT,
       i.`INSC CURS`, i.TIPUS_INSC, i.TIPUS_DESC, i.VALID_DESC, i.ANY, i.MES
FROM inscripcions i
WHERE i.IDPAG = ? AND i.USUARI = ? AND i.USUARI <> '0'
  AND i.`INSC CURS` IN ('0', '1', 'M')
  AND (
    (UPPER(COALESCE(i.`INSC CURS`, '')) <> 'R' AND UPPER(COALESCE(i.TIPUS_INSC, '')) <> 'R' AND UPPER(COALESCE(i.OBSERVACIONS, '')) NOT LIKE '%CURS REGAL%')
    OR (
      (SELECT COUNT(*) FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions) = 1
      AND EXISTS (SELECT 1 FROM regal g
                  WHERE BINARY g.CODI = BINARY i.pag_observacions
                    AND g.USAT = i.ID AND g.FACT_REL <=> i.FACTURA_RELACIONADA)
      AND i.A_PAGAR = 0
    )
  )
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID
                    AND other.`INSC CURS` IN ('0', '1', 'M'))
LIMIT 2
SQL;

    public const COURSES_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.CURS, i.A_PAGAR, i.PAGAMENT,
       i.`INSC CURS`, i.TIPUS_INSC, i.TIPUS_DESC, i.VALID_DESC, i.ANY, i.MES,
       CASE WHEN EXISTS (SELECT 1 FROM inscripcions other
                         WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID
                    AND other.`INSC CURS` IN ('0', '1', 'M'))
            THEN 0 ELSE 1 END AS IDPAG_UNIQUE
FROM inscripcions i
WHERE i.USUARI = ? AND i.USUARI <> '0' AND i.`INSC CURS` IN ('0', '1', 'M')
  AND (
    (UPPER(COALESCE(i.`INSC CURS`, '')) <> 'R' AND UPPER(COALESCE(i.TIPUS_INSC, '')) <> 'R' AND UPPER(COALESCE(i.OBSERVACIONS, '')) NOT LIKE '%CURS REGAL%')
    OR (
      (SELECT COUNT(*) FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions) = 1
      AND EXISTS (SELECT 1 FROM regal g
                  WHERE BINARY g.CODI = BINARY i.pag_observacions
                    AND g.USAT = i.ID AND g.FACT_REL <=> i.FACTURA_RELACIONADA)
      AND i.A_PAGAR = 0
    )
  )
ORDER BY i.ANY DESC, i.MES DESC, i.CURS, i.ID DESC
SQL;

    public static function connect(): mysqli
    {
        $c = WebDatabaseConfig::read();
        $db = new mysqli($c['host'], $c['user'], $c['password'], $c['name'], $c['port']);
        if ($db->connect_errno || !$db->set_charset($c['charset'])) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        }
        return $db;
    }

    public static function idpag(mixed $raw): string
    {
        if (!is_string($raw) || preg_match('/^[1-9][0-9]*$/D', $raw) !== 1
            || (string) (int) $raw !== $raw) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        return $raw;
    }

    /** Do not use a Moodle numeric user ID or a DNI query parameter here. */
    public static function link(mysqli $db, string $username, mixed $rawIdpag): string
    {
        self::username($username);
        $idpag = self::idpag($rawIdpag);
        $stmt = $db->prepare(self::OWNED_COURSE_SQL);
        if ($stmt === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        try {
            if (!$stmt->bind_param('ss', $idpag, $username) || !$stmt->execute()
                || !$stmt->store_result() || $stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            $rows = self::rows($stmt);
            if (count($rows) !== 1) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            $row = $rows[0];
            self::assertPayable($row, $username);
            if ((string) $row['IDPAG'] !== $idpag) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            return PrismaPayUrls::url('/pagament/#' . CourseCheckoutToken::issue(
                (int) $idpag, (int) self::idpag((string) $row['ID'])
            ));
        } finally {
            $stmt->close();
        }
    }

    public static function courses(mysqli $db, string $username): array
    {
        self::username($username);
        $stmt = $db->prepare(self::COURSES_SQL);
        if ($stmt === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        try {
            if (!$stmt->bind_param('s', $username) || !$stmt->execute()) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            }
            $rows = self::rows($stmt, true);
            // SQL equality can be case/accent insensitive depending on the
            // WEB collation. It cannot authorize the campus course listing.
            // Always enforce literal account identity before rendering data.
            return array_values(array_filter($rows, static fn (array $row): bool =>
                self::ownerMatches($row['USUARI'] ?? null, $username)
            ));
        } finally {
            $stmt->close();
        }
    }

    /** Caller must first validate the live secretary's page permission. */
    public static function secretaryLink(mysqli $db, mixed $rawEnrollmentId): string
    {
        $id = self::idpag($rawEnrollmentId);
        $stmt = $db->prepare(self::SECRETARY_COURSE_SQL);
        if ($stmt === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        try {
            if (!$stmt->bind_param('s', $id) || !$stmt->execute()
                || !$stmt->store_result() || $stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            $rows = self::rows($stmt);
            if (count($rows) !== 1 || (string) $rows[0]['ID'] !== $id) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            self::assertPayable($rows[0]);
            return PrismaPayUrls::url('/pagament/#' . CourseCheckoutToken::issue(
                (int) self::idpag((string) $rows[0]['IDPAG']), (int) $id
            ));
        } finally {
            $stmt->close();
        }
    }

    public static function assertPayable(array $row, ?string $username = null): void
    {
        if ($username !== null) self::username($username);
        // The list must not advertise a link that its own token issuer
        // would reject. OWNED/SECRETARY SQL already enforce global uniqueness;
        // COURSES_SQL returns an explicit read-only eligibility flag.
        self::idpag((string) ($row['ID'] ?? ''));
        self::idpag((string) ($row['IDPAG'] ?? ''));
        if (array_key_exists('IDPAG_UNIQUE', $row)
            && !in_array($row['IDPAG_UNIQUE'], [1, '1'], true)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        if (($username !== null && !self::ownerMatches($row['USUARI'] ?? null, $username))
            || !in_array((string) ($row['INSC CURS'] ?? ''), ['0', '1', 'M'], true)
            || !in_array($row['TIPUS_INSC'] ?? null, [null, '', 'I', 'R'], true)
            || ((string) ($row['TIPUS_DESC'] ?? '') === '4'
                && (string) ($row['VALID_DESC'] ?? '') !== '1')) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        $total = self::cents($row['A_PAGAR'] ?? null);
        $paid = self::cents($row['PAGAMENT'] ?? null);
        if ($total <= 0 || $paid >= $total) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
    }

    /** Presentation only; this does not prove a bank settlement or invoice. */
    public static function balanceState(array $row): string
    {
        try {
            $total = self::cents($row['A_PAGAR'] ?? null);
            $paid = self::cents($row['PAGAMENT'] ?? null);
        } catch (RuntimeException $error) {
            return 'REVIEW';
        }
        return $paid >= $total ? 'NO_PENDING_AMOUNT' : 'PENDING';
    }

    /**
     * mysqli may return an INT owner as PHP int while Moodle's authenticated
     * username is always a string. Compare the *exact decimal/text bytes*
     * without SQL-coercion, trimming, uppercasing, or casting floats.
     */
    private static function ownerMatches(mixed $owner, string $username): bool
    {
        return (is_int($owner) || is_string($owner))
            && (string) $owner === $username;
    }

    private static function username(string $username): void
    {
        if ($username === '' || $username === '0' || strlen($username) > 100
            || preg_match('/[\x00-\x20\x7f]/', $username)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 401);
        }
    }

    private static function cents(mixed $amount): int
    {
        if ((!is_string($amount) && !is_int($amount))
            || preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', (string) $amount) !== 1) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        [$euros, $decimal] = array_pad(explode('.', (string) $amount), 2, '');
        return (int) $euros * 100 + (int) str_pad($decimal, 2, '0');
    }

    private static function rows(mysqli_stmt $stmt, bool $withUniqueness = false): array
    {
        if ($withUniqueness) {
            $bound = $stmt->bind_result($id, $idpag, $owner, $course, $total, $paid,
                $state, $type, $discount, $valid, $year, $month, $unique);
        } else {
            $bound = $stmt->bind_result($id, $idpag, $owner, $course, $total, $paid,
                $state, $type, $discount, $valid, $year, $month);
        }
        if (!$bound) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        $rows = [];
        while (($fetched = $stmt->fetch()) === true) {
            $row = ['ID' => $id, 'IDPAG' => $idpag, 'USUARI' => $owner, 'CURS' => $course,
                'A_PAGAR' => $total, 'PAGAMENT' => $paid, 'INSC CURS' => $state,
                'TIPUS_INSC' => $type, 'TIPUS_DESC' => $discount, 'VALID_DESC' => $valid,
                'ANY' => $year, 'MES' => $month];
            if ($withUniqueness) $row['IDPAG_UNIQUE'] = $unique;
            $rows[] = $row;
        }
        if ($fetched === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        return $rows;
    }
}
