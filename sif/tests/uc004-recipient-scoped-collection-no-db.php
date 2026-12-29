<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository as Coverage;
use Prisma\Sif\Service\ManualWorkspaceInvoiceMail as Mail;
use Prisma\Sif\Exception\SifException;

function check(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo 'PASS '.$label.PHP_EOL;
}
function rejects(callable $run,string $label):void{
    try{$run();}catch(SifException $e){check($e->getCode()===409,$label);return;}
    throw new RuntimeException('Unexpected acceptance: '.$label);
}
$operation='11111111-1111-4111-8111-111111111111';
$invoice='22222222-2222-4222-8222-222222222222';
$idpag=3000;
$identity=Coverage::billingIdentity(['nif'=>'12345678Z','name'=>'Fiscal receiver']);
$fiscal=['recipient_key'=>$identity['recipient_key'],'contract_total'=>'171.00'];
$account=['targets'=>[]];$lines=[];$bindings=[];
foreach([101,102,103] as $i=>$id){
    $uuid='33333333-3333-4333-8333-'.str_pad((string)$id,12,'0',STR_PAD_LEFT);
    $lines[]=['UUID_LINE'=>$uuid,'LINE_TYPE'=>'PRODUCT','PRICE_RULE_VERSION'=>'UC088-SCOPED-V1',
        'PARTY_ROLE'=>'PARTICIPANT','PARTY_KEY'=>'enrollment:'.$id,'PARTICIPANT_PARTY_KEY'=>'enrollment:'.$id,
        'SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>$id,'idpag'=>$idpag]),
        'PARTICIPANT_SNAPSHOT'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>$id]),
        'NET_AMOUNT'=>'57.00'];
    $bindings[]=['UUID_LINE'=>$uuid,'UUID_OPERATION'=>$operation,'PARTY_ROLE'=>'BILLING_RECIPIENT',
        'RECIPIENT_ROLE'=>'BILLING_RECIPIENT','CONSENT_SHA256'=>str_repeat('a',64),'NIF_CIF'=>'12345678Z'];
    $account['targets']['M:'.$id]=['kind'=>'MEMBER','idpag'=>$idpag,'total'=>5700];
}
$resolve=static fn(array $l,array $b,array $a,array $f)=>Coverage::resolveScopedDirectGroup($operation,$idpag,$f,$a,$l,$b,$identity);
$result=$resolve($lines,$bindings,$account,$fiscal);
check(array_column($result['participants'],'id_insc')===[101,102,103]&&$result['recipient_key']===$identity['recipient_key'],'three net-only UC088 participants; original fiscal recipient; no synthetic payer');
check($resolve($lines,[],$account,$fiscal)===$result,'unbound products retain the already signed direct fiscal choice');
foreach(['PARTY_ROLE'=>'PAYER','PARTICIPANT_PARTY_KEY'=>'legacy-inscription:101','PRICE_RULE_VERSION'=>'OTHER','NET_AMOUNT'=>'56.99'] as $k=>$v){
    $bad=$lines;$bad[0][$k]=$v;rejects(fn()=>$resolve($bad,$bindings,$account,$fiscal),'reject '.$k);
}
foreach(['NIF_CIF'=>'Y1234567X','CONSENT_SHA256'=>'bad','UUID_OPERATION'=>$invoice,'RECIPIENT_ROLE'=>'PAYER'] as $k=>$v){
    $bad=$bindings;$bad[0][$k]=$v;rejects(fn()=>$resolve($lines,$bad,$account,$fiscal),'reject binding '.$k);
}
rejects(fn()=>$resolve(array_slice($lines,0,2),array_slice($bindings,0,2),$account,$fiscal),'reject incomplete original obligation');
rejects(fn()=>$resolve($lines,[$bindings[0],$bindings[0]],$account,$fiscal),'reject duplicate original billing binding');
$bad=$account;$bad['targets']['E:2']=['kind'=>'ENTITY','total'=>100];
rejects(fn()=>$resolve($lines,$bindings,$bad,$fiscal),'reject extra monetary target');
$link=['state'=>'ACTIVE','eligible'=>true,'review_required'=>false,'uuid_factura'=>$invoice,'fiscal_document'=>$invoice,'shared_invoice_count'=>1,
    'kind'=>'GRUP','pending_cents'=>17100,'url'=>'https://example.invalid/factura/#fixture'];
check(Mail::verifiedLinkPresentation($link,$invoice,17100)['pending']==='171.00','one original GRUP link matches invoice mail');
foreach(['state'=>'NOT_CREATED','eligible'=>false,'review_required'=>true,'shared_invoice_count'=>2,'fiscal_document'=>$operation,'pending_cents'=>17101] as $k=>$v)
    check(Mail::verifiedLinkPresentation(array_replace($link,[$k=>$v]),$invoice,17100)===null,'no unverified mail button '.$k);
