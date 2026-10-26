<?php
declare(strict_types=1);

// Only a dedicated, disposable local schema. Never use this on DEV hosting.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PackRecipientLockedHistoryRepository;
use Prisma\Sif\Service\PackBillingConfirmationPolicy;
use Prisma\Sif\Service\PackRecipientConfirmedPartyService;

if (getenv('SIF_ENV') !== 'test' || getenv('UC088_TEST_RESET') !== '1') {
    fwrite(STDERR, "Requires SIF_ENV=test and UC088_TEST_RESET=1 for a disposable fixture schema\n"); exit(2);
}
$db = new PDO((string) getenv('UC088_TEST_DSN'), 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_test_uc088_locked_history') {
    throw new RuntimeException('Refusing fixture setup outside dedicated UC088 test schema');
}
$ddl = [
    'commercial_operation' => 'UUID_OPERATION CHAR(36) PRIMARY KEY, SOURCE_TYPE VARCHAR(30), SOURCE_ID VARCHAR(120), CLASSIFICATION VARCHAR(30), CURRENCY CHAR(3), NET_AMOUNT DECIMAL(12,2), STATUS VARCHAR(30), UUID_FACTURA CHAR(36), UUID_PAYMENT CHAR(36), UUID_INTENT CHAR(36)',
    'commercial_operation_line' => 'UUID_LINE CHAR(36) PRIMARY KEY, UUID_OPERATION CHAR(36), ORDRE INT, LINE_TYPE VARCHAR(30), NET_AMOUNT DECIMAL(12,2), GROSS_AMOUNT DECIMAL(12,2), DISCOUNT_AMOUNT DECIMAL(12,2), PARTICIPANT_PARTY_KEY VARCHAR(100), TAX_REGIME VARCHAR(30), EXEMPTION_OR_NON_SUBJECT_REASON VARCHAR(80), SNAPSHOT_JSON JSON, STATUS VARCHAR(30), UNIQUE KEY (UUID_OPERATION, ORDRE)',
    'commercial_operation_party' => 'ID BIGINT AUTO_INCREMENT PRIMARY KEY, UUID_OPERATION CHAR(36), PARTY_KEY VARCHAR(100), PARTY_ROLE VARCHAR(30), NIF_CIF VARCHAR(20), NOM_RAO VARCHAR(180), EMAIL VARCHAR(180), SNAPSHOT_JSON JSON, UNIQUE KEY (UUID_OPERATION, PARTY_KEY, PARTY_ROLE)',
    'operation_line_invoice_link' => 'UUID_LINE CHAR(36), FACTURA_LINE_ID BIGINT, LINK_TYPE VARCHAR(30), LINKED_AMOUNT DECIMAL(12,2), PRIMARY KEY(UUID_LINE, FACTURA_LINE_ID)',
    'fact_rels' => 'ID BIGINT AUTO_INCREMENT PRIMARY KEY, UUID_FACTURA CHAR(36), SOURCE_TYPE VARCHAR(30), SOURCE_ID BIGINT, RELATION_TYPE VARCHAR(30), IDPAG INT',
    'factura' => 'UUID_FACTURA CHAR(36) PRIMARY KEY, TIPUS_FACTURA VARCHAR(5), ESTAT_FACTURA VARCHAR(20), BILLING_NIF_CIF VARCHAR(20), TOTAL DECIMAL(12,2)',
    'factura_linia' => 'ID BIGINT PRIMARY KEY, UUID_FACTURA CHAR(36), SOURCE_TYPE VARCHAR(30), SOURCE_ID BIGINT, TOTAL DECIMAL(12,2), DESC_IMPORT DECIMAL(12,2)',
    'factura_rectificacio' => 'UUID_FACTURA_RECTIFICADA CHAR(36), UUID_FACTURA_RECTIFICATIVA CHAR(36)',
    'payment_transaction' => 'UUID_PAYMENT CHAR(36) PRIMARY KEY, IDPAG INT, DS_ORDER VARCHAR(40), TIPUS_MOVIMENT VARCHAR(30), METODE VARCHAR(30), ESTAT VARCHAR(30), IMPORT DECIMAL(12,2)',
    'payment_allocation' => 'ID BIGINT AUTO_INCREMENT PRIMARY KEY, UUID_PAYMENT CHAR(36), UUID_FACTURA CHAR(36), IMPORT_ASSIGNAT DECIMAL(12,2), TIPUS_ASSIGNACIO VARCHAR(30)',
    'redsys_payment_intent' => 'UUID_INTENT CHAR(36) PRIMARY KEY, DS_ORDER VARCHAR(40), IDPAG INT, SOURCE_TYPE VARCHAR(30), SOURCE_ID VARCHAR(80), EXPECTED_AMOUNT DECIMAL(12,2), STATUS VARCHAR(30), SNAPSHOT_JSON JSON',
    'redsys_notifications' => 'DS_ORDER VARCHAR(40) PRIMARY KEY, IDPAG INT, IMPORT DECIMAL(12,2), STATUS VARCHAR(30), SIGNATURE_VALID TINYINT, RESPONSE_CODE VARCHAR(10)',
];
foreach ($ddl as $table => $columns) {
    $db->exec('DROP TABLE IF EXISTS ' . $table);
    $db->exec('CREATE TABLE ' . $table . '(' . $columns . ') ENGINE=InnoDB');
}
$op='11111111-1111-4111-8111-111111111111';
$la='22222222-2222-4222-8222-222222222222';
$lb='33333333-3333-4333-8333-333333333333';
$invoice='44444444-4444-4444-8444-444444444444';
$payment='55555555-5555-4555-8555-555555555555';
$legacy='legacy-nif-sha256:'.hash('sha256','12345678Z');
$sql=static function(string $query,array $params=[])use($db):void{$db->prepare($query)->execute($params);};
$seed=static function()use($db,$ddl,$sql,$op,$la,$lb,$legacy):void{
    foreach(array_keys($ddl) as $table)$db->exec('DELETE FROM '.$table);
    $sql('INSERT INTO commercial_operation VALUES (?, ?, ?, ?, ?, ?, ?, NULL, NULL, NULL)',
        [$op,'PACK_PAYMENT','IDPAG:940|PACK:21','BILLABLE','EUR','1.30','READY_FOR_PAYMENT']);
    $sql('INSERT INTO commercial_operation_party (UUID_OPERATION, PARTY_KEY, PARTY_ROLE, NIF_CIF, NOM_RAO, EMAIL, SNAPSHOT_JSON) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$op,$legacy,'PAYER','12345678Z','Alumne','alumne@example.org','{}']);
    foreach([[$la,1,701,'0.50'],[$lb,2,702,'0.80']] as [$line,$order,$id,$net]){
        $sql('INSERT INTO commercial_operation_line VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$line,$op,$order,'PRODUCT',$net,$net,'0.00',$legacy,'EXEMPT','E1',json_encode(['source_type'=>'INSCRIPCIO','source_id'=>$id]),'READY']);
    }
};
$snapshot=['pack'=>['ID_PACK'=>21],
    'billing'=>['name'=>'Alumne','nif'=>'12345678Z'],
    'items'=>[
        ['ordinal'=>1,'inscription'=>['ID'=>701,'IDPAG'=>940,'TOTAL'=>'0.50']],
        ['ordinal'=>2,'inscription'=>['ID'=>702,'IDPAG'=>940,'TOTAL'=>'0.80']],
    ],'payment'=>['idpag'=>940,'amount'=>'0.40']];
$confirm=static function(array $ids=[701],string $amount='0.40')use($snapshot):array{
    $scope=PackBillingConfirmationPolicy::scope($snapshot,940,21,$amount);
    return ['billing'=>['name'=>'Receptor Triat','nif'=>'B12345678','address'=>'Carrer Fiscal 12','cp'=>'17001','city'=>'Girona','province'=>'Girona','country'=>'ES','email'=>'receptor@example.org'],
        'payer'=>['name'=>'Pagador Diferent','document'=>'12345678Z','source'=>'PAY_CHECKOUT_DECLARED'],
        'confirmed_at'=>gmdate('Y-m-d\TH:i:s\Z'),'pack_scope'=>$scope,
        'recipient_payment_scope'=>['idpag'=>940,'pack_id'=>21,'recipient_key'=>'NIF:B12345678','receipt_amount'=>$amount,'inscription_ids'=>$ids,'snapshot_sha256'=>$scope['snapshot_sha256']]];
};
$service=new PackRecipientConfirmedPartyService();$reader=new PackRecipientLockedHistoryRepository();$checks=0;
$check=static function(bool $ok,string $name)use(&$checks):void{if(!$ok)throw new RuntimeException($name);++$checks;echo "PASS: $name\n";};
$reject=static function(callable $action,string $name)use($check):void{
    try{$action();}catch(SifException $e){$check(in_array($e->getCode(),[409,422,503],true),$name);return;}
    throw new RuntimeException('Accepted invalid case: '.$name);
};
$bind=static fn(array $c)=>$service->bindFirstPayment($db,$op,940,21,$snapshot,$c,'0.40');
$history=static function()use($db,$reader,$op):array{
    $db->beginTransaction();try{return $reader->lockHistory($db,$op,940);}finally{$db->rollBack();}
};
$seed();putenv('SIF_UC088_FISCAL_PARTY_WRITER_ENABLED=0');
$reject(fn()=>$bind($confirm()),'OFF does not bind recipient');
putenv('SIF_UC088_FISCAL_PARTY_WRITER_ENABLED=1');
$c=$confirm();$result=$bind($c);
$check($result['selected_inscription_ids']===[701] && $result['unselected_inscription_ids']===[702], 'only confirmed subset is bound');
$check($result['recipient_key']==='NIF:B12345678' && !$result['bank_intent_created'], 'arbitrary valid checkout recipient differs from pupil and creates no bank intent');
$rows=$db->query('SELECT PARTICIPANT_PARTY_KEY FROM commercial_operation_line ORDER BY ORDRE')->fetchAll(PDO::FETCH_COLUMN);
$check($rows[0]!==$legacy && $rows[1]===$legacy,'unselected pupil retains original party');
$check($db->query('SELECT NET_AMOUNT FROM commercial_operation_line ORDER BY ORDRE')->fetchAll(PDO::FETCH_COLUMN)===['0.50','0.80'],'partial payment never changes immutable product prices');
$bind($c);
$check((int)$db->query("SELECT COUNT(*) FROM commercial_operation_party WHERE PARTY_ROLE='BILLING_RECIPIENT'")->fetchColumn()===1,'same confirmation replay does not duplicate recipient');
$changed=$c;$changed['billing']['name']='Alterat';
$reject(fn()=>$bind($changed),'changed confirmed name cannot overwrite frozen party');
$foreign=$c;$foreign['recipient_payment_scope']['inscription_ids']=[999];
$reject(fn()=>$bind($foreign),'foreign enrollment rejected');
$stale=$c;$stale['confirmed_at']='2000-01-01T00:00:00Z';
$reject(fn()=>$bind($stale),'expired checkout confirmation rejected');

$seed();
$db->exec("CREATE TRIGGER uc088_reject_second BEFORE UPDATE ON commercial_operation_line FOR EACH ROW BEGIN IF OLD.ORDRE=2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic second-line failure'; END IF; END");
$rolledBack=false;
try{$service->bindFirstPayment($db,$op,940,21,$snapshot,$confirm([701,702],'1.30'),'1.30');}catch(PDOException){$rolledBack=true;}
$db->exec('DROP TRIGGER uc088_reject_second');
$check($rolledBack && !$db->inTransaction(),'SQL failure rolls back owned transaction');
$check((int)$db->query("SELECT COUNT(*) FROM commercial_operation_party WHERE PARTY_ROLE='BILLING_RECIPIENT'")->fetchColumn()===0,'inserted recipient rolls back with failed line');
$check($db->query('SELECT DISTINCT PARTICIPANT_PARTY_KEY FROM commercial_operation_line')->fetchAll(PDO::FETCH_COLUMN)===[$legacy],'first line update rolls back when second line fails');

$addInvoice=static function()use($sql,$invoice,$la):void{
    $sql('INSERT INTO factura VALUES (?, ?, ?, ?, ?)',[$invoice,'F1','ISSUED','B12345678','0.40']);
    $sql('INSERT INTO factura_linia VALUES (1, ?, ?, 701, ?, ?)',[$invoice,'INSCRIPCIO','0.40','0.00']);
    $sql('INSERT INTO operation_line_invoice_link VALUES (?, 1, ?, ?)',[$la,'MATERIALISED_AS','0.40']);
};
$seed();$addInvoice();
$h=$history();$check(count($h['invoices'])===1 && count($h['invoice_lines'])===1 && !$h['can_create_intent'],'reader collects actual invoice history without authorizing payment');
$reject(fn()=>$bind($confirm()),'already invoiced pupil cannot be rebound');
$sql('INSERT INTO payment_transaction VALUES (?, 941, ?, ?, ?, ?, ?)',[$payment,'123456789012','CHARGE','REDSYS','CONFIRMED','0.40']);
$sql('INSERT INTO payment_allocation(UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO) VALUES (?, ?, ?, ?)',[$payment,$invoice,'0.40','INVOICE_PAYMENT']);
$reject($history,'incoming payment from another IDPAG is not silently omitted');
$sql('UPDATE payment_transaction SET IDPAG=940 WHERE UUID_PAYMENT=?',[$payment]);
$h=$history();$check(count($h['payments'])===1 && count($h['allocations'])===1,'matching invoice-level payment history is collected');
$sql('UPDATE payment_allocation SET UUID_FACTURA=?',['99999999-9999-4999-8999-999999999999']);
$reject($history,'outgoing allocation to another invoice is not silently omitted');
$seed();$sql('INSERT INTO operation_line_invoice_link VALUES (?, 999, ?, ?)',[$la,'MATERIALISED_AS','0.40']);
$reject($history,'orphan link is not hidden by an inner join');
$seed();$addInvoice();$db->exec('DELETE FROM operation_line_invoice_link');
$h=$history();$check(count($h['fiscal_origins'])===1 && count($h['invoices'])===1,'legacy invoice without modern link remains visible');
$seed();$sql('INSERT INTO redsys_payment_intent VALUES (?, ?, 940, ?, ?, ?, ?, ?)',[$payment,'123456789012','PACK','21','0.40','PENDING','{}']);
$h=$history();$check(count($h['intents'])===1,'pending bank intent is retained, not filtered out');
$reject(fn()=>$bind($confirm()),'pending bank intent blocks recipient rebinding');
$sql('INSERT INTO redsys_notifications VALUES (?, 941, ?, ?, 1, ?)', ['123456789012','0.40','VALIDATED','0000']);
$reject($history,'bank order with wrong notification IDPAG rejects');
$seed();$db->exec('DELETE FROM commercial_operation_party');
$reject(fn()=>$bind($confirm()),'missing payer reference cannot authorize a binding');
$seed();
$locker=new PDO((string)getenv('UC088_TEST_DSN'),'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$locker->beginTransaction();
$locker->query("SELECT UUID_OPERATION FROM commercial_operation WHERE UUID_OPERATION='$op' FOR UPDATE");
$db->exec('SET SESSION innodb_lock_wait_timeout=1');
$blocked=false;
try{$bind($confirm());}catch(PDOException $e){$blocked=(int)($e->errorInfo[1]??0)===1205;}finally{$locker->rollBack();}
$check($blocked && !$db->inTransaction(),'concurrent operation lock blocks a second binder and rolls back');
$check((int)$db->query("SELECT COUNT(*) FROM commercial_operation_party WHERE PARTY_ROLE='BILLING_RECIPIENT'")->fetchColumn()===0,'blocked concurrent binder writes no party');
$seed();
for($i=3;$i<=501;++$i){
    $sql('INSERT INTO commercial_operation_line VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [sprintf('aaaaaaaa-aaaa-4aaa-8aaa-%012d',$i),$op,$i,'PRODUCT','0.01','0.01','0.00',$legacy,'EXEMPT','E1',json_encode(['source_type'=>'INSCRIPCIO','source_id'=>700+$i]),'READY']);
}
$reject($history,'501 enrollment family is rejected rather than silently truncated');
$check(!$db->inTransaction(),'failures leave no owned transaction active');
echo "UC088 confirmed party and complete history: $checks PASS / 0 FAIL (MySQL fixtures only)\n";
