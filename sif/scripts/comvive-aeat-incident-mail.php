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
 * redirected to SIF_DEV_SMTP_TEST_RECIPIENT by NotificationPhpMailerTransport.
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

try {
    require dirname(__DIR__) . '/src/autoload.php';
    $config = require dirname(__DIR__) . '/config/sif.php';

    $environment = (string) ($config['env'] ?? '');
    if (!$dryRun) {
        if (getenv('SIF_AEAT_INCIDENT_MAIL_ENABLED') !== '1') {
            echo json_encode(['ok' => true, 'status' => 'DISABLED'], JSON_THROW_ON_ERROR), PHP_EOL;
            exit(0);
        }
        if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
            || !in_array($environment, ['development', 'preproduction', 'production'], true)) {
            throw new \RuntimeException('AEAT incident SMTP cannot be enabled here');
        }
        if (in_array($environment, ['preproduction', 'production'], true)
            && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1') {
            throw new \RuntimeException('AEAT incident mail release gate is closed');
        }
    }

    $phase = 'SMTP_SOURCE';
    // Only operational flags and DEV QA recipient live in the private runtime.
    // Reuse WEB.params/autentificacioSecretaria for DEV SMTP credentials,
    // exactly like the existing USOC and discount-notice workers. No fallback
    // to SIF_SMTP_* if the active WEB profile is absent or inconsistent.
    $smtp = null;
    if (!$dryRun) {
        if ($environment === 'development') {
            $qa = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
            if (filter_var($qa, FILTER_VALIDATE_EMAIL) === false
                || strpbrk($qa, "\r\n\0") !== false
                || !\Prisma\Sif\Service\CourseLegacyNoticePolicy::webRuntimeQaCompatible(
                    getenv('WEB_DEV_SMTP_MODE'),
                    getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),
                    $qa
                )) {
                throw new \RuntimeException('AEAT incident DEV QA SMTP policy unavailable');
            }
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
        'planned' => count($plan['results']),
        'resolved_planned' => count($closures['results']),
        'delivery_checked' => count($send['results']),
        'plan' => $plan['results'],
        'resolutions' => $closures['results'],
        'delivery' => $send['results'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(($plan['ok'] && $closures['ok'] && $send['ok']) ? 0 : 1);
} catch (\Throwable) {
    // Stable phase only; never expose SMTP, SQL, source or recipient details.
    fwrite(STDERR, "AEAT_INCIDENT_MAIL_WORKER_BLOCKED_CHECK_PRIVATE_EVIDENCE phase=" . $phase . PHP_EOL);
    exit(1);
}
