<?php

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Service\LegacyReconciliationComparisonService;
use Prisma\Sif\Service\LegacyReconciliationEvidence;
use Prisma\Sif\Service\LegacySummaryRecoveryService;
use Prisma\Sif\Service\LegacySyncPostCommitVerifier;
use Prisma\Sif\Repository\LegacySyncRepository;

// Only creates disposable fixtures on the explicitly configured local TEST server.
// UC053 V3 fixture adaptation: schema and HTTP/MySQL execution remain a separate,
// explicitly deferred environment gate. PHP lint does not execute this suite.
$dsn = (string) getenv('SIF_DB_DSN');
if (getenv('SIF_ENV') !== 'test'
    || !preg_match('/^mysql:host=127\.0\.0\.1;port=[0-9]+;dbname=sif_test;charset=utf8mb4$/D', $dsn)) {
    throw new RuntimeException('UC082 tests require isolated local sif_test configuration');
}
$connect = static fn(string $dsn): PDO => new PDO($dsn, (string) getenv('SIF_DB_USER'),
    (string) getenv('SIF_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$admin = $connect($dsn);
$suffix = bin2hex(random_bytes(5));
$names = ['sif_test_uc082_' . $suffix, 'sif_legacy_test_uc082_' . $suffix];
$pass = 0;
$check = static function (bool $condition, string $message) use (&$pass): void {
    if (!$condition) throw new RuntimeException($message);
    echo "PASS $message\n";
    $pass++;
};
$reject = static function (callable $action, int $code, string $label) use ($check): void {
    try { $action(); } catch (Throwable $error) { $check($error->getCode() === $code, $label); return; }
    throw new RuntimeException('Expected rejection: ' . $label);
};
try {
    foreach ($names as $name) $admin->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $sif = $connect(str_replace('dbname=sif_test;', 'dbname=' . $names[0] . ';', $dsn));
    $web = $connect(str_replace('dbname=sif_test;', 'dbname=' . $names[1] . ';', $dsn));
    $sif->exec('CREATE TABLE factura (UUID_FACTURA CHAR(36) PRIMARY KEY, NUM_VISIBLE VARCHAR(80),
        TIPUS_FACTURA VARCHAR(10), ESTAT_FACTURA VARCHAR(30), ESTAT_COBRAMENT VARCHAR(30),
        ESTAT_AEAT VARCHAR(30), SOURCE_CHANNEL VARCHAR(30), TOTAL DECIMAL(12,2)) ENGINE=InnoDB');
    $sif->exec('CREATE TABLE factura_linia (ID BIGINT AUTO_INCREMENT PRIMARY KEY, UUID_FACTURA CHAR(36),
        SOURCE_TYPE VARCHAR(30), SOURCE_ID BIGINT) ENGINE=InnoDB');
    $sif->exec('CREATE TABLE factura_rectificacio (UUID_FACTURA_RECTIFICATIVA CHAR(36),
        UUID_FACTURA_RECTIFICADA CHAR(36)) ENGINE=InnoDB');
    $sif->exec('CREATE TABLE fact_rels (ID BIGINT AUTO_INCREMENT PRIMARY KEY, UUID_FACTURA CHAR(36),
        SOURCE_TYPE VARCHAR(30), SOURCE_ID BIGINT, RELATION_TYPE VARCHAR(30), ID_FACTURA_LINIA BIGINT NULL,
        IDPAG INT, DS_ORDER VARCHAR(40) NULL, FACTURA_RELACIONADA INT) ENGINE=InnoDB');
    $sif->exec('CREATE TABLE payment_transaction (ID BIGINT AUTO_INCREMENT PRIMARY KEY, UUID_PAYMENT CHAR(36) UNIQUE,
        IDPAG INT, DS_ORDER VARCHAR(40), IMPORT DECIMAL(12,2), ESTAT VARCHAR(30), TIPUS_MOVIMENT VARCHAR(30)) ENGINE=InnoDB');
    $sif->exec('CREATE TABLE enrollment_fund_movement (ID BIGINT AUTO_INCREMENT PRIMARY KEY, UUID_MOVEMENT CHAR(36), MOVEMENT_TYPE VARCHAR(40), ID_INSC_ORIGEN BIGINT, ID_INSC_DESTI BIGINT, IMPORT DECIMAL(12,2), CURRENCY CHAR(3), REVERSES_UUID_MOVEMENT CHAR(36)) ENGINE=InnoDB');
    $sif->exec('CREATE TABLE payment_allocation (ID BIGINT AUTO_INCREMENT PRIMARY KEY,
        UUID_PAYMENT CHAR(36), UUID_FACTURA CHAR(36), IMPORT_ASSIGNAT DECIMAL(12,2)) ENGINE=InnoDB');
    $migration = file_get_contents(dirname(__DIR__) . '/database/migrations/2026_09_15_000003_add_functional_audit_control.sql');
    foreach (['reconciliation_run', 'reconciliation_item', 'sif_audit_event', 'payment_action_event'] as $table) {
        preg_match('/CREATE TABLE IF NOT EXISTS ' . $table . ' \(.*?;\s/s', $migration, $matches);
        $sif->exec($matches[0]);
    }
    $web->exec('CREATE TABLE inscripcions (ID BIGINT PRIMARY KEY, IDPAG INT, FACTURA_RELACIONADA INT, A_PAGAR DECIMAL(12,2), PAGAMENT DECIMAL(12,2), OBSERVACIONS TEXT) ENGINE=InnoDB');
    $web->exec('CREATE TABLE fact_rels (ID BIGINT AUTO_INCREMENT PRIMARY KEY, FACTURA_RELACIONADA INT,
        SIF_UUID_FACTURA CHAR(36), TIPUS_DOCUMENT VARCHAR(30), SYNC_STATE VARCHAR(30)) ENGINE=InnoDB');
    // V3 reads the UC047 structured proof from the first comparison, even when
    // no summary has yet been projected. Missing schema is a distinct defect.
    foreach (['2026_10_27_000001_add_legacy_reconciliation_commands.sql',
        '2026_10_16_000047_add_legacy_summary_projection_journal.sql',
        '2026_10_16_000048_add_legacy_summary_revisions.sql'] as $file) {
        $sif->exec(file_get_contents(dirname(__DIR__) . '/database/migrations/' . $file));
    }
    $web->exec(file_get_contents(dirname(__DIR__, 2) . '/web/database/migrations/2026_10_16_000047_add_sif_summary_state.sql'));
    $invoice = '00000000-0000-4000-8000-000000000001';
    $payment = '00000000-0000-4000-8000-000000000002';
    $sif->prepare("INSERT INTO factura VALUES (?, 'F1-1', 'F1', 'ISSUED', 'PENDING', 'PENDING', 'WEB', 100)")->execute([$invoice]);
    $addSource = static function (int $id) use ($sif, $invoice): void {
        $sif->prepare("INSERT INTO factura_linia (UUID_FACTURA,SOURCE_TYPE,SOURCE_ID) VALUES (?, 'INSCRIPCIO', ?)")->execute([$invoice,$id]);
        $line = (int) $sif->lastInsertId();
        $sif->prepare("INSERT INTO fact_rels (UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,ID_FACTURA_LINIA,IDPAG,FACTURA_RELACIONADA)
            VALUES (?, 'INSCRIPCIO', ?, 'ORIGIN', ?, 10, 20)")->execute([$invoice,$id,$line]);
    };
    $addSource(1);
    $web->prepare("INSERT INTO fact_rels (FACTURA_RELACIONADA,SIF_UUID_FACTURA,TIPUS_DOCUMENT,SYNC_STATE)
        VALUES (20,?, 'INVOICE','VERIFIED')")->execute([$invoice]);
    $web->exec("INSERT INTO inscripcions VALUES (1,10,20,100,0,'private note'), (2,11,21,100,25,'bank claim')");
    $service = new LegacyReconciliationComparisonService($sif, $web);
    $context = ['can_reconcile' => true, 'actor_id' => 'synthetic-worker', 'request_id' => 'req-1',
        'correlation_id' => 'corr-1', 'environment' => 'test', 'reason' => 'TEST_RECONCILIATION'];
    $count = static fn(string $table): int => (int) $sif->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
    $run = $service->compare([1], 'first', $context);
    $check($run['summary']['differences'] === 1 && $run['items'][0]['DIFFERENCE_CODE'] === 'SYNC_PENDING', 'missing projection classified');
    $check($count('reconciliation_run') === 1 && $count('reconciliation_item') === 1, 'run and item committed');
    $again = $service->compare([1,1], 'FIRST', $context);
    $check($again['idempotency_reused'] && $again['uuid_run'] === $run['uuid_run'] && $count('reconciliation_item') === 1, 'equivalent retry and normalized key reuse items');
    $check(LegacyReconciliationEvidence::hash($run['summary']['snapshot']) === $run['summary']['input_hash'], 'persisted V3 snapshot reconstructs the canonical input hash');
    $check($count('payment_action_event') === 4 && $count('sif_audit_event') === 2, 'requests and terminals audited');
    $check(!str_contains(json_encode($run), 'private note'), 'personal notes absent from output');
    $reject(fn() => $service->compare([1], 'denied', array_replace($context, ['can_reconcile' => false])), 403, 'permission denied');
    $check($count('reconciliation_run') === 1, 'denial creates no run');
    $reject(fn() => $service->compare(['1'], 'invalid', $context), 422, 'untyped scope rejected');
    $web->prepare('UPDATE inscripcions SET OBSERVACIONS = CONCAT(OBSERVACIONS, ?) WHERE ID = 1')->execute(["\nSIF F1-1 PENDING $invoice"]);
    $notesOnly = $service->compare([1], 'first', $context);
    $check($notesOnly['idempotency_reused'] && $notesOnly['summary']['input_hash'] === $run['summary']['input_hash']
        && $notesOnly['items'][0]['DIFFERENCE_CODE'] === 'SYNC_PENDING', 'adding a legacy note neither changes V3 evidence nor resolves missing structured proof');
    $summaryWriter = new LegacySummaryRecoveryService(new LegacySyncPostCommitVerifier(new LegacySyncRepository()));
    $firstProjection = $summaryWriter->project($sif, $web,
        [['source_type'=>'INSCRIPCIO','source_id'=>1,'factura_relacionada'=>20]], $invoice, 'F1-1', 'PENDING');
    $check($firstProjection['status'] === 'VERIFIED', 'real UC047 projection establishes structured proof and its journal');
    $reject(fn() => $service->compare([1], 'first', $context), 409, 'changed snapshot conflicts with old key');
    $clean = $service->compare([1], 'clean', $context);
    $check($clean['summary']['differences'] === 0, 'invoice before payment is not a payment mismatch');
    $orphan = $service->compare([2], 'orphan', $context);
    $check(array_column($orphan['items'], 'DIFFERENCE_CODE') === ['SIF_SOURCE_MISSING', 'PAYMENT_UNVERIFIED'], 'legacy paid summary is not verified bank evidence');
    $web->exec('UPDATE inscripcions SET IDPAG=999 WHERE ID=1');
    $conflict = $service->compare([1], 'conflict', $context);
    $check(in_array('SOURCE_CONFLICT', array_column($conflict['items'], 'DIFFERENCE_CODE'), true), 'IDPAG conflict detected');
    $sif->prepare("INSERT INTO payment_transaction (UUID_PAYMENT,IDPAG,DS_ORDER,IMPORT,ESTAT,TIPUS_MOVIMENT)
        VALUES (?,10,'order-a',25,'CONFIRMED','CHARGE')")->execute([$payment]);
    $sif->prepare('INSERT INTO payment_allocation (UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT) VALUES (?,?,25)')->execute([$payment, $invoice]);
    $web->exec('UPDATE inscripcions SET PAGAMENT=25 WHERE ID=1');
    $allocated = $service->compare([1], 'allocated', $context);
    $check(in_array('INDIVIDUAL_ALLOCATION_UNVERIFIED', array_column($allocated['items'], 'DIFFERENCE_CODE'), true), 'invoice allocation does not invent individual attribution');
    $web->exec("UPDATE inscripcions SET IDPAG=10, PAGAMENT=0 WHERE ID=1");
    $sif->exec("UPDATE reconciliation_item SET RESOLUTION_STATUS='RESOLVED' WHERE UUID_RUN=" . $sif->quote($allocated['uuid_run']));
    $web->exec('UPDATE inscripcions SET IDPAG=999, PAGAMENT=25 WHERE ID=1');
    $resolved = $service->compare([1], 'allocated', $context);
    $check($resolved['items'][0]['RESOLUTION_STATUS'] === 'RESOLVED', 'replay preserves external resolution');
    $before = $count('reconciliation_run');
    $sif->exec("CREATE TRIGGER reject_uc082_audit BEFORE INSERT ON sif_audit_event FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'");
    try { $service->compare([1], 'rollback', $context); throw new LogicException('Expected database error'); }
    catch (PDOException) { $check($count('reconciliation_run') === $before, 'audit failure rolls back whole run and items'); }
    $sif->exec('DROP TRIGGER reject_uc082_audit');
    $service->compare([1], 'rollback', $context);
    $check($count('reconciliation_run') === $before + 1, 'retry after rollback creates exactly one run');
    $web->exec('RENAME TABLE inscripcions TO unavailable_inscripcions');
    $reject(fn() => $service->compare([1], 'missing-source', $context), 503, 'source unavailable never returns zero differences');
    $check($count('reconciliation_run') === $before + 1, 'source failure leaves no completed run');
    $web->exec('RENAME TABLE unavailable_inscripcions TO inscripcions');
    $other = $connect(str_replace('dbname=sif_test;', 'dbname=' . $names[0] . ';', $dsn));
    $lock = 'uc082:' . substr(hash('sha256', 'UC082:busy'), 0, 56);
    $other->query('SELECT GET_LOCK(' . $other->quote($lock) . ',0)');
    $reject(fn() => $service->compare([1], 'busy', $context), 409, 'concurrent same-key execution is blocked');
    $other->query('SELECT RELEASE_LOCK(' . $other->quote($lock) . ')');
    $check($count('payment_transaction') === 1 && $count('factura') === 1, 'diagnostics create no payment or invoice');
    $sif->exec('UPDATE payment_allocation SET IMPORT_ASSIGNAT=26');
    $amount = $service->compare([1], 'amount', $context);
    $check(in_array('ALLOCATION_AMOUNT_MISMATCH', array_column($amount['items'], 'DIFFERENCE_CODE'), true), 'exact decimal allocation mismatch detected');
    $reject(fn() => $service->compare([1], 'allocated', $context), 409, 'new payment data cannot reuse old snapshot');
    $sif->exec('UPDATE payment_allocation SET IMPORT_ASSIGNAT=15');
    $sif->prepare('INSERT INTO payment_allocation (UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT) VALUES (?,?,15)')->execute([$payment, $invoice]);
    $summed = $service->compare([1], 'sum', $context);
    $check(in_array('ALLOCATION_AMOUNT_MISMATCH', array_column($summed['items'], 'DIFFERENCE_CODE'), true), 'sum of allocations is compared with the receipt amount');
    $sif->exec('UPDATE payment_allocation SET IMPORT_ASSIGNAT=13');
    $web->exec('ALTER TABLE inscripcions ENGINE=MyISAM');
    $reject(fn() => $service->compare([1], 'nontransactional', $context), 503, 'nontransactional source rejected');
    $web->exec('ALTER TABLE inscripcions ENGINE=InnoDB');
    $missing = $service->compare([999], 'missing-both', $context);
    $check(count($missing['items']) === 2, 'absent enrollment in both sources is not a clean match');
    $service->compare([1], 'incomplete', $context);
    $sif->exec("UPDATE reconciliation_run SET STATUS='RUNNING' WHERE IDEMPOTENCY_KEY='UC082:incomplete'");
    $reject(fn() => $service->compare([1], 'incomplete', $context), 409, 'incomplete foreign run is never falsely completed');
    $sif->exec("UPDATE reconciliation_run SET SUMMARY_JSON = JSON_SET(SUMMARY_JSON, '$.differences', 99) WHERE IDEMPOTENCY_KEY='UC082:missing-both'");
    $reject(fn() => $service->compare([999], 'missing-both', $context), 409, 'inconsistent persisted item count rejected');
    $webDsn = str_replace('dbname=sif_test;', 'dbname=' . $names[1] . ';', $dsn);
    $workflow = new Prisma\Sif\Service\LegacyReconciliationWorkflow($sif, $web, ['TECH','READER'], ['TECH'], 'test', fn(): PDO => $connect($webDsn));
    $readOnlyWorkflow = new Prisma\Sif\Service\LegacyReconciliationWorkflow($sif, $web, ['TECH','READER'], ['TECH'], 'test');
    $tech = ['actor_id' => 'technical-human', 'roles' => ['TECH']];
    $reader = ['actor_id' => 'reader', 'roles' => ['READER']];
    $beforePreview = $count('reconciliation_run');
    $panelPreview = $workflow->dispatch($tech, ['action'=>'preview', 'enrollment_ids'=>[1], 'key'=>'panel-preview']);
    $check($panelPreview['preview'] && $count('reconciliation_run') === $beforePreview, 'panel preview creates no run');
    $reject(fn() => $workflow->dispatch($reader, ['action'=>'compare', 'enrollment_ids'=>[1], 'key'=>'reader-denied', 'expected_hash'=>$panelPreview['input_hash']]), 403, 'panel reader cannot execute comparison');
    $reject(fn() => $workflow->dispatch($tech, ['action'=>'compare', 'enrollment_ids'=>[1], 'key'=>'stale-panel', 'expected_hash'=>str_repeat('0',64)]), 409, 'panel comparison binds preview to actual captured data');
    $panelRun = $workflow->dispatch($tech, ['action'=>'compare', 'enrollment_ids'=>[1], 'key'=>'panel-run', 'expected_hash'=>$panelPreview['input_hash']]);
    $check($panelRun['ok'] && $count('reconciliation_run') === $beforePreview+1, 'panel confirms and persists comparison');
    $list = $workflow->dispatch($reader, ['action'=>'list']);
    $check(count($list['runs']) > 0, 'reader can list runs');
    $view = $workflow->dispatch($reader, ['action'=>'view', 'uuid_run'=>$panelRun['uuid_run']]);
    $check($view['run']['UUID_RUN'] === $panelRun['uuid_run'], 'reader can inspect only a legacy reconciliation run');
    $reject(fn() => $workflow->dispatch(['actor_id'=>'stranger','roles'=>['OTHER']], ['action'=>'list']), 403, 'unconfigured role denied backend');
    $web->exec('UPDATE inscripcions SET IDPAG=10,PAGAMENT=0 WHERE ID=1');
    // A newly added participant has never been projected. Existing verified
    // proof belongs to participant 1 and must not be reinterpreted as lost
    // history for participant 3. No state/history row is removed to manufacture
    // a repairable summary defect.
    $web->exec("INSERT INTO inscripcions VALUES (3,10,20,100,0,'new participant A')");
    $addSource(3);
    $repairRun = $service->compare([3], 'repairable', $context);
    $syncItem = array_values(array_filter($repairRun['items'], fn(array $i): bool => $i['DIFFERENCE_CODE']==='SYNC_PENDING'))[0];
    $repairPreview = $workflow->dispatch($tech, ['action'=>'preview','enrollment_ids'=>[3],'key'=>'repair-preview']);
    $reviewedItem = $workflow->readItemForInvestigation($syncItem['UUID_ITEM']);
    $command = ['action'=>'resolve','uuid_item'=>$syncItem['UUID_ITEM'],'resolution'=>'SYNC_SUMMARY',
        'command_key'=>'repair-command','expected_hash'=>$repairPreview['input_hash'],'reason'=>'REPAIR_SUMMARY',
        'expected_item_evidence_hash'=>$reviewedItem['item']['item_evidence_hash']];
    $reject(fn() => $workflow->dispatch($reader, $command), 403, 'reader cannot resolve an item');
    $reject(fn() => $readOnlyWorkflow->dispatch($tech, $command), 403, 'repair requires separately enabled writer');
    $verifyBeforeRepair = array_replace($command, ['command_key'=>'verify-too-early','resolution'=>'VERIFY']);
    $reject(fn() => $workflow->dispatch($tech, $verifyBeforeRepair), 409, 'unrepaired difference cannot be closed');
    $resolvedItem = $workflow->dispatch($tech, $command);
    $check($resolvedItem['status']==='RESOLVED', 'real UC047 writer repairs and verifies both sources');
    $repairedState = $web->query("SELECT NUM_VISIBLE,ESTAT_COBRAMENT,VERSION_NO FROM sif_legacy_summary_state
        WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=3")->fetch(PDO::FETCH_ASSOC);
    $check($repairedState['NUM_VISIBLE']==='F1-1' && $repairedState['ESTAT_COBRAMENT']==='PENDING'
        && (int)$repairedState['VERSION_NO']===1, 'summary repair persists structured WEB identity, state and revision');
    $repeatCommand = $workflow->dispatch($tech, $command);
    $check($repeatCommand['idempotency_reused'], 'resolution response loss retry reuses completed command');
    $check((int)$web->query("SELECT COUNT(*) FROM sif_legacy_summary_history WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=3")->fetchColumn()===1,
        'retry creates no duplicate WEB history for the selected participant');
    $reject(fn() => $workflow->dispatch($tech, array_replace($command,['reason'=>'ANOTHER_REASON'])), 409, 'command key cannot bind another decision');
    $participantANotes = $web->query('SELECT OBSERVACIONS FROM inscripcions WHERE ID=3')->fetchColumn();
    $participantAState = $web->query("SELECT * FROM sif_legacy_summary_state WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=3")->fetch(PDO::FETCH_ASSOC);
    // A second new participant B exercises a failure after its independent WEB
    // commit. Participant A's historical proof stays intact throughout recovery.
    $web->exec("INSERT INTO inscripcions VALUES (4,10,20,100,0,'new participant B')");
    $addSource(4);
    $interruptedRun = $service->compare([4], 'interrupted-repair', $context);
    $interruptedItem = array_values(array_filter($interruptedRun['items'], fn(array $i): bool => $i['DIFFERENCE_CODE']==='SYNC_PENDING'))[0];
    $interruptedPreview = $workflow->dispatch($tech, ['action'=>'preview','enrollment_ids'=>[4],'key'=>'interrupted-preview']);
    $interruptedProof = $workflow->readItemForInvestigation($interruptedItem['UUID_ITEM']);
    $interruptedCommand = array_replace($command,['uuid_item'=>$interruptedItem['UUID_ITEM'],'command_key'=>'interrupted-command',
        'expected_hash'=>$interruptedPreview['input_hash'], 'expected_item_evidence_hash'=>$interruptedProof['item']['item_evidence_hash']]);
    $sif->exec("CREATE TRIGGER fail_resolution BEFORE UPDATE ON reconciliation_item FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic final failure'");
    try { $workflow->dispatch($tech,$interruptedCommand); throw new LogicException('Expected resolution failure'); }
    catch (PDOException) { $check(true, 'failure after independent WEB commit propagated'); }
    $check($sif->query("SELECT STATUS FROM legacy_reconciliation_command WHERE COMMAND_KEY='interrupted-command'")->fetchColumn()==='PENDING', 'failed final commit retains durable pending command');
    $pendingView=$workflow->dispatch($tech,['action'=>'view','uuid_run'=>$interruptedRun['uuid_run']]);
    $check($pendingView['commands'][0]['COMMAND_KEY']==='interrupted-command' && $pendingView['commands'][0]['STATUS']==='PENDING', 'durable command is discoverable after session state loss');
    $sif->exec('DROP TRIGGER fail_resolution');
    $resumed = $workflow->dispatch($tech,$interruptedCommand);
    $check($web->query('SELECT OBSERVACIONS FROM inscripcions WHERE ID=3')->fetchColumn()===$participantANotes
        && $web->query("SELECT * FROM sif_legacy_summary_state WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=3")->fetch(PDO::FETCH_ASSOC)===$participantAState,
        'group repair preserves participant A notes and structured proof');
    $check($resumed['status']==='RESOLVED', 'interrupted repair resumes from verified WEB result');
    $check((int)$web->query("SELECT COUNT(*) FROM sif_legacy_summary_history WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=4")->fetchColumn()===1
        && (int)$web->query('SELECT COUNT(*) FROM sif_legacy_summary_history')->fetchColumn()===3,
        'interrupted repair preserves all three participant histories without duplicate revisions');
    $check($count('factura')===1 && $count('payment_transaction')===1, 'repair creates no fiscal document or charge');
    $web->exec('UPDATE inscripcions SET PAGAMENT=25 WHERE ID=1');
    $fundRun = $service->compare([1], 'individual-before', $context);
    $fundItem = array_values(array_filter($fundRun['items'], fn(array $i): bool => $i['DIFFERENCE_CODE']==='INDIVIDUAL_ALLOCATION_UNVERIFIED'))[0];
    $sif->exec("INSERT INTO enrollment_fund_movement (UUID_MOVEMENT,MOVEMENT_TYPE,ID_INSC_DESTI,IMPORT,CURRENCY) VALUES ('00000000-0000-4000-8000-000000000003','EXTERNAL_ALLOCATION',1,25,'EUR')");
    $fundPreview = $workflow->dispatch($tech,['action'=>'preview','enrollment_ids'=>[1],'key'=>'fund-preview']);
    $check(!in_array('INDIVIDUAL_ALLOCATION_UNVERIFIED',$fundPreview['snapshot']['enrollments'][0]['differences'],true), 'existing canonical ledger proves individual attribution');
    $verifyFunds = ['action'=>'resolve','uuid_item'=>$fundItem['UUID_ITEM'],'resolution'=>'VERIFY','command_key'=>'verify-funds','expected_hash'=>$fundPreview['input_hash'],'reason'=>'VERIFY_FUNDS'];
    $verified = $workflow->dispatch($tech,$verifyFunds);
    $check($verified['status']==='RESOLVED', 'verification closes externally corrected individual cause');
    $web->exec('UPDATE inscripcions SET PAGAMENT=24 WHERE ID=1');
    $mismatchPreview = $workflow->dispatch($tech,['action'=>'preview','enrollment_ids'=>[1],'key'=>'fund-mismatch']);
    $check(in_array('INDIVIDUAL_AMOUNT_MISMATCH',$mismatchPreview['snapshot']['enrollments'][0]['differences'],true), 'canonical ledger amount mismatch detected exactly');
    $web->prepare('UPDATE inscripcions SET OBSERVACIONS=CONCAT(OBSERVACIONS,?) WHERE ID=1')->execute([str_repeat("\nSIF F1-1 PENDING $invoice",2)]);
    $duplicatePreview = $workflow->dispatch($tech,['action'=>'preview','enrollment_ids'=>[1],'key'=>'duplicates']);
    $check($duplicatePreview['input_hash']===$mismatchPreview['input_hash']
        && !in_array('DUPLICATE_SUMMARY_MARKER',$duplicatePreview['snapshot']['enrollments'][0]['differences'],true),
        'duplicate historical notes are ignored without changing V3 evidence or structured diagnostics');

    $sessionDirectory = sys_get_temp_dir() . '/uc082-sessions-' . $suffix;
    mkdir($sessionDirectory, 0700);
    $sessionId = 'uc082' . $suffix;
    $csrf = str_repeat('c',64);
    $writeSession = static function(array $roles, int $time) use ($sessionDirectory,$sessionId,$csrf): void {
        file_put_contents($sessionDirectory . '/sess_' . $sessionId,
            'sif_incident_panel_actor|' . serialize(['actor_id'=>'http-technician','roles'=>$roles,'authenticated_at'=>$time,'request_id'=>'http-launch'])
            . 'sif_incident_panel_csrf|' . serialize($csrf));
    };
    $writeSession(['TECH'],time());
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket,false);
    fclose($socket);
    $serverEnv = getenv();
    $serverEnv['SIF_DB_DSN'] = str_replace('dbname=sif_test;', 'dbname=' . $names[0] . ';', $dsn);
    $serverEnv['SIF_LEGACY_DB_DSN'] = $webDsn;
    // Disposable fixture credentials only, matching the connection above.
    $serverEnv['SIF_LEGACY_DB_USER'] = (string) getenv('SIF_DB_USER');
    $serverEnv['SIF_LEGACY_DB_PASSWORD'] = (string) getenv('SIF_DB_PASSWORD');
    $serverEnv['SIF_RECONCILIATION_READ_ROLES'] = 'TECH,READER';
    $serverEnv['SIF_RECONCILIATION_MANAGE_ROLES'] = 'TECH';
    $serverEnv['SIF_PANEL_SESSION_NAME'] = 'SIFPANELSESSID';
    $server = proc_open([PHP_BINARY,'-d','session.save_path='.$sessionDirectory,'-S',$address,'-t',dirname(__DIR__).'/public'],
        [0=>['file','/dev/null','r'],1=>['file',$sessionDirectory.'/http.log','a'],2=>['file',$sessionDirectory.'/http.log','a']],$pipes,null,$serverEnv);
    try {
        for ($retry=0; $retry<30; $retry++) {
            $probe = @stream_socket_client('tcp://'.$address,$errno,$error,0.1);
            if ($probe) {fclose($probe); break;}
            usleep(100000);
        }
        $http = static function(string $path,string $method='POST',?string $body=null,bool $auth=true,bool $token=true) use ($address,$sessionId,$csrf): array {
            $headers = ['Content-Type: application/json','Connection: close'];
            if ($auth) $headers[] = 'Cookie: SIFPANELSESSID='.$sessionId;
            if ($token) $headers[] = 'X-CSRF-Token: '.$csrf;
            $response = file_get_contents('http://'.$address.$path,false,stream_context_create(['http'=>[
                'method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$body ?? '', 'ignore_errors'=>true,'timeout'=>10]]));
            preg_match('/\s([0-9]{3})\s/',$http_response_header[0],$match);
            return [(int)$match[1],$response];
        };
        $route = '/sif/reconciliacio/actions.php';
        $check($http($route,'GET')[0]===405, 'HTTP action route rejects GET');
        $check($http($route,'POST','{"action":"list"}',false)[0]===401, 'HTTP rejects unauthenticated session');
        $check($http($route,'POST','{"action":"list"}',true,false)[0]===403, 'HTTP rejects missing CSRF');
        $check($http($route,'POST','{')[0]===422, 'HTTP rejects malformed JSON safely');
        [$code,$body] = $http($route,'POST','{"action":"list"}');
        $check($code===200 && json_decode($body,true)['ok']===true, 'authenticated HTTP lists real reconciliation runs');
        $writeSession(['OTHER'],time());
        $check($http($route,'POST','{"action":"list"}')[0]===403, 'HTTP denies server-side unconfigured role');
        $writeSession(['TECH'],time()-1900);
        $check($http($route,'POST','{"action":"list"}')[0]===401, 'HTTP expires old panel launch session');
        $writeSession(['TECH'],time());
        [$code,$html] = $http('/sif/reconciliacio/','GET');
        $check($code===200 && str_contains($html,'reconciliation-app') && str_contains($html,'data-csrf'), 'authenticated panel renders form and CSRF');
        [$code,$httpPreview] = $http($route,'POST','{"action":"preview","enrollment_ids":[1],"key":"http-preview"}');
        $decodedPreview=json_decode($httpPreview,true);
        $check($code===200 && $decodedPreview['preview']===true, 'HTTP preview executes real comparison safely');
        $request=['action'=>'compare','enrollment_ids'=>[1],'key'=>'http-confirm','expected_hash'=>$decodedPreview['input_hash']];
        [$code,$httpRun] = $http($route,'POST',json_encode($request));
        $check($code===200 && json_decode($httpRun,true)['status']==='COMPLETED', 'HTTP confirmation persists fingerprint-bound run');
        $conflictItem = array_values(array_filter($panelRun['items'], fn(array $i): bool => $i['DIFFERENCE_CODE']==='SOURCE_CONFLICT'))[0];
        $verifyRequest=['action'=>'resolve','uuid_item'=>$conflictItem['UUID_ITEM'],'resolution'=>'VERIFY','command_key'=>'http-verify',
            'expected_hash'=>$decodedPreview['input_hash'],'reason'=>'VERIFY_CORRECTED_SOURCE'];
        [$code,$httpResolved]=$http($route,'POST',json_encode($verifyRequest));
        $check($code===200 && json_decode($httpResolved,true)['status']==='RESOLVED', 'HTTP verifies and closes a corrected source conflict');
        $request['key']='http-stale'; $request['expected_hash']=str_repeat('0',64);
        $check($http($route,'POST',json_encode($request))[0]===409, 'HTTP rejects stale comparison fingerprint');
    } finally {
        proc_terminate($server); proc_close($server);
        foreach (glob($sessionDirectory.'/*') as $file) unlink($file);
        rmdir($sessionDirectory);
    }

    $cli = proc_open([PHP_BINARY, dirname(__DIR__).'/scripts/review-sif-legacy.php', '--actor=local-cli-worker'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $cliPipes, null, $serverEnv);
    fwrite($cliPipes[0], '{"action":"list"}'); fclose($cliPipes[0]);
    $cliOutput=stream_get_contents($cliPipes[1]); fclose($cliPipes[1]);
    $cliError=stream_get_contents($cliPipes[2]); fclose($cliPipes[2]);
    $cliExit=proc_close($cli);
    $check($cliExit===0 && json_decode($cliOutput,true)['ok']===true, 'private review CLI executes shared workflow');
    $cliTrace=$sif->query("SELECT SOURCE_CHANNEL, ACTOR_TYPE FROM payment_action_event WHERE ACTOR_ID='local-cli-worker' ORDER BY ID DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $check($cliTrace['SOURCE_CHANNEL']==='CLI' && $cliTrace['ACTOR_TYPE']==='PROCESS', 'CLI audit identifies process and channel accurately');
    $unpaired = $sif->query("SELECT COUNT(*) FROM payment_action_event r WHERE r.RESULT='REQUESTED'
        AND NOT EXISTS (SELECT 1 FROM payment_action_event t WHERE t.IS_TERMINAL=1
        AND JSON_UNQUOTE(JSON_EXTRACT(t.CHANGESET_JSON, '$._uc086.request_event_uuid'))=r.UUID_EVENT)")->fetchColumn();
    $check((int) $unpaired === 0, 'every request has an exactly linked terminal event');
    echo "UC082: $pass PASS; disposable MySQL fixtures only\n";
} finally {
    foreach ($names as $name) $admin->exec("DROP DATABASE IF EXISTS `$name`");
}
