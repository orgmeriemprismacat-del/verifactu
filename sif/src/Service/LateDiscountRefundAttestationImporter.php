<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Private CLI-only insertion of independently signed, already-executed bank
 * REFUND evidence. The external collector, NOT PAY/SIF, signs the statement.
 * No payment_transaction, accounting allocation or money is created here.
 * The ref is unique globally, and the case is immutable after first import.
 */
final class LateDiscountRefundAttestationImporter
{
    public function import(\PDO $db, array $values, string $externalSignature,
        array $settings, string $importActor): array
    {
        if (PHP_SAPI !== 'cli' || !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_REFUND_IMPORT_DEV_ENABLED') !== '1'
            || ($settings['environment'] ?? null) !== (getenv('SIF_ENV') === 'preproduction' ? 'preproduction' : 'development')
            || !is_string($importActor)
            || preg_match('/^[A-Za-z0-9@._:-]{8,120}$/D', $importActor)!==1
            || $db->inTransaction()) {
            throw new \LogicException('UC090 independent refund import unavailable.');
        }
        $database=$db->query('SELECT DATABASE()');
        if (!$database instanceof \PDOStatement
            || $database->fetchColumn() !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')
            || $db->getAttribute(\PDO::ATTR_ERRMODE)!==\PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('UC090 independent refund import requires isolated SIF DEV.');
        }
        $signed=LateDiscountExternalRefundAttestation::verify($values,$externalSignature,$settings);
        $case=$values['case_id'];
        $context=(new LateDiscountPayerContext())->locate($db,$case);
        if ($context['id_insc']!==$values['source_enrollment_id']
            || $context['invoice_uuid']!==$values['invoice_uuid']
            || $context['payer_party_key']!==$values['payer_party_key']
            || $context['source_fingerprint']!==$values['source_fingerprint']
            || $context['amount_cents']!==DecimalAmount::cents($values['amount'])) {
            throw new \DomainException('UC090 signed refund differs from frozen owner/fiscal case.');
        }
        $commitAttempted=false;
        if ($db->beginTransaction()!==true || !$db->inTransaction()) {
            throw new \RuntimeException('UC090 independent refund import could not start.');
        }
        try {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$context['id_insc']);
            $locked=(new LateDiscountPayerContext())->locked($db,$case);
            if ($locked!==$context) {
                throw new \DomainException('UC090 refund context changed during bank evidence import.');
            }
            $choice=LateDiscountPayerContext::one($db,
                'SELECT CASE_ID,SOURCE_FINGERPRINT,PAYER_PARTY_KEY,'
                . 'AVAILABLE_SURPLUS_CENTS,CHOICE_REQUEST_ID,CHOICE_PAYLOAD_HASH,'
                . 'CHOICE_EVIDENCE_HASH,CHOICE_OPTION,CHOICE_AT,STATUS '
                . 'FROM uc090_late_discount_choice WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if ($choice===null || ($choice['CASE_ID']??null)!==$case
                || ($choice['STATUS']??null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'
                || ($choice['CHOICE_OPTION']??null)!=='REFUND'
                || ($choice['SOURCE_FINGERPRINT']??null)!==$values['source_fingerprint']
                || ($choice['PAYER_PARTY_KEY']??null)!==$values['payer_party_key']
                || ($choice['CHOICE_PAYLOAD_HASH']??null)!==$values['choice_payload_hash']
                || (string)($choice['AVAILABLE_SURPLUS_CENTS']??'')!==(string)$context['amount_cents']
                || !is_string($choice['CHOICE_AT']??null)
                || $choice['CHOICE_AT']>$values['movement_date']) {
                throw new \DomainException('UC090 bank refund predates the actual payer choice or its source changed.');
            }
            $consent=LateDiscountPayerContext::one($db,
                'SELECT REQUEST_ID,CHOICE_OPTION,EVIDENCE_HASH FROM uc090_payer_consent '
                . 'WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if ($consent===null || ($consent['REQUEST_ID']??null)!==$choice['CHOICE_REQUEST_ID']
                || ($consent['CHOICE_OPTION']??null)!=='REFUND'
                || ($consent['EVIDENCE_HASH']??null)!==$choice['CHOICE_EVIDENCE_HASH']) {
                throw new \DomainException('UC090 bank refund lacks immutable customer consent.');
            }
            $stmt=$db->prepare('SELECT EVIDENCE_ID,CASE_ID,SETTLEMENT_REQUEST_ID,'
                . 'EXTERNAL_REFERENCE,EVIDENCE_JSON,EVIDENCE_HASH,EXTERNAL_SIGNATURE,KEY_ID '
                . 'FROM uc090_refund_attested_confirmation '
                . 'WHERE CASE_ID=? OR EVIDENCE_ID=? OR EXTERNAL_REFERENCE=? '
                . 'OR SETTLEMENT_REQUEST_ID=? ORDER BY EVIDENCE_ID LIMIT 3 FOR UPDATE');
            if (!$stmt instanceof \PDOStatement || !$stmt->execute([
                $case,$values['evidence_id'],$values['external_reference'],$values['settlement_request_id']
            ])) {
                throw new \RuntimeException('UC090 independent refund receipt check unavailable.');
            }
            $found=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($found) || count($found)>1) {
                throw new \DomainException('UC090 bank refund references conflict with another case.');
            }
            if ($found!==[]) {
                $row=$found[0];
                if (($row['EVIDENCE_ID']??null)!==$values['evidence_id']
                    || ($row['CASE_ID']??null)!==$case
                    || ($row['SETTLEMENT_REQUEST_ID']??null)!==$values['settlement_request_id']
                    || ($row['EXTERNAL_REFERENCE']??null)!==$values['external_reference']
                    || ($row['EVIDENCE_JSON']??null)!==$signed['canonical_json']
                    || ($row['EVIDENCE_HASH']??null)!==$signed['hash']
                    || ($row['EXTERNAL_SIGNATURE']??null)!==$signed['signature']
                    || ($row['KEY_ID']??null)!==$signed['key_id']) {
                    throw new \DomainException('UC090 signed bank refund replay differs.');
                }
                $commitAttempted=true;
                if ($db->commit()!==true || $db->inTransaction()) {
                    throw new \RuntimeException('UC090 existing bank confirmation commit ambiguous.');
                }
                return ['evidence_id'=>$values['evidence_id'],'status'=>'CONFIRMED',
                    'reused'=>true, 'payment_registered'=>false];
            }
            $save=$db->prepare('INSERT INTO uc090_refund_attested_confirmation '
                . '(EVIDENCE_ID,CASE_ID,SETTLEMENT_REQUEST_ID,EXTERNAL_REFERENCE,'
                . 'ENVIRONMENT,KEY_ID,STATUS,EVIDENCE_JSON,EVIDENCE_HASH,'
                . 'EXTERNAL_SIGNATURE,BANK_RECEIPT_SHA256,PAYER_ACCOUNT_PROOF_SHA256,IMPORTED_BY) '
                . "VALUES (?,?,?,?,?,?,'CONFIRMED',?,?,?,?,?,?)");
            if (!$save instanceof \PDOStatement || !$save->execute([
                $values['evidence_id'],$case,$values['settlement_request_id'],
                $values['external_reference'],(string)getenv('SIF_ENV'),$signed['key_id'],
                $signed['canonical_json'],$signed['hash'],$signed['signature'],
                $values['bank_receipt_sha256'],$values['payer_account_proof_sha256'],
                $importActor,
            ]) || $save->rowCount()!==1) {
                throw new \RuntimeException('UC090 independently attested refund not persisted.');
            }
            $commitAttempted=true;
            if ($db->commit()!==true || $db->inTransaction()) {
                throw new \RuntimeException('UC090 independent refund evidence commit ambiguous.');
            }
            return ['evidence_id'=>$values['evidence_id'],'status'=>'CONFIRMED',
                'reused'=>false,'payment_registered'=>false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                try { $db->rollBack(); } catch (\Throwable) {
                    throw new \RuntimeException('UC090 refund bank-evidence rollback outcome unknown.',0,$e);
                }
            }
            if ($commitAttempted) {
                throw new \RuntimeException('UC090 bank evidence commit outcome unknown; reconcile reference.',0,$e);
            }
            throw $e;
        }
    }
}
