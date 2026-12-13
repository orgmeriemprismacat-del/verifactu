<?php

declare(strict_types=1);

/** Private UC028 consumer. Defaults to read-only review in every environment. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\NotificationPhpMailerTransport;
use Prisma\Sif\Service\RefundRegistrationConfiguration;
use Prisma\Sif\Service\RefundRegistrationNotificationComposer;
use Prisma\Sif\Service\PendingRefundIncidentNotice;
use Prisma\Sif\Service\RefundRegistrationNotificationService;
use Prisma\Sif\Service\RefundRegistrationNotificationWorker;

$arguments = [];
foreach (array_slice($argv, 1) as $argument) {
    if (!preg_match('/^--(incidents|management|dry-run|send-real|limit|uuid|requeue-pre-send|reconcile-accepted|operator|reason|attempt|provider-ref|evidence-ref)(?:=(.*))?$/D', $argument, $match)
        || array_key_exists($match[1], $arguments)) {
        fwrite(STDERR, "Invalid or duplicate refund notification argument.\n"); exit(2);
    }
    $flag = in_array($match[1], ['incidents', 'management', 'dry-run', 'send-real'], true);
    if (($flag && isset($match[2])) || (!$flag && (!isset($match[2]) || $match[2] === ''))) {
        fwrite(STDERR, "Invalid refund notification argument value.\n"); exit(2);
    }
    $arguments[$match[1]] = $flag ? true : $match[2];
}
$sendReal = isset($arguments['send-real']);
$retry = $arguments['requeue-pre-send'] ?? null;
$reconcile = $arguments['reconcile-accepted'] ?? null;
$uuid = $arguments['uuid'] ?? null;
$limit = $arguments['limit'] ?? '25';
$manual = $retry !== null || $reconcile !== null;
$invalid = !preg_match('/^(?:[1-9][0-9]?|100)$/D', $limit)
    || ($sendReal && isset($arguments['dry-run']))
    || ($manual && ($sendReal || isset($arguments['dry-run']) || $uuid !== null || isset($arguments['limit'])))
    || ($retry !== null && $reconcile !== null)
    || (!$manual && array_intersect(array_keys($arguments), ['operator', 'reason', 'attempt', 'provider-ref', 'evidence-ref']) !== []);
foreach ([$uuid, $retry, $reconcile, $arguments['attempt'] ?? null] as $id) {
    if ($id !== null && !RefundRegistrationNotificationService::validUuid($id)) $invalid = true;
}
if ($retry !== null && (!preg_match('/^[A-Za-z0-9._@-]{3,80}$/D', $arguments['operator'] ?? '')
    || !preg_match('/^[A-Z0-9._:-]{4,80}$/D', $arguments['reason'] ?? '')
    || array_intersect(array_keys($arguments), ['attempt', 'provider-ref', 'evidence-ref']) !== [])) $invalid = true;
if ($reconcile !== null && (!preg_match('/^[A-Za-z0-9._@-]{3,80}$/D', $arguments['operator'] ?? '')
    || !isset($arguments['attempt']) || isset($arguments['reason'])
    || !preg_match('/^[A-Za-z0-9._@<>-]{6,120}$/D', $arguments['provider-ref'] ?? '')
    || !preg_match('/^[A-Za-z0-9._:-]{6,120}$/D', $arguments['evidence-ref'] ?? ''))) $invalid = true;
if ($invalid) { fwrite(STDERR, "Invalid refund notification command scope.\n"); exit(2); }

try {
    // Configuration is read only after CLI shape validation. No defaults send.
    require dirname(__DIR__) . '/config/load-runtime-secrets.php';
    $config = RefundRegistrationConfiguration::fromEnvironment(require dirname(__DIR__) . '/config/sif.php');
    $environment = $config['env'] ?? 'local';
    $incidents=isset($arguments['incidents']);
    $management=isset($arguments['management']);
    if ($incidents && $management) throw new RuntimeException('Select one template');
    $gate=$management?'SIF_PENDING_REFUND_MANAGEMENT_SMTP_DEV':'SIF_PENDING_REFUND_INCIDENT_SMTP_DEV';
    if (($incidents || $management) && ($environment!=='development' || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
        || ($sendReal && getenv($gate)!=='1'))) {
        throw new RuntimeException('Pending refund notifications unavailable');
    }
    if ($sendReal) {
        if (getenv('SIF_REFUND_NOTIFICATION_SMTP_ENABLED') !== '1'
            || getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
            || !in_array($environment, ['development', 'preproduction', 'production'], true)
            || (in_array($environment, ['preproduction', 'production'], true)
                && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1')) {
            throw new RuntimeException('Refund notification SMTP is not enabled');
        }
    }
    if ($manual && ((in_array($environment, ['preproduction', 'production'], true)
            && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1')
        || ($retry !== null && getenv('SIF_NOTIFICATION_RETRY_ENABLED') !== '1')
        || ($reconcile !== null && getenv('SIF_NOTIFICATION_RECONCILE_ENABLED') !== '1'))) {
        throw new RuntimeException('Manual refund notification recovery is disabled');
    }
    $transport = $sendReal ? new NotificationPhpMailerTransport([
        'env' => $environment, 'host' => getenv('SIF_SMTP_HOST') ?: '',
        'port' => getenv('SIF_SMTP_PORT') ?: '587', 'username' => getenv('SIF_SMTP_USERNAME') ?: '',
        'password' => getenv('SIF_SMTP_PASSWORD') ?: '', 'security' => getenv('SIF_SMTP_ENCRYPTION') ?: 'tls',
        'from_email' => getenv('SIF_SMTP_FROM_EMAIL') ?: '', 'from_name' => getenv('SIF_SMTP_FROM_NAME') ?: 'PrisMa',
        'reply_to' => getenv('SIF_SMTP_REPLY_TO') ?: '', 'timeout_seconds' => getenv('SIF_SMTP_TIMEOUT') ?: '15',
        'dev_test_recipient' => getenv('SIF_DEV_SMTP_TEST_RECIPIENT') ?: '',
    ]) : null;
    $db = ConnectionFactory::make($config);
    $worker = new RefundRegistrationNotificationWorker(
        new NotificationOutboxDeliveryService(new UuidGenerator()),
        (($incidents || $management) ? new PendingRefundIncidentNotice($management) : new RefundRegistrationNotificationComposer($config)), $transport);
    if ($retry !== null) {
        $results = [$worker->requeuePreSend($db, $retry, $arguments['operator'], $arguments['reason'])];
    } elseif ($reconcile !== null) {
        $results = [$worker->reconcileAccepted($db, $reconcile, $arguments['attempt'], $arguments['operator'],
            $arguments['provider-ref'], $arguments['evidence-ref'])];
    } else {
        $results = $uuid === null ? $worker->runBatch($db, (int) $limit, $sendReal)
            : [$worker->processOne($db, $uuid, $sendReal)];
    }
    // No addresses, identities, evidence contents, rendering or credentials.
    echo json_encode(['ok' => true, 'mode' => $manual ? 'MANUAL_RECOVERY' : ($sendReal ? 'SMTP' : 'DRY_RUN'),
        'count' => count($results), 'results' => $results], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
    $blocked = array_filter($results, static fn (array $row): bool => !in_array($row['status'] ?? '',
        ['READY', 'SENT', 'NOT_DUE', 'PENDING'], true));
    exit($blocked === [] ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, 'Refund notification command could not complete safely: ' . get_class($error) . "\n");
    exit(1);
}
