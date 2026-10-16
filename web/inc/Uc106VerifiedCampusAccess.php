<?php
declare(strict_types=1);

require_once __DIR__ . '/ExistingCoursePaymentAccess.php';

/**
 * UC-106: enrollment-specific, explicitly verified Moodle account binding.
 *
 * WEB.USUARI is derived from document digits by the legacy writer. It is NOT
 * Moodle user.id and cannot by itself establish identity. No DNI, email,
 * username normalization, inferred mapping or browser-supplied identity.
 *
 * Missing/revoked/unverified binding => fail closed. All operations SELECT.
 */
final class Uc106VerifiedCampusAccess
{
    public const COURSES_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.CURS, i.A_PAGAR, i.PAGAMENT,
       i.`INSC CURS`, i.TIPUS_INSC, i.TIPUS_DESC, i.VALID_DESC, i.ANY, i.MES,
       CASE WHEN EXISTS (SELECT 1 FROM inscripcions other
                         WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
            THEN 0 ELSE 1 END AS IDPAG_UNIQUE,
       b.MOODLE_ORIGIN, b.MOODLE_USER_ID, b.WEB_OWNER_SNAPSHOT, b.IDPAG_SNAPSHOT
FROM inscripcions i
JOIN uc106_campus_enrollment_binding b ON b.ENROLLMENT_ID = i.ID
  AND b.IDPAG_SNAPSHOT = i.IDPAG
  AND BINARY CAST(i.USUARI AS CHAR) = BINARY b.WEB_OWNER_SNAPSHOT
WHERE BINARY b.MOODLE_ORIGIN = BINARY ? AND b.MOODLE_USER_ID = ?
  AND b.STATUS = 'VERIFIED' AND b.VERIFIED_AT IS NOT NULL AND b.REVOKED_AT IS NULL
  AND b.VERIFIED_BY IS NOT NULL AND b.VERIFIED_BY <> ''
  AND b.VERIFICATION_REF_SHA256 REGEXP '^[a-f0-9]{64}
  AND i.USUARI <> 0 AND i.`INSC CURS` IN ('0', '1', 'M')
ORDER BY i.ANY DESC, i.MES DESC, i.CURS, i.ID DESC
SQL;

    public const PAYABLE_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.CURS, i.A_PAGAR, i.PAGAMENT,
       i.`INSC CURS`, i.TIPUS_INSC, i.TIPUS_DESC, i.VALID_DESC, i.ANY, i.MES,
       b.MOODLE_ORIGIN, b.MOODLE_USER_ID, b.WEB_OWNER_SNAPSHOT, b.IDPAG_SNAPSHOT
FROM inscripcions i
JOIN uc106_campus_enrollment_binding b ON b.ENROLLMENT_ID = i.ID
  AND b.IDPAG_SNAPSHOT = i.IDPAG
  AND BINARY CAST(i.USUARI AS CHAR) = BINARY b.WEB_OWNER_SNAPSHOT
WHERE i.IDPAG = ? AND BINARY b.MOODLE_ORIGIN = BINARY ?
  AND b.MOODLE_USER_ID = ? AND b.STATUS = 'VERIFIED'
  AND b.VERIFIED_AT IS NOT NULL AND b.REVOKED_AT IS NULL
  AND i.USUARI <> 0
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2
SQL;

    public const CONFIRMATION_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.CURS, i.A_PAGAR, i.PAGAMENT,
       i.`INSC CURS`, i.TIPUS_INSC, i.TIPUS_DESC, i.VALID_DESC, i.ANY, i.MES,
       b.MOODLE_ORIGIN, b.MOODLE_USER_ID, b.WEB_OWNER_SNAPSHOT, b.IDPAG_SNAPSHOT
FROM inscripcions i
JOIN uc106_campus_enrollment_binding b ON b.ENROLLMENT_ID = i.ID
  AND b.IDPAG_SNAPSHOT = i.IDPAG
  AND BINARY CAST(i.USUARI AS CHAR) = BINARY b.WEB_OWNER_SNAPSHOT
WHERE i.ID = ? AND BINARY b.MOODLE_ORIGIN = BINARY ?
  AND b.MOODLE_USER_ID = ? AND b.STATUS = 'VERIFIED'
  AND b.VERIFIED_AT IS NOT NULL AND b.REVOKED_AT IS NULL
  AND i.USUARI <> 0 AND i.`INSC CURS` IN ('0','1')
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2
SQL;

    /**
     * @param array{origin:string,user_id:string,username:string} $principal
     * @return list<array<string,mixed>> Academic fields only, no binding metadata.
     */
    public static function courses(mysqli $db, array $principal): array
    {
        [$origin, $id] = self::principal($principal);
        $rows = self::select($db, self::COURSES_SQL, 'ss', [$origin, $id], true);
        return array_values(array_map(static function (array $row) use ($origin, $id): array {
            self::assertBinding($row, $origin, $id);
            return self::withoutBindingMetadata($row);
        }, $rows));
    }

    /** A token merely grants access to the existing CURS checkout. No charge. */
    public static function link(mysqli $db, array $principal, mixed $rawIdpag): string
    {
        [$origin, $id] = self::principal($principal);
        $idpag = ExistingCoursePaymentAccess::idpag($rawIdpag);
        $rows = self::select($db, self::PAYABLE_SQL, 'sss', [$idpag, $origin, $id]);
        if (count($rows) !== 1) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        $row = $rows[0];
        self::assertBinding($row, $origin, $id);
        if ((string) $row['IDPAG'] !== $idpag) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::assertPayable($row);
        return PrismaPayUrls::url('/pagament/#' . CourseCheckoutToken::issue(
            (int) $idpag, (int) ExistingCoursePaymentAccess::idpag((string) $row['ID'])
        ));
    }

    /**
     * Optional cross-UC safeguard: check the same binding before UC-107 portal
     * confirmation recovery. The UC-107 issuer still independently checks the
     * confirmation rights and must not infer a Moodle mapping from username.
     */
    public static function assertBoundEnrollment(mysqli $db, array $principal, mixed $rawId): void
    {
        [$origin, $id] = self::principal($principal);
        $enrollmentId = ExistingCoursePaymentAccess::idpag($rawId);
        $rows = self::select($db, self::CONFIRMATION_SQL, 'sss',
            [$enrollmentId, $origin, $id]);
        if (count($rows) !== 1) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        $row = $rows[0];
        self::assertBinding($row, $origin, $id);
        if ((string) $row['ID'] !== $enrollmentId
            || !in_array($row['TIPUS_INSC'] ?? null, [null, '', 'I', 'R', 'T'], true)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::idpag((string) $row['IDPAG']);
    }

    /** Trust only the live server-side Moodle session, not a request parameter. */
    private static function principal(array $principal): array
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
            || !is_string($username) || $username === '' || $username === '0'
            || strlen($username) > 100 || trim($username) !== $username
            || preg_match('/[\x00-\x20\x7f]/', $username)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 401);
        }
        return [$origin, $id];
    }

    private static function assertBinding(array $row, string $origin, string $id): void
    {
        $owner = $row['USUARI'] ?? null;
        $ownerText = (is_string($owner) || is_int($owner)) ? (string) $owner : '';
        $snapshot = $row['_WEB_OWNER_SNAPSHOT'] ?? null;
        $storedOrigin = $row['_MOODLE_ORIGIN'] ?? null;
        $storedId = $row['_MOODLE_USER_ID'] ?? null;
        $idpag = $row['IDPAG'] ?? null;
        $boundIdpag = $row['_IDPAG_SNAPSHOT'] ?? null;
        if (!is_string($snapshot) || $snapshot === '' || $snapshot === '0'
            || !is_string($storedOrigin) || !hash_equals($origin, $storedOrigin)
            || (!is_string($storedId) && !is_int($storedId))
            || (string) $storedId !== $id
            || !hash_equals($snapshot, $ownerText)
            || (!is_int($idpag) && !is_string($idpag))
            || (!is_int($boundIdpag) && !is_string($boundIdpag))
            || (string) $idpag !== (string) $boundIdpag) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::idpag((string) ($row['ID'] ?? ''));
        ExistingCoursePaymentAccess::idpag((string) $idpag);
    }

    private static function withoutBindingMetadata(array $row): array
    {
        foreach (['_MOODLE_ORIGIN', '_MOODLE_USER_ID',
                 '_WEB_OWNER_SNAPSHOT', '_IDPAG_SNAPSHOT'] as $key) {
            unset($row[$key]);
        }
        return $row;
    }

    /** @return list<array<string,mixed>> */
    private static function select(
        mysqli $db, string $sql, string $types, array $parameters, bool $listing = false
    ): array {
        $stmt = $db->prepare($sql);
        if ($stmt === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        try {
            if (!$stmt->bind_param($types, ...$parameters) || !$stmt->execute()
                || !$stmt->store_result()) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            }
            if (!$listing && $stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            if ($listing) {
                $bound = $stmt->bind_result($rowId, $idpag, $owner, $course, $total, $paid,
                    $state, $type, $discount, $valid, $year, $month, $unique,
                    $origin, $userId, $ownerSnapshot, $idpagSnapshot);
            } else {
                $bound = $stmt->bind_result($rowId, $idpag, $owner, $course, $total, $paid,
                    $state, $type, $discount, $valid, $year, $month,
                    $origin, $userId, $ownerSnapshot, $idpagSnapshot);
            }
            if (!$bound) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            $result = [];
            while (($fetched = $stmt->fetch()) === true) {
                $row = [
                    'ID' => $rowId, 'IDPAG' => $idpag, 'USUARI' => $owner,
                    'CURS' => $course, 'A_PAGAR' => $total, 'PAGAMENT' => $paid,
                    'INSC CURS' => $state, 'TIPUS_INSC' => $type,
                    'TIPUS_DESC' => $discount, 'VALID_DESC' => $valid,
                    'ANY' => $year, 'MES' => $month,
                    '_MOODLE_ORIGIN' => $origin, '_MOODLE_USER_ID' => $userId,
                    '_WEB_OWNER_SNAPSHOT' => $ownerSnapshot,
                    '_IDPAG_SNAPSHOT' => $idpagSnapshot,
                ];
                if ($listing) $row['IDPAG_UNIQUE'] = $unique;
                $result[] = $row;
            }
            if ($fetched === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            return $result;
        } finally {
            $stmt->close();
        }
    }
}

  AND i.USUARI <> 0 AND i.`INSC CURS` IN ('0', '1', 'M')
ORDER BY i.ANY DESC, i.MES DESC, i.CURS, i.ID DESC
SQL;

    public const PAYABLE_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.CURS, i.A_PAGAR, i.PAGAMENT,
       i.`INSC CURS`, i.TIPUS_INSC, i.TIPUS_DESC, i.VALID_DESC, i.ANY, i.MES,
       b.MOODLE_ORIGIN, b.MOODLE_USER_ID, b.WEB_OWNER_SNAPSHOT, b.IDPAG_SNAPSHOT
FROM inscripcions i
JOIN uc106_campus_enrollment_binding b ON b.ENROLLMENT_ID = i.ID
  AND b.IDPAG_SNAPSHOT = i.IDPAG
  AND BINARY CAST(i.USUARI AS CHAR) = BINARY b.WEB_OWNER_SNAPSHOT
WHERE i.IDPAG = ? AND BINARY b.MOODLE_ORIGIN = BINARY ?
  AND b.MOODLE_USER_ID = ? AND b.STATUS = 'VERIFIED'
  AND b.VERIFIED_AT IS NOT NULL AND b.REVOKED_AT IS NULL
  AND b.VERIFIED_BY IS NOT NULL AND b.VERIFIED_BY <> ''
  AND b.VERIFICATION_REF_SHA256 REGEXP '^[a-f0-9]{64}
  AND i.USUARI <> 0
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2
SQL;

    public const CONFIRMATION_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.CURS, i.A_PAGAR, i.PAGAMENT,
       i.`INSC CURS`, i.TIPUS_INSC, i.TIPUS_DESC, i.VALID_DESC, i.ANY, i.MES,
       b.MOODLE_ORIGIN, b.MOODLE_USER_ID, b.WEB_OWNER_SNAPSHOT, b.IDPAG_SNAPSHOT
FROM inscripcions i
JOIN uc106_campus_enrollment_binding b ON b.ENROLLMENT_ID = i.ID
  AND b.IDPAG_SNAPSHOT = i.IDPAG
  AND BINARY CAST(i.USUARI AS CHAR) = BINARY b.WEB_OWNER_SNAPSHOT
WHERE i.ID = ? AND BINARY b.MOODLE_ORIGIN = BINARY ?
  AND b.MOODLE_USER_ID = ? AND b.STATUS = 'VERIFIED'
  AND b.VERIFIED_AT IS NOT NULL AND b.REVOKED_AT IS NULL
  AND i.USUARI <> 0 AND i.`INSC CURS` IN ('0','1')
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2
SQL;

    /**
     * @param array{origin:string,user_id:string,username:string} $principal
     * @return list<array<string,mixed>> Academic fields only, no binding metadata.
     */
    public static function courses(mysqli $db, array $principal): array
    {
        [$origin, $id] = self::principal($principal);
        $rows = self::select($db, self::COURSES_SQL, 'ss', [$origin, $id], true);
        return array_values(array_map(static function (array $row) use ($origin, $id): array {
            self::assertBinding($row, $origin, $id);
            return self::withoutBindingMetadata($row);
        }, $rows));
    }

    /** A token merely grants access to the existing CURS checkout. No charge. */
    public static function link(mysqli $db, array $principal, mixed $rawIdpag): string
    {
        [$origin, $id] = self::principal($principal);
        $idpag = ExistingCoursePaymentAccess::idpag($rawIdpag);
        $rows = self::select($db, self::PAYABLE_SQL, 'sss', [$idpag, $origin, $id]);
        if (count($rows) !== 1) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        $row = $rows[0];
        self::assertBinding($row, $origin, $id);
        if ((string) $row['IDPAG'] !== $idpag) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::assertPayable($row);
        return PrismaPayUrls::url('/pagament/#' . CourseCheckoutToken::issue(
            (int) $idpag, (int) ExistingCoursePaymentAccess::idpag((string) $row['ID'])
        ));
    }

    /**
     * Optional cross-UC safeguard: check the same binding before UC-107 portal
     * confirmation recovery. The UC-107 issuer still independently checks the
     * confirmation rights and must not infer a Moodle mapping from username.
     */
    public static function assertBoundEnrollment(mysqli $db, array $principal, mixed $rawId): void
    {
        [$origin, $id] = self::principal($principal);
        $enrollmentId = ExistingCoursePaymentAccess::idpag($rawId);
        $rows = self::select($db, self::CONFIRMATION_SQL, 'sss',
            [$enrollmentId, $origin, $id]);
        if (count($rows) !== 1) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        $row = $rows[0];
        self::assertBinding($row, $origin, $id);
        if ((string) $row['ID'] !== $enrollmentId
            || !in_array($row['TIPUS_INSC'] ?? null, [null, '', 'I', 'R', 'T'], true)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::idpag((string) $row['IDPAG']);
    }

    /** Trust only the live server-side Moodle session, not a request parameter. */
    private static function principal(array $principal): array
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
            || !is_string($username) || $username === '' || $username === '0'
            || strlen($username) > 100 || trim($username) !== $username
            || preg_match('/[\x00-\x20\x7f]/', $username)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 401);
        }
        return [$origin, $id];
    }

    private static function assertBinding(array $row, string $origin, string $id): void
    {
        $owner = $row['USUARI'] ?? null;
        $ownerText = (is_string($owner) || is_int($owner)) ? (string) $owner : '';
        $snapshot = $row['_WEB_OWNER_SNAPSHOT'] ?? null;
        $storedOrigin = $row['_MOODLE_ORIGIN'] ?? null;
        $storedId = $row['_MOODLE_USER_ID'] ?? null;
        $idpag = $row['IDPAG'] ?? null;
        $boundIdpag = $row['_IDPAG_SNAPSHOT'] ?? null;
        if (!is_string($snapshot) || $snapshot === '' || $snapshot === '0'
            || !is_string($storedOrigin) || !hash_equals($origin, $storedOrigin)
            || (!is_string($storedId) && !is_int($storedId))
            || (string) $storedId !== $id
            || !hash_equals($snapshot, $ownerText)
            || (!is_int($idpag) && !is_string($idpag))
            || (!is_int($boundIdpag) && !is_string($boundIdpag))
            || (string) $idpag !== (string) $boundIdpag) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::idpag((string) ($row['ID'] ?? ''));
        ExistingCoursePaymentAccess::idpag((string) $idpag);
    }

    private static function withoutBindingMetadata(array $row): array
    {
        foreach (['_MOODLE_ORIGIN', '_MOODLE_USER_ID',
                 '_WEB_OWNER_SNAPSHOT', '_IDPAG_SNAPSHOT'] as $key) {
            unset($row[$key]);
        }
        return $row;
    }

    /** @return list<array<string,mixed>> */
    private static function select(
        mysqli $db, string $sql, string $types, array $parameters, bool $listing = false
    ): array {
        $stmt = $db->prepare($sql);
        if ($stmt === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        try {
            if (!$stmt->bind_param($types, ...$parameters) || !$stmt->execute()
                || !$stmt->store_result()) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            }
            if (!$listing && $stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            if ($listing) {
                $bound = $stmt->bind_result($rowId, $idpag, $owner, $course, $total, $paid,
                    $state, $type, $discount, $valid, $year, $month, $unique,
                    $origin, $userId, $ownerSnapshot, $idpagSnapshot);
            } else {
                $bound = $stmt->bind_result($rowId, $idpag, $owner, $course, $total, $paid,
                    $state, $type, $discount, $valid, $year, $month,
                    $origin, $userId, $ownerSnapshot, $idpagSnapshot);
            }
            if (!$bound) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            $result = [];
            while (($fetched = $stmt->fetch()) === true) {
                $row = [
                    'ID' => $rowId, 'IDPAG' => $idpag, 'USUARI' => $owner,
                    'CURS' => $course, 'A_PAGAR' => $total, 'PAGAMENT' => $paid,
                    'INSC CURS' => $state, 'TIPUS_INSC' => $type,
                    'TIPUS_DESC' => $discount, 'VALID_DESC' => $valid,
                    'ANY' => $year, 'MES' => $month,
                    '_MOODLE_ORIGIN' => $origin, '_MOODLE_USER_ID' => $userId,
                    '_WEB_OWNER_SNAPSHOT' => $ownerSnapshot,
                    '_IDPAG_SNAPSHOT' => $idpagSnapshot,
                ];
                if ($listing) $row['IDPAG_UNIQUE'] = $unique;
                $result[] = $row;
            }
            if ($fetched === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            return $result;
        } finally {
            $stmt->close();
        }
    }
}

  AND i.USUARI <> 0
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2
SQL;

    public const CONFIRMATION_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.CURS, i.A_PAGAR, i.PAGAMENT,
       i.`INSC CURS`, i.TIPUS_INSC, i.TIPUS_DESC, i.VALID_DESC, i.ANY, i.MES,
       b.MOODLE_ORIGIN, b.MOODLE_USER_ID, b.WEB_OWNER_SNAPSHOT, b.IDPAG_SNAPSHOT
FROM inscripcions i
JOIN uc106_campus_enrollment_binding b ON b.ENROLLMENT_ID = i.ID
  AND b.IDPAG_SNAPSHOT = i.IDPAG
  AND BINARY CAST(i.USUARI AS CHAR) = BINARY b.WEB_OWNER_SNAPSHOT
WHERE i.ID = ? AND BINARY b.MOODLE_ORIGIN = BINARY ?
  AND b.MOODLE_USER_ID = ? AND b.STATUS = 'VERIFIED'
  AND b.VERIFIED_AT IS NOT NULL AND b.REVOKED_AT IS NULL
  AND b.VERIFIED_BY IS NOT NULL AND b.VERIFIED_BY <> ''
  AND b.VERIFICATION_REF_SHA256 REGEXP '^[a-f0-9]{64}
  AND i.USUARI <> 0 AND i.`INSC CURS` IN ('0','1')
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2
SQL;

    /**
     * @param array{origin:string,user_id:string,username:string} $principal
     * @return list<array<string,mixed>> Academic fields only, no binding metadata.
     */
    public static function courses(mysqli $db, array $principal): array
    {
        [$origin, $id] = self::principal($principal);
        $rows = self::select($db, self::COURSES_SQL, 'ss', [$origin, $id], true);
        return array_values(array_map(static function (array $row) use ($origin, $id): array {
            self::assertBinding($row, $origin, $id);
            return self::withoutBindingMetadata($row);
        }, $rows));
    }

    /** A token merely grants access to the existing CURS checkout. No charge. */
    public static function link(mysqli $db, array $principal, mixed $rawIdpag): string
    {
        [$origin, $id] = self::principal($principal);
        $idpag = ExistingCoursePaymentAccess::idpag($rawIdpag);
        $rows = self::select($db, self::PAYABLE_SQL, 'sss', [$idpag, $origin, $id]);
        if (count($rows) !== 1) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        $row = $rows[0];
        self::assertBinding($row, $origin, $id);
        if ((string) $row['IDPAG'] !== $idpag) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::assertPayable($row);
        return PrismaPayUrls::url('/pagament/#' . CourseCheckoutToken::issue(
            (int) $idpag, (int) ExistingCoursePaymentAccess::idpag((string) $row['ID'])
        ));
    }

    /**
     * Optional cross-UC safeguard: check the same binding before UC-107 portal
     * confirmation recovery. The UC-107 issuer still independently checks the
     * confirmation rights and must not infer a Moodle mapping from username.
     */
    public static function assertBoundEnrollment(mysqli $db, array $principal, mixed $rawId): void
    {
        [$origin, $id] = self::principal($principal);
        $enrollmentId = ExistingCoursePaymentAccess::idpag($rawId);
        $rows = self::select($db, self::CONFIRMATION_SQL, 'sss',
            [$enrollmentId, $origin, $id]);
        if (count($rows) !== 1) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        $row = $rows[0];
        self::assertBinding($row, $origin, $id);
        if ((string) $row['ID'] !== $enrollmentId
            || !in_array($row['TIPUS_INSC'] ?? null, [null, '', 'I', 'R', 'T'], true)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::idpag((string) $row['IDPAG']);
    }

    /** Trust only the live server-side Moodle session, not a request parameter. */
    private static function principal(array $principal): array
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
            || !is_string($username) || $username === '' || $username === '0'
            || strlen($username) > 100 || trim($username) !== $username
            || preg_match('/[\x00-\x20\x7f]/', $username)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 401);
        }
        return [$origin, $id];
    }

    private static function assertBinding(array $row, string $origin, string $id): void
    {
        $owner = $row['USUARI'] ?? null;
        $ownerText = (is_string($owner) || is_int($owner)) ? (string) $owner : '';
        $snapshot = $row['_WEB_OWNER_SNAPSHOT'] ?? null;
        $storedOrigin = $row['_MOODLE_ORIGIN'] ?? null;
        $storedId = $row['_MOODLE_USER_ID'] ?? null;
        $idpag = $row['IDPAG'] ?? null;
        $boundIdpag = $row['_IDPAG_SNAPSHOT'] ?? null;
        if (!is_string($snapshot) || $snapshot === '' || $snapshot === '0'
            || !is_string($storedOrigin) || !hash_equals($origin, $storedOrigin)
            || (!is_string($storedId) && !is_int($storedId))
            || (string) $storedId !== $id
            || !hash_equals($snapshot, $ownerText)
            || (!is_int($idpag) && !is_string($idpag))
            || (!is_int($boundIdpag) && !is_string($boundIdpag))
            || (string) $idpag !== (string) $boundIdpag) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::idpag((string) ($row['ID'] ?? ''));
        ExistingCoursePaymentAccess::idpag((string) $idpag);
    }

    private static function withoutBindingMetadata(array $row): array
    {
        foreach (['_MOODLE_ORIGIN', '_MOODLE_USER_ID',
                 '_WEB_OWNER_SNAPSHOT', '_IDPAG_SNAPSHOT'] as $key) {
            unset($row[$key]);
        }
        return $row;
    }

    /** @return list<array<string,mixed>> */
    private static function select(
        mysqli $db, string $sql, string $types, array $parameters, bool $listing = false
    ): array {
        $stmt = $db->prepare($sql);
        if ($stmt === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        try {
            if (!$stmt->bind_param($types, ...$parameters) || !$stmt->execute()
                || !$stmt->store_result()) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            }
            if (!$listing && $stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            if ($listing) {
                $bound = $stmt->bind_result($rowId, $idpag, $owner, $course, $total, $paid,
                    $state, $type, $discount, $valid, $year, $month, $unique,
                    $origin, $userId, $ownerSnapshot, $idpagSnapshot);
            } else {
                $bound = $stmt->bind_result($rowId, $idpag, $owner, $course, $total, $paid,
                    $state, $type, $discount, $valid, $year, $month,
                    $origin, $userId, $ownerSnapshot, $idpagSnapshot);
            }
            if (!$bound) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            $result = [];
            while (($fetched = $stmt->fetch()) === true) {
                $row = [
                    'ID' => $rowId, 'IDPAG' => $idpag, 'USUARI' => $owner,
                    'CURS' => $course, 'A_PAGAR' => $total, 'PAGAMENT' => $paid,
                    'INSC CURS' => $state, 'TIPUS_INSC' => $type,
                    'TIPUS_DESC' => $discount, 'VALID_DESC' => $valid,
                    'ANY' => $year, 'MES' => $month,
                    '_MOODLE_ORIGIN' => $origin, '_MOODLE_USER_ID' => $userId,
                    '_WEB_OWNER_SNAPSHOT' => $ownerSnapshot,
                    '_IDPAG_SNAPSHOT' => $idpagSnapshot,
                ];
                if ($listing) $row['IDPAG_UNIQUE'] = $unique;
                $result[] = $row;
            }
            if ($fetched === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            return $result;
        } finally {
            $stmt->close();
        }
    }
}

  AND i.USUARI <> 0 AND i.`INSC CURS` IN ('0','1')
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2
SQL;

    /**
     * @param array{origin:string,user_id:string,username:string} $principal
     * @return list<array<string,mixed>> Academic fields only, no binding metadata.
     */
    public static function courses(mysqli $db, array $principal): array
    {
        [$origin, $id] = self::principal($principal);
        $rows = self::select($db, self::COURSES_SQL, 'ss', [$origin, $id], true);
        return array_values(array_map(static function (array $row) use ($origin, $id): array {
            self::assertBinding($row, $origin, $id);
            return self::withoutBindingMetadata($row);
        }, $rows));
    }

    /** A token merely grants access to the existing CURS checkout. No charge. */
    public static function link(mysqli $db, array $principal, mixed $rawIdpag): string
    {
        [$origin, $id] = self::principal($principal);
        $idpag = ExistingCoursePaymentAccess::idpag($rawIdpag);
        $rows = self::select($db, self::PAYABLE_SQL, 'sss', [$idpag, $origin, $id]);
        if (count($rows) !== 1) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        $row = $rows[0];
        self::assertBinding($row, $origin, $id);
        if ((string) $row['IDPAG'] !== $idpag) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::assertPayable($row);
        return PrismaPayUrls::url('/pagament/#' . CourseCheckoutToken::issue(
            (int) $idpag, (int) ExistingCoursePaymentAccess::idpag((string) $row['ID'])
        ));
    }

    /**
     * Optional cross-UC safeguard: check the same binding before UC-107 portal
     * confirmation recovery. The UC-107 issuer still independently checks the
     * confirmation rights and must not infer a Moodle mapping from username.
     */
    public static function assertBoundEnrollment(mysqli $db, array $principal, mixed $rawId): void
    {
        [$origin, $id] = self::principal($principal);
        $enrollmentId = ExistingCoursePaymentAccess::idpag($rawId);
        $rows = self::select($db, self::CONFIRMATION_SQL, 'sss',
            [$enrollmentId, $origin, $id]);
        if (count($rows) !== 1) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        $row = $rows[0];
        self::assertBinding($row, $origin, $id);
        if ((string) $row['ID'] !== $enrollmentId
            || !in_array($row['TIPUS_INSC'] ?? null, [null, '', 'I', 'R', 'T'], true)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::idpag((string) $row['IDPAG']);
    }

    /** Trust only the live server-side Moodle session, not a request parameter. */
    private static function principal(array $principal): array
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
            || !is_string($username) || $username === '' || $username === '0'
            || strlen($username) > 100 || trim($username) !== $username
            || preg_match('/[\x00-\x20\x7f]/', $username)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 401);
        }
        return [$origin, $id];
    }

    private static function assertBinding(array $row, string $origin, string $id): void
    {
        $owner = $row['USUARI'] ?? null;
        $ownerText = (is_string($owner) || is_int($owner)) ? (string) $owner : '';
        $snapshot = $row['_WEB_OWNER_SNAPSHOT'] ?? null;
        $storedOrigin = $row['_MOODLE_ORIGIN'] ?? null;
        $storedId = $row['_MOODLE_USER_ID'] ?? null;
        $idpag = $row['IDPAG'] ?? null;
        $boundIdpag = $row['_IDPAG_SNAPSHOT'] ?? null;
        if (!is_string($snapshot) || $snapshot === '' || $snapshot === '0'
            || !is_string($storedOrigin) || !hash_equals($origin, $storedOrigin)
            || (!is_string($storedId) && !is_int($storedId))
            || (string) $storedId !== $id
            || !hash_equals($snapshot, $ownerText)
            || (!is_int($idpag) && !is_string($idpag))
            || (!is_int($boundIdpag) && !is_string($boundIdpag))
            || (string) $idpag !== (string) $boundIdpag) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
        }
        ExistingCoursePaymentAccess::idpag((string) ($row['ID'] ?? ''));
        ExistingCoursePaymentAccess::idpag((string) $idpag);
    }

    private static function withoutBindingMetadata(array $row): array
    {
        foreach (['_MOODLE_ORIGIN', '_MOODLE_USER_ID',
                 '_WEB_OWNER_SNAPSHOT', '_IDPAG_SNAPSHOT'] as $key) {
            unset($row[$key]);
        }
        return $row;
    }

    /** @return list<array<string,mixed>> */
    private static function select(
        mysqli $db, string $sql, string $types, array $parameters, bool $listing = false
    ): array {
        $stmt = $db->prepare($sql);
        if ($stmt === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        try {
            if (!$stmt->bind_param($types, ...$parameters) || !$stmt->execute()
                || !$stmt->store_result()) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            }
            if (!$listing && $stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 409);
            }
            if ($listing) {
                $bound = $stmt->bind_result($rowId, $idpag, $owner, $course, $total, $paid,
                    $state, $type, $discount, $valid, $year, $month, $unique,
                    $origin, $userId, $ownerSnapshot, $idpagSnapshot);
            } else {
                $bound = $stmt->bind_result($rowId, $idpag, $owner, $course, $total, $paid,
                    $state, $type, $discount, $valid, $year, $month,
                    $origin, $userId, $ownerSnapshot, $idpagSnapshot);
            }
            if (!$bound) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            $result = [];
            while (($fetched = $stmt->fetch()) === true) {
                $row = [
                    'ID' => $rowId, 'IDPAG' => $idpag, 'USUARI' => $owner,
                    'CURS' => $course, 'A_PAGAR' => $total, 'PAGAMENT' => $paid,
                    'INSC CURS' => $state, 'TIPUS_INSC' => $type,
                    'TIPUS_DESC' => $discount, 'VALID_DESC' => $valid,
                    'ANY' => $year, 'MES' => $month,
                    '_MOODLE_ORIGIN' => $origin, '_MOODLE_USER_ID' => $userId,
                    '_WEB_OWNER_SNAPSHOT' => $ownerSnapshot,
                    '_IDPAG_SNAPSHOT' => $idpagSnapshot,
                ];
                if ($listing) $row['IDPAG_UNIQUE'] = $unique;
                $result[] = $row;
            }
            if ($fetched === false) throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
            return $result;
        } finally {
            $stmt->close();
        }
    }
}
