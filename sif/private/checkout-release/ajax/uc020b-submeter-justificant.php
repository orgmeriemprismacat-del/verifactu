<?php
declare(strict_types=1);

require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php')
    ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/WebRuntimeSecrets.php');
require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo '{"ok":false,"code":"UC020B_UPLOAD_UNAVAILABLE"}';
    return;
}
try {
    // Possession of the original 256-bit enrollment capability is required;
    // an ID_INSC, document number or actor supplied by the browser is not proof.
    PublicWebMutationAuthorization::assertSameOriginAjax();
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || WebRuntimeSecrets::databaseValue('WEB_DB_NAME') !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')
        || strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
        || getenv('WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED') !== '1'
        || getenv('WEB_UC020B_SIF_STAGE_DEV_ENABLED') !== '1'
        || getenv('WEB_UC020B_EVIDENCE_UPLOAD_DEV_ENABLED') !== '1') {
        throw new RuntimeException('UC020B_PROOF_UPLOAD_DISABLED',503);
    }
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 2400000
        || count($_POST) !== 2 || count($_FILES) !== 1
        || array_diff(array_keys($_POST), ['id_insc','request_token']) !== []
        || array_keys($_FILES) !== ['file']) {
        throw new RuntimeException('UC020B_PROOF_UPLOAD_INVALID',422);
    }
    $idRaw = $_POST['id_insc'] ?? null;
    $token = $_POST['request_token'] ?? null;
    if ((!is_string($idRaw) && !is_int($idRaw))
        || preg_match('/^[1-9][0-9]{0,9}$/D', (string)$idRaw) !== 1
        || (int)$idRaw > 2147483647
        || !is_string($token) || preg_match('/^[a-f0-9]{64}$/D',$token) !== 1) {
        throw new RuntimeException('UC020B_PROOF_CAPABILITY_INVALID',403);
    }
    $id = (int)$idRaw;
    $requestHash = hash('sha256', $token);
    $upload = $_FILES['file'];
    if (!is_array($upload)
        || (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        || !is_int($upload['size'] ?? null)
        || $upload['size'] < 1 || $upload['size'] > 2097152
        || !is_string($upload['tmp_name'] ?? null)
        || !is_uploaded_file($upload['tmp_name'])) {
        throw new RuntimeException('UC020B_PROOF_FILE_INVALID',422);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
    if (!in_array($mime,['application/pdf','image/jpeg','image/png'],true)) {
        throw new RuntimeException('UC020B_PROOF_MIME_INVALID',422);
    }

    require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
    $config = WebDatabaseConfig::read();
    if ($config['name'] !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')) throw new RuntimeException('UC020B_PROOF_WEB_DB_INVALID',503);
    $dsn=sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'],$config['port'],$config['name']);
    $web = new PDO($dsn,$config['user'],$config['password'],[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES=>false,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ]);
    $query = $web->prepare('SELECT r.ID_INSC,r.DISCOUNT_TYPE,i.IDPAG,i.TIPUS_DESC,
        i.VALID_DESC,i.PAGAMENT,i.GENERAT,i.FACTURA_RELACIONADA,
        TIMESTAMPDIFF(SECOND,r.CREATED_AT,UTC_TIMESTAMP()) AS AGE_SECONDS
        FROM uc020b_pending_enrollment_request r
        JOIN inscripcions i ON i.ID=r.ID_INSC
        WHERE r.ID_INSC=? AND r.REQUEST_HASH=? LIMIT 2');
    if ($query === false || $query->execute([$id,$requestHash]) !== true) {
        throw new RuntimeException('UC020B_PROOF_RECEIPT_UNAVAILABLE',503);
    }
    $matches = $query->fetchAll(PDO::FETCH_ASSOC);
    if (!is_array($matches) || count($matches) !== 1) {
        throw new RuntimeException('UC020B_PROOF_RECEIPT_UNMATCHED',403);
    }
    $record=$matches[0];
    if (!in_array((string)$record['DISCOUNT_TYPE'],['5','6','7','8'],true)
        || (string)$record['TIPUS_DESC'] !== (string)$record['DISCOUNT_TYPE']
        || (string)$record['VALID_DESC'] !== '0'
        || !preg_match('/^0+(?:\.0{1,2})?$/D',(string)$record['PAGAMENT'])
        || (int)$record['GENERAT'] !== 0
        || !in_array((string)($record['FACTURA_RELACIONADA'] ?? ''),['','0'],true)
        || !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$record['IDPAG'])
        || (int)$record['IDPAG'] > 2147483647
        || !is_numeric($record['AGE_SECONDS'])
        || (int)$record['AGE_SECONDS'] < -60
        || (int)$record['AGE_SECONDS'] > 86400) {
        throw new RuntimeException('UC020B_PROOF_RECEIPT_NOT_PENDING',409);
    }
    $idpag=(int)$record['IDPAG'];
    $bytes=file_get_contents($upload['tmp_name']);
    if (!is_string($bytes) || strlen($bytes) !== $upload['size']) {
        throw new RuntimeException('UC020B_PROOF_BYTES_CHANGED',409);
    }
    $digest=hash('sha256',$bytes);
    unset($query,$web);

    // The signed stager is idempotent and rechecks the exact original WEB
    // receipt. An uncertain stage must never be interpreted as proof storage.
    require_once PrismaWebLayout::path('inc/UC020bWebStageClient.php');
    $stage=UC020bWebStageClient::fromEnvironment()->stage($id,$requestHash);
    if (($stage['status'] ?? null) !== 'SIF_OPERATION_STAGED'
        || ($stage['payment_enabled'] ?? null) !== false
        || ($stage['sif_case_created'] ?? null) !== false) {
        throw new RuntimeException('UC020B_PROOF_STAGE_UNCONFIRMED',409);
    }

    // Reuse UC116 private storage, but with the SAME UC020b INSCRIPCIO
    // operation and a short-lived SUBMIT_EVIDENCE-only grant.
    require_once PrismaWebLayout::path('inc/Uc116SifDocumentClient.php');
    $client=Uc116SifDocumentClient::fromEnvironment();
    $case=$client->call('enrollment',[
        'action'=>'create_pending_uc020b','id_insc'=>$id,
        'idpag'=>$idpag,'request_hash'=>$requestHash,
    ]);
    $uuid=$case['uuid_validation'] ?? null;
    if (!is_string($uuid)
        || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$uuid)!==1
        || ($case['status'] ?? null) !== 'PENDING'
        || ($case['submit_grant_confirmed'] ?? null) !== true
        || ($case['uuid_operation'] ?? null) !== $stage['uuid_operation']) {
        throw new RuntimeException('UC020B_PROOF_CASE_UNCONFIRMED',409);
    }
    $saved=$client->call('evidence',[
        'action'=>'submit','uuid_validation'=>$uuid,
        'content_base64'=>base64_encode($bytes),
        'request_id'=>'UC020BUPLOAD:'.$requestHash,
    ]);
    if (($saved['uuid_validation'] ?? null) !== $uuid
        || ($saved['storage_status'] ?? null) !== 'READY'
        || !is_string($saved['content_hash'] ?? null)
        || !hash_equals($digest,$saved['content_hash'])) {
        throw new RuntimeException('UC020B_PROOF_CUSTODY_NOT_CONFIRMED',409);
    }
    echo json_encode([
        'ok'=>true,'status'=>'PENDING_REVIEW','documentStored'=>true,
        'reviewCaseCreated'=>true,'paymentEnabled'=>false,'placeReserved'=>false,
    ],JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $status=(int)$error->getCode();
    http_response_code(in_array($status,[403,405,409,413,422,503],true)?$status:503);
    echo '{"ok":false,"code":"UC020B_EVIDENCE_NOT_CONFIRMED"}';
}
