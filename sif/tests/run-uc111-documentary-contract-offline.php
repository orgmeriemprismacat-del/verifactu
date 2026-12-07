<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/support/Uc111FaultPdo.php';
require __DIR__.'/Support/NovicePromotionActivationPlan.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountEvidenceReviewRecord;
use Prisma\Sif\Service\SensitiveDiscountProjectionPayload;
use Prisma\Sif\Service\NovicePromotionInvoiceLinkService;
use Prisma\Sif\Service\NovicePromotionGrantService;
use Prisma\Sif\Service\NovicePromotionSecretaryDecisionProjector;
use Prisma\Sif\Service\NovicePromotionCodePreparationService;

const NOVICE='11111111-1111-4111-8111-111111111111';
const NV='22222222-2222-4222-8222-222222222222';
const DOC='33333333-3333-4333-8333-333333333333';
const DV='44444444-4444-4444-8444-444444444444';
const INVOICE='55555555-5555-4555-8555-555555555555';
const HOLDER='legacy-dni-sha256:synthetic-full-identity';
$passed=0;
function check(bool $ok,string $reason):void{global $passed;if(!$ok)throw new RuntimeException($reason);++$passed;}
function row(string $sql,array $rows):array{return ['sql'=>$sql,'rows'=>$rows];}
function fail(callable $call):void{
    try{$call();}catch(SifException $error){check($error->getCode()===409,'conflict remains explicit');return;}
    throw new RuntimeException('Unverified combined contract was accepted');
}
function fixture(string $order='NOVICE_FIRST',string $invoiceTotal='100.00',string $cash='100.00',int $type=0):array
{
    $op=['UUID_OPERATION'=>NOVICE,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'77','PRODUCT_TYPE'=>'CURS',
        'PRODUCT_CODE'=>'JASOM','PRODUCT_EDITION'=>'2026/NOV','CURRENCY'=>'EUR','STATUS'=>'PAID',
        'NET_AMOUNT'=>'80.00','GROSS_AMOUNT'=>'100.00','UUID_FACTURA'=>INVOICE];
    $source=['schema'=>'UC020B_WEB_PENDING_V1','source_id'=>77,'idpag'=>707,
        'request_sha256'=>str_repeat('a',64),'gross'=>'100.00','net'=>'80.00'];
    $doc=['UUID_OPERATION'=>DOC,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'77','PRODUCT_CODE'=>'JASOM',
        'PRODUCT_EDITION'=>'NOV','CURRENCY'=>'EUR','NET_AMOUNT'=>'80.00','GROSS_AMOUNT'=>'100.00',
        'IDEMPOTENCY_KEY'=>'UC020B|WEB_PENDING|ID_INSC:77','PRICE_SNAPSHOT_JSON'=>json_encode($source)];
    $decisionAt=$order==='NOVICE_FIRST'?'2026-11-12 10:05:00':'2026-11-12 10:00:00';
    $case=['UUID_VALIDATION'=>DV,'UUID_OPERATION'=>DOC,'DISCOUNT_TYPE'=>'5','STATUS'=>'REJECTED',
        'SUBJECT_PARTY_KEY'=>'INSCRIPCIO:77','VALIDATED_BY'=>'synthetic-secretary','VALIDATED_AT'=>$decisionAt,
        'REJECTION_REASON'=>'NOT_PROVIDED'];
    $reviewPayload=['actor'=>'synthetic-secretary','validation'=>DV,'operation'=>DOC,'subject'=>'INSCRIPCIO:77',
        'decision'=>'REJECTED','content_hash'=>null,'mode'=>DiscountEvidenceReviewRecord::WITHOUT_EVIDENCE,
        'reason'=>'NOT_PROVIDED','evidence_state_sha256'=>hash('sha256','[]')];
    $reviewJson=DiscountEvidenceReviewRecord::canonical($reviewPayload);
    $review=['UUID_VALIDATION'=>DV,'UUID_EVIDENCE'=>null,'WORK_KIND'=>'REVIEW','STATUS'=>'DONE',
        'PAYLOAD_JSON'=>$reviewJson,'PAYLOAD_HASH'=>hash('sha256',$reviewJson)];
    $payload=SensitiveDiscountProjectionPayload::reviewed(str_repeat('b',64),$review['PAYLOAD_HASH'],
        'synthetic-secretary',$decisionAt);
    $payload=SensitiveDiscountProjectionPayload::withWebReceipt($payload,str_repeat('c',64),new DateTimeImmutable($decisionAt));
    $encoded=SensitiveDiscountProjectionPayload::encode($payload,'DONE');
    $projection=['UUID_VALIDATION'=>DV,'UUID_EVIDENCE'=>null,'WORK_KIND'=>'PRICE_PROJECTION','STATUS'=>'DONE',
        'ACTOR_ID'=>'synthetic-secretary','PAYLOAD_JSON'=>$encoded['json'],'PAYLOAD_HASH'=>$encoded['hash']];
    $snapshot=['inscription'=>['ID'=>77,'IDPAG'=>707,'CURS'=>'JASOM','ANY'=>2026,'MES'=>'NOV','DNI'=>'TEST0001',
        'TIPUS_DESC'=>$type,'VALID_DESC'=>2,'A_PAGAR'=>'100.00'],
        'payment'=>['idpag'=>707,'amount'=>$invoiceTotal,'contract_total'=>'100.00'],
        'documentary_price_projection'=>['provenance'=>'UC020B_VERIFIED','decision'=>'REJECTED','enrollment_id'=>77,
            'idpag'=>707,'payable_amount'=>'100.00','gross_amount'=>'100.00','discount_amount'=>'0.00',
            'quote_revision'=>'SYNTHETIC_V1','receipt_sha256'=>str_repeat('c',64)]];
    $receipt=['UUID_PAYMENT'=>'synthetic-payment','IMPORT'=>$invoiceTotal,'DS_ORDER'=>'SYNTH0000001',
        'PAYMENT_IDPAG'=>707,'UUID_FACTURA'=>INVOICE,'IMPORT_ASSIGNAT'=>$invoiceTotal,
        'UUID_INTENT'=>'synthetic-intent','IDPAG'=>707,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'77','CURRENCY'=>'EUR',
        'EXPECTED_AMOUNT'=>$invoiceTotal,'SNAPSHOT_JSON'=>json_encode($snapshot)];
    return compact('op','doc','case','review','projection','receipt','snapshot','invoiceTotal','cash');
}
function contractPlans(array $f):array{$plans=[
    row('FROM commercial_operation op',[$f['doc']]),row('FROM discount_validation',[$f['case']]),
    row('FROM discount_evidence_work',[$f['review'],$f['projection']]),
    row('FROM commercial_operation_party p',[['NIF_CIF'=>'TEST0001','PARTY_KEY'=>HOLDER,'SUBJECT_PARTY_KEY'=>HOLDER,'STATUS'=>'VALIDATED']]),
    row('FROM commercial_operation_party',[['NIF_CIF'=>'TEST0001','PARTY_KEY'=>'INSCRIPCIO:77','PARTY_ROLE'=>'PARTICIPANT']]),
    row('FROM payment_transaction pt',[$f['receipt']]),
];
    if(isset($f['ap']))array_push($plans,
        row('FROM commercial_operation WHERE',[$f['ap']['operation']]),
        row('FROM discount_validation WHERE',[$f['ap']['validation']]),
        row('FROM commercial_operation_line',[$f['ap']['line']]),
        row('FROM commercial_operation_party',[$f['ap']['person']]));
    return $plans;
}
function invoices(array $f):array{return [['UUID_FACTURA'=>INVOICE,'TOTAL'=>$f['invoiceTotal'],'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PAID']];}
function linkPlans(array $f):array{return [row('FROM fact_rels',[['ID'=>1]]),row('FROM commercial_operation',[$f['op']]),
    row('FROM discount_validation',[['STATUS'=>'VALIDATED']]),row('FROM factura f',invoices($f)),
    ...contractPlans($f),['sql'=>'UPDATE commercial_operation','capture'=>'link']];}
function grantPlans(array $f):array{return [row('FROM commercial_operation WHERE',[$f['op']]),
    row('FROM novice_promotion_grant',[]),row('FROM discount_validation',[[
        'UUID_VALIDATION'=>NV,'STATUS'=>'VALIDATED','VALIDATED_BY'=>'synthetic-secretary','VALIDATED_AT'=>'2026-11-12 10:00:00',
        'SUBJECT_PARTY_KEY'=>HOLDER,'FUTURE_ENTITLEMENT_REF'=>null]]),
    row('FROM commercial_operation_party',[['PARTY_KEY'=>HOLDER]]),row('FROM novice_promotion_grant',[]),
    row('FROM factura f',invoices($f)),...contractPlans($f),row('FROM payment_allocation',[['NET_CASH'=>$f['cash']]]),
    ['sql'=>'INSERT INTO commercial_entitlement','capture'=>'entitlement'],
    ['sql'=>'INSERT INTO novice_promotion_grant','capture'=>'grant'],
    ['sql'=>'INSERT INTO commercial_entitlement_event'],['sql'=>'UPDATE discount_validation']];}

$link=new NovicePromotionInvoiceLinkService();$grant=new NovicePromotionGrantService(new UuidGenerator());
$preparation=new NovicePromotionCodePreparationService(new UuidGenerator());$wrappingKey=str_repeat('6d',32);
$issuedCopies=[];
foreach(['NOVICE_FIRST','DOCUMENTARY_FIRST'] as $order){
    foreach([0,1] as $type){
        $f=fixture($order,'100.00','100.00',$type);
        // The actual novice projector resolves the independent decision in
        // either order; the documentary final receipt is then authoritative.
        $pending=$f['op'];$pending['STATUS']='PENDING_VALIDATION';$pending['CREATED_AT']='2026-11-01 00:00:00';
        $sif=new Uc111FaultPdo([row('FROM commercial_operation',[$pending]),
            row('FROM commercial_operation_party',[['PARTY_KEY'=>HOLDER,'NIF_CIF'=>'TEST0001']]),
            row('FROM discount_validation',[['UUID_VALIDATION'=>NV,'STATUS'=>'PENDING','SUBJECT_PARTY_KEY'=>HOLDER]]),
            ['sql'=>'UPDATE discount_validation','capture'=>'validation'],['sql'=>'UPDATE commercial_operation']]);
        $web=new Uc111FaultPdo([row('FROM inscripcions',[['ID'=>77,'CURS'=>'JASOM','DNI'=>'TEST0001','VALIDAT'=>1]])]);
        $decision=(new NovicePromotionSecretaryDecisionProjector(new UuidGenerator()))->projectDecision(
            $sif,$web,NOVICE,'synthetic-secretary',new DateTimeImmutable($order==='NOVICE_FIRST'?'2026-11-12 10:00:00':'2026-11-12 10:05:00'));
        check($decision['decision']==='VALIDATED'&&$sif->plans===[],'real novice decision projects in both orders');
        $sif=new Uc111FaultPdo(linkPlans($f));$linked=$link->attach($sif,77,INVOICE);
        check($linked['grant_eligible']===true&&$linked['status']==='ELIGIBLE_FOR_GRANT','paid final contract links after either decision order');
        check($sif->captured['link']===[INVOICE,'PAID',NOVICE]&&$sif->plans===[],'link changes only invoice/status, never original price');
        $sif=new Uc111FaultPdo(grantPlans($f));$issued=$grant->issueForOperation($sif,NOVICE);
        check($issued['original_amount']==='100.00'&&!$issued['idempotency_reused'],'grant equals fully reconciled final cash');
        $audit=json_decode($sif->captured['entitlement'][5],true,32,JSON_THROW_ON_ERROR);
        check($audit['origin_contract']['original_amount_cents']===8000
            &&$audit['origin_contract']['amount_cents']===10000
            &&$audit['origin_contract']['receipt_sha256']===str_repeat('c',64),'grant preserves original and final contract provenance');
        check($sif->captured['grant'][5]==='100.00'&&$sif->plans===[]&&$sif->commits===1,'real grant writes exact reconciled value once');
        $issuedCopies[$order.'|'.$type]=['result'=>$issued,'captured'=>$sif->captured];
        $active=new Uc111FaultPdo(uc111ActivationPlans($f['op'],contractPlans($f),invoices($f),[INVOICE=>$f['cash']]));
        $active->captured=$sif->captured;
        $prepared=$preparation->prepare($active,$issued['uuid_entitlement'],$wrappingKey,'offline_v1');
        uc111AssertPrepared($active,$prepared,$wrappingKey,'100.00');
        $replay=new Uc111FaultPdo([uc111ActivationReplayPlan($active,$f['op'])]);
        $reused=$preparation->prepare($replay,$issued['uuid_entitlement'],$wrappingKey,'offline_v1');
        check($reused['idempotency_reused']&&$reused['uuid_entitlement']===$issued['uuid_entitlement']
            &&$replay->captured===[]&&$replay->plans===[],'documentary reprice activation replay does not regenerate a code');
    }
}
// Partial payment may link, but it cannot grant the fully paid promotion.
$f=fixture('DOCUMENTARY_FIRST','50.00','50.00');
$sif=new Uc111FaultPdo(linkPlans($f));$partial=$link->attach($sif,77,INVOICE);
check(!$partial['grant_eligible']&&$partial['status']==='WAITING_FULL_PAYMENT','partial final price waits');
$sif=new Uc111FaultPdo(grantPlans($f));fail(fn()=>$grant->issueForOperation($sif,NOVICE));
check(!isset($sif->captured['grant'])&&$sif->rollbacks===1,'partial cash cannot issue promotion');
$f=fixture('NOVICE_FIRST','100.00','0.00');
$sif=new Uc111FaultPdo(grantPlans($f));fail(fn()=>$grant->issueForOperation($sif,NOVICE));
check(!isset($sif->captured['grant']),'unreconciled invoice cannot issue promotion');

foreach(['pending_projection','projection_hash','snapshot_receipt','snapshot_amount','snapshot_identity','missing_intent','old_amount'] as $fault){
    $f=fixture();
    if($fault==='pending_projection')$f['projection']['STATUS']='READY_FOR_WEB';
    elseif($fault==='projection_hash')$f['projection']['PAYLOAD_HASH']=str_repeat('d',64);
    elseif($fault==='old_amount')$f['op']['NET_AMOUNT']='70.00';
    elseif($fault==='missing_intent')$f['receipt']['UUID_INTENT']=null;
    else{
        if($fault==='snapshot_receipt')$f['snapshot']['documentary_price_projection']['receipt_sha256']=str_repeat('d',64);
        if($fault==='snapshot_amount')$f['snapshot']['payment']['contract_total']='80.00';
        if($fault==='snapshot_identity')$f['snapshot']['inscription']['DNI']='ANOTHER-PERSON';
        $f['receipt']['SNAPSHOT_JSON']=json_encode($f['snapshot']);
    }
    $sif=new Uc111FaultPdo(grantPlans($f));fail(fn()=>$grant->issueForOperation($sif,NOVICE));
    check(!isset($sif->captured['grant'])&&$sif->rollbacks===1,$fault.' cannot change old entitlement authority');
}

// Previously issued AP intents preserved the proof on the immutable AP
// operation and validation, before the additive snapshot fields existed.
$historic=fixture('DOCUMENTARY_FIRST','90.00','90.00',1);
$historic['snapshot']['inscription']['A_PAGAR']='90.00';
$historic['snapshot']['payment']['contract_total']='90.00';
unset($historic['snapshot']['inscription']['TIPUS_DESC'],$historic['snapshot']['inscription']['VALID_DESC'],
    $historic['snapshot']['documentary_price_projection']);
$apOperation='66666666-6666-4666-8666-666666666666';$apValidation='77777777-7777-4777-8777-777777777777';
$apLine='88888888-8888-4888-8888-888888888888';
$historic['snapshot']['operation']=['uuid'=>$apOperation,'line_uuid'=>$apLine];
$historic['snapshot']['discount']=['origin'=>'ALUMNE_PRISMA','mode'=>'FIXED_PRICE','base'=>'100.00','amount'=>'10.00',
    'rule_version'=>'UC020B_DOCUMENTARY_REVIEW_V2','validation_uuid'=>$apValidation];
$price=['gross_amount'=>'100.00','net_amount'=>'90.00','discount_amount'=>'10.00','price_rule_version'=>'UC020B_DOCUMENTARY_REVIEW_V2',
    'price_source'=>['receipt_sha256'=>str_repeat('c',64),'quote_revision'=>'SYNTHETIC_V1','id_preu'=>7]];
$rule=['decision'=>'ELIGIBLE','reason'=>'DOCUMENTARY_REVIEW_FALLBACK','rule_version'=>'UC020B_DOCUMENTARY_REVIEW_V2',
    'evidence'=>['source_type'=>'DOCUMENTARY_REVIEW','source_id'=>77,'receipt_sha256'=>str_repeat('c',64)]];
$historic['ap']=['operation'=>['UUID_OPERATION'=>$apOperation,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'77','PRODUCT_CODE'=>'JASOM',
    'PRODUCT_EDITION'=>'2026/NOV','CURRENCY'=>'EUR','IDEMPOTENCY_KEY'=>'UC020|ALUMNE_PRISMA|INSCRIPCIO:77',
    'GROSS_AMOUNT'=>'100.00','NET_AMOUNT'=>'90.00','DISCOUNT_AMOUNT'=>'10.00','PRICE_SNAPSHOT_JSON'=>json_encode($price)],
    'validation'=>['UUID_VALIDATION'=>$apValidation,'UUID_OPERATION'=>$apOperation,'DISCOUNT_TYPE'=>'ALUMNE_PRISMA',
        'STATUS'=>'VALIDATED','RULE_VERSION'=>'UC020B_DOCUMENTARY_REVIEW_V2','RESULT_DISCOUNT_AMOUNT'=>'10.00',
        'RULE_SNAPSHOT_JSON'=>json_encode($rule),'SUBJECT_PARTY_KEY'=>HOLDER],
    'line'=>['UUID_LINE'=>$apLine,'UUID_OPERATION'=>$apOperation,'PARTICIPANT_PARTY_KEY'=>HOLDER,'PRODUCT_CODE'=>'JASOM',
        'PRODUCT_EDITION'=>'2026/NOV','PRICE_RULE_VERSION'=>'UC020B_DOCUMENTARY_REVIEW_V2','NET_AMOUNT'=>'90.00'],
    'person'=>['PARTY_KEY'=>HOLDER,'NIF_CIF'=>'TEST0001']];
$historic['receipt']['SNAPSHOT_JSON']=json_encode($historic['snapshot']);$originalSnapshot=$historic['receipt']['SNAPSHOT_JSON'];
$sif=new Uc111FaultPdo(linkPlans($historic));$linked=$link->attach($sif,77,INVOICE);
check($linked['grant_eligible'],'historical documentary AP links via its immutable original price authority');
$sif=new Uc111FaultPdo(grantPlans($historic));$issued=$grant->issueForOperation($sif,NOVICE);
check($issued['original_amount']==='90.00'&&$sif->plans===[],'historical AP grants only its final reconciled90');
check($historic['receipt']['SNAPSHOT_JSON']===$originalSnapshot
    &&!str_contains($originalSnapshot,'documentary_price_projection'),'historical intent bytes are never rewritten');
$active=new Uc111FaultPdo(uc111ActivationPlans($historic['op'],contractPlans($historic),invoices($historic),[INVOICE=>$historic['cash']]));
$active->captured=$sif->captured;
$prepared=$preparation->prepare($active,$issued['uuid_entitlement'],$wrappingKey,'offline_v1');
uc111AssertPrepared($active,$prepared,$wrappingKey,'90.00');
$replay=new Uc111FaultPdo([uc111ActivationReplayPlan($active,$historic['op'],'SENT')]);
$reused=$preparation->prepare($replay,$issued['uuid_entitlement'],$wrappingKey,'offline_v1');
check($reused['idempotency_reused']&&$reused['delivery_status']==='SENT'&&$replay->captured===[],
    'historical documentary AP code replay preserves the existing sent delivery');
foreach(['receipt','validation','person','line'] as $fault){
    $f=$historic;
    if($fault==='receipt'){$bad=$price;$bad['price_source']['receipt_sha256']=str_repeat('d',64);$f['ap']['operation']['PRICE_SNAPSHOT_JSON']=json_encode($bad);}
    if($fault==='validation')$f['ap']['validation']['STATUS']='PENDING';
    if($fault==='person')$f['ap']['person']['NIF_CIF']='ANOTHER-PERSON';
    if($fault==='line')$f['ap']['line']['NET_AMOUNT']='95.00';
    $sif=new Uc111FaultPdo(grantPlans($f));fail(fn()=>$grant->issueForOperation($sif,NOVICE));
    check(!isset($sif->captured['grant']),'historical AP '.$fault.' corruption cannot grant');
}
foreach(['cash_refund','receipt_changed','projection_pending','original_quote_as_grant','wrong_origin_invoice'] as $fault){
    $f=fixture();$cash=$f['cash'];$alter=null;
    if($fault==='cash_refund')$cash='99.99';
    if($fault==='receipt_changed'){
        $f['snapshot']['documentary_price_projection']['receipt_sha256']=str_repeat('d',64);
        $f['receipt']['SNAPSHOT_JSON']=json_encode($f['snapshot']);
    }
    if($fault==='projection_pending')$f['projection']['STATUS']='READY_FOR_WEB';
    if($fault==='original_quote_as_grant')$alter=static fn(array $right):array=>array_replace($right,
        ['ORIGINAL_CASH_AMOUNT'=>'80.00','FACE_VALUE'=>'80.00','AVAILABLE_AMOUNT'=>'80.00']);
    if($fault==='wrong_origin_invoice')$alter=static fn(array $right):array=>array_replace($right,
        ['GRANT_UUID_FACTURA'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']);
    $sif=new Uc111FaultPdo(uc111ActivationPlans($f['op'],contractPlans($f),invoices($f),[INVOICE=>$cash],$alter));
    $sif->captured=$issuedCopies['NOVICE_FIRST|0']['captured'];
    fail(fn()=>$preparation->prepare($sif,$issuedCopies['NOVICE_FIRST|0']['result']['uuid_entitlement'],$wrappingKey,'offline_v1'));
    check(!isset($sif->captured['activate'])&&!isset($sif->captured['code_outbox'])&&$sif->rollbacks===1,
        $fault.' blocks activation without mutating the durable grant');
}
// Each real payment may fund multiple origin invoices, but their combined
// allocations must never exceed that confirmed charge. Labels and SUM(pa)
// cannot manufacture additional cash from a smaller canonical installment.
foreach(['ONE_INVOICE','TWO_INVOICES'] as $allocationCase){
    $f=fixture();$f['snapshot']['payment']['amount']='50.00';
    $f['receipt']['IMPORT']=$f['receipt']['EXPECTED_AMOUNT']='50.00';
    $f['receipt']['SNAPSHOT_JSON']=json_encode($f['snapshot']);
    $plans=grantPlans($f);
    if($allocationCase==='TWO_INVOICES'){
        $second='99999999-9999-4999-8999-999999999999';
        $receipt=$f['receipt'];$receipt['IMPORT_ASSIGNAT']='50.00';$receipt2=$receipt;$receipt2['UUID_FACTURA']=$second;
        foreach($plans as $index=>&$plan){
            if($plan['sql']==='FROM payment_transaction pt')$plan['rows']=[$receipt,$receipt2];
            if($plan['sql']==='FROM factura f')$plan['rows']=[
                ['UUID_FACTURA'=>INVOICE,'TOTAL'=>'50.00','ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PAID'],
                ['UUID_FACTURA'=>$second,'TOTAL'=>'50.00','ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PAID']];
            if($plan['sql']==='FROM payment_allocation'){$plan['rows']=[['NET_CASH'=>'50.00']];$cashIndex=$index;}
        }
        unset($plan);
        array_splice($plans,$cashIndex+1,0,[row('FROM payment_allocation',[['NET_CASH'=>'50.00']])]);
    }
    $sif=new Uc111FaultPdo($plans);fail(fn()=>$grant->issueForOperation($sif,NOVICE));
    check(!isset($sif->captured['grant'])&&!isset($sif->captured['entitlement'])&&$sif->rollbacks===1,
        $allocationCase.' allocation100 cannot create promotion from confirmed payment50');
}

// Execute the real origin-selection SQL against two CURS/JASOM operations:
// the independent AP checkout must not be mistaken for a second novice origin.
final class NoviceSelectorPdo extends PDO
{
    public function __construct(){parent::__construct('sqlite::memory:');$this->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);}
}
$db=new NoviceSelectorPdo();
$db->exec('CREATE TABLE commercial_operation (UUID_OPERATION TEXT,UUID_FACTURA TEXT,STATUS TEXT,NET_AMOUNT TEXT,
    SOURCE_TYPE TEXT,SOURCE_ID TEXT,PRODUCT_TYPE TEXT,PRODUCT_CODE TEXT,PRODUCT_EDITION TEXT,CURRENCY TEXT,IDEMPOTENCY_KEY TEXT)');
$db->exec('CREATE TABLE discount_validation (UUID_OPERATION TEXT,DISCOUNT_TYPE TEXT,STATUS TEXT)');
$db->exec('CREATE TABLE usoc_validation_decision (ID INTEGER,ID_INSC INTEGER)');
$db->exec('CREATE TABLE fact_rels (ID INTEGER,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID INTEGER)');
$db->exec('CREATE TABLE factura (UUID_FACTURA TEXT,TOTAL TEXT,ESTAT_FACTURA TEXT,ESTAT_COBRAMENT TEXT,TIPUS_FACTURA TEXT,DATA_EMISSIO TEXT)');
$insert=$db->prepare('INSERT INTO commercial_operation VALUES (?,?,?,?,?,?,?,?,?,?,?)');
foreach([[NOVICE,'NOVICE|JASOM|INSCRIPCIO:77'],['independent-ap-operation','AP|INSCRIPCIO:77']] as [$id,$key])
    $insert->execute([$id,null,'READY_FOR_PAYMENT','80.00','CURS','77','CURS','JASOM','2026/NOV','EUR',$key]);
$insert=$db->prepare('INSERT INTO discount_validation VALUES (?,?,?)');
$insert->execute([NOVICE,'NOVICE_TEACHER','VALIDATED']);$insert->execute(['independent-ap-operation','ALUMNE_PRISMA','VALIDATED']);
$db->prepare('INSERT INTO fact_rels VALUES (?,?,?,?)')->execute([1,INVOICE,'INSCRIPCIO',77]);
$db->prepare('INSERT INTO factura VALUES (?,?,?,?,?,?)')->execute([INVOICE,'80.00','ISSUED','PAID','F2','2026-11-12']);
$result=$link->attach($db,77,INVOICE);
check($result['uuid_operation']===NOVICE&&$result['grant_eligible']===true,'real SQL distinguishes novice from independent AP operation');
check($db->query("SELECT UUID_FACTURA FROM commercial_operation WHERE UUID_OPERATION='independent-ap-operation'")->fetchColumn()===null,
    'AP operation never receives the novice invoice link');
echo "UC111 combined documentary contract/link/grant: {$passed} PASS / 0 FAIL (real services, synthetic PDO and local SQLite).\n";
