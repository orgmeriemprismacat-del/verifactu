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
}
