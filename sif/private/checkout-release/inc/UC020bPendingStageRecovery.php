<?php

declare(strict_types=1);

/**
 * UC-020b: read-only inventory of durable WEB enrollments awaiting SIF stage.
 * An operator may replay the SAME opaque request hash using the existing
 * signed UC020bWebStageClient; this class never connects to PAY or writes WEB.
 */
final class UC020bPendingStageRecovery
{
    public function __construct(private PDO $web) {}

    /**
     * @return array{scanned:int,skipped:int,last_id:int,candidates:list<array{id_insc:int,request_hash:string}>}
     */
    public function scan(int $afterId = 0, int $limit = 50): array
    {
        if ($afterId < 0 || $afterId > 2147483647 || $limit < 1 || $limit > 50) {
            throw new RuntimeException('UC020B_RECOVERY_RANGE_INVALID', 422);
        }
        if ($this->web->inTransaction()) {
            throw new RuntimeException('UC020B_RECOVERY_EXTERNAL_TRANSACTION', 409);
        }
        $session = $this->one('SELECT DATABASE() AS schema_name, @@autocommit AS autocommit_enabled');
        if (($session['schema_name'] ?? null) !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')
            || (int) ($session['autocommit_enabled'] ?? -1) !== 1) {
            throw new RuntimeException('UC020B_RECOVERY_WEB_SESSION_UNSAFE', 503);
        }
        $this->assertSchema();

        // Diagnostic read ONLY. No lock or claim: the signed SIF stager MUST
        // re-read the WEB enrollment and receipt under its own InnoDB locks.
        try {
            $stmt = $this->web->prepare(
            'SELECT r.ID_INSC, r.REQUEST_HASH, r.DISCOUNT_TYPE, r.GROSS_AMOUNT, r.NET_AMOUNT, '
            . 'i.TIPUS_DESC, i.VALID_DESC, i.IDPAG, i.PAGAMENT, i.A_PAGAR '
            . 'FROM uc020b_pending_enrollment_request r '
            . 'LEFT JOIN inscripcions i ON i.ID=r.ID_INSC '
            . 'WHERE r.ID_INSC>? ORDER BY r.ID_INSC ASC LIMIT ?'
        );
        if ($stmt === false || $stmt->bindValue(1, $afterId, PDO::PARAM_INT) !== true
            || $stmt->bindValue(2, $limit, PDO::PARAM_INT) !== true
            || $stmt->execute() !== true) {
            throw new RuntimeException('UC020B_RECOVERY_LIST_UNAVAILABLE', 503);
        }
        } catch (PDOException $error) {
            throw new RuntimeException('UC020B_RECOVERY_LIST_UNAVAILABLE', 503);
        }
        $rows = self::readRows($stmt, 'UC020B_RECOVERY_LIST_INVALID');
        if (count($rows) > $limit) {
            throw new RuntimeException('UC020B_RECOVERY_LIST_INVALID', 503);
        }
        $candidates = [];
        $lastId = $afterId;
        $skipped = 0;
        foreach ($rows as $row) {
            if (!is_array($row) || !self::positiveId($row['ID_INSC'] ?? null)
                || (int) $row['ID_INSC'] <= $lastId) {
                throw new RuntimeException('UC020B_RECOVERY_ORDER_OR_JOIN_INVALID', 409);
            }
            $lastId = (int) $row['ID_INSC'];
            // Cases already decided must NEVER be staged anew by recovery.
            if ((string) ($row['VALID_DESC'] ?? '') !== '0') {
                if ($row['VALID_DESC'] === null) {
                    throw new RuntimeException('UC020B_RECOVERY_MISSING_ENROLLMENT', 409);
                }
                if (!in_array((string) $row['VALID_DESC'], ['1', '2'], true)) {
                    throw new RuntimeException('UC020B_RECOVERY_UNRECOGNIZED_DECISION', 409);
                }
                ++$skipped;
                continue;
            }
            if (!in_array((string) ($row['DISCOUNT_TYPE'] ?? ''), ['5', '6', '7', '8'], true)
                || (string) ($row['TIPUS_DESC'] ?? '') !== (string) $row['DISCOUNT_TYPE']
                || !is_string($row['REQUEST_HASH'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $row['REQUEST_HASH']) !== 1
                || !is_scalar($row['IDPAG']??null)
                || preg_match('/^[1-9][0-9]{0,9}$/D',(string)$row['IDPAG'])!==1
                || self::cents($row['PAGAMENT'] ?? null) !== 0) {
                throw new RuntimeException('UC020B_RECOVERY_PENDING_BINDING_CONFLICT', 409);
            }
            $gross = self::cents($row['GROSS_AMOUNT'] ?? null);
            $net = self::cents($row['NET_AMOUNT'] ?? null);
            if ($gross === null || $net === null || $net <= 0 || $gross <= $net
                || $net !== self::cents($row['A_PAGAR'] ?? null)) {
                throw new RuntimeException('UC020B_RECOVERY_PRICE_CHANGED', 409);
            }
            $candidates[] = [
                'id_insc' => $lastId,
                'request_hash' => $row['REQUEST_HASH'],
            ];
        }
        return [
            'scanned' => count($rows), 'skipped' => $skipped,
            'last_id' => $lastId, 'candidates' => $candidates,
        ];
    }

    /** Existing signed client only; reject uncertain or unexpectedly billable replies. */
    public static function replay(array $candidate, callable $stage): array
    {
        if (!self::positiveId($candidate['id_insc'] ?? null)
            || !is_string($candidate['request_hash'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $candidate['request_hash']) !== 1) {
            throw new RuntimeException('UC020B_RECOVERY_CAPABILITY_INVALID', 422);
        }
        $id = (int) $candidate['id_insc'];
        $result = $stage($id, $candidate['request_hash']);
        if (!is_array($result) || ($result['status'] ?? null) !== 'SIF_OPERATION_STAGED'
            || !is_string($result['uuid_operation'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $result['uuid_operation']) !== 1
            || ($result['id_insc'] ?? null) !== $id
            || !is_bool($result['idempotency_reused'] ?? null)
            || ($result['payment_enabled'] ?? null) !== false
            || ($result['sif_case_created'] ?? null) !== false
            || ($result['fiscal_authorized'] ?? null) !== false) {
            throw new RuntimeException('UC020B_RECOVERY_STAGE_UNCONFIRMED', 409);
        }
        return [
            'id_insc' => $id, 'status' => 'SIF_OPERATION_STAGED',
            'idempotency_reused' => $result['idempotency_reused'],
            'payment_enabled' => false,
        ];
    }

    private function assertSchema(): void
    {
        try {
            $stmt = $this->web->prepare(
                "SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() "
                . "AND TABLE_NAME IN ('inscripcions','uc020b_pending_enrollment_request')"
            );
            if ($stmt === false || $stmt->execute() !== true) {
                throw new RuntimeException('UC020B_RECOVERY_METADATA_UNAVAILABLE', 503);
            }
        } catch (PDOException $error) {
            throw new RuntimeException('UC020B_RECOVERY_METADATA_UNAVAILABLE', 503);
        }
        $tables = [];
        foreach (self::readRows($stmt, 'UC020B_RECOVERY_METADATA_INVALID') as $row) {
            if (!is_array($row) || !is_string($row['TABLE_NAME'] ?? null)) {
                throw new RuntimeException('UC020B_RECOVERY_METADATA_INVALID', 503);
            }
            $tables[$row['TABLE_NAME']] = strtoupper((string) ($row['ENGINE'] ?? ''));
        }
        if (count($tables) !== 2 || ($tables['inscripcions'] ?? '') !== 'INNODB'
            || ($tables['uc020b_pending_enrollment_request'] ?? '') !== 'INNODB') {
            throw new RuntimeException('UC020B_RECOVERY_REQUIRES_INNODB', 503);
        }
        try {
            $stmt = $this->web->prepare(
                "SELECT TABLE_NAME,INDEX_NAME,COLUMN_NAME,NON_UNIQUE,SEQ_IN_INDEX "
                . "FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() "
                . "AND TABLE_NAME='uc020b_pending_enrollment_request' ORDER BY INDEX_NAME,SEQ_IN_INDEX"
            );
            if ($stmt === false || $stmt->execute() !== true) {
                throw new RuntimeException('UC020B_RECOVERY_KEYS_UNAVAILABLE', 503);
            }
        } catch (PDOException $error) {
            throw new RuntimeException('UC020B_RECOVERY_KEYS_UNAVAILABLE', 503);
        }
        $indexes = [];
        foreach (self::readRows($stmt, 'UC020B_RECOVERY_KEYS_INVALID') as $row) {
            if (!is_array($row) || ($row['TABLE_NAME'] ?? null) !== 'uc020b_pending_enrollment_request'
                || !is_string($row['INDEX_NAME'] ?? null)
                || !is_string($row['COLUMN_NAME'] ?? null)) {
                throw new RuntimeException('UC020B_RECOVERY_KEYS_INVALID', 503);
            }
            if ((int) ($row['NON_UNIQUE'] ?? 1) === 0) {
                $indexes[$row['INDEX_NAME']][(int) $row['SEQ_IN_INDEX']] = $row['COLUMN_NAME'];
            }
        }
        $keys = [];
        foreach ($indexes as $columns) {
            ksort($columns);
            $keys[] = array_values($columns);
        }
        foreach (['REQUEST_HASH', 'ACADEMIC_KEY', 'ID_INSC'] as $column) {
            if (!in_array([$column], $keys, true)) {
                throw new RuntimeException('UC020B_RECOVERY_UNIQUE_KEYS_MISSING', 503);
            }
        }
    }

    private function one(string $sql): ?array
    {
        try {
            $stmt = $this->web->prepare($sql);
            if ($stmt === false || $stmt->execute() !== true) {
                throw new RuntimeException('UC020B_RECOVERY_SESSION_UNAVAILABLE', 503);
            }
        } catch (PDOException $error) {
            throw new RuntimeException('UC020B_RECOVERY_SESSION_UNAVAILABLE', 503);
        }
        try { $row = $stmt->fetch(PDO::FETCH_ASSOC); }
        catch (PDOException $error) { throw new RuntimeException('UC020B_RECOVERY_SESSION_UNAVAILABLE', 503); }
        if ($row === false) {
            // Fetch exhaustion is legitimate only after a successful SQL state.
            try { $sqlstate = $stmt->errorCode(); }
            catch (PDOException $error) { throw new RuntimeException('UC020B_RECOVERY_SESSION_UNAVAILABLE', 503); }
            if (!in_array($sqlstate, ['00000', '02000'], true)) {
                throw new RuntimeException('UC020B_RECOVERY_SESSION_UNAVAILABLE', 503);
            }
            return null;
        }
        if (!is_array($row)) throw new RuntimeException('UC020B_RECOVERY_SESSION_UNAVAILABLE', 503);
        return $row;
    }

    /** A failed PDO read is never an empty recovery page or absent index. */
    private static function readRows(PDOStatement $stmt, string $failure): array
    {
        try { $rows = $stmt->fetchAll(PDO::FETCH_ASSOC); }
        catch (PDOException $error) { throw new RuntimeException($failure, 503); }
        if (!is_array($rows)) throw new RuntimeException($failure, 503);
        return $rows;
    }

    private static function positiveId(mixed $id): bool
    {
        return (is_string($id) || is_int($id))
            && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) === 1
            && (int) $id <= 2147483647;
    }

    private static function cents(mixed $amount): ?int
    {
        if (!is_string($amount) && !is_int($amount)) {
            return null;
        }
        $value = (string) $amount;
        if (preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value) !== 1) {
            return null;
        }
        [$whole, $fraction] = explode('.', $value, 2);
        return (int) $whole * 100 + (int) $fraction;
    }
}
