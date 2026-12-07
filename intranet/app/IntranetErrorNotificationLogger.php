<?php
declare(strict_types=1);
require_once __DIR__ . '/ApplicationErrorNotificationJournal.php';

/** Queue only; neither MySQL nor network/SMTP is used during an error response. */
final class IntranetErrorNotificationLogger
{
    public static function record(string $code): void
    {
        if (getenv('SIF_ENV') !== 'development' || getenv('INTRA_ERROR_NOTIFICATIONS_ENABLED') !== '1') return;
        if (PHP_SAPI !== 'cli' && ($_SERVER['HTTP_HOST'] ?? '') !== 'intranet-dev.prisma.cat') return;
        try {
            ApplicationErrorNotificationJournal::append(dirname(__DIR__), $code, 'MEDIUM');
        } catch (Throwable $ignored) {
            error_log('INTRA_ERROR_NOTIFICATION_JOURNAL_UNAVAILABLE');
        }
    }
}
