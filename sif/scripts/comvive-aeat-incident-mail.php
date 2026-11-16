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
 * Last execution is recorded privately as private/logs/aeat-incident-mail-last.json.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

// Arm the existing private Comvive journal BEFORE loading configuration: a
// missing secret or broken SMTP profile must leave a useful file for FTP users.
$root = dirname(__DIR__);
$role = 'AEAT_INCIDENT_MAIL';
$recorder = null;
$armed = false;
$phase = 'RECORDER_BOOTSTRAP';

try {
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    if (!$recorder::arm($root, $role)) {
        throw new \RuntimeException('AEAT incident private result journal unavailable');
    }
    $armed = true;
    $phase = 'ARGUMENTS';
    $args = array_slice($argv ?? ($_SERVER['argv'] ?? []), 1);
    if ($args !== [] && $args !== ['--dry-run']) {
        throw new \InvalidArgumentException('AEAT incident CLI arguments invalid');
    }
    $dryRun = $args === ['--dry-run'];

    $phase = 'CONFIG_BOOTSTRAP';
    require $root . '/src/autoload.php';
    $config = require $root . '/config/sif.php';

    $environment = (string) ($config['env'] ?? '');
    if (!$dryRun) {
        if (getenv('SIF_AEAT_INCIDENT_MAIL_ENABLED') !== '1') {
            echo json_encode(['ok' => true, 'status' => 'DISABLED',
                'environment' => $environment, 'mode' => 'OFF'], JSON_THROW_ON_ERROR), PHP_EOL;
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
        if ($environment === 'development') {
            $qa = \Prisma\Sif\Service\AeatIncidentDevMailPolicy::testRecipient(
                getenv('WEB_DEV_SMTP_MODE'),
                getenv('WEB_DEV_SMTP_TEST_RECIPIENT')
            );
            $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
            $smtp = (new \Prisma\Sif\Service\DiscountSecretaryLegacySmtpProfile())
                ->resolve($web, 'development');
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
    $worker = new \Prisma\Sif\Service\AeatIncidentMailNotifier(
        $db,
        new \Prisma\Sif\Repository\NotificationOutboxRepository(
            new \Prisma\Sif\Domain\UuidGenerator()
        ),
        new \Prisma\Sif\Service\NotificationOutboxDeliveryService(
            new \Prisma\Sif\Domain\UuidGenerator()
        ),
        $transport,
        $environment
    );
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
        'environment' => $environment,
        'planned' => count($plan['results']),
        'resolved_planned' => count($closures['results']),
        'delivery_checked' => count($send['results']),
        'plan' => $plan['results'],
        'resolutions' => $closures['results'],
        'delivery' => $send['results'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(($plan['ok'] && $closures['ok'] && $send['ok']) ? 0 : 1);
} catch (\Throwable) {
    // The private reporter redacts the machine result to a few safe codes.
    // Never emit exception messages, SMTP credentials, SQL or invoice data.
    $reason = match ($phase) {
        'ARGUMENTS' => 'INVALID_ARGUMENTS',
        'CONFIG_BOOTSTRAP' => 'CONFIG_BOOTSTRAP_FAILED',
        'SMTP_SOURCE' => 'SMTP_SOURCE_UNAVAILABLE',
        'SIF_DATABASE' => 'SIF_DATABASE_UNAVAILABLE',
        'SMTP_TRANSPORT' => 'SMTP_TRANSPORT_UNAVAILABLE',
        'NOTIFICATION_PROCESS' => 'NOTIFICATION_PROCESS_FAILED',
        default => 'WORKER_SETUP_FAILED',
    };
    if ($armed) {
        echo json_encode([
            'ok' => false, 'status' => 'BLOCKED',
            'environment' => in_array($environment ?? null,
                ['development', 'preproduction', 'production', 'test'], true)
                ? $environment : 'unknown',
            'stage' => $phase, 'reason' => $reason,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    } elseif ($recorder !== null) {
        // If the private directory cannot be written this also fails closed,
        // before reading incidents or opening SMTP.
        $recorder::blocked($root, $role, 'PRIVATE_REPORT_UNAVAILABLE');
    }
    fwrite(STDERR, "AEAT_INCIDENT_MAIL_WORKER_BLOCKED_CHECK_PRIVATE_EVIDENCE phase=" . $phase . PHP_EOL);
    exit(1);
}
