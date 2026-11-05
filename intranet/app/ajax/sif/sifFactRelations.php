<?php
declare(strict_types=1);
$root=dirname((dirname(__DIR__, 3) . '/ajax/sif'),2);
require_once $root.'/SifFactRelationAccess.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$user=null;$intranet=null;
try {
    if (!SifFactRelationAccess::enabled()) throw new RuntimeException('UC044_DISABLED',503);
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') throw new RuntimeException('UC044_POST_REQUIRED',405);
    require_once $root.'/LegacyInvoiceReadContext.php';
    require_once $root.'/LegacyInvoiceMutationAuthorization.php';
    require_once $root.'/SifAuthenticatedActor.php';
    require_once $root.'/SifInternalIncidentClient.php';
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    [$user,$intranet]=LegacyInvoiceReadContext::open();
    SifFactRelationAccess::assertCsrf($_SERVER);
    if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE']??'')),'application/json')) {
        throw new RuntimeException('UC044_JSON_REQUIRED',415);
    }
    $raw=file_get_contents('php://input',false,null,0,16385);
    if (!is_string($raw) || strlen($raw)>16384) throw new RuntimeException('UC044_BODY_INVALID',422);
    try { $payload=json_decode($raw,true,32,JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw new RuntimeException('UC044_BODY_INVALID',422); }
    if (!is_array($payload) || array_is_list($payload)
        || !in_array($payload['action']??null,['view','preview','confirm','history'],true)) {
        throw new RuntimeException('UC044_ACTION_INVALID',422);
    }
    $actor=SifFactRelationAccess::resolve($user,$intranet,$payload['action']==='confirm');
    $response=SifFactRelationAccess::client()->request($actor['actor_id'],$actor['roles'],$payload);
    $status=(int)($response['_http_status']??0);unset($response['_http_status']);
    if ($status<200 || $status>=500 || $status===401) throw new RuntimeException('UC044_RESULT_UNCERTAIN',502);
    http_response_code($status);
    echo json_encode($response,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
} catch(Throwable $error) {
    $code=$error->getCode();$status=is_int($code)&&$code>=400&&$code<=599?$code:503;
    http_response_code($status);
    echo json_encode(['ok'=>false,'reason_code'=>'UC044_REQUEST_UNAVAILABLE',
        'retry_same_command'=>$status>=500],JSON_THROW_ON_ERROR);
} finally {
    if (class_exists('LegacyInvoiceReadContext',false)) LegacyInvoiceReadContext::persist($user,$intranet);
}
