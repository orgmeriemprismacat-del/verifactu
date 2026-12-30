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
    $uc020bPhase = 'ORIGIN';
    $uc020bReceiptVerified = false;
    // Possession of the original 256-bit enrollment capability is required;
    // an ID_INSC, document number or actor supplied by the browser is not proof.
    PublicWebMutationAuthorization::assertSameOriginAjax();
    $uc020bPhase = 'DEV_GATE';
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || WebRuntimeSecrets::databaseValue('WEB_DB_NAME') !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')
        || strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
        || getenv('WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED') !== '1'
        || getenv('WEB_UC020B_SIF_STAGE_DEV_ENABLED') !== '1'
        || getenv('WEB_UC020B_EVIDENCE_UPLOAD_DEV_ENABLED') !== '1') {
        throw new RuntimeException('UC020B_PROOF_UPLOAD_DISABLED',503);
    }
    $uc020bPhase = 'MULTIPART';
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 2400000
        || count($_POST) !== 2 || count($_FILES) !== 1
        || array_diff(array_keys($_POST), ['id_insc','request_token']) !== []
        || array_keys($_FILES) !== ['file']) {
        throw new RuntimeException('UC020B_PROOF_UPLOAD_INVALID',422);
    }
    $uc020bPhase = 'CAPABILITY';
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
    $uc020bPhase = 'FILE_VALIDATION';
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

    $uc020bPhase = 'WEB_DATABASE';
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
    $uc020bPhase = 'WEB_RECEIPT';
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
    // Only after the original 256-bit capability and pending receipt match
    // may the response expose a fixed diagnostic phase (never an identity).
    $uc020bReceiptVerified = true;
    $uc020bPhase = 'FILE_READ';
    $idpag=(int)$record['IDPAG'];
    $bytes=file_get_contents($upload['tmp_name']);
    if (!is_string($bytes) || strlen($bytes) !== $upload['size']) {
        throw new RuntimeException('UC020B_PROOF_BYTES_CHANGED',409);
    }
    $digest=hash('sha256',$bytes);
    unset($query,$web);

    // The signed stager is idempotent and rechecks the exact original WEB
    // receipt. An uncertain stage must never be interpreted as proof storage.
    $uc020bPhase = 'SIF_STAGE';
    require_once PrismaWebLayout::path('inc/UC020bWebStageClient.php');
    $stage=UC020bWebStageClient::fromEnvironment()->stage($id,$requestHash);
    if (($stage['status'] ?? null) !== 'SIF_OPERATION_STAGED'
        || ($stage['payment_enabled'] ?? null) !== false
        || ($stage['sif_case_created'] ?? null) !== false) {
        throw new RuntimeException('UC020B_PROOF_STAGE_UNCONFIRMED',409);
    }

    // Reuse UC116 private storage, but with the SAME UC020b INSCRIPCIO
    // operation and a short-lived SUBMIT_EVIDENCE-only grant.
    $uc020bPhase = 'UC116_CLIENT';
    require_once PrismaWebLayout::path('inc/Uc116SifDocumentClient.php');
    $client=Uc116SifDocumentClient::fromEnvironment();
    $uc020bPhase = 'UC116_CASE';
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
    $uc020bPhase = 'UC116_CUSTODY';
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
    // UC020b retains the committed receipt and SIF case even if a notice
    // cannot be sent. Notifications are a separate, durable post-READY
    // outcome; never re-enroll, re-upload or create payment tokens for mail.
    $notification=['status'=>'PENDING','notification_sent'=>false];
    try {
        require_once PrismaWebLayout::path('inc/Uc020bDocumentReadyNotifier.php');
        $noticeDb=new PDO($dsn,$config['user'],$config['password'],[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES=>false,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        ]);
        $notification=Uc020bDocumentReadyNotifier::dispatch($noticeDb,$id,$requestHash);
        unset($noticeDb);
    } catch (Throwable $noticeError) {
        // Only a closed set of private reason codes: no SQL, SMTP credentials,
        // recipients, request hash, enrollment identity or stack traces.
        $noticeReason=class_exists('Uc020bDocumentReadyNotifier',false)
            ? Uc020bDocumentReadyNotifier::reason($noticeError)
            : 'UC020B_NOTICE_CLASS_UNAVAILABLE';
        error_log('UC020B_NOTICE_POSTREADY_FAILURE ref='.bin2hex(random_bytes(8))
            .' reason='.$noticeReason);
    }

    // A private confirmation page replaces the legacy PAY confirmation.
    // Its session contains only a short-lived, non-fiscal status, never
    // the 256-bit request token or any beneficiary/document identity.
    $confirmationUrl=null;
    try {
        require_once PrismaWebLayout::path('inc/Uc020bPendingConfirmationSession.php');
        Uc020bPendingConfirmationSession::grant($id,$notification['status']);
        $confirmationUrl=Uc020bPendingConfirmationSession::PATH;
    } catch (Throwable $sessionError) {
        error_log('UC020B_CONFIRMATION_SESSION_FAILURE ref='.bin2hex(random_bytes(8))
            .' reason=CONFIRMATION_UNAVAILABLE');
    }

    echo json_encode([
        'ok'=>true,'status'=>'PENDING_REVIEW','documentStored'=>true,
        'reviewCaseCreated'=>true,'paymentEnabled'=>false,'placeReserved'=>false,
        'notificationSent'=>$notification['notification_sent'],
        'notificationStatus'=>$notification['status'],
        'confirmationUrl'=>$confirmationUrl,
    ],JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $http=(int)$error->getCode();
    $http=in_array($http,[403,405,409,413,422,503],true)?$http:503;

    // Bounded, private DEV diagnosis. Never log request data, file contents,
    // raw exception text, SQL, hashes, HMAC headers or enrolment identifiers.
    $reference=bin2hex(random_bytes(8));
    $message=$error->getMessage();
    if (preg_match('/^(?:UC020B_[A-Z0-9_]{1,80}|UC116_[A-Z0-9_]{1,80})$/D',$message)===1) {
        $reason=$message;
    } elseif ($error instanceof PDOException) {
        $reason='DATABASE_FAILURE';
    } elseif ($error instanceof Error) {
        $reason='PHP_RUNTIME_FAILURE';
    } else {
        $reason='UNCLASSIFIED_FAILURE';
    }
    if (getenv('SIF_ENV')==='development'
        && strtolower((string)($_SERVER['HTTP_HOST']??''))===(getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
        && ($uc020bReceiptVerified || $http===503)) {
        error_log('UC020B_EVIDENCE_FAILURE ref='.$reference.' phase='.$uc020bPhase
            .' reason='.$reason.' http='.$http);
    }
    header('X-Prisma-UC020B-Evidence-Reference: '.$reference);
    http_response_code($http);
    $response=['ok'=>false,'code'=>'UC020B_EVIDENCE_NOT_CONFIRMED','reference'=>$reference];
    if ($uc020bReceiptVerified && getenv('SIF_ENV')==='development'
        && strtolower((string)($_SERVER['HTTP_HOST']??''))===(getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')) {
        $response['phase']=$uc020bPhase;
        $response['diagnostic']=$reason;
    }
    echo json_encode($response,JSON_THROW_ON_ERROR);
}
