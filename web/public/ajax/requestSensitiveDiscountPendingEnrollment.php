<?php

declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/WebRuntimeSecrets.php');


/**
 * UC-020b provisional WEB enrollment: canonical IDPAG, no payment, SMTP or fiscal issue.
 * DEV-only and disabled by default. All catalog permissions are explicit.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');

// Fixed stage names only: never write learner inputs or credentials to diagnostics.
$uc020bStage = 'METHOD';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('UC020B_POST_REQUIRED',405);
    }
    $uc020bStage = 'DEV_GATE';
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || WebRuntimeSecrets::databaseValue('WEB_DB_NAME') !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')
        || getenv('WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED') !== '1'
        || strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')) {
        throw new RuntimeException('UC020B_PENDING_DISABLED',503);
    }
    $uc020bStage = 'REQUEST_SHAPE';
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 32768 || !empty($_FILES)) {
        throw new RuntimeException('UC020B_PENDING_REQUEST_TOO_LARGE',422);
    }
    $uc020bStage = 'SAME_ORIGIN';
    require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');
    PublicWebMutationAuthorization::assertSameOriginAjax();
    $uc020bStage = 'WEB_DB_CONFIG';
    require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
    require_once PrismaWebLayout::path('inc/UC020bPendingEnrollmentWriter.php');
    $config = WebDatabaseConfig::readDedicated('SENSITIVE_ENROLLMENT');
    if ($config['name'] !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')) {
        throw new RuntimeException('UC020B_PENDING_DB_BINDING_INVALID',503);
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'], $config['port'], $config['name']);
    $uc020bStage = 'PDO_CONNECT';
    $db = new PDO($dsn, $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES=>false,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ]);
    TransitionalDedicatedWebWriter::assertPdo($db,'SENSITIVE_ENROLLMENT');
    $uc020bStage = 'PENDING_WRITER';
    $result = UC020bPendingEnrollmentWriter::fromEnvironment($db)->submit($_POST);
    $uc020bStage = 'RECEIPT_CHECK';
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
    // A generic public 503 cannot distinguish absent privileges, an invalid
    // database schema or a PDO/MySQL error. Log only bounded allowlisted codes.
    $ref = bin2hex(random_bytes(8));
    $causes = [];
    $cause = $error;
    for ($depth=0; $depth<4 && $cause!==null; $depth++, $cause=$cause->getPrevious()) {
        $reason = 'UNCLASSIFIED';
        if ($cause instanceof PDOException) {
            $errno = $cause->errorInfo[1] ?? null;
            $reason = 'PDO_MYSQL_' . (ctype_digit((string)$errno) ? (string)(int)$errno : 'UNKNOWN');
        } elseif ($cause instanceof mysqli_sql_exception) {
            $reason = 'MYSQLI_' . (string)(int)$cause->getCode();
        } elseif ($cause->getMessage() === 'WEB_DATABASE_CONFIGURATION_INVALID'
            || preg_match('/\\A(?:UC020B|UC087|UC107)_[A-Z0-9_]{1,96}\\z/D', $cause->getMessage()) === 1) {
            $reason = $cause->getMessage();
        } elseif ($cause instanceof Error) {
            $reason = 'PHP_ENGINE_ERROR';
        }
        $causes[] = $reason;
    }
    error_log('UC020B_PENDING_FAILURE ref=' . $ref . ' stage=' . $uc020bStage
        . ' http=' . $status . ' causes=' . implode('>', $causes));
    header('X-Prisma-UC020B-Reference: ' . $ref);
    http_response_code($status);
    // Preserve the precise private diagnostic above, but let the browser
    // distinguish this exact duplicate from other 409/reconciliation states.
    $alreadyEnrolled = $status === 409 && $error->getMessage() === 'UC020B_ENROLLMENT_ALREADY_EXISTS';
    echo json_encode(['ok'=>false,'status'=>$alreadyEnrolled?'ALREADY_ENROLLED':($status===409?'REVIEW_REQUIRED':'UNAVAILABLE'),
        'message'=>'No s’ha pogut confirmar una matrícula pendent. Revisa les dades o contacta amb secretaria.',
        'reference'=>$ref],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}
