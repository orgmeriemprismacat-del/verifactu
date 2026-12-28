<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\{InternalApiRequestRepository, EnrollmentPaymentFlowLockRepository, LegacyCourseSnapshotRepository};
use Prisma\Sif\Service\{InternalApiAuthenticator, InternalStudentEconomicScopeResolver, TransitionalCourseTerms,
    CourseTermsTicket, LockedCourseTermsAuthority};

require dirname(__DIR__,3).'/src/autoload.php';
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || getenv('SIF_ENV')!=='development'
    || getenv('SIF_COURSE_TERMS_DEV')!=='1') {
    JsonResponse::send(['ok'=>false],404);
    return;
}
try {
    $sifSharedDevOwner='COURSE_TERMS'; // Server-selected DEV owner; no request or flag value.
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $raw=file_get_contents('php://input',false,null,0,16385);
    if (!$raw || strlen($raw)>16384 || ($config['env']??null)!=='development') {
        JsonResponse::send(['ok'=>false],400);
        return;
    }
    $db=ConnectionFactory::make($config);
    $api=$config['internal_api'];
    $auth=new InternalApiAuthenticator($db,new InternalApiRequestRepository(),$api['key_id'],$api['secret'],
        (int)($api['max_clock_skew_seconds']??300));
    $actor=$auth->authenticate($_SERVER,$raw,'POST','/api/students/course-terms.php');
    $scope=$config['student_economics'];
    $resolved=(new InternalStudentEconomicScopeResolver((array)$scope['full_read_roles'],
        (array)$scope['minimal_read_roles']))->resolve($actor);
    $terms=require dirname(__DIR__,3).'/config/course-terms.php';
    if (($resolved['student_economic_scope']['projection']??null)!=='FULL'
        || !array_intersect($actor['roles'],$terms['write_roles']??[])) {
        JsonResponse::send(['ok'=>false],403);
        return;
    }
    $input=json_decode($raw,true,10,JSON_THROW_ON_ERROR);
    if (!is_array($input) || count($input)!==4 || !array_key_exists('ticket',$input)
        || !is_int($input['id']??null) || !is_string($input['dni']??null)
        || !is_array($input['command']??null) || ($input['ticket']!==null && !is_string($input['ticket']))) {
        throw new InvalidArgumentException();
    }
    $authority=new LockedCourseTermsAuthority($terms['funds'],$terms['pay']);
    $service=new TransitionalCourseTerms(new LegacyCourseSnapshotRepository(),new EnrollmentPaymentFlowLockRepository(),
        $authority,new CourseTermsTicket((string)getenv('SIF_COURSE_TERMS_PREVIEW_SECRET')));
    $result=$service->apply($db,\Prisma\Sif\Service\CourseTermsStorage::open($config),$actor['actor_id'],
        $input['id'],$input['dni'],$input['command'],$input['ticket']);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (DomainException $e) {
    JsonResponse::send(['ok'=>false],409);
} catch (InvalidArgumentException|JsonException $e) {
    JsonResponse::send(['ok'=>false],422);
} catch (Prisma\Sif\Exception\SifException $e) {
    JsonResponse::fromThrowable($e);
} catch (Throwable $e) {
    error_log('COURSE_TERMS_UNAVAILABLE '.get_class($e));
    JsonResponse::send(['ok'=>false],503);
}
