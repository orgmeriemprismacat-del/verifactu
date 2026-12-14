<?php
declare(strict_types=1);
require_once __DIR__ . '/IntranetPendingNoticeQaDeliveryPolicy.php';

/**
 * Durable QA-only claim-before-SMTP and acknowledgement-after-SMTP.
 * Claims and acknowledgements are independent committed transactions.
 * A crash or DB error after SMTP acceptance leaves a CLAIMED row for manual
 * reconciliation, never a silently retryable row.
 */
final class IntranetPendingNoticeQaOutboxRepository
{
    public static function claimOne(PDO $db): ?array
    {
        if ($db->inTransaction()) throw new RuntimeException('INTRA_QA_TX_NOT_OWNED',503);
        // Prefer a waiting Secretariat QA copy over claiming the next
        // student's message: one manually repeated --once run can complete
        // the two-recipient cycle before advancing to another enrollment.
        foreach (['SECRETARIA','STUDENT'] as $audience) {
            $db->beginTransaction();
            try {
                $where = $audience === 'STUDENT'
                    ? "STUDENT_STATUS='QUEUED' AND STUDENT_ATTEMPTS=0"
                    : "STUDENT_STATUS='QA_SENT' AND SECRETARIA_STATUS='QA_QUEUED' AND SECRETARIA_ATTEMPTS=0";
                $query = 'SELECT ID,IDEMPOTENCY_KEY,ID_INSC,COURSE_CODE,EDITION_YEAR,EDITION_MONTH,'
                    . 'RECIPIENT_SHA256,STUDENT_STATUS,STUDENT_ATTEMPTS,SECRETARIA_STATUS,SECRETARIA_ATTEMPTS '
                    . 'FROM intra_pending_course_notice_outbox '
                    . 'WHERE ' . $where . ' ORDER BY CREATED_AT,ID LIMIT 1 FOR UPDATE';
                $stmt = $db->prepare($query);
                if (!$stmt || !$stmt->execute()) throw new RuntimeException('INTRA_QA_OUTBOX_SELECT_FAILED',503);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!is_array($row)) {
                    $db->commit();
                    continue;
                }
                $id = (int)($row['ID'] ?? 0);
                if ($id <= 0
                    || !is_string($row['IDEMPOTENCY_KEY'] ?? null)
                    || preg_match('/^[a-f0-9]{64}$/D',(string)$row['IDEMPOTENCY_KEY']) !== 1
                    || preg_match('/^[a-f0-9]{64}$/D',(string)($row['RECIPIENT_SHA256'] ?? '')) !== 1) {
                    throw new RuntimeException('INTRA_QA_OUTBOX_IDENTITY_INVALID',503);
                }
                $state = [
                    'student_status'=>(string)$row['STUDENT_STATUS'],
                    'student_attempts'=>(int)$row['STUDENT_ATTEMPTS'],
                    'secretaria_status'=>(string)$row['SECRETARIA_STATUS'],
                    'secretaria_attempts'=>(int)$row['SECRETARIA_ATTEMPTS'],
                ];
                IntranetPendingNoticeQaDeliveryPolicy::claim($state,$audience);
                if ($audience === 'STUDENT') {
                    $update = $db->prepare("UPDATE intra_pending_course_notice_outbox
                        SET STUDENT_STATUS='CLAIMED',STUDENT_ATTEMPTS=1,STUDENT_CLAIMED_AT=CURRENT_TIMESTAMP(6)
                        WHERE ID=? AND STUDENT_STATUS='QUEUED' AND STUDENT_ATTEMPTS=0");
                } else {
                    $update = $db->prepare("UPDATE intra_pending_course_notice_outbox
                        SET SECRETARIA_STATUS='QA_CLAIMED',SECRETARIA_ATTEMPTS=1,
                            SECRETARIA_CLAIMED_AT=CURRENT_TIMESTAMP(6)
                        WHERE ID=? AND STUDENT_STATUS='QA_SENT'
                          AND SECRETARIA_STATUS='QA_QUEUED' AND SECRETARIA_ATTEMPTS=0");
                }
                if (!$update || !$update->execute([$id]) || $update->rowCount() !== 1) {
                    throw new RuntimeException('INTRA_QA_OUTBOX_CLAIM_CONFLICT',503);
                }
                $db->commit();
                $row['audience'] = $audience;
                $row['ID'] = $id;
                return $row;
            } catch (Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw $error;
            }
        }
        return null;
    }

    /** No automatic retry on unsuccessful or ambiguous SMTP. */
    public static function settle(PDO $db, int $id, string $audience, bool $accepted): array
    {
        if ($id <= 0 || !in_array($audience,['STUDENT','SECRETARIA'],true)
            || $db->inTransaction()) {
            throw new RuntimeException('INTRA_QA_OUTBOX_ACK_INVALID',409);
        }
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT STUDENT_STATUS,STUDENT_ATTEMPTS,SECRETARIA_STATUS,SECRETARIA_ATTEMPTS '
                . 'FROM intra_pending_course_notice_outbox WHERE ID=? FOR UPDATE');
            if (!$stmt || !$stmt->execute([$id])) {
                throw new RuntimeException('INTRA_QA_ACK_LOOKUP_FAILED',503);
            }
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) throw new RuntimeException('INTRA_QA_ACK_NOT_FOUND',409);
            $state = [
                'student_status'=>(string)$row['STUDENT_STATUS'],
                'student_attempts'=>(int)$row['STUDENT_ATTEMPTS'],
                'secretaria_status'=>(string)$row['SECRETARIA_STATUS'],
                'secretaria_attempts'=>(int)$row['SECRETARIA_ATTEMPTS'],
            ];
            $transition = IntranetPendingNoticeQaDeliveryPolicy::complete($state,$audience,$accepted);
            if ($audience === 'STUDENT' && $accepted) {
                $sql = "UPDATE intra_pending_course_notice_outbox
                    SET STUDENT_STATUS='QA_SENT',SECRETARIA_STATUS='QA_QUEUED',
                        STUDENT_ACCEPTED_AT=CURRENT_TIMESTAMP(6),LAST_ERROR_CODE=NULL
                    WHERE ID=? AND STUDENT_STATUS='CLAIMED' AND STUDENT_ATTEMPTS=1
                      AND SECRETARIA_STATUS='WAIT_STUDENT'";
            } elseif ($audience === 'STUDENT') {
                $sql = "UPDATE intra_pending_course_notice_outbox
                    SET STUDENT_STATUS='REVIEW',LAST_ERROR_CODE='QA_STUDENT_DELIVERY_UNCERTAIN'
                    WHERE ID=? AND STUDENT_STATUS='CLAIMED' AND STUDENT_ATTEMPTS=1";
            } elseif ($accepted) {
                $sql = "UPDATE intra_pending_course_notice_outbox
                    SET SECRETARIA_STATUS='QA_SENT',SECRETARIA_ACCEPTED_AT=CURRENT_TIMESTAMP(6),
                        LAST_ERROR_CODE=NULL
                    WHERE ID=? AND SECRETARIA_STATUS='QA_CLAIMED' AND SECRETARIA_ATTEMPTS=1
                      AND STUDENT_STATUS='QA_SENT'";
            } else {
                $sql = "UPDATE intra_pending_course_notice_outbox
                    SET SECRETARIA_STATUS='REVIEW',LAST_ERROR_CODE='QA_SECRETARIA_DELIVERY_UNCERTAIN'
                    WHERE ID=? AND SECRETARIA_STATUS='QA_CLAIMED' AND SECRETARIA_ATTEMPTS=1";
            }
            $update = $db->prepare($sql);
            if (!$update || !$update->execute([$id]) || $update->rowCount() !== 1) {
                throw new RuntimeException('INTRA_QA_ACK_POSTCONDITION_FAILED',503);
            }
            $db->commit();
            return [
                'audience'=>$audience,
                'status'=>$audience==='STUDENT' ? $transition['student_status'] : $transition['secretaria_status'],
                'web_notification_flag_updated'=>false,
            ];
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
}
