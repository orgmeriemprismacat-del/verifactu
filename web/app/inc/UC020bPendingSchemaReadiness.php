<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc087EnrollmentSchemaGuard.php');

/**
 * UC-020b WEB-DEV metadata inspector. SELECT only; no locks, DDL or customer rows.
 * Readiness is an observation, NOT permission to migrate, pay or deploy.
 */
final class UC020bPendingSchemaReadiness
{
    private const TABLES = [
        'inscripcions',
        'uc020b_pending_enrollment_request',
        'uc020b_web_projection_receipt',
    ];

    private const REQUIRED_COLUMNS = [
        'inscripcions' => [
            'ID','DNI','CURS','ANY','MES','NOM','COGNOMS','CORREU',
            'POBLACIO','TELEFON','A_PAGAR','PAGAMENT','IDPAG',
            'TIPUS_DESC','VALID_DESC','USUARI','INSC CURS',
        ],
        'uc020b_pending_enrollment_request' => [
            'REQUEST_HASH','ACADEMIC_KEY','ID_INSC','QUOTE_FINGERPRINT',
            'DISCOUNT_TYPE','GROSS_AMOUNT','NET_AMOUNT',
        ],
        'uc020b_web_projection_receipt' => [
            'ID_INSC','UUID_VALIDATION','UUID_OPERATION','REQUEST_ID',
            'DECISION_CODE','PROPOSAL_SHA256','CONFIRMATION_SHA256',
            'QUOTE_REVISION','OLD_NET','NEW_NET','VALID_DESC','TIPUS_DESC',
            'RECORDED_AT_UTC','RECEIPT_SHA256',
        ],
    ];

    // Original WEB form columns are required for *new* detailed UC020b
    // receipts, but historical pending/recovery layouts remain readable.
    private const ORIGINAL_FORM_COLUMNS = [
        'DATA_INSC','ADRECA','CODI_POSTAL','PERFIL','TITULACIO',
        'OBSERVACIONS','COMENTARIS','FRACCIONAT','INSC_MAILING',
        'PERENNE','CONEGUT',
    ];

    private const REQUIRED_UNIQUE_COLUMNS = [
        'inscripcions' => ['ID'],
        'uc020b_pending_enrollment_request' => [
            'REQUEST_HASH','ACADEMIC_KEY','ID_INSC',
        ],
        'uc020b_web_projection_receipt' => [
            'ID_INSC','UUID_VALIDATION','REQUEST_ID','RECEIPT_SHA256',
        ],
    ];

    public function __construct(private PDO $web) {}

    /** @return array{checks:array<string,bool>,gates:array<string,bool>,table_engines:array<string,string>} */
    public function inspect(): array
    {
        if ($this->web->inTransaction()) {
            throw new RuntimeException('UC020B_SCHEMA_EXTERNAL_TRANSACTION', 409);
        }
        $session = $this->read(
            'SELECT DATABASE() AS schema_name, @@autocommit AS autocommit_enabled'
        );
        if (count($session) !== 1
            || ($session[0]['schema_name'] ?? null) !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')
            || (int) ($session[0]['autocommit_enabled'] ?? -1) !== 1) {
            throw new RuntimeException('UC020B_SCHEMA_WRONG_SESSION', 503);
        }

        $tableRows = $this->read(
            "SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES "
            . "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN "
            . "('inscripcions','uc020b_pending_enrollment_request','uc020b_web_projection_receipt')"
        );
        $engines = [];
        foreach ($tableRows as $row) {
            $name = $row['TABLE_NAME'] ?? null;
            if (!is_string($name) || !in_array($name, self::TABLES, true)
                || isset($engines[$name])) {
                throw new RuntimeException('UC020B_SCHEMA_TABLE_METADATA_INVALID', 503);
            }
            $engines[$name] = strtoupper((string)($row['ENGINE'] ?? ''));
        }

        $columnRows = $this->read(
            "SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH,IS_NULLABLE,EXTRA FROM information_schema.COLUMNS "
            . "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN "
            . "('inscripcions','uc020b_pending_enrollment_request','uc020b_web_projection_receipt')"
        );
        $columns = [];
        $academicColumns = [];
        foreach ($columnRows as $row) {
            $name = $row['TABLE_NAME'] ?? null;
            $column = $row['COLUMN_NAME'] ?? null;
            if (!is_string($name) || !in_array($name, self::TABLES, true)
                || !is_string($column) || $column === '') {
                throw new RuntimeException('UC020B_SCHEMA_COLUMN_METADATA_INVALID', 503);
            }
            // MySQL column identifiers are case-insensitive; legacy has Poblacio/usuari.
            $canonicalColumn = strtoupper($column);
            $columns[$name][$canonicalColumn] = true;
            if ($name === 'inscripcions'
                && in_array($canonicalColumn, ['DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'], true)) {
                if (isset($academicColumns[$canonicalColumn])) {
                    throw new RuntimeException('UC020B_SCHEMA_COLUMN_METADATA_INVALID', 503);
                }
                $length = $row['CHARACTER_MAXIMUM_LENGTH'] ?? null;
                $academicColumns[$canonicalColumn] = [
                    'type' => strtolower((string)($row['DATA_TYPE'] ?? '')),
                    'length' => (is_int($length) || is_string($length))
                        && ctype_digit((string)$length) ? (int)$length : 0,
                    'nullable' => $row['IS_NULLABLE'] ?? null,
                    'extra' => $row['EXTRA'] ?? null,
                ];
            }
        }

        $indexRows = $this->read(
            "SELECT TABLE_NAME,INDEX_NAME,COLUMN_NAME,NON_UNIQUE,SEQ_IN_INDEX "
            . "FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() "
            . "AND TABLE_NAME IN "
            . "('inscripcions','uc020b_pending_enrollment_request','uc020b_web_projection_receipt') "
            . "ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX"
        );
        $unique = [];
        foreach ($indexRows as $row) {
            $table = $row['TABLE_NAME'] ?? null;
            $index = $row['INDEX_NAME'] ?? null;
            $column = $row['COLUMN_NAME'] ?? null;
            $position = $row['SEQ_IN_INDEX'] ?? null;
            $notUnique = $row['NON_UNIQUE'] ?? null;
            if (!is_string($table) || !in_array($table,self::TABLES,true)
                || !is_string($index) || $index === '' || !is_string($column)
                || (!is_int($position) && !is_string($position))
                || preg_match('/^[1-9][0-9]{0,2}$/D', (string)$position) !== 1
                || !in_array((string)$notUnique, ['0','1'],true)) {
                throw new RuntimeException('UC020B_SCHEMA_INDEX_METADATA_INVALID',503);
            }
            if ((string)$notUnique === '0') {
                $pos = (int)$position;
                if (isset($unique[$table][$index][$pos])) {
                    throw new RuntimeException('UC020B_SCHEMA_DUPLICATE_INDEX_POSITION',503);
                }
                $unique[$table][$index][$pos] = $column;
            }
        }
        $singleColumnUnique = [];
        foreach ($unique as $table=>$indexes) {
            foreach ($indexes as $indexColumns) {
                ksort($indexColumns);
                if (array_keys($indexColumns) === [1]) {
                    $singleColumnUnique[$table][$indexColumns[1]] = true;
                }
            }
        }

        $checks = ['session_web_dev_autocommit' => true];
        foreach (self::TABLES as $table) {
            $checks[$table.'_innodb'] = ($engines[$table] ?? '') === 'INNODB';
            $checks[$table.'_columns'] = true;
            foreach (self::REQUIRED_COLUMNS[$table] as $column) {
                if (!isset($columns[$table][$column])) {
                    $checks[$table.'_columns'] = false;
                }
            }
            $checks[$table.'_single_column_unique_keys'] = true;
            foreach (self::REQUIRED_UNIQUE_COLUMNS[$table] as $column) {
                if (!isset($singleColumnUnique[$table][$column])) {
                    $checks[$table.'_single_column_unique_keys'] = false;
                }
            }
        }
        $checks['inscripcions_original_form_columns'] = true;
        foreach (self::ORIGINAL_FORM_COLUMNS as $field) {
            if (!isset($columns['inscripcions'][$field])) {
                $checks['inscripcions_original_form_columns'] = false;
                break;
            }
        }
        // A missing academic cutover migration must block new admissions,
        // without disabling projection/recovery of already committed legacy rows.
        try {
            Uc087EnrollmentSchemaGuard::assertColumns($academicColumns);
            $checks['inscripcions_typed_document_columns'] = true;
        } catch (RuntimeException) {
            $checks['inscripcions_typed_document_columns'] = false;
        }
        // The SIF reader supports both historical absence and both optional
        // columns; a physically partial migration cannot support projection.
        $checks['inscripcions_document_columns_consistent'] =
            isset($columns['inscripcions']['TIPUS_DOCUMENT'])
            === isset($columns['inscripcions']['PAIS_EMISSOR_DOCUMENT']);
        $legacyPending = $checks['inscripcions_innodb']
            && $checks['inscripcions_columns']
            && $checks['inscripcions_single_column_unique_keys']
            && $checks['uc020b_pending_enrollment_request_innodb']
            && $checks['uc020b_pending_enrollment_request_columns']
            && $checks['uc020b_pending_enrollment_request_single_column_unique_keys'];
        $pending = $legacyPending && $checks['inscripcions_typed_document_columns']
            && $checks['inscripcions_original_form_columns'];
        $projection = $legacyPending
            && $checks['inscripcions_document_columns_consistent']
            && $checks['uc020b_web_projection_receipt_innodb']
            && $checks['uc020b_web_projection_receipt_columns']
            && $checks['uc020b_web_projection_receipt_single_column_unique_keys'];
        return [
            'checks' => $checks,
            'gates' => [
                'pending_schema_ready_for_deferred_tests' => $pending,
                'legacy_pending_schema_ready_for_deferred_tests' => $legacyPending,
                'projection_schema_ready_for_deferred_tests' => $projection,
                'payment_authorized' => false,
                'migration_authorized' => false,
                'deploy_authorized' => false,
            ],
            'table_engines' => $engines,
        ];
    }

    private function read(string $sql): array
    {
        $stmt = $this->web->prepare($sql);
        if ($stmt === false || $stmt->execute() !== true) {
            throw new RuntimeException('UC020B_SCHEMA_READ_UNAVAILABLE', 503);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>500) {
            throw new RuntimeException('UC020B_SCHEMA_RESULT_UNAVAILABLE', 503);
        }
        return $rows;
    }
}
