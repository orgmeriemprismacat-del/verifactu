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
        if(ManualUsocStudentInstallment::isKey($studentInvoice['key'])){
            try{
                ManualUsocStudentInstallment::assertComplete($db,$case['UUID_STUDENT_INVOICE'],$inscriptionId,$idpag,$case['STUDENT_AMOUNT']);
                $studentInvoice['total']=$case['STUDENT_AMOUNT'];$studentInvoice['status']='PAID';
            }catch(SifException|\InvalidArgumentException|\DomainException){
                return $this->cases->updateReconciliation($db,$inscriptionId,$idpag,$studentInvoice['status'],$case['ENTITY_PAYMENT_STATUS'],'REVIEW_REQUIRED');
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
