<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\DocumentaryPrismaStudentDecisionPolicy as Policy;
use Prisma\Sif\Exception\SifException;

$pass=0;
function check(bool $ok,string $why):void{global $pass;if(!$ok)throw new RuntimeException('FAIL '.$why);++$pass;}
function reject(callable $fn,string $why):void{try{$fn();}catch(SifException $e){check($e->getCode()===409,$why);return;}throw new RuntimeException('ACCEPTED '.$why);}
foreach(['UC020B','UC116'] as $origin){
    $key=$origin==='UC020B'?'receipt_sha256':'projection_sha256';
    $rule=$origin.'_DOCUMENTARY_REVIEW_V2';
    $proof=['provenance'=>$origin.'_VERIFIED','decision'=>'REJECTED','enrollment_id'=>42,'idpag'=>901,
        'gross_amount'=>'100.00','discount_amount'=>'10.00','payable_amount'=>'90.00',$key=>str_repeat('a',64)];
    $snapshot=['price_rule_version'=>$rule,'gross_amount'=>'100.00','discount_amount'=>'10.00','net_amount'=>'90.00',
        'price_source'=>[$key=>str_repeat('a',64)]];
    $enrollment=['ID'=>42,'IDPAG'=>901,'TIPUS_DESC'=>1,'VALID_DESC'=>$origin==='UC020B'?2:1,'A_PAGAR'=>'90.00'];
    check(Policy::fromProof($proof,$snapshot,$enrollment)['eligible']===true,$origin.' uses the reviewed AP fallback');
    foreach([['provenance','NOT_DOCUMENTARY'],['decision','APPROVED'],['idpag',902],[$key,str_repeat('b',64)],
        ['gross_amount','101.00'],['discount_amount','11.00']] as [$field,$value]){
        $changed=array_replace($proof,[$field=>$value]);
        reject(fn()=>Policy::fromProof($changed,$snapshot,$enrollment),$origin.' rejects changed '.$field);
    }
    $changed=$snapshot;$changed['price_rule_version']='LEGACY_AP_TARIFF_AT_ENROLLMENT_V1';
    reject(fn()=>Policy::fromProof($proof,$changed,$enrollment),$origin.' cannot downgrade to enrollment-date history');
    $changed=$snapshot;$changed['net_amount']='90.001';
    reject(fn()=>Policy::fromProof($proof,$changed,$enrollment),$origin.' rejects subcent pricing');
    $changed=$enrollment;$changed['VALID_DESC']=0;
    reject(fn()=>Policy::fromProof($proof,$snapshot,$changed),$origin.' requires completed WEB projection');
}
check(!Policy::isDocumentaryRule('LEGACY_AP_TARIFF_AT_ENROLLMENT_V1'),'ordinary AP keeps its existing history rule');
check(!Policy::isDocumentaryRule('UC019_DENIED_AP_FROZEN_V1'),'UC019 keeps its own denial rule');
echo "UC020b/UC116 reviewed AP decision: $pass PASS / 0 FAIL (pure; no database/bank)\n";
