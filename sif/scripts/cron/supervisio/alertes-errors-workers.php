<?php

declare(strict_types=1);

/**
 * Comvive private supervisor for readable /scripts/cron worker JSON journals.
 *
 * Schedule this as ONE additional PHP-file cron (e.g. every five minutes).
 * No browser endpoint, no arguments, no changes to existing worker schedules.
 * OFF by default. Explicit opt-in: SIF_WORKER_ALERT_ENABLED=1 and a private
 * SIF_WORKER_ALERT_TO address. No payment/fiscal/AEAT operations.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
    }
    exit(1);
}

$root = dirname(__DIR__, 3);
try {
    require_once $root . '/src/autoload.php';
    $config = require $root . '/config/sif.php';
    $environment = (string) ($config['env'] ?? '');
    if (!in_array($environment, ['development', 'preproduction', 'production'], true)
        || $environment !== (string) getenv('SIF_ENV')) {
        throw new \RuntimeException('WORKER_ALERT_ENV_INVALID');
    }
    if (getenv('SIF_WORKER_ALERT_ENABLED') !== '1') {
        echo json_encode(['ok' => true, 'status' => 'DISABLED'], JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }

    $recipient = trim((string) (getenv('SIF_WORKER_ALERT_TO') ?: ''));
    if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        || strlen($recipient) > 254 || strpbrk($recipient, "\r\n\0") !== false) {
        throw new \RuntimeException('WORKER_ALERT_RECIPIENT_INVALID');
    }
    $expected = \Prisma\Sif\Service\CronWorkerAlertMonitor::parseExpected(
        (string) (getenv('SIF_WORKER_ALERT_EXPECTED') ?: '')
    );

    $minutes = static function (string $key, int $default, int $min, int $max): int {
        $raw = getenv($key);
        if ($raw === false || $raw === '') {
            return $default;
        }
        if (!ctype_digit($raw) || (int) $raw < $min || (int) $raw > $max) {
            throw new \RuntimeException('WORKER_ALERT_INTERVAL_INVALID');
        }
        return (int) $raw;
    };
    $cooldown = $minutes('SIF_WORKER_ALERT_COOLDOWN_MINUTES', 360, 15, 1440) * 60;
    $stalled = $minutes('SIF_WORKER_ALERT_STALE_MINUTES', 20, 5, 240) * 60;

    // Resolve the original Secretaria profile only when there are failures to notify.
    $send = static function (array $events) use ($environment, $recipient, $config): void {
        try {
            $smtp = \Prisma\Sif\Service\WorkerSmtpProfile::resolve($config, 'WORKER_ALERT');
        } catch (\Throwable $error) {
            $reason = $error->getMessage();
            if (!in_array($reason, ['WEB_RUNTIME_MISMATCH','WEB_READER_INVALID','PROFILE_NOT_FOUND',
                'MULTIPLE_ACTIVE_PROFILES','PROFILE_INVALID','PROFILE_QUERY_FAILED','SOURCE_READ_FAILED',
                'CRON_WEB_READER_CONTEXT','CRON_WEB_READER_CONFIG','CRON_WEB_READER_CONNECTION','CRON_WEB_READER_READ_ONLY'], true)) {
                $reason = 'SOURCE_READ_FAILED';
            }
            throw new \RuntimeException('WORKER_ALERT_SMTP_' . $reason);
        }
        $smtp['env'] = $environment;
        // In DEV the destination is the explicitly configured private
        // operations mailbox; it is never taken from a job/customer payload.
        $smtp['dev_test_recipient'] = $environment === 'development' ? $recipient : '';
        $smtp['timeout_seconds'] = '15';

        $date = new \DateTimeZone('Europe/Madrid');
        $lines = [
            'Alerta tecnica dels workers de PrisMa',
            'Entorn: ' . $environment,
            'Incidencies noves o repetides despres del periode de recordatori: ' . count($events),
            '',
        ];
        foreach ($events as $event) {
            $at = (new \DateTimeImmutable($event['at']))
                ->setTimezone($date)->format('d/m/Y H:i:s T');
            $lines[] = '- Worker: ' . $event['worker'];
            $lines[] = '  Moment: ' . $at;
            $lines[] = '  Estat: ' . $event['status'];
            $lines[] = '  Codi: ' . $event['code'];
            if ($event['detail'] !== '') {
                $lines[] = '  Resum: ' . $event['detail'];
            }
            $lines[] = '  Informe privat: ' . $event['file'];
            $lines[] = '';
        }
        $lines[] = 'Els informes es troben a htdocs/private/logs/ de PAY.';
        $lines[] = 'Aquest avís no confirma cap operació fiscal ni cap enviament a l’AEAT.';
        $plain = implode("\n", $lines);
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head>'
            . '<body style="font:15px/1.6 Arial,sans-serif;color:#26384d">'
            . '<h2 style="color:#285691">Alerta tècnica dels workers de PrisMa</h2>'
            . '<pre style="white-space:pre-wrap;font:14px/1.6 Arial,sans-serif">'
            . htmlspecialchars($plain, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</pre></body></html>';

        try {
            $transport = new \Prisma\Sif\Service\NotificationPhpMailerTransport($smtp);
        } catch (\Throwable) {
            throw new \RuntimeException('WORKER_ALERT_SMTP_TRANSPORT_SETUP_FAILED');
        }
        $transport->send([
            'to' => $recipient,
            'subject' => '[ALERTA WORKERS] ' . count($events) . ' incidencia(es) · '
                . strtoupper($environment),
            'text' => $plain,
            'html' => $html,
            'attachments' => [],
            'archive_payment_copy' => false,
        ], 'cron-worker-alert-' . $environment . '-'
            . hash('sha256', implode('|', array_column($events, 'file')))
            . '-' . gmdate('YmdHis'));
    };

    $result = \Prisma\Sif\Service\CronWorkerAlertMonitor::run(
        $root, time(), $send, $expected, $cooldown, $stalled, $environment
    );
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($result['ok'] === true ? 0 : 1);
} catch (\Throwable) {
    // Never print SMTP credentials, PHP exception text, paths or job payloads.
    fwrite(STDERR, "WORKER_ALERT_MONITOR_BLOCKED_OR_FAILED\n");
    exit(1);
}
