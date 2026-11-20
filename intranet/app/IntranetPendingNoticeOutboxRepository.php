<?php
declare(strict_types=1);

require_once __DIR__ . '/IntranetPendingNoticeOutboxPolicy.php';

/**
 * Durable one-intent-per-enrollment-and-edition INSERT.
 * A duplicate request never refreshes recipient, status, delivery attempts,
 * timestamp or fiscal data. This class has no SMTP or legacy WEB writer.
 */
final class IntranetPendingNoticeOutboxRepository
{
    public static function prepare(PDO $db, array $draft, string $actor): array
    {
        if ($db->inTransaction()) {
            throw new RuntimeException('NOTICE_OUTBOX_TRANSACTION_ALREADY_ACTIVE', 503);
        }
        $actor = trim($actor);
        if ($actor === '' || strlen($actor) > 120
            || preg_match('/^[A-Za-z0-9._@-]+$/D', $actor) !== 1) {
            throw new RuntimeException('NOTICE_OUTBOX_ACTOR_INVALID', 403);
        }
        $plan = IntranetPendingNoticeOutboxPolicy::plan($draft);
        $db->beginTransaction();
        try {
            $isNew = true;
            try {
                $sql = 'INSERT INTO intra_pending_course_notice_outbox '
                    . '(IDEMPOTENCY_KEY,ID_INSC,COURSE_CODE,EDITION_YEAR,EDITION_MONTH,'
                    . 'RECIPIENT_SHA256,CREATED_BY,STUDENT_STATUS,SECRETARIA_STATUS,REASON_CODE) '
                    . 'VALUES (?,?,?,?,?,?,?,?,?,?)';
                $insert = $db->prepare($sql);
                if (!$insert || !$insert->execute([
                    $plan['idempotency_key'],
                    $plan['id_insc'],
                    $plan['course_code'],
                    $plan['edition_year'],
                    $plan['edition_month'],
                    $plan['recipient_sha256'],
                    $actor,
                    $plan['student_status'],
                    $plan['secretaria_status'],
                    $plan['reason_code'],
                ])) {
                    throw new RuntimeException('NOTICE_OUTBOX_INSERT_FAILED', 503);
                }
            } catch (PDOException $error) {
                // A duplicate unique key is an idempotent success only if
                // the persisted course, recipient and enrollment still agree.
                if ((int)($error->errorInfo[1] ?? 0) !== 1062) {
                    throw $error;
                }
                $isNew = false;
            }
            $stmt = $db->prepare(
                'SELECT ID_INSC,COURSE_CODE,EDITION_YEAR,EDITION_MONTH,'
                . 'RECIPIENT_SHA256,STUDENT_STATUS,SECRETARIA_STATUS,'
                . 'STUDENT_ATTEMPTS,SECRETARIA_ATTEMPTS '
                . 'FROM intra_pending_course_notice_outbox WHERE IDEMPOTENCY_KEY=?'
            );
            $stmt->execute([$plan['idempotency_key']]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1) {
                throw new RuntimeException('NOTICE_OUTBOX_KEY_NOT_UNIQUE', 409);
            }
            $row = $rows[0];
            if ((int)$row['ID_INSC'] !== $plan['id_insc']
                || $row['COURSE_CODE'] !== $plan['course_code']
                || (int)$row['EDITION_YEAR'] !== $plan['edition_year']
                || (int)$row['EDITION_MONTH'] !== $plan['edition_month']
                || !hash_equals((string)$row['RECIPIENT_SHA256'],
                    $plan['recipient_sha256'])) {
                throw new RuntimeException('NOTICE_OUTBOX_RECIPIENT_OR_SCOPE_CHANGED', 409);
            }
            if ($isNew && ((string)$row['STUDENT_STATUS'] !== $plan['student_status']
                || (string)$row['SECRETARIA_STATUS'] !== $plan['secretaria_status'])) {
                throw new RuntimeException('NOTICE_OUTBOX_POSTCONDITION_FAILED', 503);
            }
            $db->commit();
            // Do not expose stored recipient hashes, full email, SMTP secrets
            // or internal database row ids to the browser.
            return [
                'id_insc'=>$plan['id_insc'],
                'status'=>(string)$row['STUDENT_STATUS'],
                'secretaria_status'=>(string)$row['SECRETARIA_STATUS'],
                'idempotency_reused'=>!$isNew,
                'send_attempts'=>(int)$row['STUDENT_ATTEMPTS'],
                'copy_attempts'=>(int)$row['SECRETARIA_ATTEMPTS'],
                'email_sent'=>(string)$row['STUDENT_STATUS']==='SENT',
            ];
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
}
