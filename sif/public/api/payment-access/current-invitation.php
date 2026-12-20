<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\CurrentCoursePayerInvitationReader;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalStudentEconomicScopeResolver;
use Prisma\Sif\Service\PaymentAccessOtpService;

require dirname(__DIR__,3).'/src/autoload.php';
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
    JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'],405);
    return;
}
try {
    PaymentAccessOtpService::assertEnabled();
    $config=require dirname(__DIR__,3).'/config/sif.php';
    if (($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development') {
        throw SifException::forbidden('Invitation consultation is DEV only');
    }
    $raw=file_get_contents('php://input');
    if (!is_string($raw)||strlen($raw)<2||strlen($raw)>4096) {
        throw SifException::validation('Invalid invitation command');
    }
    $db=ConnectionFactory::make($config);
    $internal=(array)($config['internal_api']??[]);
    $actor=(new InternalApiAuthenticator(
        $db,new InternalApiRequestRepository(),(string)($internal['key_id']??''),
        (string)($internal['secret']??''),(int)($internal['max_clock_skew_seconds']??300)
    ))->authenticate($_SERVER,$raw,'POST','/api/payment-access/current-invitation.php');
    $roles=array_map('strtoupper',(array)($actor['roles']??[]));
    if (!in_array('INTRANET_PAYMENT_LINK_REVOCATION_GRANTED',$roles,true)
        ||in_array('PAYMENT_CHANNEL',$roles,true)) {
        throw SifException::forbidden('Secretary finance write permission required');
    }
    $scope=$config['student_economics']??[];
    (new InternalStudentEconomicScopeResolver(
        (array)($scope['full_read_roles']??[]),(array)($scope['minimal_read_roles']??[])
    ))->resolveFull($actor);
    $command=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if (!is_array($command)) throw SifException::validation('Invalid invitation command');
    $result=CurrentCoursePayerInvitationReader::read($db,ConnectionFactory::makeLegacy($config),$command);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (JsonException $error) {
    JsonResponse::send(['ok'=>false,'error'=>'Invalid JSON'],422);
} catch (SifException $error) {
    JsonResponse::fromThrowable($error);
} catch (Throwable $error) {
    JsonResponse::send(['ok'=>false,'error'=>'Invitation consultation unavailable'],503);
}
