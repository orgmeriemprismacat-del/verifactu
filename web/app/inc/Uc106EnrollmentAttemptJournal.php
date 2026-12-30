<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


interface Uc106EnrollmentAttemptJournalContract
{
    public function start(string $lockKey): string;
    public function reserved(string $attemptId, int $idpag): void;
    public function persisted(string $attemptId, string $lockKey, int $enrollmentId): void;
    public function review(string $attemptId, string $errorKind): void;
}

final class Uc106EnrollmentJournalFailure extends RuntimeException
{
    public function __construct(Throwable $primary, public readonly Throwable $journalFailure)
    {
        parent::__construct('UC106_JOURNAL_FAILED_AFTER_ERROR', 0, $primary);
    }
}

/**
 * Operational journal, never a fiscal ledger or proof of email delivery.
 * Each operation uses a NEW connection: STARTED survives writer rollback/loss.
 * No secrets, names, documents, addresses, email bodies or bearer tokens stored.
 */
final class Uc106EnrollmentAttemptJournal implements Uc106EnrollmentAttemptJournalContract
{
    public function __construct(private string $database) {}

    public function start(string $lockKey): string
    {
        self::assertLockKey($lockKey);
        return $this->withConnection(function (mysqli $db) use ($lockKey): string {
            $attempt = bin2hex(random_bytes(16));
            $stmt = $db->prepare(
                "INSERT INTO course_enrollment_attempt_journal
                 (ATTEMPT_ID, ACADEMIC_LOCK_KEY, STATE, CREATED_AT, UPDATED_AT)
                 VALUES (?, ?, 'STARTED', UTC_TIMESTAMP(), UTC_TIMESTAMP())"
            );
            if (!$stmt) throw new RuntimeException('UC106_JOURNAL_PREPARE_FAILED');
            try {
                if (!$stmt->bind_param('ss', $attempt, $lockKey) || !$stmt->execute()
                    || $stmt->affected_rows !== 1) {
                    throw new RuntimeException('UC106_JOURNAL_START_FAILED');
                }
            } finally { $stmt->close(); }
            return $attempt;
        });
    }

    public function persisted(string $attemptId, string $lockKey, int $enrollmentId): void
    {
        self::assertAttempt($attemptId);
        self::assertLockKey($lockKey);
        if ($enrollmentId <= 0) throw new RuntimeException('UC106_JOURNAL_INVALID_ENROLLMENT');
        $this->withConnection(function (mysqli $db) use ($attemptId, $lockKey, $enrollmentId): void {
            // Read AFTER the writer's commit, on the independent connection.
            $stmt = $db->prepare('SELECT IDPAG, DNI, CURS, ANY, MES FROM inscripcions WHERE ID = ?');
            if (!$stmt) throw new RuntimeException('UC106_JOURNAL_SOURCE_PREPARE_FAILED');
            try {
                if (!$stmt->bind_param('i', $enrollmentId) || !$stmt->execute()
                    || !$stmt->store_result() || $stmt->num_rows !== 1
                    || !$stmt->bind_result($idpag, $dni, $curs, $year, $month) || !$stmt->fetch()) {
                    throw new RuntimeException('UC106_JOURNAL_COMMIT_NOT_VISIBLE');
                }
            } finally { $stmt->close(); }
            $key = Uc107EnrollmentMutex::normalize([
                'dni' => $dni, 'curs' => $curs, 'any' => $year, 'mes' => $month,
            ]);
            if (Uc107EnrollmentMutex::lockName($key, $this->database) !== $lockKey
                || !is_numeric($idpag) || (int) $idpag <= 0
                || (string) (int) $idpag !== (string) $idpag) {
                throw new RuntimeException('UC106_JOURNAL_SOURCE_MISMATCH');
            }
            $idpag = (int) $idpag;
            $stmt = $db->prepare(
                "UPDATE course_enrollment_attempt_journal
                 SET STATE='PERSISTED', ID_INSC=?, IDPAG=?, UPDATED_AT=UTC_TIMESTAMP()
                 WHERE ATTEMPT_ID=? AND ACADEMIC_LOCK_KEY=? AND STATE='STARTED' AND IDPAG=?"
            );
            if (!$stmt) throw new RuntimeException('UC106_JOURNAL_COMMIT_PREPARE_FAILED');
            try {
                if (!$stmt->bind_param('iissi', $enrollmentId, $idpag, $attemptId, $lockKey, $idpag)
                    || !$stmt->execute() || $stmt->affected_rows !== 1) {
                    throw new RuntimeException('UC106_JOURNAL_COMMIT_NOT_RECORDED');
                }
            } finally { $stmt->close(); }
        });
    }

    public function reserved(string $attemptId, int $idpag): void
    {
        self::assertAttempt($attemptId);
        if ($idpag <= 0) throw new RuntimeException('UC106_JOURNAL_INVALID_IDPAG');
        $this->withConnection(function (mysqli $db) use ($attemptId, $idpag): void {
            $stmt = $db->prepare(
                "UPDATE course_enrollment_attempt_journal SET IDPAG=?, UPDATED_AT=UTC_TIMESTAMP()
                 WHERE ATTEMPT_ID=? AND STATE='STARTED' AND IDPAG IS NULL"
            );
            if (!$stmt) throw new RuntimeException('UC106_JOURNAL_RESERVATION_PREPARE_FAILED');
            try {
                if (!$stmt->bind_param('is', $idpag, $attemptId) || !$stmt->execute()
                    || $stmt->affected_rows !== 1) {
                    throw new RuntimeException('UC106_JOURNAL_RESERVATION_FAILED');
                }
            } finally { $stmt->close(); }
        });
    }

    public static function requireMailConfirmed(object $mail): void
    {
        // Preserve the explicitly configured DEV mock, without calling it a
        // delivery. Never accept mock markers in PRE/PROD or normal SMTP.
        if (strtolower(trim((string) getenv('SIF_ENV'))) === 'development'
            && strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE'))) === 'mock'
            && method_exists($mail, 'enviat') && $mail->enviat() === false
            && method_exists($mail, 'obtenirError') && $mail->obtenirError() === 'DEV_SMTP_MOCK_NOT_SENT') {
            return;
        }
        if (!method_exists($mail, 'enviat') || $mail->enviat() !== true) {
            // Unknown/false SMTP result must not be presented as success.
            $reason = method_exists($mail, 'obtenirMotiuError') ? $mail->obtenirMotiuError() : null;
            $safeReasons = ['SMTP_AUTH_REFUSED','SMTP_ENVELOPE_SENDER_REFUSED','SMTP_RECIPIENT_REFUSED',
                'SMTP_DATA_UNCONFIRMED','SMTP_CONNECT_OR_TLS_FAILED','SMTP_ADDRESS_INVALID',
                'SMTP_MESSAGE_INVALID','SMTP_UNCONFIRMED'];
            $detail = in_array($reason, $safeReasons, true) ? new RuntimeException($reason) : null;
            throw new RuntimeException('UC106_SMTP_UNCONFIRMED', 0, $detail);
        }
    }

    public function review(string $attemptId, string $errorKind): void
    {
        self::assertAttempt($attemptId);
        // Only exception CLASS, never its message, payload or stack trace.
        if (preg_match('/^[A-Za-z_\\\\][A-Za-z0-9_\\\\]{0,189}$/D', $errorKind) !== 1) {
            $errorKind = 'Throwable';
        }
        $this->withConnection(function (mysqli $db) use ($attemptId, $errorKind): void {
            $stmt = $db->prepare(
                "UPDATE course_enrollment_attempt_journal
                 SET STATE='REVIEW_REQUIRED', ERROR_KIND=?, UPDATED_AT=UTC_TIMESTAMP()
                 WHERE ATTEMPT_ID=?"
            );
            if (!$stmt) throw new RuntimeException('UC106_JOURNAL_REVIEW_PREPARE_FAILED');
            try {
                if (!$stmt->bind_param('ss', $errorKind, $attemptId) || !$stmt->execute()) {
                    throw new RuntimeException('UC106_JOURNAL_REVIEW_FAILED');
                }
            } finally { $stmt->close(); }
        });
    }

    private function withConnection(callable $work): mixed
    {
        require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
        require_once PrismaWebLayout::path('inc/WebDevEnrollmentWriter.php');
        $config = WebDevEnrollmentWriter::settings('ENROLLMENT_JOURNAL', WebDatabaseConfig::read());
        // Do not inherit a pooled session or a caller's transaction.
        if ($config['name'] !== $this->database || str_starts_with($config['host'], 'p:')) {
            throw new RuntimeException('UC106_JOURNAL_DATABASE_MISMATCH');
        }
        $db = WebDevEnrollmentWriter::connect('ENROLLMENT_JOURNAL', $config);
        try {
            if ($db->connect_errno || !$db->set_charset('utf8mb4') || !$db->autocommit(true)) {
                throw new RuntimeException('UC106_JOURNAL_CONNECTION_FAILED');
            }
            WebDevEnrollmentWriter::assertMysqli($db,'ENROLLMENT_JOURNAL');
            $stmt = $db->prepare(
                "SELECT ENGINE FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='course_enrollment_attempt_journal'"
            );
            if (!$stmt) throw new RuntimeException('UC106_JOURNAL_SCHEMA_PREPARE_FAILED');
            try {
                if (!$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1
                    || !$stmt->bind_result($engine) || !$stmt->fetch()
                    || strcasecmp((string) $engine, 'InnoDB') !== 0) {
                    throw new RuntimeException('UC106_JOURNAL_REQUIRES_INNODB');
                }
            } finally { $stmt->close(); }
            return $work($db);
        } finally { $db->close(); }
    }

    private static function assertAttempt(string $value): void
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $value) !== 1) {
            throw new InvalidArgumentException('UC106_JOURNAL_INVALID_ATTEMPT');
        }
    }

    private static function assertLockKey(string $value): void
    {
        if (preg_match('/^uc107:reg:[a-f0-9]{54}$/D', $value) !== 1) {
            throw new InvalidArgumentException('UC106_JOURNAL_INVALID_SCOPE');
        }
    }
}

