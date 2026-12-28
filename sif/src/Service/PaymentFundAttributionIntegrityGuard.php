<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Exact-cent reconciliation after trusted lot materialization.
 * Requires the same active transaction as the confirmed receipt.
 */
final class PaymentFundAttributionIntegrityGuard
{
    public function assertCompleteCharge(\PDO $db, string $uuidPayment): array
    {
        if (!$db->inTransaction() || trim($uuidPayment) === '') {
            throw new \RuntimeException('Payment fund reconciliation requires a locked transaction');
        }
        $pay = $db->prepare('SELECT IMPORT, TIPUS_MOVIMENT, ESTAT, IDEMPOTENCY_KEY
            FROM payment_transaction WHERE UUID_PAYMENT = ? FOR UPDATE');
        $pay->execute([$uuidPayment]);
        $payment = $pay->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($payment) || $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
            || $payment['ESTAT'] !== 'CONFIRMED') {
            throw SifException::conflict('Fund reconciliation requires a confirmed CHARGE');
        }
        $total = $this->cents($payment['IMPORT']);
        if ($total <= 0) {
            throw SifException::conflict('Confirmed payment amount must be positive');
        }

        $allocations = $db->prepare('SELECT UUID_FACTURA, IMPORT_ASSIGNAT
            FROM payment_allocation WHERE UUID_PAYMENT = ? ORDER BY ID FOR UPDATE');
        $allocations->execute([$uuidPayment]);
        $expected = [];
        $allocated = 0; $native=null;
        foreach ($allocations->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $uuid = trim((string) ($row['UUID_FACTURA'] ?? ''));
            $cents = $this->cents($row['IMPORT_ASSIGNAT'] ?? null);
            if ($uuid === '' || $cents <= 0) {
                throw SifException::conflict('Invalid confirmed invoice payment allocation');
            }
            $expected[$uuid] = ($expected[$uuid] ?? 0) + $cents;
            $allocated += $cents;
        }
        if (!$expected || $allocated !== $total) {
            throw SifException::conflict('Invoice allocations do not conserve the confirmed payment');
        }

        $raw=$db->prepare("SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID FOR UPDATE");
        $raw->execute([$uuidPayment]);$raw->fetchAll(\PDO::FETCH_COLUMN);
        $movements = $db->prepare("SELECT UUID_MOVEMENT, UUID_FACTURA, ID_FACTURA_LINIA,
                ID_INSC_DESTI, IMPORT
            FROM ".\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::fiscalSource($db)."
            WHERE UUID_PAYMENT = ? AND MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
            ORDER BY ID, ID_FACTURA_LINIA");
        $movements->execute([$uuidPayment]);
        $actual = [];
        $seen = []; $logical = [];
        $lots = 0;
        $grouped = [];$groupedPaid=[];
        foreach ($movements->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $uuid = trim((string) ($row['UUID_FACTURA'] ?? ''));
            $idLine = (int) ($row['ID_FACTURA_LINIA'] ?? 0);
            $idInsc = (int) ($row['ID_INSC_DESTI'] ?? 0);
            $amount = $this->cents($row['IMPORT'] ?? null);
            if (!isset($expected[$uuid]) || $idLine <= 0 || $idInsc <= 0 || $amount <= 0) {
                throw SifException::conflict('Orphan or invalid enrollment fund lot');
            }
            $key = $uuid . '|' . $idLine . '|' . $idInsc . '|' . ($row['UUID_MOVEMENT'] ?? '');
            if (isset($seen[$key])) {
                throw SifException::conflict('An original fund lot cannot claim the same invoice line twice');
            }
            $seen[$key] = true;
            $logicalKey = $uuid . '|' . $idLine . '|' . $idInsc;
            if(isset($logical[$logicalKey])){
                $native??=RedsysOrdinaryInvoiceReceiptAssignment::verifiedSplit($db,$uuidPayment,$uuid)??false;
                if($native===false){
                    $links=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::class;
                    if($links::source($db)!=='enrollment_fund_movement_fiscal')
                        throw SifException::conflict('Duplicate direct fiscal lot');
                    $proof=$db->prepare('SELECT l.UUID_MOVEMENT FROM '.$links::bindingSource($db).' l
                        JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.UUID_MOVEMENT
                        WHERE m.UUID_PAYMENT=? AND l.UUID_FACTURA=? AND l.ID_FACTURA_LINIA=? LIMIT 1');
                    $proof->execute([$uuidPayment,$uuid,$idLine]);
                    if($proof->fetchColumn()===false)throw SifException::conflict('Duplicate direct fiscal lot without historical evidence');
                }
            }
            $logical[$logicalKey]=true;


            $line = $db->prepare('SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID
                FROM factura_linia WHERE ID = ? FOR UPDATE');
            $line->execute([$idLine]);
            $invoiceLine = $line->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($invoiceLine) || (string) $invoiceLine['UUID_FACTURA'] !== $uuid) {
                throw SifException::conflict('Fund lot points to an unrelated invoice line');
            }
            if (($invoiceLine['SOURCE_TYPE']??null)==='CURS' && ($invoiceLine['SOURCE_ID']??null)===null) {
                $previous=Uc004MultilinePaymentOwner::previousAccount($db,$uuid);
                $grouped[$uuid] ??= $previous!==null?Uc004MultilineMemberAccount::members($previous,true):GroupedUc004Coverage::readAll($db,$uuid,true,true);
                $member=$grouped[$uuid][$idInsc]??null;
                $groupedPaid[$uuid][$idInsc]=($groupedPaid[$uuid][$idInsc]??0)+$amount;
                if(!$member||(int)$member['ID']!==$idLine||$groupedPaid[$uuid][$idInsc]>$this->cents($member['TOTAL']))
                    throw SifException::conflict('Grouped member fund attribution exceeds frozen capacity');
            }
            if (strtoupper((string) ($invoiceLine['SOURCE_TYPE'] ?? '')) !== 'INSCRIPCIO'
                || (int) ($invoiceLine['SOURCE_ID'] ?? 0) !== $idInsc) {
                $link = $db->prepare("SELECT ID FROM fact_rels
                    WHERE UUID_FACTURA = ? AND ID_FACTURA_LINIA = ?
                    AND SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ? LIMIT 1 FOR UPDATE");
                $link->execute([$uuid, $idLine, $idInsc]);
                if ($link->fetchColumn() === false) {
                    throw SifException::conflict('Fund lot lacks invoice-line enrollment relationship');
                }
            }
            $actual[$uuid] = ($actual[$uuid] ?? 0) + $amount;
            $lots++;
        }
        // Native V7 E slices deliberately have no enrollment fund lot.
        // Count them only from the verified original receipt event.
        foreach($expected as $uuid=>$amount){
            if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuid)===null)continue;
            $a=Uc004MultilinePaymentOwner::previousAccount($db,$uuid)
                ??\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($db,$uuid);
            $parts=$a['state']['roots'][$uuidPayment]??[];
            if(array_sum(array_column($parts,'charged'))!==$amount)throw SifException::conflict('UC004 charge attribution is incomplete');
            foreach($parts as $key=>$part)if(str_starts_with($key,'E:'))
                $actual[$uuid]=($actual[$uuid]??0)+$part['charged'];
        }
        $entity=str_starts_with((string)($payment['IDEMPOTENCY_KEY']??''),ManualExternalTpvInvoiceReceipt::PREFIX)?ManualExternalTpvInvoiceReceipt::jointEntityAmounts($db,$uuidPayment):[];
        foreach($entity as $uuid=>$n){
            if(isset($actual[$uuid])||($expected[$uuid]??null)!==$n)throw SifException::conflict('Joint entity allocation contradicts enrollment funds');
            $actual[$uuid]=$n;
        }
        ksort($actual, SORT_STRING);
        ksort($expected, SORT_STRING);
        if ($lots === 0 || $actual !== $expected) {
            throw SifException::conflict('Enrollment fund lots do not match payment allocations per invoice');
        }
        return [
            'uuid_payment' => $uuidPayment,
            'amount' => $this->money($total),
            'invoice_count' => count($expected),
            'lot_count' => $lots,
        ];
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid exact monetary value');
        }
        $raw = trim((string) $value);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid exact monetary value');
        }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

