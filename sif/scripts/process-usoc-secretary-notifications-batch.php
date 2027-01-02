<?php

declare(strict_types=1);

// DEV-only private SMTP consumer for approved/denied USOC membership decisions.
// Dry-run by default. DEV QA only. Approved notices carry enrollment access,
// never an authorization to charge or a browser-selected price.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\UsocSecretaryNoticeDeliverySource;
use Prisma\Sif\Service\UsocSecretaryNoticeMail;
use Prisma\Sif\Service\DiscountSecretaryLegacySmtpProfile;
use Prisma\Sif\Service\NotificationPhpMailerTransport;
use Prisma\Sif\Service\CourseLegacyNoticePolicy;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$send = in_array('--send', $argv, true);
if ($send && in_array('--dry-run', $argv, true)) {
    fwrite(STDERR, "Choose either --send or --dry-run.\n");
    exit(1);
}
$uuid = '';
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--uuid=')) {
        $uuid = substr($argument, 7);
    } elseif (!in_array($argument, ['--send', '--dry-run'], true)) {
        fwrite(STDERR, "Unrecognized argument.\n");
        exit(1);
    }
}
if ($uuid !== '' && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid) !== 1) {
    fwrite(STDERR, "Invalid notification identity.\n");
    exit(1);
}
try {
    $cfg = require dirname(__DIR__) . '/config/sif.php';
    // CLI cron must read private runtime secrets before feature gates.
    $policy=\Prisma\Sif\Service\TransitionalCronEnvironment::class;
    $env=$policy::environment($cfg);
    if ($env==='production' ? !$policy::productionMailReady('USOC',$send) : getenv('SIF_UC019_SECRETARIA_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('USOC delivery is available only in activated DEV');
    }
    if ($env==='production') {
        $policy::assertTransitional($cfg);
        if (getenv('SIF_UC019_PAYMENT_HANDOFF_PROD_ENABLED') !== '1') throw SifException::unavailable('USOC production handoff disabled');
    }
    $sif = ConnectionFactory::make($cfg);
    $web = ConnectionFactory::makeCronWebReader($cfg);
    if ((string) $sif->query('SELECT DATABASE()')->fetchColumn() !== $policy::expectedSchema('sif')
        || (string) $web->query('SELECT DATABASE()')->fetchColumn() !== $policy::expectedSchema('web')) {
        throw SifException::unavailable('USOC delivery database boundary does not match DEV');
    }
    // The selected notice is processed with the same claim/ACK journal as before.
    // Each subsequent iteration selects a different due PENDING row.
    $requestedUuid = $uuid;
    $batchLimit = $send && $requestedUuid === '' ? 20 : 1;
    $batchStarted = microtime(true);
    $batchSelected = 0;
    $batchSent = 0;
    $batchStatus = 'IDLE';
    for ($batchIndex = 0; $batchIndex < $batchLimit
        && ($batchIndex === 0 || microtime(true) - $batchStarted < 45.0); ++$batchIndex) {
    $uuid = $requestedUuid;
    if ($uuid === '') {
        $stmt = $sif->query(
            "SELECT UUID_NOTIFICATION FROM notification_outbox "
            . "WHERE STATUS = 'PENDING' AND TEMPLATE_CODE IN "
            . "('USOC_VALIDATION_APPROVED_ALUMNE', 'USOC_VALIDATION_REJECTED_ALUMNE', "
            . "'USOC_VALIDATION_APPROVED_SECRETARIA', 'USOC_VALIDATION_REJECTED_SECRETARIA') "
            . "AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT <= CURRENT_TIMESTAMP(6)) "
            . "ORDER BY CREATED_AT, ID LIMIT 1"
        );
        if (!$stmt instanceof \PDOStatement) {
            throw SifException::unavailable('USOC queue selection unavailable');
        }
        $selectedId = $stmt->fetchColumn();
        if ($stmt->errorCode() !== '00000') {
            // PDO::ERRMODE_SILENT can return false on a failed fetch, which
            // must never masquerade as an empty queue.
            throw SifException::unavailable('USOC queue selection failed');
        }
        $uuid = $selectedId === false ? '' : (string) $selectedId;
        if ($uuid !== '' && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid) !== 1) {
            throw SifException::conflict('USOC queue returned an invalid notification ID');
        }
    }
    if ($uuid === '') {
        break;
    }
    ++$batchSelected;

    $stmt = $sif->prepare(
        'SELECT UUID_NOTIFICATION, IDEMPOTENCY_KEY, TEMPLATE_CODE, TEMPLATE_VERSION, '
        . 'RECIPIENT_TYPE, RECIPIENT_HASH, PAYLOAD_JSON, CORRELATION_ID, STATUS, '
        . 'UUID_PAYMENT, UUID_FACTURA FROM notification_outbox WHERE UUID_NOTIFICATION = ?'
    );
    if (!$stmt instanceof \PDOStatement || !$stmt->execute([$uuid])) {
        throw SifException::unavailable('USOC decision outbox query failed');
    }
    $outbox = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
        throw SifException::unavailable('USOC decision outbox fetch failed');
    }
    if (!is_array($outbox)) {
        throw SifException::notFound('USOC decision outbox row missing');
    }
    $status = (string) $outbox['STATUS'];
    if (in_array($status, ['SENT', 'SENDING', 'FAILED', 'CANCELLED'], true)) {
        // The row may have changed after the due-only selection. No resend.
        $batchStatus = $status;
        break;
    }
    if ($status !== 'PENDING' || !in_array($outbox['RECIPIENT_TYPE'], ['ALUMNE', 'SECRETARIA'], true)
        || (string) $outbox['TEMPLATE_VERSION'] !== 'v1'
        || $outbox['UUID_PAYMENT'] !== null || $outbox['UUID_FACTURA'] !== null) {
        throw SifException::conflict('Invalid USOC decision notice');
    }
    $sourceGuard = new UsocSecretaryNoticeDeliverySource();
    $validated = $sourceGuard->load($sif, $web, $uuid);
    if (!$send) {
        // No student address, token or private details in dry-run output.
        echo json_encode([
            'ok' => true, 'status' => 'PENDING', 'send' => false,
            'template_code' => (string) $outbox['TEMPLATE_CODE'],
            'validated_source' => true,
            'payment_link_status' => 'READY_FOR_DELIVERY',
        ], JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }

    if ($env!=='production' && getenv('SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('UC-019 SMTP delivery has not been enabled');
    }
    $qaEmail = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
        || !$policy::mailReady('USOC')
        || (getenv('SIF_ENV') === 'development' && strpbrk($qaEmail, "\r\n") !== false)
        || (getenv('SIF_ENV') === 'development' && !CourseLegacyNoticePolicy::webRuntimeQaCompatible(
            getenv('WEB_DEV_SMTP_MODE'), getenv('WEB_DEV_SMTP_TEST_RECIPIENT'), $qaEmail))) {
        throw SifException::unavailable('UC-019 DEV SMTP recipient is not configured');
    }
    $smtp = (new DiscountSecretaryLegacySmtpProfile())->resolve($web, (string)getenv('SIF_ENV'),'USOC');
    $smtp['env'] = (string)getenv('SIF_ENV');
    $smtp['dev_test_recipient'] = $qaEmail;
    $transport = new NotificationPhpMailerTransport($smtp);

    $mail = new UsocSecretaryNoticeMail();
    $message = $mail->compose($web, $validated, $smtp);

    $delivery = new NotificationOutboxDeliveryService(new UuidGenerator());
    $claim = $delivery->claim($sif, $uuid, 'SMTP');
    if (($claim['should_send'] ?? false) !== true) {
        // Do not reselect the same PENDING row in this run after a lost race.
        $batchStatus = (string) ($claim['status'] ?? 'REVIEW_REQUIRED');
        break;
    }
    try {
        $fresh = $sourceGuard->load($sif, $web, $uuid);
        if ($fresh['payload'] !== $validated['payload']
            || !hash_equals((string) $fresh['notice']['RECIPIENT_HASH'], (string) $outbox['RECIPIENT_HASH'])) {
            throw SifException::conflict('USOC delivery source changed after claim');
        }
        // Re-read the complete WEB registration content immediately before SMTP.
        $message = $mail->compose($web, $fresh, $smtp);
    } catch (Throwable $sourceChanged) {
        // No SMTP handoff has happened. Mark a known pre-send conflict; do not
        // confuse it with ambiguous acceptance or retry it automatically.
        $delivery->complete($sif, $uuid, (string) $claim['uuid_delivery_attempt'], false, null, 'PRE_SEND_CONFLICT');
        echo json_encode(['ok'=>false,'status'=>'FAILED','reason'=>'PRE_SEND_CONFLICT',
            'selected'=>$batchSelected,'processed'=>$batchSent,
            'not_sent'=>$batchSelected-$batchSent],JSON_THROW_ON_ERROR), PHP_EOL;
        exit(2);
    }
    try {
        $providerRef = $transport->send($message, 'UC019|DECISION|ID:' . $uuid);
    } catch (Throwable $smtpError) {
        // The provider may have accepted the message. Leave SENDING and
        // require human reconciliation: never retry automatically.
        error_log('UC019_SMTP_AMBIGUOUS ' . get_class($smtpError));
        echo json_encode(['ok'=>false,'status'=>'SENDING','reason'=>'AMBIGUOUS_SMTP',
            'selected'=>$batchSelected,'processed'=>$batchSent,
            'not_sent'=>$batchSelected-$batchSent],JSON_THROW_ON_ERROR), PHP_EOL;
        exit(2);
    }
    $complete = $delivery->complete(
        $sif, $uuid, (string) $claim['uuid_delivery_attempt'],
        true, $providerRef !== '' ? $providerRef : null
    );
    if (($complete['status'] ?? null) !== 'SENT') {
        throw SifException::conflict('USOC delivery ACK not recorded.');
    }
    ++$batchSent;
    $batchStatus = 'SENT';
    }
    $batchOk = in_array($batchStatus, ['IDLE', 'SENT', 'PENDING'], true);
    echo json_encode([
        'ok' => $batchOk,
        'status' => $batchSent > 0 && $batchStatus === 'IDLE' ? 'SENT' : $batchStatus,
        'batch_limit' => $batchLimit,
        'selected' => $batchSelected,
        'processed' => $batchSent,
        'not_sent' => $batchSelected - $batchSent,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit($batchOk ? 0 : 2);
} catch (Throwable $error) {
    // Fail closed without exposing recipient, SQL or bank secrets.
    error_log('UC019_NOTIFY_WORKER_FAILURE ' . get_class($error));
    echo json_encode(['ok'=>false,'status'=>'ERROR','error_code'=>'UC019_NOTIFY_NOT_READY',
        'selected'=>$batchSelected??0,'processed'=>$batchSent??0,
        'not_sent'=>($batchSelected??0)-($batchSent??0)],JSON_THROW_ON_ERROR),PHP_EOL;
    exit(1);
}
