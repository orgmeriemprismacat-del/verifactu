<?php

declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Http\Uc020bProjectionFailureDiagnostic;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\DiscountSectionIntranetAcl;
use Prisma\Sif\Service\SensitiveDiscountProjectionServiceFactory;
use Prisma\Sif\Service\SensitiveDiscountProjectionWebConnection;

// UC-020b internal signed PAY endpoint only. NO browser route or public token.
// Production/test/default configuration returns 503 before loading services.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'error'=>'METHOD_NOT_ALLOWED','payment_enabled'=>false],405);
    return;
}
$uc020bProjectionPhase = 'RUNTIME';
$uc020bProjectionAction = null;
try {
    // Load the private SIF runtime before reading DEV-only activation flags.
    // config/sif.php later uses require_once, so secrets are not reloaded.
    require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
    if (!(getenv('SIF_ENV')==='development' && getenv('SIF_UC020B_PROJECTION_DEV_ENABLED')==='1')
        && !(\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT')
            && \Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT_PROJECTION')
            && \Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER))) {
        throw SifException::unavailable('UC020b signed projection disabled.');
    }
    $uc020bProjectionPhase = 'CONTENT_TYPE';
    if (strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]))
        !== 'application/json') {
        throw SifException::validation('UC020b request must be JSON.');
    }
    $uc020bProjectionPhase = 'INPUT';
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || $raw === '' || strlen($raw) > 4096) {
        throw SifException::validation('UC020b signed body too large or empty.');
    }

    $uc020bProjectionPhase = 'SIF_CONFIG';
    $config = require dirname(__DIR__,3).'/config/sif.php';
    $uc020bProjectionPhase = 'SIF_DATABASE';
    $sif = ConnectionFactory::make($config);
    if (getenv('SIF_ENV')!=='development') {
        if (!\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT',$config)
            || !\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT_PROJECTION',$config))
            throw SifException::unavailable('Documentary release disabled');
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($sif,'sif');
    }
    $auth = $config['internal_api'] ?? [];
    $uc020bProjectionPhase = 'HMAC_AUTH';
    $identity = (new InternalApiAuthenticator(
        $sif, new InternalApiRequestRepository(),
        (string)($auth['key_id'] ?? ''),
        (string)($auth['secret'] ?? ''),
        (int)($auth['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER, $raw, 'POST', '/api/discount-sensitive/projection.php'
    );
    $uc020bProjectionPhase = 'SIGNED_PAYLOAD';
    try {
        $body = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw SifException::validation('UC020b invalid signed JSON.');
    }
    if (!is_array($body) || array_is_list($body)) {
        throw SifException::validation('UC020b signed request is not an object.');
    }
    if (!is_string($body['action'] ?? null)) {
        throw SifException::validation('UC020b signed action is invalid.');
    }
    $uc020bProjectionAction = $body['action'];
    $uc020bProjectionPhase = 'INTRA_APARTATS';
    $intranetDiscountAuthorization = DiscountSectionIntranetAcl::authorize(
        $config, $identity, 'uc020b-projection', $body['action']
    );
    $uc020bProjectionPhase = 'PROJECTION_POLICY';
    $policy = require dirname(__DIR__,3).'/config/uc020b-projection.php';

    // Isolated WEB-DEV account. The actual DATABASE() and autocommit are
    // verified before a quote is read or a transactional CAS is considered.
    $uc020bProjectionPhase = 'WEB_WRITER';
    $web = SensitiveDiscountProjectionWebConnection::open($policy['web_writer']);
    $uc020bProjectionPhase = 'SERVICE_FACTORY';
    $application = SensitiveDiscountProjectionServiceFactory::make(
        $sif, $web, $identity, $body, $policy, $intranetDiscountAuthorization
    );
    $uc020bProjectionPhase = 'APPLICATION';
    $result = $application->handle($sif, $web, $identity, $body);
    if (($result['payment_enabled'] ?? null) !== false) {
        throw SifException::conflict('UC020b projection cannot enable payment.');
    }
    $uc020bProjectionPhase = 'RESPONSE';
    JsonResponse::send(['ok'=>true,'result'=>$result],200);
} catch (Throwable $error) {
    // Never reflect signed actor, evidence type/cause, WEB student data, quote,
    // proof, grant, SQL, HMAC secret, filename or storage reference.
    $status = (int)$error->getCode();
    $status = in_array($status,[401,403,405,409,422,503],true) ? $status : 503;
    if (strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) === (getenv('SIF_ENV') === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay-dev.prisma.cat')) {
        Uc020bProjectionFailureDiagnostic::report(
            $uc020bProjectionPhase, $uc020bProjectionAction, $error, $status
        );
    }
    JsonResponse::send([
        'ok'=>false,'error'=>'UC020B_PROJECTION_REJECTED',
        'payment_enabled'=>false,
    ],$status);
}
