<?php

declare(strict_types=1);

/** UC-116: V2 confirmation capability → WEB-bound evidence → private PAY/SIF. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    return;
}
$connexio = null;
try {
    require_once __DIR__ . '/../inc/PublicWebMutationAuthorization.php';
    require_once __DIR__ . '/../inc/Uc107ConfirmationTokenV2.php';
    require_once __DIR__ . '/../inc/WebUc116PrivateEvidenceClient.php';
    require_once __DIR__ . '/../ConnexioBBDD_PreparedStatment.php';

    PublicWebMutationAuthorization::assertSameOriginAjax();
    // Explicit Origin is required here: the capability may not become a
    // cross-site, form-submit-friendly substitute for the normal browser flow.
    if (!is_string($_SERVER['HTTP_ORIGIN'] ?? null) || $_SERVER['HTTP_ORIGIN'] === '') {
        throw new RuntimeException('UC116_ORIGIN_REQUIRED',403);
    }
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) < 1
        || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 3000000) {
        throw new RuntimeException('UC116_REQUEST_TOO_LARGE',422);
    }
    $confirmation = $_POST['confirmation_token'] ?? null;
    $upload = $_FILES['file'] ?? null;
    if (!is_string($confirmation) || !is_array($upload)
        || (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        || !is_string($upload['tmp_name'] ?? null)
        || !is_uploaded_file($upload['tmp_name'])) {
        throw new RuntimeException('UC116_PROOF_OR_TOKEN_REQUIRED',422);
    }
    $size = filesize($upload['tmp_name']);
    if (!is_int($size) || $size < 1 || $size > 2097152) {
        throw new RuntimeException('UC116_EVIDENCE_SIZE',422);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
    if (!in_array($mime,['application/pdf','image/jpeg','image/png'],true)) {
        throw new RuntimeException('UC116_MIME',422);
    }
    $bytes = file_get_contents($upload['tmp_name']);
    if (!is_string($bytes) || strlen($bytes) !== $size) {
        throw new RuntimeException('UC116_READ_FAILED',503);
    }
    // Read the current server-held key. No password, name or arbitrary ID
    // supplied by POST can select the target enrollment.
    $connexio = new ConnexioBBDDSTMT();
    $connexio->connectarBD();
    $stmt = $connexio->prepare(
        'SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
         AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)'
    );
    $kind = 'keyEncriptar';
    $stmt->bind_param('s',$kind);
    $stmt->execute();$stmt->store_result();
    if ($stmt->num_rows !== 1) throw new RuntimeException('UC116_CONFIRMATION_KEY_UNAVAILABLE',503);
    $stmt->bind_result($masterKey);$stmt->fetch();
    $connexio->closeStmt();
    $idInsc = Uc107ConfirmationTokenV2::decode($confirmation,(string)$masterKey,'COURSE');
    // PAY/SIF independently rereads the enrollment, the discount category and
    // identity before binding a case. WEB first checks the same row once.
    $stmt = $connexio->prepare(
        'SELECT TIPUS_DESC, VALID_DESC, PAGAMENT FROM inscripcions WHERE ID=? LIMIT 2'
    );
    $stmt->bind_param('i',$idInsc);$stmt->execute();$stmt->store_result();
    if ($stmt->num_rows !== 1) throw new RuntimeException('UC116_ENROLLMENT_NOT_PENDING',409);
    $stmt->bind_result($type,$status,$paid);$stmt->fetch();
    $connexio->closeStmt();
    if (!in_array((string)$type,['5','6','7','8'],true) || (string)$status!=='0'
        || !in_array((string)$paid,['0','0.00','0.0'],true)) {
        throw new RuntimeException('UC116_ENROLLMENT_NOT_PENDING',409);
    }
    $connexio->desconectarBD();$connexio = null;
    $client = new WebUc116PrivateEvidenceClient([
        'env'=>(string)(getenv('SIF_ENV') ?: ''),
        'actor'=>(string)(getenv('WEB_UC116_ACTOR') ?: ''),
        'role'=>(string)(getenv('WEB_UC116_ROLE') ?: ''),
        'key_id'=>(string)(getenv('WEB_UC116_KEY_ID') ?: ''),
        'secret'=>(string)(getenv('WEB_UC116_SECRET') ?: ''),
    ]);
    $case=$client->call('provision',['id_insc'=>$idInsc]);
    $validation = $case['uuid_validation'] ?? null;
    if (($case['case_status'] ?? null)!=='PENDING'||($case['can_submit'] ?? false)!==true
        || !is_string($validation)||preg_match('/^[a-f0-9-]{36}$/D',$validation)!==1) {
        throw new RuntimeException('UC116_CASE_UNAVAILABLE',409);
    }
    // Stable business idempotency; the transport nonce is fresh per request.
    $request = 'uc116-web-' . $idInsc . '-' . hash('sha256',$bytes);
    $stored = $client->call('submit',[
        'uuid_validation'=>$validation,
        'request_id'=>$request,
        'content_base64'=>base64_encode($bytes),
    ]);
    if (($stored['storage_status'] ?? null)!=='READY') {
        throw new RuntimeException('UC116_UPLOAD_UNCONFIRMED',503);
    }
    http_response_code(200);
    echo json_encode(['ok'=>true,'status'=>'PENDING_REVIEW'],JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    // A failure after PAY accepted data is uncertain: retry only with the same
    // token and unchanged file. No URI, filename, document bytes or PII logged.
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[400,401,403,409,422,503],true)?$status:503);
    echo json_encode(['ok'=>false,'error'=>'UC116_UPLOAD_NOT_CONFIRMED']);
} finally {
    if ($connexio !== null) {
        try {$connexio->desconectarBD();} catch(Throwable $ignored) {}
    }
}
