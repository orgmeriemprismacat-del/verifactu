<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocCourseChangePricingReader;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Repository\UsocLifecycleExecutionRepository;
use Prisma\Sif\Service\UsocCourseChangeCommandService;
use Prisma\Sif\Service\UsocCourseChangeExecutionPreparationService;
use Prisma\Sif\Service\UsocCourseChangeFundPlanService;
use Prisma\Sif\Service\UsocCourseChangePreviewService;
use Prisma\Sif\Service\UsocCourseChangeTargetResolver;
use Prisma\Sif\Service\UsocLifecycleGuardService;
use Prisma\Sif\Service\UsocLifecyclePlanService;
use Prisma\Sif\Tests\Support\TestDatabase;

// Disposable, specifically named database only. This is a focused schema fixture,
// not the complete SIF migration suite or evidence of a production schema.
$db = TestDatabase::connect();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_test_uc013_preparation') {
    throw new RuntimeException('This runner requires dedicated sif_test_uc013_preparation');
}
if (($argv[1] ?? '') === 'race-worker') {
    echo 'READY:' . $db->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n";
    flush();
    $db->beginTransaction();
    try {
        (new UsocLifecycleExecutionRepository(new UuidGenerator()))->begin(
            $db, 'race-child', 'race', 1, 101, $argv[2] ?? 'COURSE_CHANGE', 'operator', ['GESTIO'], [], []
        );
        $db->commit();
        echo "UNEXPECTED_SUCCESS\n";
        exit(1);
    } catch (SifException $error) {
        if ($db->inTransaction()) $db->rollBack();
        echo 'REJECTED:' . $error->getCode() . "\n";
        exit($error->getCode() === 409 ? 0 : 1);
    }
}
$passed = 0;
$check = static function (bool $ok, string $message) use (&$passed): void {
    if (!$ok) throw new RuntimeException($message);
    ++$passed;
};
$reject = static function (callable $call, int $code) use ($check): void {
    try { $call(); throw new LogicException('Expected rejection'); }
    catch (SifException $error) { $check($error->getCode() === $code, 'Unexpected rejection: ' . $error->getMessage()); }
};
foreach (['payment_action_event', 'sif_audit_event', 'internal_api_request', 'usoc_lifecycle_execution', 'usoc_financing_case', 'payment_allocation', 'payment_transaction', 'factura', 'inscripcions', 'curs', 'descomptes', 'preu', 'params'] as $table) {
    $db->exec('DROP TABLE IF EXISTS ' . $table);
}
$db->exec("CREATE TABLE factura (UUID_FACTURA CHAR(36) PRIMARY KEY, ESTAT_FACTURA VARCHAR(30), ESTAT_COBRAMENT VARCHAR(30), TOTAL DECIMAL(12,2)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->exec('CREATE TABLE payment_transaction (UUID_PAYMENT CHAR(36) PRIMARY KEY, ESTAT VARCHAR(30), TIPUS_MOVIMENT VARCHAR(30)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
$db->exec('CREATE TABLE payment_allocation (UUID_PAYMENT CHAR(36), UUID_FACTURA CHAR(36), IMPORT_ASSIGNAT DECIMAL(12,2)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
// Signed API requests also consult the functional audit journal.
$audit = file_get_contents(dirname(__DIR__) . '/database/migrations/2026_09_15_000003_add_functional_audit_control.sql');
foreach (['sif_audit_event', 'payment_action_event'] as $table) {
    if (!preg_match('/CREATE TABLE IF NOT EXISTS ' . $table . ' \(.*?\) ENGINE=InnoDB[^;]*;/s', $audit, $ddl)) {
        throw new RuntimeException('Missing audit fixture DDL for ' . $table);
    }
    $db->exec($ddl[0]);
}
foreach (['2026_09_30_000029_add_usoc_financing_case.sql', '2026_10_02_000032_add_usoc_lifecycle_execution.sql', '2026_10_02_000033_allow_usoc_course_change_execution.sql', '2026_10_08_000001_guard_active_usoc_course_change.sql'] as $migration) {
    $db->exec(file_get_contents(dirname(__DIR__) . '/database/migrations/' . $migration));
}
$db->exec("CREATE TABLE inscripcions (ID BIGINT PRIMARY KEY, IDPAG BIGINT, `ANY` INT, MES VARCHAR(16), CURS VARCHAR(64), TIPUS_DESC INT, VALID_DESC INT, USOC_PAYMENT_MODEL VARCHAR(30), `INSC CURS` VARCHAR(2), TIPUS_INSC VARCHAR(2)) ENGINE=InnoDB");
$db->exec('CREATE TABLE curs (`ANY` INT, MES VARCHAR(16), CURS VARCHAR(64), NOM_CURS VARCHAR(100), HORES INT, ID_PREU INT) ENGINE=InnoDB');
$db->exec('CREATE TABLE preu (ID INT PRIMARY KEY, IMPORT DECIMAL(12,2), DATAI DATETIME, DATAF DATETIME) ENGINE=InnoDB');
$db->exec('CREATE TABLE descomptes (ID INT PRIMARY KEY, ID_PREU INT, PREU DECIMAL(12,2), TIPUS INT, USOC_PAYMENT_MODEL VARCHAR(30), USOC_COURSE_YEAR INT, MES VARCHAR(16), CURS VARCHAR(64), USOC_CONTRACT_REF VARCHAR(100), USOC_APPROVAL_REF VARCHAR(100), USOC_APPROVED_BY VARCHAR(100), DATAI DATETIME, DATAF DATETIME) ENGINE=InnoDB');
$db->exec('CREATE TABLE params (PARAM VARCHAR(50), TIPUS VARCHAR(30), VALOR VARCHAR(30), DATAI DATETIME, DATAF DATETIME) ENGINE=InnoDB');
$db->exec("INSERT INTO factura VALUES ('student-source', 'ISSUED', 'PAID', 10.00), ('entity-source', 'ISSUED', 'PARTIAL', 70.00)");
$db->exec("INSERT INTO payment_transaction VALUES ('student-charge', 'CONFIRMED', 'CHARGE'), ('entity-charge', 'CONFIRMED', 'CHARGE'), ('entity-refund', 'CONFIRMED', 'REFUND')");
$db->exec("INSERT INTO payment_allocation VALUES ('student-charge', 'student-source', 10.00), ('entity-charge', 'entity-source', 20.00), ('entity-refund', 'entity-source', 5.00)");
$db->exec("INSERT INTO inscripcions VALUES (1,101,2026,'10','CURS-A',4,1,'ENTITY_FINANCING','1',NULL)");
$db->exec("INSERT INTO curs VALUES (2026,'10','CURS-A','Source',30,1), (2027,'01','CURS-B','Target',45,2)");
$db->exec("INSERT INTO preu VALUES (2,120.00,'2020-01-01',NULL)");
$db->exec("INSERT INTO descomptes VALUES (7,2,90.00,0,'ENTITY_FINANCING',2027,'01','CURS-B','contract-1','approval-1','operator','2020-01-01',NULL)");
$db->exec("INSERT INTO params VALUES ('despeses-gestio','30','2.25','2020-01-01',NULL)");
$cases = new UsocFinancingCaseRepository(new UuidGenerator());
$cases->recordStudentInvoice($db,1,101,'student-source','10.00','70.00','source');
$cases->recordEntityInvoice($db,1,101,'student-source','entity-source','10.00','70.00','source');
$executions = new UsocLifecycleExecutionRepository(new UuidGenerator());
$preview = new UsocCourseChangePreviewService(new UsocLifecyclePlanService($cases,new UsocLifecycleGuardService($cases)), new UsocCourseChangeTargetResolver(),new UsocCourseChangeFundPlanService());
$commands = new UsocCourseChangeCommandService($db,new UsocCourseChangePricingReader(),$cases,$executions,$preview,new UsocCourseChangeExecutionPreparationService($preview,$executions));
$target = ['year'=>'2027','month'=>'01','course'=>'CURS-B','change_number'=>4];
$before = [$db->query('SELECT COUNT(*) FROM factura')->fetchColumn(),$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()];
$result = $commands->preview($db,$db,1,101,$target);
$check($result['pricing']['contract_quote']['base_amount'] === '120.00', 'Original course price');
$check($result['pricing']['contract_quote']['discount_amount'] === '30.00', 'Real commercial discount');
$check($result['pricing']['contract_quote']['contract_amount'] === '90.00', 'Contractual net');
$check($result['pricing']['target_student_course_amount'] === '10.00', 'Fixed student contribution');
$check($result['preview']['target']['target_entity_course_amount'] === '80.00', 'Entity share');
$check($result['preview']['target']['target_student_total'] === '12.25', 'Source-hours management fee');
$check($result['preview']['fund_plan']['payers']['student']['compensate_amount'] === '10.00', 'Student funds isolated');
$check($result['preview']['fund_plan']['payers']['entity']['compensate_amount'] === '15.00', 'Entity confirmed net funds');
$check($result['preview']['fund_plan']['payers']['entity']['amount_due'] === '65.00', 'Entity debt remains separate');
$check($result['preview']['can_execute'] === false, 'Preview cannot execute');
$check((int)$db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn() === 0, 'Preview has no persistence');
$reject(fn()=>$commands->preview($db,$db,1,101,$target+['target_standard_course_amount'=>'0.01']),422);
$db->exec('UPDATE descomptes SET PREU = 91.00 WHERE ID = 7');
$reject(fn()=>$commands->prepare($db,$db,1,101,'request-1','operator',['GESTIO'],$target,$result['pricing_fingerprint']),409);
$check((int)$db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn() === 0, 'Stale price leaves no preparation');
$db->exec('UPDATE descomptes SET PREU = 90.00 WHERE ID = 7');
$first = $commands->prepare($db,$db,1,101,'request-1','operator',['GESTIO'],$target,$result['pricing_fingerprint']);
$check($first['preparation']['state'] === 'REQUESTED', 'Durable preparation');
$db->exec('UPDATE descomptes SET PREU = 95.00 WHERE ID = 7');
$retry = $commands->prepare($db,$db,1,101,'request-1','operator',['GESTIO'],$target,$result['pricing_fingerprint']);
$check($retry['preparation']['idempotency_reused'] === true, 'MySQL JSON replay');
$check($retry['pricing']['contract_quote']['contract_amount'] === '90.00', 'Replay freezes original quote');
$reject(fn()=>$commands->prepare($db,$db,1,101,'request-1','other',['GESTIO'],$target,$result['pricing_fingerprint']),403);
$reject(fn()=>$commands->status('other','request-1'),403);
$reject(fn()=>$commands->prepare($db,$db,1,101,'request-1','operator',['GESTIO'],array_replace($target,['month'=>'02']),$result['pricing_fingerprint']),409);
$latest = $commands->preview($db,$db,1,101,$target);
$reject(fn()=>$commands->prepare($db,$db,1,101,'request-2','operator',['GESTIO'],$target,$latest['pricing_fingerprint']),409);
$check((int)$db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn() === 1, 'Only one active request');
$status = $commands->status('operator','request-1');
$check($status['execution']['pricing']['contract_quote']['contract_amount'] === '90.00', 'Status uses frozen quote');
$db->exec("UPDATE usoc_lifecycle_execution SET RESULT_JSON = '{\"phase\":\"FISCAL_EXECUTING\"}' WHERE REQUEST_ID = 'request-1'");
$reject(fn()=>$commands->prepare($db,$db,1,101,'request-1','operator',['GESTIO'],$target,$result['pricing_fingerprint']),409);
$check($commands->status('operator','request-1')['execution']['phase'] === 'FISCAL_EXECUTING', 'Interrupted phase visible without re-execution');
$check($before === [$db->query('SELECT COUNT(*) FROM factura')->fetchColumn(),$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()], 'Preparation does not issue invoices or payments');
$db->exec("UPDATE inscripcions SET USOC_PAYMENT_MODEL = 'AFFILIATE_DISCOUNT' WHERE ID = 1");
$reject(fn()=>$commands->preview($db,$db,1,101,$target),409);
$db->exec("UPDATE inscripcions SET USOC_PAYMENT_MODEL = 'ENTITY_FINANCING' WHERE ID = 1");
$db->exec("INSERT INTO descomptes SELECT 8,ID_PREU,PREU,TIPUS,USOC_PAYMENT_MODEL,USOC_COURSE_YEAR,MES,CURS,USOC_CONTRACT_REF,USOC_APPROVAL_REF,USOC_APPROVED_BY,DATAI,DATAF FROM descomptes WHERE ID = 7");
$reject(fn()=>$commands->preview($db,$db,1,101,$target),409);
// Real canonical intranet signer -> HMAC-authenticated SIF HTTP API -> MySQL.
$db->exec('DELETE FROM usoc_lifecycle_execution');
$db->exec('DELETE FROM descomptes WHERE ID = 8');
$db->exec('UPDATE descomptes SET PREU = 90.00 WHERE ID = 7');
$db->exec(file_get_contents(dirname(__DIR__) . '/database/migrations/2026_09_29_000009_add_internal_api_replay_guard.sql'));
require_once dirname(__DIR__,2) . '/intranet/SifInternalUsocClient.php';
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($socket === false) throw new RuntimeException($error);
$address = stream_socket_get_name($socket,false); fclose($socket);
$serverLog = tempnam(sys_get_temp_dir(),'uc013-http-');
$server = null;
$allowHttp = getenv('SIF_INTERNAL_API_ALLOW_HTTP');
try {
    $environment = array_merge(getenv(), [
        'SIF_INTERNAL_API_KEY_ID'=>'uc013-local-fixture', 'SIF_INTERNAL_API_SECRET'=>'uc013-synthetic-hmac-key',
        'SIF_INTERNAL_USOC_SIGNED_PATH'=>'/api/usoc/manage.php', 'SIF_USOC_MANAGE_ROLES'=>'GESTIO',
        'SIF_LEGACY_DB_DSN'=>getenv('SIF_DB_DSN'), 'SIF_LEGACY_DB_USER'=>getenv('SIF_DB_USER'), 'SIF_LEGACY_DB_PASSWORD'=>getenv('SIF_DB_PASSWORD'),
        'SIF_LEGACY_INTRANET_DB_DSN'=>getenv('SIF_DB_DSN'), 'SIF_LEGACY_INTRANET_DB_USER'=>getenv('SIF_DB_USER'), 'SIF_LEGACY_INTRANET_DB_PASSWORD'=>getenv('SIF_DB_PASSWORD'),
    ]);
    $server = proc_open([PHP_BINARY,'-S',$address,'-t',dirname(__DIR__) . '/public'],
        [['pipe','r'],['file',$serverLog,'a'],['file',$serverLog,'a']], $pipes, null, $environment);
    if (!is_resource($server)) throw new RuntimeException('Could not start SIF HTTP fixture');
    fclose($pipes[0]);
    for ($attempt=0;$attempt<100;++$attempt) {
        $ready = @stream_socket_client('tcp://' . $address,$errno,$error,0.1);
        if ($ready !== false) { fclose($ready); break; }
        usleep(20000);
    }
    putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');
    $client = new SifInternalUsocClient('http://' . $address . '/api/usoc/manage.php','/api/usoc/manage.php','uc013-local-fixture','uc013-synthetic-hmac-key');
    $http = $client->courseChangePreview('operator',['GESTIO'],1,101,$target);
    $check(($http['_http_status'] ?? 0) === 200 && ($http['pricing']['contract_quote']['student_amount'] ?? null) === '10.00', 'Signed HTTP preview: ' . json_encode($http));
    $prepared = $client->prepareCourseChange('operator',['GESTIO'],1,101,'http-request',$target,$http['pricing_fingerprint']);
    $check(($prepared['_http_status'] ?? 0) === 200 && ($prepared['preparation']['state'] ?? '') === 'REQUESTED', 'Signed HTTP preparation');
    $reused = $client->prepareCourseChange('operator',['GESTIO'],1,101,'http-request',$target,$http['pricing_fingerprint']);
    $check(($reused['preparation']['idempotency_reused'] ?? false) === true, 'HTTP retry freezes same request');
    $status = $client->courseChangeExecutionStatus('operator',['GESTIO'],'http-request');
    $check(($status['_http_status'] ?? 0) === 200 && ($status['execution']['can_execute'] ?? true) === false, 'HTTP status does not authorize fiscal effects');
    $denied = $client->courseChangeExecutionStatus('other',['GESTIO'],'http-request');
    $check(($denied['_http_status'] ?? 0) === 403, 'HTTP ownership');
    $denied = $client->courseChangePreview('operator',['LECTURA'],1,101,$target);
    $check(($denied['_http_status'] ?? 0) === 403, 'HTTP management role required');
    $denied = $client->courseChangePreview('operator',['GESTIO'],1,101,$target+['management_fee'=>'0.01']);
    $check(($denied['_http_status'] ?? 0) === 422, 'HTTP refuses browser-supplied money');
    $badClient = new SifInternalUsocClient('http://' . $address . '/api/usoc/manage.php','/api/usoc/manage.php','uc013-local-fixture','incorrect-synthetic-hmac-key');
    $denied = $badClient->courseChangePreview('operator',['GESTIO'],1,101,$target);
    $check(($denied['_http_status'] ?? 0) === 401, 'HTTP rejects invalid HMAC');
    $check((int)$db->query("SELECT COUNT(*) FROM internal_api_request WHERE ACTOR_ID = 'operator'")->fetchColumn() === 6, 'Real HMAC nonce ledger used');
} finally {
    putenv($allowHttp === false ? 'SIF_INTERNAL_API_ALLOW_HTTP' : 'SIF_INTERNAL_API_ALLOW_HTTP=' . $allowHttp);
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    unlink($serverLog);
}

// Real competing PHP/MySQL transactions: both operations share the parent lock.
foreach (['COURSE_CHANGE', 'CANCELLATION'] as $competingOperation) {
    $db->exec('DELETE FROM usoc_lifecycle_execution');
    $db->beginTransaction();
    $db->query('SELECT ID FROM usoc_financing_case WHERE ID_INSC = 1 AND IDPAG = 101 FOR UPDATE')->fetchColumn();
    $worker = proc_open([PHP_BINARY, __FILE__, 'race-worker', $competingOperation],
        [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
    if (!is_resource($worker)) throw new RuntimeException('Could not start competing worker');
    fclose($pipes[0]);
    try {
        $ready = trim((string) fgets($pipes[1]));
        $check(preg_match('/^READY:([0-9]+)$/D', $ready, $match) === 1, 'Worker connected');
        $waiting = false;
        $observer = TestDatabase::connect();
        for ($attempt = 0; $attempt < 100; ++$attempt) {
            $transactions = $observer->query('SELECT t.PROCESSLIST_ID AS TRX_MYSQL_THREAD_ID FROM performance_schema.data_lock_waits w INNER JOIN performance_schema.threads t ON t.THREAD_ID = w.REQUESTING_THREAD_ID')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($transactions as $transaction) {
                if ((int) $transaction['TRX_MYSQL_THREAD_ID'] === (int) $match[1]) {
                    $waiting = true;
                    break 2;
                }
            }
            usleep(50000);
        }
        if (!$waiting) {
            stream_set_blocking($pipes[2], false);
            throw new RuntimeException('No observed lock wait for ' . $ready . ': ' . json_encode($observer->query('SELECT TRX_MYSQL_THREAD_ID,TRX_STATE,TRX_QUERY FROM information_schema.INNODB_TRX')->fetchAll(PDO::FETCH_ASSOC)) . ' worker=' . stream_get_contents($pipes[2]));
        }
        $check($waiting, 'Competing worker waits for the source case row lock');
        $executions->begin($db,'race-parent','race',1,101,'COURSE_CHANGE','operator',['GESTIO'],[],[]);
        $db->commit();
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($worker); $worker = null;
        $check($exit === 0 && str_contains($output, 'REJECTED:409'), 'Competing lifecycle request conflicts: ' . $error . $output);
        $check((int)$db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn() === 1, 'One durable winner after real contention');
    } finally {
        if ($db->inTransaction()) $db->rollBack();
        if (is_resource($worker)) { proc_terminate($worker); proc_close($worker); }
    }
}
echo "UC-013 course-change preparation MySQL: {$passed} passed, 0 failed\n";
