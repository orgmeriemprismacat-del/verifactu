<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;

final class UsocCaseReconciler
{
    public function __construct(private UsocFinancingCaseRepository $cases)
    {
    }

    public function reconcile(\PDO $db, int $inscriptionId, int $idpag): array
    {
        if ($inscriptionId <= 0) {
            throw SifException::validation('Invalid USOC inscription ID');
        }
        if ($idpag <= 0) {
            throw SifException::validation('Invalid USOC IDPAG');
        }

        $case = $this->cases->findByInscriptionAndIdpag($db, $inscriptionId, $idpag, true);
        if ($case === null) {
            throw SifException::conflict('USOC financing case not found');
        }

        $studentInvoice = $this->invoiceState($db, (string) $case['UUID_STUDENT_INVOICE']);
        $multiline=Uc004MultilineUsocQuota::student($db,$case);
        if($multiline!==null){
            $studentInvoice['total']=$multiline['total'];
            $studentInvoice['status']=$multiline['status'];
            if(!$multiline['unchanged']&&$studentInvoice['status']==='PAID')
                return $this->cases->updateReconciliation($db,$inscriptionId,$idpag,$studentInvoice['status'],$case['ENTITY_PAYMENT_STATUS'],'REVIEW_REQUIRED');
        }elseif(Fac044UsocStudentTransfer::isKey($studentInvoice['key'])&&$studentInvoice['status']==='PAID'){
            try{
                Fac044UsocStudentTransfer::assertPaid($db,$case['UUID_STUDENT_INVOICE'],$inscriptionId,$idpag,$case['STUDENT_AMOUNT']);
                $studentInvoice['total']=$case['STUDENT_AMOUNT'];
            }
            catch(SifException|\InvalidArgumentException|\DomainException){
                return $this->cases->updateReconciliation($db,$inscriptionId,$idpag,$studentInvoice['status'],$case['ENTITY_PAYMENT_STATUS'],'REVIEW_REQUIRED');
            }
        }elseif(ManualUsocStudentInstallment::isKey($studentInvoice['key'])){
            try{
                ManualUsocStudentInstallment::assertComplete($db,$case['UUID_STUDENT_INVOICE'],$inscriptionId,$idpag,$case['STUDENT_AMOUNT']);
                $studentInvoice['total']=$case['STUDENT_AMOUNT'];$studentInvoice['status']='PAID';
            }catch(SifException|\InvalidArgumentException|\DomainException){
                if($db->inTransaction()){
                    try{
                        $refunded=$this->reconcileStudentRefund($db,$inscriptionId,$idpag);
                        if($refunded!==null)return $refunded;
                    }catch(SifException|\InvalidArgumentException|\DomainException){}
                }
                // A non-transactional consultation must not replace an
                // already proved aggregate refund with the first F1 status.
                $known=$case['STUDENT_PAYMENT_STATUS']??null;
                $status=in_array($known,['REFUNDED','PARTIALLY_REFUNDED'],true)?$known:$studentInvoice['status'];
                return $this->cases->updateReconciliation($db,$inscriptionId,$idpag,$status,$case['ENTITY_PAYMENT_STATUS'],'REVIEW_REQUIRED');
            }
        }
        $studentStatus = $studentInvoice['status'];
        $entityUuid = trim((string) ($case['UUID_ENTITY_INVOICE'] ?? ''));
        // Validate the student side even when the entity invoice has not yet
        // been issued; a paid state alone does not prove the frozen amount.
        $studentAmountMatches = $this->sameMoney(
            $studentInvoice['total'],
            (string) $case['STUDENT_AMOUNT']
        );

        if ($entityUuid === '') {
            return $this->cases->updateReconciliation(
                $db,
                $inscriptionId,
                $idpag,
                $studentStatus,
                'PENDING',
                $studentStatus === 'PAID' && $studentAmountMatches
                    ? 'PENDING_ENTITY_INVOICE'
                    : 'REVIEW_REQUIRED'
            );
        }

        $entityInvoice = $this->invoiceState($db, $entityUuid);
        $entityStatus = $entityInvoice['status'];

        if (
            !$studentAmountMatches
            || !$this->sameMoney($entityInvoice['total'], (string) $case['ENTITY_AMOUNT'])
        ) {
            return $this->cases->updateReconciliation(
                $db,
                $inscriptionId,
                $idpag,
                $studentStatus,
                $entityStatus,
                'REVIEW_REQUIRED'
            );
        }

        $status = $this->caseStatus($studentStatus, $entityStatus);

        return $this->cases->updateReconciliation(
            $db,
            $inscriptionId,
            $idpag,
            $studentStatus,
            $entityStatus,
            $status
        );
    }

    /** UC028 completed direct refund of one or more student F1s. The
     * commercial obligation is no longer fully collected; keep the entity
     * leg untouched and do not reopen student checkout or issue anything. */
    public function reconcileStudentRefund(\PDO $db,int $id,int $idpag):?array
    {
        if(!$db->inTransaction())throw new \LogicException('USOC refund reconciliation requires owning transaction');
        $ledger=ManualUsocStudentInstallment::refundOrigins($db,$id,$idpag);
        $case=$this->cases->findByInscriptionAndIdpag($db,$id,$idpag,true);
        if($case===null){
            if($ledger['pending']==='0.00'||$ledger['entity_invoice']!==null)throw SifException::conflict('Missing complete USOC financing case');
            return null;
        }
        if($ledger['paid']!==$case['STUDENT_AMOUNT']||$ledger['invoices'][0]!==$case['UUID_STUDENT_INVOICE']
            ||$ledger['entity_invoice']!==$case['UUID_ENTITY_INVOICE']||$case['ENTITY_AMOUNT']!==$ledger['quote']['entity_amount']
            ||$ledger['refunded_cents']<=0)throw SifException::conflict('USOC refund case binding differs');
        return $this->cases->updateReconciliation($db,$id,$idpag,
            $ledger['refunded_cents']===DecimalAmount::cents($ledger['paid'])?'REFUNDED':'PARTIALLY_REFUNDED',
            $case['ENTITY_PAYMENT_STATUS'],'REVIEW_REQUIRED');
    }

    private function invoiceState(\PDO $db, string $uuidInvoice): array
    {
        if ($uuidInvoice === '') {
            throw SifException::conflict('Missing invoice in USOC financing case');
        }

        $stmt = $db->prepare('SELECT ESTAT_COBRAMENT, TOTAL, IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA = ?');
        $stmt->execute([$uuidInvoice]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!is_array($row) || trim((string) ($row['ESTAT_COBRAMENT'] ?? '')) === '') {
            throw SifException::conflict('Invoice not found while reconciling USOC financing case');
        }

        return [
            'status' => strtoupper(trim((string) $row['ESTAT_COBRAMENT'])),
            'total' => $this->money($row['TOTAL']),
            'key' => $row['IDEMPOTENCY_KEY']??null,
        ];
    }

    private function sameMoney(string $left, string $right): bool
    {
        try {
            return DecimalAmount::cents($left) === DecimalAmount::cents($right);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    private function money(mixed $value): string
    {
        try {
            return DecimalAmount::normalize($value);
        } catch (\InvalidArgumentException) {
            throw SifException::conflict(
                'Invalid invoice amount while reconciling USOC financing case'
            );
        }
    }

    private function caseStatus(string $studentStatus, string $entityStatus): string
    {
        if ($studentStatus !== 'PAID') {
            return 'REVIEW_REQUIRED';
        }

        return match ($entityStatus) {
            'PENDING' => 'ENTITY_INVOICED',
            'PARTIAL' => 'ENTITY_PARTIAL',
            'PAID' => 'FINANCING_RECONCILED',
            default => 'REVIEW_REQUIRED',
        };
    }
}

