<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/**
 * Read a complete, locked SIF fiscal coverage graph for one PACK/GRUP
 * commercial obligation. Only safe, unrectified invoices with fully
 * attributable commercial-line coverage can be routed automatically.
 *
 * Does NOT issue invoices, record charges, or infer a recipient from legacy.
 * Caller must lock/reconcile the Redsys intent, fiscal recipient and IDPAG.
 */
final class SharedCommercialInvoiceCoverageRepository
{
    /**
     * @return array{source_type:string,uuid_operation:string,contract_total:string,
     *   paid_before:string,recipient_key:?string,
     *   issued_coverage:list<array{uuid_factura:string,issue_order:int,covered_amount:string,allocated_before:string,recipient_key:string}>}
     */
    public function lockCoverage(\PDO $db, string $uuidOperation, bool $lock = true): array
    {
        if (!$db->inTransaction()) {
            throw new \RuntimeException('Shared fiscal coverage requires an active SIF transaction');
        }
        $uuidOperation = strtolower(trim($uuidOperation));
        if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuidOperation) !== 1) {
            throw SifException::validation('Invalid commercial operation UUID');
        }

        $operationStmt = $db->prepare(
            'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, NET_AMOUNT, UUID_FACTURA
             FROM commercial_operation WHERE UUID_OPERATION = ?' . ($lock ? ' FOR UPDATE' : '')
        );
        $operationStmt->execute([$uuidOperation]);
        $operation = $operationStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($operation)
            || !in_array((string) $operation['SOURCE_TYPE'], ['PACK_PAYMENT', 'GRUP_INVOICE'], true)
            || trim((string) ($operation['SOURCE_ID'] ?? '')) === '') {
            throw SifException::conflict('Missing or unsupported shared commercial obligation');
        }
        $contract = $this->cents($operation['NET_AMOUNT']);
        if ($contract <= 0) {
            throw SifException::conflict('Shared commercial obligation must be positive');
        }

        // Locks the complete commercial obligation BEFORE reading its fiscal
        // links. An unlinked invoice pointer is NOT proof of complete coverage.
        $lineStmt = $db->prepare(
            'SELECT UUID_LINE, NET_AMOUNT
             FROM commercial_operation_line
             WHERE UUID_OPERATION = ? ORDER BY UUID_LINE' . ($lock ? ' FOR UPDATE' : '')
        );
        $lineStmt->execute([$uuidOperation]);
        $lineRows = $lineStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($lineRows) || $lineRows === []) {
            throw SifException::conflict('Shared obligation has no financial commercial lines');
        }

        $caps = [];
        $lineSum = 0;
        foreach ($lineRows as $line) {
            $uuidLine = strtolower((string) ($line['UUID_LINE'] ?? ''));
            $cents = $this->cents($line['NET_AMOUNT'] ?? null);
            if ($uuidLine === '' || isset($caps[$uuidLine]) || $cents <= 0) {
                throw SifException::conflict('Shared obligation has invalid or duplicated commercial lines');
            }
            $caps[$uuidLine] = ['cap' => $cents, 'linked' => 0];
            $lineSum += $cents;
        }
        if ($lineSum !== $contract) {
            throw SifException::conflict('Shared contract total differs from its commercial line totals');
        }

        $linkStmt = $db->prepare(
            'SELECT col.UUID_LINE, col.SNAPSHOT_JSON, l.FACTURA_LINE_ID, l.LINK_TYPE, l.LINKED_AMOUNT,
                    fl.UUID_FACTURA, fl.TOTAL AS FISCAL_LINE_TOTAL,
                    fl.SOURCE_TYPE AS FISCAL_SOURCE_TYPE, fl.SOURCE_ID AS FISCAL_SOURCE_ID
             FROM commercial_operation_line col
             JOIN operation_line_invoice_link l ON l.UUID_LINE = col.UUID_LINE
             JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
             WHERE col.UUID_OPERATION = ?
             ORDER BY col.UUID_LINE, l.FACTURA_LINE_ID' . ($lock ? ' FOR UPDATE' : '')
        );
        $linkStmt->execute([$uuidOperation]);
        $linkRows = $linkStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($linkRows)) {
            throw SifException::conflict('Could not lock fiscal coverage links');
        }

        $byInvoice = [];
        $seenLinks = [];
        $seenFiscalLineIds = [];
        $inscriptionByCommercialLine = [];
        $coveredTotal = 0;$multiline=[];$effectivePrices=[];$partitions=[];$linkCounts=array_count_values(array_column($linkRows,'UUID_LINE'));
        // Reduce each commercial cap exactly once, not once per fiscal root.
        foreach($linkRows as $link){
            $product=$link['UUID_LINE'];$uuid=$link['UUID_FACTURA'];
            if(($linkCounts[$product]??0)<2||isset($partitions[$product])||Uc004MultilineEconomicJournal::discover($db,$uuid)===null)continue;
            $snap=json_decode($link['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $parts=\Prisma\Sif\Service\Uc004MultilineCommercialBinding::existingPartition($db,$product,(int)$snap['source_id'],$caps[$product]['cap']);
            $effective=array_sum(array_column($parts,'effective'));
            $contract-=$caps[$product]['cap']-$effective;$caps[$product]['cap']=$effective;
            $effectivePrices[$product]=$this->money($effective);$partitions[$product]=$parts;
        }
        foreach ($linkRows as $link) {
            $uuidLine = strtolower((string) $link['UUID_LINE']);
            $invoiceUuid = strtolower((string) ($link['UUID_FACTURA'] ?? ''));
            $lineId = (int) ($link['FACTURA_LINE_ID'] ?? 0);
            $key = $uuidLine . ':' . $lineId;
            $idInsc = (int) ($link['FISCAL_SOURCE_ID'] ?? 0);
            $amount = $this->cents($link['LINKED_AMOUNT'] ?? null);
            $account=null;$lineKey=(string)$lineId;$sourceType=$link['FISCAL_SOURCE_TYPE']??null;
            if(Uc004MultilineEconomicJournal::discover($db,$invoiceUuid)!==null){
                $account=$multiline[$invoiceUuid]??=Uc004MultilineEconomicJournal::snapshot($db,$invoiceUuid);
                $frozen=json_decode((string)$link['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                $idInsc=(int)($frozen['source_id']??0);
                $member=$account['targets']['M:'.$idInsc]??null;
                if(($frozen['source_type']??null)!=='INSCRIPCIO'||!$member||$lineId!==$account['course_line_id']
                    ||$amount!==$member['total']||!isset($caps[$uuidLine]))
                    throw SifException::conflict('UC004 commercial link has no exact frozen member price');
                // A shared physical fiscal line is not a shared commercial member.
                $sourceType='INSCRIPCIO';$lineKey=$lineId.':'.$idInsc;
                if(isset($partitions[$uuidLine])){
                    $part=$partitions[$uuidLine][$invoiceUuid]??null;
                    if(!$part||$part['net']!==$amount)throw SifException::conflict('UC004 commercial partition changed');
                    $amount=$part['effective'];
                }else{
                    if($caps[$uuidLine]['linked']!==0)throw SifException::conflict('UC004 commercial member already linked');
                    $effective=\Prisma\Sif\Service\Uc004MultilineCommercialBinding::effective($account,$idInsc,$caps[$uuidLine]['cap'],$amount);
                    $contract-=$caps[$uuidLine]['cap']-$effective;
                    $caps[$uuidLine]['cap']=$effective;$amount=$effective;$effectivePrices[$uuidLine]=$this->money($effective);
                }
            }

            if (!isset($caps[$uuidLine]) || $lineId <= 0 || isset($seenLinks[$key])
                || isset($seenFiscalLineIds[$lineKey])
                || $sourceType !== 'INSCRIPCIO'
                || $idInsc <= 0
                || (isset($inscriptionByCommercialLine[$uuidLine])
                    && $inscriptionByCommercialLine[$uuidLine] !== $idInsc)
                || (string) ($link['LINK_TYPE'] ?? '') !== 'MATERIALISED_AS'
                || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $invoiceUuid) !== 1
                || ($amount <= 0 && $account===null) || $amount > $this->cents($link['FISCAL_LINE_TOTAL'] ?? null)) {
                throw SifException::conflict('Shared commercial invoice link is not trustworthy');
            }
            $seenLinks[$key] = true;
            $seenFiscalLineIds[$lineKey] = true;
            $inscriptionByCommercialLine[$uuidLine] = $idInsc;
            $caps[$uuidLine]['linked'] += $amount;
            if ($caps[$uuidLine]['linked'] > $caps[$uuidLine]['cap']) {
                throw SifException::conflict('Shared fiscal materialization exceeds a commercial line');
            }
            $byInvoice[$invoiceUuid] = ($byInvoice[$invoiceUuid] ?? 0) + $amount;
            $coveredTotal += $amount;
        }
        if ($coveredTotal > $contract) {
            throw SifException::conflict('Shared invoice coverage exceeds the contractual amount');
        }
        $primary = strtolower(trim((string) ($operation['UUID_FACTURA'] ?? '')));
        if (($byInvoice !== [] && ($primary === '' || !isset($byInvoice[$primary])))
            || ($byInvoice === [] && $primary !== '')) {
            throw SifException::conflict('Primary invoice pointer and fiscal line ledger differ');
        }

        $coverage = [];
        $paidTotal = 0;
        $recipient = null;
        $orders = [];
        foreach ($byInvoice as $uuid => $netCents) {
            $fiscalStmt = $db->prepare(
                'SELECT f.TOTAL, f.ESTAT_FACTURA, f.TIPUS_FACTURA, f.TIPUS_SERIE, f.BILLING_NIF_CIF,
                        (SELECT MIN(fr.FISCAL_ORDER) FROM factura_registres fr
                         WHERE fr.UUID_FACTURA = f.UUID_FACTURA) AS ISSUE_ORDER,
                        EXISTS(SELECT 1 FROM factura_rectificacio x
                               WHERE x.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA) AS HAS_RECTIFICATION
                 FROM factura f WHERE f.UUID_FACTURA = ?' . ($lock ? ' FOR UPDATE' : '')
            );
            $fiscalStmt->execute([$uuid]);
            $fiscal = $fiscalStmt->fetch(\PDO::FETCH_ASSOC);
            $issueOrder = (int) ($fiscal['ISSUE_ORDER'] ?? 0);
            $nif = strtoupper(preg_replace('/[\s.\-]/u', '', (string) ($fiscal['BILLING_NIF_CIF'] ?? '')));
            if (!is_array($fiscal)
                || !in_array($fiscal['ESTAT_FACTURA']??null,isset($multiline[$uuid])?['ISSUED','RECTIFIED']:['ISSUED'],true)
                || (string) ($fiscal['TIPUS_FACTURA'] ?? '') !== 'F1'
                || (!isset($multiline[$uuid])&&(int) ($fiscal['HAS_RECTIFICATION'] ?? 1) !== 0)
                || $issueOrder < 1 || isset($orders[$issueOrder]) || $nif === ''
                || (!isset($multiline[$uuid])&&$this->cents($fiscal['TOTAL']) !== $netCents)) {
                throw SifException::conflict('Shared fiscal invoice has unverified status, recipient or net coverage');
            }
            $orders[$issueOrder] = true;
            $key = 'NIF:' . $nif;
            if ($recipient !== null && $recipient !== $key) {
                throw SifException::conflict('Multiple fiscal invoice recipients require partitioned settlement');
            }
            $recipient = $key;

            if(isset($multiline[$uuid])){
                $a=$multiline[$uuid];$allocated=0;$memberTotal=0;
                if(!preg_match('/^IDPAG:([1-9][0-9]*)(?:\|PACK:[1-9][0-9]*)?$/D',$operation['SOURCE_ID'],$m))
                    throw SifException::conflict('UC004 commercial operation source changed');
                $members=\Prisma\Sif\Service\Uc004MultilineCommercialBinding::assertLinked($db,$a,$uuidOperation,
                    $operation['SOURCE_TYPE']==='PACK_PAYMENT'?'PACK':'GRUP',(int)$m[1]);
                foreach($a['targets'] as $target=>$member)if($member['kind']==='MEMBER'&&isset($members[$member['id_insc']])){
                    if(!isset($seenFiscalLineIds[$a['course_line_id'].':'.$member['id_insc']]))
                        throw SifException::conflict('UC004 commercial materialization incomplete');
                    $memberTotal+=$a['state']['balances'][$target]['total'];$allocated+=$a['state']['paid'][$target];
                }
                if($memberTotal!==$netCents||$allocated>$netCents)throw SifException::conflict('UC004 commercial member total changed');
                $paidTotal+=$allocated;
                $coverage[]=['uuid_factura'=>$uuid,'issue_order'=>$issueOrder,'covered_amount'=>$this->money($netCents),
                    'allocated_before'=>$this->money($allocated),'recipient_key'=>$key];
                continue;
            }

            $paidStmt = $db->prepare(
                'SELECT pt.TIPUS_MOVIMENT, pt.ESTAT, pa.IMPORT_ASSIGNAT
                 FROM payment_allocation pa
                 JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA = ?
                 ORDER BY pt.ID, pa.ID' . ($lock ? ' FOR UPDATE' : '')
            );
            $paidStmt->execute([$uuid]);
            $payments = $paidStmt->fetchAll(\PDO::FETCH_ASSOC);
            $allocated = 0;
            $adjusted=false;
            foreach ($payments as $payment) {
                if((string)$payment['ESTAT']!=='CONFIRMED')throw SifException::conflict('Shared payment is not confirmed');
                if((string)$payment['TIPUS_MOVIMENT']!=='CHARGE'){$adjusted=true;continue;}
                $allocated += $this->cents($payment['IMPORT_ASSIGNAT']);
            }
            if($adjusted){
                $family=\Prisma\Sif\Service\Uc004NonNativeCompensationLedger::family($db,$uuid,true);
                if(!$family||$family['operation']!==$uuidOperation)throw SifException::conflict('Shared historical adjustment owner unavailable');
                $partition=(new \Prisma\Sif\Service\SharedReceiptLegacyProjectionService())->partitionedFamily($db,$family);
                if($partition!==null&&isset($partition['legacy_roots'][$uuid])){
                    // The common owner has verified each legacy partition and
                    // its signed lots independently; do not reclassify the
                    // sibling native root as an alien receipt.
                    $allocated=0;
                    foreach($payments as $payment){
                        $kind=$payment['TIPUS_MOVIMENT'];
                        if(!in_array($kind,['CHARGE','COMPENSATION','REFUND'],true))
                            throw SifException::conflict('Unsupported historical partition adjustment');
                        $allocated+=($kind==='REFUND'?-1:1)*$this->cents($payment['IMPORT_ASSIGNAT']);
                    }
                }else{
                    $account=\Prisma\Sif\Service\Uc004NonNativeCompensationLedger::read($db,$fiscal+['UUID_FACTURA'=>$uuid],$family);
                    $allocated=array_sum(array_column($account['targets'],'paid'));
                }
            }
            if ($allocated<0 || $allocated > $netCents) {
                throw SifException::conflict('Shared invoice is already over-allocated');
            }
            $paidTotal += $allocated;
            $coverage[] = [
                'uuid_factura' => $uuid,
                'issue_order' => $issueOrder,
                'covered_amount' => $this->money($netCents),
                'allocated_before' => $this->money($allocated),
                'recipient_key' => $key,
            ];
        }

        usort($coverage, static fn (array $a, array $b): int => $a['issue_order'] <=> $b['issue_order']);
        return [
            'source_type' => (string) $operation['SOURCE_TYPE'] === 'PACK_PAYMENT' ? 'PACK' : 'GRUP',
            'uuid_operation' => $uuidOperation,
            'contract_total' => $this->money($contract),
            'paid_before' => $this->money($paidTotal),
            'recipient_key' => $recipient,
            'issued_coverage' => $coverage,
        ]+($effectivePrices===[]?[]:['native_effective_prices'=>$effectivePrices]);
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Shared fiscal evidence requires exact decimal EUR amounts');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
