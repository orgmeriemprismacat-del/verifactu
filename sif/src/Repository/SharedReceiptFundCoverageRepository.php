<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/**
 * Locked per-product NET fiscal balances for a PACK/GRUP receipt.
 *
 * The commercial line link, not gross factura_linia.TOTAL, is the net cap.
 * Previously paid money is evidenced by confirmed CHARGE fund lots, and must
 * reconcile per invoice with the SIF payment_allocation ledger.
 */
final class SharedReceiptFundCoverageRepository
{
    /** Check ALL existing fiscal invoices before returning a bank order,
     * exactly as settlement does (including fully paid previous invoices).
     * A new F1 does not yet exist and will be checked by the worker.
     */
    public function assertPriorCoverageForCheckout(\PDO $db, string $uuidOperation, array $fiscal): void
    {
        if (!$db->inTransaction() || ($fiscal['uuid_operation'] ?? null) !== $uuidOperation
            || !is_array($fiscal['issued_coverage'] ?? null)) {
            throw SifException::conflict('Shared checkout fund preflight requires locked fiscal routing');
        }
        $targets = [];
        $paid = [];
        foreach ($fiscal['issued_coverage'] as $invoice) {
            $uuid = strtolower((string) $invoice['uuid_factura']);
            $targets[] = ['uuid_factura' => $uuid];
            $paid[$uuid] = $invoice['allocated_before'];
        }
        if ($targets !== []) {
            $this->lockForSettlement($db, $uuidOperation, $targets, $paid);
        }
    }

    /**
     * @param list<array{uuid_factura:string,amount:string}> $targetInvoices
     * @param array<string,string> $paidBeforeByInvoice
     * @return array{rows:list<array<string,mixed>>,products_by_invoice:array<string,list<array<string,mixed>>>}
     */
    public function lockForSettlement(
        \PDO $db,
        string $uuidOperation,
        array $targetInvoices,
        array $paidBeforeByInvoice, bool $jointNative=false
    ): array {
        if (!$db->inTransaction() || $targetInvoices === []) {
            throw SifException::conflict('Shared fund coverage requires transaction and invoice routing');
        }

        $fundSource=HistoricalFundFiscalLinkRepository::fiscalSource($db);
        if($fundSource==='enrollment_fund_movement_fiscal_attribution'){
            // Lock physical money, not the derived UNION view. The append-only
            // attribution owner uses the very same original movement lock.
            $raw=$db->prepare('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_OPERATION=? ORDER BY UUID_MOVEMENT FOR UPDATE');
            $raw->execute([$uuidOperation]);$raw->fetchAll(\PDO::FETCH_COLUMN);
            $bound=$db->prepare('SELECT m.UUID_PAYMENT FROM historical_fund_fiscal_slice h JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=h.UUID_MOVEMENT WHERE m.UUID_OPERATION=? LIMIT 1');
            $bound->execute([$uuidOperation]);$receipt=$bound->fetchColumn();
            if($receipt!==false){
                $q=$db->prepare('SELECT SOURCE_TYPE,SOURCE_ID FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE');
                $q->execute([$uuidOperation]);$op=$q->fetch(\PDO::FETCH_ASSOC);
                if(!$op||!preg_match('/^IDPAG:([1-9][0-9]*)(?:\|PACK:.+)?$/D',$op['SOURCE_ID'],$m)
                    ||!in_array($op['SOURCE_TYPE'],['PACK_PAYMENT','GRUP_INVOICE'],true))
                    throw SifException::conflict('Historic shared commercial identity unavailable');
                (new \Prisma\Sif\Service\SharedReceiptLegacyProjectionService())->readDebtFamily($db,$uuidOperation,(string)$receipt,$op['SOURCE_TYPE']==='PACK_PAYMENT'?'PACK':'GRUP',(int)$m[1]);
            }
        }
        $rows = [];
        $byInvoice = [];
        $seenInvoices = [];
        foreach ($targetInvoices as $target) {
            $invoice = strtolower((string) ($target['uuid_factura'] ?? ''));
            if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $invoice)
                || isset($seenInvoices[$invoice])) {
                throw SifException::conflict('Duplicate or invalid routed invoice');
            }
            $seenInvoices[$invoice] = true;

            $stmt = $db->prepare(
                'SELECT l.UUID_LINE, col.SNAPSHOT_JSON, l.LINKED_AMOUNT, fl.ID, fl.ORDRE,
                        fl.UUID_FACTURA, fl.SOURCE_TYPE, fl.SOURCE_ID, fl.TOTAL
                 FROM commercial_operation_line col
                 JOIN operation_line_invoice_link l ON l.UUID_LINE = col.UUID_LINE
                 JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
                 WHERE col.UUID_OPERATION = ? AND fl.UUID_FACTURA = ?
                 ORDER BY fl.ORDRE, fl.ID FOR UPDATE'
            );
            $stmt->execute([$uuidOperation, $invoice]);
            $materializations = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if ($materializations === []) {
                throw SifException::conflict('Shared invoice has no immutable commercial line links');
            }

            if(Uc004MultilineEconomicJournal::discover($db,$invoice)!==null){
                $account=Uc004MultilineEconomicJournal::snapshot($db,$invoice);
                $family=$jointNative?(\Prisma\Sif\Service\Uc004MultilineCommercialBinding::linkedFamilies($db,$account)[$uuidOperation]??null):
                    \Prisma\Sif\Service\Uc004MultilineCommercialBinding::linkedFamily($db,$account);
                if(($family['operation']??null)!==$uuidOperation)
                    throw SifException::conflict('UC004 specialist fiscal binding missing');
                $products=[];$seen=[];$sumPaid=0;
                $lineTotal=0;foreach($account['targets'] as $key=>$t)if($t['kind']==='MEMBER'&&(!$jointNative||in_array($t['id_insc'],$family['ids'],true)))$lineTotal+=$account['state']['balances'][$key]['total'];
                foreach($materializations as $i=>$link){
                    $frozen=json_decode((string)$link['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                    $id=(int)($frozen['source_id']??0);$key='M:'.$id;
                    $target=$account['targets'][$key]??null;
                    $net=$this->cents($link['LINKED_AMOUNT']);$paid=$account['state']['paid'][$key]??null;
                    if(($frozen['source_type']??null)!=='INSCRIPCIO'||isset($seen[$key])||!$target||($jointNative&&!in_array($id,$family['ids'],true))||$paid===null
                        ||(int)$link['ID']!==$account['course_line_id']||$net!==$target['total']
                        ||$account['state']['balances'][$key]['total']<0||$paid>$account['state']['balances'][$key]['total'])
                        throw SifException::conflict('UC004 specialist fiscal member is not fully proven');
                    $net=$account['state']['balances'][$key]['total'];
                    // Prior funds need the actual specialist ownership rows,
                    // not merely a coincident member ID or entity receipt.
                    $q=$db->prepare("SELECT m.UUID_MOVEMENT FROM enrollment_fund_movement m LEFT JOIN shared_receipt_fund_ownership o
                        ON o.UUID_MOVEMENT=m.UUID_MOVEMENT AND o.UUID_PAYMENT=m.UUID_PAYMENT WHERE m.UUID_FACTURA=? AND m.ID_INSC_DESTI=?
                        AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' AND (o.UUID_MOVEMENT IS NULL OR m.UUID_OPERATION<>? OR m.UUID_OPERATION IS NULL) LIMIT 1 FOR UPDATE");
                    $q->execute([$invoice,$id,$uuidOperation]);
                    if($q->fetchColumn()!==false)throw SifException::conflict('UC004 preceding member receipt requires specialist ownership review');
                    $seen[$key]=true;$sumPaid+=$paid;$lineId=$account['course_line_id'];
                    $products[]=['uuid_line'=>strtolower($link['UUID_LINE']),'ordinal'=>$i+1,'net_amount'=>$this->money($net),
                        'covered_before'=>$this->money($paid),'invoice_line_id'=>$lineId,'id_insc'=>$id]+($net===0?['native_closed'=>true]:[]);
                    $rows[]=['uuid_factura'=>$invoice,'invoice_line_id'=>$lineId,'id_insc'=>$id,'total'=>$this->money($net),
                        'line_total'=>$this->money($lineTotal),'paid_before'=>$this->money($paid)]+($net===0?['native_closed'=>true]:[]);
                }
                if(count($seen)!==($jointNative?count($family['ids']):count($account['members']))||$sumPaid!==$this->cents($paidBeforeByInvoice[$invoice]??null))
                    throw SifException::conflict('UC004 specialist commercial scope incomplete');
                $byInvoice[$invoice]=$products;continue;
            }

            $sliceColumn=$fundSource==='enrollment_fund_movement_fiscal_attribution'?'fm.FISCAL_SLICE_ID':'NULL AS FISCAL_SLICE_ID';
            $fundStmt = $db->prepare(
                'SELECT fm.UUID_MOVEMENT,fm.ID_FACTURA_LINIA, CASE WHEN fm.MOVEMENT_TYPE=\'REFUND_EXIT\' THEN fm.ID_INSC_ORIGEN ELSE fm.ID_INSC_DESTI END AS ID_INSC_DESTI, fm.IMPORT,
                        fm.MOVEMENT_TYPE, pt.ESTAT, pt.TIPUS_MOVIMENT, fm.UUID_OPERATION, '.$sliceColumn.',
                        own.UUID_MOVEMENT AS VERIFIED_OWNERSHIP
                 FROM '.$fundSource.' fm
                 JOIN payment_transaction pt ON pt.UUID_PAYMENT = fm.UUID_PAYMENT
                 LEFT JOIN shared_receipt_fund_ownership own
                   ON own.UUID_MOVEMENT = fm.UUID_MOVEMENT
                  AND own.UUID_PAYMENT = fm.UUID_PAYMENT
                 WHERE fm.UUID_FACTURA = ?
                 ORDER BY fm.ID, fm.ID_FACTURA_LINIA'.($fundSource==='enrollment_fund_movement_fiscal_attribution'?'':' FOR UPDATE')
            );
            $fundStmt->execute([$invoice]);
            $funds = [];
            foreach ($fundStmt->fetchAll(\PDO::FETCH_ASSOC) as $lot) {
                $kind=$lot['MOVEMENT_TYPE'];$adjustment=$kind!=='EXTERNAL_ALLOCATION';
                if((string)$lot['ESTAT']!=='CONFIRMED'||(($adjustment||$lot['FISCAL_SLICE_ID']!==null)&&($lot['UUID_OPERATION']??null)!==$uuidOperation))
                    throw SifException::conflict('Historic fund operation or confirmation differs');
                $delta=$this->cents($lot['IMPORT']);
                if($adjustment){
                    $m=\Prisma\Sif\Service\InvoicePaymentLinkService::one($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$lot['UUID_MOVEMENT']]);
                    if(!$m||$lot['FISCAL_SLICE_ID']!==null||(int)$m['ID_FACTURA_LINIA']!==(int)$lot['ID_FACTURA_LINIA']
                        ||($kind==='COMPENSATION_ALLOCATION'&&$lot['TIPUS_MOVIMENT']!=='COMPENSATION')||($kind==='REFUND_EXIT'&&$lot['TIPUS_MOVIMENT']!=='REFUND'))
                        throw SifException::conflict('Historic adjustment fund differs from original');
                    $delta=\Prisma\Sif\Service\Uc004NonNativeCompensationLedger::adjustment($db,$m,$invoice,(int)$lot['ID_INSC_DESTI'],$uuidOperation)['delta'];
                }elseif($lot['TIPUS_MOVIMENT']!=='CHARGE'||trim((string)($lot['VERIFIED_OWNERSHIP']??''))==='')
                    throw SifException::conflict('Historic fund requires specialist ownership');
                $key = (int) $lot['ID_FACTURA_LINIA'];
                $insc = (int) $lot['ID_INSC_DESTI'];
                if ($key <= 0 || $insc <= 0) {
                    throw SifException::conflict('Historic fund lot lacks fiscal line or enrollment');
                }
                $funds[$key]['insc'][$insc] = true;
                $funds[$key]['paid'] = ($funds[$key]['paid'] ?? 0)
                    + $delta;
            }

            $sumNet = 0;
            $sumPaid = 0;
            $seenLines = [];
            $products = [];
            foreach ($materializations as $i => $link) {
                $uuidLine = strtolower((string) $link['UUID_LINE']);
                $lineId = (int) $link['ID'];
                $idInsc = (int) $link['SOURCE_ID'];
                $net = $this->cents($link['LINKED_AMOUNT']);
                $paid = $funds[$lineId]['paid'] ?? 0;
                if (isset($seenLines[$lineId]) || isset($seenLines[$uuidLine])
                    || $lineId <= 0 || $idInsc <= 0
                    || (string) $link['SOURCE_TYPE'] !== 'INSCRIPCIO'
                    || $net <= 0 || $paid<0 || $paid > $net
                    || (isset($funds[$lineId]) && (
                        count($funds[$lineId]['insc']) !== 1
                        || !isset($funds[$lineId]['insc'][$idInsc])
                    ))) {
                    throw SifException::conflict('Fund and fiscal commercial-line identity mismatch');
                }
                $seenLines[$lineId] = true;
                $seenLines[$uuidLine] = true;
                unset($funds[$lineId]);
                $sumNet += $net;
                $sumPaid += $paid;
                $products[] = [
                    'uuid_line' => $uuidLine,
                    'ordinal' => $i + 1,
                    'net_amount' => $this->money($net),
                    'covered_before' => $this->money($paid),
                    'invoice_line_id' => $lineId,
                    'id_insc' => $idInsc,
                ];
                $rows[] = [
                    'uuid_factura' => $invoice,
                    'invoice_line_id' => $lineId,
                    'id_insc' => $idInsc,
                    'total' => $this->money($net),
                    'line_total' => $this->money($net),
                    'paid_before' => $this->money($paid),
                ];
            }
            if ($funds !== []) {
                throw SifException::conflict('Historic fund lot is unrelated to shared commercial coverage');
            }
            $head = $db->prepare('SELECT TOTAL FROM factura WHERE UUID_FACTURA = ? FOR UPDATE');
            $head->execute([$invoice]);
            $total = $head->fetchColumn();
            if (!is_string($total) || $sumNet !== $this->cents($total)
                || $sumPaid !== $this->cents($paidBeforeByInvoice[$invoice] ?? null)) {
                throw SifException::conflict('Invoice net or previous funds do not reconcile with payment ledger');
            }
            $byInvoice[$invoice] = $products;
        }
        return ['rows' => $rows, 'products_by_invoice' => $byInvoice];
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Shared funds require exact EUR amounts');
        }
        [$whole, $part] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($part, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}


