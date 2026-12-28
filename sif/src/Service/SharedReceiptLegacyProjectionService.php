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

    /** Whole custody is validated under SIF locks before projecting a local
     * family. Existing projection remains the sole WEB writer. */
    public function syncCrossFamily(\PDO $sif,\PDO $web,string $payment,string $operation,int $idpag,string $type):array
    {
        $data=(new \Prisma\Sif\Database\TransactionRunner($sif))->run(function(\PDO $tx)use($payment,$operation,$idpag,$type):array{
            $p=InvoicePaymentLinkService::one($tx,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
            $f=$p?ManualExternalTpvInvoiceReceipt::verifiedSharedHistorical($tx,$p,$operation,$idpag,$type):null;
            if(($f['cross_family']??false)!==true)throw SifException::conflict('No verified mixed receipt family');
            return $p;
        });
        return $this->syncVerified($sif,$web,$operation,$payment,$type,$idpag,$data['DATA_MOVIMENT'],null);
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
            if($native['partitions']!==[])return $this->syncPartitioned($sifDb,$legacyDb,$uuidOperation,$type,$idpag,$uuidPayment,$selectedIds);
            // A non-partitioned family can share a physical root with one
            // that is partitioned. Project the complete connected component
            // rather than acknowledging the native root in isolation.
            foreach($native['accounts'] as $a){
                $linked=Uc004MultilineCommercialBinding::partitionFamily($sifDb,$a);
                if($linked!==null)return $this->syncPartitioned($sifDb,$legacyDb,$linked['operation'],$linked['kind'],$linked['idpag'],$uuidPayment,
                    $selectedIds??array_keys($native['targets']),$uuidOperation);
            }
            $selected=$selectedIds??array_keys(array_diff_key($native['targets'],$native['uncovered']));$selected=array_fill_keys($selected,true);
            $count=0;$fullyPaid=$selectedIds!==null||$native['uncovered']===[];$roots=[];$legacySelected=[];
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

    /** Read-only commercial scope discovery before the common FLOW locks. */
    public function compensationMemberIds(\PDO $db,string $op,string $kind,int $idpag):array
    {
        $operation=InvoicePaymentLinkService::one($db,'SELECT SOURCE_TYPE,SOURCE_ID,NET_AMOUNT FROM commercial_operation WHERE UUID_OPERATION=?',[$op]);
        if(!$operation||($kind==='PACK'?($operation['SOURCE_TYPE']!=='PACK_PAYMENT'||!str_starts_with($operation['SOURCE_ID'],'IDPAG:'.$idpag.'|PACK:'))
            :($kind!=='GRUP'||$operation['SOURCE_TYPE']!=='GRUP_INVOICE'||$operation['SOURCE_ID']!=='IDPAG:'.$idpag)))
            throw SifException::conflict('UC004 compensation commercial owner mismatch');
        $ids=array_keys($this->loadTargets($db,$op,$operation));sort($ids,SORT_NUMERIC);return $ids;
    }

    /** Postcommit only: the actual committed credit movement identifies the
     * specialist. The same receipt can retry projection, never spend again. */
    public function syncCompensation(\PDO $sif,\PDO $web,string $invoice,string $payment):array
    {
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()||$sif->inTransaction()||$web->inTransaction())
            throw SifException::unavailable('UC004 specialist compensation projection unavailable');
        $family=Uc004NonNativeCompensationLedger::family($sif,$invoice,false);
        $receipt=InvoicePaymentLinkService::one($sif,"SELECT DATA_MOVIMENT FROM payment_transaction WHERE UUID_PAYMENT=? AND TIPUS_MOVIMENT='COMPENSATION' AND ESTAT='CONFIRMED'",[$payment]);
        $rows=InvoicePaymentLinkService::rows($sif,"SELECT m.ID_INSC_DESTI,m.UUID_OPERATION,c.UUID_FACTURA_ORIGEN
            FROM enrollment_fund_movement m JOIN credit_balance c ON c.UUID_CREDIT=m.UUID_CREDIT
            WHERE m.UUID_PAYMENT=? AND m.UUID_FACTURA=? AND m.MOVEMENT_TYPE='COMPENSATION_ALLOCATION'",[$payment,$invoice]);
        if(!$family||!$receipt||count($rows)!==1||$rows[0]['UUID_OPERATION']!==$family['operation']
            ||!in_array((int)$rows[0]['ID_INSC_DESTI'],$family['ids'],true)
            ||\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($sif,$rows[0]['UUID_FACTURA_ORIGEN'])===null)
            throw SifException::conflict('UC004 specialist compensation receipt mismatch');
        return $this->syncVerified($sif,$web,$family['operation'],$payment,$family['kind'],$family['idpag'],
            substr((string)$receipt['DATA_MOVIMENT'],0,10),[(int)$rows[0]['ID_INSC_DESTI']]);
    }

    /** Reuse the projection's exact family/lot verification for a read-only
     * consumer. Caller holds the enrollment FLOW and WEB scope locks. */
    public function readDebtFamily(\PDO $sifDb,string $uuidOperation,?string $uuidPayment,string $type,int $idpag): array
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
        $resolved=$native===null?$this->verifiedTargets($sifDb,$uuidOperation,$uuidPayment,$type,$targets):$native['targets'];
        ksort($resolved,SORT_NUMERIC);return $resolved;
    }

    /** Native and historical roots may coexist for distinct commercial
     * members. Native prices come only from the verified journal; historical
     * prices and lots retain their immutable original owner. */
    private function nativeDebt(\PDO $db,string $operation,?string $payment,string $type,int $idpag,array $targets):?array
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
        if($native===[]&&(count($legacy)<2||!Uc004MultilineCommercialBinding::hasPartition($db,$operation)))return null;
        $own=!$db->inTransaction();
        if($own&&!$db->beginTransaction())throw SifException::unavailable('UC004 commercial projection read unavailable');
        try{
            $roots=[];$resolved=[];$seenPayment=$payment===null;$nativeCharges=[];$accounts=[];$partitions=[];
            $products=InvoicePaymentLinkService::rows($db,"SELECT c.UUID_LINE,c.SNAPSHOT_JSON,f.UUID_FACTURA
                FROM commercial_operation_line c JOIN operation_line_invoice_link l ON l.UUID_LINE=c.UUID_LINE
                JOIN factura_linia f ON f.ID=l.FACTURA_LINE_ID WHERE c.UUID_OPERATION=? ORDER BY c.UUID_LINE",[$operation]);
            $counts=array_count_values(array_column($products,'UUID_LINE'));
            foreach($products as $p){
                if(($counts[$p['UUID_LINE']]??0)<2)continue;
                $snap=json_decode($p['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                $id=$this->canonicalPositiveId($snap['source_id']??null);
                if($id===null||!isset($targets[$id]))throw SifException::conflict('UC004 invalid partition member');
                $partitions[$id]??=Uc004MultilineCommercialBinding::existingPartition($db,$p['UUID_LINE'],$id,$targets[$id]['cap']);
            }
            foreach($native as $uuid){
                $a=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$uuid);
                $accounts[$uuid]=$a;
                $families=Uc004MultilineCommercialBinding::linkedFamilies($db,$a);
                $family=$families[$operation]??null;
                if(!$family||$family['kind']!==$type||$family['idpag']!==$idpag)
                    throw SifException::conflict('UC004 native commercial projection identity changed');
                foreach($a['targets'] as $key=>$target){
                    if($target['kind']==='ENTITY'||!in_array($target['id_insc'],$family['ids'],true))continue;
                    $id=$target['id_insc'];
                    if($target['kind']!=='MEMBER'||!isset($targets[$id])
                        ||(isset($partitions[$id])?!isset($partitions[$id][$uuid]):
                           (isset($resolved[$id])||!Uc004MultilineCommercialBinding::matchesPrice($target,$targets[$id]['cap']))))
                        throw SifException::conflict('UC004 commercial projection member changed');
                    $resolved[$id]??=['cap'=>0,'paid'=>0];
                    $resolved[$id]['cap']+=$a['state']['balances'][$key]['total'];
                    $resolved[$id]['paid']+=$a['state']['paid'][$key];
                    $roots[$uuid][$id]=true;
                }
                foreach($a['events'] as $event){
                    if(!in_array($event['kind'],['CHARGE','COMPENSATION','REFUND'],true))continue;
                    $nativeCharges[$event['uuid']]=($nativeCharges[$event['uuid']]??0)+$event['amount'];
                    $keys=$event['kind']==='REFUND'?array_column($event['refunds'],'target'):array_keys($event['allocations']);
                    if($event['uuid']===$payment&&array_filter($keys,static fn($key)=>str_starts_with($key,'M:')&&in_array((int)substr($key,2),$family['ids'],true))!==[])$seenPayment=true;
                }
            }
            // The common receipt can span several commercial families on a
            // single root. The full journal is for global conservation; only
            // the signed local family portion belongs to the legacy policy.
            $nativeJournalCharges=$nativeCharges;
            foreach($nativeCharges as $charge=>$n){
                $receipt=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$charge]);
                if(!$receipt||$receipt['IDPAG']!==null||!str_starts_with((string)$receipt['IDEMPOTENCY_KEY'],ManualExternalTpvInvoiceReceipt::PREFIX))continue;
                $whole=ManualExternalTpvInvoiceReceipt::verified($db,$charge)['plan'];
                if(!isset($whole['families']))throw SifException::conflict('UC004 joint native receipt missing family custody');
                $local=null;
                foreach($whole['families'] as $f)if(($f['scope']['uuid_operation']??null)===$operation){
                    if($local!==null||($f['scope']['shared_idpag']??null)!==$idpag||($f['scope']['kind']??null)!==$type)
                        throw SifException::conflict('UC004 joint native receipt family identity changed');
                    $local=$f;
                }
                $n=0;foreach($local['allocations']??[] as $alloc)if(isset($accounts[$alloc['uuid_factura']]))$n+=$this->cents($alloc['amount']);
                if($n===0)unset($nativeCharges[$charge]);else $nativeCharges[$charge]=$n;
            }
            // No unbound member, no orphan operation receipt, and no
            // foreign allocations hidden behind an otherwise valid journal.
            $uncovered=[];
            $boundIds=[];
            foreach($products as $p){
                $snap=json_decode($p['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                $id=$this->canonicalPositiveId($snap['source_id']??null);
                if(!$id||!isset($targets[$id]))throw SifException::conflict('UC004 commercial product source invalid');
                $boundIds[$id]=true;
            }
            foreach(array_diff_key($targets,$boundIds) as $id=>$t){
                // An untouched product is not a historical root. It must not
                // have monetary history or a claim that bypasses this graph.
                if(InvoicePaymentLinkService::rows($db,"SELECT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[$id])!==[]
                    ||InvoicePaymentLinkService::rows($db,"SELECT UUID_FACTURA FROM invoice_before_payment_coverage WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[$id])!==[]
                    ||InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$id,$id])!==[])
                    throw SifException::conflict('UC004 unmaterialized product contains fiscal or monetary history');
                $uncovered[$id]=['cap'=>$t['cap'],'paid'=>0];
            }
            $legacyTargets=array_diff_key($targets,$resolved,$uncovered);
            foreach($partitions as $id=>$parts){
                $legacyCap=0;$legacyPresent=false;
                foreach($parts as $root=>$part)if(isset($legacy[$root])){$legacyCap+=$part['effective'];$legacyPresent=true;}
                if($legacyPresent)$legacyTargets[$id]=['cap'=>$legacyCap,'paid'=>0];
            }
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
                $legacyTargets=$this->verifiedTargets($db,$operation,$payment,$type,$legacyTargets,$legacy,$nativeCharges,$partitions);
                foreach($legacyTargets as $id=>$t){
                    $resolved[$id]??=['cap'=>0,'paid'=>0];
                    $resolved[$id]['cap']+=$t['cap'];$resolved[$id]['paid']+=$t['paid'];
                }
            }
            if($partitions!==[])foreach($nativeJournalCharges as $charge=>$amount){
                $receipt=InvoicePaymentLinkService::one($db,"SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE",[$charge]);
                $sums=0;$nativeSum=0;
                foreach(InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$charge]) as $alloc){
                    $root=$alloc['UUID_FACTURA'];$n=$this->cents($alloc['IMPORT_ASSIGNAT']);
                    if($n<=0)throw SifException::conflict('UC004 invalid partition allocation');
                    if(!isset($roots[$root])&&!isset($legacy[$root])){
                        if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$root)!==null){
                            $foreign=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$root);
                            $event=array_column($foreign['events'],null,'uuid')[$charge]??null;
                            if(!$event||$event['kind']!==($receipt['TIPUS_MOVIMENT']??null)||$event['amount']!==$n)
                                throw SifException::conflict('UC004 foreign native receipt does not reconcile');
                        }elseif(in_array($receipt['TIPUS_MOVIMENT']??null,['COMPENSATION','REFUND'],true)){
                            $this->assertForeignHistoricalAdjustment($db,$root,$charge,$receipt['TIPUS_MOVIMENT'],$n);
                        }else{
                            if(($receipt['IDPAG']??null)!==null||!str_starts_with((string)($receipt['IDEMPOTENCY_KEY']??''),ManualExternalTpvInvoiceReceipt::PREFIX))
                                throw SifException::conflict('UC004 foreign historical allocation lacks custody');
                            $whole=ManualExternalTpvInvoiceReceipt::verified($db,$charge)['plan'];
                            if(!isset($whole['families'])||!in_array($root,array_column($whole['allocations'],'uuid_factura'),true))
                                throw SifException::conflict('UC004 foreign historical allocation lacks signed coverage');
                        }
                    }
                    $sums+=$n;if(isset($roots[$root]))$nativeSum+=$n;
                }
                if(!in_array($receipt['TIPUS_MOVIMENT']??null,['CHARGE','COMPENSATION','REFUND'],true)||$receipt['ESTAT']!=='CONFIRMED'
                    ||$sums!==$this->cents($receipt['IMPORT'])||$nativeSum!==$amount)
                    throw SifException::conflict('UC004 partition receipt does not conserve its allocation');
            }
            $fundSource=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::fiscalSource($db);
            $rows=InvoicePaymentLinkService::rows($db,'SELECT DISTINCT m.UUID_FACTURA,m.UUID_PAYMENT,m.MOVEMENT_TYPE,m.UUID_MOVEMENT
                FROM '.$fundSource.' m WHERE m.UUID_OPERATION=?',[$operation]);
            foreach($rows as $row)if(!isset($roots[$row['UUID_FACTURA']])&&!isset($legacy[$row['UUID_FACTURA']])){
                if($row['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER')throw SifException::conflict('UC004 unrelated commercial monetary history');
                $movement=InvoicePaymentLinkService::one($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$row['UUID_MOVEMENT']]);
                $transfer=HistoricalInvoiceTransferReconciliation::inspect($db,$movement??[]);$found=false;
                foreach($transfer['sides'] as $side)if(isset($legacy[$side['root']],$legacyTargets[$side['member']]))$found=true;
                if(!$found)throw SifException::conflict('UC004 unrelated commercial transfer');
            }
            $resolved+=$uncovered;
            ksort($resolved,SORT_NUMERIC);
            if($own)$db->commit();
            return ['targets'=>$resolved,'roots'=>$roots,'legacy_targets'=>$legacyTargets,'accounts'=>$accounts,'partitions'=>$partitions,'operation'=>$operation,'legacy_roots'=>$legacy,'uncovered'=>$uncovered];
        }finally{if($own&&$db->inTransaction())$db->rollBack();}
    }

    /** A foreign historical adjustment is not an allocation inferred by
     * arithmetic: each lot retains its approved fiscal anchor and lineage. */
    private function assertForeignHistoricalAdjustment(\PDO $db,string $root,string $payment,string $type,int $amount):void
    {
        $family=Uc004NonNativeCompensationLedger::family($db,$root,true);
        $members=Uc004NonNativeCompensationLedger::members($db,$root,true);
        $kind=$type==='REFUND'?'REFUND_EXIT':'COMPENSATION_ALLOCATION';
        $sum=0;
        foreach(InvoicePaymentLinkService::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_FACTURA=? AND UUID_PAYMENT=? FOR UPDATE',[$root,$payment]) as $lot){
            $id=(int)$lot[$type==='REFUND'?'ID_INSC_ORIGEN':'ID_INSC_DESTI'];
            $member=$members[$id]??null;
            if($lot['MOVEMENT_TYPE']!==$kind||!$member
                ||($lot['ID_FACTURA_LINIA']===null?$type!=='REFUND':(int)$lot['ID_FACTURA_LINIA']!==(int)$member['ID']))
                throw SifException::conflict('UC004 foreign historical adjustment anchor changed');
            $proof=Uc004NonNativeCompensationLedger::adjustment($db,$lot,$root,$id,$family['operation']??null);
            $n=$this->cents($lot['IMPORT']);
            if($proof['delta']!==($type==='REFUND'?-$n:$n))throw SifException::conflict('UC004 foreign historical adjustment amount changed');
            $sum+=$n;
        }
        if($sum!==$amount)throw SifException::conflict('UC004 foreign historical adjustment does not conserve allocation');
    }

    /** Shared partition read for the native projector, including prepayment
     * initialization without inventing a receipt. Caller holds FLOW. */
    private function nativeFamily(\PDO $db,array $family,?string $payment=null):?array
    {
        $op=InvoicePaymentLinkService::one($db,'SELECT SOURCE_TYPE,SOURCE_ID,NET_AMOUNT FROM commercial_operation WHERE UUID_OPERATION=?',[$family['operation']]);
        if(!$op||($family['kind']==='GRUP'?($op['SOURCE_TYPE']!=='GRUP_INVOICE'||$op['SOURCE_ID']!=='IDPAG:'.$family['idpag']):
            ($family['kind']!=='PACK'||$op['SOURCE_TYPE']!=='PACK_PAYMENT'||!str_starts_with($op['SOURCE_ID'],'IDPAG:'.$family['idpag'].'|PACK:'))))
            throw SifException::conflict('UC004 commercial operation unavailable');
        $targets=$this->loadTargets($db,$family['operation'],$op);
        $a=$this->nativeDebt($db,$family['operation'],$payment,$family['kind'],$family['idpag'],$targets);
        return $a;
    }

    public function partitionedFamily(\PDO $db,array $family,?string $payment=null):?array
    {
        $a=$this->nativeFamily($db,$family,$payment);
        return $a!==null&&$a['partitions']!==[]?$a:null;
    }

    /** Expand the connected fiscal component before acquiring the WEB lease,
     * and repeat under FLOW. No partial root ACK or inferred family identity. */
    private function partitionComponent(\PDO $db,array $seed,?string $payment=null,?string $receiptOwner=null):array
    {
        $queue=[$seed['operation']=>$seed];$families=[];$accounts=[];$owners=[];$targets=[];$idpags=[];$nativeOwners=[];
        while($queue!==[]){
            ksort($queue,SORT_STRING);$op=array_key_first($queue);$family=$queue[$op];unset($queue[$op]);
            if(isset($families[$op]))continue;
            $proof=$this->nativeFamily($db,$family,$op===($receiptOwner??$seed['operation'])?$payment:null);
            if(!$proof||($op===$seed['operation']&&$proof['partitions']===[]))
                throw SifException::conflict('UC004 joint projection family unavailable');
            $families[$op]=['identity'=>$family,'proof'=>$proof];
            foreach($proof['targets'] as $id=>$target){
                if(isset($owners[$id])&&$owners[$id]!==$op)throw SifException::conflict('UC004 overlapping commercial owners');
                $owners[$id]=$op;$targets[$id]=$target;$idpags[$id]=$family['idpag'];
            }
            foreach($proof['accounts'] as $root=>$account){
                if(isset($accounts[$root])&&$accounts[$root]!==$account)throw SifException::conflict('UC004 joint fiscal root changed');
                $accounts[$root]=$account;
                foreach(Uc004MultilineCommercialBinding::linkedFamilies($db,$account) as $linked)
                    if(!isset($families[$linked['operation']]))$queue[$linked['operation']]=$linked;
            }
            if(count($families)>128||count($accounts)>256||count($targets)>256)throw SifException::conflict('UC004 joint family exceeds lease limit');
        }
        if($receiptOwner!==null&&!isset($families[$receiptOwner]))throw SifException::conflict('UC004 receipt owner not connected');
        return self::joinProjectionMembers($families,$accounts,$owners,$targets,$idpags);
    }

    /** Pure join: commercial slices own aggregate balances; ordinary and
     * funded members have exactly one native root. */
    public static function joinProjectionMembers(array $families,array $accounts,array $owners,array $targets,array $idpags):array
    {
        $nativeOwners=[];
        foreach($accounts as $root=>$account)foreach($account['targets'] as $key=>$t){
            if($t['kind']!=='MEMBER')continue;
            $id=$t['id_insc'];
            if(isset($owners[$id])){
                $proof=$families[$owners[$id]]['proof'];
                if(!isset($proof['roots'][$root][$id])||$idpags[$id]!==$t['idpag'])
                    throw SifException::conflict('UC004 root member is outside its commercial owner');
                continue;
            }
            if(isset($nativeOwners[$id]))throw SifException::conflict('UC004 ordinary member has multiple active roots');
            $nativeOwners[$id]=$root;$idpags[$id]=$t['idpag'];
            $targets[$id]=['cap'=>$account['state']['balances'][$key]['total'],'paid'=>$account['state']['paid'][$key]];
        }
        if(count($targets)>256)throw SifException::conflict('UC004 joint member exceeds lease limit');
        ksort($targets,SORT_NUMERIC);ksort($owners,SORT_NUMERIC);ksort($idpags,SORT_NUMERIC);
        ksort($nativeOwners,SORT_NUMERIC);ksort($accounts,SORT_STRING);ksort($families,SORT_STRING);
        $topology=[$owners,$nativeOwners,$idpags,array_map(static fn($a)=>$a['hash'],$accounts),array_keys($families)];
        return compact('families','accounts','owners','targets','idpags','nativeOwners','topology');
    }

    /** All affected roots share one WEB member image. A retry rereads the
     * same absolute SIF ledger and acknowledges every native root together. */
    public function syncPartitioned(\PDO $sif,\PDO $web,string $operation,string $type,int $idpag,?string $payment=null,?array $selected=null,?string $receiptOwner=null):array
    {
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()||$sif===$web||$sif->inTransaction()||$web->inTransaction())
            throw SifException::unavailable('UC004 shared projection scope unavailable');
        TransitionalBusinessRuntime::assertDatabase($sif,'sif');TransitionalBusinessRuntime::assertDatabase($web,'web');
        $engine=InvoicePaymentLinkService::rows($web,"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'",[]);
        if(count($engine)!==1||strtoupper((string)$engine[0]['ENGINE'])!=='INNODB')throw SifException::conflict('Transactional WEB enrollment table required');
        $family=['operation'=>$operation,'kind'=>$type,'idpag'=>$idpag];
        if(!$sif->beginTransaction())throw SifException::unavailable('UC004 joint discovery unavailable');
        try{$discovery=$this->partitionComponent($sif,$family);$sif->commit();}
        finally{if($sif->inTransaction())$sif->rollBack();}
        $ids=array_keys($discovery['targets']);sort($ids,SORT_NUMERIC);
        if($selected!==null&&array_diff($selected,$ids)!==[])throw SifException::conflict('UC004 partition selection changed');
        return TransitionalProjectionIngress::runOrdinaryScope($sif,$web,$ids,
            function(\Closure $checkpoint)use($sif,$web,$family,$ids,$payment,$selected,$discovery,$receiptOwner):array{
                if(!$web->beginTransaction())throw SifException::unavailable('UC004 shared WEB transaction unavailable');
                $rows=[];
                foreach($ids as $id){
                    $r=Uc004MultilineWebProjection::row($web,$id,true,'DISCOVERY');
                    if((int)$r['IDPAG']!==$discovery['idpags'][$id])throw SifException::conflict('UC004 joint WEB IDPAG changed');
                    $rows[$id]=$r;
                }
                if(!$sif->beginTransaction())throw SifException::unavailable('UC004 shared SIF transaction unavailable');
                try{
                    foreach($ids as $id)(new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($sif,$id);
                    $fresh=$this->partitionComponent($sif,$family,$payment,$receiptOwner);
                    if($fresh['topology']!==$discovery['topology']||array_keys($fresh['targets'])!==$ids)throw SifException::conflict('UC004 commercial partition changed');
                    $nativeBefore=[];$quotes=[];

                    foreach($fresh['accounts'] as $a){
                        foreach(Uc004MultilineWebProjection::ackImages($sif,$a) as $id=>$images){
                            $owner=$fresh['owners'][$id]??null;
                            $proof=$owner===null?null:$fresh['families'][$owner]['proof'];
                            Uc004MultilineWebProjection::assertNativeFunds($sif,$a,$id,$proof);
                            if($rows[$id]['USOC_PAYMENT_MODEL']===UsocCheckoutModelPolicy::ENTITY_FINANCING){
                                if($owner!==null)throw SifException::conflict('UC004 USOC quota cannot be a shared product');
                                $quotes[$id]=[$a,Uc004MultilineUsocQuota::verify($sif,$web,$a,$id,true)];
                            }else Uc004MultilineUsocQuota::assertOrdinary($sif,$a,$id);
                            $nativeBefore[$id]['due']=($nativeBefore[$id]['due']??0)+$images['before']['due'];
                            $nativeBefore[$id]['paid']=($nativeBefore[$id]['paid']??0)+$images['before']['paid'];
                        }
                    }
                    // A completed mixed return can reduce the historical
                    // part. Reconstruct its exact pre-receipt net rather than
                    // using a monotone collection baseline for a refund.
                    $legacyRefunds=[];
                    if($payment!==null){
                        $receipt=InvoicePaymentLinkService::one($sif,'SELECT TIPUS_MOVIMENT FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
                        if(($receipt['TIPUS_MOVIMENT']??null)==='REFUND')foreach(InvoicePaymentLinkService::rows($sif,"SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='REFUND_EXIT' FOR UPDATE",[$payment]) as $lot){
                            $id=(int)$lot['ID_INSC_ORIGEN'];$owner=$fresh['owners'][$id]??null;
                            if($owner===null||!isset($fresh['families'][$owner]['proof']['legacy_roots'][$lot['UUID_FACTURA']]))continue;
                            $anchor=Uc004NonNativeCompensationLedger::refundAnchor($sif,$lot,$owner);
                            $legacyRefunds[$anchor['id']]=($legacyRefunds[$anchor['id']]??0)-$anchor['proof']['delta'];
                        }
                    }
                    $count=0;$fully=true;$enrollments=[];
                    foreach($fresh['targets'] as $id=>$target){
                        $r=$rows[$id];$owner=$fresh['owners'][$id]??null;
                        $proof=$owner===null?[]:$fresh['families'][$owner]['proof'];
                        $kind=$owner===null?(isset($quotes[$id])?'USOC':null):$fresh['families'][$owner]['identity']['kind'];
                        $rowClosed=$owner!==null&&$target['cap']===0&&$target['paid']===0;
                        if(Uc004MultilineWebProjection::row($web,$id,true,$kind,$rowClosed)!==$r)
                            throw SifException::conflict('UC004 joint member lifecycle changed');
                        $legacy=$proof['legacy_targets'][$id]??['cap'=>0,'paid'=>0];
                        $rootIds=$owner===null?[$fresh['nativeOwners'][$id]]:
                            array_merge(array_keys(array_filter($proof['roots'],static fn($members)=>isset($members[$id]))),array_keys($proof['legacy_roots']));
                        if(isset($proof['uncovered'][$id])){
                            if($this->cents($r['A_PAGAR'])!==$target['cap']||$this->cents($r['PAGAMENT'])!==0)
                                throw SifException::conflict('UC004 untouched product WEB baseline changed');
                        }
                        $transferDelta=0;$transferDate=null;
                        $source=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::fiscalSource($sif);
                        if($owner!==null)InvoicePaymentLinkService::rows($sif,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=? FOR UPDATE',[$id,$id]);
                        foreach($owner===null?[]:InvoicePaymentLinkService::rows($sif,'SELECT * FROM '.$source.' WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=?',[$id,$id]) as $lot){
                            if($lot['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'){
                                $transfer=HistoricalInvoiceTransferReconciliation::inspect($sif,$lot);$matched=false;
                                foreach($transfer['sides'] as $side)if($side['member']===$id&&isset($proof['legacy_roots'][$side['root']])){
                                    $part=$proof['partitions'][$id][$side['root']]??null;
                                    if($part&&$part['line']!==$side['line'])throw SifException::conflict('Historical transfer partition changed');
                                    $matched=true;$transferDelta+=$side['delta'];
                                    if($side['delta']>0&&$transfer['receipt_date']!==null)$transferDate=max($transferDate??'',$transfer['receipt_date']);
                                }
                                if(!$matched)throw SifException::conflict('UC004 foreign commercial transfer');
                                continue;
                            }
                            if(isset($proof['legacy_roots'][$lot['UUID_FACTURA']])&&(!in_array($lot['MOVEMENT_TYPE'],['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION','REFUND_EXIT'],true)||($lot['UUID_OPERATION']!==$owner&&!($lot['MOVEMENT_TYPE']==='REFUND_EXIT'&&$lot['UUID_OPERATION']===null))))
                                throw SifException::conflict('UC004 historical commercial fund is unverified');
                            if(!in_array($lot['UUID_FACTURA'],$rootIds,true)){
                                if(!is_string($lot['UUID_FACTURA'])||Uc004MultilineWebProjection::closedMemberRoot($sif,$lot['UUID_FACTURA'],$id)===null)
                                    throw SifException::conflict('UC004 foreign active commercial fund');
                            }
                        }
                        $oldDue=isset($proof['uncovered'][$id])?$target['cap']:($nativeBefore[$id]['due']??0)+$legacy['cap'];
                        $oldPaid=$nativeBefore[$id]['paid']??0;
                        $due=$this->cents($r['A_PAGAR']);$paid=$this->cents($r['PAGAMENT']);
                        // Existing legacy projector is monotone. Native
                        // before/after comes only from durable per-root ACK.
                        // A downward historical projection must match the
                        // exact pre-transfer amount (or already be current).
                        // Do not guess which subset of adjustments WEB applied.
                        $beforeTransfer=$oldPaid+$legacy['paid']-$transferDelta+($legacyRefunds[$id]??0);
                        $exactTransfer=$transferDelta!==0&&$paid===$beforeTransfer;
                        if(($owner===null&&!in_array([$due,$paid],[[$oldDue,$oldPaid],[$target['cap'],$target['paid']]],true))
                            ||!in_array($due,[$oldDue,$target['cap']],true)
                            ||($paid!==$target['paid']&&!$exactTransfer&&(isset($legacyRefunds[$id])?
                                $paid!==$oldPaid+$legacy['paid']+$legacyRefunds[$id]:
                                ($paid<$oldPaid||$paid>$oldPaid+$legacy['paid'])))
                            ||($r['INSC CURS']==='X'&&($target['cap']!==0||$target['paid']!==0)))
                            throw SifException::conflict('UC004 shared partition WEB baseline changed');
                        $settled=$target['cap']>0&&$target['paid']>=$target['cap'];$date=null;
                        if($settled){
                            $marks=implode(',',array_fill(0,count($rootIds),'?'));
                            $q=$sif->prepare("SELECT MAX(p.DATA_MOVIMENT) FROM ".$source." m JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
                                WHERE m.ID_INSC_DESTI=? AND m.UUID_FACTURA IN ($marks) AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION')");
                            $q->execute(array_merge([$id],$rootIds));$date=$q->fetchColumn();
                            if($transferDate!==null)$date=max(is_string($date)?$date:'',$transferDate);
                            if(!is_string($date)||$date==='')throw SifException::conflict('UC004 partition receipt date unavailable');
                        }
                        $q=$web->prepare("UPDATE inscripcions SET A_PAGAR=?,PAGAMENT=?,`DATA PAG`=CASE WHEN ?=1 THEN COALESCE(`DATA PAG`,?) ELSE `DATA PAG` END,
                            `INSC CURS`=CASE WHEN ?=1 AND `INSC CURS`='M' THEN '1' ELSE `INSC CURS` END WHERE ID=? AND IDPAG=?");
                        $q->execute([$this->money($target['cap']),$this->money($target['paid']),$settled?1:0,$date,$settled?1:0,$id,$fresh['idpags'][$id]]);
                        $actual=InvoicePaymentLinkService::one($web,'SELECT A_PAGAR,PAGAMENT,`INSC CURS`,`DATA PAG` FROM inscripcions WHERE ID=?',[$id]);
                        if(!$actual||$this->cents($actual['A_PAGAR'])!==$target['cap']||$this->cents($actual['PAGAMENT'])!==$target['paid']
                            ||$actual['INSC CURS']!==($settled&&$r['INSC CURS']==='M'?'1':$r['INSC CURS']))
                            throw SifException::conflict('UC004 partition WEB postcondition failed');
                        Uc002WebPaymentDatePostcondition::assert($r['DATA PAG'],$actual['DATA PAG'],$settled,$date);
                        if($selected===null?($owner===$family['operation']):in_array($id,$selected,true)){
                            ++$count;$fully=$fully&&$settled;
                            $enrollments[]=['inscription_id'=>$id,'projected_payment'=>$this->money($target['paid']),
                                'status'=>$settled?'PAID':($target['paid']===0?'UNPAID':'PARTIALLY_PAID')];
                        }
                    }
                    foreach($quotes as [$account,$quote])Uc004MultilineUsocQuota::reconcileApproved($sif,$account,$quote);
                    $checkpoint();if(!$web->commit())throw SifException::unavailable('UC004 shared WEB commit uncertain');
                    foreach($fresh['accounts'] as $a)Uc004MultilineWebProjection::ackPartitioned($sif,$a);
                    $checkpoint();if(!$sif->commit())throw SifException::unavailable('UC004 shared ACK commit uncertain');
                    return ['ok'=>true,'inscription_count'=>$count,'fully_paid'=>$fully,'projection_scope'=>'COMMERCIAL_FAMILY','enrollments'=>$enrollments];
                }finally{if($sif->inTransaction())$sif->rollBack();if($web->inTransaction())$web->rollBack();}
            });
    }

    private function verifiedTargets(\PDO $sifDb,string $uuidOperation,?string $uuidPayment,string $type,array $targets,?array $onlyInvoices=null,array $nativeCharges=[],array $partitions=[]): array
    {
        $own=getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()&&!$sifDb->inTransaction();
        if($own&&!$sifDb->beginTransaction())throw SifException::unavailable('Shared adjustment snapshot unavailable');
        try{
            $result=$this->verifiedTargetsSnapshot($sifDb,$uuidOperation,$uuidPayment,$type,$targets,$onlyInvoices,$nativeCharges,$partitions);
            if($own&&!$sifDb->commit())throw SifException::unavailable('Shared adjustment snapshot acknowledgement unavailable');
            return $result;
        }finally{if($own&&$sifDb->inTransaction())$sifDb->rollBack();}
    }

    private function verifiedTargetsSnapshot(\PDO $sifDb,string $uuidOperation,?string $uuidPayment,string $type,array $targets,?array $onlyInvoices,array $nativeCharges,array $partitions):array
    {
        // Reconcile ALL invoice allocations for this commercial obligation
        // against ALL original owner-verified enrollment fund lots. Merely
        // summing the lots is unsafe: a confirmed CHARGE may have no lots, or
        // one partial lot, and would otherwise understate the WEB projection.
        $invoiceAssignments = $sifDb->prepare(
            "SELECT pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT AS AMOUNT,
                    pt.IMPORT AS RECEIPT_AMOUNT, pt.ESTAT AS PAYMENT_STATUS,
                    pt.TIPUS_MOVIMENT AS PAYMENT_TYPE, pt.IDPAG AS PAYMENT_IDPAG, pt.IDEMPOTENCY_KEY AS PAYMENT_KEY,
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
        $allocations = []; $crossReceipts=[];
        foreach ($invoiceAssignments->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if($onlyInvoices!==null&&!isset($onlyInvoices[$row['UUID_FACTURA']]))continue;
            $pay=$row['UUID_PAYMENT'];
            if(!array_key_exists($pay,$crossReceipts)){
                $crossReceipts[$pay]=null;
                if(getenv('SIF_ENV')==='development'&&$row['PAYMENT_IDPAG']===null&&str_starts_with((string)$row['PAYMENT_KEY'],ManualExternalTpvInvoiceReceipt::PREFIX)){
                    $payment=InvoicePaymentLinkService::one($sifDb,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$pay]);
                    $op=InvoicePaymentLinkService::one($sifDb,'SELECT SOURCE_ID FROM commercial_operation WHERE UUID_OPERATION=?',[$uuidOperation]);
                    if(!preg_match('/^IDPAG:([1-9][0-9]*)/D',$op['SOURCE_ID']??'',$m))throw SifException::conflict('Cross-family commercial IDPAG missing');
                    $proof=ManualExternalTpvInvoiceReceipt::verifiedSharedHistorical($sifDb,$payment,$uuidOperation,(int)$m[1],$type);
                    if(($proof['cross_family']??false)!==true)throw SifException::conflict('Cross-family projection missing custody');
                    $crossReceipts[$pay]=$proof;
                }
            }
            if($crossReceipts[$pay]!==null){$proof=$crossReceipts[$pay];$amounts=array_column($proof['allocations'],'amount','uuid_factura');if(!isset($amounts[$row['UUID_FACTURA']]))continue;
                $row['AMOUNT']=$amounts[$row['UUID_FACTURA']];$row['RECEIPT_AMOUNT']=$row['GLOBAL_ALLOCATED']=$proof['native']['route']['receipt_amount'];}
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
            'SELECT fm.UUID_MOVEMENT,fm.UUID_PAYMENT, fm.UUID_FACTURA, fm.ID_FACTURA_LINIA,
                    CASE WHEN fm.MOVEMENT_TYPE=\'REFUND_EXIT\' THEN fm.ID_INSC_ORIGEN ELSE fm.ID_INSC_DESTI END AS ID_INSC_DESTI, fm.IMPORT, fm.MOVEMENT_TYPE, '.$sliceColumns.'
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
             WHERE fm.UUID_OPERATION = ? OR (fm.MOVEMENT_TYPE=\'REFUND_EXIT\' AND fm.UUID_FACTURA IN (
                SELECT DISTINCT fl2.UUID_FACTURA FROM commercial_operation_line c2
                JOIN operation_line_invoice_link l2 ON l2.UUID_LINE=c2.UUID_LINE
                JOIN factura_linia fl2 ON fl2.ID=l2.FACTURA_LINE_ID WHERE c2.UUID_OPERATION=?
             ))
             ORDER BY fm.ID'
        );
        $lotStmt->execute([$uuidOperation,$uuidOperation]);
        $lots = []; $nativeAccounts=[];$partitionPaid=[];$adjustmentProofs=[];
        $transfers=HistoricalInvoiceTransferReconciliation::forMembers($sifDb,array_keys($targets));$transferDeltas=[];$rootDeltas=[];
        if($transfers!==[]){
            $anchors=[];
            foreach(InvoicePaymentLinkService::rows($sifDb,"SELECT f.UUID_FACTURA,f.ID,c.SNAPSHOT_JSON
                FROM commercial_operation_line c JOIN operation_line_invoice_link l ON l.UUID_LINE=c.UUID_LINE
                JOIN factura_linia f ON f.ID=l.FACTURA_LINE_ID
                WHERE c.UUID_OPERATION=? AND l.LINK_TYPE='MATERIALISED_AS' FOR UPDATE",[$uuidOperation]) as $link){
                $root=$link['UUID_FACTURA'];
                if($onlyInvoices!==null&&!isset($onlyInvoices[$root]))continue;
                $snap=json_decode($link['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                $id=$this->canonicalPositiveId($snap['source_id']??null);
                if(($snap['source_type']??null)!=='INSCRIPCIO'||!isset($targets[$id]))continue;
                $line=(int)$link['ID'];
                if(isset($anchors[$root][$id])&&$anchors[$root][$id]!==$line)
                    throw SifException::conflict('Ambiguous historical transfer commercial anchor');
                $anchors[$root][$id]=$line;
            }
            $rootDeltas=HistoricalInvoiceTransferReconciliation::deltas($transfers,$anchors);
            foreach($rootDeltas as $root=>$members)foreach($members as $id=>$delta)
                $transferDeltas[$id]=($transferDeltas[$id]??0)+$delta;
        }
        foreach ($lotStmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if($row['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'&&isset($transfers[$row['UUID_MOVEMENT']]))continue;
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
            $id=$this->canonicalPositiveId($row['ID_INSC_DESTI']);
            $movement=$row['MOVEMENT_TYPE'];
            $contextualRefund=$movement==='REFUND_EXIT'&&$row['ID_FACTURA_LINIA']===null;
            if($contextualRefund){
                if($id===null||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())
                    throw SifException::conflict('Historical refund specialist context unavailable');
                $refund=InvoicePaymentLinkService::one($sifDb,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$row['UUID_MOVEMENT']]);
                $anchor=Uc004NonNativeCompensationLedger::refundAnchor($sifDb,$refund,$uuidOperation);
                $row['ID_FACTURA_LINIA']=$anchor['line'];$row['FISCAL_SOURCE_TYPE']='INSCRIPCIO';$row['FISCAL_SOURCE_ID']=$anchor['id'];
                $row['LINE_OPERATION']=$uuidOperation;$row['LINK_TYPE']='MATERIALISED_AS';
            }
            if($movement!=='EXTERNAL_ALLOCATION'){
                if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()||!$sifDb->inTransaction()
                    ||!in_array($movement,['COMPENSATION_ALLOCATION','REFUND_EXIT'],true)||$id===null
                    ||$row['FISCAL_SLICE_ID']!==null||$row['LINK_TYPE']!=='MATERIALISED_AS'||$row['LINE_OPERATION']!==$uuidOperation)
                    throw SifException::conflict('Shared historical adjustment requires a verified specialist owner');
                $m=InvoicePaymentLinkService::one($sifDb,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$row['UUID_MOVEMENT']]);
                $n=$this->cents($row['IMPORT']);$line=$this->canonicalPositiveId($row['ID_FACTURA_LINIA']);
                if(!$m||$line===null||($m['UUID_OPERATION']!==$uuidOperation&&!($contextualRefund&&$m['UUID_OPERATION']===null))||$m['UUID_FACTURA']!==$invoice
                    ||(!$contextualRefund&&(int)$m['ID_FACTURA_LINIA']!==$line)||$m['CURRENCY']!=='EUR'||$m['REVERSES_UUID_MOVEMENT']!==null
                    ||isset($adjustmentProofs[$m['UUID_MOVEMENT']]))
                    throw SifException::conflict('Shared historical adjustment differs from its original lot');
                Uc004NonNativeCompensationLedger::adjustment($sifDb,$m,$invoice,$id,$uuidOperation);
                $row['OWNER_EVIDENCE']=$m['UUID_MOVEMENT'];$row['OWNER_SOURCE_TYPE']=$type;
                $adjustmentProofs[$m['UUID_MOVEMENT']]=[$m['UUID_PAYMENT'],$invoice,$line,$id,$n,$movement];
            }
            if(isset($partitions[$id])){
                $part=$partitions[$id][$invoice]??null;
                if(!$part||(int)$row['ID_FACTURA_LINIA']!==$part['line'])
                    throw SifException::conflict('UC004 legacy lot outside its fiscal partition');
                $partitionPaid[$invoice][$id]=($partitionPaid[$invoice][$id]??0)+($movement==='REFUND_EXIT'?-1:1)*$this->cents($row['IMPORT']);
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
        foreach($rootDeltas as $root=>$members)foreach($members as $id=>$delta)
            if(isset($partitions[$id][$root]))$partitionPaid[$root][$id]=($partitionPaid[$root][$id]??0)+$delta;
        foreach($partitionPaid as $root=>$paid)foreach($paid as $id=>$n)
            if($n<0||$n>$partitions[$id][$root]['effective'])throw SifException::conflict('UC004 legacy fiscal slice is overpaid');
        $verified = (new SharedReceiptLegacyLedgerPolicy())->verify(
             $uuidOperation, $uuidPayment, $type, $allocations, $lots, $targets, $nativeCharges,$adjustmentProofs,$transferDeltas
        );
        foreach ($verified['paid_by_enrollment'] as $idInsc => $paid) {
            $targets[$idInsc]['paid'] = $paid;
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

