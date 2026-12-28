<?php
declare(strict_types=1);
// Pure identity/contract checks: no PDO instance, business command or hosting access.
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Service\Cur010ProjectionScope as Scope;

function need(bool $ok,string $why):void {if (!$ok) throw new RuntimeException($why);}
$row=['ID'=>'42','IDPAG'=>'77','ANY'=>'2027','MES'=>1,'CURS'=>'LING','ESTAT'=>'1'];
$identity=Scope::identity($row);
need($identity===['id'=>42,'idpag'=>77,'edition'=>'2027:01:LING','state'=>'1'],'Exact parent identity');
need(Scope::identity(array_replace($row,['MES'=>'01']))===$identity,'Month canonical');
need(Roots::editionLock($identity['edition'])==='cur010:'.substr(hash('sha256','edition:2027:01:LING'),0,56),'Original lock namespace');
need(Scope::identity(array_replace($row,['ESTAT'=>'0']))['state']==='0','Historical state retained');
foreach (['ID'=>0,'IDPAG'=>'0','ANY'=>'1999','MES'=>13,'CURS'=>'../LING','ESTAT'=>null] as $key=>$bad) {
    try {Scope::identity(array_replace($row,[$key=>$bad]));throw new LogicException('Invalid identity admitted: '.$key);}
    catch (SifException $e) {need($e->getCode()===409,'Identity conflicts');}
}
$service=dirname(__DIR__).'/src/Service/';
$ingress=file_get_contents($service.'TransitionalProjectionIngress.php');
need(str_contains($ingress,'Cur010ProjectionScope::run(') && str_contains($ingress,'$editionCheckpoint();'),'Shared projector wired');
foreach (['CourseInstallmentFamilyWebProjection','TransitionalCourseTerms'] as $name) {
    $source=file_get_contents($service.$name.'.php');
    need(str_contains($source,'Cur010ProjectionScope::run(') && substr_count($source,'$editionCheckpoint();')>=2,$name.' checkpoints');
}
$scope=file_get_contents($service.'Cur010ProjectionScope.php');
need(str_contains($scope,'SELECT @@server_uuid') && str_contains($scope,'IS_USED_LOCK(?)')
    && str_contains($scope,'withProjectionEditions('),'Physical paired lock checks');
$fence=file_get_contents($service.'CourseCancellationIngressFence.php');
need(str_contains($fence,'$owned[$name]=false; // LOST reply') && str_contains($fence,'$canRelease()!==true'),'Uncertain lock cleanup guarded');
echo "PASS CUR010 canonical projection identities, historical state, original lock, and wiring\n";
