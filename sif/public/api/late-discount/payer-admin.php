<?php

declare(strict_types=1);

require dirname(__DIR__,3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountFiscalRuntime;
use Prisma\Sif\Service\LateDiscountPayerContext;
use Prisma\Sif\Service\LateDiscountPayerMandateAdministration;
use Prisma\Sif\Service\LateDiscountPayerRuntime;
use Prisma\Sif\Service\LateDiscountPostFiscalReconciliation;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],405);
    return;
}
try {
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_PAYER_ADMIN_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('UC090 payer mandate service disabled.');
    }
    $raw = file_get_contents('php://input',false,null,0,3000001);
    if (!is_string($raw) || strlen($raw)>3000000) {
        throw SifException::validation('UC090 payer mandate body is too large.');
    }
    $config = require dirname(__DIR__,3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $portalKey = (string)(getenv('SIF_UC090_PORTAL_KEY_ID') ?: '');
    $portalSecret = (string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET') ?: '');
    if ($portalKey === (string)($internal['key_id'] ?? '')
        || ($portalSecret !== '' && $portalSecret === (string)($internal['secret'] ?? ''))) {
        throw SifException::unavailable('UC090 staff and payer keys must be isolated.');
    }
    if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
        || $db->query('SELECT DATABASE()')->fetchColumn() !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')) {
        throw SifException::unavailable('UC090 payer administration requires strict SIF DEV.');
    }
    $actor = (new InternalApiAuthenticator(
        $db,new InternalApiRequestRepository(),
        (string)($internal['key_id'] ?? ''),
        (string)($internal['secret'] ?? ''),300
    ))->authenticate($_SERVER,$raw,'POST','/api/late-discount/payer-admin.php');
    $payload = json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if (!is_array($payload) || array_is_list($payload)
        || !in_array($payload['action'] ?? null,['authorize','revoke','status'],true)
        || !is_string($payload['case_id'] ?? null)
        || !is_string($payload['mandate_id'] ?? null)) {
        throw SifException::validation('UC090 payer mandate action invalid.');
    }
    $fields = ['action','case_id','mandate_id'];
    if ($payload['action'] === 'authorize') {
        $fields = array_merge($fields, [
            'identity_binding_id','verified_contact_email',
            'review_statement','ttl_seconds','evidence_base64',
        ]);
    }
    $keys = array_keys($payload);
    sort($keys,SORT_STRING);sort($fields,SORT_STRING);
    if ($keys !== $fields) {
        throw SifException::validation('UC090 unexpected mandate field.');
    }
    $roles = static fn(string $name):array=>array_values(array_filter(
        array_map('trim',explode(',',(string)(getenv($name) ?: '')))
    ));
    $private = require dirname(__DIR__,3) . '/config/discount-evidence.php';
    $service = new LateDiscountPayerMandateAdministration(
        $db,LateDiscountPayerRuntime::storage(),
        $roles('SIF_UC090_PAYER_ADMIN_ROLES'),
        $roles('SIF_UC090_APPROVAL_ROLES'),
        (string)($private['private_root'] ?? '')
    );
    if ($payload['action'] === 'revoke') {
        $result = $service->revoke($actor,$payload['case_id'],$payload['mandate_id']);
    } elseif ($payload['action'] === 'status') {
        $result = $service->status($actor,$payload['case_id'],$payload['mandate_id']);
    } else {
        $context = (new LateDiscountPayerContext())->locate($db,$payload['case_id']);
        $fiscal = LateDiscountFiscalRuntime::historical(
            $db,$config,$actor,$roles('SIF_UC090_APPROVAL_ROLES'),
            LateDiscountPayerContext::command($context)
        );
        $result = $service->authorize(
            $actor,$payload,new LateDiscountPostFiscalReconciliation($db,$fiscal)
        );
    }
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (SifException $e) {
    $code = (int)$e->getCode();
    JsonResponse::send(['ok'=>false,'status'=>'PAYER_MANDATE_UNAVAILABLE'],
        in_array($code,[401,403,409,422,503],true)?$code:503);
} catch (InvalidArgumentException|JsonException) {
    JsonResponse::send(['ok'=>false,'status'=>'PAYER_MANDATE_INPUT_INVALID'],422);
} catch (DomainException) {
    JsonResponse::send(['ok'=>false,'status'=>'PAYER_MANDATE_REVIEW_REQUIRED'],409);
} catch (Throwable) {
    JsonResponse::send(['ok'=>false,'status'=>'PAYER_MANDATE_ACK_UNKNOWN_RETRY_SAME_ID'],503);
}
