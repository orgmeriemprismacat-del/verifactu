<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualExternalTpvFirstIssue as First;
use Prisma\Sif\Service\PaymentService;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn,string $label):void{
    try{$fn();}catch(SifException|DomainException){return;}
    throw new RuntimeException('Unexpected acceptance: '.$label);
}
$p=['kind'=>'PACK','anchor'=>11,'idpag'=>27,'billing'=>['mode'=>'ORIGINAL','province'=>'Barcelona'],'delivery'=>'GESTIO',
    'ds_order'=>'000012345678','recipient_nif'=>'12345678Z','operation_reference'=>'PACK:27','amount'=>'60.00',
    'movement_date'=>'2025-01-01 10:00:00','merchant_code'=>'123456789','terminal'=>'001','bank_reference'=>'FIRST-TEST',
    'bank_hash'=>str_repeat('b',64),'commercial_hash'=>str_repeat('c',64),'verified_at'=>'2025-01-02 10:00:00',
    'bank_settled'=>true,'commercial_confirmed'=>true,'payer_type'=>'PERSON','payer_hash'=>str_repeat('a',64),'split'=>['M:11'=>6000]];
First::validate($p);
foreach(['GRUP','USOC_STUDENT','USOC_ENTITY','REGAL'] as $kind){
    $v=array_replace($p,['kind'=>$kind,'operation_reference'=>$kind.':'.($kind==='GRUP'?27:11),'idpag'=>$kind==='REGAL'?0:27,'split'=>$kind==='GRUP'?['M:11'=>6000]:[]]);
    First::validate($v);
}
foreach([['kind'=>'CURS'],['idpag'=>0],['recipient_nif'=>''],['operation_reference'=>'PACK:99'],['bank_settled'=>false],['commercial_confirmed'=>false],['payer_hash'=>'?'],['amount'=>'0.00'],['split'=>['M:11'=>5999]],['split'=>['E:11'=>6000]],['uuid_payment'=>'fake'],['delivery'=>'OTHER']] as $c)
    reject(fn()=>First::validate(array_replace($p,$c)),json_encode($c));
$shares=[['enrollment_id'=>11,'net'=>'40.00'],['enrollment_id'=>12,'net'=>'20.00']];
check(First::exactSplit($shares,['M:12'=>2000,'M:11'=>4000],'60.00','100.00')===['M:11'=>4000,'M:12'=>2000],'canonical explicit split');
check(First::exactSplit($shares,[],'60.00','60.00')===['M:11'=>4000,'M:12'=>2000],'full receipt');
reject(fn()=>First::exactSplit($shares,[],'60.00','100.00'),'partial no evidence');
reject(fn()=>First::exactSplit($shares,['M:11'=>6000],'60.00','100.00'),'distribution mismatch');
reject(fn()=>First::exactSplit([$shares[0],$shares[0]],['M:11'=>8000],'80.00','100.00'),'duplicate participant');
$r=First::reviewPartition('60.00',[['invoice'=>'A','recipient'=>'NIF:A','amount'=>'40.00','compatible'=>true],
    ['invoice'=>'B','recipient'=>'NIF:B','amount'=>'30.00','compatible'=>false]]);
check($r['status']==='REVIEW_REQUIRED'&&$r['excess']==='10.00'&&$r['remaining']==='0.00'
    &&in_array('MULTIPLE_FISCAL_RECIPIENTS',$r['reasons'],true)&&in_array('INCOMPATIBLE_FISCAL_ASSIGNMENT',$r['reasons'],true),'mixed receipt never changes assignments');
$r=First::reviewPartition('60.00',[['invoice'=>'A','recipient'=>'NIF:A','amount'=>'40.00','compatible'=>true]]);
check($r['remaining']==='20.00'&&$r['status']==='REVIEW_REQUIRED','unallocated balance');
$r=First::reviewPartition('60.00',[['invoice'=>'A','recipient'=>'NIF:A','amount'=>'60.00','compatible'=>true]]);
check($r['status']==='ORIGINAL_ASSIGNMENTS_COMPLETE','fully assigned original');
reject(fn()=>PaymentService::assertNotCustodyKey('PAYMENT|EXTERNAL_TPV_INVOICE|000012345678'),'generic forged receipt key');
check(!First::ownsInitialIssue(['payment'=>['idempotency_key'=>'PAYMENT|EXTERNAL_TPV_INVOICE|000012345678']]),'no public initial payment capability');
$src=file_get_contents(dirname(__DIR__).'/src/Service/ManualExternalTpvFirstIssue.php');
check(!str_contains($src,'INSERT INTO redsys_notifications')&&!str_contains($src,'INSERT INTO redsys_payment_intent'),'no synthetic callback or order');
echo "PASS external first issue validation, exact allocations, mixed-recipient review and private receipt gate\n";
