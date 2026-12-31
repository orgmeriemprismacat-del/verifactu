<?php
declare(strict_types=1);
// Offline contracts only; no database, receipts or qualification generated.
require_once __DIR__.'/../src/Service/CourseCancellationSpecialistLease.php';
require_once __DIR__.'/../src/Service/IndividualSpecialistCancellationPreview.php';
require_once __DIR__.'/../src/Service/EnrollmentCancellationRouteAuthority.php';
require_once __DIR__.'/../src/Repository/EnrollmentFamilyHistoryEvidenceReader.php';
require_once __DIR__.'/../../intranet/app/SifInternalApiClient.php';
use Prisma\Sif\Service\CourseCancellationSpecialistLease as Lease;
use Prisma\Sif\Service\IndividualSpecialistCancellationPreview as Preview;
use Prisma\Sif\Service\EnrollmentCancellationRouteAuthority as Route;
use Prisma\Sif\Repository\EnrollmentFamilyHistoryEvidenceReader as Family;
$n=0;
function check(bool $valid):void {global $n; ++$n;if(!$valid)throw new RuntimeException('contract assertion '.$n);}
$request=str_repeat('a',32);
// Exercise both public entry points before any connection or money operation.
$session=new class extends PDO {public function __construct() {}};
$never=static function():never {throw new LogicException('Unexpected callback');};
foreach ([Lease::runIndividualPreview(...),Lease::runIndividualWrite(...)] as $entry) {
    foreach (['PACK','GRUP','USOC'] as $owner) {
        try {
            $entry($session,new $session(),['owner'=>$owner,'operation_id'=>$request],$never,$never);
            throw new LogicException('Accepted a mass cancellation as an individual one');
        } catch (DomainException $error) {
            check($error->getCode()===409 && $error->getMessage()==='Invalid individual specialist binding');
        }
    }
}
check(Preview::failure(new DomainException('CUR010_NATIVE_PAYMENT_REVIEW',409))===[409,'SPECIALIST_PENDING_PAY']);
check(Lease::matchesAdmissionMarker([null],null));
check(!Lease::matchesAdmissionMarker([$request],null));
check(!Lease::matchesAdmissionMarker([],null));
check(!Lease::matchesAdmissionMarker([null,null],null));
check(Lease::matchesAdmissionMarker([$request],$request));
check(!Lease::matchesAdmissionMarker([null],$request));
check(!Lease::matchesAdmissionMarker([str_repeat('b',32)],$request));
check(!Lease::matchesAdmissionMarker(['invalid'],'invalid'));
check(Route::matchesSpecialistPreview(['action'=>'specialist_preview','id_insc'=>12]));
foreach ([['action'=>'specialist_preview','id_insc'=>'12'],['action'=>'specialist_preview','id_insc'=>0],
    ['action'=>'specialist_preview','id_insc'=>12,'request_id'=>$request],['action'=>'execute','id_insc'=>12],
    ['action'=>'specialist_preview','id_insc'=>12,'cur010_context'=>[]]] as $bad) check(!Route::matchesSpecialistPreview($bad));
$web=['ANY'=>'2027','MES'=>'03','CURS'=>'GUST'];
check(Family::sameFrozenEdition(['ANY'=>2027,'MES'=>3,'CURS'=>'GUST'],$web));
check(!Family::sameFrozenEdition(['ANY'=>2027,'MES'=>4,'CURS'=>'GUST'],$web));
check(!Family::sameFrozenEdition(['ANY'=>2027,'MES'=>'003','CURS'=>'GUST'],$web));
check(!Family::sameFrozenEdition(['ANY'=>2027,'MES'=>3,'CURS'=>'OTHER'],$web));
check(!Family::sameFrozenEdition([],[]));
check(Preview::failure(new DomainException('CUR010 specialist edition admission pending'))===[409,'SPECIALIST_BUSY']);
check(Preview::failure(new RuntimeException('Missing approved payer and fund owner evidence for Redsys receipt',409))===[409,'SPECIALIST_RECEIPT_OWNER']);
check(Preview::failure(new RuntimeException('Specialist withdrawal preview unavailable',403))===[403,'SPECIALIST_GATE']);
check(Preview::failure(new RuntimeException('Individual preparation not authorized',403))===[403,'SPECIALIST_ACL']);
check(Preview::failure(new DomainException('FAC044_WRITER_COVERAGE_UNVERIFIED',503))===[503,'SPECIALIST_WRITER_COVERAGE']);
check(Preview::failure(new TypeError('internal diagnostic'))===[503,'SPECIALIST_UNAVAILABLE']);
putenv('SIF_ENV=development');
putenv('SIF_INTERNAL_API_KEY_ID=offline');putenv('SIF_INTERNAL_API_SECRET=offline');
putenv('SIF_ENROLLMENT_CANCELLATION_API_URL');putenv('SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH');
$client=SifInternalApiClient::forIndividualCancellation();
$guard=new ReflectionMethod($client,'assertScopedRequest');
$path='/api/enrollment-cancellations/manage.php';
$guard->invoke($client,'https://pay-dev.prisma.cat'.$path,$path,['action'=>'specialist_preview','id_insc'=>12,'individual_preparation'=>true]);
check($client->hasIndividualCancellationContext());
foreach ([['https://pay-dev.prisma.cat'.$path,['action'=>'specialist_preview','id_insc'=>12,'cur010_context'=>[]]],
    ['https://pay-pre.prisma.cat'.$path,['action'=>'specialist_preview','id_insc'=>12]],
    ['https://pay-dev.prisma.cat'.$path,['action'=>'unknown','id_insc'=>12]]] as [$url,$payload]) {
    try {$guard->invoke($client,$url,$path,$payload);check(false);}
    catch (RuntimeException $error){check($error->getCode()===403);}
}
echo "OK ".$n." individual specialist contract assertions (no DB)\n";
