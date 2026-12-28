<?php

declare(strict_types=1);

/**
 * Comvive no-argument AEAT incident mail worker. Always OFF until explicitly
 * enabled; no HTTP endpoint, no direct AEAT traffic and no payment/fiscal writes.
 *
 * php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-aeat-incident-mail.php
 * php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-aeat-incident-mail.php --dry-run
 *
 * In DEV, sender credentials come from read-only WEB_DEV.params
 * autentificacioSecretaria, not duplicated SIF_SMTP_* secrets. Delivery is
 * redirected to WEB_DEV_SMTP_TEST_RECIPIENT by NotificationPhpMailerTransport.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$args = array_slice($argv ?? ($_SERVER['argv'] ?? []), 1);
if ($args !== [] && $args !== ['--dry-run']) {
    fwrite(STDERR, "AEAT_INCIDENT_MAIL_INVALID_ARGUMENTS\n");
    exit(2);
}
$dryRun = $args === ['--dry-run'];
$phase = 'BOOTSTRAP';
$root = dirname(__DIR__);
$recorder = null;
$armed = false;
$role = 'AEAT_INCIDENT_MAIL';

try {
    // Journal setup precedes config and any potential SMTP side effects.
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    require $root . '/src/autoload.php';
    $config = require dirname(__DIR__) . '/config/sif.php';

    $environment = (string) ($config['env'] ?? '');
    if (!$dryRun) {
        // The specific AEAT incident mail cron is paused in transitional
        // mode, even if a stale independent mail opt-in remains enabled.
        // Generic worker/error alerts are not affected.
        if (getenv('SIF_AEAT_ENABLED') !== '1' || ($config['aeat']['send_enabled'] ?? false) !== true) {
            $recorder::blocked($root, $role, 'AEAT_SEND_DISABLED');
            echo json_encode(['ok' => true, 'status' => 'DISABLED'], JSON_THROW_ON_ERROR), PHP_EOL;
            exit(0);
        }
        if (getenv('SIF_AEAT_INCIDENT_MAIL_ENABLED') !== '1') {
            $recorder::blocked($root, $role, 'AEAT_INCIDENT_MAIL_DISABLED');
            echo json_encode(['ok' => true, 'status' => 'DISABLED'], JSON_THROW_ON_ERROR), PHP_EOL;
            exit(0);
        }
        // In DEV the generic SIF SMTP flag is derived by the shared loader
        // exclusively from SIF_DEV_SMTP_TEST_RECIPIENT. AEAT incident mail has
        // its own explicit opt-in and WEB redirect; checking that global flag
        // would incorrectly prevent WEB-only QA configuration from working.
        // PRE/PROD retain the existing global SMTP/release authorizations.
        if (!in_array($environment, ['development', 'preproduction', 'production'], true)
            || ($environment !== 'development'
                && getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1')) {
            throw new \RuntimeException('AEAT incident SMTP cannot be enabled here');
        }
        if (in_array($environment, ['preproduction', 'production'], true)
            && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1') {
            throw new \RuntimeException('AEAT incident mail release gate is closed');
        }
    }

    $phase = 'SMTP_SOURCE';
    // Only the AEAT opt-in and WEB redirect QA destination live in DEV runtime.
    // Reuse WEB.params/autentificacioSecretaria for DEV SMTP credentials,
    // exactly like the existing USOC and discount-notice workers. No fallback
    // to SIF_SMTP_* if the active WEB profile is absent or inconsistent.
    $smtp = null;
    if (!$dryRun) {
        if (in_array($environment, ['development', 'preproduction'], true)) {
            $qa = $environment === 'development'
                ? \Prisma\Sif\Service\AeatIncidentDevMailPolicy::testRecipient(
                    getenv('WEB_DEV_SMTP_MODE'), getenv('WEB_DEV_SMTP_TEST_RECIPIENT')
                ) : '';
            $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
            $smtp = (new \Prisma\Sif\Service\DiscountSecretaryLegacySmtpProfile())
                ->resolve($web, $environment);
            $smtp['dev_test_recipient'] = $qa;
            $smtp['timeout_seconds'] = '15';
        } else {
            // Preserve PRE/PROD configuration; their WEB.params credential
            // source has not been approved for this worker.
            $smtp = [
                'host' => getenv('SIF_SMTP_HOST') ?: '',
                'port' => getenv('SIF_SMTP_PORT') ?: '587',
                'security' => getenv('SIF_SMTP_ENCRYPTION') ?: 'tls',
                'username' => getenv('SIF_SMTP_USERNAME') ?: '',
                'password' => getenv('SIF_SMTP_PASSWORD') ?: '',
                'from_email' => getenv('SIF_SMTP_FROM_EMAIL') ?: '',
                'from_name' => getenv('SIF_SMTP_FROM_NAME') ?: 'SIF PrisMa',
                'timeout_seconds' => getenv('SIF_SMTP_TIMEOUT') ?: '15',
                'dev_test_recipient' => '',
            ];
        }
        $smtp['env'] = $environment;
        $smtp['reply_to'] = 'suport.informatic@prisma.cat';
    }

    $phase = 'SIF_DATABASE';
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $phase = 'SMTP_TRANSPORT';
    $transport = $dryRun ? null : new \Prisma\Sif\Service\NotificationPhpMailerTransport($smtp);
    // Diagnose each dependency separately. A partial FTP upload must be
    // distinguishable from an invalid SMTP configuration or SQL failure.
    // No mail is queued or sent during any of these checks.
    $phase = 'INCIDENT_NOTIFIER_CLASS';
    try {
        // PSR autoload can throw while requiring a present but malformed PHP
        // source file. This is different from an absent class. Never log
        // getMessage(), file names or source lines from the exception.
        $notifierLoaded = class_exists(\Prisma\Sif\Service\AeatIncidentMailNotifier::class);
    } catch (\ParseError $loadError) {
        $phase = 'INCIDENT_NOTIFIER_PARSE';
        throw $loadError;
    } catch (\TypeError $loadError) {
        $phase = 'INCIDENT_NOTIFIER_TYPE';
        throw $loadError;
    } catch (\Error $loadError) {
        $phase = 'INCIDENT_NOTIFIER_LINK';
        throw $loadError;
    } catch (\Throwable $loadError) {
        $phase = 'INCIDENT_NOTIFIER_AUTOLOAD_EXCEPTION';
        throw $loadError;
    }
    if (!$notifierLoaded) {
        $phase = is_file($root . '/src/Service/AeatIncidentMailNotifier.php')
            ? 'INCIDENT_NOTIFIER_CLASS_LOAD' : 'INCIDENT_NOTIFIER_FILE_MISSING';
        throw new \RuntimeException('AEAT incident notifier dependency unavailable');
    }
    $phase = 'OUTBOX_REPOSITORY_SETUP';
    $outbox = new \Prisma\Sif\Repository\NotificationOutboxRepository(
        new \Prisma\Sif\Domain\UuidGenerator()
    );
    $phase = 'DELIVERY_SERVICE_SETUP';
    $delivery = new \Prisma\Sif\Service\NotificationOutboxDeliveryService(
        new \Prisma\Sif\Domain\UuidGenerator()
    );
    $phase = 'INCIDENT_NOTIFIER_SETUP';
    $worker = new \Prisma\Sif\Service\AeatIncidentMailNotifier(
        $db, $outbox, $delivery, $transport, $environment
    );
    // Without durable reporting, do not initiate a mail delivery.
    $phase = 'RESULT_RECORDER';
    if (!$recorder::arm($root, $role)) {
        throw new \RuntimeException('AEAT_INCIDENT_MAIL_REPORT_UNAVAILABLE');
    }
    $armed = true;
    $phase = 'NOTIFICATION_PROCESS';
    $plan = $worker->planBatch(25, $dryRun);
    $closures = $plan['ok'] ? $worker->planResolvedBatch(25, $dryRun)
        : ['ok' => false, 'results' => []];
    $send = $plan['ok'] && $closures['ok']
        ? $worker->deliverBatch(100, !$dryRun)
        : ['ok' => false, 'results' => []];

    // Operational machine output only. Never echo SMTP errors, recipient
    // addresses, certificates, XML, invoice payloads or credentials.
    echo json_encode([
        'ok' => ($plan['ok'] && $closures['ok'] && $send['ok']),
        'mode' => $dryRun ? 'DRY_RUN' : 'SMTP',
        'planned' => count($plan['results']),
        'resolved_planned' => count($closures['results']),
        'delivery_checked' => count($send['results']),
        'plan' => $plan['results'],
        'resolutions' => $closures['results'],
        'delivery' => $send['results'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(($plan['ok'] && $closures['ok'] && $send['ok']) ? 0 : 1);
} catch (\Throwable $error) {
    // Exact, code-owned transport constructor messages only. Never persist
    // raw error text, PDO/SMTP exceptions, paths, email addresses or secrets.
    $reason = 'AEAT_INCIDENT_MAIL_' . $phase . '_FAILED';
    if ($phase === 'SMTP_TRANSPORT') {
        $reason = match ($error->getMessage()) {
            'Private PHPMailer source is unavailable' => 'AEAT_INCIDENT_MAIL_PHPMAILER_FILES_MISSING',
            'SIF SMTP settings incomplete: host' => 'AEAT_INCIDENT_MAIL_SMTP_HOST_MISSING',
            'SIF SMTP settings incomplete: username' => 'AEAT_INCIDENT_MAIL_SMTP_USERNAME_MISSING',
            'SIF SMTP settings incomplete: password' => 'AEAT_INCIDENT_MAIL_SMTP_PASSWORD_MISSING',
            'SIF SMTP settings incomplete: from_email' => 'AEAT_INCIDENT_MAIL_SMTP_FROM_MISSING',
            'Notification SMTP sender is invalid' => 'AEAT_INCIDENT_MAIL_SMTP_FROM_INVALID',
            'SIF DEV SMTP test recipient is required' => 'AEAT_INCIDENT_MAIL_SMTP_QA_RECIPIENT_INVALID',
            'Notification SMTP TLS mode is invalid' => 'AEAT_INCIDENT_MAIL_SMTP_TLS_INVALID',
            'Real SMTP prohibited outside explicit PAY environments' => 'AEAT_INCIDENT_MAIL_SMTP_ENV_DENIED',
            default => $error instanceof \Error
                ? 'AEAT_INCIDENT_MAIL_SMTP_DEPENDENCY_LOAD_FAILED'
                : 'AEAT_INCIDENT_MAIL_SMTP_TRANSPORT_FAILED',
        };
    }
    if ($recorder !== null && !$armed) {
        $recorder::blocked($root, $role, $reason);
    } elseif ($armed) {
        // Shutdown journal captures this bounded machine result.
        echo json_encode(['ok' => false, 'status' => 'ERROR', 'reason' => $reason],
            JSON_UNESCAPED_SLASHES), PHP_EOL;
    }
    fwrite(STDERR, "AEAT_INCIDENT_MAIL_WORKER_BLOCKED_CHECK_PRIVATE_EVIDENCE phase=" . $phase . PHP_EOL);
    exit(1);
}
