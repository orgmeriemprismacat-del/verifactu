<?php
declare(strict_types=1);

/** Session/READ/CSRF -> signed, grant-bound SIF qualification delivery. */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
try {
    require_once dirname(__DIR__,3).'/app/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    require_once dirname(__DIR__,3).'/app/NoviceSecretaryRuntimeGate.php';
    if (!NoviceSecretaryRuntimeGate::fromEnvironment()) throw new RuntimeException('Unavailable',503);
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST');throw new RuntimeException('Method not allowed',405);
    }
    require dirname(__DIR__,3).'/app/inc/comprovarSessio.php';
    require_once dirname(__DIR__,3).'/app/IntranetDiscountSectionAccess.php';
    require_once dirname(__DIR__,3).'/app/LegacyInvoiceMutationAuthorization.php';
    require_once dirname(__DIR__,3).'/app/SifInternalNovicePromotionClient.php';
    [$actor,$roles]=IntranetDiscountSectionAccess::actor((bool)($configOk??false),'READ');
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $csrf=$_SESSION['csrf_validar_docent_novell']??null;$received=$_POST['csrfToken']??null;
    if (!is_string($csrf) || !is_string($received) || preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1
        || !hash_equals($csrf,$received)) throw new RuntimeException('Forbidden',403);
    $raw=$_POST['idInsc']??null;
    if ((!is_string($raw)&&!is_int($raw)) || preg_match('/^[1-9][0-9]{0,9}$/D',(string)$raw)!==1
        || (float)$raw>2147483647) throw new RuntimeException('Invalid enrollment',422);
    $id=(int)$raw;
    $reply=(new SifInternalNovicePromotionClient())->reviewEvidence($actor,$roles,$id);
    if (($reply['_http_status']??null)!==200 || ($reply['ok']??null)!==true) {
        $status=(int)($reply['_http_status']??503);
        throw new RuntimeException('Private qualification unavailable',in_array($status,[401,403,409,422],true)?$status:503);
    }
    $proof=$reply['evidence']??null;$types=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];
    $bytes=is_array($proof)&&is_string($proof['content_base64']??null)?base64_decode($proof['content_base64'],true):false;
    if (!is_array($proof) || ($proof['id_insc']??null)!==$id
        || !is_string($bytes) || strlen($bytes)<1 || strlen($bytes)>5242880
        || !is_int($proof['size_bytes']??null) || strlen($bytes)!==$proof['size_bytes']
        || !is_string($proof['mime_type']??null) || !isset($types[$proof['mime_type']])
        || !is_string($proof['content_hash']??null) || preg_match('/^[a-f0-9]{64}$/D',$proof['content_hash'])!==1
        || !hash_equals($proof['content_hash'],hash('sha256',$bytes))) {
        throw new RuntimeException('Private qualification binding changed',409);
    }
    header('Content-Type: '.$proof['mime_type']);
    header('Content-Disposition: attachment; filename="titulacio.'.$types[$proof['mime_type']].'"');
    header('Content-Length: '.strlen($bytes));
    header('X-UC111-Content-SHA256: '.$proof['content_hash']);
    http_response_code(200);echo $bytes;
} catch (Throwable $error) {
    $code=(int)$error->getCode();http_response_code(in_array($code,[401,403,405,409,422,503],true)?$code:503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>false,'code'=>'NOVICE_QUALIFICATION_UNAVAILABLE']);
}
