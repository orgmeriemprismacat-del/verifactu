<?php
declare(strict_types=1);

// This test is deliberately runnable without ext-mysqli. The test-only
// exception double is used exclusively by this CLI test, never in the app.
if (!class_exists('mysqli_sql_exception')) {
    class mysqli_sql_exception extends RuntimeException {
        public function getSqlState(): string { return '23000'; }
    }
}

require_once __DIR__ . '/../app/inc/Uc107CourseFailureDiagnostic.php';

$cases = [
    [new RuntimeException('UC107_ATTEMPT_REVIEW_REQUIRED'), 'UC107_LOCK_AND_RECEIPT', true, false, 'CURS_PENDING_REVIEW', 409],
    [new RuntimeException('UC107_EXISTING_ACTIVE_ENROLLMENT'), 'UC107_LOCK_AND_RECEIPT', true, false, 'CURS_ACADEMIC_CONFLICT', 409],
    [new RuntimeException('UC106_SMTP_UNCONFIRMED'), 'PRECOMMIT_SMTP_COPY', true, false, 'CURS_SMTP_UNCONFIRMED', 409],
    [new RuntimeException('UC107_LOCK_UNAVAILABLE'), 'UC107_LOCK_AND_RECEIPT', true, false, 'CURS_LOCK_UNCERTAIN', 409],
    [new RuntimeException('UC107_JOURNAL_SCHEMA_REQUIRED'), 'UC107_LOCK_AND_RECEIPT', true, false, 'CURS_DATABASE_PREFLIGHT', 409],
    [new mysqli_sql_exception('SQL contains a DNI=abc123, not safe', 1062), 'INSCRIPCIONS_INSERT_EXECUTE', true, false, 'CURS_SQL_INSERT', 409],
    [new mysqli_sql_exception('my mail secret', 2014), 'SMTP_CREDENTIALS_PRIMARY', true, false, 'CURS_SQL_COMMANDS_OUT_OF_SYNC', 409],
    [new mysqli_sql_exception('bad stmt', 1146), 'POST_INSERT_SNAPSHOTS', true, false, 'CURS_SQL_PRICE', 409],
    [new mysqli_sql_exception('bad commit', 1205), 'BUSINESS_COMMIT', true, false, 'CURS_SQL_COMMIT', 409],
    [new mysqli_sql_exception('other', 1213), 'COURSE_ALERT_SELECT', true, false, 'CURS_SQL_ALERT', 409],
    [new RuntimeException('after commit'), 'POSTCOMMIT_SMTP', true, true, 'CURS_POSTCOMMIT_UNCERTAIN', 409],
    [new RuntimeException('after commit'), 'UC106_POSTCOMMIT_ACK', true, false, 'CURS_POSTCOMMIT_UNCERTAIN', 409],
    [new RuntimeException('unknown'), 'UNKNOWN_FROM_FORM_abc', true, false, 'CURS_INTERNAL_FAILURE', 409],
    [new RuntimeException('auth', 403), 'BEFORE_UC107', false, false, 'CURS_PREPARATION_FAILURE', 403],
    [new RuntimeException('server'), 'BEFORE_UC107', false, false, 'CURS_PREPARATION_FAILURE', 503],
    [new RuntimeException('Origen de petició no autoritzat', 403), 'REQUEST_AUTHORIZATION', false, false, 'CURS_REQUEST_AUTHORIZATION', 403],
    [new RuntimeException('Dedicated WEB writer unavailable or privileges not verified', 503), 'WEB_WRITER_CONFIG', false, false, 'CURS_WEB_WRITER_UNAVAILABLE', 503],
    [new RuntimeException('UC087_WEB_SCHEMA_MIGRATION_REQUIRED'), 'DOCUMENT_SCHEMA_PREFLIGHT', false, false, 'CURS_DOCUMENT_SCHEMA_REQUIRED', 503],
    [new RuntimeException('ADDRESS_SCHEMA_MIGRATION_REQUIRED', 503), 'POSTAL_SCHEMA_PREFLIGHT', false, false, 'CURS_ADDRESS_SCHEMA_REQUIRED', 503],
    [new RuntimeException('COURSE_INFO_NOT_UNIQUE_OR_INVALID'), 'COURSE_INFO_SELECT', false, false, 'CURS_COURSE_METADATA_UNAVAILABLE', 503],
    [new Exception('', 1008), 'FORM_PREPARATION', false, false, 'CURS_FORM_INVALID', 422],
    [new RuntimeException('UC087_WEB_SCHEMA_MIGRATION_REQUIRED'), 'BEFORE_UC107', false, false, 'CURS_DOCUMENT_SCHEMA_REQUIRED', 503],
    [new RuntimeException('ADDRESS_SCHEMA_MIGRATION_REQUIRED', 503), 'BEFORE_UC107', false, false, 'CURS_ADDRESS_SCHEMA_REQUIRED', 503],
];

$assertions = 0;
foreach ($cases as [$error, $stage, $attempted, $committed, $expectedCode, $expectedStatus]) {
    $d = Uc107CourseFailureDiagnostic::inspect($error, $stage, $attempted, $committed);
    if ($d['code'] !== $expectedCode || $d['status'] !== $expectedStatus) {
        throw new RuntimeException("Invalid mapping for {$expectedCode}");
    }
    if (preg_match('/^[a-f0-9]{16}$/D', $d['reference']) !== 1) throw new RuntimeException('Invalid reference');
    if ($d['stage'] !== (str_starts_with($stage, 'UNKNOWN_') ? 'UNKNOWN' : $stage)) throw new RuntimeException('Unsafe stage');
    $assertions += 4;
}

$d = Uc107CourseFailureDiagnostic::inspect(
    new mysqli_sql_exception('PII: secret', 2014), 'INSCRIPCIONS_INSERT_EXECUTE', true, false
);
$expectedState = strtoupper((string) (new mysqli_sql_exception('test', 2014))->getSqlState());
if ($d['errno'] !== 2014 || $d['sqlstate'] !== $expectedState) {
    throw new RuntimeException('Missing SQL diagnostics');
}
$assertions += 2;

$duplicate = Uc107CourseFailureDiagnostic::inspect(
    new RuntimeException('UC107_EXISTING_ACTIVE_ENROLLMENT'), 'UC107_LOCK_AND_RECEIPT', true, false
);
ob_start();
Uc107CourseFailureDiagnostic::respond($duplicate);
$duplicateBody = ob_get_clean();
if ($duplicateBody !== 'Error: Ja estàs inscrit/a en aquest curs i edició. Si necessites modificar la teva inscripció o tens dubtes, contacta amb Secretaria.'
    || http_response_code() !== 409 || str_contains($duplicateBody, $duplicate['reference'])
    || str_contains($duplicateBody, $duplicate['code'])) {
    throw new RuntimeException('Invalid confirmed duplicate response');
}
$assertions += 4;

ob_start();
Uc107CourseFailureDiagnostic::respond($d);
$body = ob_get_clean();
if (str_contains($body, 'secret') || str_contains($body, 'PII')
    || !str_contains($body, 'CURS_SQL_COMMANDS_OUT_OF_SYNC') || !str_contains($body, $d['reference'])) {
    throw new RuntimeException('Unsafe public response');
}
$assertions += 3;

$unknown = Uc107CourseFailureDiagnostic::inspect(new RuntimeException('password=secret; identity=PII'), 'WEB_WRITER_CONNECT', false, false);
if ($unknown['reason'] !== 'UNCLASSIFIED' || str_contains(json_encode($unknown), 'secret') || str_contains(json_encode($unknown), 'PII')) {
    throw new RuntimeException('Diagnostic leaked arbitrary exception data');
}
$assertions += 3;
require_once __DIR__ . '/../app/inc/Uc087EnrollmentSchemaGuard.php';
$columns = [
    'dni'=>['type'=>'varchar','length'=>30,'nullable'=>'NO','extra'=>''],
    'tipus_document'=>['type'=>'varchar','length'=>24,'nullable'=>'YES','extra'=>''],
    'pais_emissor_document'=>['type'=>'char','length'=>2,'nullable'=>'YES','extra'=>''],
];
Uc087EnrollmentSchemaGuard::assertColumns($columns);
$assertions++;
$columns['dni']['length']=9;
try {
    Uc087EnrollmentSchemaGuard::assertColumns($columns);
    throw new LogicException('Truncated schema accepted');
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'UC087_WEB_SCHEMA_MIGRATION_REQUIRED') throw $error;
}
$assertions++;
echo "UC107 CURS typed failure diagnostics PASS ({$assertions} checks; no DB/HTTP)\n";
