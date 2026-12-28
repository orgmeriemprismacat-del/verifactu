<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\IndependentInvoiceCompensationOwner as Owner;
use Prisma\Sif\Service\PayloadIdempotencyValidator as Hash;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\CreditCompensationReceiptIdentity;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CreditBalancePayloadBuilder;
final class IndependentFixture extends PDO {
    public function __construct(){parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return parent::prepare(str_replace(' FOR UPDATE','',$sql),$options);}
}
if(!in_array('sqlite',PDO::getAvailableDrivers(),true))exit(77);
// Fixture process only; never modify a deployed runtime configuration.
foreach(['SIF_ENV'=>'development','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0'] as $k=>$v)putenv($k.'='.$v);
$db=new IndependentFixture();
foreach([
'factura(UUID_FACTURA TEXT PRIMARY KEY,NUM_VISIBLE TEXT,TIPUS_FACTURA TEXT,TIPUS_SERIE TEXT,ANY_FACT INT,DATA_EMISSIO TEXT,ESTAT_FACTURA TEXT,ESTAT_COBRAMENT TEXT,ESTAT_AEAT TEXT,BILLING_NIF_CIF TEXT,TOTAL TEXT)',
'factura_linia(ID INTEGER PRIMARY KEY,UUID_FACTURA TEXT,ORDRE INT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,TOTAL TEXT)',
'factura_registres(ID INTEGER PRIMARY KEY,UUID_FACTURA TEXT,FISCAL_ORDER INT,TIPUS_REGISTRE TEXT,HASH_FACT TEXT,HASH_FACT_ANT TEXT,PAYLOAD_JSON TEXT,DATE_CREATED TEXT)',
'fact_rels(UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,IDPAG INT,RELATION_TYPE TEXT,VISIBLE_ALUMNE INT)',
'operation_line_invoice_link(FACTURA_LINE_ID INT,UUID_LINE TEXT)',
'usoc_financing_case(UUID_CASE TEXT,UUID_ENTITY_INVOICE TEXT,ID_INSC INT,IDPAG INT,ENTITY_AMOUNT TEXT)',
'payment_transaction(UUID_PAYMENT TEXT PRIMARY KEY,IDEMPOTENCY_KEY TEXT,TIPUS_MOVIMENT TEXT,METODE TEXT,ESTAT TEXT,IDPAG INT,IMPORT TEXT,PROVIDER_REF TEXT)',
'payment_allocation(UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT TEXT,TIPUS_ASSIGNACIO TEXT)',
'enrollment_fund_movement(UUID_MOVEMENT TEXT,UUID_PAYMENT TEXT)',
'credit_balance(UUID_CREDIT TEXT,HOLDER_TYPE TEXT,HOLDER_NIF_CIF TEXT,HOLDER_NOM_RAO TEXT,IDEMPOTENCY_KEY TEXT,UUID_FACTURA_ORIGEN TEXT,UUID_FACTURA_RECTIFICATIVA TEXT,IMPORT_ORIGINAL TEXT)',
'sif_audit_event(RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,ACTION TEXT,RESULT TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT)',
'payment_action_event(UUID_PAYMENT TEXT,ACTION TEXT,RESULT TEXT,IS_TERMINAL INT,ACTOR_TYPE TEXT,ACTOR_ID TEXT,CHANGESET_JSON TEXT,PAYMENT_IDEMPOTENCY_KEY TEXT,UUID_EVENT TEXT,REQUEST_ID TEXT,CORRELATION_ID TEXT)'
] as $schema)$db->exec('CREATE TABLE '.$schema);
$db->beginTransaction();
$uuid='00000000-0000-4000-8000-000000000101';$receipt='00000000-0000-4000-8000-000000000102';
$creditId='00000000-0000-4000-8000-000000000103';$pay='00000000-0000-4000-8000-000000000104';
$caseId=str_repeat('a',64);$key='order-1';$nif='B12345678';
$credit=['UUID_CREDIT'=>$creditId,'HOLDER_TYPE'=>'ENTITY','HOLDER_NIF_CIF'=>$nif,'HOLDER_NOM_RAO'=>'Entity',
    'IDEMPOTENCY_KEY'=>'UC029|RIGHT|'.$caseId,'UUID_FACTURA_ORIGEN'=>'source','UUID_FACTURA_RECTIFICATIVA'=>'rect','IMPORT_ORIGINAL'=>'80.00'];
$db->prepare('INSERT INTO credit_balance VALUES(?,?,?,?,?,?,?,?)')->execute(array_values($credit));
$input=['uuid_factura_origen'=>'source','uuid_factura_rectificativa'=>'rect','holder_type'=>'ENTITY','holder_nif_cif'=>$nif,'holder_name'=>'Entity','amount'=>'80.00',
    'ownership_confirmed'=>true,'consent_confirmed'=>true,'ownership_evidence_ref'=>'accounting','consent_evidence_ref'=>'consent','ownership_basis'=>'DIRECT'];
$approval=['source_payment_uuids'=>[$receipt],'evidence_source'=>'ACCOUNTING_APPROVED','verified_by'=>'accountant','evidence_ref'=>'accounting','consent_ref'=>'consent'];
$case=['case_id'=>$caseId,'state'=>'PREVIEWED','actor_id'=>'accountant','input'=>$input,'ownership_approval'=>$approval];
$case['preview_hash']=(new Hash())->calculateHash($case);
$case['state']='COMPLETED';$case['result']=['uuid_credit'=>$creditId];$case['completed_by']='accountant';
$db->prepare("INSERT INTO sif_audit_event VALUES('CREDIT_CREATION_CASE',?,'CREDIT_CREATION_COMPLETED','SUCCEEDED',NULL,?)")->execute([$caseId,json_encode(['case'=>$case])]);
$p=['UUID_PAYMENT'=>$pay,'IDEMPOTENCY_KEY'=>$key,'TIPUS_MOVIMENT'=>'COMPENSATION','METODE'=>'COMPENSACIO','ESTAT'=>'CONFIRMED','IDPAG'=>null,'IMPORT'=>'20.00','PROVIDER_REF'=>CreditCompensationReceiptIdentity::reference($creditId,$key)];
$db->prepare('INSERT INTO payment_transaction VALUES(?,?,?,?,?,?,?,?)')->execute(array_values($p));
$alloc=[['UUID_PAYMENT'=>$pay,'UUID_FACTURA'=>$uuid,'IMPORT_ASSIGNAT'=>'20.00','TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION']];
$db->prepare('INSERT INTO payment_allocation VALUES(?,?,?,?)')->execute(array_values($alloc[0]));
function fixture(PDO $db,string $uuid,string $nif,array $lines,array $relations=[]):string{
    $db->exec('DELETE FROM factura;DELETE FROM factura_linia;DELETE FROM factura_registres;DELETE FROM fact_rels');
    $total=number_format(array_sum(array_map(static fn($l)=>(float)$l['total'],$lines)),2,'.','');
    $db->prepare("INSERT INTO factura VALUES(?,'A2026/1','F1','A',2026,'2026-12-28','ISSUED','PARTIAL','PENDING',?,?)")->execute([$uuid,$nif,$total]);
    foreach($lines as $i=>$l)$db->prepare('INSERT INTO factura_linia VALUES(?,?,?,?,?,?)')->execute([$i+1,$uuid,$i+1,$l['source_type']??null,$l['source_id']??null,$l['total']]);
    foreach($relations as $r)$db->prepare('INSERT INTO fact_rels VALUES(?,?,?,?,?,?)')->execute([$uuid,$r['source_type'],$r['source_id'],$r['idpag'],$r['relation_type'],$r['visible_alumne']]);
    $base=['type'=>'F1','billing'=>['nif'=>$nif],'totals'=>['total'=>$total],'lines'=>$lines];
    $payload=$base+['uuid_factura'=>$uuid,'num_visible'=>'A2026/1','relations'=>$relations,'fiscal_snapshot'=>['invoice'=>$base+['number'=>'A2026/1']]];
    $hash=(new HashCalculator())->calculate($payload,null);
    $db->prepare("INSERT INTO factura_registres VALUES(1,?,1,'ALTA',?,NULL,?,'2026-12-28')")->execute([$uuid,$hash,json_encode($payload)]);
    return $hash;
}
function same(mixed $a,mixed $b,string $label):void{
    if($a!==$b)throw new RuntimeException($label.': '.json_encode($a));
    echo "[PASS] $label\n";
}
function reject(callable $fn,string $label):void{
    try{$fn();}catch(SifException $e){if(in_array($e->getCode(),[409,422],true)){echo "[PASS] $label\n";return;}throw $e;}
    throw new RuntimeException($label);
}
$line=['total'=>'60.00'];$other=['total'=>'40.00'];
$hash=fixture($db,$uuid,$nif,[$line,$other]);
$proof=['payment'=>$pay,'credit'=>$creditId,'invoice'=>$uuid,'hash'=>$hash,'kind'=>'FREE_LINE','case'=>null,'line'=>2,
    'owner'=>hash('sha256','ENTITY|'.$nif),'cents'=>2000,'receipts'=>[$receipt]];
$write=function(array $record)use($db,$pay){
    $db->exec("DELETE FROM sif_audit_event WHERE RESOURCE_TYPE='INDEPENDENT_COMPENSATION'");
    $db->prepare("INSERT INTO sif_audit_event(RESOURCE_TYPE,RESOURCE_ID,ACTION,RESULT,AFTER_HASH,CHANGESET_JSON) VALUES('INDEPENDENT_COMPENSATION',?,'INDEPENDENT_COMPENSATION_APPLIED','SUCCEEDED',?,?)")
        ->execute([$pay,(new Hash())->calculateHash($record),json_encode(['version'=>1,'application'=>$record])]);
};
$write($proof);
same(Owner::verifyApplication($db,$p,$credit,$alloc),$proof,'multiline exact independent line and approved holder');
same(Owner::prior($db,$pay),$proof,'durable independent replay proof');
$bad=$proof;$bad['owner']=str_repeat('b',64);$write($bad);
reject(fn()=>Owner::prior($db,$pay),'different historical owner rejected');
$write($proof);$db->exec("UPDATE factura_linia SET TOTAL='41.00' WHERE ID=2");
reject(fn()=>Owner::prior($db,$pay),'changed fiscal line rejected');
$db->exec("UPDATE factura_linia SET TOTAL='40.00' WHERE ID=2");
$db->exec("INSERT INTO enrollment_fund_movement VALUES('fake','$pay')");
reject(fn()=>Owner::prior($db,$pay),'fake enrollment lot refused');
$db->exec('DELETE FROM enrollment_fund_movement');
$bad=$proof;$bad['receipts']=['foreign'];$write($bad);
reject(fn()=>Owner::prior($db,$pay),'different monetary root rejected');
$write($proof);$db->exec("UPDATE sif_audit_event SET AFTER_HASH='bad' WHERE RESOURCE_TYPE='INDEPENDENT_COMPENSATION'");
reject(fn()=>Owner::prior($db,$pay),'altered independent audit refused');
$db->exec("DELETE FROM sif_audit_event WHERE RESOURCE_TYPE='INDEPENDENT_COMPENSATION'");
$action=['operation'=>'CREDIT_COMPENSATION','uuid_credit'=>$creditId,'uuid_factura'=>$uuid,'target_enrollment_id'=>null,'_uc086'=>['version'=>1,'request_event_uuid'=>'request']];
$db->prepare("INSERT INTO payment_action_event VALUES(?,'LINK_COMPENSATION','SUCCEEDED',1,'HUMAN','accountant',?,?,'terminal','r','c')")->execute([$pay,json_encode($action),$key]);
$db->prepare("INSERT INTO payment_action_event VALUES(NULL,'LINK_COMPENSATION','REQUESTED',0,'HUMAN','accountant','{}',?,'request','r','c')")->execute([$key]);
same(Owner::verifyApplication($db,$p,$credit,$alloc),null,'legacy multiline receipt not guessed');
$hash=fixture($db,$uuid,$nif,[$line]);
$proof['hash']=$hash;$proof['line']=1;
same(Owner::verifyApplication($db,$p,$credit,$alloc),$proof,'historical single free line with exact UC086 and UC029 approval');
same(Owner::prior($db,$pay),$proof,'historical independent attribution remains read-only');
$db->exec("UPDATE payment_action_event SET ACTOR_ID=NULL");
same(Owner::verifyApplication($db,$p,$credit,$alloc),null,'no approved historical terminal means no attribution');
$db->exec("UPDATE payment_action_event SET ACTOR_ID='accountant'");
$rel=['source_type'=>'INSCRIPCIO','source_id'=>11,'idpag'=>20,'relation_type'=>'USOC_ENTITY','visible_alumne'=>0];
$hash=fixture($db,$uuid,$nif,[['total'=>'60.00','source_type'=>'INSCRIPCIO','source_id'=>11]],[$rel]);
$db->prepare("INSERT INTO usoc_financing_case VALUES('usoc',?,11,20,'60.00')")->execute([$uuid]);
$proof['hash']=$hash;$proof['kind']='USOC_ENTITY';$proof['case']='usoc';
same(Owner::prior($db,$pay),$proof,'historical quota owned by entity, no student lot');
$db->exec("UPDATE fact_rels SET VISIBLE_ALUMNE=1");
reject(fn()=>Owner::prior($db,$pay),'student-visible entity relation rejected');
$db->exec('UPDATE fact_rels SET VISIBLE_ALUMNE=0');
$write($proof);
same(Owner::prior($db,$pay),$proof,'entity independent journal replay');
$in=['amount'=>'20.00','movement_date'=>'2025-01-01','target_invoice_line_id'=>'1','idempotency_key'=>'order-2'];
$builder=new CreditBalancePayloadBuilder();
same($builder->forCompensation($creditId,$uuid,$in,['NUM_VISIBLE'=>'A2026/1'])['target_invoice_line_id'],1,'explicit line carried to canonical payment');
reject(fn()=>$builder->forCompensation($creditId,$uuid,$in+['target_enrollment_id'=>11],['NUM_VISIBLE'=>'A2026/1']),'cannot select member and independent line');
// Verify the durable indirect return against the actual independent
// application, immutable receipt import and global bank claims.
foreach(['REFERENCIA_BANCARIA TEXT','BANK_NAME TEXT','DATA_MOVIMENT TEXT'] as $col)$db->exec('ALTER TABLE payment_transaction ADD COLUMN '.$col);
$db->exec('ALTER TABLE sif_audit_event ADD COLUMN SOURCE_ENVIRONMENT TEXT');
$db->sqliteCreateFunction('JSON_UNQUOTE',static fn($v)=>$v,1);
$db->exec('CREATE TABLE payment_external_receipt_claim(RECEIPT_KEY TEXT,UUID_PAYMENT TEXT)');
$returnPay='00000000-0000-4000-8000-000000000105';$evidenceId=str_repeat('e',64);$digest=str_repeat('d',64);
$db->prepare("INSERT INTO payment_transaction(UUID_PAYMENT,IDEMPOTENCY_KEY,TIPUS_MOVIMENT,METODE,ESTAT,IMPORT,PROVIDER_REF,REFERENCIA_BANCARIA,BANK_NAME,DATA_MOVIMENT)
    VALUES(?,'refund','REFUND','TRANSFERENCIA','CONFIRMED','5.00','external-return','bank-reference','bank','2026-12-28 12:00:00')")->execute([$returnPay]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'5.00','INVOICE_REFUND')")->execute([$returnPay,$uuid]);
$db->prepare("INSERT INTO sif_audit_event(RESOURCE_TYPE,RESOURCE_ID,ACTION,RESULT,CHANGESET_JSON,SOURCE_ENVIRONMENT)
    VALUES('REFUND_EVIDENCE',?,'REFUND_EVIDENCE_IMPORTED','SUCCEEDED',?,'DEVELOPMENT')")->execute([$evidenceId,json_encode(['source_sha256'=>$digest])]);
foreach(['PROVIDER_REF|external-return','BANK_REFERENCE|bank-reference'] as $claim)$db->prepare('INSERT INTO payment_external_receipt_claim VALUES(?,?)')->execute([$claim,$returnPay]);
$record=['payment'=>$returnPay,'application'=>$proof,'cents'=>500,'case'=>'fac044','evidence_id'=>$evidenceId,'digest'=>$digest,
    'external_refund_id'=>'external-return','reference'=>'bank-reference','bank'=>'bank','settled_at'=>'2026-12-28 12:00:00'];
$store=function(array $r)use($db,$returnPay){
    $db->exec("DELETE FROM sif_audit_event WHERE RESOURCE_TYPE='INDEPENDENT_COMPENSATION_RETURN'");
    $db->prepare("INSERT INTO sif_audit_event(RESOURCE_TYPE,RESOURCE_ID,ACTION,RESULT,AFTER_HASH,CHANGESET_JSON)
        VALUES('INDEPENDENT_COMPENSATION_RETURN',?,'INDEPENDENT_COMPENSATION_RETURNED','SUCCEEDED',?,?)")
        ->execute([$returnPay,(new Hash())->calculateHash($r),json_encode(['version'=>1,'return'=>$r])]);
};
$store($record);
$reader=\Prisma\Sif\Service\IndependentInvoiceRefundLedger::class;
same($reader::read($db,$returnPay),$record,'indirect return reconciles bank claim, fiscal allocation and applied credit');
$db->exec("UPDATE payment_external_receipt_claim SET UUID_PAYMENT='foreign' WHERE RECEIPT_KEY='BANK_REFERENCE|bank-reference'");
reject(fn()=>$reader::read($db,$returnPay),'foreign bank receipt claim refused');
$db->prepare("UPDATE payment_external_receipt_claim SET UUID_PAYMENT=? WHERE RECEIPT_KEY='BANK_REFERENCE|bank-reference'")->execute([$returnPay]);
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='6.00' WHERE UUID_PAYMENT='$returnPay'");
reject(fn()=>$reader::read($db,$returnPay),'changed return fiscal allocation refused');
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='5.00' WHERE UUID_PAYMENT='$returnPay'");
$db->exec("INSERT INTO enrollment_fund_movement VALUES('fake-return','$returnPay')");
reject(fn()=>$reader::read($db,$returnPay),'independent return cannot create student fund exit');
$db->exec("DELETE FROM enrollment_fund_movement WHERE UUID_PAYMENT='$returnPay'");
$bad=$record;$bad['application']['line']=2;$store($bad);
reject(fn()=>$reader::read($db,$returnPay),'return cannot change original applied line');
$store($record);$db->exec("UPDATE sif_audit_event SET AFTER_HASH='bad' WHERE RESOURCE_TYPE='INDEPENDENT_COMPENSATION_RETURN'");
reject(fn()=>$reader::read($db,$returnPay),'altered independent return journal rejected');
// Two applied credit slices, one real receipt, two independently reserved
// cases. Persist with the real append-only audit repository, not a mock.
$db->exec("DELETE FROM usoc_financing_case;DELETE FROM sif_audit_event WHERE RESOURCE_TYPE='INDEPENDENT_COMPENSATION_RETURN'");
$hash=fixture($db,$uuid,$nif,[$line,$other]);
$proof=array_replace($proof,['kind'=>'FREE_LINE','case'=>null,'line'=>1,'hash'=>$hash]);$write($proof);
$pay2='00000000-0000-4000-8000-000000000106';
$db->prepare("INSERT INTO payment_transaction(UUID_PAYMENT,IDEMPOTENCY_KEY,TIPUS_MOVIMENT,METODE,ESTAT,IMPORT,PROVIDER_REF)
    VALUES(?,'order-2','COMPENSATION','COMPENSACIO','CONFIRMED','20.00',?)")->execute([$pay2,CreditCompensationReceiptIdentity::reference($creditId,'order-2')]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'20.00','CREDIT_COMPENSATION')")->execute([$pay2,$uuid]);
$proof2=array_replace($proof,['payment'=>$pay2,'line'=>2]);
$db->prepare("INSERT INTO sif_audit_event(RESOURCE_TYPE,RESOURCE_ID,ACTION,RESULT,AFTER_HASH,CHANGESET_JSON)
    VALUES('INDEPENDENT_COMPENSATION',?,'INDEPENDENT_COMPENSATION_APPLIED','SUCCEEDED',?,?)")
    ->execute([$pay2,(new Hash())->calculateHash($proof2),json_encode(['version'=>1,'application'=>$proof2])]);
foreach(['UUID_EVENT','REQUEST_ID','CORRELATION_ID','CAUSATION_ID','SOURCE_CHANNEL','ACTOR_TYPE','ACTOR_ID','ACTOR_ROLE',
    'REASON_CODE','BEFORE_HASH','ERROR_CODE','OCCURRED_AT'] as $col)$db->exec('ALTER TABLE sif_audit_event ADD COLUMN '.$col.' TEXT');
$binding=['uuid_credit'=>$creditId,'owner_type'=>'ENTITY','owner_ref'=>'NIF:'.$nif,'ownership_basis'=>'DIRECT',
    'ownership_evidence_ref'=>'accounting','consent_evidence_ref'=>null];
$part=['uuid_factura'=>$uuid,'source_enrollment_id'=>null,'uc004_entity_line'=>1,'amount'=>'5.00','origin_payment_uuids'=>[$receipt],
    'owner_type'=>'ENTITY','owner_ref'=>'NIF:'.$nif,'ownership_basis'=>'DIRECT','ownership_evidence_ref'=>'bank',
    'consent_evidence_ref'=>null,'uuid_credit'=>null,'credit_ownership_bindings'=>[$binding]];
$part2=array_replace($part,['uc004_entity_line'=>2,'amount'=>'3.00']);
$e=['method'=>'TRANSFERENCIA','environment'=>'development','beneficiary'=>['type'=>'ENTITY','ref'=>'NIF:'.$nif],
    'allocations'=>[$part,$part2],'amount'=>'8.00','evidence_id'=>$evidenceId,'source_evidence_sha256'=>$digest,
    'external_refund_id'=>'external-return','reference'=>'bank-reference','bank'=>'bank','settled_at'=>'2026-12-28 12:00:00'];
$slices=[['application'=>$proof,'cents'=>500,'case'=>'case-a','part'=>$part],['application'=>$proof2,'cents'=>300,'case'=>'case-b','part'=>$part2]];
$db->exec("UPDATE payment_transaction SET IMPORT='8.00' WHERE UUID_PAYMENT='$returnPay'");
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='8.00' WHERE UUID_PAYMENT='$returnPay'");
$batch=$reader::appendBatch($db,$returnPay,$slices,$e);
same($reader::readAll($db,$returnPay),$batch,'one journal conserves both distinct approved case slices');
reject(fn()=>$reader::read($db,$returnPay),'single account cannot consume batch as its own receipt');
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='7.99' WHERE UUID_PAYMENT='$returnPay'");
reject(fn()=>$reader::readAll($db,$returnPay),'batch debit cannot differ by one cent from signed fiscal allocation');
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='8.00' WHERE UUID_PAYMENT='$returnPay'");
$bad=$batch;$bad[1]['case']=$bad[0]['case'];
$db->prepare("UPDATE sif_audit_event SET AFTER_HASH=?,CHANGESET_JSON=? WHERE RESOURCE_TYPE='INDEPENDENT_COMPENSATION_RETURN'")
    ->execute([(new Hash())->calculateHash($bad),json_encode(['version'=>2,'returns'=>$bad])]);
reject(fn()=>$reader::readAll($db,$returnPay),'batch cannot repeat an authorization case');

foreach(['DS_ORDER TEXT','SOURCE_CHANNEL TEXT','PAYLOAD_HASH TEXT'] as $col)$db->exec('ALTER TABLE payment_transaction ADD COLUMN '.$col);
$db->exec('CREATE TABLE redsys_signed_callback_evidence(DS_ORDER TEXT,PAYLOAD_HASH TEXT,IMPORT TEXT,STATUS TEXT,RESPONSE_CODE TEXT)');
$db->exec('CREATE TABLE redsys_notifications(DS_ORDER TEXT,PAYLOAD_HASH TEXT,STATUS TEXT,SIGNATURE_VALID INT,IMPORT TEXT,CURRENCY_CODE TEXT,RESPONSE_CODE TEXT)');
$ds='1234ABC56789';$callbackHash=str_repeat('c',64);
$db->prepare("INSERT INTO payment_transaction(UUID_PAYMENT,IDEMPOTENCY_KEY,TIPUS_MOVIMENT,METODE,ESTAT,IMPORT,DATA_MOVIMENT,DS_ORDER,SOURCE_CHANNEL,PAYLOAD_HASH)
    VALUES(?,'charge','CHARGE','REDSYS','CONFIRMED','80.00','2026-12-27 12:00:00',?,'REDSYS',?)")->execute([$receipt,$ds,$callbackHash]);
$db->prepare("INSERT INTO redsys_signed_callback_evidence VALUES(?,?,'80.00','CAPTURED','0000')")->execute([$ds,$callbackHash]);
$db->prepare("INSERT INTO redsys_notifications VALUES(?,?,'VALIDATED',1,'80.00','978','0000')")->execute([$ds,$callbackHash]);
$db->prepare("INSERT INTO payment_external_receipt_claim VALUES(?,?)")->execute(['DS_ORDER|'.$ds,$receipt]);
$tpv=array_replace($e,['method'=>'REDSYS','redsys_origin'=>['uuid_payment'=>$receipt,'ds_order'=>$ds]]);
$reader::assertTpvOrigin($db,$tpv);echo "[PASS] signed TPV receipt matches original captured order and physical claim\n";
$db->exec("UPDATE redsys_notifications SET SIGNATURE_VALID=0");
reject(fn()=>$reader::assertTpvOrigin($db,$tpv),'unverified original TPV callback rejected');
$db->exec("UPDATE redsys_notifications SET SIGNATURE_VALID=1");
$db->exec("UPDATE payment_external_receipt_claim SET UUID_PAYMENT='foreign' WHERE RECEIPT_KEY='DS_ORDER|$ds'");
reject(fn()=>$reader::assertTpvOrigin($db,$tpv),'original order claimed by another payment rejected');
// V3: same-line applications of the SAME credit identified by payment UUID,
// plus a separately owned USOC direct slice and member REFUND_EXIT, one receipt.
$db->exec("DELETE FROM sif_audit_event WHERE RESOURCE_TYPE='INDEPENDENT_COMPENSATION_RETURN'");
$db->exec('ALTER TABLE enrollment_fund_movement ADD COLUMN UUID_FACTURA TEXT');
$proof2['line']=1;
$db->prepare("UPDATE sif_audit_event SET AFTER_HASH=?,CHANGESET_JSON=? WHERE RESOURCE_TYPE='INDEPENDENT_COMPENSATION' AND RESOURCE_ID=?")
    ->execute([(new Hash())->calculateHash($proof2),json_encode(['version'=>1,'application'=>$proof2]),$pay2]);
$caseFree='00000000-0000-4000-8000-000000000201';$caseUsoc='00000000-0000-4000-8000-000000000202';
$usocRoot='00000000-0000-4000-8000-000000000203';$memberRoot='00000000-0000-4000-8000-000000000204';
$usocCharge='00000000-0000-4000-8000-000000000205';$memberCharge='00000000-0000-4000-8000-000000000206';
$a=array_replace($part,['uuid_application'=>$pay]);
$b=array_replace($part,['uuid_application'=>$pay2,'amount'=>'3.00']);
$u=array_replace($part,['uuid_factura'=>$usocRoot,'source_enrollment_id'=>11,'usoc_entity_account'=>true,'amount'=>'4.00',
    'origin_payment_uuids'=>[$usocCharge]]);unset($u['uc004_entity_line'],$u['credit_ownership_bindings']);
$m=array_replace($u,['uuid_factura'=>$memberRoot,'amount'=>'6.00','origin_payment_uuids'=>[$memberCharge]]);unset($m['usoc_entity_account']);
$mix=array_replace($e,['version'=>'UC028-EXTERNAL-REFUND-v1','status'=>'SETTLED','currency'=>'EUR','amount'=>'18.00',
    'allocations'=>[$a,$b,$u,$m]]);
$resolver=new \Prisma\Sif\Service\RefundRegistrationSourceResolver();
same($resolver->receiptPlan($mix)['allocations'],[
    ['uuid_factura'=>$uuid,'amount'=>'8.00','allocation_type'=>'INVOICE_REFUND'],
    ['uuid_factura'=>$usocRoot,'amount'=>'4.00','allocation_type'=>'INVOICE_REFUND'],
    ['uuid_factura'=>$memberRoot,'amount'=>'6.00','allocation_type'=>'INVOICE_REFUND']], 'same line and three owners conserve one fiscal receipt');
same($resolver::memberCents($mix),600,'USOC never enters member reserve');
same($reader::select([$proof,$proof2],[],$a,$mix),$proof,'explicit application resolves same credit on same line');
same($reader::select([$proof,$proof2],[],$b,$mix),$proof2,'second application remains independent');
$ambiguous=$b;unset($ambiguous['uuid_application']);
reject(fn()=>$reader::select([$proof,$proof2],[],$ambiguous,$mix),'same-line same-credit return requires exact application identity');
$db->prepare("INSERT INTO payment_transaction(UUID_PAYMENT,IDEMPOTENCY_KEY,TIPUS_MOVIMENT,METODE,ESTAT,IMPORT)
    VALUES(?,'usoc-charge','CHARGE','TRANSFERENCIA','CONFIRMED','20.00')")->execute([$usocCharge]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'20.00','INVOICE_PAYMENT')")->execute([$usocCharge,$usocRoot]);
$db->exec("UPDATE payment_transaction SET IMPORT='18.00' WHERE UUID_PAYMENT='$returnPay'");
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='8.00' WHERE UUID_PAYMENT='$returnPay'");
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'4.00','INVOICE_REFUND'),(?,?,'6.00','INVOICE_REFUND')")
   ->execute([$returnPay,$usocRoot,$returnPay,$memberRoot]);
$db->prepare("INSERT INTO enrollment_fund_movement VALUES('member-exit',?,?)")->execute([$returnPay,$memberRoot]);
$s3=[['application'=>$proof,'cents'=>500,'case'=>$caseFree,'part'=>$a],
    ['application'=>$proof2,'cents'=>300,'case'=>$caseFree,'part'=>$b],
    ['application'=>null,'cents'=>400,'case'=>$caseUsoc,'part'=>$u]];
$db->exec('SAVEPOINT mixed_return');
$v3=$reader::appendMixed($db,$returnPay,$s3,$mix);
same($reader::readAll($db,$returnPay),$v3,'v3 exact full physical receipt with two same-case applications');
same($reader::forInvoice($db,$returnPay,$uuid),array_slice($v3,0,2),'free line sees only its two applications');
same($reader::forInvoice($db,$returnPay,$usocRoot),[$v3[2]],'USOC sees only its direct quota');
same($reader::forInvoice($db,$returnPay,$memberRoot),[],'member money is not reattributed to specialist');
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='5.99' WHERE UUID_FACTURA='$memberRoot' AND UUID_PAYMENT='$returnPay'");
reject(fn()=>$reader::readAll($db,$returnPay),'mixed member allocation cannot differ by a cent');
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='6.00' WHERE UUID_FACTURA='$memberRoot' AND UUID_PAYMENT='$returnPay'");
$db->prepare("INSERT INTO enrollment_fund_movement VALUES('fake-entity-exit',?,?)")->execute([$returnPay,$usocRoot]);
reject(fn()=>$reader::readAll($db,$returnPay),'mixed USOC cannot create student fund exit');
$db->exec("DELETE FROM enrollment_fund_movement WHERE UUID_MOVEMENT='fake-entity-exit'");
$coord=\Prisma\Sif\Service\Fac044SpecialistReceipt::class;
$caseRow=['version'=>2,'state'=>'AUTHORIZED','origin_key'=>str_repeat("\xff",32),'input_hash'=>str_repeat("\x99",32),
    'requested_cents'=>800,'authorized_cents'=>800,'confirmed_cents'=>0,'reserved_cents'=>800];
$freeTarget=['schema'=>'FAC044_INDEPENDENT_COMPENSATION_RETURN_V1','root'=>$uuid,'ordinal'=>1,'line'=>$proof['line'],'snapshot'=>$proof['hash']];
$usocTarget=['schema'=>'FAC044_USOC_ENTITY_V1','invoice_uuid'=>$usocRoot,'enrollment_id'=>11];
$scope=['free'=>[$caseFree=>['case'=>$caseRow+['case_id'=>$caseFree],'proof'=>$freeTarget,'before'=>800,'cents'=>800,'remaining'=>0,'slices'=>array_slice($s3,0,2)]],
    'usoc'=>[$caseUsoc=>['case'=>array_replace($caseRow,['case_id'=>$caseUsoc,'reserved_cents'=>400,'authorized_cents'=>400,'requested_cents'=>400]),
        'root'=>$usocRoot,'context'=>['proof'=>$usocTarget,'account'=>['paid_cents'=>400,'available_cents'=>400,'compensated_cents'=>0]],
        'cents'=>400,'remaining'=>0,'slices'=>[$s3[2]]]]];
same($coord::amounts($scope,$mix),[$uuid=>800,$usocRoot=>400],'coordinator preserves exact independent allocation totals');
$changed=$scope;$changed['free'][$caseFree]['case']['version']=3;
same((new Hash())->calculateHash($coord::snapshot($scope))!==(new Hash())->calculateHash($coord::snapshot($changed)),true,'binary case hashes canonical and version bound');
$changed=$scope;array_pop($changed['free'][$caseFree]['slices']);
reject(fn()=>$coord::slices($changed,$mix),'missing signed application rejected by coordinator');
$db->exec('CREATE TABLE pending_refund_event(case_id TEXT,version INT,action_name TEXT,allocation_json TEXT)');
$freeEvent=['schema'=>$freeTarget['schema'],'returns'=>array_slice($v3,0,2)];
$usocEvent=['schema'=>'FAC044_USOC_ENTITY_TERMINAL_V1','uuid_payment'=>$returnPay,'evidence_id'=>$evidenceId,'digest'=>$digest,'cents'=>400,'returns'=>[$v3[2]]];
$events=[$caseFree=>['version'=>3,'action'=>'uc004_independent_return','event'=>$freeEvent],$caseUsoc=>['version'=>3,'action'=>'usoc_entity_return','event'=>$usocEvent]];
$insert=$db->prepare('INSERT INTO pending_refund_event VALUES(?,?,?,?)');
$insert->execute([$caseFree,1,'uc004_independent_review',json_encode($freeTarget)]);
$insert->execute([$caseUsoc,1,'usoc_entity_review',json_encode($usocTarget)]);
foreach($events as $id=>$item)$insert->execute([$id,$item['version'],$item['action'],json_encode($item['event'])]);
$coord::verify($db,$mix,$returnPay,$events);echo "[PASS] mixed completion replays both immutable case events\n";
same(\Prisma\Sif\Service\IndependentInvoicePendingRefund::projectionStatus($db,$caseFree,3,800),'ACKNOWLEDGED','free projection reconciles both applications of the same line');
same(\Prisma\Sif\Service\UsocEntityPendingRefund::projectionStatus($db,$caseUsoc,3,400),'ACKNOWLEDGED','USOC projection reconciles only its own share');
$wrong=$usocTarget;$wrong['enrollment_id']=12;
$db->prepare("UPDATE pending_refund_event SET allocation_json=? WHERE case_id=? AND version=1")->execute([json_encode($wrong),$caseUsoc]);
reject(fn()=>$coord::verify($db,$mix,$returnPay,$events),'replay refuses a different financed enrollment');
$db->exec('ROLLBACK TO SAVEPOINT mixed_return');$db->exec('RELEASE SAVEPOINT mixed_return');
same($reader::readAll($db,$returnPay),[],'mixed journal rolls back with owner transaction');
$bad=$s3;$bad[1]['application']=$proof;
reject(fn()=>$reader::appendMixed($db,$returnPay,$bad,$mix),'one applied credit payment cannot be consumed twice');
$bad=$s3;$bad[2]['case']=$caseFree;
reject(fn()=>$reader::appendMixed($db,$returnPay,$bad,$mix),'one case cannot authorize different fiscal targets');
$bad=$mix;$bad['allocations'][3]['uuid_factura']=$usocRoot;
reject(fn()=>$resolver->receiptPlan($bad),'member and USOC cannot claim same independent invoice root');
$db->rollBack();
echo "Independent compensation and return owner: 51 PASS / 0 FAIL\n";
