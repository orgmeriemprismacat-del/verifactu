<?php
declare(strict_types=1);

require_once __DIR__ . '/../PrismaWebLayout.php';

/**
 * Best-effort legacy WEB diagnostics. A logging failure must never replace
 * the original page error. The file lives outside the public DocumentRoot.
 */
final class LegacyWebErrorLogger
{
    public static function record(
        string $severity,
        string $detail,
        string $url,
        ?string $fileOverride = null,
        ?callable $fallback = null
    ): void {
        if (getenv('WEB_ERROR_NOTIFICATIONS_ENABLED') === '1' && getenv('SIF_ENV') === 'development') {
            try {
                if (!is_file(__DIR__ . '/WebErrorNotificationLogger.php')
                    || !is_file(__DIR__ . '/ApplicationErrorNotificationJournal.php')) {
                    throw new RuntimeException('Notification hook dependency unavailable');
                }
                require_once __DIR__ . '/WebErrorNotificationLogger.php';
                WebErrorNotificationLogger::record($severity, $detail);
            } catch (Throwable $ignored) {
                error_log('WEB_ERROR_NOTIFICATION_HOOK_UNAVAILABLE');
            }
        }
        $clean = static function (string $value): string {
            return substr((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value), 0, 512);
        };
        $entry = (new DateTimeImmutable())->format('d/m/Y H:i:s')
            . '; ' . $clean($severity) . '. ' . $clean($detail)
            . '; ' . $clean($url) . "\n";
        $file = $fileOverride ?? PrismaWebLayout::path('logsWeb/error-log-web.txt');

        // This directory is deliberately not created under public/ or as part
        // of the source release. Hosts without a writable private log folder
        // must still render the intended user-facing error response.
        if (is_dir(dirname($file)) && @file_put_contents($file, $entry, FILE_APPEND | LOCK_EX) !== false) {
            return;
        }

        $message = 'WEB_PRIVATE_LOG_UNAVAILABLE; ' . trim($entry);
        if ($fallback !== null) {
            $fallback($message);
        } else {
            error_log($message);
        }
    }

    /**
     * Keep the diagnostic for an original PHP Throwable on a private path.
     * The public response must never expose SQL or runtime stack traces.
     */
    public static function recordThrowable(
        string $scope,
        Throwable $error,
        string $url,
        ?string $fileOverride = null,
        ?callable $fallback = null
    ): void {
        try {
            $source = basename(str_replace('\\', '/', $error->getFile()));
            $sqlstate = $error instanceof mysqli_sql_exception
                ? ' sqlstate=' . $error->getSqlState() : '';
            $detail = $scope
                . ' class=' . get_class($error)
                . ' code=' . (int) $error->getCode()
                . ' source=' . $source . ':' . (int) $error->getLine()
                . $sqlstate
                . ' message=' . substr($error->getMessage(), 0, 180);
            self::record('Exception', $detail, $url, $fileOverride, $fallback);
        } catch (Throwable $loggingFailure) {
            // A logging problem must not replace the original exception.
            error_log('WEB_THROWABLE_DIAGNOSTICS_UNAVAILABLE');
        }
    }
}
