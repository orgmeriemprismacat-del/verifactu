<?php
declare(strict_types=1);

/**
 * Purely read-only Comvive CLI QA readiness check.
 * No mail send/claim/mutation method is referenced by this class.
 */
final class IntranetPendingNoticeQaPreflight
{
    public static function inspect(): array
    {
        // Reject HTTP before touching private configuration. CLI cron jobs may
        // not inherit SIF_ENV: load the private INI before checking the mode.
        if (PHP_SAPI !== 'cli') {
            throw new RuntimeException('INTRA_NOTICE_PREFLIGHT_CLI_DEV_REQUIRED',503);
        }
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV') !== 'development') {
            throw new RuntimeException('INTRA_NOTICE_PREFLIGHT_CLI_DEV_REQUIRED',503);
        }
        require_once __DIR__ . '/IntranetPendingNoticeQaMailTransport.php';
        require_once __DIR__ . '/IntranetPendingNoticeQaWorkerConnection.php';
        // Both delivery flags may remain OFF for this read-only inspection.
        IntranetPendingNoticeQaMailTransport::preflight(true);
        if (!extension_loaded('pdo_mysql') || !extension_loaded('mysqli')) {
            throw new RuntimeException('INTRA_QA_REQUIRED_PHP_DRIVERS_MISSING',503);
        }
        // This connection validates target DB, strict table shape, unique
        // idempotency key, QA enums, binary collations and visible triggers.
        $db = IntranetPendingNoticeQaWorkerConnection::connect(true);
        $sqlStudent = "SELECT COUNT(*) FROM intra_pending_course_notice_outbox
            WHERE STUDENT_STATUS='QUEUED' AND STUDENT_ATTEMPTS=0";
        $sqlCopy = "SELECT COUNT(*) FROM intra_pending_course_notice_outbox
            WHERE STUDENT_STATUS='QA_SENT'
                AND SECRETARIA_STATUS='QA_QUEUED' AND SECRETARIA_ATTEMPTS=0";
        $student = $db->query($sqlStudent)->fetchColumn();
        $secretaria = $db->query($sqlCopy)->fetchColumn();
        if ((!is_string($student) && !is_int($student))
            || (!is_string($secretaria) && !is_int($secretaria))
            || !ctype_digit((string)$student) || !ctype_digit((string)$secretaria)) {
            throw new RuntimeException('INTRA_QA_PREFLIGHT_COUNTS_INVALID',503);
        }
        return [
            'queued_students'=>(int)$student,
            'queued_secretaria_copies'=>(int)$secretaria,
            'smtp_attempted'=>false,
            'db_mutated'=>false,
            'web_flag_updated'=>false,
        ];
    }

    public static function render(array $counts): string
    {
        if (!is_int($counts['queued_students'] ?? null)
            || !is_int($counts['queued_secretaria_copies'] ?? null)
            || $counts['queued_students'] < 0
            || $counts['queued_secretaria_copies'] < 0
            || ($counts['smtp_attempted'] ?? null)!==false
            || ($counts['db_mutated'] ?? null)!==false
            || ($counts['web_flag_updated'] ?? null)!==false) {
            throw new RuntimeException('INTRA_QA_PREFLIGHT_UNVERIFIED',503);
        }
        return "INTRA_NOTICE_QA_PREFLIGHT_OK\n"
            . 'QUEUED_STUDENT_NOTICES ' . $counts['queued_students'] . "\n"
            . 'QUEUED_QA_SECRETARIA_COPIES ' . $counts['queued_secretaria_copies'] . "\n"
            . "SMTP_NOT_CALLED\nDB_NOT_MUTATED\nWEB_FLAG_UPDATED NO\n"
            . "DELIVERY_FLAGS_CAN_REMAIN_DISABLED YES\n";
    }
}
