<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;

final class PrivatePaymentRecoveryService
{
    public function __construct(private PDO $db, private array $actor)
    {
        PrivatePaymentRecoveryAccess::assertAllowed($actor);
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
            throw SifException::forbidden('Private payment recovery requires sif_dev');
        }
    }

    /** Minimal operational metadata only. No raw callbacks, fiscal or payer JSON. */
    public function search(string $kind, string $value): array
    {
        if ($kind === 'idpag' && preg_match('/^[1-9][0-9]{0,9}$/D', $value) === 1) {
            $where = 'i.IDPAG = ?';
        } elseif ($kind === 'order' && preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $value) === 1) {
            $where = 'BINARY i.DS_ORDER = BINARY ?';
        } else {
            throw SifException::validation('Invalid recovery search');
        }
        $nativeTable=(int)$this->db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='manual_independent_tpv_retirement'")->fetchColumn()===1;
        $nativeCount=$nativeTable?" + (SELECT COUNT(*) FROM manual_independent_tpv_retirement m WHERE m.UUID_INTENT=i.UUID_INTENT)":" ";
        $sql = "SELECT i.DS_ORDER, i.IDPAG, i.SOURCE_TYPE, i.SOURCE_ID, i.STATUS AS INTENT_STATUS,
                i.EXPECTED_AMOUNT, i.CURRENCY, n.STATUS AS BANK_STATUS, n.RESPONSE_CODE,
                n.SIGNATURE_VALID, n.ID AS NOTIFICATION_ID, i.EXPIRES_AT,
                (i.EXPIRES_AT IS NOT NULL AND i.EXPIRES_AT <= UTC_TIMESTAMP()) AS EXPIRED_UTC,
                (SELECT COUNT(*) FROM redsys_signed_callback_evidence e
                    WHERE BINARY e.DS_ORDER = BINARY i.DS_ORDER) AS SIGNED_ROWS,
                (SELECT COUNT(*) FROM course_payment_fiscal_link f
                    WHERE BINARY f.DS_ORDER = BINARY i.DS_ORDER) AS COURSE_FISCAL_ROWS,
                (SELECT COUNT(*) FROM payment_transaction p WHERE p.DS_ORDER = i.DS_ORDER) AS PAYMENT_ROWS,
                (SELECT COUNT(*) FROM redsys_callback_queue q WHERE q.UUID_INTENT = i.UUID_INTENT) AS QUEUE_ROWS,
                (SELECT COUNT(*) FROM payment_external_receipt_claim c
                    WHERE c.RECEIPT_KEY = CONCAT('DS_ORDER|', i.DS_ORDER)) AS CLAIM_ROWS,
                (SELECT COUNT(*) FROM redsys_verified_intent_retirement r
                    WHERE r.UUID_INTENT = i.UUID_INTENT) {$nativeCount} AS RETIREMENT_ROWS
                FROM redsys_payment_intent i
                LEFT JOIN redsys_notifications n ON BINARY n.DS_ORDER = BINARY i.DS_ORDER
                WHERE {$where} ORDER BY i.CREATED_AT DESC LIMIT 51";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$value]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 50) throw SifException::conflict('Search too broad');
        return $rows;
    }

    /** Candidate for the existing signed CURS guard; NOT permission to retire. */
    public static function candidate(array $row): bool
    {
        return in_array($row['SOURCE_TYPE'] ?? null,['CURS',ManualIndependentTpvService::ISSUE,ManualIndependentTpvService::COLLECT],true)
            && in_array($row['INTENT_STATUS']??null,ManualIndependentTpvRetirement::isSource($row['SOURCE_TYPE']??null)?['PENDING','REVIEW']:['PENDING'],true)
            && ($row['BANK_STATUS'] ?? null) === 'ERROR'
            && (int) ($row['SIGNATURE_VALID'] ?? 0) === 1
            && CourseLegacyNoticePolicy::isVerifiedFinalUnpaidResponseForRetry($row['RESPONSE_CODE'] ?? null)
            && (int) ($row['PAYMENT_ROWS'] ?? -1) === 0
            && (int) ($row['QUEUE_ROWS'] ?? -1) === 0
            && (int) ($row['CLAIM_ROWS'] ?? -1) === 0
            && (int) ($row['RETIREMENT_ROWS'] ?? -1) === 0;
    }

    /** Existing UC112 no-callback path: absence of evidence is not bank proof. */
    public static function externalCandidate(array $row): bool
    {
        return in_array($row['SOURCE_TYPE'] ?? null, ['CURS','USOC_ALUMNE','PACK','GRUP','INVOICE_COLLECTION','REGAL',ManualIndependentTpvService::ISSUE,ManualIndependentTpvService::COLLECT], true)
            && in_array($row['INTENT_STATUS']??null,ManualIndependentTpvRetirement::isSource($row['SOURCE_TYPE']??null)?['PENDING','REVIEW']:['PENDING'],true)
            && ((array_key_exists('NOTIFICATION_ID',$row)&&$row['NOTIFICATION_ID']===null&&($row['BANK_STATUS']??null)===null
                    && (int)($row['SIGNED_ROWS']??-1)===0)
                || (ManualIndependentTpvRetirement::isSource($row['SOURCE_TYPE']??null)
                    && ($row['BANK_STATUS']??null)==='ERROR' && (int)($row['SIGNATURE_VALID']??0)===1
                    && (int)($row['SIGNED_ROWS']??-1)===1 && preg_match('/^[0-9]{1,4}$/D',(string)($row['RESPONSE_CODE']??''))===1
                    && (int)$row['RESPONSE_CODE']>=100))
            && (int) ($row['EXPIRED_UTC'] ?? 0) === 1
            && (in_array($row['SOURCE_TYPE']??null,['INVOICE_COLLECTION','REGAL',ManualIndependentTpvService::ISSUE,ManualIndependentTpvService::COLLECT],true) ? (array_key_exists('IDPAG',$row)&&$row['IDPAG']===null) : (int) ($row['IDPAG'] ?? 0) > 0)
            && (int) ($row['PAYMENT_ROWS'] ?? -1) === 0
            && (int) ($row['QUEUE_ROWS'] ?? -1) === 0
            && (int) ($row['CLAIM_ROWS'] ?? -1) === 0
            && (int) ($row['COURSE_FISCAL_ROWS'] ?? -1) === 0
            && (int) ($row['RETIREMENT_ROWS'] ?? -1) === 0;
    }

    /** Operator attestation refers to actual private bank evidence; no simulated KO. */
    public function recoverExternallyVerified(string $order, array $proof, bool $dryRun): bool
    {
        PrivatePaymentRecoveryAccess::assertAllowed($this->actor);
        $rows = $this->search('order', $order);
        if (count($rows) !== 1 || !self::externalCandidate($rows[0])) {
            throw SifException::conflict('Selected order is not an external bank verification candidate');
        }
        // Never allow POST fields to choose the actor, channel or order.
        if (($proof['ds_order'] ?? null) !== $order
            || ($proof['bank_verified_unpaid'] ?? null) !== true
            || ($proof['bank_final_closed'] ?? null) !== true
            || !is_string($proof['bank_reference'] ?? null)
            || preg_match('/[\\x00-\\x1f\\x7f]/', $proof['bank_reference']) === 1
            || str_starts_with($proof['bank_reference'], SignedDeniedCourseIntentProof::REFERENCE_PREFIX)) {
            throw SifException::validation('Final unpaid bank verification and evidence are required');
        }
        if(ManualIndependentTpvRetirement::isSource($rows[0]['SOURCE_TYPE']))return ManualIndependentTpvRetirement::retire($this->db,$order,$this->actor,$proof,!$dryRun);
        if($rows[0]['SOURCE_TYPE']==='REGAL'){
            $result=(new SignedDeniedGiftIntentRetirement())->retireExternally($this->db,$order,$this->actor,$proof,!$dryRun);
            return $dryRun ? ($result['eligible']??false)===true && ($result['retired']??true)===false : ($result['retired']??false)===true;
        }
        if($rows[0]['SOURCE_TYPE']==='INVOICE_COLLECTION'){
            $invoice=$rows[0]['SOURCE_ID'];
            $link=InvoicePaymentLinkService::one($this->db,'SELECT VERSION_NO FROM invoice_payment_link WHERE UUID_FACTURA=? AND DS_ORDER=? AND STATE=\'PENDING\'',[$invoice,$order]);
            if(!$link)throw SifException::conflict('Invoice order custody unavailable');
            $result=InvoicePaymentLinkRecovery::retireExternally($this->db,$invoice,(int)$link['VERSION_NO'],$this->actor,$proof,!$dryRun);
            return $dryRun ? ($result['eligible']??false)===true && ($result['retired']??true)===false : ($result['retired']??false)===true;
        }
        $service = in_array($rows[0]['SOURCE_TYPE'], ['PACK','GRUP'], true)
            ? new VerifiedSharedIntentRetirementService()
            : new VerifiedCourseIntentRetirementService();
        // These canonical services re-check bank evidence, exact identity,
        // expiry, competing attempts and fiscal coverage under their locks.
        // VERIFIED_BY, bank digest/reference/date already constitute audit.
        $result = $service->retire($this->db, $proof, $this->actor['actor_id'], !$dryRun);
        return $dryRun
            ? ($result['eligible'] ?? false) === true && ($result['retired'] ?? true) === false
            : ($result['retired'] ?? false) === true;
    }

    /** Dry run and apply both go through the full existing transactional proof. */
    public function recover(string $order, bool $dryRun): bool
    {
        PrivatePaymentRecoveryAccess::assertAllowed($this->actor);
        $rows = $this->search('order', $order);
        if (count($rows) !== 1 || !self::candidate($rows[0])) {
            throw SifException::conflict('Selected order is not a signed CURS recovery candidate');
        }
        if(ManualIndependentTpvRetirement::isSource($rows[0]['SOURCE_TYPE']))return ManualIndependentTpvRetirement::retire($this->db,$order,$this->actor,null,!$dryRun);
        // All four writes (including the audit) must roll back together.
        $engine = $this->db->query("SELECT COUNT(*) FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
            AND TABLE_NAME IN ('redsys_payment_intent','commercial_operation',
                'redsys_verified_intent_retirement','operational_event')");
        if ((int) $engine->fetchColumn() !== 4) {
            throw SifException::conflict('Recovery requires InnoDB write tables');
        }
        $row = $rows[0];
        $id = (string) $row['SOURCE_ID'];
        $idpag = (int) $row['IDPAG'];
        if (preg_match('/^[1-9][0-9]*$/D', $id) !== 1 || $idpag < 1) {
            throw SifException::conflict('Invalid course recovery identity');
        }
        $name = 'sif:uc014:course:' . $id;
        $lock = $this->db->prepare('SELECT GET_LOCK(?, 8)');
        $lock->execute([$name]);
        if ((int) $lock->fetchColumn() !== 1) throw SifException::conflict('Course checkout is already being prepared');
        try {
            return (new SignedDeniedCourseIntentRetirement())->reconcile(
                $this->db, $idpag, (int) $id, $order, $dryRun,
                $dryRun ? null : $this->actor['actor_id']
            );
        } finally {
            $release = $this->db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$name]);
            if ((int) $release->fetchColumn() !== 1) {
                throw SifException::unavailable('Recovery source lock release failed');
            }
        }
    }
}
