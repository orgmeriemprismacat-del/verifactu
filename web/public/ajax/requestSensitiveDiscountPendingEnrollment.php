<?php

declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


/**
 * UC-020b provisional WEB enrollment: canonical IDPAG, no payment, SMTP or fiscal issue.
 * DEV-only and disabled by default. All catalog permissions are explicit.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('UC020B_POST_REQUIRED',405);
    }
    if (getenv('SIF_ENV') !== 'development'
        || getenv('WEB_DB_NAME') !== 'web_dev'
        || getenv('WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED') !== '1'
        || strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat') {
        throw new RuntimeException('UC020B_PENDING_DISABLED',503);
    }
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 32768 || !empty($_FILES)) {
        throw new RuntimeException('UC020B_PENDING_REQUEST_TOO_LARGE',422);
    }
    require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');
    PublicWebMutationAuthorization::assertSameOriginAjax();
    require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
    require_once PrismaWebLayout::path('inc/UC020bPendingEnrollmentWriter.php');
    $config = WebDatabaseConfig::read();
    if ($config['name'] !== 'web_dev') {
        throw new RuntimeException('UC020B_PENDING_DB_BINDING_INVALID',503);
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'], $config['port'], $config['name']);
    $db = new PDO($dsn, $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES=>false,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ]);
    $result = UC020bPendingEnrollmentWriter::fromEnvironment($db)->submit($_POST);
    if (($result['status'] ?? null) !== 'PENDING_SIF'
        || ($result['id_insc'] ?? null) < 1
        || ($result['payment_enabled'] ?? null) !== false
        || ($result['place_reserved'] ?? null) !== false
        || ($result['sif_case_created'] ?? null) !== false
        || ($result['mail_sent'] ?? null) !== false) {
        throw new RuntimeException('UC020B_PENDING_RECEIPT_UNCONFIRMED',409);
    }
    // Optional signed WEB→SIF bridge, independently disabled by default.
    // WEB is ALREADY committed. A timeout does not undo the WEB enrollment:
    // re-submit the SAME requestToken and the SIF stage will reconcile by
    // source/idempotency key, without reserving another ID or payment.
    $sifOperationStaged = false;
    if (getenv('WEB_UC020B_SIF_STAGE_DEV_ENABLED') === '1') {
        try {
            require_once PrismaWebLayout::path('inc/UC020bWebStageClient.php');
            $staging = UC020bWebStageClient::fromEnvironment()->stage(
                (int)$result['id_insc'],hash('sha256',(string)$_POST['requestToken'])
            );
            $sifOperationStaged = ($staging['status']??null) === 'SIF_OPERATION_STAGED'
                && ($staging['sif_case_created']??null) === false
                && ($staging['payment_enabled']??null) === false;
        } catch (Throwable $stageError) {
            // Never echo backend config, operation UUID, actor, private data or
            // detailed SIF error to an unauthenticated enrollment browser.
            $sifOperationStaged = false;
        }
    }
    http_response_code($result['idempotency_reused'] ? 200 : 202);
    echo json_encode(['ok'=>true,'status'=>$sifOperationStaged ? 'SIF_OPERATION_STAGED' : 'PENDING_SIF',
        'idInsc'=>$result['id_insc'],'sifOperationStaged'=>$sifOperationStaged,
        'message'=>'Sol·licitud de matrícula pendent de verificació. No s’ha reservat plaça ni generat cap pagament.',
        'paymentEnabled'=>false,'placeReserved'=>false,'sifCaseCreated'=>false,
        'evidenceStored'=>false,'reviewCaseCreated'=>false,
        'notificationSent'=>false],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    $status=in_array($code,[403,405,409,422,503],true)?$code:503;

    // Never leak exception messages, SQL, student identity or file metadata.
    // A short allowlisted code and an opaque reference let DEV distinguish
    // an unavailable schema from a duplicate without repeating the enrollment.
    require_once PrismaWebLayout::path('inc/Uc020bPendingFailureDiagnostic.php');
    $reference=Uc020bPendingFailureDiagnostic::reference();
    $diagnostic=Uc020bPendingFailureDiagnostic::code($error);
    $category=Uc020bPendingFailureDiagnostic::category($error);
    error_log('UC020B_PENDING_FAILURE ref='.$reference
        .' code='.$diagnostic.' category='.$category.' http='.$status);
    header('X-Prisma-Uc020b-Reference: '.$reference);
    http_response_code($status);
    echo json_encode([
        'ok'=>false,
        'status'=>$status===409?'REVIEW_REQUIRED':'UNAVAILABLE',
        'code'=>$diagnostic,
        'reference'=>$reference,
        'message'=>'No s’ha pogut confirmar una matrícula pendent. Revisa les dades o contacta amb secretaria.'
    ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}
