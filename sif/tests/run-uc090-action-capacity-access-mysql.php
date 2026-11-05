<?php
declare(strict_types=1);

// This focused test uses new, synthetic migration_lab_* tables, not a restored
// SIF schema. It proves the additive capacity SQL and production authorization
// against MySQL. Whole-prefix/ledger qualification belongs to the prefix suite.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\LateDiscountPostpaymentCaseAccess;
use Prisma\Sif\Database\Uc090ReviewerActionCapacityMigrationGuard;

$socket = getenv('PRISMA_UC090_ACCESS_MYSQL_SOCKET');
$expected = getenv('PRISMA_UC090_ACCESS_SERVER_UUID');
if (!is_string($socket) || $socket === '') { fwrite(STDERR, "SKIP: isolated UC090 socket required\n"); exit(77); }
if (!is_string($expected) || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $expected) !== 1) {
    throw new RuntimeException('Explicit isolated UC090 UUID required');
}
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
$dsn = 'mysql:unix_socket=' . $socket . ';charset=utf8mb4';
$admin = new PDO($dsn, 'root', '', $options);
if ($admin->query('SELECT VERSION()')->fetchColumn() !== '8.0.40'
    || $admin->query('SELECT @@server_uuid')->fetchColumn() !== $expected
    || (string)$admin->query('SELECT @@skip_networking')->fetchColumn() !== '1'
    || !str_contains((string)$admin->query('SELECT @@SESSION.sql_mode')->fetchColumn(), 'STRICT_TRANS_TABLES')) {
    throw new RuntimeException('Verified strict MySQL8.0.40 socket-only lab required');
}
$schema = 'migration_lab_uc090_access_' . bin2hex(random_bytes(8));
if (preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D', $schema) !== 1) throw new LogicException('New lab name required');
echo json_encode(['new_synthetic_schema' => $schema], JSON_THROW_ON_ERROR) . "\n";
$admin->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$db = new PDO($dsn . ';dbname=' . $schema, 'root', '', $options);
$db->exec('CREATE TABLE uc090_postpayment_request (
    REQUEST_ID CHAR(36) NOT NULL PRIMARY KEY, SOURCE_REF VARCHAR(100) NOT NULL,
    SOURCE_HASH CHAR(64) NOT NULL, ID_INSC BIGINT NOT NULL, UUID_PAYMENT CHAR(36) NOT NULL,
    REQUESTED_DISCOUNT_TYPE SMALLINT NOT NULL, STATUS VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

$actions = [
    'UC090_APPROVE_POSTPAY', 'UC090_AUTHORIZE_PRICE', 'UC090_ATTACH_PROOF',
    'UC090_REVIEW_PROOF', 'UC090_AUTHORIZE_PAYER', 'UC090_SETTLE_CREDIT',
    'UC090_SETTLE_REFUND', 'UC090_RECONCILE_NOTIFICATION',
    'UC090_AUTHORIZE_FAMILY_FISCAL', 'UC090_EXECUTE_FAMILY_FISCAL',
    'UC090_SETTLE_FAMILY_PAYER', 'UC090_SETTLE_FAMILY_CREDIT',
    'UC090_SETTLE_FAMILY_REFUND', 'UC090_NOTIFY_FAMILY_PAYER',
    'UC090_RECONCILE_FAMILY_NOTIFICATION',
];
$db->exec("CREATE TABLE uc090_postpayment_reviewer_grant (
    REQUEST_ID CHAR(36) NOT NULL, ACTOR_ID VARCHAR(100) NOT NULL,
    ACTION_CODE VARCHAR(30) NOT NULL, GRANTED_BY VARCHAR(100) NOT NULL,
    EXPIRES_AT DATETIME NOT NULL, REVOKED_AT DATETIME NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (REQUEST_ID,ACTOR_ID,ACTION_CODE),
    KEY idx_uc090_review_expiry (EXPIRES_AT,REVOKED_AT),
    CONSTRAINT fk_uc090_review_request FOREIGN KEY (REQUEST_ID)
        REFERENCES uc090_postpayment_request(REQUEST_ID),
    CONSTRAINT chk_uc090_review_action CHECK (ACTION_CODE IN ('" . implode("','", $actions) . "'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$claim = [
    'request_id' => '44444444-4444-4444-8444-444444444444',
    'source_ref' => 'UC090.REQUEST.' . str_repeat('b', 64),
    'source_fingerprint' => str_repeat('a', 64), 'id_insc' => 42,
    'uuid_payment' => '11111111-1111-4111-8111-111111111111',
    'requested_discount_type' => 5, 'status' => 'PENDING_COMMERCIAL_REVIEW',
];
$foreignRequest = '55555555-5555-4555-8555-555555555555';
$stmt = $db->prepare('INSERT INTO uc090_postpayment_request VALUES (?,?,?,?,?,?,?)');
foreach ([$claim['request_id'], $foreignRequest] as $request) {
    $stmt->execute([$request, $claim['source_ref'], $claim['source_fingerprint'], 42,
        $claim['uuid_payment'], 5, $claim['status']]);
}
$insert = $db->prepare('INSERT INTO uc090_postpayment_reviewer_grant '
    . '(REQUEST_ID,ACTOR_ID,ACTION_CODE,GRANTED_BY,EXPIRES_AT,REVOKED_AT) VALUES (?,?,?,?,?,?)');
$insert->execute([$claim['request_id'], 'preserved-reviewer', $actions[0], 'synthetic-direction',
    '2099-12-31 23:59:59', null]);
$passed = 0;
$ok = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('UC090 native: ' . $label);
    ++$passed;
};
$oldRows = $db->query('SELECT * FROM uc090_postpayment_reviewer_grant ORDER BY REQUEST_ID,ACTOR_ID,ACTION_CODE')->fetchAll(PDO::FETCH_ASSOC);
$oldCreate = $db->query('SHOW CREATE TABLE uc090_postpayment_reviewer_grant')->fetch(PDO::FETCH_NUM)[1];
$columnSql = "SELECT COLUMN_NAME,ORDINAL_POSITION,COLUMN_DEFAULT,IS_NULLABLE,DATA_TYPE,"
    . "CHARACTER_MAXIMUM_LENGTH,CHARACTER_OCTET_LENGTH,NUMERIC_PRECISION,NUMERIC_SCALE,"
    . "DATETIME_PRECISION,CHARACTER_SET_NAME,COLLATION_NAME,COLUMN_TYPE,COLUMN_KEY,EXTRA,"
    . "COLUMN_COMMENT,GENERATION_EXPRESSION FROM information_schema.COLUMNS "
    . "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='uc090_postpayment_reviewer_grant' ORDER BY ORDINAL_POSITION";
$oldColumns = $db->query($columnSql)->fetchAll(PDO::FETCH_ASSOC);
$tooLong = false;
try { $insert->execute([$claim['request_id'], 'too-long-before', end($actions), 'synthetic-direction', '2099-12-31 23:59:59', null]); }
catch (PDOException $error) { if (($error->errorInfo[1] ?? null) !== 1406) throw $error; $tooLong = true; }
$ok($tooLong, 'strict VARCHAR30 rejects existing35character action');
$migration = dirname(__DIR__) . '/database/migrations/' . Uc090ReviewerActionCapacityMigrationGuard::MIGRATION;
$ok(hash_file('sha256', $migration) === 'e40fe65af1e689937f9ccf2dd93c77e8c92b82680276163fe5b6937564de7089', 'exact new capacity SQL');
$db->exec(file_get_contents($migration));
$newCreate = $db->query('SHOW CREATE TABLE uc090_postpayment_reviewer_grant')->fetch(PDO::FETCH_NUM)[1];
$ok($newCreate === str_replace('`ACTION_CODE` varchar(30) COLLATE utf8mb4_unicode_ci',
    '`ACTION_CODE` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $oldCreate),
    'only declared column capacity changed; attributes,PK,index,FK,CHECK exact');
$expectedColumns = $oldColumns;
foreach ($expectedColumns as &$column) {
    if ($column['COLUMN_NAME'] === 'ACTION_CODE') {
        $column['COLUMN_TYPE'] = 'varchar(64)';
        $column['CHARACTER_MAXIMUM_LENGTH'] = 64;
        $column['CHARACTER_OCTET_LENGTH'] = 256;
    }
}
unset($column);
$ok($db->query($columnSql)->fetchAll(PDO::FETCH_ASSOC) === $expectedColumns,
    'complete column metadata differs only in exact capacity fields');
$ok($db->query('SELECT * FROM uc090_postpayment_reviewer_grant ORDER BY REQUEST_ID,ACTOR_ID,ACTION_CODE')->fetchAll(PDO::FETCH_ASSOC) === $oldRows,
    'every preexisting synthetic grant cell including microsecond timestamp preserved');
$unknownDenied = false;
try { $insert->execute([$claim['request_id'], 'unknown', 'UC090_UNKNOWN', 'synthetic-direction', '2099-12-31 23:59:59', null]); }
catch (PDOException $error) { if (($error->errorInfo[1] ?? null) !== 3819) throw $error; $unknownDenied = true; }
$ok($unknownDenied, 'widened capacity does not broaden15action CHECK');

final class Uc090NativeReadonlyAccessPdo extends PDO {
    public int $reads = 0;
    public int $writes = 0;
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (!str_starts_with($query, 'SELECT ') || !str_contains($query, 'FOR UPDATE')) {
            ++$this->writes; throw new LogicException('Authorizer must use locked SELECT only');
        }
        ++$this->reads;
        return parent::prepare($query, $options);
    }
    public function exec(string $statement): int|false {
        ++$this->writes; throw new LogicException('Authorizer must not write');
    }
}
$read = new Uc090NativeReadonlyAccessPdo($dsn . ';dbname=' . $schema, 'root', '', $options);
foreach ($actions as $i => $action) {
    $actor = 'synthetic-valid-' . $i;
    $insert->execute([$claim['request_id'], $actor, $action, 'synthetic-direction', '2099-12-31 23:59:59', null]);
    $access = new LateDiscountPostpaymentCaseAccess(['UC090_REVIEWER'], $action);
    $read->beginTransaction();
    try { $ok($access->allowed($read, $actor, ['UC090_REVIEWER'], $claim), 'exact action with live grant ' . $action); }
    finally { $read->rollBack(); }
}
foreach (array_slice($actions, -4) as $i => $action) {
    foreach (['absent', 'revoked', 'expired', 'actor', 'request', 'action', 'grantor', 'role'] as $fault) {
        $actor = 'synthetic-denial-' . $i . '-' . $fault;
        if ($fault !== 'absent') {
            $insert->execute([
                $fault === 'request' ? $foreignRequest : $claim['request_id'],
                $fault === 'actor' ? $actor . '-other' : $actor,
                $fault === 'action' ? $actions[0] : $action,
                $fault === 'grantor' ? ' ' : 'synthetic-direction',
                $fault === 'expired' ? '2000-01-01 00:00:00' : '2099-12-31 23:59:59',
                $fault === 'revoked' ? '2026-01-01 00:00:00' : null,
            ]);
        }
        $denied = false;
        $access = new LateDiscountPostpaymentCaseAccess(['UC090_REVIEWER'], $action);
        $read->beginTransaction();
        try { $access->allowed($read, $actor, $fault === 'role' ? ['UC116_READ'] : ['UC090_REVIEWER'], $claim); }
        catch (DomainException $error) { $denied = true; }
        finally { $read->rollBack(); }
        $ok($denied, 'live native grant gate ' . $action . '/' . $fault);
    }
}
$ok($read->writes === 0 && $read->reads > 0, 'production authorizer issues only locked SELECTs');
$ok((string)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='schema_migrations'")->fetchColumn() === '0',
    'focused fixture never creates or changes a migration ledger');
echo json_encode([
    'status' => 'PASS', 'assertions' => $passed, 'server_version' => '8.0.40',
    'server_uuid' => $expected, 'schema' => $schema, 'synthetic_fixture' => true,
    'original_business_rows' => 0, 'authorizer_write_calls' => $read->writes,
    'whole_canonical_prefix_test' => false, 'canonical_ledger_touched' => false,
    'invoice_or_payment_services_invoked' => false,
], JSON_THROW_ON_ERROR) . "\n";
