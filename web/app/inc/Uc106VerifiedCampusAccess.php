<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/ExistingCoursePaymentAccess.php');

/**
 * UC-106 historical Moodle→WEB owner bridge.
 *
 * The legacy class name remains for callers including UC-107; authorization
 * is NOT a manually VERIFIED binding. Moodle authentication is enforced by
 * CampusPaymentSession; its canonical username corresponds to WEB.USUARI.
 * Never reinterpret Moodle.user.id as WEB.USUARI, or accept browser identity.
 * No migration, backfill, writes, or Secretary verification are involved.
 *
 * DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02
 */
final class Uc106VerifiedCampusAccess
{
    /** UC107 reads the original enrollment under its existing WEB transaction. */
    public const CONFIRMATION_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.`INSC CURS`, i.TIPUS_INSC
FROM inscripcions i
WHERE i.ID = ? AND i.USUARI = ? AND i.USUARI <> 0
  AND i.`INSC CURS` IN ('0', '1')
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
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2
SQL;

    /** @return list<array<string,mixed>> Only the original WEB course columns. */
    public static function courses(mysqli $db, array $principal): array
    {
        return ExistingCoursePaymentAccess::courses($db, self::username($principal));
    }

    /** An HMAC handoff for the existing IDPAG, never an authorization to charge. */
    public static function link(mysqli $db, array $principal, mixed $rawIdpag): string
    {
        return ExistingCoursePaymentAccess::link(
            $db, self::username($principal), $rawIdpag
        );
    }

    /**
     * UC107: recheck the original enrollment and literal WEB owner before V2.
     * With lockForUpdate=true this SELECT runs inside the issuer's InnoDB
     * transaction, before the receipt/audit are written.
     */
    public static function assertBoundEnrollment(
        mysqli $db, array $principal, mixed $rawId, bool $lockForUpdate = false
    ): void {
        $username = self::username($principal);
        $id = ExistingCoursePaymentAccess::idpag($rawId);
        $sql = self::CONFIRMATION_SQL . ($lockForUpdate ? "\nFOR UPDATE" : '');
        $stmt = $db->prepare($sql);
        if ($stmt === false) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        }
        try {
            if (!$stmt->bind_param('ss', $id, $username)
                || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            }
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            if (!$stmt->bind_result($actualId, $idpag, $owner, $state, $type)
                || $stmt->fetch() !== true) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            }
            // MySQL may coerce INT comparison (or use a CI collation). Recheck
            // the exact bytes of the stored owner without float conversions.
            if ((string) $actualId !== $id
                || (!is_int($owner) && !is_string($owner))
                || (string) $owner !== $username
                || !in_array((string) $state, ['0', '1'], true)
                || !in_array($type, [null, '', 'I', 'R', 'T'], true)) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            ExistingCoursePaymentAccess::idpag((string) $idpag);
        } finally {
            $stmt->close();
        }
    }

    /**
     * The live authenticated Moodle username is the historical owner key.
     * Accept only canonical positive decimal account keys: the old PHP 'd'
     * binding can collapse identifiers through float coercion, 01 or 1e2.
     * Moodle.user.id is checked as a principal property for auditing only.
     */
    private static function username(array $principal): string
    {
        $origin = $principal['origin'] ?? null;
        $moodleId = $principal['user_id'] ?? null;
        $username = $principal['username'] ?? null;
        $parts = is_string($origin) ? parse_url($origin) : false;
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || !is_string($parts['host'] ?? null) || $parts['host'] === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])
            || $origin !== 'https://' . $parts['host']
            || !is_string($moodleId)
            || preg_match('/^[1-9][0-9]*$/D', $moodleId) !== 1
            || (string) (int) $moodleId !== $moodleId
            || !is_string($username)
            || preg_match('/^[1-9][0-9]*$/D', $username) !== 1
            || (string) (int) $username !== $username) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 401);
        }
        return $username;
    }
}
