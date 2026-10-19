<?php

declare(strict_types=1);

/**
 * Private UC-111 secretary notification consumer; NO automatic retry of SENDING.
 * Invocation requires explicit environment permission and a private CLI runner.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
if (getenv('SIF_UC111_SECRETARY_SMTP_ENABLED') !== '1') {
    echo json_encode(['ok' => false, 'status' => 'DISABLED', 'reason' => 'UC111_SECRETARY_SMTP_DISABLED']), PHP_EOL;
    exit(1);
}

require dirname(__DIR__) . '/src/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\NoviceSecretaryNotificationTemplate;
use Prisma\Sif\Service\NoviceSecretarySmtpRecipientGuard;

$requested = strtolower(trim((string) ($argv[1] ?? '')));
if ($requested !== '' && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $requested) !== 1) {
    fwrite(STDERR, "Invalid UC-111 notification reference.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $uuid = $requested !== '' ? $requested : uc111NextNotification($db);
    if ($uuid === '') {
        echo json_encode(['ok' => true, 'status' => 'IDLE']), PHP_EOL;
        exit(0);
    }
    $row = uc111LoadNotification($db, $uuid);
    $state = strtoupper((string) $row['STATUS']);
    if ($state !== 'PENDING') {
        echo json_encode([
            'ok' => true,
            'status' => $state,
            'reason' => 'TERMINAL_OR_AMBIGUOUS_REQUIRES_REVIEW',
            'uuid_notification' => $uuid,
        ]), PHP_EOL;
        exit(0);
    }

    $legacy = ConnectionFactory::makeLegacy($config);
    $role = (string) $row['RECIPIENT_TYPE'];
    $email = uc111ResolveRecipient($legacy, $row, $config);
    if (!hash_equals(strtolower((string) $row['RECIPIENT_HASH']), hash('sha256', $email))) {
        throw SifException::conflict('UC-111 recipient drifted before delivery claim.');
    }
    $rendered = NoviceSecretaryNotificationTemplate::render(
        (string) $row['TEMPLATE_CODE'], $role
    );

    // Preflight complete SMTP configuration BEFORE claiming PENDING.
    $vendor = dirname(__DIR__) . '/vendor/phpmailer/src';
    foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $file) {
        if (!is_file($vendor . '/' . $file)) {
            throw new RuntimeException('UC111_PHPMAILER_UNAVAILABLE');
        }
        require_once $vendor . '/' . $file;
    }
    $mail = uc111PrepareMailer($rendered, $email);

    $delivery = new NotificationOutboxDeliveryService(new UuidGenerator());
    $claim = $delivery->claim($db, $uuid, 'SMTP');
    if (($claim['should_send'] ?? false) !== true) {
        echo json_encode([
            'ok' => true,
            'status' => (string) ($claim['status'] ?? 'UNKNOWN'),
            'reason' => (string) ($claim['reason'] ?? ''),
            'uuid_notification' => $uuid,
        ]), PHP_EOL;
        exit(0);
    }
    $attempt = (string) $claim['uuid_delivery_attempt'];

    try {
        // Re-resolve after claim and authorize final To-hash against journal,
        // attempted message, SIF projection and immutable template.
        $finalEmail = uc111ResolveRecipient($legacy, $row, $config);
        $verified = (new NoviceSecretarySmtpRecipientGuard())
            ->authorize($db, $uuid, $attempt, $finalEmail);
        if (!hash_equals($email, $verified)) {
            throw SifException::conflict('UC-111 recipient changed across SMTP claim.');
        }
    } catch (Throwable $preSendError) {
        // No SMTP call occurred. Terminalize for operator review, never retry.
        try {
            $delivery->complete($db, $uuid, $attempt, false, null, 'UC111_RECIPIENT_REVIEW');
        } catch (Throwable $ignored) {
            // If persistence fails, SENDING remains ambiguous, never retry.
        }
        throw SifException::conflict('UC-111 recipient requires manual review before SMTP.');
    }

    try {
        $accepted = $mail->send();
    } catch (Throwable $ignored) {
        // Provider acceptance is unknown: keep durable SENDING.
        echo json_encode([
            'ok' => false, 'status' => 'SENDING',
            'reason' => 'SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW',
            'uuid_notification' => $uuid,
        ]), PHP_EOL;
        exit(2);
    }
    if ($accepted !== true) {
        echo json_encode([
            'ok' => false, 'status' => 'SENDING',
            'reason' => 'SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW',
            'uuid_notification' => $uuid,
        ]), PHP_EOL;
        exit(2);
    }

    $provider = trim((string) $mail->getLastMessageID());
    $result = $delivery->complete(
        $db, $uuid, $attempt, true, $provider !== '' ? $provider : null
    );
    echo json_encode([
        'ok' => true,
        'status' => $result['status'],
        'uuid_notification' => $uuid,
    ]), PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    error_log('UC111_SECRETARY_WORKER_FAILED ' . $error::class);
    echo json_encode([
        'ok' => false, 'status' => 'ERROR',
        'reason' => 'UC111_SECRETARY_WORKER_FAILED',
    ]), PHP_EOL;
    exit(1);
}

function uc111NextNotification(PDO $db): string
{
    $stmt = $db->query(
        "SELECT UUID_NOTIFICATION FROM notification_outbox
         WHERE STATUS = 'PENDING'
           AND TEMPLATE_CODE IN (
             'NOVICE_DECISION_VALIDATED_ALUMNE',
             'NOVICE_DECISION_REJECTED_ALUMNE',
             'NOVICE_DECISION_VALIDATED_SECRETARIA',
             'NOVICE_DECISION_REJECTED_SECRETARIA'
           )
           AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT <= CURRENT_TIMESTAMP(6))
         ORDER BY CREATED_AT, ID LIMIT 1"
    );
    $value = $stmt === false ? false : $stmt->fetchColumn();
    return is_string($value) ? strtolower(trim($value)) : '';
}

function uc111LoadNotification(PDO $db, string $uuid): array
{
    $stmt = $db->prepare(
        'SELECT UUID_NOTIFICATION, STATUS, RECIPIENT_TYPE, RECIPIENT_HASH,
                TEMPLATE_CODE, TEMPLATE_VERSION, IDEMPOTENCY_KEY, PAYLOAD_JSON
         FROM notification_outbox WHERE UUID_NOTIFICATION = ?'
    );
    $stmt->execute([$uuid]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $template = (string) ($row['TEMPLATE_CODE'] ?? '');
    $role = (string) ($row['RECIPIENT_TYPE'] ?? '');
    if (!is_array($row)
        || (string) $row['UUID_NOTIFICATION'] !== $uuid
        || (string) $row['TEMPLATE_VERSION'] !== 'v1'
        || !in_array($role, ['ALUMNE', 'SECRETARIA'], true)
        || preg_match('/^NOVICE_DECISION_(VALIDATED|REJECTED)_(ALUMNE|SECRETARIA)$/D', $template, $m) !== 1
        || $m[2] !== $role
        || preg_match('/^[a-f0-9]{64}$/D', strtolower((string) ($row['RECIPIENT_HASH'] ?? ''))) !== 1
    ) {
        throw SifException::conflict('UC-111 notification is not a valid secretary decision notice.');
    }
    return $row;
}

function uc111ResolveRecipient(PDO $legacy, array $row, array $config): string
{
    $role = (string) $row['RECIPIENT_TYPE'];
    if ($role === 'SECRETARIA') {
        $email = trim((string) (($config['novice_promotion'] ?? [])['secretary_notification_email'] ?? ''));
    } else {
        $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        $id = is_array($payload) ? ($payload['inscription_id'] ?? null) : null;
        $decision = is_array($payload) ? ($payload['decision'] ?? null) : null;
        if (!is_int($id) || $id < 1 || !in_array($decision, ['VALIDATED', 'REJECTED'], true)) {
            throw SifException::conflict('UC-111 recipient payload is malformed.');
        }
        $stmt = $legacy->prepare(
            "SELECT i.CORREU, r.VALIDAT
             FROM inscripcions i
             JOIN recent_titulat r ON r.ID_INSC = i.ID
             WHERE i.ID = ? AND i.CURS = 'JASOM' LIMIT 2"
        );
        $stmt->execute([$id]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1
            || !in_array($rows[0]['VALIDAT'], [1, 2, '1', '2'], true)
            || ((int) $rows[0]['VALIDAT'] === 1 ? 'VALIDATED' : 'REJECTED') !== $decision
        ) {
            throw SifException::conflict('UC-111 recipient decision drifted.');
        }
        $email = (string) $rows[0]['CORREU'];
    }
    $email = strtolower(trim($email));
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        || strpbrk($email, "\r\n") !== false) {
        throw SifException::conflict('UC-111 recipient is not verified.');
    }
    return $email;
}

function uc111PrepareMailer(array $message, string $intendedEmail): PHPMailer
{
    $host = trim((string) getenv('SIF_SMTP_HOST'));
    $username = trim((string) getenv('SIF_SMTP_USERNAME'));
    $password = (string) getenv('SIF_SMTP_PASSWORD');
    $from = trim((string) getenv('SIF_SMTP_FROM_EMAIL'));
    $port = (int) (getenv('SIF_SMTP_PORT') ?: 587);
    if ($host === '' || $username === '' || $password === ''
        || $port < 1 || $port > 65535
        || filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('UC111_SMTP_CONFIGURATION_REQUIRED');
    }

    $recipient = $intendedEmail;
    $subjectPrefix = '';
    if (getenv('SIF_ENV') === 'development') {
        $recipient = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
            || strpbrk($recipient, "\r\n") !== false) {
            throw new RuntimeException('UC111_DEV_RECIPIENT_REQUIRED');
        }
        $subjectPrefix = '[DEV] ';
    }

    $mail = new PHPMailer(true);
    $mail->CharSet = 'UTF-8';
    $mail->isSMTP();
    $mail->Host = $host;
    $mail->Port = $port;
    $mail->SMTPAuth = true;
    $mail->Username = $username;
    $mail->Password = $password;
    $mail->SMTPSecure = trim((string) (getenv('SIF_SMTP_ENCRYPTION') ?: 'tls'));
    $mail->Timeout = 15;
    $mail->setFrom($from, trim((string) (getenv('SIF_SMTP_FROM_NAME') ?: 'Secretaria PrisMa')));
    $mail->addReplyTo(trim((string) (getenv('SIF_SMTP_REPLY_TO') ?: $from)));
    $mail->addAddress($recipient);
    $mail->Subject = $subjectPrefix . $message['subject'];
    $mail->isHTML(true);
    $mail->Body = $message['html'];
    $mail->AltBody = $message['text'];
    return $mail;
}
