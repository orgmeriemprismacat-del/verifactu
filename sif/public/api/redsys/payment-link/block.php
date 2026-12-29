<?php

declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentLinkSourceBlockService;
use Prisma\Sif\Service\PaymentLinkIntranetAcl;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if (!is_string($rawBody) || $rawBody === '') {
    JsonResponse::send(['ok' => false, 'error' => 'Missing request body'], 400);
    return;
}

$stage='CONFIG';
$authenticated=false;
try {
    // Same signed revocation/lookup boundary used by UC006 in DEV.
    $sifSharedDevOwner='UC006';
    $config = require dirname(__DIR__, 4) . '/config/sif.php';
    $stage='SIF_DB';
    $sifDb = ConnectionFactory::make($config);
    $internal = (array) ($config['internal_api'] ?? []);
    $stage='AUTH';
    $actor = (new InternalApiAuthenticator(
        $sifDb,
        new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) ($internal['payment_link_block_signed_path']
            ?? '/api/redsys/payment-link/block.php')
    );

    $authenticated=true;
    $stage='REQUEST';
    $roles = array_map('strtoupper', (array) ($actor['roles'] ?? []));
    $data = json_decode($rawBody, true);
    if (!is_array($data)||!in_array($data['action']??null,['preview_original_course_link','block_original_course_link'],true))
        throw SifException::validation('Unknown payment link action');
    $courseScoped=array_key_exists('cur010_context',$data);
    if (in_array('PAYMENT_CHANNEL',$roles,true)
        ||(!$courseScoped&&!in_array('INTRANET_PAYMENT_LINK_REVOCATION_GRANTED',$roles,true)))
        throw SifException::forbidden('Signed Intranet payment-link grant required');
    $sourceType = $data['source_type'] ?? null;
    $sourceId = $data['source_id'] ?? null;
    $idpag = $data['idpag'] ?? null;
    $reason = $data['reason_code'] ?? null;
    // The HMAC assertion proves that a trusted service made this request;
    // it does not by itself prove that this actor currently has the right.
    // Independently re-read the canonical Intranet ACL before any mutation.
    $stage='INTRA_DB';
    $intranetDb = ConnectionFactory::makeLegacyIntranet($config);
    $stage='WEB_DB';
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $stage='ACL';
    if ($courseScoped) {
        (new PaymentLinkIntranetAcl())->assertCourseStateAllowed($intranetDb,(string)$actor['actor_id']);
        if (!is_array($data['cur010_context'])||!is_string($sourceId)||!ctype_digit($sourceId)
            ||(string)(int)$sourceId!==$sourceId)
            throw SifException::forbidden('CUR010_CHILD_BINDING_UNVERIFIED');
        (new \Prisma\Sif\Service\Cur010HmacEconomics($sifDb,$legacyDb,(string)$actor['actor_id'],$roles))
            ->authorizeOrdinaryCommand($data['cur010_context'],[
                'action'=>$data['action']==='preview_original_course_link'?'link_preview':'link_block',
                'id_insc'=>(int)$sourceId,'idpag'=>$idpag,'reason_code'=>$reason,'source_type'=>$sourceType,
            ]);
    } else {
        (new PaymentLinkIntranetAcl())->assertAllowed($intranetDb,(string)$actor['actor_id']);
    }
    $service = new PaymentLinkSourceBlockService();
    $method = $data['action'] === 'preview_original_course_link' ? 'preview' : 'block';
    $stage=$method==='preview'?'PREVIEW':'BLOCK';
    $result = $service->{$method}(
        $sifDb,
        $legacyDb,
        [
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'idpag' => $idpag,
            'reason_code' => $reason,
            'actor_id' => (string) $actor['actor_id'],
        ]
    );

    JsonResponse::send($result);
} catch (\Throwable $error) {
    if ($courseScoped??false) {
        $code=(int)$error->getCode();$http=in_array($code,[401,403,409,422,503],true)?$code:503;
        $reason=in_array($error->getMessage(),['CUR010_CHILD_BINDING_UNVERIFIED','CUR010_LEASE_LOST'],true)
            ?$error->getMessage():'CUR010_UC006_PAY_LINK';
        $safe=\Prisma\Sif\Service\Cur010HmacEconomics::failureSource($error);
        error_log('CUR010_UC006_PAY_LINK_FAIL reason='.$reason.' http='.$http.' source='.$safe);
        JsonResponse::send(['ok'=>false,'error'=>$reason,'source'=>$safe],$http);
    } else {
        // Never expose SQL, actor/payment identity, credentials or exception messages
        // in diagnostics. The existing HTTP status and denial remain authoritative.
        $status=$error->getCode();
        $http=is_int($status)&&$status>=400&&$status<=599?$status:500;
        $diagnostic=match($error->getMessage()) {
            'Cross-channel fence not qualified; retry original operation'=>'FENCE_UNQUALIFIED',
            'Intranet payment-link authorization lookup failed',
            'Intranet database identity unreadable',
            'Intranet actor lookup failed',
            'Intranet payment-link ACL unavailable'=>'INTRA_ACL_UNAVAILABLE',
            default=>$stage.'_FAILED',
        };
        $reference=bin2hex(random_bytes(8));
        $source=basename($error->getFile()).':'.$error->getLine();
        error_log('SIF_UC006_PAY_LINK_FAIL ref='.$reference.' reason='.$diagnostic.' http='.$http.' source='.$source);
        if ($authenticated && ($data['action']??null)==='preview_original_course_link') {
            JsonResponse::send(['ok'=>false,'error'=>'PAY_LINK_PREVIEW_UNAVAILABLE',
                'diagnostic'=>$diagnostic,'reference'=>$reference],$http);
        } else {
            // Preserve the existing error contract for block/auth failures, adding
            // only a random correlation reference (no extra scope information).
            JsonResponse::send(['ok'=>false,'error'=>$error->getMessage(),'reference'=>$reference],$http);
        }
    }
}
