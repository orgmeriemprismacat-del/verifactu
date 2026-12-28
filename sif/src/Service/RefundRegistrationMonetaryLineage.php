<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\CreditCompensationReceiptIdentity;
use Prisma\Sif\Exception\SifException;

/** Proves a bounded monetary DAG; traversal never spends its ancestors again. */
final class RefundRegistrationMonetaryLineage
{
    private array $nodes = [];
    private array $payments = [];
    private array $credits = [];
    private array $edges = [];
    private array $invoices = [];
    private array $visiting = [];
    private array $proven = [];
    private array $roots = [];
    private array $courseChangeBindings = [];
    private array $cancellationBindings = [];
    private array $legacyCreditOwners = [];
    private bool $ownershipConflict = false;
    private array $historicalRedemptions = [];
    private array $historicalCashCases = [];

    public function __construct(private PDO $db, private array $part, private ?string $ignoreRefundPayment = null, private ?string $recoverCompensation = null)
    {
        if (!$db->inTransaction()) throw new \LogicException('Refund lineage requires a transaction');
    }

    /** Restricted interoperability seam for the owner of the shared ledger; PREVIEWED never authorizes it. */
    public static function assertCompletedRefund(PDO $db, string $movementUuid): bool
    {
        if (!$db->inTransaction()) throw new \LogicException('Approved refund lineage requires a transaction');
        $row = self::one($db, 'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE', [$movementUuid]);
        if ($row === null || $row['MOVEMENT_TYPE'] !== 'REFUND_EXIT'
            || !str_starts_with((string) ($row['IDEMPOTENCY_KEY'] ?? ''), 'UC028|REFUND_EXIT|')) return false;
        return self::completedRefundCase($db,$row['CORRELATION_ID']??null,$row['UUID_PAYMENT'])!==null;
    }

    /** Reuse the native committed owner for both direct and credit-funded
     * historical returns. A journal hash alone is not economic approval. */
    private static function completedRefundCase(PDO $db,mixed $id,string $payment):?array
    {
        if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D', $id)) throw SifException::conflict('UC028 refund approval identity is malformed');
        $journal = new RefundRegistrationJournal();
        $case = $journal->load($db, $id);
        if ($case === null || $case['state'] !== 'COMPLETED') return null;
        if(($case['case_id']??null)!==$id)throw SifException::conflict('UC028 completed refund case identity differs');
        $evidence = $case['evidence'] ?? null;
        if (!is_array($evidence) || !is_string($case['evidence_hash'] ?? null)
            || !hash_equals($case['evidence_hash'], $journal->hash($evidence))
            || ($case['input']['evidence_id'] ?? null) !== ($evidence['evidence_id'] ?? null)
            || ($case['result']['uuid_payment'] ?? null) !== $payment
            || ($case['completed_by'] ?? null) !== ($case['actor_id'] ?? null) || empty($case['completed_by'])
            || ($case['environment'] ?? null) !== strtoupper((string) ($evidence['environment'] ?? ''))
            || $id !== hash('sha256', json_encode(['UC028', $evidence['environment'], $evidence['method'], $evidence['bank'], $evidence['external_refund_id']], JSON_THROW_ON_ERROR))) {
            throw SifException::conflict('UC028 completed refund approval does not match its immutable evidence');
        }
        // Verify the exact immutable plan, ledger, receipt claims, owner
        // bindings and reservation; never invoke a financial writer.
        $result=(new RefundRegistrationWorkflow($db, []))->verifyCompletedResult($case);
        if($result['credit_review_required']??false)
            throw SifException::conflict('Historical UC028 credit state requires reconciliation');
        return $case;
    }

    /** The complete, verified UC028 receipt plan is contextual evidence
     * for other purchases on the same bank receipt. No new refund is made. */
    public static function inspectCompletedHistoricalRefund(PDO $db,array $movement):array
    {
        if(!$db->inTransaction())throw new \LogicException('Completed refund observation requires a transaction');
        if(($movement['MOVEMENT_TYPE']??null)!=='REFUND_EXIT'
            ||!str_starts_with((string)($movement['IDEMPOTENCY_KEY']??''),'UC028|REFUND_EXIT|'))
            throw SifException::conflict('Historical refund lacks completed native approval');
        $case=self::completedRefundCase($db,$movement['CORRELATION_ID']??null,$movement['UUID_PAYMENT']);
        if($case===null)throw SifException::conflict('Historical refund lacks completed native approval');
        return self::historicalRefundScope($case);
    }

    private static function historicalRefundScope(array $case):array
    {
        $parts=[];
        foreach((new RefundRegistrationSourceResolver())->receiptPlan($case['evidence'])['parts'] as $p){
            $part=array_intersect_key($p,array_flip(['uuid_factura','source_enrollment_id','amount','uuid_credit','uc004_entity_line','usoc_entity_account','uuid_application']));
            if(RefundRegistrationSourceResolver::kind($p)==='FREE')$part['independent_free']=true;
            $parts[]=$part;
        }
        return ['case_id'=>$case['case_id'],'evidence_hash'=>$case['evidence_hash'],
            'uuid_payment'=>$case['result']['uuid_payment'],'parts'=>$parts];
    }

    /** Multiple fiscal origins or credit/direct targets can share one member.
     * Keep the full approved scope even when the enrollment ID is identical. */
    public static function needsReceiptPartition(array $scope):bool
    {
        return count($scope['parts']??[])>1
            ||isset($scope['parts'][0]['uc004_entity_line'])||isset($scope['parts'][0]['usoc_entity_account']);
    }

    /** Each cash debit must identify its complete committed UC028 receipt,
     * including the original owner/part. No balance is consumed here. */
    private function historicalCashRedemptions(array $entry):array
    {
        $result=[];$seen=[];$credit=$entry['credit'];$uuid=$credit['UUID_CREDIT'];
        if(count($entry['refunds'])>64)throw SifException::conflict('Too many historical credit cash redemptions');
        foreach($entry['refunds'] as $row){
            // creditBacking() already verified the schema, digest and debit.
            $record=json_decode($row['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR)['consumption'];
            $pay=$record['uuid_payment'];$id=$record['case_id'];
            if(isset($seen[$pay])||$record['uuid_credit']!==$uuid||$record['uuid_factura']!==$credit['UUID_FACTURA_ORIGEN'])
                throw SifException::conflict('Ambiguous historical credit cash redemption');
            if(!isset($this->historicalCashCases[$id])){
                if(count($this->historicalCashCases)>=64)throw SifException::conflict('Historical cash redemption graph is too large');
                $this->historicalCashCases[$id]=self::completedRefundCase($this->db,$id,$pay);
            }
            $case=$this->historicalCashCases[$id];
            if($case===null||($case['result']['uuid_payment']??null)!==$pay)throw SifException::conflict('Historical credit cash redemption lacks completed native approval');
            $part=null;
            foreach((new RefundRegistrationSourceResolver())->plan(RefundRegistrationSourceResolver::subset($case['evidence'],false))['parts'] as $p)
                if($p['uuid_credit']===$uuid)$part=$p;
            if(!$part)throw SifException::conflict('Historical credit cash redemption absent from approved plan');
            foreach(['uuid_credit','uuid_factura','source_enrollment_id','amount','owner_type','owner_ref'] as $field)
                if(($record[$field]??null)!==$part[$field])
                    throw SifException::conflict('Historical cash debit differs from approved plan');
            $payment=$this->payment($pay);
            $moves=RefundRegistrationSql::rows($this->db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 65 FOR UPDATE',[$pay]);
            $alloc=self::rows($this->db,'SELECT UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 65 FOR UPDATE',[$pay]);
            if(count($moves)>64||$alloc===[]||count($alloc)>64)
                throw SifException::conflict('Historical cash redemption receipt has ambiguous scope');
            $result[$pay]=['record'=>$record,'payment'=>$payment,'allocations'=>$alloc,'receipt_movements'=>$moves,
                'evidence_hash'=>$case['evidence_hash']];
            $scope=self::historicalRefundScope($case);
            if(self::needsReceiptPartition($scope))$result[$pay]['receipt_scope']=$scope;
            $seen[$pay]=true;
        }
        ksort($result);return $result;
    }

    public function availableSources(?array $reservedCaps = null): array
    {
        $invoice = $this->part['uuid_factura']; $enrollment = $this->part['source_enrollment_id'];
        \Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::lockEnrollment($this->db,$enrollment);
        $rows = self::rows($this->db, "SELECT m.* FROM enrollment_fund_movement m
            WHERE m.ID_INSC_DESTI=? AND ((m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION') AND m.UUID_FACTURA=?)
                OR (m.MOVEMENT_TYPE='INTERNAL_TRANSFER' AND (m.DESTINATION_UUID_FACTURA=?
                    OR (m.SOURCE_UUID_FACTURA IS NULL AND m.DESTINATION_UUID_FACTURA IS NULL))))
            AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.MOVEMENT_TYPE='REVERSAL'
                AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT) ORDER BY m.ID,m.ID_FACTURA_LINIA,m.UUID_MOVEMENT FOR UPDATE", [$enrollment, $invoice, $invoice]);
        $sources = []; $remaining = RefundRegistrationSourceResolver::cents($this->part['amount']); $selection = [];
        foreach ($rows as $row) {
            if ($reservedCaps !== null && ($reservedCaps[$row['UUID_MOVEMENT']] ?? 0) <= 0) continue;
            // Owner-reserved UC090 funds cannot be reused for an unrelated
            // UC028 refund even when the family switch is later disabled.
            if (($row['MOVEMENT_TYPE'] ?? null) === 'EXTERNAL_ALLOCATION'
                && LateDiscountFamilyReservedLotFence::isReserved(
                    $this->db, (string)($row['ORIGINAL_UUID_MOVEMENT'] ?? $row['UUID_MOVEMENT'] ?? '')
                )) {
                continue;
            }
            $available = $this->remaining($row);
            if ($reservedCaps !== null) $available = min($available, $reservedCaps[$row['UUID_MOVEMENT']]);
            if ($available === 0) continue;
            $candidate = new self($this->db, $this->part, $this->ignoreRefundPayment);
            if ($row['MOVEMENT_TYPE'] === 'INTERNAL_TRANSFER'
                && $candidate->transferScopes($row)['destination_invoice'] !== $invoice) continue;
            $candidate->trace($row, $invoice, $enrollment, 0);
            $roots = array_keys($candidate->roots);
            $authorized = array_intersect($roots, $this->part['origin_payment_uuids']);
            // A whole foreign lot remains untouched. A mixed lot cannot be assigned to its first root.
            if ($authorized === []) continue;
            $candidate->assertAuthorization();
            foreach (['nodes', 'payments', 'credits', 'edges', 'invoices', 'roots', 'courseChangeBindings', 'cancellationBindings'] as $field) $this->$field += $candidate->$field;
            if (count($this->nodes) > 2000) throw SifException::conflict('Monetary lineage requires a bounded manual review');
            $sources[] = ['uuid_movement' => $row['UUID_MOVEMENT'], 'available' => RefundRegistrationSourceResolver::amount($available)];
            if ($remaining > 0) {
                $take = min($available, $remaining);
                $selection[] = ['uuid_source_movement' => $row['UUID_MOVEMENT'], 'amount' => RefundRegistrationSourceResolver::amount($take)];
                $remaining -= $take;
            }
        }
        if ($remaining !== 0) throw SifException::conflict('Refund has insufficient attested monetary lineage in this invoice and enrollment');
        return ['sources' => $sources, 'selection' => $selection, 'lineage' => $this->snapshot()];
    }

    public function verifyConsumer(array $consumer): array
    {
        if (($consumer['UUID_FACTURA'] ?? null) !== $this->part['uuid_factura']
            || (int) ($consumer['ID_INSC_ORIGEN'] ?? 0) !== $this->part['source_enrollment_id']) {
            throw SifException::conflict('Refund consumer is outside the attested invoice and enrollment');
        }
        $this->consumeEdges($consumer, $this->part['uuid_factura'], $this->part['source_enrollment_id'], 0);
        $this->assertAuthorization();
        return $this->snapshot();
    }

    public function verifyCredit(array $credit, bool $checkAvailable = true): array
    {
        $this->creditBacking($credit, null, 0, $checkAvailable);
        $this->assertAuthorization();
        return $this->snapshot();
    }

    /** Read-only historical evidence, NOT a source/holder authorization.
     * Legacy BILLING_PARTY is accepted only with its native producer binding
     * via inspectCredit(). The signed verifyCredit/verifyConsumer paths above
     * remain unchanged and continue to require explicit ownership approval. */
    public static function inspectHistoricalCredit(PDO $db,array $credit,?string $recoverCompensation=null):array
    {
        $r=new self($db,['owner_type'=>'HISTORICAL_OBSERVATION','owner_ref'=>'OBSERVATION','origin_payment_uuids'=>[]],null,$recoverCompensation);
        $r->creditBacking($credit,null,0,true);
        if ($r->roots===[]) throw SifException::conflict('No original monetary receipt for historical credit');
        $proof=$r->snapshot();
        $proof['historical_applications']=$r->assertHistoricalCreditApplications();
        $proof['historical_redemptions']=$r->historicalRedemptions;
        $proof['historical_only']=true;
        $proof['original_receipts']=array_keys($r->roots);
        sort($proof['original_receipts'],SORT_STRING);
        return $proof;
    }

    /** Reconcile an existing compensation or scoped transfer without
     * granting authority to allocate, refund or spend its funding credit. */
    public static function inspectHistoricalAllocation(PDO $db,array $node,?string $recoverCompensation=null):array
    {
        $r=new self($db,['owner_type'=>'HISTORICAL_OBSERVATION','owner_ref'=>'OBSERVATION','origin_payment_uuids'=>[]],null,$recoverCompensation);
        $node=HistoricalCompensationFiscalAttribution::contextual($db,$node,$recoverCompensation);
        $invoice=$node['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'?$r->transferScopes($node)['destination_invoice']:$node['UUID_FACTURA'];
        $r->trace($node,$invoice,(int)$node['ID_INSC_DESTI'],0);
        $r->remaining($node);
        $applications=$r->assertHistoricalCreditApplications();
        if ($r->roots===[]) throw SifException::conflict('No original monetary receipt for historical allocation');
        return $r->snapshot()+['historical_applications'=>$applications,'historical_redemptions'=>$r->historicalRedemptions];
    }

    /** Reuse the committed UC071/cancellation producer for a legacy
     * transfer whose row has no fiscal columns. The returned scope is
     * contextual, never written back to the original movement. */
    public static function inspectHistoricalTransferBinding(PDO $db,array $node):array
    {
        if(($node['MOVEMENT_TYPE']??null)!=='INTERNAL_TRANSFER'||$node['SOURCE_UUID_FACTURA']!==null
            ||$node['DESTINATION_UUID_FACTURA']!==null)
            throw SifException::conflict('No legacy historical transfer binding required');
        $proof=self::inspectHistoricalAllocation($db,$node);
        $key='transfer:'.$node['UUID_MOVEMENT'];
        $binding=$proof['course_change_bindings'][$key]??$proof['cancellation_bindings'][$key]??null;
        if(!is_array($binding)||!preg_match('/^[a-f0-9]{64}$/D',(string)($binding['binding_hash']??'')))
            throw SifException::conflict('Foreign historical transfer lacks an authoritative producer');
        return $binding;
    }

    /** Independently prove the entire foreign receipt, not just the portion
     * entering this enrollment. It remains contextual evidence, never a
     * candidate for fiscal assignment to the current purchase. */
    public static function inspectExternalHistoricalRoot(PDO $db,array $node):array
    {
        $type=$node['MOVEMENT_TYPE'];$pay=$node['UUID_PAYMENT'];
        if($type==='COMPENSATION_ALLOCATION')$node=HistoricalCompensationFiscalAttribution::contextual($db,$node);
        if(!in_array($type,['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION'],true))
            throw SifException::conflict('Foreign historical receipt root has unsupported type');
        $proof=self::inspectHistoricalAllocation($db,$node);
        $receipt=$proof['payments'][$pay]??null;
        $coverage=$proof['provenance']['payment:'.$pay]??null;
        if(!$receipt||!$coverage||!preg_match('/^[a-f0-9]{64}$/D',(string)($receipt['PAYLOAD_HASH']??''))
            ||!in_array($node,$coverage['lots'],true))
            throw SifException::conflict('Foreign historical receipt is not fully covered');
        $all=RefundRegistrationSql::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID,ID_FACTURA_LINIA,UUID_MOVEMENT LIMIT 501 FOR UPDATE',[$pay]);
        if($type==='COMPENSATION_ALLOCATION'&&HistoricalCompensationFiscalAttribution::needsProjection($all)){
            $projection=HistoricalCompensationFiscalAttribution::read($db,$receipt,$all,$coverage['allocations']);
            $all=$projection['movements'];$proof['compensation_fiscal_bindings']=$projection['bindings'];
        }
        if(count($all)>500||$all!==$coverage['lots']||count($coverage['allocations'])>500)
            throw SifException::conflict('Foreign historical receipt has unclassified movements');
        $lm=[];$am=[];$nativeRoots=[];
        foreach($all as $m){
            $f=$m['UUID_FACTURA'];$amount=RefundRegistrationSourceResolver::cents($m['IMPORT']);
            $line=self::one($db,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? FOR UPDATE',[$m['ID_FACTURA_LINIA']]);
            $invoice=self::one($db,'SELECT TIPUS_FACTURA,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$f]);
            if($amount<=0||$m['MOVEMENT_TYPE']!==$type||$m['ID_INSC_ORIGEN']!==null||(int)$m['ID_INSC_DESTI']<1
                ||$m['SOURCE_UUID_FACTURA']!==null||$m['DESTINATION_UUID_FACTURA']!==null||$m['REVERSES_UUID_MOVEMENT']!==null
                ||($type==='EXTERNAL_ALLOCATION'&&$m['UUID_CREDIT']!==null)
                ||!$line||$line['UUID_FACTURA']!==$f||!self::nativeReceiptLineMatches($db,$line,$m)
                ||!$invoice||$invoice['TIPUS_FACTURA']!=='F1'||!in_array($invoice['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
                ||self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$m['UUID_MOVEMENT']])!==[]
                ||self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$m['UUID_MOVEMENT']])!==[])
                throw SifException::conflict('Foreign historical receipt lot lacks native fiscal scope');
            $lm[$f]=($lm[$f]??0)+$amount;
            if($line['SOURCE_TYPE']==='CURS'&&$line['SOURCE_ID']===null
                &&\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$f)!==null)$nativeRoots[$f]=true;
        }
        foreach($coverage['allocations'] as $a){
            $n=RefundRegistrationSourceResolver::cents($a['IMPORT_ASSIGNAT']);
            if($n<=0)throw SifException::conflict('Foreign historical receipt has invalid allocation');
            $f=$a['UUID_FACTURA'];$am[$f]=($am[$f]??0)+$n;
            if(isset($nativeRoots[$f])){
                $account=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($db,$f);
                $event=array_column($account['events'],null,'uuid')[$pay]??null;
                if(($event['kind']??null)!==($type==='EXTERNAL_ALLOCATION'?'CHARGE':'COMPENSATION')||$event['amount']!==$n)
                    throw SifException::conflict('Foreign native receipt attribution differs');
                foreach($event['allocations'] as $target=>$cents)if(str_starts_with($target,'E:'))$lm[$f]=($lm[$f]??0)+$cents;
            }
        }
        ksort($lm);ksort($am);
        if($lm!==$am||array_sum($lm)!==RefundRegistrationSourceResolver::cents($receipt['IMPORT']))
            throw SifException::conflict('Foreign historical receipt is not completely assigned');
        return $proof;
    }

    /** A foreign cash receipt is context, not a local fiscal assignment.
     * Read every physical lot and its immutable fiscal projection. If a
     * historical raw lot has no pointer or link, the existing allocation
     * and unique original invoice/member line must prove its entire amount.
     * Never create a link, issue a document, or infer a receipt from WEB. */
    public static function inspectExternalHistoricalCashReceipt(PDO $db,string $pay):array
    {
        $r=new self($db,['owner_type'=>'HISTORICAL_OBSERVATION','owner_ref'=>'OBSERVATION','origin_payment_uuids'=>[]]);
        $q=static fn(string $sql,array $args)=>ManualHistoricalFiscalEvidence::rows($db,$sql,$args,500);
        $receipt=$r->payment($pay);
        if($receipt['TIPUS_MOVIMENT']!=='CHARGE'||$receipt['ESTAT']!=='CONFIRMED'
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)($receipt['PAYLOAD_HASH']??'')))
            throw SifException::conflict('Foreign historical cash receipt is not confirmed');
        $raw=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID,UUID_MOVEMENT LIMIT 501 FOR UPDATE',[$pay]);
        $alloc=$q('SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 501 FOR UPDATE',[$pay]);
        if($raw===[]||$alloc===[])throw SifException::conflict('Foreign cash receipt has no complete fiscal evidence');
        $assigned=[];
        foreach($alloc as $a){
            $f=$a['UUID_FACTURA'];$n=RefundRegistrationSourceResolver::cents($a['IMPORT_ASSIGNAT']);
            if(!\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::uuid($f)||$n<=0
                ||!in_array($a['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true))
                throw SifException::conflict('Invalid foreign historical cash allocation');
            $assigned[$f]=($assigned[$f]??0)+$n;
        }
        // The attribution view contains physical identity and exact fiscal
        // slices. Lock the append-only bindings separately (UNION views alone
        // cannot guarantee physical row locks).
        $source=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::fiscalSource($db);
        $projected=$q('SELECT * FROM '.$source.' WHERE UUID_PAYMENT=? ORDER BY ID,ID_FACTURA_LINIA,UUID_MOVEMENT LIMIT 501 FOR UPDATE',[$pay]);
        $groups=[];foreach($projected as $part)$groups[$part['UUID_MOVEMENT']][]=$part;
        // Solve unlinked whole roots jointly against the residual of every
        // existing allocation. A locally ambiguous choice can be uniquely
        // forced by other original lots; do not make a FIFO choice.
        $remaining=$assigned;$missing=[];$options=[];$inferred=[];$candidateLines=[];
        foreach($raw as $original){
            $u=$original['UUID_MOVEMENT'];$parts=$groups[$u]??[];
            if(count($parts)===1&&$original['UUID_FACTURA']===null&&$original['ID_FACTURA_LINIA']===null
                &&$parts[0]['UUID_FACTURA']===null&&$parts[0]['ID_FACTURA_LINIA']===null){
                $missing[$u]=RefundRegistrationSourceResolver::cents($original['IMPORT']);
            }else foreach($parts as $part){
                $f=$part['UUID_FACTURA'];$n=RefundRegistrationSourceResolver::cents($part['IMPORT']);
                if(!isset($remaining[$f])||$n<=0||$n>$remaining[$f])
                    throw SifException::conflict('Original historical cash exceeds assigned fiscal coverage');
                $remaining[$f]-=$n;
            }
        }
        if($missing!==[]){
            foreach($raw as $original){
                $u=$original['UUID_MOVEMENT'];if(!isset($missing[$u]))continue;$options[$u]=[];
                foreach($remaining as $f=>$cap){
                    if($cap<$missing[$u])continue;
                    $lines=$q("SELECT l.ID,l.UUID_FACTURA FROM factura_linia l JOIN factura f ON f.UUID_FACTURA=l.UUID_FACTURA
                        WHERE l.UUID_FACTURA=? AND l.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND l.SOURCE_ID=?
                        AND f.TIPUS_FACTURA='F1' AND f.ESTAT_FACTURA IN ('ISSUED','RECTIFIED')
                        AND EXISTS (SELECT 1 FROM factura_registres a WHERE a.UUID_FACTURA=f.UUID_FACTURA AND a.TIPUS_REGISTRE='ALTA')
                        AND EXISTS (SELECT 1 FROM fact_rels rel WHERE rel.UUID_FACTURA=f.UUID_FACTURA
                            AND rel.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND rel.SOURCE_ID=l.SOURCE_ID AND rel.RELATION_TYPE='ORIGIN')
                        ORDER BY l.ID LIMIT 501 FOR UPDATE",[$f,(string)$original['ID_INSC_DESTI']]);
                    if(count($lines)>1)throw SifException::conflict('Foreign historical cash has ambiguous original invoice lines');
                    if(count($lines)===1){$options[$u][$f]=(int)$lines[0]['ID'];$candidateLines[$u][$f]=$lines[0];}
                }
            }
            $inferred=HistoricalCompensationFiscalAttribution::uniquePartition($remaining,$missing,$options);
        }
        $amounts=[];$nodes=[];$bindings=[];$byPhysical=[];$seen=[];
        foreach($raw as $original){
            $u=$original['UUID_MOVEMENT'];$parts=$groups[$u]??[];unset($groups[$u]);
            if(isset($seen[$u])||$parts===[]||!\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::uuid($u)
                ||$original['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$original['CURRENCY']!=='EUR'
                ||$original['UUID_PAYMENT']!==$pay||(int)$original['ID_INSC_DESTI']<1
                ||(int)$original['ID']<1||$original['ID_INSC_ORIGEN']!==null||$original['UUID_CREDIT']!==null
                ||$original['REVERSES_UUID_MOVEMENT']!==null||$original['SOURCE_UUID_FACTURA']!==null||$original['DESTINATION_UUID_FACTURA']!==null
                ||$q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u])!==[]
                ||$q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u])!==[])
                throw SifException::conflict('Foreign historical cash movement is not an original root');
            $seen[$u]=true;$gross=0;$split=count($parts)>1;
            foreach($parts as $part)foreach($original as $field=>$value)
                if(!in_array($field,['UUID_FACTURA','ID_FACTURA_LINIA','IMPORT'],true)&&(!array_key_exists($field,$part)||$part[$field]!==$value))
                    throw SifException::conflict('Foreign historical fiscal projection changes monetary identity');
            if($split){
                if($original['UUID_FACTURA']!==null||$original['ID_FACTURA_LINIA']!==null
                    ||!\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::installed($db))
                    throw SifException::conflict('Foreign historical slices lack exact provenance');
                $rows=$q('SELECT UUID_FACTURA,ID_FACTURA_LINIA,IMPORT,UUID_LOT FROM historical_fund_fiscal_slice WHERE UUID_MOVEMENT=? ORDER BY ID_FACTURA_LINIA FOR UPDATE',[$u]);
                if(count($rows)!==count($parts))throw SifException::conflict('Foreign historical slices are incomplete');
                foreach($rows as $b){$line=(int)$b['ID_FACTURA_LINIA'];if(isset($bindings[$u][$line]))throw SifException::conflict('Duplicate foreign slice');$bindings[$u][$line]=$b;}
            }else{
                $part=$parts[0];
                if(($part['FISCAL_SLICE_ID']??null)!==null||RefundRegistrationSourceResolver::cents($part['IMPORT'])!==RefundRegistrationSourceResolver::cents($original['IMPORT']))
                    throw SifException::conflict('Foreign historical root amount differs');
                if($original['UUID_FACTURA']!==$part['UUID_FACTURA']||$original['ID_FACTURA_LINIA']!==$part['ID_FACTURA_LINIA']){
                    $b=$q('SELECT UUID_FACTURA,ID_FACTURA_LINIA FROM historical_fund_fiscal_link WHERE UUID_MOVEMENT=? FOR UPDATE',[$u]);
                    if($original['UUID_FACTURA']!==null||$original['ID_FACTURA_LINIA']!==null||count($b)!==1
                        ||$b[0]['UUID_FACTURA']!==$part['UUID_FACTURA']||(int)$b[0]['ID_FACTURA_LINIA']!==(int)$part['ID_FACTURA_LINIA'])
                        throw SifException::conflict('Foreign historical root has no immutable fiscal link');
                    $bindings[$u]=$b;
                }elseif($part['UUID_FACTURA']===null&&$part['ID_FACTURA_LINIA']===null){
                    $match=$inferred[$u]??null;
                    if(!$match)throw SifException::conflict('Foreign unlinked historical cash has no unique existing fiscal attribution');
                    $parts=[array_replace($part,$match)];
                    $bindings[$u]=['existing_allocation_line'=>$candidateLines[$u][$match['UUID_FACTURA']]];
                }
            }
            foreach($parts as $part){
                $line=(int)$part['ID_FACTURA_LINIA'];$f=$part['UUID_FACTURA'];$n=RefundRegistrationSourceResolver::cents($part['IMPORT']);
                $logical=$u;$node=array_replace($original,['UUID_FACTURA'=>$f,'ID_FACTURA_LINIA'=>$part['ID_FACTURA_LINIA'],'IMPORT'=>$part['IMPORT']]);
                if($split){
                    $logical=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::lotUuid($u,$line);
                    $b=$bindings[$u][$line]??null;
                    if(!$b||$part['FISCAL_SLICE_ID']!==$u.':'.$line||$b['UUID_LOT']!==$logical||$b['UUID_FACTURA']!==$f
                        ||RefundRegistrationSourceResolver::cents($b['IMPORT'])!==$n
                        ||RefundRegistrationSourceResolver::cents($part['ORIGINAL_AMOUNT'])!==RefundRegistrationSourceResolver::cents($original['IMPORT'])
                        ||isset($nodes[$logical]))throw SifException::conflict('Foreign historical logical lot differs');
                    $node['UUID_MOVEMENT']=$logical;$node['ORIGINAL_UUID_MOVEMENT']=$u;
                    $node['ID_FACTURA_LINIA']=$line;$node['IMPORT']=$b['IMPORT'];
                }
                $l=self::one($db,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? FOR UPDATE',[$line]);
                $inv=self::one($db,'SELECT TIPUS_FACTURA,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$f]);
                if(!isset($assigned[$f])||$line<1||$n<=0||!$l||$l['UUID_FACTURA']!==$f
                    ||!in_array($l['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true)||(string)$l['SOURCE_ID']!==(string)$original['ID_INSC_DESTI']
                    ||!$inv||$inv['TIPUS_FACTURA']!=='F1'||!in_array($inv['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
                    ||isset($nodes[$logical]))throw SifException::conflict('Foreign historical cash lacks exact fiscal line');
                // Check the native invoice's already recorded refunds and
                // current capacity. The complete event graph independently
                // checks all consumers and historical capacity of reached roots.
                $r->invoice($f);$r->remaining($node);
                $nodes[$logical]=$node;$byPhysical[$u][$logical]=$node;
                $amounts[$f]=($amounts[$f]??0)+$n;$gross+=$n;
            }
            if($gross!==RefundRegistrationSourceResolver::cents($original['IMPORT']))
                throw SifException::conflict('Foreign historical fiscal lots do not conserve physical receipt');
        }
        ksort($amounts);ksort($assigned);
        if($groups!==[]||$amounts!==$assigned||array_sum($assigned)!==RefundRegistrationSourceResolver::cents($receipt['IMPORT']))
            throw SifException::conflict('Foreign historical cash does not conserve all fiscal allocations');
        ksort($nodes);ksort($byPhysical);ksort($bindings);
        return ['movements'=>$nodes,'physical_roots'=>$byPhysical,'receipt'=>$receipt,'physical_movements'=>$raw,
            'allocations'=>$alloc,'fiscal_bindings'=>$bindings,'native_context'=>$r->snapshot()];
    }

    /** Contextual partition of an already allocated mixed CHARGE.
     * The caller may use only the assigned cents of its own invoices.
     * Never offer this receipt as a new charge or an unassigned balance. */
    public static function partitionHistoricalCashReceipt(array $proof,array $localLots,array $memberIds,array $invoiceIds):array
    {
        $p=$proof['receipt'];$pay=$p['UUID_PAYMENT'];$members=array_fill_keys(array_map('intval',$memberIds),true);
        $invoices=array_fill_keys($invoiceIds,true);$expected=[];$actual=[];$byInvoice=[];$alloc=[];$foreign=false;
        if($p['IDPAG']!==null||$members===[]||$invoices===[]||$localLots===[])
            throw SifException::conflict('Mixed cash receipt has a conflicting purchase identity');
        foreach($proof['movements'] as $u=>$m){
            $member=isset($members[(int)$m['ID_INSC_DESTI']]);$invoice=isset($invoices[$m['UUID_FACTURA']]);
            if($member!==$invoice)throw SifException::conflict('Mixed cash receipt member and invoice scopes differ');
            if(!$member){$foreign=true;continue;}
            $expected[$u]=$m;$f=$m['UUID_FACTURA'];
            $byInvoice[$f]=($byInvoice[$f]??0)+RefundRegistrationSourceResolver::cents($m['IMPORT']);
        }
        foreach($localLots as $lot){
            $u=$lot['UUID_MOVEMENT'];$line=(int)$lot['ID_FACTURA_LINIA'];
            if(($lot['FISCAL_SLICE_ID']??null)!==null)
                $u=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::lotUuid($u,$line);
            $m=$expected[$u]??null;
            if(!$m||isset($actual[$u])||$lot['UUID_PAYMENT']!==$pay||$lot['UUID_FACTURA']!==$m['UUID_FACTURA']
                ||$line!==(int)$m['ID_FACTURA_LINIA']||(int)$lot['ID_INSC_DESTI']!==(int)$m['ID_INSC_DESTI']
                ||RefundRegistrationSourceResolver::cents($lot['IMPORT'])!==RefundRegistrationSourceResolver::cents($m['IMPORT']))
                throw SifException::conflict('Mixed cash receipt lacks exact existing local fiscal lot');
            foreach(['ID','MOVEMENT_TYPE','CURRENCY','ID_INSC_ORIGEN','UUID_CREDIT','REVERSES_UUID_MOVEMENT','SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA'] as $field)
                if($lot[$field]!==$m[$field])throw SifException::conflict('Mixed cash receipt local monetary identity differs');
            $actual[$u]=true;
        }
        $assigned=[];
        foreach($proof['allocations'] as $a)if(isset($invoices[$a['UUID_FACTURA']])){
            $f=$a['UUID_FACTURA'];$assigned[$f]=($assigned[$f]??0)+RefundRegistrationSourceResolver::cents($a['IMPORT_ASSIGNAT']);
            $alloc[]=$a;
        }
        ksort($assigned);ksort($byInvoice);
        if(!$foreign||$expected===[]||array_diff_key($expected,$actual)!==[]||$assigned!==$byInvoice)
            throw SifException::conflict('Mixed cash receipt has unclassified local fiscal assignments');
        return ['receipt'=>$p,'local_cents'=>array_sum($assigned),'local_allocations'=>$alloc,'full_receipt_proof'=>$proof];
    }

    /** Validate every credit on the backward chain, not just its aggregate
     * balance. Existing compensation receipts must conserve their full
     * allocation and exact native lots. Never authorize a new credit spend. */
    private static function nativeReceiptLineMatches(PDO $db,array $line,array $m):bool
    {
        if(in_array($line['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true))
            return (string)$line['SOURCE_ID']===(string)$m['ID_INSC_DESTI'];
        if($line['SOURCE_TYPE']!=='CURS'||$line['SOURCE_ID']!==null)return false;
        $uuid=$m['UUID_FACTURA'];
        if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuid)===null){
            if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())return false;
            $members=GroupedUc004Coverage::readAll($db,$uuid,true,true);
            $memb=$members[(int)$m['ID_INSC_DESTI']]??null;
            return $memb!==null&&(int)$memb['ID']===(int)$m['ID_FACTURA_LINIA']
                &&RefundRegistrationSourceResolver::cents($m['IMPORT'])<=RefundRegistrationSourceResolver::cents($memb['TOTAL']);
        }
        $a=Uc004MultilinePaymentOwner::previousAccount($db,$uuid)??\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($db,$uuid);
        $target='M:'.$m['ID_INSC_DESTI'];
        foreach($a['events'] as $event)if($event['kind']===($m['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'?'COMPENSATION':'CHARGE')&&$event['uuid']===$m['UUID_PAYMENT'])
            return ($event['credit_uuid']??null)===$m['UUID_CREDIT']&&($event['allocations'][$target]??null)===RefundRegistrationSourceResolver::cents($m['IMPORT'])
                &&(int)$m['ID_FACTURA_LINIA']===$a['course_line_id'];
        return false;
    }

    private function assertHistoricalCreditApplications():array
    {
        $result=[];
        foreach($this->credits as $uuid=>$entry){
            $c=$entry['credit'];$backing=$entry['backing'];$seen=[];$apps=[];$applied=0;$latest=0;
            $cash=$this->historicalCashRedemptions($entry);$redeemed=0;
            foreach($cash as $debit)$redeemed+=RefundRegistrationSourceResolver::cents($debit['record']['amount']);
            $this->historicalRedemptions[$uuid]=$cash;
            foreach($backing as $m){$seen[$m['UUID_MOVEMENT']]=true;$latest=max($latest,(int)$m['ID']);}
            foreach($entry['applications'] as $p){
                $pay=$p['UUID_PAYMENT'];$gross=RefundRegistrationSourceResolver::cents($p['IMPORT']);
                if($gross<=0||$p['METODE']!=='COMPENSACIO'||isset($apps[$pay])
                    ||!CreditCompensationReceiptIdentity::matches($p,$uuid))
                    throw SifException::conflict('Historical compensation receipt differs');
                $lots=self::rows($this->db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID FOR UPDATE',[$pay]);
                $alloc=self::rows($this->db,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID FOR UPDATE',[$pay]);
                if($lots===[]){
                    $independent=IndependentInvoiceCompensationOwner::verifyApplication($this->db,$p,$c,$alloc);
                    if($independent!==null){
                        $applied+=$gross;
                        $apps[$pay]=['payment'=>$p,'allocations'=>$alloc,'movements'=>[],'independent_application'=>$independent];
                        continue;
                    }
                }
                if($this->recoverCompensation!==null&&$this->part['owner_type']==='HISTORICAL_OBSERVATION')
                    $alloc=HistoricalCompensationFiscalAttribution::allocationRecovery($this->db,$p,$lots,$alloc,$this->recoverCompensation)['rows'];
                if($lots===[]||$alloc===[]||count($lots)>500||count($alloc)>500)
                    throw SifException::conflict('Historical compensation coverage unavailable');
                if(HistoricalCompensationFiscalAttribution::needsProjection($lots))
                    $lots=HistoricalCompensationFiscalAttribution::read($this->db,$p,$lots,$alloc)['movements'];
                $lm=[];$am=[];
                foreach($lots as $m){
                    $f=$m['UUID_FACTURA'];$u=$m['UUID_MOVEMENT'];
                    if($m['MOVEMENT_TYPE']!=='COMPENSATION_ALLOCATION'||$m['UUID_CREDIT']!==$uuid
                        ||$m['CURRENCY']!=='EUR'||(int)$m['ID']<=$latest||isset($seen[$u])
                        ||$m['ID_INSC_ORIGEN']!==null||(int)$m['ID_INSC_DESTI']<1||$m['REVERSES_UUID_MOVEMENT']!==null
                        ||$m['SOURCE_UUID_FACTURA']!==null||$m['DESTINATION_UUID_FACTURA']!==null
                        ||self::rows($this->db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u])!==[])
                        throw SifException::conflict('Historical compensation lot differs');
                    $line=self::one($this->db,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? FOR UPDATE',[$m['ID_FACTURA_LINIA']]);
                    if(!$line||$line['UUID_FACTURA']!==$f||!self::nativeReceiptLineMatches($this->db,$line,$m))
                        throw SifException::conflict('Historical compensation invoice scope differs');
                    $n=RefundRegistrationSourceResolver::cents($m['IMPORT']);
                    if($n<=0)throw SifException::conflict('Invalid compensation lot amount');
                    $lm[$f]=($lm[$f]??0)+$n;$seen[$u]=true;
                }
                foreach($alloc as $a){
                    $f=$a['UUID_FACTURA'];$n=RefundRegistrationSourceResolver::cents($a['IMPORT_ASSIGNAT']);
                    if($a['TIPUS_ASSIGNACIO']!=='CREDIT_COMPENSATION'||$n<=0)
                        throw SifException::conflict('Historical compensation allocation differs');
                    $am[$f]=($am[$f]??0)+$n;
                }
                ksort($lm);ksort($am);
                if($lm!==$am||array_sum($lm)!==$gross)throw SifException::conflict('Historical compensation does not conserve its receipt');
                $applied+=$gross;$apps[$pay]=['payment'=>$p,'allocations'=>$alloc,'movements'=>$lots];
            }
            $all=self::rows($this->db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_CREDIT=? ORDER BY UUID_MOVEMENT FOR UPDATE',[$uuid]);
            $ids=array_keys($seen);sort($ids,SORT_STRING);
            if($ids!==array_column($all,'UUID_MOVEMENT'))throw SifException::conflict('Historical credit has unclassified movements');
            ManualHistoricalCreditExit::assertBalance(RefundRegistrationSourceResolver::cents($c['IMPORT_ORIGINAL']),
                RefundRegistrationSourceResolver::cents($c['IMPORT_DISPONIBLE']),$applied,$c['ESTAT'],$redeemed);
            ksort($apps);$result[$uuid]=$apps;
        }
        ksort($this->historicalRedemptions);ksort($result);return $result;
    }

    private function trace(array $node, string $invoice, int $enrollment, int $depth): void
    {
        // Only historical observation may derive an absent fiscal pointer.
        // Live UC028 authority must still use persisted exact attribution.
        if($this->part['owner_type']==='HISTORICAL_OBSERVATION')
            $node=HistoricalCompensationFiscalAttribution::contextual($this->db,$node,$this->recoverCompensation);
        $this->assertNode($node, $depth);
        $transfer = $node['MOVEMENT_TYPE'] === 'INTERNAL_TRANSFER' ? $this->transferScopes($node) : null;
        $scope = $transfer === null ? ($node['UUID_FACTURA'] ?? null) : $transfer['destination_invoice'];
        if ($scope !== $invoice || (int) ($node['ID_INSC_DESTI'] ?? 0) !== $enrollment) {
            throw SifException::conflict('Monetary lineage crosses an unapproved invoice or enrollment');
        }
        $this->invoice($invoice);
        $uuid = $node['UUID_MOVEMENT'];
        if (isset($this->visiting[$uuid])) throw SifException::conflict('Monetary lineage contains a cycle');
        if (isset($this->proven[$uuid])) return;
        $this->visiting[$uuid] = true;
        try {
            if ($node['MOVEMENT_TYPE'] === 'EXTERNAL_ALLOCATION') {
                $payment = $this->payment((string) $node['UUID_PAYMENT']);
                if ($payment['TIPUS_MOVIMENT'] !== 'CHARGE' || $payment['ESTAT'] !== 'CONFIRMED') {
                    throw SifException::conflict('Monetary lineage reaches an unapproved or unconfirmed original payer receipt');
                }
                $this->roots[$payment['UUID_PAYMENT']] = true;
                $this->paymentCoverage($payment, $node, 'EXTERNAL_ALLOCATION');
            } elseif ($node['MOVEMENT_TYPE'] === 'INTERNAL_TRANSFER') {
                $origin = $transfer['source_invoice']; $originEnrollment = (int) ($node['ID_INSC_ORIGEN'] ?? 0);
                if (!is_string($origin) || $origin === '' || $originEnrollment < 1 || $originEnrollment === $enrollment
                    || !empty($node['UUID_PAYMENT']) || !empty($node['UUID_CREDIT']) || !empty($node['UUID_FACTURA'])) {
                    throw SifException::conflict('Historical transfer has no complete authoritative invoice scopes');
                }
                $this->consumeEdges($node, $origin, $originEnrollment, $depth + 1);
            } elseif ($node['MOVEMENT_TYPE'] === 'COMPENSATION_ALLOCATION') {
                $creditUuid = $node['UUID_CREDIT'] ?? null;
                if (!is_string($creditUuid) || $creditUuid === '') throw SifException::conflict('Applied monetary credit identity is missing');
                $payment = $this->payment((string) $node['UUID_PAYMENT']);
                if ($payment['TIPUS_MOVIMENT'] !== 'COMPENSATION' || $payment['ESTAT'] !== 'CONFIRMED'
                    || ($payment['METODE'] ?? null) !== 'COMPENSACIO'
                    || !CreditCompensationReceiptIdentity::matches($payment, $creditUuid)) {
                    throw SifException::conflict('Applied monetary credit receipt does not match its funding credit');
                }
                $this->paymentCoverage($payment, $node, 'COMPENSATION_ALLOCATION');
                $credit = self::one($this->db, 'SELECT * FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE', [$creditUuid]);
                if ($credit === null) throw SifException::conflict('Applied monetary credit is missing');
                $this->creditBacking($credit, (int) $node['ID'], $depth + 1, true);
            } else {
                throw SifException::conflict('Refund source is not a monetary allocation or scoped transfer');
            }
            $this->proven[$uuid] = true;
        } finally { unset($this->visiting[$uuid]); }
    }

    private function consumeEdges(array $consumer, string $invoice, int $enrollment, int $depth): void
    {
        $this->assertNode($consumer, $depth);
        $this->invoice($invoice);
        $rows = self::rows($this->db, "SELECT * FROM enrollment_fund_movement_provenance
            WHERE UUID_MOVEMENT=? AND RELATION_TYPE='CONSUMES' ORDER BY ORDRE,ID FOR UPDATE", [$consumer['UUID_MOVEMENT']]);
        $sum = 0; $seen = []; $orders = [];
        foreach ($rows as $edge) {
            $amount = RefundRegistrationSourceResolver::cents($edge['IMPORT']);
            if ($amount < 1 || isset($seen[$edge['UUID_SOURCE_MOVEMENT']]) || isset($orders[(int) $edge['ORDRE']]) || (int) $edge['ORDRE'] < 1) {
                throw SifException::conflict('Monetary lineage consumption is duplicated or invalid');
            }
            $seen[$edge['UUID_SOURCE_MOVEMENT']] = true; $orders[(int) $edge['ORDRE']] = true;
            $source = self::one($this->db, 'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE', [$edge['UUID_SOURCE_MOVEMENT']]);
            if ($source === null || (int) $source['ID'] >= (int) $consumer['ID']
                || $amount > RefundRegistrationSourceResolver::cents($source['IMPORT'])) {
                throw SifException::conflict('Monetary lineage chronology or amount is inconsistent');
            }
            $this->remaining($source);
            $this->trace($source, $invoice, $enrollment, $depth + 1);
            $sum += $amount;
        }
        if ($sum !== RefundRegistrationSourceResolver::cents($consumer['IMPORT'])) throw SifException::conflict('Monetary lineage consumption does not cover its entire consumer');
        $this->edges[$consumer['UUID_MOVEMENT']] = $rows;
    }

    private function creditBacking(array $credit, ?int $beforeLedgerId, int $depth, bool $checkAvailable): void
    {
        if ($depth > 32) throw SifException::conflict('Monetary lineage is too deep for automatic confirmation');
        $uuid = $credit['UUID_CREDIT'];
        $holder = $credit['HOLDER_ID'] ?? null;
        if ($holder === null || $holder === '') $holder = $credit['HOLDER_NIF_CIF'] ?? null;
        if (($credit['HOLDER_TYPE'] ?? null) === 'BILLING_PARTY') {
            $binding = $this->legacyCreditSource($credit)->inspectCredit($credit);
            $this->rememberCreditBinding($credit, $binding);
            $this->legacyCreditOwners[$uuid] = $credit;
            if ($binding['source_invoice'] !== $credit['UUID_FACTURA_ORIGEN']) throw SifException::conflict('Legacy monetary credit origin is inconsistent');
        } elseif ($credit['HOLDER_TYPE'] !== $this->part['owner_type'] || $holder === null || (string) $holder !== $this->part['owner_ref']) {
            $this->ownershipConflict = true;
        }
        $original = RefundRegistrationSourceResolver::cents($credit['IMPORT_ORIGINAL']);
        $backing = self::rows($this->db, "SELECT * FROM enrollment_fund_movement
            WHERE UUID_CREDIT=? AND MOVEMENT_TYPE='CREDIT_CREATE' ORDER BY ID FOR UPDATE", [$uuid]);
        $sum = 0;
        foreach ($backing as $node) {
            if ($node['UUID_FACTURA'] !== $credit['UUID_FACTURA_ORIGEN'] || (int) $node['ID_INSC_ORIGEN'] < 1
                || (isset($binding) && (int) $node['ID_INSC_ORIGEN'] !== $binding['source_enrollment_id'])
                || ($beforeLedgerId !== null && (int) $node['ID'] >= $beforeLedgerId)) {
                throw SifException::conflict('Applied credit backing has an inconsistent invoice scope or chronology');
            }
            $id = $node['UUID_MOVEMENT'];
            if (isset($this->visiting[$id])) throw SifException::conflict('Monetary credit lineage contains a cycle');
            $this->visiting[$id] = true;
            try { $this->consumeEdges($node, $credit['UUID_FACTURA_ORIGEN'], (int) $node['ID_INSC_ORIGEN'], $depth + 1); }
            finally { unset($this->visiting[$id]); }
            $sum += RefundRegistrationSourceResolver::cents($node['IMPORT']);
        }
        if ($sum < 1 || $sum !== $original) throw SifException::conflict('Promotional or unproven credit cannot back a refund');
        $applications = self::rows($this->db, "SELECT * FROM payment_transaction
            WHERE TIPUS_MOVIMENT='COMPENSATION' AND ESTAT='CONFIRMED'
            AND (PROVIDER_REF=? OR PROVIDER_REF=CONCAT('COMP|',SHA2(CONCAT(?,'|',IDEMPOTENCY_KEY),256)))
            ORDER BY ID FOR UPDATE", [$uuid, $uuid]);
        $spent = 0;
        foreach ($applications as $payment) {
            if (!CreditCompensationReceiptIdentity::matches($payment, $uuid)) throw SifException::conflict('Monetary credit application identity is inconsistent');
            $spent += RefundRegistrationSourceResolver::cents($payment['IMPORT']);
        }
        $refundRows = self::rows($this->db, "SELECT CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='REFUND_CREDIT_CONSUMPTION'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.consumption.uuid_credit'))=? ORDER BY ID FOR UPDATE", [$uuid]);
        $seen = [];
        foreach ($refundRows as $row) {
            try { $stored = json_decode($row['CHANGESET_JSON'], true, 32, JSON_THROW_ON_ERROR); }
            catch (\Throwable) { throw SifException::conflict('Monetary credit refund ledger is malformed'); }
            $record = $stored['consumption'] ?? null;
            if (($stored['schema_version'] ?? null) !== 1 || !is_array($record) || ($record['uuid_credit'] ?? null) !== $uuid
                || !is_string($stored['sha256'] ?? null) || !hash_equals($stored['sha256'], (new RefundRegistrationJournal())->hash($record))
                || isset($seen[$record['case_id'] ?? ''])) throw SifException::conflict('Monetary credit refund ledger is inconsistent');
            $seen[$record['case_id']] = true;
            $amount = RefundRegistrationSourceResolver::cents($record['amount']);
            $refund = $this->payment($record['uuid_payment']);
            if ($amount < 1 || $refund['TIPUS_MOVIMENT'] !== 'REFUND' || $refund['ESTAT'] !== 'CONFIRMED'
                || $amount > RefundRegistrationSourceResolver::cents($refund['IMPORT'])
                || RefundRegistrationSourceResolver::cents($record['before_available']) - RefundRegistrationSourceResolver::cents($record['after_available']) !== $amount) {
                throw SifException::conflict('Monetary credit refund consumption has no confirmed economic effect');
            }
            $spent += $amount;
        }
        $available = RefundRegistrationSourceResolver::cents($credit['IMPORT_DISPONIBLE']);
        if ($spent > $original || ($checkAvailable && $available > $original - $spent)) {
            throw SifException::conflict('Monetary credit applications and cash refunds exceed its original backing');
        }
        $this->credits[$uuid] = ['credit' => $credit, 'backing' => $backing, 'applications' => $applications, 'refunds' => $refundRows];
    }

    private function remaining(array $source): int
    {
        $this->assertNode($source, 0);
        $rows = self::rows($this->db, "SELECT p.IMPORT FROM enrollment_fund_movement_provenance p
            JOIN enrollment_fund_movement c ON c.UUID_MOVEMENT=p.UUID_MOVEMENT
            WHERE p.UUID_SOURCE_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES'
            AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.MOVEMENT_TYPE='REVERSAL'
                AND r.REVERSES_UUID_MOVEMENT=c.UUID_MOVEMENT) ORDER BY p.ID FOR UPDATE", [$source['UUID_MOVEMENT']]);
        $spent = array_sum(array_map(static fn ($r) => RefundRegistrationSourceResolver::cents($r['IMPORT']), $rows));
        $remaining = RefundRegistrationSourceResolver::cents($source['IMPORT']) - $spent;
        if ($remaining < 0) throw SifException::conflict('Monetary source is consumed beyond its original amount');
        $this->edges['spent:' . $source['UUID_MOVEMENT']] = $rows;
        return $remaining;
    }

    private function assertNode(array $node, int $depth): void
    {
        if ($depth > 32 || count($this->nodes) > 2000) throw SifException::conflict('Monetary lineage requires a bounded manual review');
        if ((int) ($node['ID'] ?? 0) < 1 || ($node['CURRENCY'] ?? null) !== 'EUR'
            || RefundRegistrationSourceResolver::cents($node['IMPORT'] ?? null) < 1) throw SifException::conflict('Invalid monetary lineage movement');
        $reversed = self::rows($this->db, "SELECT UUID_MOVEMENT FROM enrollment_fund_movement
            WHERE MOVEMENT_TYPE='REVERSAL' AND REVERSES_UUID_MOVEMENT=? FOR UPDATE", [$node['UUID_MOVEMENT']]);
        if ($reversed !== []) throw SifException::conflict('Monetary lineage contains a reversed movement');
        $this->nodes[$node['UUID_MOVEMENT']] = $node;
    }

    private function payment(string $uuid): array
    {
        if (!isset($this->payments[$uuid])) {
            $row = self::one($this->db, 'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE', [$uuid]);
            if ($row === null) throw SifException::conflict('Monetary lineage payment is missing');
            $this->payments[$uuid] = $row;
        }
        return $this->payments[$uuid];
    }

    private function paymentCoverage(array $payment, array $node, string $type): void
    {
        $allocations = self::rows($this->db, 'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA, ID FOR UPDATE', [$payment['UUID_PAYMENT']]);
        $lots = self::rows($this->db, 'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE=? ORDER BY ID,ID_FACTURA_LINIA,UUID_MOVEMENT FOR UPDATE', [$payment['UUID_PAYMENT'], $type]);
        if($type==='COMPENSATION_ALLOCATION'&&$this->part['owner_type']==='HISTORICAL_OBSERVATION'&&$this->recoverCompensation!==null)
            $allocations=HistoricalCompensationFiscalAttribution::allocationRecovery($this->db,$payment,$lots,$allocations,$this->recoverCompensation)['rows'];
        if($type==='COMPENSATION_ALLOCATION'&&$this->part['owner_type']==='HISTORICAL_OBSERVATION'
            &&HistoricalCompensationFiscalAttribution::needsProjection($lots))
            $lots=HistoricalCompensationFiscalAttribution::read($this->db,$payment,$lots,$allocations)['movements'];
        $allocationAmounts = []; $lotAmounts = []; $sum = 0;
        foreach ($allocations as $allocation) {
            $kind = $allocation['TIPUS_ASSIGNACIO'] ?? null;
            if (!is_string($kind) || $kind === '' || mb_strlen($kind, 'UTF-8') > 30
                || ($type === 'COMPENSATION_ALLOCATION' && $kind !== 'CREDIT_COMPENSATION')
                || ($type === 'EXTERNAL_ALLOCATION' && !in_array($kind, ['INVOICE_PAYMENT', 'INSTALLMENT_PAYMENT'], true))) {
                throw SifException::conflict('Historical monetary allocation type requires explicit reconciliation');
            }
            $amount = RefundRegistrationSourceResolver::cents($allocation['IMPORT_ASSIGNAT']); $sum += $amount;
            $allocationAmounts[$allocation['UUID_FACTURA']] = ($allocationAmounts[$allocation['UUID_FACTURA']] ?? 0) + $amount;
        }
        foreach ($lots as $lot) {
            if ($lot['CURRENCY'] !== 'EUR') throw SifException::conflict('Monetary payment lot currency is inconsistent');
            $lotAmounts[$lot['UUID_FACTURA']] = ($lotAmounts[$lot['UUID_FACTURA']] ?? 0) + RefundRegistrationSourceResolver::cents($lot['IMPORT']);
        }
        if ($sum > RefundRegistrationSourceResolver::cents($payment['IMPORT'])) throw SifException::conflict('Monetary payment allocations exceed their receipt');
        foreach ($lotAmounts as $invoice => $amount) {
            if ($amount > ($allocationAmounts[$invoice] ?? 0)) throw SifException::conflict('Monetary payment lots exceed their invoice allocation');
        }
        if (($lotAmounts[$node['UUID_FACTURA']] ?? 0) < RefundRegistrationSourceResolver::cents($node['IMPORT'])) {
            throw SifException::conflict('Monetary source lot is not covered by its payment invoice');
        }
        $this->edges['payment:' . $payment['UUID_PAYMENT']] = ['allocations' => $allocations, 'lots' => $lots];
    }

    private function invoice(string $uuid): void
    {
        if (isset($this->invoices[$uuid])) return;
        $invoice = self::one($this->db, 'SELECT UUID_FACTURA, NUM_VISIBLE, TOTAL, ESTAT_FACTURA, DATA_EMISSIO FROM factura WHERE UUID_FACTURA=? FOR UPDATE', [$uuid]);
        if ($invoice === null || !in_array($invoice['ESTAT_FACTURA'], ['ISSUED', 'RECTIFIED'], true)
            || empty($invoice['NUM_VISIBLE']) || empty($invoice['DATA_EMISSIO'])) throw SifException::conflict('Monetary lineage invoice requires reconciliation');
        $this->invoices[$uuid] = $invoice;
        $refunds = self::rows($this->db, "SELECT pt.UUID_PAYMENT, pa.IMPORT_ASSIGNAT
            FROM payment_transaction pt JOIN payment_allocation pa ON pa.UUID_PAYMENT=pt.UUID_PAYMENT
            WHERE pa.UUID_FACTURA=? AND pt.TIPUS_MOVIMENT='REFUND' AND pt.ESTAT='CONFIRMED'
            ORDER BY pt.ID,pa.ID FOR UPDATE", [$uuid]);
        $expected = [];
        foreach ($refunds as $refund) {
            if ($refund['UUID_PAYMENT'] === $this->ignoreRefundPayment) continue;
            $expected[$refund['UUID_PAYMENT']] = ($expected[$refund['UUID_PAYMENT']] ?? 0) + RefundRegistrationSourceResolver::cents($refund['IMPORT_ASSIGNAT']);
        }
        foreach ($expected as $paymentUuid => $amount) {
            $exits = self::rows($this->db, "SELECT * FROM enrollment_fund_movement
                WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='REFUND_EXIT' ORDER BY ID FOR UPDATE", [$paymentUuid]);
            $covered = 0;
            if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($this->db,$uuid)!==null){
                $a=Uc004MultilinePaymentOwner::previousAccount($this->db,$uuid)
                    ??\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($this->db,$uuid);
                foreach($a['events'] as $event)if($event['uuid']===$paymentUuid&&$event['kind']==='REFUND'){
                    foreach($event['refunds'] as $part)if(str_starts_with($part['target'],'E:'))$covered+=$part['amount'];
                }
            }
            foreach ($exits as $exit) {
                if ($exit['UUID_FACTURA'] !== $uuid) continue;
                $this->assertNode($exit, 0);
                $this->historicalExitAttribution($exit);
                $covered += RefundRegistrationSourceResolver::cents($exit['IMPORT']);
            }
            $records = self::rows($this->db, "SELECT CHANGESET_JSON FROM sif_audit_event
                WHERE RESOURCE_TYPE='REFUND_CREDIT_CONSUMPTION'
                AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.consumption.uuid_payment'))=?
                AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.consumption.uuid_factura'))=? ORDER BY ID FOR UPDATE", [$paymentUuid, $uuid]);
            foreach ($records as $row) {
                try { $stored = json_decode($row['CHANGESET_JSON'], true, 32, JSON_THROW_ON_ERROR); }
                catch (\Throwable) { throw SifException::conflict('Historical refund consumption proof is malformed'); }
                $record = $stored['consumption'] ?? null;
                if (($stored['schema_version'] ?? null) !== 1 || !is_array($record) || !is_string($stored['sha256'] ?? null)
                    || !hash_equals($stored['sha256'], (new RefundRegistrationJournal())->hash($record))
                    || $record['uuid_payment'] !== $paymentUuid || $record['uuid_factura'] !== $uuid) {
                    throw SifException::conflict('Historical refund consumption proof is inconsistent');
                }
                $covered += RefundRegistrationSourceResolver::cents($record['amount']);
            }
            if ($covered !== $amount) throw SifException::conflict('Existing refund has incomplete source attribution; reconcile it before registering another return');
        }
        $this->edges['invoice-refunds:' . $uuid] = $refunds;
    }

    private function historicalExitAttribution(array $exit): void
    {
        $edges = self::rows($this->db, "SELECT * FROM enrollment_fund_movement_provenance
            WHERE UUID_MOVEMENT=? AND RELATION_TYPE='CONSUMES' ORDER BY ORDRE,ID FOR UPDATE", [$exit['UUID_MOVEMENT']]);
        $sum = 0; $seen = [];
        foreach ($edges as $edge) {
            $source = self::one($this->db, 'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE', [$edge['UUID_SOURCE_MOVEMENT']]);
            if($source!==null&&$this->part['owner_type']==='HISTORICAL_OBSERVATION')
                $source=HistoricalCompensationFiscalAttribution::contextual($this->db,$source);
            $sourceScope = $source !== null && $source['MOVEMENT_TYPE'] === 'INTERNAL_TRANSFER'
                ? $this->transferScopes($source, false)['destination_invoice'] : ($source['UUID_FACTURA'] ?? null);
            if ($source === null || isset($seen[$source['UUID_MOVEMENT']])
                || (int) $source['ID'] >= (int) $exit['ID'] || (int) $source['ID_INSC_DESTI'] !== (int) $exit['ID_INSC_ORIGEN']
                || $sourceScope !== $exit['UUID_FACTURA']
                || !in_array($source['MOVEMENT_TYPE'], ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION', 'INTERNAL_TRANSFER'], true)
                || RefundRegistrationSourceResolver::cents($edge['IMPORT']) < 1) {
                throw SifException::conflict('Historical refund provenance is incomplete or outside its source invoice');
            }
            $this->remaining($source);
            $seen[$source['UUID_MOVEMENT']] = true;
            $sum += RefundRegistrationSourceResolver::cents($edge['IMPORT']);
        }
        if ($sum !== RefundRegistrationSourceResolver::cents($exit['IMPORT'])) throw SifException::conflict('Historical refund provenance requires reconciliation');
    }

    private function snapshot(): array
    {
        foreach (['nodes', 'payments', 'credits', 'edges', 'invoices', 'courseChangeBindings', 'cancellationBindings'] as $field) ksort($this->$field, SORT_STRING);
        $bindingHashes = [];
        foreach ($this->courseChangeBindings as $identity => $binding) $bindingHashes['UC071|' . $identity] = $binding['binding_hash'];
        foreach ($this->cancellationBindings as $identity => $binding) $bindingHashes['CANCELLATION|' . $identity] = $binding['binding_hash'];
        ksort($bindingHashes, SORT_STRING);
        return ['movements' => $this->nodes, 'payments' => $this->payments, 'credits' => $this->credits,
            'provenance' => $this->edges, 'invoices' => $this->invoices, 'course_change_bindings' => $this->courseChangeBindings,
            'cancellation_bindings' => $this->cancellationBindings,
            'binding_hashes' => $bindingHashes];
    }

    /** Virtual scopes come from immutable producer records; the shared ledger row remains untouched. */
    private function transferScopes(array $node, bool $recordBinding = true): array
    {
        $source = $node['SOURCE_UUID_FACTURA'] ?? null;
        $destination = $node['DESTINATION_UUID_FACTURA'] ?? null;
        if (is_string($source) && $source !== '' && is_string($destination) && $destination !== '') {
            return ['source_invoice' => $source, 'destination_invoice' => $destination];
        }
        if ($source !== null || $destination !== null) throw SifException::conflict('Historical transfer has partial invoice scopes');
        $key = (string) ($node['IDEMPOTENCY_KEY'] ?? '');
        $cancellation = str_starts_with($key, 'CANCEL|') && str_ends_with($key, '|COMPENSATE');
        if ($cancellation) $binding = (new RefundRegistrationCancellationBinding($this->db))->resolveTransfer($node);
        elseif (str_starts_with($key, 'UC071|') && str_ends_with($key, '|REALLOCATE')) {
            $binding = (new RefundRegistrationCourseChangeBinding($this->db))->resolveTransfer($node);
        } else throw SifException::conflict('Unscoped transfer has no supported authoritative producer binding');
        if ($binding['source_enrollment_id'] !== (int) $node['ID_INSC_ORIGEN']
            || $binding['destination_enrollment_id'] !== (int) $node['ID_INSC_DESTI']) {
            throw SifException::conflict('Legacy transfer binding has inconsistent enrollments');
        }
        if ($recordBinding) {
            if ($cancellation) $this->cancellationBindings['transfer:' . $node['UUID_MOVEMENT']] = $binding;
            else $this->courseChangeBindings['transfer:' . $node['UUID_MOVEMENT']] = $binding;
        }
        return $binding;
    }

    private function legacyCreditSource(array $credit): RefundRegistrationCourseChangeBinding|RefundRegistrationCancellationBinding
    {
        return match ($credit['SOURCE_TYPE'] ?? null) {
            'COURSE_CHANGE' => new RefundRegistrationCourseChangeBinding($this->db),
            'CANCELLATION' => new RefundRegistrationCancellationBinding($this->db),
            default => throw SifException::conflict('Legacy credit has no supported authoritative producer binding'),
        };
    }

    private function rememberCreditBinding(array $credit, array $binding): void
    {
        $identity = 'credit:' . $credit['UUID_CREDIT'];
        if ($credit['SOURCE_TYPE'] === 'CANCELLATION') $this->cancellationBindings[$identity] = $binding;
        else $this->courseChangeBindings[$identity] = $binding;
    }

    private function assertAuthorization(): void
    {
        if ($this->ownershipConflict || $this->roots === []
            || array_diff(array_keys($this->roots), $this->part['origin_payment_uuids']) !== []) {
            throw SifException::conflict('Monetary lineage includes another owner or an original receipt not covered by the signed source plan');
        }
        foreach ($this->legacyCreditOwners as $credit) {
            // Economic lineage alone never proves ownership of a legacy BILLING_PARTY credit.
            $binding = $this->legacyCreditSource($credit)->resolveCredit($credit, $this->part);
            if ($binding['owner_type'] !== $this->part['owner_type'] || $binding['owner_ref'] !== $this->part['owner_ref']) {
                throw SifException::conflict('Legacy monetary credit does not match the signed ownership binding');
            }
            $this->rememberCreditBinding($credit, $binding);
        }
    }
    private static function rows(PDO $db,string $sql,array $args=[]):array
    {
        return array_map([\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::class,'stableRow'], RefundRegistrationSql::rows($db,\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::sql($db,$sql),$args));
    }
    private static function one(PDO $db,string $sql,array $args=[]):?array
    {
        $row=RefundRegistrationSql::one($db,\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::sql($db,$sql),$args);
        return $row===null?null:\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::stableRow($row);
    }

}

