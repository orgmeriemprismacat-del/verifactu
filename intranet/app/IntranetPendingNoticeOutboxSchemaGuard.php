<?php
declare(strict_types=1);

/**
 * Strict, read-only metadata contract for the single INTRA DEV notice outbox.
 * Must pass before allowing any INSERT, claim or SMTP QA.
 *
 * Prevents reuse of an incompatible existing table or an outbox whose
 * idempotency UNIQUE constraint was removed. No migrations or DDL here.
 */
final class IntranetPendingNoticeOutboxSchemaGuard
{
    private const REQUIRED = [
        'ID'=>'bigint',
        'IDEMPOTENCY_KEY'=>'char',
        'ID_INSC'=>'int',
        'COURSE_CODE'=>'varchar',
        'EDITION_YEAR'=>'smallint',
        'EDITION_MONTH'=>'tinyint',
        'RECIPIENT_SHA256'=>'char',
        'CREATED_BY'=>'varchar',
        'STUDENT_STATUS'=>'enum',
        'SECRETARIA_STATUS'=>'enum',
        'REASON_CODE'=>'varchar',
        'STUDENT_ATTEMPTS'=>'tinyint',
        'SECRETARIA_ATTEMPTS'=>'tinyint',
        'STUDENT_CLAIMED_AT'=>'datetime',
        'STUDENT_ACCEPTED_AT'=>'datetime',
        'SECRETARIA_CLAIMED_AT'=>'datetime',
        'SECRETARIA_ACCEPTED_AT'=>'datetime',
        // QA acknowledgement writes this column on both success and failure.
        'LAST_ERROR_CODE'=>'varchar',
        'CREATED_AT'=>'datetime',
        'UPDATED_AT'=>'datetime',
    ];

    /** @param list<array<string,mixed>> $columns
     *  @param list<array<string,mixed>> $indexes
     *  @param list<array<string,mixed>> $triggers
     */
    public static function assertMetadata(array $columns, array $indexes, array $triggers): void
    {
        $map = [];
        foreach ($columns as $column) {
            $name = (string) ($column['COLUMN_NAME'] ?? '');
            if ($name === '' || isset($map[$name])) {
                throw new RuntimeException('INTRA_NOTICE_OUTBOX_SCHEMA_AMBIGUOUS',503);
            }
            $map[$name] = $column;
        }
        foreach (self::REQUIRED as $name => $dataType) {
            $column = $map[$name] ?? null;
            if (!is_array($column)
                || strtolower((string) ($column['DATA_TYPE'] ?? '')) !== $dataType) {
                throw new RuntimeException('INTRA_NOTICE_OUTBOX_REQUIRED_COLUMN_MISSING',503);
            }
        }
        foreach ([
            'IDEMPOTENCY_KEY'=>'char(64)',
            'RECIPIENT_SHA256'=>'char(64)',
            'COURSE_CODE'=>'varchar(32)',
            'LAST_ERROR_CODE'=>'varchar(80)',
        ] as $name => $expectedType) {
            if (strtolower((string) ($map[$name]['COLUMN_TYPE'] ?? '')) !== $expectedType) {
                throw new RuntimeException('INTRA_NOTICE_OUTBOX_COLUMN_LENGTH_UNSAFE',503);
            }
        }
        foreach ([
            'IDEMPOTENCY_KEY' => 'ascii_bin',
            'RECIPIENT_SHA256' => 'ascii_bin',
            'COURSE_CODE' => 'utf8mb4_bin',
        ] as $name => $collation) {
            if (strtolower((string) ($map[$name]['COLLATION_NAME'] ?? '')) !== $collation) {
                throw new RuntimeException('INTRA_NOTICE_OUTBOX_COLLATION_UNSAFE',503);
            }
        }
        foreach ([
            'STUDENT_STATUS' => ['QUEUED','HOLD_PAYMENT_LINK','HOLD_REVIEW',
                'CLAIMED','QA_SENT','SENT','REVIEW','CANCELLED'],
            'SECRETARIA_STATUS' => ['WAIT_STUDENT','QUEUED','CLAIMED','QA_QUEUED',
                'QA_CLAIMED','QA_SENT','SENT','REVIEW','CANCELLED'],
        ] as $name => $allowed) {
            $declaration = (string) ($map[$name]['COLUMN_TYPE'] ?? '');
            foreach ($allowed as $value) {
                if (!str_contains($declaration, "'" . $value . "'")) {
                    throw new RuntimeException('INTRA_NOTICE_OUTBOX_STATUS_ENUM_INCOMPATIBLE',503);
                }
            }
        }
        foreach (['ID','IDEMPOTENCY_KEY','ID_INSC','STUDENT_STATUS',
            'SECRETARIA_STATUS','STUDENT_ATTEMPTS','SECRETARIA_ATTEMPTS'] as $name) {
            if (strtoupper((string) ($map[$name]['IS_NULLABLE'] ?? '')) !== 'NO') {
                throw new RuntimeException('INTRA_NOTICE_OUTBOX_NOT_NULL_REQUIRED',503);
            }
        }
        // The QA worker acknowledges successful delivery by setting this
        // optional error code to NULL; a NOT NULL schema can strand CLAIMED.
        if (strtoupper((string) ($map['LAST_ERROR_CODE']['IS_NULLABLE'] ?? '')) !== 'YES') {
            throw new RuntimeException('INTRA_NOTICE_OUTBOX_ERROR_CODE_MUST_BE_NULLABLE',503);
        }
        $foundPrimary = 0;
        $foundUnique = 0;
        foreach ($indexes as $index) {
            $name = (string) ($index['INDEX_NAME'] ?? '');
            $column = (string) ($index['COLUMN_NAME'] ?? '');
            $position = (int) ($index['SEQ_IN_INDEX'] ?? 0);
            $nonUnique = (int) ($index['NON_UNIQUE'] ?? -1);
            if ($name === 'PRIMARY') {
                if ($column !== 'ID' || $position !== 1 || $nonUnique !== 0) {
                    throw new RuntimeException('INTRA_NOTICE_OUTBOX_PRIMARY_KEY_WEAK',503);
                }
                $foundPrimary++;
            }
            if ($name === 'UQ_INTRA_COURSE_NOTICE_KEY'
                && $column === 'IDEMPOTENCY_KEY'
                && $position === 1 && $nonUnique === 0) $foundUnique++;
            // The unique key must be a SINGLE column, not a composite
            // that would permit duplicate notice identities.
            if ($name === 'UQ_INTRA_COURSE_NOTICE_KEY'
                && ($column !== 'IDEMPOTENCY_KEY' || $position !== 1 || $nonUnique !== 0)) {
                throw new RuntimeException('INTRA_NOTICE_OUTBOX_UNIQUE_KEY_WEAK',503);
            }
        }
        if ($foundPrimary !== 1 || $foundUnique !== 1) {
            throw new RuntimeException('INTRA_NOTICE_OUTBOX_UNIQUE_KEY_MISSING',503);
        }
        // Any attached trigger could silently modify WEB/SIF or transform the
        // durable status in ways this worker cannot reason about.
        if ($triggers !== []) {
            throw new RuntimeException('INTRA_NOTICE_OUTBOX_TRIGGERS_UNREVIEWED',503);
        }
    }

    public static function assertReady(PDO $db): void
    {
        if ($db->inTransaction()) {
            throw new RuntimeException('INTRA_NOTICE_OUTBOX_SCHEMA_PREFLIGHT_IN_TRANSACTION',503);
        }
        if ((string)$db->query('SELECT DATABASE()')->fetchColumn() !== 'intra_dev') {
            throw new RuntimeException('INTRA_NOTICE_OUTBOX_DATABASE_UNEXPECTED',503);
        }
        $table = $db->query(
            "SELECT ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME='intra_pending_course_notice_outbox'"
        )->fetchAll(PDO::FETCH_COLUMN);
        if ($table !== ['InnoDB']) {
            throw new RuntimeException('INTRA_NOTICE_OUTBOX_INNODB_REQUIRED',503);
        }
        $columns = $db->query(
            "SELECT COLUMN_NAME,DATA_TYPE,COLUMN_TYPE,COLLATION_NAME,IS_NULLABLE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME='intra_pending_course_notice_outbox'"
        )->fetchAll(PDO::FETCH_ASSOC);
        $indexes = $db->query(
            "SELECT INDEX_NAME,NON_UNIQUE,COLUMN_NAME,SEQ_IN_INDEX
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME='intra_pending_course_notice_outbox'"
        )->fetchAll(PDO::FETCH_ASSOC);
        $triggers = $db->query(
            "SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
             WHERE EVENT_OBJECT_SCHEMA=DATABASE()
               AND EVENT_OBJECT_TABLE='intra_pending_course_notice_outbox'"
        )->fetchAll(PDO::FETCH_ASSOC);
        self::assertMetadata($columns, $indexes, $triggers);
    }
}
