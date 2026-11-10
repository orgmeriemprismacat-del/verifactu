<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Private Comvive/FTP heartbeat; never stores customer identities or raw SQL. */
final class CourseFiscalInvoiceRunRecorder
{
    public static function write(string $root, array $report): bool
    {
        try {
            $real = realpath($root);
            if (!is_string($real) || $real === '') return false;
            $private = $real . '/private';
            if (!is_dir($private) || is_link($private) || realpath($private) !== $private) return false;
            $dir = $private . '/logs';
            if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) return false;
            if (is_link($dir) || realpath($dir) !== $dir) return false;
            $path = $dir . '/course-fiscal-mail-last.json';
            if (is_link($path)) return false;
            // Only fixed, bounded telemetry fields. Any new data is rejected
            // rather than accidentally retaining payer/fiscal/customer data.
            $allowed = [
                'checked_at_utc','environment','mode','status','ok','error_code',
                'scanned','eligible','queued','recipient_review','aeat_review',
                'pdf_review','outbox_pending','outbox_sent','outbox_sending',
                'outbox_failed','aeat_queue_pending','aeat_queue_review',
                'document_job_pending',
            ];
            foreach ($report as $field => $value) {
                if (!in_array($field, $allowed, true)
                    || (!is_string($value) && !is_int($value) && !is_bool($value))) {
                    return false;
                }
            }
            $bytes = json_encode(
                $report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
            ) . "\n";
            $temp = $dir . '/.course-fiscal-mail-' . bin2hex(random_bytes(8)) . '.tmp';
            $handle = @fopen($temp, 'x');
            if ($handle === false) return false;
            try {
                if (!@chmod($temp, 0600) || @fwrite($handle, $bytes) !== strlen($bytes)
                    || !@fflush($handle)) return false;
                fclose($handle);
                $handle = null;
                return @rename($temp, $path);
            } finally {
                if (is_resource($handle)) fclose($handle);
                if (is_file($temp)) @unlink($temp);
            }
        } catch (\Throwable) {
            return false;
        }
    }
}
