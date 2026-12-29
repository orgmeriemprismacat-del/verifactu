<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once __DIR__.'/../app/IntranetEnrollmentKindReader.php';
require_once __DIR__.'/../../sif/src/Repository/EnrollmentFamilyHistoryEvidenceReader.php';
require_once __DIR__.'/../../sif/src/Service/StudentWalletSummary.php';
require_once __DIR__.'/../app/IntranetEnrollmentWalletReader.php';
use Prisma\Sif\Repository\EnrollmentFamilyHistoryEvidenceReader as PayFamily;
use Prisma\Sif\Service\StudentWalletSummary as Wallet;
function check(bool $ok,string $why):void {if(!$ok) throw new RuntimeException($why);}
function denied(callable $fn):void {try {$fn();} catch (RuntimeException|DomainException $e){return;} throw new RuntimeException('Unexpected acceptance');}
$c=['NOM'=>'Example','COGNOMS'=>'Fixture','DNI'=>'TEST','CORREU'=>'example@example.invalid'];
foreach ([IntranetEnrollmentKindReader::class,PayFamily::class] as $reader) {
    check($reader::uniqueResponsible([$c,$c])===$c,'byte-identical duplicates');
    denied(fn()=>$reader::uniqueResponsible([]));
    denied(fn()=>$reader::uniqueResponsible([$c,array_replace($c,['CORREU'=>'different@example.invalid'])]));
    denied(fn()=>$reader::uniqueResponsible(array_fill(0,501,$c)));
}
foreach ([
    'FAC044 shared owner file missing'=>'OWNER_NOT_PROVISIONED',
    'FAC044 shared owner permissions unsafe'=>'OWNER_PERMISSIONS_UNSAFE',
    'FAC044 shared fence contract missing'=>'OWNER_CONTRACT_INVALID',
] as $message=>$reason) {
    check(Wallet::ownerConfigurationReview(new RuntimeException($message))===$reason,'explicit owner blocker');
    $reply=Wallet::review(17,$reason);
    $projected=IntranetEnrollmentWalletReader::project($reply,17);
    check($projected['reason']===$reason && $projected['metrics']['available']===null,'INTRA preserves the review reason without numeric availability');
    check($reply['reason']===$reason && $reply['status']==='REVIEW' && count($reply['metrics'])===6 && count(array_filter($reply['metrics'],static fn($x)=>$x!==null))===0,'no monetary assertion');
}
check(Wallet::ownerConfigurationReview(new RuntimeException('FAC044 cleanup uncertain; review original return'))===null,'cleanup failure not converted');
check(Wallet::ownerConfigurationReview(new PDOException('FAC044 shared owner file missing'))===null,'database failure not converted');
echo "OK exact responsible deduplication and fail-closed wallet readiness\n";
