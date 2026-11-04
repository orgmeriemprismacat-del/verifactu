<?php
declare(strict_types=1);
// php web/tests/course_preparation_diagnostics_no_db.php
// Source-wiring and schema-validator regressions without MySQL, SMTP or payments.
$root = dirname(__DIR__);
$endpoint = file_get_contents($root . '/public/ajax/enviarInscripcio.php');
$preflight = file_get_contents($root . '/app/scripts/preflight-course-dev.php');
if (!is_string($endpoint) || !is_string($preflight)) {
    fwrite(STDERR, "Cannot read WEB source files\n");
    exit(1);
}
$required = [
    "\$enrollmentPreparationStage = 'UC087_SCHEMA'",
    'Uc087EnrollmentSchemaGuard::assertReady(',
    'WEB_ENROLLMENT_PREPARE_FAILED ref=',
    'X-Prisma-Enrollment-Incident:',
    'WEB_ENROLLMENT_COURSE_UNAVAILABLE',
    'WEB_ENROLLMENT_KEY_UNAVAILABLE',
    'Referència: ',
];
// Confirm errors use fixed, non-personal phases and a correlation reference;
// never return SQL, document data or a new request-token to the browser.
$confirmationRequired = [
    "\$enrollmentConfirmationStage = 'NOT_STARTED'",
    "\$enrollmentConfirmationStage = 'MUTEX'",
    "\$enrollmentConfirmationStage = 'RECEIPT_PREFLIGHT'",
    "\$enrollmentConfirmationStage = 'IDPAG_CLAIM'",
    "\$enrollmentConfirmationStage = 'IDPAG_RESERVED'",
    "\$enrollmentConfirmationStage = 'PERSISTENCE'",
    "\$enrollmentConfirmationStage = 'COMMIT_REQUESTED'",
    "\$enrollmentConfirmationStage = 'POSTCOMMIT'",
    'UC107_ENROLLMENT_CONFIRM_FAILED ref=',
    "' mysql_errno='",
    "' previous_kind='",
];
foreach ($confirmationRequired as $needle) {
    if (!str_contains($endpoint, $needle)) {
        fwrite(STDERR, "Missing UC107 confirmation diagnostic: " . $needle . "\\n");
        exit(1);
    }
}
if (str_contains($endpoint, 'echo "Error: no s\'ha pogut confirmar la inscripció. " . $e->getMessage()')
    || !str_contains($endpoint, 'Consulta secretaria abans de tornar a provar-ho. Referència: ')) {
    fwrite(STDERR, "UC107 public error is unsafe or not correlated\\n");
    exit(1);
}

foreach ($required as $needle) {
    if (!str_contains($endpoint, $needle)) {
        fwrite(STDERR, "Missing endpoint diagnostic: " . $needle . "\n");
        exit(1);
    }
}
foreach (['uc087_student_document_schema_ready', 'uc107_receipt_innodb',
    'uc106_attempt_journal_innodb', 'enrollment_encryption_key_present'] as $needle) {
    if (substr_count($preflight, "'" . $needle . "'") < 2) {
        fwrite(STDERR, "Missing DEV preflight gate: " . $needle . "\n");
        exit(1);
    }
}
if (str_contains($endpoint, 'error_log($e->getMessage())')
    || str_contains($endpoint, 'echo $e->getMessage()')) {
    fwrite(STDERR, "Exception details must not leak\n");
    exit(1);
}
require_once $root . '/app/inc/Uc087EnrollmentSchemaGuard.php';
$valid = [
    'DNI' => ['type' => 'varchar', 'length' => 30, 'nullable' => 'NO', 'extra' => ''],
    'TIPUS_DOCUMENT' => ['type' => 'varchar', 'length' => 24, 'nullable' => 'YES', 'extra' => ''],
    'PAIS_EMISSOR_DOCUMENT' => ['type' => 'char', 'length' => 2, 'nullable' => 'YES', 'extra' => ''],
];
Uc087EnrollmentSchemaGuard::assertColumns($valid);
foreach ([
    array_diff_key($valid, ['TIPUS_DOCUMENT' => true]),
    array_replace($valid, [
        'DNI' => ['type' => 'varchar', 'length' => 10, 'nullable' => 'NO', 'extra' => ''],
    ]),
    array_replace($valid, [
        'TIPUS_DOCUMENT' => ['type' => 'varchar', 'length' => 24, 'nullable' => 'YES', 'extra' => 'VIRTUAL GENERATED'],
    ]),
] as $columns) {
    try {
        Uc087EnrollmentSchemaGuard::assertColumns($columns);
        fwrite(STDERR, "Invalid document schema was accepted\n");
        exit(1);
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'UC087_WEB_SCHEMA_MIGRATION_REQUIRED') {
            throw $error;
        }
    }
}
echo "course_preparation_diagnostics_no_db: PASS\n";
