<?php

declare(strict_types=1);

// DEV-only private SMTP consumer for approved/denied USOC membership decisions.
// Dry-run by default. DEV QA only. Approved notices carry enrollment access,
// never an authorization to charge or a browser-selected price.
require dirname(__DIR__) . '/src/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\UsocSecretaryNoticeDeliverySource;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (getenv('SIF_ENV') !== 'development'
    || getenv('SIF_UC019_SECRETARIA_DEV_ENABLED') !== '1') {
    fwrite(STDERR, "USOC decision delivery is available only in activated DEV.\n");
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
if ($uuid !== '' && preg_match('/^[a-f0-9-]{36}$/iD', $uuid) !== 1) {
    fwrite(STDERR, "Invalid notification identity.\n");
    exit(1);
}
try {
    $cfg = require dirname(__DIR__) . '/config/sif.php';
    $sif = ConnectionFactory::make($cfg);
    $web = ConnectionFactory::makeLegacy($cfg);
    if ((string) $sif->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev'
        || (string) $web->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev') {
        throw SifException::unavailable('USOC delivery database boundary does not match DEV');
    }
    if ($uuid === '') {
        $stmt = $sif->query(
            "SELECT UUID_NOTIFICATION FROM notification_outbox "
            . "WHERE STATUS = 'PENDING' AND TEMPLATE_CODE IN "
            . "('USOC_VALIDATION_APPROVED_ALUMNE', 'USOC_VALIDATION_REJECTED_ALUMNE') "
            . "AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT <= CURRENT_TIMESTAMP(6)) "
            . "ORDER BY CREATED_AT, ID LIMIT 1"
        );
        $uuid = (string) ($stmt->fetchColumn() ?: '');
    }
    if ($uuid === '') {
        echo '{"ok":true,"status":"IDLE"}', PHP_EOL;
        exit(0);
    }

    $stmt = $sif->prepare(
        'SELECT UUID_NOTIFICATION, IDEMPOTENCY_KEY, TEMPLATE_CODE, TEMPLATE_VERSION, '
        . 'RECIPIENT_TYPE, RECIPIENT_HASH, PAYLOAD_JSON, CORRELATION_ID, STATUS, '
        . 'UUID_PAYMENT, UUID_FACTURA FROM notification_outbox WHERE UUID_NOTIFICATION = ?'
    );
    $stmt->execute([$uuid]);
    $outbox = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($outbox)) {
        throw SifException::notFound('USOC decision outbox row missing');
    }
    $status = (string) $outbox['STATUS'];
    if (in_array($status, ['SENT', 'SENDING', 'FAILED', 'CANCELLED'], true)) {
        echo json_encode([
            'ok' => true, 'status' => $status,
            'reason' => $status === 'SENDING' ? 'AMBIGUOUS_SMTP_REQUIRES_REVIEW' : 'TERMINAL_NO_RESEND',
        ], JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    if ($status !== 'PENDING' || (string) $outbox['RECIPIENT_TYPE'] !== 'ALUMNE'
        || (string) $outbox['TEMPLATE_VERSION'] !== 'v1'
        || $outbox['UUID_PAYMENT'] !== null || $outbox['UUID_FACTURA'] !== null) {
        throw SifException::conflict('Invalid USOC decision notice');
    }
    $payload = json_decode((string) $outbox['PAYLOAD_JSON'], true, 32, JSON_THROW_ON_ERROR);
    $idInsc = $payload['inscription_id'] ?? null;
    $idpag = $payload['idpag'] ?? null;
    $desired = $payload['desired_valid_desc'] ?? null;
    $model = $payload['payment_model'] ?? null;
    $requestId = $payload['request_id'] ?? null;
    if (!is_int($idInsc) || $idInsc < 1 || !is_int($idpag) || $idpag < 1
        || !in_array($desired, [1, 2], true)
        || !in_array($model, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)
        || !is_string($requestId) || trim($requestId) === ''
        || ($payload['source_type'] ?? null) !== 'USOC_VALIDATION'
        || ($payload['recipient_resolution'] ?? null) !== 'WEB_INSCRIPTION_EMAIL_HASH'
        || ($payload['contains_secret_or_code'] ?? true) !== false
        || ($payload['payment_link_status'] ?? null)
            !== ($desired === 1 ? 'PENDING_SECURE_HANDOFF' : 'NOT_APPLICABLE')
        || (string) $outbox['IDEMPOTENCY_KEY'] !== 'NOTIFY|UC019|VALIDATION|ID_INSC:' . $idInsc
        || (string) $outbox['CORRELATION_ID'] !== 'UC019|VALIDATION|ID_INSC:' . $idInsc
        || (string) $outbox['TEMPLATE_CODE'] !== 'USOC_VALIDATION_'
            . ($desired === 1 ? 'APPROVED' : 'REJECTED') . '_ALUMNE') {
        throw SifException::conflict('USOC outbox markers do not match the decision');
    }

    // No external delivery may be claimed without authoritative COMMITTED SIF
    // and unchanged WEB validation/recipient identity.
    $journalStmt = $sif->prepare(
        'SELECT REQUEST_ID, ACTOR_ID, ID_INSC, DESIRED_VALID_DESC, STATE '
        . 'FROM usoc_validation_decision WHERE REQUEST_ID = ?'
    );
    $journalStmt->execute([$requestId]);
    $journal = $journalStmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($journal) || (string) $journal['STATE'] !== 'COMMITTED'
        || (string) $journal['REQUEST_ID'] !== $requestId
        || trim((string) $journal['ACTOR_ID']) === ''
        || (int) $journal['ID_INSC'] !== $idInsc
        || (int) $journal['DESIRED_VALID_DESC'] !== $desired) {
        throw SifException::conflict('USOC SIF validation journal is not committed');
    }

    $webStmt = $web->prepare(
        'SELECT ID, IDPAG, NOM, COGNOMS, CORREU, TIPUS_DESC, VALID_DESC, '
        . 'USOC_PAYMENT_MODEL, ENTITAT FROM inscripcions WHERE ID = ? AND IDPAG = ? LIMIT 2'
    );
    $webStmt->execute([$idInsc, $idpag]);
    $rows = $webStmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) !== 1) {
        throw SifException::conflict('USOC notice enrollment not unique');
    }
    $row = $rows[0];
    $email = strtolower(trim((string) ($row['CORREU'] ?? '')));
    if ((int) $row['ID'] !== $idInsc || (int) $row['IDPAG'] !== $idpag
        || (int) $row['TIPUS_DESC'] !== 4 || (int) $row['VALID_DESC'] !== $desired
        || (string) $row['USOC_PAYMENT_MODEL'] !== $model
        || ($model === 'ENTITY_FINANCING'
            && strtoupper(trim((string) ($row['ENTITAT'] ?? ''))) !== 'USOC')
        || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        || !hash_equals(strtolower((string) $outbox['RECIPIENT_HASH']), hash('sha256', $email))) {
        throw SifException::conflict('USOC notice recipient or membership state changed');
    }

    $sourceGuard = new UsocSecretaryNoticeDeliverySource();
    $validated = $sourceGuard->load($sif, $web, $uuid);
    if (!$send) {
        // No student address, token or private details in dry-run output.
        echo json_encode([
            'ok' => true, 'status' => 'PENDING', 'send' => false,
            'template_code' => (string) $outbox['TEMPLATE_CODE'],
            'validated_source' => true,
            'payment_link_status' => $desired === 1 ? 'READY_FOR_DELIVERY' : 'NOT_APPLICABLE',
        ], JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }

    if (getenv('SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('UC-019 SMTP delivery has not been enabled');
    }
    $qaEmail = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if (filter_var($qaEmail, FILTER_VALIDATE_EMAIL) === false
        || strpbrk($qaEmail, "\r\n") !== false) {
        throw SifException::unavailable('UC-019 DEV SMTP recipient is not configured');
    }
    $mailDir = dirname(__DIR__) . '/vendor/phpmailer/src';
    foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $source) {
        if (!is_file($mailDir . '/' . $source)) {
            throw SifException::unavailable('SIF SMTP transport is not available');
        }
        require_once $mailDir . '/' . $source;
    }

    $host = trim((string) getenv('SIF_SMTP_HOST'));
    $port = (int) (getenv('SIF_SMTP_PORT') ?: 587);
    $username = trim((string) getenv('SIF_SMTP_USERNAME'));
    $password = (string) getenv('SIF_SMTP_PASSWORD');
    $sender = trim((string) getenv('SIF_SMTP_FROM_EMAIL'));
    if ($host === '' || $port < 1 || $port > 65535
        || $username === '' || $password === ''
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
        throw SifException::unavailable('SIF SMTP settings not configured');
    }
    $mailer = new PHPMailer(true);
    $mailer->CharSet = 'UTF-8';
    $mailer->isSMTP();
    $mailer->Host = $host;
    $mailer->Port = $port;
    $mailer->SMTPAuth = true;
    $mailer->Username = $username;
    $mailer->Password = $password;
    $mailer->SMTPSecure = trim((string) (getenv('SIF_SMTP_ENCRYPTION') ?: 'tls'));
    $mailer->Timeout = 15;
    $mailer->setFrom($sender, (string) (getenv('SIF_SMTP_FROM_NAME') ?: 'Secretaria PrisMa'));
    $mailer->addAddress($qaEmail, 'QA PrisMa');

    $paymentUrl = null;
    if ($desired === 1) {
        $bearer = \Prisma\Sif\Service\UsocSecretaryPaymentAccessService::issueToken(
            $idInsc, $idpag, $model, (string) $outbox['RECIPIENT_HASH'], $requestId
        );
        $paymentUrl = 'https://pay-dev.prisma.cat/pagament/' . $bearer;
    }
    $decisionApproved = $desired === 1;
    $subject = $decisionApproved
        ? '[DEV] Afiliació USOC validada'
        : '[DEV] Afiliació USOC denegada';
    $description = $decisionApproved
        ? 'Secretaria ha confirmat l afiliacio USOC. Pots revisar la matricula i les dades de facturacio'
            . ' a l enllac segur de sota, valid durant 24 hores. El checkout comprovara el preu i el saldo abans de pagar.'
            . ' Aquest avis no acredita cap pagament. Si caduca, contacta amb secretaria.'
        : 'Secretaria no ha pogut validar l afiliacio USOC. Per aclariments,'
            . ' contacteu amb secretaria. No utilitzeu cap descompte pendent.';
    $name = htmlspecialchars(trim((string) ($row['NOM'] ?? '') . ' ' . (string) ($row['COGNOMS'] ?? '')), ENT_QUOTES, 'UTF-8');
    $mailer->Subject = $subject;
    $mailer->isHTML(true);
    $mailer->Body = '<p><strong>DEV / simulació de notificació USOC</strong></p>'
        . '<p>Benvolgut/da ' . $name . ',</p><p>'
        . htmlspecialchars($description, ENT_QUOTES, 'UTF-8') . '</p>';
    $mailer->AltBody = "DEV / prova de comunicació USOC\n" . $description;
    if ($paymentUrl !== null) {
        $mailer->Body .= '<p><a href="' . htmlspecialchars($paymentUrl, ENT_QUOTES, 'UTF-8')
            . '">Revisar matricula i pagament</a></p>';
        $mailer->AltBody .= "\n" . $paymentUrl;
    }

    $delivery = new NotificationOutboxDeliveryService(new UuidGenerator());
    $claim = $delivery->claim($sif, $uuid, 'SMTP');
    if (($claim['should_send'] ?? false) !== true) {
        echo json_encode([
            'ok' => true, 'status' => $claim['status'] ?? 'UNKNOWN',
            'reason' => $claim['reason'] ?? 'NOT_SENDABLE',
        ], JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    try {
        $fresh = $sourceGuard->load($sif, $web, $uuid);
        if ($fresh['payload'] !== $validated['payload']
            || !hash_equals((string) $fresh['notice']['RECIPIENT_HASH'], (string) $outbox['RECIPIENT_HASH'])) {
            throw SifException::conflict('USOC delivery source changed after claim');
        }
    } catch (Throwable $sourceChanged) {
        // No SMTP handoff has happened. Mark a known pre-send conflict; do not
        // confuse it with ambiguous acceptance or retry it automatically.
        $delivery->complete($sif, $uuid, (string) $claim['uuid_delivery_attempt'], false, null, 'PRE_SEND_CONFLICT');
        echo '{"ok":false,"status":"FAILED","reason":"PRE_SEND_CONFLICT"}', PHP_EOL;
        exit(2);
    }
    try {
        $accepted = $mailer->send();
    } catch (Throwable $smtpError) {
        // The provider may have accepted the message. Leave SENDING and
        // require human reconciliation: never retry automatically.
        error_log('UC019_SMTP_AMBIGUOUS ' . get_class($smtpError));
        echo '{"ok":false,"status":"SENDING","reason":"AMBIGUOUS_SMTP"}', PHP_EOL;
        exit(2);
    }
    if ($accepted !== true) {
        $delivery->complete($sif, $uuid, (string) $claim['uuid_delivery_attempt'], false, null, 'SMTP_SEND_FAILED');
        echo '{"ok":false,"status":"FAILED"}', PHP_EOL;
        exit(1);
    }
    $providerRef = trim((string) $mailer->getLastMessageID());
    $complete = $delivery->complete(
        $sif, $uuid, (string) $claim['uuid_delivery_attempt'],
        true, $providerRef !== '' ? $providerRef : null
    );
    echo json_encode([
        'ok' => true, 'status' => $complete['status'],
        'template_code' => (string) $outbox['TEMPLATE_CODE'],
    ], JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    // Fail closed without exposing recipient, SQL or bank secrets.
    error_log('UC019_NOTIFY_WORKER_FAILURE ' . get_class($error));
    echo '{"ok":false,"status":"ERROR","error_code":"UC019_NOTIFY_NOT_READY"}', PHP_EOL;
    exit(1);
}
