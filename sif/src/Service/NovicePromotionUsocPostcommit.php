<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * Recoverable promotion step after the existing USOC commits. It never
 * creates a payment/invoice or sends SMTP. A failed promotion must not turn
 * an already confirmed student/entity receipt into a failed payment.
 */
final class NovicePromotionUsocPostcommit
{
    public function __construct(
        private NovicePromotionInvoiceLinkService $links,
        private NovicePromotionGrantService $grants,
        private NovicePromotionCodePreparationService $codes,
        private string $wrappingKeyHex,
        private string $keyVersion
    ) {}

    public static function fromConfig(array $config): self
    {
        $policy=$config['novice_promotion'] ?? [];
        return new self(new NovicePromotionInvoiceLinkService(),
            new NovicePromotionGrantService(new UuidGenerator()),
            new NovicePromotionCodePreparationService(new UuidGenerator()),
            (string)($policy['wrapping_key_hex'] ?? ''), (string)($policy['key_version'] ?? 'v1'));
    }

    public function afterCommit(\PDO $db, array $case): array
    {
        $result=[]; $stage='INVOICE_LINK'; $independent=!$db->inTransaction();
        try {
            $id=filter_var($case['ID_INSC'] ?? null,FILTER_VALIDATE_INT);
            $idpag=filter_var($case['IDPAG'] ?? null,FILTER_VALIDATE_INT);
            $invoice=$case['UUID_STUDENT_INVOICE'] ?? null;
            if (!$independent || !is_int($id) || $id<1 || $id>2147483647
                || !is_int($idpag) || $idpag<1 || $idpag>2147483647
                || !is_string($invoice) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$invoice)) {
                throw SifException::conflict('USOC novice postcommit needs its committed case identity.');
            }
            $link=$this->links->attach($db,$id,$invoice);
            $result=['novice_promotion_sync'=>$link['status'],
                'novice_promotion_pending'=>$link['status']==='WAITING_FULL_PAYMENT'];
            if (($link['grant_eligible'] ?? false)!==true) return $result;
            $stage='GRANT';
            $grant=$this->grants->issueForOperation($db,(string)$link['uuid_operation']);
            $result['novice_promotion']=$grant;
            $stage='CODE_PREPARATION';
            $result['novice_promotion_code']=$this->codes->prepare($db,(string)$grant['uuid_entitlement'],
                $this->wrappingKeyHex,$this->keyVersion);
            $result['novice_promotion_pending']=false;
            return $result;
        } catch (\Throwable) {
            // Only a new promotion transaction may be rolled back here; never
            // the caller's fiscal transaction. Recovery reuses the existing
            // USOC reconcile action/CLI and the same grant idempotency keys.
            if ($independent && $db->inTransaction()) {
                try { $db->rollBack(); } catch (\Throwable) { /* Discard/reconcile connection. */ }
            }
            $id=is_int($case['ID_INSC'] ?? null)||is_string($case['ID_INSC'] ?? null)
                ? filter_var($case['ID_INSC'],FILTER_VALIDATE_INT) : false;
            $idpag=is_int($case['IDPAG'] ?? null)||is_string($case['IDPAG'] ?? null)
                ? filter_var($case['IDPAG'],FILTER_VALIDATE_INT) : false;
            error_log('UC111_USOC_POSTCOMMIT_RECOVERY stage='.$stage.' id_insc='.(is_int($id)?$id:0));
            $result['novice_promotion_sync']='RECOVERY_REQUIRED';
            $result['novice_promotion_pending']=true;
            $result['novice_promotion_recovery']=['action'=>'RECONCILE_USOC_CASE','stage'=>$stage,
                'id_insc'=>is_int($id)?$id:null,'idpag'=>is_int($idpag)?$idpag:null,
                'code'=>'UC111_USOC_POSTCOMMIT_RECOVERY_REQUIRED','retry_payment'=>false,
                'payment_created'=>false,'smtp_attempted'=>false];
            return $result;
        }
    }
}
