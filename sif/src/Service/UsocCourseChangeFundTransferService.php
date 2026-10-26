<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;

/** Reconciles real origin funds; transfers preserve each payer's invoice scope. */
final class UsocCourseChangeFundTransferService
{
    public function __construct(private EnrollmentFundMovementRepository $funds, private InvoiceReadRepository $invoices) {}

    public function reconcile(\PDO $db, int $enrollment, array $invoiceUuids, string $correlation): void
    {
        if (!$db->inTransaction()) throw new \LogicException('USOC fund reconciliation requires transaction');
        foreach ($invoiceUuids as $uuid) {
            if ($uuid === '') continue;
            $line = $this->funds->findInvoiceLineForInscription($db,$uuid,$enrollment);
            $order = 0;
            foreach ($this->invoices->findReconciliationPayments($db,$uuid) as $payment) {
                if (($payment['ESTAT'] ?? '') !== 'CONFIRMED') continue;
                ++$order;
                $amount = DecimalAmount::normalize((string)$payment['IMPORT_ASSIGNAT']);
                if ($amount === '0.00') continue;
                $paymentUuid = (string)$payment['UUID_PAYMENT'];
                $type = (string)$payment['TIPUS_MOVIMENT'];
                if ($type === 'CHARGE') {
                    $already = 0;
                    foreach ($this->funds->findFundAllocationsForInvoiceLine($db,(int)$line['ID'],true) as $record) {
                        if (($record['UUID_PAYMENT'] ?? '') === $paymentUuid) $already += DecimalAmount::cents((string)$record['IMPORT']);
                    }
                    if ($already !== 0) {
                        if ($already !== DecimalAmount::cents($amount)) throw SifException::conflict('USOC source allocation is partial or inconsistent');
                        continue;
                    }
                    $this->funds->insertOrReuseExternalAllocation($db,[
                        'idempotency_key'=>'RECON|COURSE_CHANGE|EXT|PAY:' . $paymentUuid . '|FACT:' . $uuid . '|LINE:' . (int)$line['ID'],
                        'order'=>$order,'uuid_payment'=>$paymentUuid,'uuid_factura'=>$uuid,'invoice_line_id'=>(int)$line['ID'],
                        'id_insc'=>$enrollment,'amount'=>$amount,'currency'=>'EUR','correlation_id'=>$correlation,
                    ]);
                } elseif ($type === 'REFUND') {
                    $this->funds->insertOrReuseRefundExit($db,[
                        'idempotency_key'=>'RECON|COURSE_CHANGE|REFUND|PAY:' . $paymentUuid . '|FACT:' . $uuid . '|INSC:' . $enrollment,
                        'order'=>$order,'uuid_payment'=>$paymentUuid,'uuid_factura'=>$uuid,
                        'id_insc_origin'=>$enrollment,'amount'=>$amount,'currency'=>'EUR','correlation_id'=>$correlation,
                    ]);
                } elseif ($type === 'COMPENSATION') {
                    // A previous scoped transfer already represents the incoming
                    // money. Do not create another incoming allocation or credit.
                    $stmt = $db->prepare("SELECT COALESCE(SUM(IMPORT),0) FROM enrollment_fund_movement
                        WHERE ID_INSC_DESTI = ? AND DESTINATION_UUID_FACTURA = ? AND MOVEMENT_TYPE = 'INTERNAL_TRANSFER'
                        AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.REVERSES_UUID_MOVEMENT = enrollment_fund_movement.UUID_MOVEMENT AND r.MOVEMENT_TYPE = 'REVERSAL')");
                    $stmt->execute([$enrollment,$uuid]);
                    $transferred = DecimalAmount::cents((string)$stmt->fetchColumn());
                    $total = $db->prepare("SELECT COALESCE(SUM(pa.IMPORT_ASSIGNAT),0) FROM payment_allocation pa
                        JOIN payment_transaction pt ON pt.UUID_PAYMENT=pa.UUID_PAYMENT WHERE pa.UUID_FACTURA=? AND pt.ESTAT='CONFIRMED' AND pt.TIPUS_MOVIMENT='COMPENSATION'");
                    $total->execute([$uuid]);
                    if ($transferred !== DecimalAmount::cents((string)$total->fetchColumn())) {
                        throw SifException::conflict('USOC compensation lacks exact payer-scoped transfer provenance');
                    }
                } else {
                    throw SifException::conflict('Unsupported USOC source payment movement');
                }
            }
        }
    }

    public function assertAvailable(\PDO $db, int $enrollment, string $invoice, string $expected): void
    {
        if ($invoice === '') {
            if ($expected !== '0.00') throw SifException::conflict('USOC funds have no source invoice');
            return;
        }
        $statement = $db->prepare("SELECT m.IMPORT,
            COALESCE((SELECT SUM(p.IMPORT) FROM enrollment_fund_movement_provenance p
                JOIN enrollment_fund_movement c ON c.UUID_MOVEMENT=p.UUID_MOVEMENT
                WHERE p.UUID_SOURCE_MOVEMENT=m.UUID_MOVEMENT AND p.RELATION_TYPE='CONSUMES'
                AND NOT EXISTS(SELECT 1 FROM enrollment_fund_movement r WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=c.UUID_MOVEMENT)),0) AS CONSUMED
            FROM enrollment_fund_movement m WHERE m.ID_INSC_DESTI=?
            AND ((m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION') AND m.UUID_FACTURA=?)
                OR (m.MOVEMENT_TYPE='INTERNAL_TRANSFER' AND m.DESTINATION_UUID_FACTURA=?))
            AND NOT EXISTS(SELECT 1 FROM enrollment_fund_movement r WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT)
            ORDER BY m.ID FOR UPDATE");
        $statement->execute([$enrollment,$invoice,$invoice]);$available=0;
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $remaining=DecimalAmount::cents((string)$row['IMPORT'])-DecimalAmount::cents((string)$row['CONSUMED']);
            if ($remaining < 0) throw SifException::conflict('USOC source fund lot is overconsumed');
            $available += $remaining;
        }
        if ($available !== DecimalAmount::cents($expected)) {
            throw SifException::conflict('USOC payer funds were consumed or differ from the frozen plan');
        }
    }

    public function transfer(\PDO $db, string $key, int $source, int $target, string $sourceInvoice,
        string $targetInvoice, string $amount, string $correlation): array
    {
        $this->funds->findInvoiceLineForInscription($db,$sourceInvoice,$source);
        $this->funds->findInvoiceLineForInscription($db,$targetInvoice,$target);
        return $this->funds->insertOrReuseInternalTransfer($db,[
            'idempotency_key'=>$key,'order'=>1,'id_insc_origin'=>$source,'id_insc_destination'=>$target,
            'amount'=>$amount,'correlation_id'=>$correlation,'currency'=>'EUR',
            'source_invoice'=>$sourceInvoice,'destination_invoice'=>$targetInvoice,
        ]);
    }
}
