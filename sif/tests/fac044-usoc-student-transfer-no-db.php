<?php
declare(strict_types=1);

use Prisma\Sif\Service\Fac044UsocStudentTransfer as First;
use Prisma\Sif\Service\StudentWalletFiscalProducer as Producer;
require dirname(__DIR__).'/src/autoload.php';

function checkFirst(bool $ok):void{if(!$ok)throw new RuntimeException('Unexpected first USOC transfer result');}
function rejectFirst(callable $f):void{try{$f();}catch(DomainException|InvalidArgumentException){return;}throw new RuntimeException('Expected REVIEW');}
function uuidFirst(int $n):string{return sprintf('11111111-1111-4111-8111-%012d',$n);}
$request=uuidFirst(1);$lot=uuidFirst(2);$source=uuidFirst(3);$slot=uuidFirst(4);
$key=First::key($request,$slot);
checkFirst(First::isKey($key)&&strlen($key)<=100&&$key!==First::key($request,uuidFirst(5)));
rejectFirst(fn()=>First::assertIssue(['idempotency_key'=>$key,'correlation_id'=>'FAC044|FISCAL|'.$request]));
$line=['concept'=>'Curs','source_type'=>'INSCRIPCIO','source_id'=>43,'total'=>'10.00'];
$totals=['total'=>'10.00','iva_regim'=>'EXEMPT','exemption_reason'=>'E1'];
$rel=['source_type'=>'INSCRIPCIO','source_id'=>43,'idpag'=>22,'relation_type'=>'ORIGIN','visible_alumne'=>1];
$q=['id'=>43,'idpag'=>22,'student_cents'=>1000,'entity_cents'=>7500,
 'holder_sha256'=>hash('sha256','TEST'),'line'=>$line,'totals'=>$totals,'relation'=>$rel];
$payload=['series'=>'A','type'=>'F1','source_channel'=>'INTRANET','billing'=>['nif'=>'TEST'],
 'totals'=>$totals,'lines'=>[$line],'relations'=>[$rel]];
$a=['schema'=>Producer::APPROVAL,'fiscal_resolved'=>false,'origin'=>42,'destination'=>43,
 'parts'=>[$lot=>1000],'destinations'=>[$lot=>$slot],
 'fiscal_issue_plan'=>['schema'=>'FAC044_FREE_FISCAL_ISSUE_PLAN_V1','corrections'=>[$source=>[
 'case_uuid'=>uuidFirst(6),'proposal_fingerprint'=>str_repeat('a',64),'confirmed'=>true]],
 'replacements'=>[$slot=>$payload]]];
$scope=['baseline'=>[43=>['idpag'=>22,'before_cents'=>0,'shared_family'=>['owner'=>'USOC']]],
 'terms'=>['first_usoc_student'=>$q],'attributions'=>[$lot=>['root_movement_uuid'=>$lot,'root_enrollment_id'=>42,'current_invoice_uuid'=>$source]]];
First::assertPartition($a,$scope);
rejectFirst(fn()=>First::assertPartition(array_replace($a,['parts'=>[$lot=>999]]),$scope));
rejectFirst(fn()=>First::assertPartition($a+['batch_sha256'=>str_repeat('b',64)],$scope));
rejectFirst(fn()=>First::assertPartition($a,array_replace_recursive($scope,['baseline'=>[43=>['before_cents'=>100]]])));
rejectFirst(fn()=>First::assertPartition($a,array_replace_recursive($scope,['attributions'=>[$lot=>['root_movement_uuid'=>uuidFirst(7)]]])));
rejectFirst(fn()=>First::assertPartition($a,array_replace_recursive($scope,['attributions'=>[$lot=>['incoming_transfer_uuid'=>$lot]]])));
rejectFirst(fn()=>First::assertPayload(array_replace_recursive($payload,['billing'=>['nif'=>'OTHER']]),$q));
rejectFirst(fn()=>First::assertPayload(array_replace_recursive($payload,['relations'=>[['visible_alumne'=>0]]]),$q));
rejectFirst(fn()=>First::assertPayload(array_replace_recursive($payload,['totals'=>['total'=>'85.00']]),$q));
rejectFirst(fn()=>First::assertPayload(array_replace_recursive($payload,['lines'=>[['discount_amount'=>'1.00']]]),$q));
echo "FAC044 first USOC student transfer: pure contract OK\n";
