<?php
declare(strict_types=1);
require_once __DIR__ . '/IntranetPendingNoticeDeliveryPolicy.php';
require_once __DIR__ . '/IntranetPendingNoticeOutboxSchemaGuard.php';

/**
 * Candidate postcommit projection for a REAL accepted student notice.
 * No SMTP, no automatic resend, no economic/fiscal writes. DEV only.
 * Not wired into any endpoint or cron. The future real worker must keep
 * SENT immutable and persist its actual acceptance before invoking this.
 * The caller supplies separate, minimally privileged PDO connections.
 */
final class IntranetPendingNoticeWebProjection
{
    /** Pure identity and acceptance check, also used for reconciliation. */
    public static function decision(array $receipt, array $web): string
    {
        if (!IntranetPendingNoticeDeliveryPolicy::mayMarkWebNotified([
                'student_status'=>$receipt['STUDENT_STATUS'] ?? null,
                'student_attempts'=>(int)($receipt['STUDENT_ATTEMPTS'] ?? 0),
            ])
            || !is_string($receipt['STUDENT_ACCEPTED_AT'] ?? null)
            || trim($receipt['STUDENT_ACCEPTED_AT']) === ''
            || preg_match('/^[a-f0-9]{64}$/D', (string)($receipt['IDEMPOTENCY_KEY'] ?? '')) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', (string)($receipt['RECIPIENT_SHA256'] ?? '')) !== 1) {
            throw new RuntimeException('NOTICE_REAL_ACCEPTANCE_REQUIRED', 409);
        }
        $id = (int)($receipt['ID_INSC'] ?? 0);
        $year = (int)($receipt['EDITION_YEAR'] ?? 0);
        $month = (int)($receipt['EDITION_MONTH'] ?? 0);
        $course = (string)($receipt['COURSE_CODE'] ?? '');
        $recipient = trim((string)($web['CORREU'] ?? ''));
        if ($id <= 0 || $year < 2000 || $year > 2099 || $month < 1 || $month > 12
            || preg_match('/^[A-Z0-9][A-Z0-9._-]{0,31}$/D', $course) !== 1
            || str_contains($course, '0')
            || $id !== (int)($web['ID'] ?? 0)
            || $year !== (int)($web['ANY'] ?? 0)
            || $month !== (int)($web['MES'] ?? 0)
            || $course !== strtoupper((string)($web['CURS'] ?? ''))
            || strlen($recipient) > 254 || !filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || strpbrk($recipient, "\r\n\0") !== false
            || !hash_equals($receipt['RECIPIENT_SHA256'], hash('sha256', strtolower($recipient)))) {
            throw new RuntimeException('NOTICE_WEB_PROJECTION_IDENTITY_CHANGED', 409);
        }
        $key = hash('sha256', 'PRISMA_INTRA|PENDING_COURSE|INDIVIDUAL|'
            . $id . '|' . $year . '|' . str_pad((string)$month, 2, '0', STR_PAD_LEFT)
            . '|' . $course);
        if (!hash_equals($receipt['IDEMPOTENCY_KEY'], $key)) {
            throw new RuntimeException('NOTICE_WEB_PROJECTION_KEY_CHANGED', 409);
        }
        if (!array_key_exists('correu_pendent_inici', $web)) {
            throw new RuntimeException('NOTICE_WEB_PROJECTION_FLAG_MISSING', 409);
        }
        $flag = $web['correu_pendent_inici'];
        if (in_array($flag, [1, '1'], true)) return 'ALREADY_MARKED';
        if (!in_array($flag, [null, '', 0, '0'], true)) {
            throw new RuntimeException('NOTICE_WEB_PROJECTION_FLAG_UNKNOWN', 409);
        }
        return 'MARK_REQUIRED';
    }

    /** Repeating this method after WEB commit is safe; it never sends mail. */
    public static function project(PDO $outbox, PDO $web, int $outboxId): string
    {
        if (PHP_SAPI !== 'cli' || getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_PENDING_NOTICE_WEB_PROJECTION_ENABLED') !== '1'
            || $outboxId <= 0 || $outbox === $web
            || $outbox->inTransaction() || $web->inTransaction()
            || $outbox->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('NOTICE_WEB_PROJECTION_DISABLED', 503);
        }
        IntranetPendingNoticeOutboxSchemaGuard::assertReady($outbox);
        if ($web->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev'
            || $web->query("SELECT ENGINE FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'")
                ->fetchAll(PDO::FETCH_COLUMN) !== ['InnoDB']) {
            throw new RuntimeException('NOTICE_WEB_PROJECTION_DATABASE_UNSAFE', 503);
        }
        // Read a committed, immutable SENT receipt on the outbox primary.
        $stmt = $outbox->prepare('SELECT IDEMPOTENCY_KEY,ID_INSC,COURSE_CODE,EDITION_YEAR,EDITION_MONTH,'
            . 'RECIPIENT_SHA256,STUDENT_STATUS,STUDENT_ATTEMPTS,STUDENT_ACCEPTED_AT '
            . "FROM intra_pending_course_notice_outbox WHERE ID=? AND STUDENT_STATUS='SENT'");
        $stmt->execute([$outboxId]);
        $receipt = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($receipt)) throw new RuntimeException('NOTICE_REAL_ACCEPTANCE_REQUIRED', 409);

        $web->beginTransaction();
        try {
            $stmt = $web->prepare('SELECT ID,CURS,`ANY`,MES,CORREU,correu_pendent_inici '
                . 'FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE');
            $stmt->execute([(int)$receipt['ID_INSC']]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1) throw new RuntimeException('NOTICE_WEB_PROJECTION_ROW_AMBIGUOUS', 409);
            $decision = self::decision($receipt, $rows[0]);
            if ($decision === 'MARK_REQUIRED') {
                $stmt = $web->prepare('UPDATE inscripcions SET correu_pendent_inici=1 WHERE ID=?');
                $stmt->execute([(int)$receipt['ID_INSC']]);
                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('NOTICE_WEB_PROJECTION_UPDATE_CONFLICT', 503);
                }
                $decision = 'MARKED';
            }
            $web->commit();
            return $decision;
        } catch (Throwable $error) {
            if ($web->inTransaction()) $web->rollBack();
            throw $error;
        }
    }
}
