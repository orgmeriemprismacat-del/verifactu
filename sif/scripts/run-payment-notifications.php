<?php

declare(strict_types=1);

/**
 * Private CLI; never expose under DocumentRoot or invoke from a Redsys
 * callback. DEV defaults to real delivery to its test inbox only. Elsewhere
 * dry-run remains the default. Explicit --dry-run never claims or mutates rows.
 *
 * php sif/scripts/run-payment-notifications.php --limit=25
 * php sif/scripts/run-payment-notifications.php --uuid=... --send-real
 * PACK/GRUP/REGAL receipts and USOC course changes; course receipts and WEB gift mailers remain separate.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\NotificationMailComposer;
use Prisma\Sif\Service\NotificationManualAcceptanceReconciliationService;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\NotificationPreSendRetryService;
use Prisma\Sif\Service\NotificationPhpMailerTransport;
use Prisma\Sif\Service\PrivatePaymentNotificationWorker;

$limit = 25;
$uuid = null;
$sendReal = false;
$deliveryModeExplicit = false;
$retryPreSend = null;
$operator = '';
$reason = '';
$reconcileAccepted = null;
$attempt = '';
$providerRef = '';
$evidenceRef = '';
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--send-real') {
        $deliveryModeExplicit = true;
        $sendReal = true;
    } elseif ($arg === '--dry-run') {
        $deliveryModeExplicit = true;
        $sendReal = false;
    } elseif (preg_match('/^--limit=(\d{1,3})$/D', $arg, $m)) {
        $limit = (int) $m[1];
    } elseif (str_starts_with($arg, '--uuid=')) {
        $uuid = strtolower(substr($arg, 7));
    } elseif (str_starts_with($arg, '--requeue-pre-send=')) {
        $retryPreSend = strtolower(substr($arg, strlen('--requeue-pre-send=')));
    } elseif (str_starts_with($arg, '--reconcile-accepted=')) {
        $reconcileAccepted = strtolower(substr($arg, strlen('--reconcile-accepted=')));
    } elseif (str_starts_with($arg, '--attempt=')) {
        $attempt = strtolower(substr($arg, strlen('--attempt=')));
    } elseif (str_starts_with($arg, '--provider-ref=')) {
        $providerRef = substr($arg, strlen('--provider-ref='));
    } elseif (str_starts_with($arg, '--evidence-ref=')) {
        $evidenceRef = substr($arg, strlen('--evidence-ref='));
    } elseif (str_starts_with($arg, '--operator=')) {
        $operator = substr($arg, strlen('--operator='));
    } elseif (str_starts_with($arg, '--reason=')) {
        $reason = substr($arg, strlen('--reason='));
    } else {
        fwrite(STDERR, "Invalid arguments. Allowed: --limit=1..100 --uuid=UUID --dry-run --send-real --requeue-pre-send=UUID --operator=ID --reason=CODE\n");
        exit(2);
    }
}
if ($limit < 1 || $limit > 100
    || ($uuid !== null && preg_match('/^[0-9a-f-]{36}$/D', $uuid) !== 1)
    || ($retryPreSend === null && $reconcileAccepted === null
        && ($operator !== '' || $reason !== '' || $attempt !== ''
            || $providerRef !== '' || $evidenceRef !== ''))
    || ($retryPreSend !== null && (
        preg_match('/^[0-9a-f-]{36}$/D', $retryPreSend) !== 1
        || $reconcileAccepted !== null || $uuid !== null || $sendReal
        || $operator === '' || $reason === '' 
        || $attempt !== '' || $providerRef !== '' || $evidenceRef !== ''
    ))
    || ($reconcileAccepted !== null && (
        preg_match('/^[0-9a-f-]{36}$/D', $reconcileAccepted) !== 1
        || $retryPreSend !== null || $uuid !== null || $sendReal || $operator === ''
        || $reason !== '' || $attempt === '' || $providerRef === '' || $evidenceRef === ''
    ))) {
    fwrite(STDERR, "Invalid notification runner scope.\n");
    exit(2);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    // DEV runs the real path, redirected by NotificationPhpMailerTransport.
    // Do not turn retry/reconciliation commands into sends. --dry-run wins
    // when explicitly requested; PRE/PROD retain their original opt-ins.
    if (!$deliveryModeExplicit
        && ($config['env'] ?? '') === 'development'
        && $retryPreSend === null && $reconcileAccepted === null
    ) {
        $sendReal = true;
    }
    if ($sendReal) {
        if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1') {
            throw new RuntimeException('Real notification SMTP disabled by environment');
        }
        if (in_array((string) ($config['env'] ?? 'local'), ['test', 'local'], true)) {
            throw new RuntimeException('Real SMTP unavailable outside configured PAY environments');
        }
        if (in_array((string) ($config['env'] ?? 'local'), ['preproduction', 'production'], true)
            && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1') {
            throw new RuntimeException('Production notification worker disabled');
        }
    }
    if ($retryPreSend !== null) {
        if (getenv('SIF_NOTIFICATION_RETRY_ENABLED') !== '1'
            || (in_array((string) ($config['env'] ?? 'local'), ['preproduction', 'production'], true)
                && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1')) {
            throw new RuntimeException('Manual notification pre-SMTP retry is disabled');
        }
        $sif = ConnectionFactory::make($config);
        $outcome = (new NotificationPreSendRetryService())
            ->requeue($sif, $retryPreSend, $operator, $reason);
        echo json_encode($outcome, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
        exit(0);
    }

    if ($reconcileAccepted !== null) {
        if (getenv('SIF_NOTIFICATION_RECONCILE_ENABLED') !== '1'
            || (in_array((string) ($config['env'] ?? 'local'), ['preproduction', 'production'], true)
                && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1')) {
            throw new RuntimeException('Manual SMTP evidence reconciliation is disabled');
        }
        $sif = ConnectionFactory::make($config);
        $outcome = (new NotificationManualAcceptanceReconciliationService())
            ->markAccepted($sif, $reconcileAccepted, $attempt, $operator, $providerRef, $evidenceRef);
        echo json_encode($outcome, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
        exit(0);
    }
    $documentRoot = (string) ($config['documents']['root'] ?? '');
    $transport = $sendReal ? new NotificationPhpMailerTransport([
        'env' => (string) ($config['env'] ?? ''),
        'host' => getenv('SIF_SMTP_HOST') ?: '',
        'port' => getenv('SIF_SMTP_PORT') ?: '587',
        'security' => getenv('SIF_SMTP_ENCRYPTION') ?: 'tls',
        'username' => getenv('SIF_SMTP_USERNAME') ?: '',
        'password' => getenv('SIF_SMTP_PASSWORD') ?: '',
        'from_email' => getenv('SIF_SMTP_FROM_EMAIL') ?: '',
        'from_name' => getenv('SIF_SMTP_FROM_NAME') ?: 'Secretaria PrisMa',
        'reply_to' => getenv('SIF_SMTP_REPLY_TO') ?: '',
        'timeout_seconds' => getenv('SIF_SMTP_TIMEOUT') ?: '15',
        'dev_test_recipient' => getenv('SIF_DEV_SMTP_TEST_RECIPIENT') ?: '',
    ]) : null;

    $sif = ConnectionFactory::make($config);
    $legacy = ConnectionFactory::makeLegacy($config);
    $worker = new PrivatePaymentNotificationWorker(
        new NotificationOutboxDeliveryService(new UuidGenerator()),
        new NotificationMailComposer(),
        $transport
    );
    $results = $uuid === null
        ? $worker->runBatch($sif, $legacy, $documentRoot, $limit, $sendReal)
        : [$worker->processOne($sif, $legacy, $uuid, $documentRoot, $sendReal)];

    // Do not print addresses, payload, gift codes or SMTP credentials.
    echo json_encode([
        'ok' => true,
        'mode' => $sendReal ? 'SMTP' : 'DRY_RUN',
        'count' => count($results),
        'results' => $results,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    $blocked = array_filter($results, static fn(array $entry): bool =>
        in_array($entry['status'] ?? '', [
            'REVIEW_REQUIRED', 'FAILED_PRE_SEND',
            'AMBIGUOUS_REVIEW', 'ACCEPTED_UNRECORDED_REVIEW',
        ], true));
    exit($blocked ? 1 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, "Notification worker could not start safely: " . get_class($error) . "\n");
    exit(1);
}
