<?php
declare(strict_types=1);

require dirname(__DIR__,4).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\GiftRedemptionConfirmationRecoveryReader;

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        JsonResponse::send(['ok'=>false],405); return;
    }
    if (!preg_match('/^application\/json(?:;\s*charset=utf-8)?$/iD',trim((string)($_SERVER['CONTENT_TYPE']??'')))) {
        JsonResponse::send(['ok'=>false],415); return;
    }
    $raw=file_get_contents('php://input',false,null,0,4097);
    if (!is_string($raw)||strlen($raw)>4096) {
        JsonResponse::send(['ok'=>false],413); return;
    }
    $config=require dirname(__DIR__,4).'/config/sif.php';
    // Dedicated credentials: WEB redemption or other shared HMAC credentials
    // must not be able to assert that a secretary verified the recipient.
    $key=(string)getenv('SIF_UC018_RECOVERY_KEY_ID');
    $secret=(string)getenv('SIF_UC018_RECOVERY_SECRET');
    if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development'
        || getenv('SIF_UC018_CONFIRMATION_RECOVERY_ENABLED')!=='1'
        || $key==='' || strlen($secret)<32
        || $key===(string)($config['internal_api']['key_id']??'')
        || hash_equals((string)($config['internal_api']['secret']??''),$secret)) {
        throw SifException::unavailable('Confirmation recovery disabled');
    }
    $db=ConnectionFactory::make($config);
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),$key,$secret))
        ->authenticate($_SERVER,$raw,'POST','/api/gifts/redemption/confirmation-recovery.php');
    $allowed=array_filter(array_map('trim',explode(',',(string)getenv('SIF_UC018_CONFIRMATION_RECOVERY_ROLES'))));
    $role=null;
    foreach ($actor['roles'] as $candidate) {
        if (preg_match('/^[1-9][0-9]{0,9}$/D',$candidate)===1 && in_array($candidate,$allowed,true)) {
            $role=$candidate; break;
        }
    }
    if ($role===null || !in_array('INTRANET_GIFT_CONFIRMATION_RECOVERY_GRANTED',$actor['roles'],true)) {
        throw SifException::forbidden('Recovery not authorized');
    }
    try {$cmd=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}
    catch (\JsonException) {throw SifException::validation('Invalid recovery command');}
    if (!is_array($cmd)||array_is_list($cmd)) throw SifException::validation('Invalid recovery command');
    $keys=array_keys($cmd);sort($keys);
    $id=$cmd['enrollment_id']??null;
    $party=$cmd['verified_recipient_document_key']??null;
    $reference=$cmd['verification_ref_hash']??null;
    if ($keys!==['enrollment_id','verification_ref_hash','verified_recipient_document_key']
        || !is_int($id)||$id<1||$id>2147483647
        || !is_string($party)||!preg_match('/^person:id:[a-f0-9]{64}$/D',$party)
        || !is_string($reference)||!preg_match('/^[a-f0-9]{64}$/D',$reference)) {
        throw SifException::validation('Invalid recovery command');
    }
    $audit=new SifAuditEventRepository();
    $record=static function(string $result) use ($audit,$db,$actor,$role,$id,$reference): void {
        $audit->append($db,[
            'request_id'=>$actor['request_id'],'correlation_id'=>$actor['request_id'],
            'action'=>'GIFT_CONFIRMATION_RECOVERY','result'=>$result,
            'resource_type'=>'ENROLLMENT','resource_id'=>(string)$id,
            'source_environment'=>'DEVELOPMENT','source_channel'=>'INTERNAL_API',
            'actor_type'=>'INTERNAL_USER','actor_id'=>$actor['actor_id'],'actor_role'=>$role,
            'changeset'=>['verification_ref_hash'=>$reference,'outcome'=>$result],
        ]);
    };
    try {
        $evidence=(new GiftRedemptionConfirmationRecoveryReader())->findConfirmed($db,ConnectionFactory::makeLegacy($config),$id,$party);
        if ($evidence===null) {
            $record('DENIED');
            JsonResponse::send(['ok'=>false,'status'=>'RECOVERY_UNAVAILABLE'],409); return;
        }
        // Reuse the canonical private PAY release token implementation, not a new token type.
        require_once dirname(__DIR__,4).'/private/checkout-release/inc/GiftRedemptionConfirmationToken.php';
        \GiftRedemptionConfirmationToken::assertConfigured();
        $token=\GiftRedemptionConfirmationToken::issue($id);
    } catch (\Throwable $e) {
        $record('FAILED');
        throw SifException::unavailable('Confirmation recovery unavailable');
    }
    // No capability is returned unless audit persistence succeeds.
    $record('SUCCEEDED');
    JsonResponse::send(['ok'=>true,'enrollment_id'=>$id,'status'=>'CONFIRMED',
        'url'=>'https://pay-dev.prisma.cat/bescanvia/confirmacio/#'.rawurlencode($token)]);
} catch (\Throwable $e) {
    $status=$e instanceof SifException?(int)$e->getCode():503;
    if (!in_array($status,[401,403,409,422,503],true)) $status=503;
    JsonResponse::send(['ok'=>false,'status'=>'RECOVERY_UNAVAILABLE'],$status);
}
