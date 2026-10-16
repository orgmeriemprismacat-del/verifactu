<?php
declare(strict_types=1);

require_once __DIR__ . '/Uc107ConfirmationTokenV2.php';
require_once __DIR__ . '/PrismaPayUrls.php';

/**
 * UC-107: issue a fresh V2 *confirmation*, never a new enrollment or payment.
 * Callers MUST establish a live campus session or authorized intranet session.
 * This service performs its own per-enrollment ownership / scope checks.
 */
final class Uc107ConfirmationRecovery
{
    public const OWNED_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.`INSC CURS`, i.TIPUS_INSC
FROM inscripcions i
WHERE i.ID = ? AND i.USUARI = ? AND i.USUARI <> '0'
  AND i.`INSC CURS` IN ('0','1')
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2
SQL;

    public const SECRETARY_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.`INSC CURS`, i.TIPUS_INSC
FROM inscripcions i
WHERE i.ID = ? AND i.`INSC CURS` IN ('0','1')
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2
SQL;

    private const AUDIT_SQL = <<<'SQL'
INSERT INTO uc107_confirmation_reissue_audit
(ENROLLMENT_ID, ACTOR_ID, VERIFICATION_REF, TOKEN_SHA256, CREATED_AT)
VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6))
SQL;

    /** A normal paid/completed enrollment is still entitled to a confirmation. */
    public static function forStudent(mysqli $db, string $username, mixed $rawId): string
    {
        $key = self::masterKey();
        if ($username === '' || $username === '0' || trim($username) !== $username
            || strlen($username) > 100 || preg_match('/[\x00-\x20\x7f]/', $username)) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED', 401);
        }
        $id = self::positiveId($rawId);
        $row = self::readOne($db, self::OWNED_SQL, 'ss', [$id, $username]);
        if (!hash_equals($username, (string) $row['owner'])) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AVAILABLE', 409);
        }
        return self::confirmationUrl($row, $key, $id);
    }

    /**
     * Secretary access is NOT a public lookup by DNI. Require existing page
     * authorization, an additional configured role, identity attestation and
     * an auditable internal case reference before issuing a new capability.
     */
    public static function forSecretary(
        mysqli $db, mixed $rawId, string $actor, array $roles,
        string $reference, bool $identityVerified
    ): string {
        $key = self::masterKey();
        $allowed = self::staffRoles();
        $normalized = [];
        foreach ($roles as $role) {
            if (is_string($role)) $normalized[] = strtoupper(trim($role));
        }
        if (!$identityVerified || $allowed === [] || array_intersect($allowed, $normalized) === []
            || preg_match('/^[A-Za-z0-9._@-]{1,100}$/D', $actor) !== 1
            || preg_match('/^[A-Za-z0-9._:-]{3,100}$/D', $reference) !== 1) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED', 403);
        }
        $id = self::positiveId($rawId);
        // No bearer is returned until the required append-only audit succeeds.
        self::requireAuditStorage($db);
        $row = self::readOne($db, self::SECRETARY_SQL, 's', [$id]);
        $url = self::confirmationUrl($row, $key, $id);
        $fragment = parse_url($url, PHP_URL_FRAGMENT);
        if (!is_string($fragment) || !str_starts_with($fragment, Uc107ConfirmationTokenV2::PREFIX)) {
            throw new RuntimeException('UC107_RECOVERY_INTEGRITY_REQUIRED', 503);
        }
        $stmt = $db->prepare(self::AUDIT_SQL);
        if ($stmt === false) throw new RuntimeException('UC107_RECOVERY_AUDIT_UNAVAILABLE', 503);
        try {
            $hash = hash('sha256', $fragment);
            if (!$stmt->bind_param('ssss', $id, $actor, $reference, $hash)
                || !$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new RuntimeException('UC107_RECOVERY_AUDIT_UNAVAILABLE', 503);
            }
        } finally {
            $stmt->close();
        }
        return $url;
    }

    private static function staffRoles(): array
    {
        $raw = getenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES');
        if (!is_string($raw) || strlen($raw) > 1024) return [];
        $roles = array_map('trim', explode(',', strtoupper($raw)));
        return array_values(array_unique(array_filter($roles,
            static fn (string $role): bool => preg_match('/^[A-Z0-9_-]{2,50}$/D', $role) === 1
        )));
    }

    private static function masterKey(): string
    {
        // Explicit per-environment cutover. Do not infer authorization from
        // a historical V1 link; never log or ship the actual key in Git.
        $key = getenv('UC107_CONFIRMATION_RECOVERY_MASTER_KEY');
        if (getenv('UC107_CONFIRMATION_RECOVERY_ENABLED') !== '1'
            || !is_string($key) || strlen($key) < 16 || strlen($key) > 4096) {
            throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE', 503);
        }
        // Deployment must provision the CURRENT WEB params.keyEncriptar here.
        // Its consistency with the private PAY reader is an environment gate.
        PrismaPayUrls::base();
        return $key;
    }

    private static function positiveId(mixed $raw): string
    {
        if (!is_string($raw) || preg_match('/^[1-9][0-9]*$/D', $raw) !== 1
            || filter_var($raw, FILTER_VALIDATE_INT,
                ['options'=>['min_range'=>1]]) === false) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AVAILABLE', 409);
        }
        return $raw;
    }

    private static function readOne(mysqli $db, string $sql, string $types, array $params): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false) throw new RuntimeException('UC107_RECOVERY_DB_UNAVAILABLE', 503);
        try {
            if (!$stmt->bind_param($types, ...$params) || !$stmt->execute()
                || !$stmt->store_result()) {
                throw new RuntimeException('UC107_RECOVERY_DB_UNAVAILABLE', 503);
            }
            if ($stmt->num_rows !== 1
                || !$stmt->bind_result($id, $idpag, $owner, $status, $type)
                || $stmt->fetch() !== true) {
                throw new RuntimeException('UC107_RECOVERY_NOT_AVAILABLE', 409);
            }
            return ['id'=>(string)$id, 'idpag'=>(string)$idpag, 'owner'=>(string)$owner,
                'status'=>(string)$status, 'type'=>$type];
        } finally {
            $stmt->close();
        }
    }

    private static function confirmationUrl(array $row, string $key, string $expectedId): string
    {
        // Validate a usable original IDPAG without ever allocating a new one.
        self::positiveId($row['idpag']);
        if ($row['id'] !== $expectedId
            || !in_array($row['status'], ['0','1'], true)) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AVAILABLE', 409);
        }
        $type = $row['type'];
        if ($type === 'T') {
            $scope = 'TALLER';
            $path = '/tallers/confirmacio/#';
        } elseif (in_array($type, [null,'','I','R'], true)) {
            $scope = 'COURSE';
            $path = '/confirmacio/#';
        } else {
            // PACK/GRUP/GIFT have different confirmation/replay contracts.
            throw new RuntimeException('UC107_RECOVERY_NOT_AVAILABLE', 409);
        }
        return PrismaPayUrls::url($path)
            . Uc107ConfirmationTokenV2::issue((int)$expectedId, $key, $scope);
    }

    private static function requireAuditStorage(mysqli $db): void
    {
        $stmt = $db->prepare(
            "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() " .
            "AND TABLE_NAME='uc107_confirmation_reissue_audit'"
        );
        if ($stmt === false) throw new RuntimeException('UC107_RECOVERY_AUDIT_UNAVAILABLE', 503);
        try {
            $engine = null;
            if (!$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1
                || !$stmt->bind_result($engine) || $stmt->fetch() !== true
                || strcasecmp((string)$engine, 'InnoDB') !== 0) {
                throw new RuntimeException('UC107_RECOVERY_AUDIT_UNAVAILABLE', 503);
            }
        } finally {
            $stmt->close();
        }
    }
}
