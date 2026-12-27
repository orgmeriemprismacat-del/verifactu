<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Service\ManualUsocStudentInstallment as U;
use Prisma\Sif\Exception\SifException;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn,string $label):void{try{$fn();}catch(SifException){return;}throw new RuntimeException($label);}
// SQLite fixture has case-sensitive TEXT equality. Translate MySQL's
// BINARY operator solely for the read-model fixture; no InnoDB lock test.
class SqliteLedgerFixture extends PDO {
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {return parent::prepare(str_replace(['BINARY ',' FOR UPDATE'],['',''],$query),$options);}
}
$db=new SqliteLedgerFixture('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
foreach([
 'usoc_financing_case'=>'ID_INSC INT,IDPAG INT,UUID_STUDENT_INVOICE TEXT,UUID_ENTITY_INVOICE TEXT,STUDENT_AMOUNT TEXT,ENTITY_AMOUNT TEXT,STUDENT_PAYMENT_STATUS TEXT,ENTITY_PAYMENT_STATUS TEXT,STATUS TEXT',
 'commercial_operation'=>'UUID_OPERATION TEXT, SOURCE_TYPE TEXT,SOURCE_ID TEXT,OPERATION_TYPE TEXT,SOURCE_CHANNEL TEXT,STATUS TEXT,UUID_INTENT TEXT,UUID_FACTURA TEXT,UUID_PAYMENT TEXT,IDEMPOTENCY_KEY TEXT,GROSS_AMOUNT TEXT,DISCOUNT_AMOUNT TEXT,NET_AMOUNT TEXT,CURRENCY TEXT,PRICE_SNAPSHOT_JSON TEXT',
 'factura'=>'UUID_FACTURA TEXT,IDEMPOTENCY_KEY TEXT,TOTAL TEXT,ESTAT_FACTURA TEXT,ESTAT_COBRAMENT TEXT,TIPUS_FACTURA TEXT,TIPUS_SERIE TEXT,SOURCE_CHANNEL TEXT,NUM_VISIBLE TEXT,ANY_FACT INT,DATA_EMISSIO TEXT,ESTAT_AEAT TEXT',
 'factura_registres'=>'ID INT,UUID_FACTURA TEXT,FISCAL_ORDER INT,TIPUS_REGISTRE TEXT,HASH_FACT TEXT,HASH_FACT_ANT TEXT,PAYLOAD_JSON TEXT,DATE_CREATED TEXT',
 'factura_rectificacio'=>'UUID_FACTURA_RECTIFICADA TEXT',
 'fact_rels'=>'UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,IDPAG INT,RELATION_TYPE TEXT,VISIBLE_ALUMNE INT',
 'factura_linia'=>'ID INT,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,TOTAL TEXT',
 'payment_transaction'=>'UUID_PAYMENT TEXT,IDEMPOTENCY_KEY TEXT,TIPUS_MOVIMENT TEXT,ESTAT TEXT,SOURCE_CHANNEL TEXT,METODE TEXT,BANK_NAME TEXT,REFERENCIA_BANCARIA TEXT,IDPAG INT,IMPORT TEXT,DATA_MOVIMENT TEXT,DS_ORDER TEXT',
 'payment_allocation'=>'UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT TEXT,TIPUS_ASSIGNACIO TEXT',
 'enrollment_fund_movement'=>'UUID_MOVEMENT TEXT,UUID_PAYMENT TEXT,MOVEMENT_TYPE TEXT,UUID_CREDIT TEXT,ID_INSC_ORIGEN INT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INT,ID_INSC_DESTI INT,IMPORT TEXT,CURRENCY TEXT,UUID_OPERATION TEXT,REVERSES_UUID_MOVEMENT TEXT',
 'enrollment_fund_movement_provenance'=>'UUID_MOVEMENT TEXT,UUID_SOURCE_MOVEMENT TEXT',
 'redsys_payment_intent'=>'UUID_INTENT TEXT,IDPAG INT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,DS_ORDER TEXT,STATUS TEXT,EXPECTED_AMOUNT TEXT,CURRENCY TEXT,TERMINAL TEXT,SNAPSHOT_JSON TEXT,EXPIRES_AT TEXT',
 'redsys_notifications'=>'ID INT,DS_ORDER TEXT,STATUS TEXT,SIGNATURE_VALID INT,IDPAG INT,IMPORT TEXT,TERMINAL TEXT,CURRENCY_CODE TEXT,PAYLOAD_HASH TEXT,RESPONSE_CODE TEXT,RAW_PAYLOAD_JSON TEXT',
 'redsys_signed_callback_evidence'=>'DS_ORDER TEXT,STATUS TEXT,IMPORT TEXT,PAYLOAD_HASH TEXT,RESPONSE_CODE TEXT',
 'redsys_callback_queue'=>'UUID_INTENT TEXT,STATUS TEXT,UUID_FACTURA TEXT,UUID_PAYMENT TEXT,NOTIFICATION_ID INT',
 'redsys_payment_intent_revocation'=>'UUID_INTENT TEXT',
 'redsys_verified_intent_retirement'=>'UUID_INTENT TEXT,DS_ORDER TEXT,UUID_OPERATION TEXT,IDPAG INT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,SNAPSHOT_SHA256 TEXT,BANK_REFERENCE TEXT,BANK_EVIDENCE_SHA256 TEXT,BANK_VERIFIED_AT TEXT,VERIFIED_BY TEXT',
 'payment_external_receipt_claim'=>'RECEIPT_KEY TEXT',
 'course_payment_fiscal_link'=>'DS_ORDER TEXT',
 'invoice_before_payment_coverage'=>'SOURCE_TYPE TEXT,SOURCE_ID INT,UUID_FACTURA TEXT,IDEMPOTENCY_KEY TEXT',
] as $t=>$schema)$db->exec("CREATE TABLE $t ($schema)");
function insert(PDO $db,string $t,array $v):void{$db->prepare("INSERT INTO $t VALUES (".implode(',',array_fill(0,count($v),'?')).")")->execute($v);}
function quote():array{return ['student_amount'=>'10.00','entity_amount'=>'90.00','base_amount'=>'110.00','discount_amount'=>'10.00','contract_amount'=>'100.00','price_id'=>1,'contract_ref'=>'CONTRACT','approval_ref'=>'APPROVED'];}
function fraction(PDO $db,int $seq,int $before,string $amount):string{
    $id=5;$idpag=42;$uuid=sprintf('12345678-1234-4234-8234-%012d',$seq);
    $payment='payment-'.$seq;$op='op-'.$seq;$lot='lot-'.$seq;$ref='BANK-'.$seq;
    $key=U::issueKey($idpag,$before,$ref);
    $source="ID_INSC:$id|IDPAG:$idpag|FRACTION:$before";
    $price=['student_installment_before'=>$before,'id_insc'=>$id,'idpag'=>$idpag,'net_amount'=>$amount,
        'approved_contract'=>quote(),'course_edition'=>'2026/10','course_code'=>'TEST','leg'=>'USOC_ALUMNE'];
    insert($db,'commercial_operation',[$op,'USOC_ALUMNE',$source,'USOC_STUDENT_INVOICE','INTRANET','INVOICED',null,$uuid,$payment,
        'UC019A|USOC_STUDENT_INSTALLMENT|'.$source,$amount,'0.00',$amount,'EUR',json_encode($price)]);
    $number='A-2026-'.$seq;
    insert($db,'factura',[$uuid,$key,$amount,'ISSUED','PAID','F1','A','INTRANET',$number,2026,'2026-10-01','PENDING']);
    $p=['uuid_factura'=>$uuid,'num_visible'=>$number,'type'=>'F1','billing'=>['nif'=>'12345678Z','name'=>'Student'],
        'totals'=>['total'=>$amount],'lines'=>[['source_type'=>'INSCRIPCIO','source_id'=>$id,'total'=>$amount]],
        'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>$id,'idpag'=>$idpag,'relation_type'=>'ORIGIN','visible_alumne'=>1]]];
    $p['fiscal_snapshot']['invoice']=['number'=>$number]+array_intersect_key($p,array_flip(['type','billing','totals','lines']));
    insert($db,'factura_registres',[$seq,$uuid,$seq,'ALTA',(new HashCalculator())->calculate($p,null),null,json_encode($p),'2026-10-01']);
    insert($db,'fact_rels',[$uuid,'INSCRIPCIO',(string)$id,$idpag,'ORIGIN',1]);
    insert($db,'factura_linia',[$seq,$uuid,'INSCRIPCIO',(string)$id,$amount]);
    insert($db,'payment_transaction',[$payment,'USOC_STUDENT_TRANSFER|'.hash('sha256',$key),'CHARGE','CONFIRMED','INTRANET','TRANSFERENCIA','BBVA',$ref,$idpag,$amount,'2026-10-01',null]);
    insert($db,'payment_allocation',[$payment,$uuid,$amount,'INVOICE_PAYMENT']);
    insert($db,'enrollment_fund_movement',[$lot,$payment,'EXTERNAL_ALLOCATION',null,null,$uuid,$seq,$id,$amount,'EUR',$op,null]);
    return $uuid;
}
check(U::ledger($db,5,42,'10.00')['paid']==='0.00','empty ledger');
$first=fraction($db,1,0,'3.50');check(U::ledger($db,5,42,'10.00')['pending']==='6.50','partial ledger');
reject(fn()=>U::assertComplete($db,$first,5,42,'10.00'),'no entity until full');
$shared=\Prisma\Sif\Service\RefundRegistrationSharedFamily::class;
$part1=['source_enrollment_id'=>5,'uuid_factura'=>$first,'origin_payment_uuids'=>['payment-1'],'amount'=>'2.00'];
$db->beginTransaction();
check($shared::fromParts($db,[$part1],5,42)===['owner'=>'USOC','members'=>[5=>'2026:10:TEST']],'partial bank-only refund origin before case exists');
$db->rollBack();

$second=fraction($db,2,350,'6.50');U::assertComplete($db,$first,5,42,'10.00');
reject(fn()=>U::assertComplete($db,$second,5,42,'10.00'),'wrong anchor');
$part2=['source_enrollment_id'=>5,'uuid_factura'=>$second,'origin_payment_uuids'=>['payment-2'],'amount'=>'1.00'];
$db->beginTransaction();
insert($db,'usoc_financing_case',[5,42,$first,null,'10.00','90.00','PAID','PENDING','PENDING_ENTITY_INVOICE']);
check($shared::fromParts($db,[$part1,$part2],5,42)===['owner'=>'USOC','members'=>[5=>'2026:10:TEST']],'multi-F1 transfer return scope');
reject(fn()=>$shared::fromParts($db,[$part1,array_replace($part2,['origin_payment_uuids'=>['payment-1']])],5,42),'foreign original charge');
reject(fn()=>$shared::fromParts($db,[$part1,array_replace($part2,['uuid_factura'=>'entity'])],5,42),'entity not student');
$db->rollBack();

$db->exec("INSERT INTO enrollment_fund_movement_provenance VALUES ('foreign','lot-1')");
reject(fn()=>U::ledger($db,5,42,'10.00'),'prior consumption');
$db->exec('DELETE FROM enrollment_fund_movement_provenance');
$db->exec("INSERT INTO redsys_payment_intent (UUID_INTENT,IDPAG,SOURCE_TYPE,SOURCE_ID) VALUES ('foreign',42,'USOC_ALUMNE','5')");
reject(fn()=>U::ledger($db,5,42,'10.00'),'conflicting TPV');
$db->exec('DELETE FROM redsys_payment_intent');
$db->exec("INSERT INTO payment_allocation VALUES ('payment-1','foreign','1.00','INVOICE_PAYMENT')");
reject(fn()=>U::ledger($db,5,42,'10.00'),'foreign allocation');
$db->exec("DELETE FROM payment_allocation WHERE UUID_FACTURA='foreign'");
insert($db,'factura',['entity','INTRANET|USOC_ENTITAT|ID_INSC:5|FACT_ALUMNE:'.$first,'90.00','ISSUED','PENDING','F1','A','INTRANET','A-2026-3',2026,'2026-10-02','PENDING']);
insert($db,'fact_rels',['entity','INSCRIPCIO','5',42,'USOC_ENTITY',0]);
U::assertComplete($db,$first,5,42,'10.00');
check(U::ledger($db,5,42,'10.00',false,true)['paid']==='10.00','entity excluded from student total');
// Independently reset the fixture for an actual mixed transfer/card ledger.
foreach(['factura','factura_registres','factura_linia','fact_rels','payment_transaction','payment_allocation','enrollment_fund_movement','commercial_operation'] as $table)$db->exec("DELETE FROM $table");
$first=fraction($db,1,0,'3.50');
$prior=U::ledger($db,5,42,'10.00');
$quote=quote();
$snapshot=['inscription'=>['ID'=>5,'IDPAG'=>42,'ANY'=>2026,'MES'=>'10','CURS'=>'TEST','NOM'=>'Student','DNI'=>'12345678Z',
    'TIPUS_DESC'=>4,'VALID_DESC'=>1,'USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING','A_PAGAR'=>'10.00','PAGAMENT'=>'3.50'],
    'course'=>['NOM_CURS'=>'Course','ID_PREU'=>1],'payment'=>['idpag'=>42,'amount'=>'6.50'],
    'usoc'=>$quote+['tipus_desc'=>4,'valid_desc'=>1],'usoc_checkout_model'=>'ENTITY_FINANCING',
    'confirmed_billing'=>['nif'=>'12345678Z','name'=>'Student','address'=>'Test','cp'=>'08001','city'=>'Barcelona','country'=>'ES','email'=>'test@example.org'],
    'student_installment'=>['version'=>'UC019A_V1','before_cents'=>350,'ledger_hash'=>U::fingerprint($prior)],
    'operation'=>['uuid'=>'op-2','line_uuid'=>'line-2']];
$order='1234MIXED';$source='ID_INSC:5|IDPAG:42|FRACTION:350';
$price=['student_installment_before'=>350,'id_insc'=>5,'idpag'=>42,'net_amount'=>'6.50','approved_contract'=>$quote];
insert($db,'commercial_operation',['op-2','USOC_ALUMNE',$source,'USOC_STUDENT_INVOICE','REDSYS','INTENT_CREATED','intent-2',null,null,
    'UC019A|USOC_STUDENT_INSTALLMENT|'.$source,'6.50','0.00','6.50','EUR',json_encode($price)]);
insert($db,'redsys_payment_intent',['intent-2',42,'USOC_ALUMNE','5',$order,'PENDING','6.50','EUR','1',json_encode($snapshot),'2026-10-01 10:00:00']);
reject(fn()=>U::ledger($db,5,42,'10.00'),'pending card excludes manual');
reject(fn()=>U::ledger($db,5,42,'10.00',false,false,'1234OTHER'),'another order cannot reserve');
$pending=U::ledger($db,5,42,'10.00',false,false,$order);
check($pending['pending_card']['amount']===650&&$pending['paid']==='3.50','reserved exact interval only');
check(U::fingerprint($pending)===U::fingerprint($prior),'pending does not count as money');
$oldHash=hash('sha256',json_encode($snapshot));$bankHash=str_repeat('a',64);
$db->exec("UPDATE redsys_payment_intent SET STATUS='CANCELLED' WHERE UUID_INTENT='intent-2'");
$db->exec("UPDATE commercial_operation SET STATUS='READY_FOR_PAYMENT',UUID_INTENT=NULL WHERE UUID_OPERATION='op-2'");
reject(fn()=>U::ledger($db,5,42,'10.00'),'unverified cancelled attempt');
insert($db,'redsys_verified_intent_retirement',['intent-2',$order,'op-2',42,'USOC_ALUMNE','5',$oldHash,'BANK-CLEAR',$bankHash,'2026-10-01 10:01:00','operator']);
$released=U::ledger($db,5,42,'10.00');
check($released['paid']==='3.50'&&$released['pending']==='6.50'&&U::nextAttempt($released)===1,'verified retired interval renews only unpaid balance');
check(U::fingerprint($released)===U::fingerprint($prior),'retired attempt does not change bank prefix');
insert($db,'payment_external_receipt_claim',['DS_ORDER|'.$order]);
reject(fn()=>U::ledger($db,5,42,'10.00'),'late bank claim blocks another owner');
$db->exec('DELETE FROM payment_external_receipt_claim');
$db->exec("UPDATE redsys_verified_intent_retirement SET SNAPSHOT_SHA256='".str_repeat('b',64)."'");
reject(fn()=>U::ledger($db,5,42,'10.00'),'tampered original snapshot proof');
$db->prepare("UPDATE redsys_verified_intent_retirement SET SNAPSHOT_SHA256=?")->execute([$oldHash]);
// Original refusal is signed and bound to the exact student order.
$declineHash=str_repeat('c',64);
insert($db,'redsys_notifications',[9,$order,'ERROR',1,42,'6.50','1','978',$declineHash,'0101','{}']);
insert($db,'redsys_signed_callback_evidence',[$order,'CAPTURED','6.50',$declineHash,'0101']);
$db->prepare("UPDATE redsys_verified_intent_retirement SET BANK_REFERENCE=?,BANK_EVIDENCE_SHA256=?,VERIFIED_BY=?")->execute(['SIGNED_REDSYS_DENIAL:'.$order,$declineHash,'REDSYS_SIGNED_DENIAL']);
check(U::nextAttempt(U::ledger($db,5,42,'10.00'))===1,'valid signed student refusal');
$db->exec("UPDATE redsys_notifications SET IDPAG=43");
reject(fn()=>U::ledger($db,5,42,'10.00'),'signed refusal wrong IDPAG');
$db->exec("UPDATE redsys_notifications SET IDPAG=42");
// Retry with smaller amount and a new intent owner, preserving all old evidence.
$retrySource=U::fractionSource(5,42,350,1);
$retryPrice=array_replace($price,['net_amount'=>'2.00']);
$retry=array_replace($snapshot,['payment'=>['idpag'=>42,'amount'=>'2.00'],'operation'=>['uuid'=>'op-retry','line_uuid'=>'line-retry']]);
insert($db,'commercial_operation',['op-retry','USOC_ALUMNE',$retrySource,'USOC_STUDENT_INVOICE','REDSYS','INTENT_CREATED','intent-retry',null,null,
    'UC019A|USOC_STUDENT_INSTALLMENT|'.$retrySource,'2.00','0.00','2.00','EUR',json_encode($retryPrice)]);
insert($db,'redsys_payment_intent',['intent-retry',42,'USOC_ALUMNE','5','1234RETRY','PENDING','2.00','EUR','1',json_encode($retry),'2026-10-01 10:10:00']);
$r=U::ledger($db,5,42,'10.00',false,false,'1234RETRY');
check(U::nextAttempt($r)===1&&$r['pending_card']['amount']===200&&$r['paid']==='3.50','renewal owner can use different amount');
$db->exec("UPDATE commercial_operation SET SOURCE_ID='ID_INSC:5|IDPAG:42|FRACTION:350|RETRY:2',IDEMPOTENCY_KEY='UC019A|USOC_STUDENT_INSTALLMENT|ID_INSC:5|IDPAG:42|FRACTION:350|RETRY:2' WHERE UUID_OPERATION='op-retry'");
reject(fn()=>U::ledger($db,5,42,'10.00',false,false,'1234RETRY'),'retry cannot skip predecessor');
$db->exec("DELETE FROM commercial_operation WHERE UUID_OPERATION='op-retry'");
$db->exec("DELETE FROM redsys_payment_intent WHERE UUID_INTENT='intent-retry'");
$transfer=fraction($db,3,350,'2.00');
$db->prepare("UPDATE commercial_operation SET SOURCE_ID=?,IDEMPOTENCY_KEY=? WHERE UUID_OPERATION='op-3'")->execute([$retrySource,'UC019A|USOC_STUDENT_INSTALLMENT|'.$retrySource]);
$afterTransfer=U::ledger($db,5,42,'10.00');
check($afterTransfer['paid']==='5.50'&&$afterTransfer['pending']==='4.50'&&U::nextAttempt($afterTransfer)===0,'new verified transfer owner after card denial');
$db->exec("UPDATE redsys_signed_callback_evidence SET RESPONSE_CODE='0000'");
reject(fn()=>U::ledger($db,5,42,'10.00'),'late success blocks even after renewed transfer');
$db->exec("DELETE FROM commercial_operation WHERE UUID_OPERATION='op-3'");
$db->exec("DELETE FROM payment_allocation WHERE UUID_PAYMENT='payment-3'");
$db->exec("DELETE FROM enrollment_fund_movement WHERE UUID_PAYMENT='payment-3'");
$db->exec("DELETE FROM payment_transaction WHERE UUID_PAYMENT='payment-3'");
foreach(['factura','factura_registres','fact_rels','factura_linia'] as $table)$db->prepare("DELETE FROM $table WHERE UUID_FACTURA=?")->execute([$transfer]);

$db->exec('DELETE FROM redsys_notifications');
$db->exec('DELETE FROM redsys_signed_callback_evidence');
$db->exec('DELETE FROM redsys_verified_intent_retirement');
$db->exec("UPDATE commercial_operation SET STATUS='INTENT_CREATED',UUID_INTENT='intent-2' WHERE UUID_OPERATION='op-2'");
$db->exec("UPDATE redsys_payment_intent SET STATUS='PENDING' WHERE UUID_INTENT='intent-2'");

$db->exec("DELETE FROM commercial_operation WHERE UUID_OPERATION='op-2'");
$second=fraction($db,2,350,'6.50');
$key=U::cardKey(42,350,$order);
$db->prepare("UPDATE commercial_operation SET SOURCE_CHANNEL='REDSYS',UUID_INTENT='intent-2' WHERE UUID_OPERATION='op-2'")->execute();
$db->prepare("UPDATE factura SET SOURCE_CHANNEL='REDSYS',IDEMPOTENCY_KEY=? WHERE UUID_FACTURA=?")->execute([$key,$second]);
$db->prepare("UPDATE payment_transaction SET SOURCE_CHANNEL='REDSYS',METODE='REDSYS',IDEMPOTENCY_KEY=?,DS_ORDER=?,BANK_NAME=NULL,REFERENCIA_BANCARIA=NULL,DATA_MOVIMENT='2026-10-01 10:30:00' WHERE UUID_PAYMENT='payment-2'")->execute(['PAYMENT|REDSYS|ORDER:'.$order,$order]);
$encoded=base64_encode(json_encode(['Ds_Order'=>$order,'Ds_Date'=>'01/10/2026','Ds_Hour'=>'10:30']));
$hash=hash('sha256',$encoded);
insert($db,'redsys_notifications',[2,$order,'VALIDATED',1,42,'6.50','1','978',$hash,'0000',json_encode(['redsys'=>['merchant_parameters'=>$encoded]])]);
insert($db,'redsys_signed_callback_evidence',[$order,'CAPTURED','6.50',$hash,'0000']);
check(U::ledger($db,5,42,'10.00',false,false,$order)['paid']==='10.00','current worker may read committed graph before ACK');
reject(fn()=>U::ledger($db,5,42,'10.00'),'requires original worker ACK before next operation');
insert($db,'redsys_callback_queue',['intent-2','PROCESSED',$second,'payment-2',2]);
U::assertComplete($db,$first,5,42,'10.00');
check(U::ledger($db,5,42,'10.00')['payments']===['payment-1','payment-2'],'mixed ledger full, no money duplication');
$db->beginTransaction();
insert($db,'usoc_financing_case',[5,42,$first,null,'10.00','90.00','PAID','PENDING','PENDING_ENTITY_INVOICE']);
check($shared::fromParts($db,[$part1,$part2],5,42)===['owner'=>'USOC','members'=>[5=>'2026:10:TEST']],'mixed TPV and transfer multi-F1 refund scope');
$db->exec("UPDATE factura SET ESTAT_FACTURA='RECTIFIED' WHERE UUID_FACTURA='$second'");
check($shared::fromParts($db,[$part2],5,42)['owner']==='USOC','immutable rectified F1 can still be a cash refund origin');
reject(fn()=>U::ledger($db,5,42,'10.00'),'rectification cannot reopen checkout');
$db->exec("UPDATE redsys_callback_queue SET UUID_PAYMENT='foreign'");
reject(fn()=>$shared::fromParts($db,[$part2],5,42),'wrong ACK also blocks refund origin');
$db->rollBack();
echo "PASS SQLite USOC multi-F1 refund origin: partial transfer, mixed receipts, exact invoice scope, entity exclusion, ACK, rectified source\n";

$db->exec("UPDATE redsys_signed_callback_evidence SET IMPORT='6.51'");
reject(fn()=>U::ledger($db,5,42,'10.00'),'wrong bank amount');
$db->exec("UPDATE redsys_signed_callback_evidence SET IMPORT='6.50'");
$db->exec("UPDATE redsys_callback_queue SET UUID_PAYMENT='foreign'");
reject(fn()=>U::ledger($db,5,42,'10.00'),'wrong ACK');
echo "PASS SQLite USOC student ledger: transfers, mixed card, pending exclusivity, verified expiry, signed denial, fresh retry, channel switch, ACK, entity isolation\n";

