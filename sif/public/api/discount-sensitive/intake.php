<?php

declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\DiscountSectionIntranetAcl;
use Prisma\Sif\Service\SensitiveDiscountCaseIntakeAuthority;
use Prisma\Sif\Service\SensitiveDiscountPendingEnrollmentGuard;

// Internal signed SIF API. No public form, invoice, entitlement or payment.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'error'=>'METHOD_NOT_ALLOWED'],405);
    return;
}
try {
    // Load the private SIF runtime before reading DEV-only activation flags.
    // config/sif.php later uses require_once, so secrets are not reloaded.
    require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
    if (!(getenv('SIF_ENV')==='development' && getenv('SIF_UC020B_INTAKE_DEV_ENABLED')==='1')
        && !(\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT')
            && \Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT_INTAKE')
            && \Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER))) {
        throw SifException::unavailable('UC020b private intake not enabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,4097);
    if (!is_string($raw) || strlen($raw)>4096) {
        throw SifException::validation('UC020b pending-case request is too large.');
    }
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $db=ConnectionFactory::make($config);
    if (getenv('SIF_ENV')!=='development') {
        if (!\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT',$config)
            || !\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT_INTAKE',$config))
            throw SifException::unavailable('Documentary release disabled');
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db,'sif');
    }
    $api=$config['internal_api']??[];
    $identity=(new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string)($api['key_id']??''),(string)($api['secret']??''),
        (int)($api['max_clock_skew_seconds']??300)
    ))->authenticate($_SERVER,$raw,'POST','/api/discount-sensitive/intake.php');
    try { $p=json_decode($raw,true,16,JSON_THROW_ON_ERROR); }
    catch(\JsonException $e) { throw SifException::validation('Invalid UC020b JSON payload.'); }
    if (!is_array($p) || array_is_list($p)) {
        throw SifException::validation('UC020b request must be a JSON object.');
    }
    $keys=array_keys($p);sort($keys);
    if ($keys!==['action','discount_type','request_id','subject_party_key','uuid_operation']
        || ($p['action']??null)!=='request'
        || !is_string($p['uuid_operation'])
        || !is_string($p['subject_party_key'])
        || !is_string($p['discount_type'])
        || !is_string($p['request_id'])) {
        throw SifException::validation('Invalid UC020b intake shape.');
    }
    $intranetDiscountAuthorization = DiscountSectionIntranetAcl::authorize(
        $config, $identity, 'uc020b-intake', 'request'
    );
    $policy=require dirname(__DIR__,3).'/config/uc020b-intake.php';
    // Authenticate and validate the signed request BEFORE opening WEB.
    // The separate read-only legacy connection must still prove web_dev/InnoDB.
    $webReadDb=ConnectionFactory::makeLegacy($config);
    $result=(new SensitiveDiscountCaseIntakeAuthority(
        $policy, new SensitiveDiscountPendingEnrollmentGuard($webReadDb)
    ))->register(
        $db,(string)$identity['actor_id'],(array)$identity['roles'],
        $p['request_id'],$p['uuid_operation'],$p['subject_party_key'],$p['discount_type']
    );
    if (($result['status']??null)!=='PENDING'
        || ($result['payment_enabled']??null)!==false
        || ($result['commercial_applied']??null)!==false
        || !is_bool($result['idempotency_reused']??null)
        || !is_string($result['uuid_validation']??null)
        || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$result['uuid_validation'])!==1) {
        throw SifException::conflict('UC020b intake did not durably create pending case.');
    }
    JsonResponse::send(['ok'=>true,'result'=>[
        'uuid_validation'=>$result['uuid_validation'],
        'status'=>'PENDING',
        'idempotency_reused'=>$result['idempotency_reused'],
        'payment_enabled'=>false,
        'commercial_applied'=>false,
    ]]);
} catch(\Throwable $e) {
    // Do not disclose operation, subject, rule, grant, SQL or sensitive category.
    $status=(int)$e->getCode();
    $status=in_array($status,[401,403,409,422,503],true)?$status:503;
    JsonResponse::send(['ok'=>false,'error'=>'UC020B_INTAKE_REJECTED'],$status);
}
