<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** A bounded, single-statement projection of the canonical UC012 journal.
 * Includes closed cases: absence of an OPEN case is not evidence that FINAL
 * has not been applied. No notification claim, payload or PII is exposed.
 */
final class FinalDebtClaimHistory
{
    public static function read(\PDO $db, int $id): array
    {
        if($id<1) throw SifException::validation('Invalid inscription');
        $stmt=$db->prepare("SELECT c.UUID_CASE,c.STATE,c.CURRENT_STAGE,c.LOCK_VERSION,c.LAST_NOTICE_AT,
            e.UUID_EVENT,e.RESULT AS EVENT_RESULT,e.COMPLETED_AT,
            n.UUID_NOTIFICATION,n.STATUS AS DELIVERY_STATUS,
            r.UUID_NOTIFICATION AS ARCHIVE_NOTIFICATION,r.STATUS AS ARCHIVE_STATUS,
            t.UUID_NOTIFICATION AS TUTOR_NOTIFICATION,t.STATUS AS TUTOR_STATUS,
            rt.UUID_NOTIFICATION AS TUTOR_ARCHIVE_NOTIFICATION,rt.STATUS AS TUTOR_ARCHIVE_STATUS,
            CASE WHEN JSON_CONTAINS_PATH(e.PAYLOAD_JSON,'one','$.tutor_hash')=1
                THEN CASE WHEN JSON_TYPE(JSON_EXTRACT(e.PAYLOAD_JSON,'$.tutor_hash'))='NULL' THEN 0 ELSE 1 END
                ELSE NULL END AS TUTOR_REQUIRED
            FROM debt_claim_case c
            LEFT JOIN debt_claim_event e ON e.UUID_CASE=c.UUID_CASE AND e.STAGE='FINAL' AND e.EVENT_TYPE='NOTICE'
            LEFT JOIN notification_outbox n ON n.IDEMPOTENCY_KEY=CONCAT('NOTIFY|UC012|',e.UUID_EVENT)
                AND n.TEMPLATE_CODE='UC012_DEBT_CLAIM_FINAL' AND n.CORRELATION_ID=c.CORRELATION_ID
            LEFT JOIN notification_outbox r ON r.IDEMPOTENCY_KEY=CONCAT('NOTIFY|UC012|',e.UUID_EVENT,'|RESGUARD')
                AND r.TEMPLATE_CODE='UC012_DEBT_CLAIM_FINAL_RESGUARD' AND r.CORRELATION_ID=c.CORRELATION_ID
            LEFT JOIN notification_outbox t ON t.IDEMPOTENCY_KEY=CONCAT('NOTIFY|UC012|',e.UUID_EVENT,'|TUTOR')
                AND t.TEMPLATE_CODE='UC012_DEBT_CLAIM_FINAL_TUTOR' AND t.CORRELATION_ID=c.CORRELATION_ID
            LEFT JOIN notification_outbox rt ON rt.IDEMPOTENCY_KEY=CONCAT('NOTIFY|UC012|',e.UUID_EVENT,'|RESGUARD_TUTOR')
                AND rt.TEMPLATE_CODE='UC012_DEBT_CLAIM_FINAL_RESGUARD_TUTOR' AND rt.CORRELATION_ID=c.CORRELATION_ID
            WHERE c.SOURCE_TYPE='LEGACY_INSCRIPTION' AND c.SOURCE_ID=?
            ORDER BY c.CREATED_AT DESC,e.RECORDED_AT DESC,e.UUID_EVENT DESC LIMIT 101");
        $stmt->execute([(string)$id]); $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if(count($rows)>100) throw SifException::conflict('Final claim history requires reconciliation');
        return ['ok'=>true,'source_id'=>(string)$id,'history'=>$rows];
    }
}
