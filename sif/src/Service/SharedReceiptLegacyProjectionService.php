<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Post-commit WEB/legacy projection of an already confirmed PACK/GRUP
 * receipt. The SIF database is immutable source of money, not legacy rows.
 *
 * Must be retried on failure by the callback worker. Projected totals are
 * absolute and idempotent; no second CHARGE or invoice is ever generated.
 */
final class SharedReceiptLegacyProjectionService
{
    public function sync(\PDO $sifDb, \PDO $legacyDb, array $sync): array
    {
        $uuidOperation = strtolower(trim((string) ($sync['uuid_operation'] ?? '')));
        $dsOrder = trim((string) ($sync['ds_order'] ?? ''));
        $type = (string) ($sync['source_type'] ?? '');
        $idpag = $this->canonicalPositiveId($sync['idpag'] ?? null);
        if ($idpag === null) {
            throw SifException::validation('Invalid shared legacy IDPAG');
        }
        $movementDate = trim((string) ($sync['movement_date'] ?? ''));
        if (!in_array($type, ['PACK','GRUP'], true) || $idpag <= 0 || $dsOrder === ''
            || $movementDate === '' || !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuidOperation)) {
            throw SifException::validation('Invalid shared legacy reconciliation identity');
        }
        $selectedIds = null;
        $scopedPayment = null;
        if (array_key_exists('recipient_scoped_protocol', $sync)) {
            if ($sync['recipient_scoped_protocol'] !== RecipientScopedReceiptContract::PROTOCOL) {
                throw SifException::conflict('Unknown recipient legacy projection protocol');
            }
            $intent = (new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->findByDsOrder($sifDb, $dsOrder);
            if (!is_array($intent)) throw SifException::conflict('Recipient legacy projection lost its frozen intent');
            $receipt = RecipientScopedReceiptContract::fromIntent($intent);
            if ($receipt['uuid_operation'] !== $uuidOperation || $receipt['source_type'] !== $type
                || $receipt['idpag'] !== $idpag
                || ($sync['selected_inscription_ids'] ?? null) !== $receipt['selected_inscription_ids']) {
                throw SifException::conflict('Recipient legacy projection differs from the selected frozen receipt');
            }
            $requestStmt = $sifDb->prepare(
                'SELECT STATUS, UUID_PAYMENT, SNAPSHOT_SHA256 FROM shared_recipient_payment_request WHERE REQUEST_KEY = ?'
            );
            $requestStmt->execute([$receipt['request_key']]);
            $request = $requestStmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($request) || $request['STATUS'] !== 'SETTLED'
                || !is_string($request['UUID_PAYMENT'])
                || !hash_equals($receipt['snapshot_sha256'], (string) $request['SNAPSHOT_SHA256'])) {
                throw SifException::conflict('Recipient legacy projection has no committed scoped settlement');
            }
            $selectedIds = $receipt['selected_inscription_ids'];
            $scopedPayment = $request['UUID_PAYMENT'];
        }
        $payment = $sifDb->prepare(
            "SELECT UUID_PAYMENT FROM payment_transaction
             WHERE DS_ORDER = ? AND IDPAG = ? AND TIPUS_MOVIMENT = 'CHARGE'
                   AND ESTAT = 'CONFIRMED'"
        );
        $payment->execute([$dsOrder, $idpag]);
        $uuidPayment = $payment->fetchColumn();
        if (!is_string($uuidPayment) || $uuidPayment === '' || $payment->fetchColumn() !== false) {
            throw SifException::conflict('Shared legacy projection requires exactly one confirmed charge');
        }
        if ($scopedPayment !== null && $uuidPayment !== $scopedPayment) {
            throw SifException::conflict('Recipient legacy projection has a different original CHARGE');
        }
        return $this->syncVerified($sifDb,$legacyDb,$uuidOperation,$uuidPayment,$type,$idpag,$movementDate,$selectedIds);
    }

    /** The signed manual workspace verifies the actor-bound terminal audit
     * and actual payment/lots first. Use the actual receipt UUID, never
     * manufacture a Redsys DS_ORDER for a bank movement. */
    public function syncManual(\PDO $sifDb,\PDO $legacyDb,array $receipt):array
    {
        if((!ManualWorkspaceSharedCollection::TERMINAL_RELEASED&&!ManualLinkedRuntime::active('RECOVERY',true)&&!ManualLinkedRuntime::active('SHARED_COLLECTION',true))||getenv('SIF_MANUAL_SHARED_WORKSPACE_PROJECTION_ENABLED')!=='1'
            ||$sifDb->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('sif')
            ||$legacyDb->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('web'))
            throw SifException::unavailable('Manual shared projection is DEV only');
        $uuid=$receipt['uuid_payment']??null;$op=$receipt['uuid_operation']??null;
        $type=$receipt['source_type']??null;$idpag=$receipt['idpag']??null;$date=$receipt['movement_date']??null;
        foreach([$uuid,$op] as $v)if(!is_string($v)||!preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D',$v))
            throw SifException::validation('Invalid original manual shared receipt identity');
        if(!is_int($idpag)||$idpag<=0||!in_array($type,['PACK','GRUP'],true)||!is_string($date)
            ||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))
            throw SifException::validation('Invalid manual shared projection scope');
        $stmt=$sifDb->prepare("SELECT IDPAG,IMPORT,DATA_MOVIMENT,REFERENCIA_BANCARIA,IDEMPOTENCY_KEY
            FROM payment_transaction WHERE UUID_PAYMENT=? AND ESTAT='CONFIRMED' AND TIPUS_MOVIMENT='CHARGE'
            AND METODE='TRANSFERENCIA' AND SOURCE_CHANNEL='INTRANET'");
        $stmt->execute([$uuid]);$row=$stmt->fetch(\PDO::FETCH_ASSOC);
        if(!is_array($row)||(string)$row['IDPAG']!==(string)$idpag||$row['IMPORT']!==($receipt['amount']??null)
            ||substr((string)$row['DATA_MOVIMENT'],0,10)!==$date
            ||hash('sha256',(string)$row['REFERENCIA_BANCARIA'])!==($receipt['reference_sha256']??null)
            ||$row['IDEMPOTENCY_KEY']!=='MANUAL_SHARED|'.hash('sha256','BANK_REFERENCE|'.$row['REFERENCIA_BANCARIA']))
            throw SifException::conflict('Manual shared projection receipt does not match ledger');
        return $this->syncVerified($sifDb,$legacyDb,$op,$uuid,$type,$idpag,$date,null);
    }

    private function syncVerified(\PDO $sifDb,\PDO $legacyDb,string $uuidOperation,string $uuidPayment,string $type,int $idpag,string $movementDate,?array $selectedIds):array
    {
        $operationStmt = $sifDb->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID, NET_AMOUNT FROM commercial_operation
             WHERE UUID_OPERATION = ?'
        );
        $operationStmt->execute([$uuidOperation]);
        $operation = $operationStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($operation)
            || ($type === 'GRUP' && (
                (string) $operation['SOURCE_TYPE'] !== 'GRUP_INVOICE'
                || (string) $operation['SOURCE_ID'] !== 'IDPAG:' . $idpag
            ))
            || ($type === 'PACK' && (
                (string) $operation['SOURCE_TYPE'] !== 'PACK_PAYMENT'
                || !str_starts_with((string) $operation['SOURCE_ID'], 'IDPAG:' . $idpag . '|PACK:')
            ))) {
            throw SifException::conflict('Shared projection references another SIF commercial obligation');
        }
        $targets = $this->loadTargets($sifDb, $uuidOperation, $operation);
        $native=$this->nativeDebt($sifDb,$uuidOperation,$uuidPayment,$type,$idpag,$targets);
        if($native!==null){
            $selected=$selectedIds??array_keys($native['targets']);$selected=array_fill_keys($selected,true);
            $count=0;$fullyPaid=true;$roots=[];$legacySelected=[];
            foreach($native['roots'] as $invoice=>$members){
                $matched=array_intersect_key($members,$selected);
                if($matched===[])continue;
                // Project the whole verified native root, even when only one
                // selected member received this receipt. Never write a partial ACK.
                $roots[]=$invoice;
                foreach($matched as $id=>$unused){
                    ++$count;unset($selected[$id]);$t=$native['targets'][$id];
                    $fullyPaid=$fullyPaid&&$t['paid']===$t['cap'];
                }
            }
            foreach($selected as $id=>$unused){
                if(!isset($native['legacy_targets'][$id]))throw SifException::conflict('UC004 native projection selection changed');
                $legacySelected[]=$id;
            }
            if($roots===[]&&$legacySelected===[])throw SifException::conflict('UC004 commercial projection selection empty');
            // Historical WEB members retain their own projector and price.
            // Revalidate the entire mixed family under its common CURS lease.
            // Each postcommit projector is retryable; never insert money here.
            if($legacySelected!==[]){
                $result=TransitionalProjectionIngress::runOrdinaryScope($sifDb,$legacyDb,array_keys($targets),
                    function(\Closure $checkpoint)use($sifDb,$legacyDb,$uuidOperation,$uuidPayment,$type,$idpag,$movementDate,$targets,$operation,$legacySelected):array{
                        if($this->loadTargets($sifDb,$uuidOperation,$operation)!==$targets)
                            throw SifException::conflict('UC004 mixed commercial projection scope changed');
                        $fresh=$this->nativeDebt($sifDb,$uuidOperation,$uuidPayment,$type,$idpag,$targets);
                        if($fresh===null||array_diff($legacySelected,array_keys($fresh['legacy_targets']))!==[])
                            throw SifException::conflict('UC004 mixed commercial fiscal ownership changed');
                        return $this->syncResolved($sifDb,$legacyDb,$uuidOperation,$uuidPayment,$type,$idpag,$movementDate,
                            $fresh['legacy_targets'],$legacySelected,$checkpoint,true);
                    });
                $count+=$result['inscription_count'];$fullyPaid=$fullyPaid&&$result['fully_paid'];
            }
            foreach($roots as $invoice)(new Uc004MultilineWebProjection())->sync($sifDb,$legacyDb,$invoice);
            return ['ok'=>true,'inscription_count'=>$count,'fully_paid'=>$fullyPaid,
                'projection_scope'=>$selectedIds===null?'COMMERCIAL_FAMILY':'SELECTED_ENROLLMENTS'];
        }

        // Even a scoped recipient projection reads the whole fiscal family's
        // lots. Discover immutable scope first, then reread/verify under the
        // common CURS/FLOW barrier before reading any monetary assignments.
        $result=TransitionalProjectionIngress::runOrdinaryScope(
            $sifDb, $legacyDb, array_keys($targets),
            function (\Closure $checkpoint) use (
                $sifDb, $legacyDb, $uuidOperation, $uuidPayment, $type, $idpag,
                $movementDate, $operation, $targets, $selectedIds
            ): array {
                if (SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()
                    && $this->loadTargets($sifDb, $uuidOperation, $operation) !== $targets) {
                    throw SifException::conflict('Shared commercial projection scope changed after admission');
                }
                return $this->syncResolved(
                    $sifDb, $legacyDb, $uuidOperation, $uuidPayment, $type,
                    $idpag, $movementDate, $targets, $selectedIds, $checkpoint
                );
            }
        );
        if(getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()){
            $q=$sifDb->prepare('SELECT DISTINCT a.UUID_FACTURA FROM payment_allocation a WHERE a.UUID_PAYMENT=? ORDER BY a.UUID_FACTURA');
            $q->execute([$uuidPayment]);
            foreach($q->fetchAll(\PDO::FETCH_COLUMN) as $invoice){
                if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($sifDb,$invoice)===null)continue;
                // Original receipt remains committed if ACK fails. Worker
                // retries the same projection, never another monetary event.
                (new Uc004MultilineWebProjection())->sync($sifDb,$legacyDb,$invoice);
            }
        }
        return $result;
    }

    private function loadTargets(\PDO $sifDb, string $uuidOperation, array $operation): array
    {
        $lineStmt = $sifDb->prepare(
            'SELECT SNAPSHOT_JSON, NET_AMOUNT FROM commercial_operation_line
             WHERE UUID_OPERATION = ? ORDER BY ORDRE'
        );
        $lineStmt->execute([$uuidOperation]);
        $targets = [];
        $contract = 0;
        foreach ($lineStmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $snapshot = json_decode((string) $row['SNAPSHOT_JSON'], true);
            $id = is_array($snapshot)
                ? $this->canonicalPositiveId($snapshot['source_id'] ?? null) : null;
            $cap = $this->cents($row['NET_AMOUNT']);
            if ($id === null || isset($targets[$id]) || $cap <= 0
                || ($snapshot['source_type'] ?? null) !== 'INSCRIPCIO') {
                throw SifException::conflict('Shared projection has ambiguous enrollment lines');
            }
            $targets[$id] = ['cap' => $cap, 'paid' => 0];
            $contract += $cap;
        }
        if ($targets === [] || $contract !== $this->cents($operation['NET_AMOUNT'])) {
            throw SifException::conflict('Shared projection commercial sum differs from its obligation');
        }
        return $targets;
    }

    /** Reuse the projection's exact family/lot verification for a read-only
     * consumer. Caller holds the enrollment FLOW and WEB scope locks. */
    public function readDebtFamily(\PDO $sifDb,string $uuidOperation,string $uuidPayment,string $type,int $idpag): array
    {
        if (!$sifDb->inTransaction() || !in_array($type,['GRUP','PACK'],true) || $idpag<=0)
            throw SifException::conflict('Shared read requires locked scope');
        $q=$sifDb->prepare('SELECT SOURCE_TYPE,SOURCE_ID,NET_AMOUNT FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE');
        $q->execute([$uuidOperation]);
        $operation=$q->fetch(\PDO::FETCH_ASSOC);
        if (!$operation || ($type==='GRUP' ? ($operation['SOURCE_TYPE']!=='GRUP_INVOICE' || $operation['SOURCE_ID']!=='IDPAG:'.$idpag)
            : ($operation['SOURCE_TYPE']!=='PACK_PAYMENT'||!str_starts_with($operation['SOURCE_ID'],'IDPAG:'.$idpag.'|PACK:'))))
            throw SifException::conflict('Shared debtor operation mismatch');
        $targets=$this->loadTargets($sifDb,$uuidOperation,$operation);
        $native=$this->nativeDebt($sifDb,$uuidOperation,$uuidPayment,$type,$idpag,$targets);
        return $native===null?$this->verifiedTargets($sifDb,$uuidOperation,$uuidPayment,$type,$targets):$native['targets'];
    }

    /** Native and historical roots may coexist for distinct commercial
     * members. Native prices come only from the verified journal; historical
     * prices and lots retain their immutable original owner. */
    private function nativeDebt(\PDO $db,string $operation,string $payment,string $type,int $idpag,array $targets):?array
    {
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())return null;
        $links=InvoicePaymentLinkService::rows($db,'SELECT DISTINCT f.UUID_FACTURA FROM commercial_operation_line c
            JOIN operation_line_invoice_link l ON l.UUID_LINE=c.UUID_LINE JOIN factura_linia f ON f.ID=l.FACTURA_LINE_ID
            WHERE c.UUID_OPERATION=? ORDER BY f.UUID_FACTURA',[$operation]);
        if($links===[])return null;
        $native=[];$legacy=[];
        foreach($links as $row){
            $uuid=$row['UUID_FACTURA'];
            if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuid)===null){$legacy[$uuid]=true;continue;}
            $native[]=$uuid;
        }
        if($native===[])return null;
        $own=!$db->inTransaction();
        if($own&&!$db->beginTransaction())throw SifException::unavailable('UC004 commercial projection read unavailable');
        try{
            $roots=[];$resolved=[];$seenPayment=false;$nativeCharges=[];
            foreach($native as $uuid){
                $a=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$uuid);
                $family=Uc004MultilineCommercialBinding::linkedFamily($db,$a);
                if($family!==['operation'=>$operation,'kind'=>$type,'idpag'=>$idpag])
                    throw SifException::conflict('UC004 native commercial projection identity changed');
                foreach($a['targets'] as $key=>$target){
                    if($target['kind']==='ENTITY')continue;
                    $id=$target['id_insc'];
                    if($target['kind']!=='MEMBER'||!isset($targets[$id])||isset($resolved[$id])
                        ||!Uc004MultilineCommercialBinding::matchesPrice($target,$targets[$id]['cap']))
                        throw SifException::conflict('UC004 commercial projection member changed');
                    $resolved[$id]=['cap'=>$a['state']['balances'][$key]['total'],'paid'=>$a['state']['paid'][$key]];
                    $roots[$uuid][$id]=true;
                }
                foreach($a['events'] as $event){
                    if($event['kind']!=='CHARGE')continue;
                    $nativeCharges[$event['uuid']]=($nativeCharges[$event['uuid']]??0)+$event['amount'];
                    if($event['uuid']===$payment&&array_filter(array_keys($event['allocations']),static fn($key)=>str_starts_with($key,'M:'))!==[])$seenPayment=true;
                }
            }
            // No unbound member, no orphan operation receipt, and no
            // foreign allocations hidden behind an otherwise valid journal.
            $legacyTargets=array_diff_key($targets,$resolved);
            if($legacy===[]){
                if(!$seenPayment||$legacyTargets!==[])
                    throw SifException::conflict('UC004 native commercial projection family incomplete');
            }else{
                // Prove each historical member is materially linked; a member
                // cannot simultaneously belong to a native root and a legacy
                // invoice. Several historical invoices for one member remain valid.
                $bindings=InvoicePaymentLinkService::rows($db,"SELECT f.UUID_FACTURA,f.SOURCE_TYPE,f.SOURCE_ID,c.SNAPSHOT_JSON
                    FROM commercial_operation_line c JOIN operation_line_invoice_link l ON l.UUID_LINE=c.UUID_LINE
                    JOIN factura_linia f ON f.ID=l.FACTURA_LINE_ID
                    WHERE c.UUID_OPERATION=? AND l.LINK_TYPE='MATERIALISED_AS'",[$operation]);
                $bound=[];$boundRoots=[];
                foreach($bindings as $binding){
                    if(!isset($legacy[$binding['UUID_FACTURA']]))continue;
                    $snap=json_decode((string)$binding['SNAPSHOT_JSON'],true);
                    $id=$this->canonicalPositiveId($binding['SOURCE_ID']);
                    if($id===null||$binding['SOURCE_TYPE']!=='INSCRIPCIO'||($snap['source_type']??null)!=='INSCRIPCIO'
                        ||$this->canonicalPositiveId($snap['source_id']??null)!==$id||!isset($legacyTargets[$id]))
                        throw SifException::conflict('UC004 overlapping or ambiguous historical member owner');
                    $bound[$id]=true;$boundRoots[$binding['UUID_FACTURA']]=true;
                }
                if(count($bound)!==count($legacyTargets)||count($boundRoots)!==count($legacy)||$legacyTargets===[])
                    throw SifException::conflict('UC004 historical commercial family incomplete');
                // A free-line-only payment is not a commercial member receipt.
                if(isset($nativeCharges[$payment])&&!$seenPayment){
                    $receipt=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_PAYMENT=?',[$payment]);
                    if(array_filter($receipt,static fn($r)=>isset($legacy[$r['UUID_FACTURA']]))===[])
                        throw SifException::conflict('UC004 entity-only receipt has no commercial member projection');
                }
                $legacyTargets=$this->verifiedTargets($db,$operation,$payment,$type,$legacyTargets,$legacy,$nativeCharges);
                $resolved+=$legacyTargets;
            }
            $fundSource=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::fiscalSource($db);
            $rows=InvoicePaymentLinkService::rows($db,'SELECT DISTINCT m.UUID_FACTURA,m.UUID_PAYMENT
                FROM '.$fundSource.' m WHERE m.UUID_OPERATION=?',[$operation]);
            foreach($rows as $row)if(!isset($roots[$row['UUID_FACTURA']])&&!isset($legacy[$row['UUID_FACTURA']]))
                throw SifException::conflict('UC004 unrelated commercial monetary history');
            ksort($resolved,SORT_NUMERIC);
            if($own)$db->commit();
            return ['targets'=>$resolved,'roots'=>$roots,'legacy_targets'=>$legacyTargets];
        }finally{if($own&&$db->inTransaction())$db->rollBack();}
    }

    private function verifiedTargets(\PDO $sifDb,string $uuidOperation,string $uuidPayment,string $type,array $targets,?array $onlyInvoices=null,array $nativeCharges=[]): array
    {
        // Reconcile ALL invoice allocations for this commercial obligation
        // against ALL original owner-verified enrollment fund lots. Merely
        // summing the lots is unsafe: a confirmed CHARGE may have no lots, or
        // one partial lot, and would otherwise understate the WEB projection.
        $invoiceAssignments = $sifDb->prepare(
            "SELECT pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT AS AMOUNT,
                    pt.IMPORT AS RECEIPT_AMOUNT, pt.ESTAT AS PAYMENT_STATUS,
                    pt.TIPUS_MOVIMENT AS PAYMENT_TYPE,
                    (SELECT COALESCE(SUM(pa2.IMPORT_ASSIGNAT), 0)
                     FROM payment_allocation pa2
                     WHERE pa2.UUID_PAYMENT = pa.UUID_PAYMENT) AS GLOBAL_ALLOCATED
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA IN (
                SELECT DISTINCT fl.UUID_FACTURA
                FROM commercial_operation_line col
                JOIN operation_line_invoice_link l ON l.UUID_LINE = col.UUID_LINE
                JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
                WHERE col.UUID_OPERATION = ?
             )
             ORDER BY pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.ID"
        );
        $invoiceAssignments->execute([$uuidOperation]);
        $allocations = [];
        foreach ($invoiceAssignments->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if($onlyInvoices!==null&&!isset($onlyInvoices[$row['UUID_FACTURA']]))continue;
            $allocations[] = [
                'uuid_payment' => (string) $row['UUID_PAYMENT'],
                'uuid_factura' => (string) $row['UUID_FACTURA'],
                'amount' => (string) $row['AMOUNT'],
                'receipt_amount' => (string) $row['RECEIPT_AMOUNT'],
                'global_allocated' => (string) $row['GLOBAL_ALLOCATED'],
                'status' => (string) $row['PAYMENT_STATUS'],
                'movement_type' => (string) $row['PAYMENT_TYPE'],
            ];
        }
        // A historical slice preserves its original immutable movement and
        // owner. Read the fiscal attribution view in DEV; never use slices
        // as a new economic balance or create another CHARGE.
        $fundSource=getenv('SIF_ENV')==='development'?\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::fiscalSource($sifDb):'enrollment_fund_movement';
        $sliceColumns=$fundSource==='enrollment_fund_movement_fiscal_attribution'
            ?'fm.FISCAL_SLICE_ID, fm.ORIGINAL_AMOUNT,'
            :'NULL AS FISCAL_SLICE_ID, NULL AS ORIGINAL_AMOUNT,';
        $lotStmt = $sifDb->prepare(
            'SELECT fm.UUID_PAYMENT, fm.UUID_FACTURA, fm.ID_FACTURA_LINIA,
                    fm.ID_INSC_DESTI, fm.IMPORT, fm.MOVEMENT_TYPE, '.$sliceColumns.'
                    own.UUID_MOVEMENT AS OWNER_EVIDENCE,
                    own.SOURCE_TYPE AS OWNER_SOURCE_TYPE,
                    fl.SOURCE_TYPE AS FISCAL_SOURCE_TYPE,
                    fl.SOURCE_ID AS FISCAL_SOURCE_ID,
                    col.UUID_OPERATION AS LINE_OPERATION, l.LINK_TYPE, col.SNAPSHOT_JSON
             FROM '.$fundSource.' fm
             LEFT JOIN shared_receipt_fund_ownership own
               ON own.UUID_MOVEMENT = fm.UUID_MOVEMENT
              AND own.UUID_PAYMENT = fm.UUID_PAYMENT
             LEFT JOIN factura_linia fl
               ON fl.ID = fm.ID_FACTURA_LINIA
              AND fl.UUID_FACTURA = fm.UUID_FACTURA
             LEFT JOIN operation_line_invoice_link l ON l.FACTURA_LINE_ID = fl.ID
             LEFT JOIN commercial_operation_line col ON col.UUID_LINE = l.UUID_LINE
             WHERE fm.UUID_OPERATION = ?
             ORDER BY fm.ID'
        );
        $lotStmt->execute([$uuidOperation]);
        $lots = []; $nativeAccounts=[];
        foreach ($lotStmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $invoice=(string)$row['UUID_FACTURA'];
            if($onlyInvoices!==null&&!isset($onlyInvoices[$invoice]))continue;
            if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($sifDb,$invoice)!==null){
                $a=$nativeAccounts[$invoice]??=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($sifDb,$invoice);
                $commercial=json_decode((string)($row['SNAPSHOT_JSON']??''),true);
                // One grouped fiscal line can have multiple commercial links;
                // only the link for this exact native member belongs to its lot.
                $id=$this->canonicalPositiveId($row['ID_INSC_DESTI']);
                if(($commercial['source_type']??null)!=='INSCRIPCIO'
                    ||$this->canonicalPositiveId($commercial['source_id']??null)!==$id)continue;
                if($id===null||(int)$row['ID_FACTURA_LINIA']!==$a['course_line_id']||!isset($a['targets']['M:'.$id])
                    ||$this->cents($row['IMPORT'])<=0)
                    throw SifException::conflict('UC004 shared projection lacks signed member attribution');
                $row['FISCAL_SOURCE_TYPE']='INSCRIPCIO';$row['FISCAL_SOURCE_ID']=$id;
            }
            $lots[] = [
                'uuid_payment' => (string) $row['UUID_PAYMENT'],
                'uuid_factura' => (string) $row['UUID_FACTURA'],
                // Preserve SQL source types through the fiscal guard.
                // Casting here would hide e.g. "701suffix" or "0701".
                'invoice_line_id' => $row['ID_FACTURA_LINIA'] ?? null,
                'id_insc' => $row['ID_INSC_DESTI'] ?? null,
                'amount' => (string) $row['IMPORT'],
                'movement_type' => (string) $row['MOVEMENT_TYPE'],
                'owner_evidence' => (string) ($row['OWNER_EVIDENCE'] ?? ''),
                'fiscal_slice_id' => $row['FISCAL_SLICE_ID'] ?? null,
                'original_amount' => $row['ORIGINAL_AMOUNT'] ?? null,
                'owner_source_type' => (string) ($row['OWNER_SOURCE_TYPE'] ?? ''),
                'fiscal_source_type' => (string) ($row['FISCAL_SOURCE_TYPE'] ?? ''),
                'fiscal_source_id' => $row['FISCAL_SOURCE_ID'] ?? null,
                'line_operation' => (string) ($row['LINE_OPERATION'] ?? ''),
                'link_type' => (string) ($row['LINK_TYPE'] ?? ''),
            ];
        }
        $verified = (new SharedReceiptLegacyLedgerPolicy())->verify(
             $uuidOperation, $uuidPayment, $type, $allocations, $lots, $targets, $nativeCharges
        );
        foreach ($verified['paid_by_enrollment'] as $idInsc => $paid) {
            $targets[$idInsc]['paid'] = $paid;
        }
        // Refund/compensation means a different approved projection is required.
        $adjustments = $sifDb->prepare(
            "SELECT DISTINCT pa.UUID_FACTURA FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             JOIN operation_line_invoice_link l ON l.FACTURA_LINE_ID IN (
                SELECT ID FROM factura_linia WHERE UUID_FACTURA = pa.UUID_FACTURA
             )
             JOIN commercial_operation_line col ON col.UUID_LINE = l.UUID_LINE
             WHERE col.UUID_OPERATION = ?
               AND (pt.TIPUS_MOVIMENT <> 'CHARGE' OR pt.ESTAT <> 'CONFIRMED')"
        );
        $adjustments->execute([$uuidOperation]);
        foreach($adjustments->fetchAll(\PDO::FETCH_COLUMN) as $invoice){
            if($onlyInvoices===null||isset($onlyInvoices[$invoice]))
                throw SifException::conflict('Shared legacy projection has unsupported historical adjustments');
        }

        return $targets;
    }

    private function syncResolved(
        \PDO $sifDb, \PDO $legacyDb, string $uuidOperation, string $uuidPayment,
        string $type, int $idpag, string $movementDate, array $targets,
        ?array $selectedIds, \Closure $checkpoint, bool $alreadyVerified=false
    ): array {
        if(!$alreadyVerified)$targets=$this->verifiedTargets($sifDb,$uuidOperation,$uuidPayment,$type,$targets);
        // Reconcile the entire immutable fiscal family before narrowing the WEB
        // projection to the precisely authorized UC-088 recipient scope.
        if ($selectedIds !== null) {
            $selectedTargets = [];
            foreach ($selectedIds as $id) {
                if (!isset($targets[$id])) {
                    throw SifException::conflict('Selected legacy enrollment left its commercial family');
                }
                $selectedTargets[$id] = $targets[$id];
            }
            $targets = $selectedTargets;
        }

        ksort($targets, SORT_NUMERIC);
        $owns = !$legacyDb->inTransaction();
        if ($owns && !$legacyDb->beginTransaction()) {
            throw SifException::unavailable('Shared legacy projection transaction unavailable');
        }
        try {
            $fullyPaid = true;
            foreach ($targets as $id => $target) {
                $stmt = $legacyDb->prepare(
                    'SELECT ID, IDPAG, TIPUS_INSC, A_PAGAR, PAGAMENT
                     FROM inscripcions WHERE ID = ? FOR UPDATE'
                );
                $stmt->execute([$id]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($row)
                    || $this->canonicalPositiveId($row['IDPAG'] ?? null) !== $idpag
                    || (string) $row['TIPUS_INSC'] !== ($type === 'GRUP' ? 'G' : 'P')
                    || $this->cents((string) $row['A_PAGAR']) !== $target['cap']
                    || $this->cents((string) $row['PAGAMENT']) > $target['paid']) {
                    throw SifException::conflict('Legacy enrollment differs from confirmed SIF fund target');
                }
                if ($target['paid'] !== $target['cap']) {
                    $fullyPaid = false;
                }
                // WEB inscripcions.`DATA PAG` is nullable DATETIME, not VARCHAR.
                // Comparing it with an empty string causes MySQL 1525;
                // retain the original date, or fill it on full settlement.
                $update = $legacyDb->prepare(
                    "UPDATE inscripcions SET PAGAMENT = ?,
                       `DATA PAG` = CASE WHEN ? >= A_PAGAR
                            THEN COALESCE(`DATA PAG`, ?)
                            ELSE `DATA PAG` END,
                       `INSC CURS` = CASE WHEN ? >= A_PAGAR AND `INSC CURS` = 'M'
                            THEN '1' ELSE `INSC CURS` END
                     WHERE ID = ?"
                );
                if (!$update || !$update->execute([
                    $this->money($target['paid']),
                    $this->money($target['paid']), $movementDate,
                    $this->money($target['paid']), $id,
                ])) {
                    throw SifException::unavailable('Shared legacy projection write failed');
                }
            }
            $checkpoint();
            if ($owns && !$legacyDb->commit()) {
                throw SifException::unavailable('Shared legacy projection commit uncertain');
            }
            $checkpoint();
        } catch (\Throwable $e) {
            if ($owns && $legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $e;
        }
        return [
            'ok' => true, 'inscription_count' => count($targets), 'fully_paid' => $fullyPaid,
            'projection_scope' => $selectedIds === null ? 'COMMERCIAL_FAMILY' : 'SELECTED_ENROLLMENTS',
        ];
    }

    /**
     * Fiscal and legacy commercial identifiers must not accept numeric aliases
     * (e.g. "1500junk", "01500", exponent notation or overflow) before
     * they can select a bank charge or receive confirmed SIF funds.
     */
    private function canonicalPositiveId(mixed $raw): ?int
    {
        if ((!is_int($raw) && !is_string($raw))
            || preg_match('/^[1-9][0-9]*$/D', (string) $raw) !== 1
            || filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            return null;
        }
        return (int) $raw;
    }

    private function cents(mixed $value): int
    {
        $raw = trim((string) $value);
        if (!preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $raw)) {
            throw SifException::validation('Shared projection requires exact decimal money');
        }
        [$whole, $part] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($part, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

