<?php
declare(strict_types=1);
// Pure scope contract, no database, issuance, banking or economic mutation.
require_once __DIR__.'/../src/Service/EnrollmentCancellationReservation.php';
use Prisma\Sif\Service\EnrollmentCancellationReservation as Scope;
function check(bool $actual,bool $expected,string $label):void {
    if($actual!==$expected)throw new RuntimeException($label);
}
$line=static fn(string $type,string $id):array=>['SOURCE_TYPE'=>$type,'SOURCE_ID'=>$id];
$direct=$line('INSCRIPCIO','125458');
$linked=$line('RECTIFICATIVA','2956');
check(Scope::exclusiveLineShape([$direct],125458),true,'exact enrollment');
check(Scope::exclusiveLineShape([$direct,$direct],125458),true,'multiple exclusive enrollment lines');
check(Scope::exclusiveLineShape([$linked],125458,'2956'),true,'canonical exact original link');
check(Scope::exclusiveLineShape([$linked],125458),false,'linked original is never a direct enrollment');
check(Scope::exclusiveLineShape([$direct],125458,'2956'),false,'direct line cannot impersonate canonical link');
check(Scope::exclusiveLineShape([$linked],125458,'2957'),false,'different original');
check(Scope::exclusiveLineShape([$direct,$linked],125458,'2956'),false,'mixed scope');
check(Scope::exclusiveLineShape([$linked,$linked],125458,'2956'),false,'multiple linked lines');
check(Scope::exclusiveLineShape([],125458,'2956'),false,'empty');
check(Scope::exclusiveLineShape([$direct],125459),false,'different enrollment');
check(Scope::exclusiveLineShape([$line('RECTIFICATIVA','0')],125458,'0'),false,'invalid root id');
check(Scope::exclusiveLineShape([$linked],0,'2956'),false,'invalid enrollment');
$reservation=file_get_contents(__DIR__.'/../src/Service/EnrollmentCancellationReservation.php');
$execution=file_get_contents(__DIR__.'/../src/Service/EnrollmentCancellationExecutionService.php');
foreach(['MODE_RECTIFICACIO','DIFERENCIES','FOR UPDATE','payment_allocation','inTransaction()'] as $required)
    if(!str_contains($reservation,$required))throw new RuntimeException('missing locked scope guard');
foreach(['findRectificationExecutionByDecisionEvent','Cancellation rectification execution evidence differs','CancellationRectificationEvidenceGuard'] as $required)
    if(!str_contains($execution,$required))throw new RuntimeException('missing decision guard');
echo "PASS FAC044 exact linked rectification scope, negative cases and evidence guards (no DB)\n";
