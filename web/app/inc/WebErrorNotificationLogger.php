<?php
declare(strict_types=1);
require_once __DIR__ . '/ApplicationErrorNotificationJournal.php';

final class WebErrorNotificationLogger
{
    public static function record(string $severity, string $detail): void
    {
        if (getenv('SIF_ENV') !== 'development' || getenv('WEB_ERROR_NOTIFICATIONS_ENABLED') !== '1') return;
        // The generated PAY checkout must not publish WEB diagnostics.
        if (basename(dirname(__DIR__)) !== 'app') return;
        if (PHP_SAPI !== 'cli' && ($_SERVER['HTTP_HOST'] ?? '') !== 'web-dev.prisma.cat') return;
        if (!in_array($severity, ['Error','Exception'], true)) return;
        // Free-form diagnostic text stays in the original private log only.
        $code = preg_match('/^[0-9]{1,6}$/D', $detail) === 1 ? $detail : 'RUNTIME_ERROR';
        try {
            ApplicationErrorNotificationJournal::append(dirname(__DIR__, 2), $code, $severity === 'Exception' ? 'HIGH' : 'MEDIUM');
        } catch (Throwable $ignored) {
            error_log('WEB_ERROR_NOTIFICATION_JOURNAL_UNAVAILABLE');
        }
    }
}
