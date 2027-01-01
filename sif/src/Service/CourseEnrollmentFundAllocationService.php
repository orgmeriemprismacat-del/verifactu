<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

final class CourseEnrollmentFundAllocationService
{
    public function __construct(private EnrollmentFundMovementRepository $movements)
    {
    }

    public function allocate(\PDO $db, string $dsOrder, array $snapshot, array $invoiceResult): array
    {
        $allocations = $invoiceResult['invoice_allocations'] ?? [[
            'uuid_factura' => $invoiceResult['uuid_factura'] ?? '',
            'amount' => $snapshot['payment']['amount'] ?? null,
        ]];
        if (!is_array($allocations) || $allocations === [] || count($allocations) > 100) {
            throw SifException::validation('Missing or excessive course invoice allocations');
        }
        $sum = 0;
        $seen = [];
        foreach ($allocations as $row) {
            $uuid = $row['uuid_factura'] ?? '';
            if (!is_string($uuid) || $uuid === '' || isset($seen[$uuid])) {
                throw SifException::conflict('Duplicate or invalid course fund target');
            }
            $seen[$uuid] = true;
            $sum += $this->cents($row['amount'] ?? null);
        }
        if ($sum !== $this->cents($snapshot['payment']['amount'] ?? null)) {
            throw SifException::conflict('Course fund assignments do not conserve the receipt');
        }
        $owned = !$db->inTransaction();
        if ($owned) { $db->beginTransaction(); }
        try {
            $movements = [];
            foreach ($allocations as $i => $row) {
                $one = $invoiceResult;
                $one['uuid_factura'] = $row['uuid_factura'];
                $one['allocation_amount'] = $row['amount'];
                $one['allocation_order'] = $i + 1;
                $one['multiple_allocations'] = count($allocations) > 1;
                $result = $this->allocateOne($db, $dsOrder, $snapshot, $one);
                $movements = array_merge($movements, $result['movements']);
            }
            if ($owned) { $db->commit(); }
            return ['count'=>count($movements), 'amount'=>$this->amount($sum), 'movements'=>$movements];
        } catch (\Throwable $exception) {
            if ($owned && $db->inTransaction()) { $db->rollBack(); }
            throw $exception;
        }
    }

    private function allocateOne(
        \PDO $db,
        string $dsOrder,
        array $snapshot,
        array $invoiceResult
    ): array {
        $dsOrder = trim($dsOrder);
        if ($dsOrder === '') {
            throw SifException::validation('Course fund allocation requires DS_ORDER');
        }

        $uuidFactura = trim((string) ($invoiceResult['uuid_factura'] ?? ''));
        $uuidPayment = trim((string) ($invoiceResult['uuid_payment'] ?? ''));
        if ($uuidFactura === '' || $uuidPayment === '') {
            throw SifException::validation('Course fund allocation requires invoice and payment');
        }

        $inscription = $snapshot['inscription'] ?? null;
        if (!is_array($inscription)) {
            throw SifException::validation('Course fund allocation requires inscription snapshot');
        }

        $idInsc = $inscription['ID'] ?? $inscription['id'] ?? null;
        if (!is_numeric($idInsc) || (int) $idInsc <= 0) {
            throw SifException::validation('Invalid course fund allocation inscription ID');
        }
        $idInsc = (int) $idInsc;

        $expectedAmount = $snapshot['payment']['amount'] ?? null;
        if ($expectedAmount === null) {
            throw SifException::validation('Course fund allocation requires payment amount');
        }
        $receiptCents = $this->cents($expectedAmount);
        $expectedCents = $this->cents($invoiceResult['allocation_amount'] ?? $expectedAmount);
        if ($expectedCents <= 0) {
            throw SifException::validation('Invalid course payment amount for allocation');
        }

        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) {
            $db->beginTransaction();
        }

        try {
            if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuidFactura)!==null){
                $a=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($db,$uuidFactura);
                $lot=Uc004MultilineMemberAccount::receiptLot($db,$a,$uuidPayment,$idInsc,$expectedCents);
                if($ownsTransaction)$db->commit();
                return ['count'=>1,'amount'=>$this->amount($expectedCents),'movements'=>[$lot]];
            }
            $payment = $this->movements->lockPayment($db, $uuidPayment);
            if ((string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
                || (string) $payment['ESTAT'] !== 'CONFIRMED'
                || $this->cents($payment['IMPORT']) !== $receiptCents
            ) {
                throw SifException::conflict('Payment is not eligible for course enrollment allocation');
            }

            $assigned = $db->prepare('SELECT IMPORT_ASSIGNAT FROM payment_allocation
                WHERE UUID_PAYMENT = ? AND UUID_FACTURA = ? FOR UPDATE');
            $assigned->execute([$uuidPayment, $uuidFactura]);
            $assignedCents = 0;
            foreach ($assigned->fetchAll(\PDO::FETCH_COLUMN) as $amount) {
                $assignedCents += $this->cents($amount);
            }
            if ($assignedCents !== $expectedCents) {
                throw SifException::conflict('Course funds require the actual invoice payment allocation');
            }

            $invoiceStmt = $db->prepare(
                'SELECT TOTAL FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
            );
            $invoiceStmt->execute([$uuidFactura]);
            $invoiceTotal = $invoiceStmt->fetchColumn();
            if ($invoiceTotal === false || $expectedCents > $this->cents($invoiceTotal)) {
                throw SifException::conflict(
                    'Confirmed course receipt exceeds invoice total'
                );
            }

            $groupedReplay=($invoiceResult['idempotency_reused']??false)===true&&GroupedUc004Coverage::isShared($db,$uuidFactura,true);
            if($groupedReplay){
                $line=GroupedUc004Coverage::readAll($db,$uuidFactura,true,true)[$idInsc]??null;
                $existing=$this->movements->findExternalAllocationsForPayment($db,$uuidPayment,true);
                $matches=array_filter($existing,static fn($r)=>$r['UUID_FACTURA']===$uuidFactura&&(int)$r['ID_INSC_DESTI']===$idInsc);
                if(!$line||count($matches)!==1)throw SifException::conflict('Grouped replay lacks original member lot');
            }else $line = $this->movements->findInvoiceLineForInscription(
                $db,
                $uuidFactura,
                $idInsc
            );
            // A discounted invoice contains a gross enrollment line and
            // separate negative discount rows. Their NET sum, not the gross
            // enrollment row by itself, is what the confirmed receipt covers.
            if (($line['SHARED_UC004']??false)===true) {
                // Allocation is already persisted in this transaction. Reconcile
                // the complete ledger after inserting/reusing the member lot.
                if($this->cents($line['TOTAL'])<$expectedCents)
                    throw SifException::conflict('Grouped receipt exceeds enrolled member capacity');
            } else {
            $linesStmt = $db->prepare(
                'SELECT ID, CONCEPTE, TOTAL, SOURCE_TYPE, SOURCE_ID, IMPORT_BASE, DESC_IMPORT
                 FROM factura_linia
                 WHERE UUID_FACTURA = ?
                 ORDER BY ORDRE FOR UPDATE'
            );
            $linesStmt->execute([$uuidFactura]);
            $invoiceLines = $linesStmt->fetchAll(\PDO::FETCH_ASSOC);
            // Only UC071's independently signed fee-coverage handoff can
            // bypass the *shape* rule, never the existing receipt or writer
            // checks. V2 collects the remaining full invoice obligation;
            // the linked product line is its one enrollment identity anchor.
            // Fiscal line amounts remain unchanged and separate.
            $feeAnchor=null;
            $hasExtraPositive=false;
            foreach ($invoiceLines as $fiscalLine) {
                if ((int)$fiscalLine['ID']!==(int)$line['ID']&&$this->signedCents($fiscalLine['TOTAL'])>0)
                    $hasExtraPositive=true;
            }
            if ($hasExtraPositive) {
                $idpag=$snapshot['payment']['idpag']??null;
                if ((!is_int($idpag)&&!is_string($idpag))||!ctype_digit((string)$idpag)||(int)$idpag<=0)
                    throw SifException::conflict('Course receipt lacks its original IDPAG');
                $courseChange=TransitionalCourseChangeCollectionEvidence::forCollection($db,$idInsc,(int)$idpag,$uuidPayment);
                $feeAnchor=TransitionalCourseChangeCollectionEvidence::collectibleFeeLine(
                    $courseChange,$uuidFactura,$idInsc,$this->cents($invoiceTotal),$invoiceLines);
                if ($feeAnchor!==null) {
                    if ($feeAnchor!==(int)$line['ID']||$expectedCents>TransitionalCourseChangeCollectionEvidence::feeReceiptCapacity(
                        $courseChange,$this->cents($line['TOTAL']),$invoiceLines)
                        ||$expectedCents!==$receiptCents||!empty($invoiceResult['multiple_allocations']))
                        throw SifException::conflict('UC071 receipt is not a single verified enrollment invoice collection');
                    TransitionalCourseChangeCollectionEvidence::assertFeeReceiptLocked(
                        $db,$courseChange,$uuidPayment,$expectedCents);
                }
            }
            if ($feeAnchor===null) {
                $sumCents = 0;
                $productFound = false;
                foreach ($invoiceLines as $fiscalLine) {
                    $amountCents = $this->signedCents($fiscalLine['TOTAL']);
                    if ((string) ($fiscalLine['SOURCE_TYPE'] ?? '') === 'INSCRIPCIO'
                        && (int) ($fiscalLine['SOURCE_ID'] ?? 0) === $idInsc) {
                        if ($productFound || $amountCents <= 0
                            || $this->cents($fiscalLine['DESC_IMPORT']) !== 0
                        ) {
                            throw SifException::conflict('Ambiguous enrollment product line');
                        }
                        $productFound = true;
                    } elseif ($amountCents >= 0
                        || trim((string) ($fiscalLine['SOURCE_TYPE'] ?? '')) !== ''
                        || $fiscalLine['SOURCE_ID'] !== null
                        || $this->cents($fiscalLine['IMPORT_BASE']) !== 0
                        || $this->cents($fiscalLine['DESC_IMPORT']) !== -$amountCents
                    ) {
                        throw SifException::conflict('Course invoice contains unrelated financial lines');
                    }
                    $sumCents += $amountCents;
                }
                if (!$productFound || $sumCents !== $this->cents($invoiceTotal)
                    || $this->cents($line['TOTAL']) < $expectedCents) {
                    throw SifException::conflict(
                        'Course invoice gross/discount lines do not reconcile with confirmed net receipt'
                    );
                }
            }

            }
            $movement = $this->movements->insertOrReuseExternalAllocation(
                $db,
                [
                    'idempotency_key' => sprintf(
                        'FUND|CURS|ORDER:%s|INSC:%d',
                        $dsOrder,
                        $idInsc
                    ) . (!empty($invoiceResult['multiple_allocations']) ? '|INVOICE:' . $uuidFactura : ''),
                    'order' => (int) ($invoiceResult['allocation_order'] ?? 1),
                    'uuid_payment' => $uuidPayment,
                    'uuid_factura' => $uuidFactura,
                    'invoice_line_id' => (int) $line['ID'],
                    'id_insc' => $idInsc,
                    'amount' => $this->amount($expectedCents),
                    'currency' => 'EUR',
                    'uuid_operation' => $snapshot['operation']['uuid']
                        ?? $snapshot['operation']['uuid_operation'] ?? null,
                    'correlation_id' => 'REDSYS|' . $dsOrder,
                    'notes' => 'UC-014 course external payment allocation',
                ]
            );

            if (($line['SHARED_UC004']??false)===true) {
                $members=GroupedUc004Coverage::readAll($db,$uuidFactura,true,$groupedReplay);
                GroupedUc004Coverage::paidByMember($db,$uuidFactura,$members,true);
            }
            if ($ownsTransaction) {
                $db->commit();
            }

            return [
                'count' => 1,
                'amount' => $this->amount($expectedCents),
                'movements' => [$movement],
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function cents(mixed $value): int
    {
        $value = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value)) {
            throw SifException::validation('Invalid decimal amount in course allocation');
        }

        [$euros, $decimal] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($decimal, 2, '0');
    }

    private function signedCents(mixed $value): int
    {
        $raw = trim((string) $value);
        $negative = str_starts_with($raw, '-');
        if ($negative) {
            $raw = substr($raw, 1);
        }
        $cents = $this->cents($raw);
        return $negative ? -$cents : $cents;
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

