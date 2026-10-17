<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

require dirname(__DIR__) . '/UC116SecretaryAccess.php';

try {
    UC116SecretaryAccess::assertEnabled();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    }
    UC116SecretaryAccess::assertSameOrigin();
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 4096) {
        throw new RuntimeException('UC116_FORM_TOO_LARGE', 422);
    }
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    [$actor, $roles] = UC116SecretaryAccess::actor((bool) ($configOk ?? false));
    UC116SecretaryAccess::assertCsrf($_POST['csrfToken'] ?? null);
    require dirname(__DIR__) . '/Uc116CaseLookupClient.php';
    require dirname(__DIR__) . '/SifInternalDiscountEvidenceClient.php';
    $index = Uc116CaseLookupClient::fromEnvironment();
    $environment=(string) getenv('SIF_ENV');
    $secret=(string)(getenv('SIF_UC116_INTR_SECRET')?:'');
    $keyId=(string)(getenv('SIF_UC116_INTR_KEY_ID')?:'');
    $hosts=['development'=>'pay-dev.prisma.cat','preproduction'=>'pay-pre.prisma.cat'];
    if (!isset($hosts[$environment])) throw new RuntimeException('UC116_PAY_ENV_UNAVAILABLE', 503);
    $document = new SifInternalDiscountEvidenceClient(
        'https://'.$hosts[$environment].'/api/discount-evidence/manage.php',
        $keyId,$secret,$environment
    );
    $action = $_POST['action'] ?? null;
    if ($action === 'list') {
        $raw=$_POST['after_id']??'0';
        if (!is_string($raw) || !preg_match('/^(0|[1-9][0-9]{0,10})$/D',$raw)) {
            throw new RuntimeException('UC116_CURSOR_INVALID',422);
        }
        $result=$index->call($actor,$roles,['action'=>'list','after_id'=>(int)$raw]);
        $queue=$result['cases']??null;
        if (!is_array($queue) || count($queue)>25
            || !is_bool($result['has_more']??null)
            || !is_int($result['next_after_id']??null)) {
            throw new RuntimeException('UC116_QUEUE_RESPONSE_INVALID',503);
        }
        $public=[];
        foreach($queue as $entry){
            if (!is_int($entry['id_insc']??null) || $entry['id_insc']<1
                || ($entry['status']??null)!=='PENDING') {
                throw new RuntimeException('UC116_QUEUE_ENTRY_INVALID',503);
            }
            $public[]=['id_insc'=>$entry['id_insc'],'status'=>'PENDING'];
        }
        echo json_encode(['ok'=>true,'queue'=>['cases'=>$public,
            'has_more'=>$result['has_more'],'next_after_id'=>$result['next_after_id']]],
            JSON_THROW_ON_ERROR);
        return;
    }
    $id=UC116SecretaryAccess::id($_POST['id_insc']??null);
    $case=$index->call($actor,$roles,['action'=>'lookup','id_insc'=>$id]);
    $uuid=$case['uuid_validation']??null;
    if (!is_string($uuid) || !preg_match('/^[a-f0-9-]{36}$/D',$uuid)
        || ($case['id_insc']??null)!==$id
        || !in_array($case['status']??null,['PENDING','APPROVED','REJECTED'],true)) {
        throw new RuntimeException('UC116_CASE_IDENTITY_UNCONFIRMED',409);
    }
    if ($action === 'state') {
        echo json_encode(['ok'=>true,'status'=>$case['status'],'id_insc'=>$id],JSON_THROW_ON_ERROR);
        return;
    }
    if ($action === 'preview') {
        $result=$document->call($actor,$roles,['action'=>'preview','uuid_validation'=>$uuid]);
        $hash=$result['content_hash']??null;
        if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D',$hash)
            || !in_array($result['mime_type']??null,['application/pdf','image/jpeg','image/png'],true)
            || !is_int($result['size_bytes']??null)
            || $result['size_bytes']<1 || $result['size_bytes']>2097152) {
            throw new RuntimeException('UC116_PREVIEW_RESPONSE_INVALID',503);
        }
        echo json_encode(['ok'=>true,'id_insc'=>$id,'status'=>'PENDING',
            'mime_type'=>$result['mime_type'],'size_bytes'=>$result['size_bytes'],
            'content_hash'=>$hash],JSON_THROW_ON_ERROR);
        return;
    }
    if ($action === 'download') {
        $result=$document->call($actor,$roles,['action'=>'download','uuid_validation'=>$uuid]);
        $encoded=$result['content_base64']??null;
        if (!is_string($encoded) || strlen($encoded)>3000000
            || !is_int($result['size_bytes']??null)
            || $result['size_bytes']>2097152 || $result['size_bytes']<1
            || !preg_match('/^[a-f0-9]{64}$/D',(string)($result['content_hash']??''))) {
            throw new RuntimeException('UC116_DOWNLOAD_RESPONSE_INVALID',503);
        }
        $bytes=base64_decode($encoded,true);
        if (!is_string($bytes) || strlen($bytes)!==$result['size_bytes']
            || !hash_equals($result['content_hash'],hash('sha256',$bytes))) {
            throw new RuntimeException('UC116_DOCUMENT_INTEGRITY_INVALID',409);
        }
        $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extension=match ($mime) {
            'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png',
            default=>throw new RuntimeException('UC116_DOCUMENT_MIME_INVALID',409),
        };
        if (($result['mime_type']??null)!==$mime) throw new RuntimeException('UC116_DOCUMENT_MIME_INVALID',409);
        header('Content-Type: '.$mime);
        header('Content-Disposition: attachment; filename="justificant.'.$extension.'"');
        header('Content-Length: '.strlen($bytes));
        echo $bytes;
        return;
    }
    if ($action === 'resolve') {
        $decision=$_POST['decision']??null;
        $hash=$_POST['content_hash']??null;
        $request=$_POST['request_id']??null;
        if (!in_array($decision,['APPROVED','REJECTED'],true)
            || !is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
            || !is_string($request)
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$request)) {
            throw new RuntimeException('UC116_DECISION_INPUT_INVALID',422);
        }
        $result=$document->call($actor,$roles,[
            'action'=>'resolve','uuid_validation'=>$uuid,'request_id'=>$request,
            'decision'=>$decision,'content_hash'=>$hash,
        ]);
        if (($result['uuid_validation']??null)!==$uuid
            || ($result['status']??null)!==$decision
            || !in_array($result['projection_status']??null,
                ['PENDING_PROJECTION','PROJECTED','AWAITING_RECONFIRMATION'],true)) {
            throw new RuntimeException('UC116_DECISION_RESULT_UNCONFIRMED',409);
        }
        echo json_encode(['ok'=>true,'status'=>'RECORDED',
            'decision'=>$decision,'projection_status'=>$result['projection_status'],
            'request_id'=>$request],JSON_THROW_ON_ERROR);
        return;
    }
    throw new RuntimeException('UC116_ACTION_INVALID',422);
} catch(Throwable $error) {
    $code=(int)$error->getCode();
    $status=in_array($code,[401,403,405,409,422,503],true)?$code:503;
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>false,'status'=>$status===409?'REVIEW_REQUIRED':'UNAVAILABLE'],
        JSON_THROW_ON_ERROR);
}