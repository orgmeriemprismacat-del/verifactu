<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/**
 * Identifies the COMPLETE SIF invoice/enrollment scope before a new ordered
 * manual receipt. Never trusts invoice selection to define the operation.
 *
 * This is discovery only. Caller acquires coordination locks for ALL returned
 * enrollments, then calls discover() again and compares both snapshots before
 * touching fiscal/payment rows. The eventual coverage read uses FOR UPDATE.
 */
final class ManualSharedGlobalInvoiceScopeRepository
{
    /**
     * @return array{invoices:list<string>,enrollment_ids:list<int>,line_keys:list<string>}
     */
    public function discover(\PDO $db, string $uuidOperation): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('Global manual receipt scope requires active transaction');
        }
        if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuidOperation) !== 1) {
            throw SifException::validation('Invalid commercial operation for global manual receipt scope');
        }
        $commercial = $db->prepare('SELECT SNAPSHOT_JSON FROM commercial_operation_line
            WHERE UUID_OPERATION=? ORDER BY ORDRE LIMIT 501');
        $commercial->execute([$uuidOperation]);
        $members = [];
        foreach ($commercial->fetchAll(\PDO::FETCH_COLUMN) as $raw) {
            $snapshot = json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR);
            $id = (string)($snapshot['source_id']??'');
            if (($snapshot['source_type']??null)!=='INSCRIPCIO'||!preg_match('/^[1-9][0-9]{0,9}$/D',$id)
                ||isset($members[(int)$id])) throw SifException::conflict('Invalid frozen shared member');
            $members[(int)$id]=true;
        }
        if (count($members)<2||count($members)>500) throw SifException::conflict('Invalid complete shared scope');
        $memberIds=array_keys($members);sort($memberIds,SORT_NUMERIC);
        $query = $db->prepare(
            "SELECT fl.UUID_FACTURA, fl.ID AS LINE_ID,
                    fl.SOURCE_TYPE, fl.SOURCE_ID,col.SNAPSHOT_JSON
             FROM commercial_operation_line col
             JOIN operation_line_invoice_link oil ON oil.UUID_LINE = col.UUID_LINE
             JOIN factura_linia fl ON fl.ID = oil.FACTURA_LINE_ID
             WHERE col.UUID_OPERATION = ?
             ORDER BY fl.ID, fl.UUID_FACTURA
             LIMIT 101"
        );
        $query->execute([$uuidOperation]);
        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || $rows === [] || count($rows) > 100) {
            throw SifException::conflict('Global manual receipt scope is empty or exceeds supported size');
        }
        $invoiceSet = [];
        $enrollmentSet = [];
        $lineSet = [];
        $native=[];foreach ($rows as $row) {
            $uuid = strtolower(trim((string) ($row['UUID_FACTURA'] ?? '')));
            $lineId = (int) ($row['LINE_ID'] ?? 0);
            $sourceId = (string) ($row['SOURCE_ID'] ?? '');
            $sourceType=$row['SOURCE_TYPE']??null;$lineKey=(string)$lineId;
            if(Uc004MultilineEconomicJournal::discover($db,$uuid)!==null){
                $a=$native[$uuid]??=Uc004MultilineEconomicJournal::snapshot($db,$uuid);
                $product=json_decode($row['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                $sourceId=(string)($product['source_id']??'');
                if(($product['source_type']??null)!=='INSCRIPCIO'||!isset($a['targets']['M:'.$sourceId])||$lineId!==$a['course_line_id'])
                    throw SifException::conflict('UC004 global fiscal member coverage changed');
                $family=\Prisma\Sif\Service\Uc004MultilineCommercialBinding::linkedFamily($db,$a);
                if(($family['operation']??null)!==$uuidOperation)throw SifException::conflict('UC004 unrelated commercial member');
                $sourceType='INSCRIPCIO';$lineKey=$lineId.':'.$sourceId;
            }
            if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid)
                || $sourceType !== 'INSCRIPCIO'
                || preg_match('/^[1-9][0-9]*$/D', $sourceId) !== 1
                || $lineId <= 0 || (int) $sourceId <= 0
                || !isset($members[(int)$sourceId]) || isset($lineSet[$lineKey])) {
                throw SifException::conflict('Global manual receipt has invalid or duplicate fiscal line scope');
            }
            $invoiceSet[$uuid] = true;
            $enrollmentSet[(int) $sourceId] = true;
            $lineSet[$lineKey] = $uuid . '|' . $lineId . '|' . $sourceId;
        }
        if (count($invoiceSet) > 50) {
            throw SifException::conflict('Global manual receipt covers too many original invoices');
        }
        $invoices = array_keys($invoiceSet);
        sort($invoices, SORT_STRING);
        $enrollmentIds = array_keys($enrollmentSet);
        sort($enrollmentIds, SORT_NUMERIC);
        $lineKeys = array_values($lineSet);
        sort($lineKeys, SORT_STRING);
        return [
            'invoices' => $invoices,
            'enrollment_ids' => $enrollmentIds,
            'commercial_enrollment_ids' => $memberIds,
            'line_keys' => $lineKeys,
        ];
    }
}
