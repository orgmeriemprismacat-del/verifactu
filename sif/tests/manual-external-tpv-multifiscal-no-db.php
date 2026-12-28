<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualExternalTpvMultifiscalReceipt as Multi;
use Prisma\Sif\Service\ManualExternalTpvFirstIssue as First;
use Prisma\Sif\Service\ManualExternalTpvInvoiceReceipt as Custody;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn,string $label):void{try{$fn();}catch(SifException|DomainException){return;}throw new RuntimeException('Unexpected acceptance: '.$label);}
$lines=[
    ['id_insc'=>12,'recipient_key'=>'NIF:12345678Z','net_amount'=>'70.00','pending_amount'=>'70.00'],
    ['id_insc'=>11,'recipient_key'=>'NIF:11111111H','net_amount'=>'30.00','pending_amount'=>'30.00'],
    ['id_insc'=>13,'recipient_key'=>'NIF:12345678Z','net_amount'=>'40.00','pending_amount'=>'40.00'],
];
$r=Multi::partition($lines,['M:12'=>5000,'M:11'=>3000],'80.00');
check(count($r)===2&&$r['NIF:11111111H'][0]['amount']==='30.00'&&$r['NIF:12345678Z'][0]['amount']==='50.00','one physical amount exactly divided');
$r=Multi::partition($lines,['M:13'=>4000,'M:12'=>7000,'M:11'=>3000],'140.00');
check(count($r['NIF:12345678Z'])===2,'multiple commercial lines same recipient group together');
reject(fn()=>Multi::partition($lines,['M:12'=>6000,'M:11'=>2000],'80.00'),'skips earlier obligation');
reject(fn()=>Multi::partition($lines,['M:12'=>5000,'M:11'=>3000],'80.01'),'one cent mismatch');
reject(fn()=>Multi::partition($lines,['M:11'=>3000],'30.00'),'single recipient remains native route');
reject(fn()=>Multi::partition([...$lines,$lines[0]],['M:12'=>5000,'M:11'=>3000],'80.00'),'duplicate enrollment');
$unbound=$lines;$unbound[2]['recipient_key']=null;
reject(fn()=>Multi::partition($unbound,['M:12'=>5000,'M:11'=>3000],'80.00'),'complete original recipient graph required');
$rows=[['invoice'=>'A','recipient'=>'NIF:11111111H','amount'=>'30.00','compatible'=>true],['invoice'=>'B','recipient'=>'NIF:12345678Z','amount'=>'50.00','compatible'=>true]];
check(First::reviewPartition('80.00',$rows)['status']==='REVIEW_REQUIRED','unverified historical multi is not accepted');
check(First::reviewPartition('80.00',$rows,true)['status']==='MULTIFISCAL_ASSIGNMENTS_VERIFIED','proved partition not falsely rejected');
$rows[1]['compatible']=false;
check(First::reviewPartition('80.00',$rows,true)['status']==='REVIEW_REQUIRED','verified provenance cannot mask incompatible assignment');
$p=['kind'=>'PACK','billing'=>['mode'=>'MULTIFISCAL','uuid_operation'=>'11111111-1111-4111-8111-111111111111'],'split'=>['M:11'=>3000,'M:12'=>5000]];
Multi::validate($p);
reject(fn()=>Multi::validate(array_replace($p,['kind'=>'REGAL'])),'specialist cannot use shared issuance');
reject(fn()=>Multi::validate(array_replace($p,['billing'=>['mode'=>'MULTIFISCAL','uuid_operation'=>'not-existing-format']])),'invalid operation');
$reflection=new ReflectionClass(Custody::class);
check($reflection->getMethod('activeRecipientMap')->isPublic(),'private owner guard entry point');
echo "PASS external multifiscal partitions, exact cents, multiple members, recipient provenance and incompatible assignments\n";
