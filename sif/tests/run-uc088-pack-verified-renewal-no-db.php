<?php
declare(strict_types=1);

require __DIR__.'/run-uc112-shared-retirement-late-evidence-no-db.php';

$operation='11111111-1111-4111-8111-111111111111';
$snapshot=json_encode(['operation'=>['uuid'=>$operation], 'recipient_scoped_protocol'=>'UC088_V1'],JSON_THROW_ON_ERROR);
$intent=['UUID_INTENT'=>'22222222-2222-4222-8222-222222222222','DS_ORDER'=>'123456789012',
    'SOURCE_TYPE'=>'PACK','SOURCE_ID'=>'7','IDPAG'=>42,'STATUS'=>'PENDING','SNAPSHOT_JSON'=>$snapshot,
    'EXPECTED_AMOUNT'=>'140.00','CURRENCY'=>'EUR','TERMINAL'=>'1','EXPIRES_AT'=>'2020-01-01 01:00:00'];
$bank=new \Prisma\Sif\Service\RedsysPaymentIntentService(new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(),new \Prisma\Sif\Domain\UuidGenerator());
$check=fn(SharedRetirementDb $db)=>$bank->assertNoBankEvidenceForPendingSharedRetirement($db,$intent);
$clean=new SharedRetirementDb([stmt($intent),...array_fill(0,5,stmt(false))]);
$check($clean);
if(count($clean->queries)!==6) throw new RuntimeException('All five sources must be checked');
foreach(range(0,4) as $offset) {
    $rows=array_fill(0,5,stmt(false));$rows[$offset]=stmt(1);
    expect(fn()=>$check(new SharedRetirementDb([stmt($intent),...$rows])),409);
    $rows[$offset]=stmt(false,'HY000');
    expect(fn()=>$check(new SharedRetirementDb([stmt($intent),...$rows])),503);
}
expect(fn()=>$check(new SharedRetirementDb([stmt(array_replace($intent,['EXPECTED_AMOUNT'=>'141.00']))])),409);
expect(fn()=>$check(new SharedRetirementDb([],false)),409);
$cancelled=array_replace($intent,['STATUS'=>'CANCELLED']);
$proof=array_intersect_key($intent,array_flip(['UUID_INTENT','DS_ORDER','SOURCE_TYPE','IDPAG','SOURCE_ID']))+[
 'UUID_OPERATION'=>$operation,'SNAPSHOT_SHA256'=>hash('sha256',$snapshot),
 'BANK_REFERENCE'=>'verified-bank-closure','BANK_EVIDENCE_SHA256'=>str_repeat('a',64),
 'VERIFIED_BY'=>'isolated-test','BANK_VERIFIED_AT'=>'2020-01-01 02:00:00'];
$scope=['kind'=>'PACK','idpag'=>42];
$verify=fn(array $i,array $p)=>\Prisma\Sif\Service\RedsysPaymentIntentService::assertSharedRetirementProof($i,$p,$scope);
$verify($cancelled,$proof);
expect(fn()=>$verify($intent,$proof),409);
foreach(['UUID_OPERATION'=>'not-the-operation','DS_ORDER'=>'123456789999','BANK_VERIFIED_AT'=>'2020-01-01 00:59:59',
    'BANK_EVIDENCE_SHA256'=>'','BANK_REFERENCE'=>'','VERIFIED_BY'=>'','SNAPSHOT_SHA256'=>str_repeat('b',64)] as $field=>$bad) {
    expect(fn()=>$verify($cancelled,array_replace($proof,[$field=>$bad])),409);
}
echo "PASS: pending PACK gate, five evidence sources, failures, immutable identity and final retirement proof\n";

// Exercise the actual read-only status service with the genuine frozen-contract
// validator; these are synthetic rows and never reach a bank or a database.
final class PackRenewalStatusDb extends PDO
{
    public array $queries=[];
    public function __construct(private array $responses){}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        $this->queries[]=$query;
        if(!str_starts_with(trim($query),'SELECT')||$this->responses===[])throw new RuntimeException('Unexpected status SQL: '.$query);
        return array_shift($this->responses);
    }
}
$snapshot=[
    'recipient_scoped_protocol'=>'UC088_V1','operation'=>['uuid'=>$operation],
    'payment'=>['idpag'=>42,'amount'=>'140.00'],'pack'=>['ID_PACK'=>7],
    'confirmed_billing'=>['name'=>'Recipient Test','nif'=>'12345678Z','id_type'=>'NIF',
        'address'=>'Carrer Prova 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona',
        'country'=>'ES','email'=>'recipient@example.invalid'],
    'declared_payer'=>['source'=>'PAY_CHECKOUT_DECLARED','name'=>'Payer Test','document'=>'87654321X'],
    'billing_confirmed_at'=>'2020-01-01T00:45:00Z',
    'recipient_payment_scope'=>['source_type'=>'PACK','idpag'=>42,'recipient_key'=>'NIF:12345678Z','receipt_amount'=>'140.00',
        'inscription_ids'=>[701,702],'snapshot_sha256'=>str_repeat('c',64)],
    'scoped_receipt'=>['version'=>1,'request_key'=>'UC088|PACK|OLD','recipient_key'=>'NIF:12345678Z',
        'selected_inscription_ids'=>[701,702],'scope_sha256'=>str_repeat('a',64),'expires_at'=>$intent['EXPIRES_AT'],
        'requested_expires_at'=>null,'allocations'=>[
            ['id_insc'=>701,'uuid_line'=>'33333333-3333-4333-8333-333333333333','amount'=>'70.00'],
            ['id_insc'=>702,'uuid_line'=>'44444444-4444-4444-8444-444444444444','amount'=>'70.00']]],
    'items'=>[['inscription'=>['ID'=>701]],['inscription'=>['ID'=>702]]],
];
$i=array_replace($cancelled,['SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR)]);
$c=\Prisma\Sif\Service\RecipientScopedReceiptEvidence::frozenScope($i,$snapshot);
$request=['UUID_INTENT'=>$i['UUID_INTENT'],'UUID_OPERATION'=>$operation,'REQUEST_KEY'=>$c['request_key'],
    'REQUEST_SHA256'=>$c['request_sha256'],'SOURCE_TYPE'=>'PACK','IDPAG'=>42,'RECIPIENT_KEY'=>$c['recipient_key'],
    'AMOUNT'=>'140.00','SNAPSHOT_SHA256'=>$c['snapshot_sha256'],'STATUS'=>'PENDING','UUID_PAYMENT'=>null,'RESULT_JSON'=>null];
$p=array_replace($proof,['SNAPSHOT_SHA256'=>hash('sha256',$i['SNAPSHOT_JSON'])]);
$pre=fn(array $row)=>[stmt([$row]),stmt([$row]),stmt([$request]),stmt([]),stmt([]),stmt([])];
$status=new \Prisma\Sif\Service\SharedRecipientPaymentStatusService();
$read=fn(array $responses)=>$status->status(new PackRenewalStatusDb($responses),$i['DS_ORDER'],42,$i['UUID_INTENT'],'PACK');
$recovered=$read([...$pre($i),stmt([$p]),stmt([]),stmt([]),stmt([])]);
if($recovered['status']!=='CANCELLED'||($recovered['retry_verified']??null)!==true)throw new RuntimeException('Verified status not actionable');
foreach([
    [...$pre(array_replace($i,['STATUS'=>'PENDING']))],
    [...$pre($i),stmt([])],
    [...$pre($i),stmt([array_replace($p,['BANK_VERIFIED_AT'=>'2020-01-01 00:01:00'])])],
    [...$pre($i),stmt([$p]),stmt([['UUID_INTENT'=>$i['UUID_INTENT']]])],
    [...$pre($i),stmt([$p]),stmt([]),stmt([['RECEIPT_KEY'=>'DS_ORDER|'.$i['DS_ORDER']]])],
    [...$pre($i),stmt([$p]),stmt([]),stmt([]),stmt([['DS_ORDER'=>$i['DS_ORDER']]])],
] as $rows) {
    $result=$read($rows);
    if($result['status']!=='REVIEW'||($result['retry_verified']??false)!==false)throw new RuntimeException('Unverified or late evidence status reopened');
}
echo "PASS: real status contract, expired order, verified closure, missing proof, late queue/claim/link\n";
