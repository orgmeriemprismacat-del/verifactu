<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\EnrollmentCancellationEventRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\OperationalEventRepository;

final class EnrollmentCancellationExecutionService
{
    public function __construct(
        private \PDO $db,
        private EnrollmentCancellationCaseRepository $cases,
        private InvoiceReadRepository $invoices,
        private EnrollmentFundMovementRepository $funds,
        private EnrollmentCancellationDecisionValidator $validator,
        private EnrollmentCancellationSnapshotService $snapshots,
        private EnrollmentCancellationFundReconciliationService $fundReconciliation,
        private ManualRefundService $refunds,
        private CreditBalanceService $credits,
        private FiscalCorrectionDecisionRepository $fiscalDecisions,
        private OperationalEventRepository $operations,
        private EnrollmentCancellationEventRepository $cancellations
    ) {
    }

    public function execute(
        string $requestId,
        string $actorId,
        array $roles,
        array $input,
        ?int $enrollmentScope=null
    ): array {
        if ($this->db->inTransaction()) {
            throw new \LogicException('Use executeInTransaction when the caller owns the transaction');
        }

        // The case lock, live snapshot, fallback reconciliation and all effects
        // must share one transaction, including standalone callers.
        return (new TransactionRunner($this->db))->run(
            fn (): array => $this->executeInTransaction($requestId, $actorId, $roles, $input,$enrollmentScope)
        );
    }

    /** The caller owns BEGIN/COMMIT/ROLLBACK, including any audit terminal. */
    public function executeInTransaction(
        string $requestId,
        string $actorId,
        array $roles,
        array $input,
        ?int $enrollmentScope=null
    ): array {
        if (!$this->db->inTransaction()) {
            throw new \LogicException('Economic command requires an active transaction');
        }
        return $this->executeCommand($requestId, $actorId, $roles, $input, true,$enrollmentScope);
    }

    /**
     * DEV only. The approval reader is server-side and must lock the authorised
     * WEB intent and its fiscal evidence. Never pass a browser payload here.
     */
    public function applyTransitional(
        string $requestId, string $actorId, string $actorName, \PDO $web, int $enrollment,
        \Closure $approval, \Closure $obligation, \Closure $ownership
    ): array {
        if ($web===$this->db || $web->inTransaction() || $this->db->inTransaction()
            || !TransitionalBusinessRuntime::individualCancellation() || getenv('SIF_CANCELLATION_2008_PAID')!=='1') {
            throw new \LogicException('Independent DEV connections required');
        }
        // Serialize with the modal before acquiring SIF row locks. WEB is
        // read-only throughout; only the SIF transaction commits effects.
        if ($enrollment<=0 || $web->getAttribute(\PDO::ATTR_ERRMODE)!==\PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Invalid WEB connection or enrollment');
        }
        $lock='intra-cancel-2008:'.$enrollment;
        $stmt=$web->prepare('SELECT GET_LOCK(?,2)');
        $stmt->execute([$lock]);
        if ((int)$stmt->fetchColumn()!==1) throw SifException::conflict('Cancellation already in progress');
        try {
            if (!$web->beginTransaction()) throw new \LogicException('WEB lock transaction failed');
            $reader=new EnrollmentCancellationWebApproval($web,$enrollment,$approval,$obligation,$ownership);
            return $this->applyLocked($requestId,$actorId,$actorName,$enrollment,[$reader,'read'],[$reader,'evidence']);
        } finally {
            try {
                if ($web->inTransaction()) $web->rollBack();
            } finally {
                $web->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
            }
        }
    }

    /**
     * The reservation is a commitment only. Neither a settled return nor
     * a new credit is recorded. Keep the audit snapshots free of WEB notes,
     * names, addresses and receipt evidence.
     */
    private function recordTransitionalEvents(array $case, array $decision, array $result): array
    {
        $when=(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s');
        $id=(int)$case['ENROLLMENT_ID'];
        $request=$case['REQUEST_ID'];
        $role=$this->firstRole(explode(',',(string)$case['ACTOR_ROLES']));
        if ($role===null || $case['CORRELATION_ID']!=='CANCELLATION|'.$request) {
            throw SifException::conflict('Missing approved cancellation audit identity');
        }
        $uuid=$this->operations->append($this->db,[
            'operation_type'=>'ENROLLMENT_CANCELLATION','source_type'=>'INSCRIPCIO','source_id'=>(string)$id,
            'uuid_factura'=>$decision['uuid_original'],'uuid_payment'=>null,
            'fiscal_impact'=>$decision['fiscal_action'],'economic_impact'=>$decision['economic_action'],
            'status'=>'COMPLETED','reason_code'=>$case['REASON_CODE'],
            'before_snapshot'=>EnrollmentCancellationReservation::auditSource($case,$decision),
            'after_snapshot'=>EnrollmentCancellationReservation::auditSnapshot($decision,$result),
            'actor_type'=>'INTERNAL_USER','actor_id'=>$case['ACTOR_ID'],'actor_role'=>$role,
            'source_channel'=>'INTRANET','correlation_id'=>$case['CORRELATION_ID'],'occurred_at'=>$when,
        ]);
        $event=$this->cancellations->append($this->db,[
            'uuid_operational_event'=>$uuid,'enrollment_id'=>$id,'cancellation_reason'=>$case['REASON_CODE'],
            'effective_at'=>$when,'economic_decision'=>$decision['economic_action'],
            'return_amount'=>'0.00','credit_amount'=>'0.00','fiscal_decision'=>$decision['fiscal_action'],
            'uuid_rectifying_invoice'=>$decision['uuid_rectifying_invoice'],
            'uuid_refund_payment'=>null,'uuid_credit'=>null,
        ]);
        if (empty($event['UUID_CANCELLATION']) || $event['UUID_OPERATIONAL_EVENT']!==$uuid
            || (int)$event['ENROLLMENT_ID']!==$id) {
            throw SifException::conflict('Invalid cancellation audit link');
        }
        return $result+['uuid_operational_event'=>$uuid,'uuid_cancellation'=>$event['UUID_CANCELLATION']];
    }

    private function applyLocked(
        string $requestId, string $actorId, string $actorName, int $enrollment, callable $readApproval,
        callable $commercialEvidence
    ): array {
        if (!TransitionalBusinessRuntime::individualCancellation() || getenv('SIF_CANCELLATION_2008_PAID') !== '1'
            || $this->db->inTransaction()) {
            throw new \LogicException('Paid cancellation requires a dedicated DEV transaction');
        }
        return (new TransactionRunner($this->db))->run(function () use (
            $requestId, $actorId, $actorName, $enrollment, $readApproval, $commercialEvidence
        ): array {
            $this->cases->lockTransitionalScope($this->db,$enrollment,$requestId);
            $case = $this->cases->findByRequestId($this->db, $requestId, true);
            if (!$case || $actorId === '' || $case['ACTOR_ID'] !== $actorId
                || (int)$case['ENROLLMENT_ID']!==$enrollment) {
                throw SifException::conflict('Invalid cancellation owner');
            }
            $finalEvent=($case['REASON_CODE']??null)==='UC012_FINAL'
                ?FinalDebtClaimExecution::requireCancellationBinding($this->db,$case):null;
            $id = (int)$case['ENROLLMENT_ID'];
            $approval = $readApproval($this->db, $requestId, $id, $actorId);
            if ($finalEvent!==null) FinalDebtClaimExecution::assertTransitionalApproval($finalEvent,$approval);
            elseif (array_key_exists('final_ticket',$approval)) throw SifException::conflict('FINAL intent requires its bound UC006 case');
            $input = $approval['decision'] ?? [];
            $fiscal = $approval['fiscal'] ?? [];
            $parts = $approval['parts'] ?? null;
            $reason = $input['reason'] ?? '';
            if (!is_array($parts) || !is_array($input) || !is_array($fiscal)
                || array_diff(['choice','paid','refund','keep','hold','tutor_hash'],array_keys($input))
                || array_diff(['fiscal_action','classification_event_uuid','uuid_original','uuid_rectifying_invoice'],array_keys($fiscal))
                || ($input['tutor_hash']!==null && !preg_match('/^[a-f0-9]{64}$/D',$input['tutor_hash']))
                || !is_string($reason) || trim($reason)==='' || mb_strlen($reason)>80
                || !is_bool($input['skip'] ?? null)
                || ($input['request_id'] ?? null) !== $requestId || ($input['enrollment_id'] ?? null) !== $id
                || ($input['snapshot_hash'] ?? null) !== $case['SNAPSHOT_HASH']
                || ($fiscal['request_id'] ?? null) !== $requestId
                || !preg_match('/^[a-f0-9]{64}$/D', $input['input_hash'] ?? '')
                || !preg_match('/^[a-f0-9]{64}$/D', $input['source_hash'] ?? '')) {
                throw SifException::conflict('Incomplete approved cancellation');
            }
            ksort($parts, SORT_STRING);
            $grants=$approval['grants']??[];
            usort($grants,static fn(array $a,array $b):int=>strcmp($a['actor_id'],$b['actor_id']));
            $decision = [
                'release_hash'=>$approval['release_hash'],
                'authority_hash'=>$this->hash([$approval['direct_receipt_scope']??$approval['owner_key'],$approval['idpag'],$approval['price_cents'],$approval['state'],$grants]),
                'mode'=>'INTRA_2008','administrative_reason'=>$reason,'economic_action'=>$input['choice'],
                'paid'=>$input['paid'],'refund'=>$input['refund'],'keep'=>$input['keep'],'hold'=>$input['hold'],
                'skip'=>$input['skip'],'tutor_hash'=>$input['tutor_hash'] ?? null,
                'input_hash'=>$input['input_hash'],'source_hash'=>$input['source_hash'],
                'parts_hash'=>$this->hash($parts),'fiscal_action'=>$fiscal['fiscal_action'],
                'classification_event_uuid'=>$fiscal['classification_event_uuid'],
                'uuid_original'=>$fiscal['uuid_original'],'uuid_rectifying_invoice'=>$fiscal['uuid_rectifying_invoice'],
            ];
            // Keep the actual signed accreditation identity in the durable
            // decision; never change the original request/operator identity.
            if (($approval['historical_receipts']??false)===true) {
                if($input['choice']!=='REVIEW'||$input['paid']<=0||$input['hold']!==$input['paid']
                    ||isset($approval['direct_receipt_scope']))throw SifException::conflict('Invalid historical cancellation hold');
                $decision['historical_receipts']=true;
            }
            if (array_key_exists('accredited_by',$approval)) {
                if (!EnrollmentCancellationRouteAuthority::validActor($approval['accredited_by']))
                    throw SifException::conflict('Invalid cancellation accreditor');
                $decision['accredited_by']=$approval['accredited_by'];
            }
            if ($input['paid']===0) {
                self::unpaidFiscalIdentity($fiscal);
                $decision['obligation_disposition']='UNCHANGED';
                $decision['price_cents']=$approval['price_cents'];
            } else {
                $coverage=self::paidFiscalCoverage($fiscal,$approval['release']??[]);
                if (count($coverage)>1) $decision['fiscal_coverage']=$coverage;
                $amounts=self::approvedRectificationAmounts($fiscal,$approval['release']??[],$coverage);
                if ($amounts!==[]) $decision['rectification_amounts']=$amounts;
                if (($approval['protected_cents']??0)>0) {
                    $decision['obligation_disposition']='RETAINED';
                    $decision['price_cents']=$approval['price_cents'];
                    $decision['protected_cents']=$approval['protected_cents'];
                }
            }
            if ($case['STATE'] !== 'DECISION_REQUIRED') {
                $stored = $this->decode((string)($case['DECISION_JSON'] ?? ''));
                $result = $this->decode((string)($case['RESULT_JSON'] ?? ''));
                if (!in_array($case['STATE'], ['ECONOMIC_FISCAL_APPLIED','ACADEMIC_APPLIED',
                    'ACADEMIC_REVIEW_REQUIRED','COMMUNICATION_QUEUED','COMPLETED'], true)
                    || !hash_equals((string)$case['DECISION_HASH'], $this->hash($decision))
                    || !EnrollmentCancellationReservation::traceMatches($this->db,$case,$decision,$result)
                    || $stored != $decision || !array_key_exists('reservation_id', $result)
                    || $result['reservation_id'] !== (in_array($decision['economic_action'],['KEEP','NO_PAYMENT'],true) ? null : $case['UUID_CASE'])) {
                    throw SifException::conflict('Cancellation already has a different decision');
                }
                return ['state'=>$case['STATE'],'reservation_id'=>$result['reservation_id'],'reused'=>true];
            }
            $reservation = $this->reserveTransitionalInTransaction(
                $requestId, $actorId, $actorName, static fn()=>$approval, $commercialEvidence
            );
            $result = ['reservation_id'=>$reservation,'refund_confirmed'=>false,
                'remaining_enrollment_funds'=>number_format($input['paid']/100,2,'.',''),
                'fiscal'=>['status'=>'RESOLVED','action'=>$decision['fiscal_action'],
                    'uuid_rectifying_invoice'=>$decision['uuid_rectifying_invoice']]];
            if (isset($decision['fiscal_coverage'])) $result['fiscal']['coverage']=$decision['fiscal_coverage'];
            if (isset($decision['rectification_amounts'])) $result['fiscal']['rectification_amounts']=$decision['rectification_amounts'];
            $result=$this->recordTransitionalEvents($case,$decision,$result);
            if (!EnrollmentCancellationReservation::traceMatches($this->db,$case,$decision,$result)) {
                throw SifException::conflict('Cancellation audit could not be verified');
            }
            $saved = $this->cases->recordDecision($this->db,$requestId,$decision,$result,false);
            if ($saved['STATE'] !== 'ECONOMIC_FISCAL_APPLIED'
                || !hash_equals($this->hash($decision),(string)$saved['DECISION_HASH'])
                || $this->decode((string)$saved['RESULT_JSON']) != $result) {
                throw SifException::conflict('Cancellation decision persistence failed');
            }
            return ['state'=>$saved['STATE'],'reservation_id'=>$reservation,'reused'=>false];
        });
    }

    /** A multi-invoice plan explicitly identifies every fiscal cause. The
     * independent release must bind that exact deterministic list. The legacy
     * scalar links are retained as the first (primary audit anchor). Tuples
     * [original, rectifying, classification] survive MySQL JSON normalization.
     * Single-root approvals keep their historical decision and release hashes. */
    public static function approvedFiscalCoverage(array $fiscal,array $release): array
    {
        $primary=[$fiscal['uuid_original']??null,$fiscal['uuid_rectifying_invoice']??null,$fiscal['classification_event_uuid']??null];
        $multi=array_key_exists('coverage',$fiscal);
        $entries=$multi?$fiscal['coverage']:[$primary];
        if (!is_array($entries) || !array_is_list($entries) || count($entries)<($multi?2:1) || count($entries)>49)
            throw SifException::conflict('Invalid cancellation fiscal coverage');
        $roots=[];$rectifications=[];$classifications=[];
        foreach ($entries as $entry) {
            if (!is_array($entry) || !array_is_list($entry) || count($entry)!==3)
                throw SifException::conflict('Incomplete cancellation fiscal coverage');
            foreach ($entry as $ref) if (!is_string($ref) || $ref==='' || strlen($ref)>120 || preg_match('/[\x00-\x20]/',$ref))
                throw SifException::conflict('Invalid cancellation fiscal identity');
            [$original,$rectifying,$classification]=$entry;
            if ($original===$rectifying || isset($roots[$original]) || isset($rectifications[$rectifying])
                || isset($classifications[$classification]))
                throw SifException::conflict('Duplicate cancellation fiscal cause');
            $roots[$original]=true;$rectifications[$rectifying]=true;$classifications[$classification]=true;
        }
        if (array_intersect_key($roots,$rectifications)) throw SifException::conflict('Overlapping cancellation invoice families');
        usort($entries,static fn(array $a,array $b):int=>strcmp($a[0],$b[0]));
        if ($entries[0]!==$primary || ($multi
            ? ($release['fiscal_coverage_hash']??null)!==hash('sha256',json_encode($entries,JSON_THROW_ON_ERROR))
            : array_key_exists('fiscal_coverage_hash',$release)))
            throw SifException::conflict('Cancellation release does not match fiscal coverage');
        return $entries;
    }

    /** No fiscal effect is only consumed for an explicit KEEP of all
     * receipts with the entire verified original obligation protected.
     * No inference of fiscal treatment from the economic choice. */
    public static function paidFiscalCoverage(array $fiscal,array $release): array
    {
        if (($fiscal['fiscal_action']??null)==='NO_FISCAL_EFFECT') {
            self::unpaidFiscalIdentity($fiscal);
            if (array_key_exists('fiscal_coverage_hash',$release))
                throw SifException::conflict('Unexpected fiscal coverage');
            return [[$fiscal['uuid_original'],null,$fiscal['classification_event_uuid']]];
        }
        return self::approvedFiscalCoverage($fiscal,$release);
    }

    /**
     * Explicit fiscal amounts for reconciled individual rectifications by
     * differences. The independently signed plan binds amounts per original
     * and the exact existing fiscal cause, not the requested refund amount.
     * Missing extension retains the previous full-rectification requirement.
     */
    public static function approvedRectificationAmounts(array $fiscal,array $release,array $coverage): array
    {
        if (!array_key_exists('rectification_amounts',$fiscal)) {
            if (array_key_exists('rectification_amounts_hash',$release))
                throw SifException::conflict('Unexpected cancellation rectification amounts');
            return [];
        }
        $amounts=$fiscal['rectification_amounts'];
        if (($fiscal['fiscal_action']??null)!=='RECTIFICATION_COMPLETED' || !is_array($amounts)
            || !array_is_list($amounts) || count($amounts)!==count($coverage))
            throw SifException::conflict('Incomplete approved rectification amounts');
        foreach ($amounts as $entry) {
            if (!is_array($entry) || !array_is_list($entry) || count($entry)!==2
                || !is_string($entry[0]) || !is_int($entry[1]) || $entry[1]<=0 || $entry[1]>999999999999)
                throw SifException::conflict('Invalid approved rectification amount');
        }
        usort($amounts,static fn(array $a,array $b):int=>strcmp($a[0],$b[0]));
        if (array_column($amounts,0)!==array_column($coverage,0)
            || ($release['rectification_amounts_hash']??null)!==hash('sha256',json_encode($amounts,JSON_THROW_ON_ERROR)))
            throw SifException::conflict('Rectification amount approval does not match fiscal coverage');
        return $amounts;
    }

    /**
     * Trusted DEV approval coordinator only, never route HTTP decision fields here.
     * Each exclusive original requires a linked rectification by differences
     * for the whole original or explicitly approved exact fiscal amount.
     * For partial payment the originals can cover the received fractions or
     * the entire original obligation. Retention/release is independently approved.
     * The owner supplies a locked causal approval, persists the result with it
     * and rolls back on any exception. No academic ACK or monetary movement.
     */
    private function reserveTransitionalInTransaction(
        string $requestId, string $actorId, string $actorName, callable $readApproval,
        callable $commercialEvidence
    ): ?string {
        if (!TransitionalBusinessRuntime::individualCancellation() || !$this->db->inTransaction()) {
            throw new \LogicException('DEV cancellation transaction required');
        }
        $case = $this->cases->findByRequestId($this->db, $requestId, true);
        if (!$case || $case['STATE'] !== 'DECISION_REQUIRED' || $case['ACTOR_ID'] !== $actorId) {
            throw SifException::conflict('Cancellation case unavailable for reservation');
        }
        $id = (int)$case['ENROLLMENT_ID'];
        $approval = $readApproval($this->db, $requestId, $id, $actorId);
        $live = $this->snapshots->resolve($id);
        $decision = $approval['decision'] ?? [];
        $fiscal = $approval['fiscal'] ?? [];
        $paid=$decision['paid']??null;
        $price=$approval['price_cents']??null;
        if ($paid===0) {
            if (!hash_equals((string)$case['SNAPSHOT_HASH'],$this->hash($live))
                || ($decision['choice']??null)!=='NO_PAYMENT' || ($decision['refund']??null)!==0
                || ($decision['keep']??null)!==0 || ($decision['hold']??null)!==0
                || ($approval['parts']??null)!==[] || ($approval['grants']??null)!==[]
                || ($fiscal['request_id']??null)!==$requestId || !is_int($price) || $price<0
                || !EnrollmentCancellationReservation::unpaidScope($this->db,$live,$id,$fiscal,$price)) {
                throw SifException::conflict('Unpaid fiscal cancellation requires reconciliation');
            }
            self::unpaidFiscalIdentity($fiscal);
            $linked=false;
            foreach ($live['invoices']??[] as $document) {
                if (($document['uuid_factura']??null)===($fiscal['uuid_rectifying_invoice']??null)
                    && ($document['enrollment_attribution']??null)==='REVIEW_REQUIRED') $linked=true;
            }
            $this->assertFiscalEvidence($live,$fiscal,$linked);
            return (new EnrollmentCancellationReservation($this->db,$this->cases))->reserveApproved(
                $requestId,$actorId,$actorName,$decision,$approval['display'],[],[],
                static function (): array { throw new \LogicException('Unpaid cancellation cannot consume receipts'); });
        }
        $coverage=self::paidFiscalCoverage($fiscal,$approval['release']??[]);
        $noEffect=($fiscal['fiscal_action']??null)==='NO_FISCAL_EFFECT';
        $amounts=array_column(self::approvedRectificationAmounts($fiscal,$approval['release']??[],$coverage),1,0);
        $protected=$approval['protected_cents']??0;
        if (!is_int($protected) || $protected<0 || ($noEffect && ($protected!==$price
            || ($decision['choice']??null)!=='KEEP')))
            throw SifException::conflict('Unverified cancellation obligation');
        $docCount=count($coverage);
        if (!hash_equals((string)$case['SNAPSHOT_HASH'], $this->hash($live))
            || ($live['enrollment_id'] ?? null) !== $id
            || ($live['fund_source'] ?? null) !== 'ENROLLMENT_FUND_LEDGER'
            || ($live['fund_attribution_review_required'] ?? null) !== false
            || ($live['invoice_count'] ?? null) !== count($coverage)
            || ($live['fiscal_status'] ?? null) !== ($noEffect?'REVIEW_REQUIRED':'RECTIFICATION_PRESENT')
            || !is_int($paid) || $paid<=0 || !is_int($price) || $price<$paid
            || $this->cents($live['available_funds'] ?? '') !== $paid
            || $this->cents($live['net_paid_allocated'] ?? '') !== $paid
            || !in_array($fiscal['fiscal_action']??null,['RECTIFICATION_COMPLETED','NO_FISCAL_EFFECT'],true)
            || ($fiscal['request_id'] ?? null) !== $requestId) {
            throw SifException::conflict('Transitional cancellation requires fiscal and fund reconciliation');
        }
        $roots=[];
        foreach ($live['fiscal_roots']??[] as $root) {
            $uuid=$root['uuid_factura']??'';
            if ($uuid==='' || isset($roots[$uuid])) throw SifException::conflict('Ambiguous cancellation invoice');
            $roots[$uuid]=$root;
        }
        $docs=[];
        foreach ($live['invoices']??[] as $doc) {
            $uuid=$doc['uuid_factura']??'';
            if ($uuid==='' || isset($docs[$uuid])) throw SifException::conflict('Ambiguous cancellation fiscal document');
            $docs[$uuid]=$doc;
        }
        if (count($roots)!==count($coverage) || count($docs)!==($live['related_invoice_count']??null))
            throw SifException::conflict('Incomplete cancellation fiscal coverage');
        $totals=[];$documented=0;$allocated=0;
        foreach ($coverage as $entry) {
            [$original,$rectifying,$event]=$entry;
            $root=$roots[$original]??[];
            $rectification=$noEffect?[]:($docs[$rectifying]??[]);
            $relations=array_column($root['rectifications']??[],null,'UUID_FACTURA_RECTIFICATIVA');
            $relation=$relations[$rectifying]??[];
            $total=$this->cents($root['total']??'');
            $net=$this->cents($root['net_paid']??'');
            $expectedRectification=$amounts[$original]??$total;
            $grouped=($root['enrollment_attribution']??null)==='GROUPED_UC004_MEMBER';
            if($grouped){
                if($noEffect)throw SifException::conflict('Grouped cancellation requires scoped fiscal evidence');
                $effect=GroupedUc004Coverage::cancellationEffect($this->db,$original,$id,$rectifying);
                if($effect['reduction']!==$expectedRectification||$effect['net']!==($root['member_fiscal_net']??null)
                    ||array_diff_key($effect['effects'],$relations)||array_diff_key($relations,$effect['effects']))
                    throw SifException::conflict('Grouped cancellation fiscal effect does not match member');
                foreach($effect['effects'] as $rUuid=>$reduction){
                    $rDoc=$docs[$rUuid]??[];
                    if(($rDoc['total']??null)!=='-'.GroupedUc004Coverage::money($reduction)
                        ||($rDoc['net_paid']??null)!=='0.00'||($rDoc['fiscal_role']??null)!=='RECTIFICATIVE'
                        ||($rDoc['rectifies']??null)!==[$relations[$rUuid]]||!empty($rDoc['rectifications']))
                        throw SifException::conflict('Incomplete grouped member fiscal history');
                }
                $docCount+=count($effect['effects']);
            }elseif(!$noEffect){$docCount++;
            }
            $actualRectification=$rectification['total']??null;
            $exactRectification=$noEffect || $grouped || ($expectedRectification<=$total
                && is_string($actualRectification) && str_starts_with($actualRectification,'-')
                && $this->cents(substr($actualRectification,1))===$expectedRectification);
            if ($total<=0 || $net>$total || ($docs[$original]??null)!==$root
                || ($root['fiscal_role']??null)!=='ROOT'
                || (!$grouped&&($root['enrollment_attribution']??null)!=='EXCLUSIVE_OR_SINGLE_ENROLLMENT')
                || !empty($root['rectifies'])
                || ($noEffect ? !empty($root['rectifications']) : ((!$grouped&&count($root['rectifications']??[])!==1)
                || !in_array($relation['MODE_RECTIFICACIO']??null,$grouped?['DIFERENCIES','SUBSTITUCIO']:['DIFERENCIES'],true)
                || ($relation['UUID_FACTURA_RECTIFICADA']??null)!==$original
                || ($relation['UUID_FACTURA_RECTIFICATIVA']??null)!==$rectifying
                || ($rectification['fiscal_role']??null)!=='RECTIFICATIVE'
                || !$exactRectification
                || !in_array($rectification['enrollment_attribution']??null,$grouped?['GROUPED_UC004_MEMBER']:['EXCLUSIVE_OR_SINGLE_ENROLLMENT','REVIEW_REQUIRED'],true)
                || ($rectification['net_paid']??null)!=='0.00'
                || count($rectification['rectifies']??[])!==1
                || ($rectification['rectifies'][0]['UUID_FACTURA_RECTIFICADA']??null)!==$original
                || !empty($rectification['rectifications'])))) {
                throw SifException::conflict('Cancellation fiscal coverage requires review');
            }
            // The invoice-level summary counts distinct enrollment lines.
            // A mixed document can still contain unrelated or unattributed
            // lines; its entire total is not an exclusive cancellation root.
            foreach ($grouped?[]:($noEffect?[$original]:[$original,$rectifying]) as $document) {
                $linkedOriginal=$document===$rectifying&&($rectification['enrollment_attribution']??null)==='REVIEW_REQUIRED'?$original:null;
                if(!EnrollmentCancellationReservation::exclusiveFiscalLines($this->db,$id,$document,$linkedOriginal)
                    &&!(!$noEffect&&$document===$original
                        &&EnrollmentCancellationReservation::discountedOriginalFiscalLines($this->db,$id,$original,$rectifying,$event)))
                    throw SifException::conflict('Cancellation document includes unrelated or unattributed lines');
            }
            $totals[$original]=$net;
            $documented+=$total;$allocated+=$net;
            // Each original has its own existing UC-074 classification and
            // linked rectification. Never classify or emit documents here.
            $this->assertFiscalEvidence(['invoice_count'=>1,'enrollment_id'=>$id,'fiscal_roots'=>[$root]],
                ['fiscal_action'=>$fiscal['fiscal_action'],'uuid_original'=>$original,
                    'uuid_rectifying_invoice'=>$rectifying,'classification_event_uuid'=>$event],
                !$grouped&&!$noEffect&&($rectification['enrollment_attribution']??null)==='REVIEW_REQUIRED');
        }
        if (count($docs)!==$docCount||$allocated!==$paid || !in_array($documented,[$paid,$price],true))
            throw SifException::conflict('Cancellation document totals require reconciliation');
        $directEvidence = static function (\PDO $db, int $enrollment, array $roots, ?int $destination)
            use ($commercialEvidence, $id, $totals,$approval): array {
            if ($destination !== null || $enrollment !== $id || !$roots) {
                throw SifException::conflict('Missing direct cancellation receipt evidence');
            }
            $actual=array_fill_keys(array_keys($totals),0);
            foreach ($roots as $lot => $receipt) {
                $historical=($approval['historical_receipts']??false)===true;
                $invoice=$historical?Cur010HistoricalReceiptEvidence::currentInvoice($lot,$receipt,$id,true):($receipt['uuid_factura']??'');
                $amount=$receipt['remaining_cents']??null;
                if ($invoice===null||!array_key_exists($invoice,$actual) || !is_int($amount) || $amount<=0
                    ||(!$historical&&(($receipt['root_enrollment_id']??null)!==$id||($receipt['root_movement_uuid']??null)!==$lot))) {
                    throw SifException::conflict('Cancellation receipt belongs to a different source');
                }
                $actual[$invoice]+=$amount;
            }
            if ($actual!==$totals) throw SifException::conflict('Cancellation receipt totals differ from each original invoice');
            return $commercialEvidence($db, $enrollment, $roots, null);
        };
        return (new EnrollmentCancellationReservation($this->db, $this->cases))->reserveApproved(
            $requestId, $actorId, $actorName, $decision, $approval['display'],
            $approval['parts'], $approval['grants'], $directEvidence, $protected,$approval['direct_receipt_scope']??null
        );
    }

    private static function unpaidFiscalIdentity(array $fiscal): void
    {
        if (array_key_exists('coverage',$fiscal) || array_key_exists('rectification_amounts',$fiscal)
            || !is_string($fiscal['uuid_original']??null)
            || trim($fiscal['uuid_original'])==='' || !is_string($fiscal['classification_event_uuid']??null)
            || trim($fiscal['classification_event_uuid'])===''
            || !array_key_exists('uuid_rectifying_invoice',$fiscal)
            || !in_array($fiscal['fiscal_action']??null,['NO_FISCAL_EFFECT','RECTIFICATION_COMPLETED'],true)
            || ($fiscal['fiscal_action']==='NO_FISCAL_EFFECT'
                ? $fiscal['uuid_rectifying_invoice']!==null
                : (!is_string($fiscal['uuid_rectifying_invoice']) || trim($fiscal['uuid_rectifying_invoice'])===''))) {
            throw SifException::conflict('Missing unpaid fiscal classification');
        }
    }

    private function executeCommand(
        string $requestId,
        string $actorId,
        array $roles,
        array $input,
        bool $sharedTransaction,
        ?int $enrollmentScope=null
    ): array {
        // The modal's ordinary zero-payment call and the private paid
        // executor share FLOW. The caller supplies the existing enrollment
        // identity: a nonlocking probe before FLOW could establish a stale
        // consistent-read snapshot under MySQL REPEATABLE READ.
        if (TransitionalBusinessRuntime::individualCancellation() && preg_match('/^CANCEL-[a-f0-9]{32}$/D',$requestId)) {
            if ($enrollmentScope===null || $enrollmentScope<=0)
                throw SifException::conflict('Transitional cancellation enrollment scope required');
            $this->cases->lockTransitionalScope($this->db,$enrollmentScope,$requestId);
        }
        $case = $this->cases->findByRequestId($this->db, $requestId, $sharedTransaction);
        if ($case === null || ($enrollmentScope!==null && (int)$case['ENROLLMENT_ID']!==$enrollmentScope)) {
            throw SifException::conflict('Cancellation case not found');
        }
        if ((string) $case['ACTOR_ID'] !== $actorId) {
            throw SifException::forbidden('Cancellation case belongs to another actor');
        }

        if (($case['REASON_CODE']??null)==='UC012_FINAL') {
            $finalEvent=FinalDebtClaimExecution::requireCancellationBinding($this->db,$case);
            $finalPayload=json_decode($finalEvent['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
            if (TransitionalCourseTerms::cents((string)$finalPayload['paid_amount'])!==0
                ||($input['economic_action']??null)!=='NO_RETURN'||($input['fiscal_action']??null)!=='NO_FISCAL_EFFECT'
                ||($input['administrative_reason']??null)!=='Baixa no aprovat i no pagat')
                throw SifException::conflict('FINAL no-payment decision differs');
            $finalSnapshot=$this->decode((string)($case['SNAPSHOT_JSON']??''));
            if (($finalSnapshot['invoice_count']??null)!==0||($finalSnapshot['related_invoice_count']??null)!==0
                ||($finalSnapshot['available_funds']??null)!=='0.00'||($finalSnapshot['net_paid_allocated']??null)!=='0.00'
                ||($finalSnapshot['fund_attribution_review_required']??null)!==false
                ||($finalSnapshot['fund_source']??null)!=='SIF_PAYMENT_ALLOCATION_FALLBACK')
                throw SifException::conflict('FINAL zero-payment fiscal evidence differs');
        }

        if (in_array((string) $case['STATE'], [
            'ECONOMIC_FISCAL_APPLIED',
            'ACADEMIC_REVIEW_REQUIRED',
            'ACADEMIC_APPLIED',
            'COMMUNICATION_QUEUED',
            'COMPLETED',
        ], true)) {
            $snapshot = $this->decode((string) ($case['SNAPSHOT_JSON'] ?? ''));
            $storedDecision = $this->decode((string) ($case['DECISION_JSON'] ?? ''));
            $decisionHash = (string) ($case['DECISION_HASH'] ?? '');
            if ($snapshot === [] || $storedDecision === []
                || preg_match('/^[a-f0-9]{64}$/D', $decisionHash) !== 1
            ) {
                throw SifException::conflict('Cancellation replay evidence is missing or inconsistent');
            }
            // Use the original snapshot: the first execution consumed its funds.
            // MySQL JSON reorders object keys; normalize stored decisions through
            // the validator before comparing their original persisted hash.
            $normalizedStoredDecision = $this->validator->validate($snapshot, $storedDecision);
            $decision = $this->validator->validate($snapshot, $input);
            if (!hash_equals($decisionHash, $this->hash($normalizedStoredDecision))
                || !hash_equals($decisionHash, $this->hash($decision))
            ) {
                throw SifException::conflict('Cancellation request already has a different final decision');
            }

            return [
                'ok' => true,
                'request_id' => $requestId,
                'state' => (string) $case['STATE'],
                'decision' => $normalizedStoredDecision,
                'result' => $this->decode((string) ($case['RESULT_JSON'] ?? '{}')),
                'can_apply_academic' => true,
                'idempotency_reused' => true,
            ];
        }

        $snapshot = $this->decode((string) ($case['SNAPSHOT_JSON'] ?? ''));
        if ($snapshot === []) {
            throw SifException::conflict('Cancellation canonical snapshot is missing');
        }

        $liveSnapshot = $this->snapshots->resolve((int) $case['ENROLLMENT_ID']);
        $liveHash = $this->hash($liveSnapshot);
        if (!hash_equals((string) ($case['SNAPSHOT_HASH'] ?? ''), $liveHash)) {
            throw SifException::conflict(
                'Cancellation economic/fiscal state changed after preview; preview again before executing'
            );
        }

        if (!EnrollmentCancellationPreviewService::sameSnapshot($snapshot,$liveSnapshot)) {
            throw SifException::conflict('Stored cancellation snapshot differs from its canonical projection');
        }
        $snapshot=$liveSnapshot;
        $decision = $this->validator->validate($snapshot, $input);
        $invoiceCount = (int) ($snapshot['invoice_count'] ?? 0);

        if ($decision['requires_review'] === true) {
            $result = [
                'economic' => [],
                'fiscal' => [
                    'status' => 'PENDING',
                    'action' => $decision['fiscal_action'],
                ],
                'can_apply_academic' => false,
            ];
            if (!$sharedTransaction) { $this->db->beginTransaction(); }
            try {
                $case = $this->cases->recordDecision(
                    $this->db,
                    $requestId,
                    $decision,
                    $result,
                    true,
                    $decision['fiscal_reason']
                        ?? $decision['economic_reason']
                        ?? 'Cancellation review required'
                );
                if (!$sharedTransaction) { $this->db->commit(); }
            } catch (\Throwable $exception) {
                if (!$sharedTransaction && $this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $exception;
            }

            return [
                'ok' => true,
                'request_id' => $requestId,
                'state' => (string) $case['STATE'],
                'decision' => $decision,
                'result' => $result,
                'can_apply_academic' => false,
                'idempotency_reused' => false,
            ];
        }

        if ($invoiceCount > 1
            && in_array(
                $decision['economic_action'],
                ['RETURN', 'CREDIT', 'PARTIAL'],
                true
            )
        ) {
            throw SifException::conflict(
                'Multiple enrollment invoices require manual allocation before refund or credit'
            );
        }

        $this->assertFiscalEvidence($snapshot, $decision);

        $invoice = $invoiceCount === 1
            ? (array) ($snapshot['fiscal_roots'][0] ?? [])
            : [];
        $uuidFactura = trim((string) ($invoice['uuid_factura'] ?? ''));
        $correlationId = 'CANCELLATION|' . $requestId;
        $now = (new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Europe/Madrid')
        ))->format('Y-m-d H:i:s');

        $fundReconciliation = null;
        if ((float) ($snapshot['available_funds'] ?? 0) > 0
            && (string) ($snapshot['fund_source'] ?? '')
                === 'SIF_PAYMENT_ALLOCATION_FALLBACK'
        ) {
            $fundReconciliation = $this->fundReconciliation->reconcile(
                (int) $snapshot['enrollment_id'],
                (array) ($snapshot['fiscal_roots'] ?? []),
                $correlationId
            );
            if ($this->cents($fundReconciliation['available_funds'] ?? '0.00')
                !== $this->cents($snapshot['available_funds'] ?? '0.00')
            ) {
                throw SifException::conflict(
                    'Cancellation fund reconciliation changed the canonical available amount'
                );
            }
        }

        $economic = [];
        $refundPaymentUuid = null;
        $creditUuid = null;

        if (!$sharedTransaction) { $this->db->beginTransaction(); }
        try {
            if ((float) $decision['return_amount'] > 0) {
                if ($uuidFactura === '') {
                    throw SifException::conflict(
                        'Refund requires one SIF invoice related to the enrollment'
                    );
                }

                $refund = $this->refunds->registerByUuid(
                    $this->db,
                    $uuidFactura,
                    [
                        'amount' => $decision['return_amount'],
                        'movement_date' =>
                            (string) $decision['refund_movement_date'],
                        'method' => (string) $decision['refund_method'],
                        'reference' =>
                            (string) $decision['refund_reference'],
                        'notes' =>
                            'UC-027/072 cancellation refund confirmed externally',
                        'source_enrollment_id' =>
                            (int) $snapshot['enrollment_id'],
                        'idempotency_key' =>
                            'CANCEL|' . $requestId . '|REFUND',
                        'correlation_id' => $correlationId,
                    ]
                );
                $refundPaymentUuid = (string) (
                    $refund['uuid_payment'] ?? ''
                );
                $economic['refund'] = $refund;
            }

            if ((float) $decision['credit_amount'] > 0) {
                if ($uuidFactura === ''
                    || trim((string) (
                        $invoice['billing_name'] ?? ''
                    )) === ''
                ) {
                    throw SifException::conflict(
                        'Credit balance requires one billed SIF invoice snapshot'
                    );
                }

                $credit = $this->credits->createCreditInTransaction(
                    $this->db,
                    [
                        // The creditor is the canonical billing party, not
                        // automatically the enrolled student.
                        'holder_type' => 'BILLING_PARTY',
                        'holder_name' =>
                            (string) $invoice['billing_name'],
                        'holder_nif_cif' => (string) (
                            $invoice['billing_nif'] ?? ''
                        ),
                        'amount' => $decision['credit_amount'],
                        'source_type' => 'CANCELLATION',
                        'source_id' =>
                            (int) $snapshot['enrollment_id'],
                        'source_enrollment_id' =>
                            (int) $snapshot['enrollment_id'],
                        'uuid_factura_origen' => $uuidFactura,
                        'idempotency_key' =>
                            'CANCEL|' . $requestId . '|CREDIT',
                        'correlation_id' => $correlationId,
                    ]
                );
                $creditUuid = (string) (
                    $credit['uuid_credit'] ?? ''
                );
                $economic['credit'] = $credit;
            }

            if ((float) $decision['compensation_amount'] > 0) {
                $economic['compensation'] =
                    $this->funds->insertOrReuseInternalTransfer(
                        $this->db,
                        [
                            'idempotency_key' =>
                                'CANCEL|' . $requestId . '|COMPENSATE',
                            'order' => 1,
                            'id_insc_origin' =>
                                (int) $snapshot['enrollment_id'],
                            'id_insc_destination' =>
                                (int) $decision['target_enrollment_id'],
                            'amount' =>
                                $decision['compensation_amount'],
                            'currency' => 'EUR',
                            'correlation_id' => $correlationId,
                            'notes' =>
                                'UC-027/072 cancellation compensation',
                        ]
                    );
            }

            if ((float) $decision['non_return_amount'] > 0) {
                $economic['non_return'] =
                    $this->funds->insertOrReuseNonReturnExit(
                        $this->db,
                        [
                            'idempotency_key' =>
                                'CANCEL|' . $requestId . '|NON_RETURN',
                            'order' => 1,
                            'id_insc_origin' =>
                                (int) $snapshot['enrollment_id'],
                            'amount' =>
                                $decision['non_return_amount'],
                            'currency' => 'EUR',
                            'correlation_id' => $correlationId,
                            'notes' => (string) (
                                $decision['economic_reason']
                                ?? 'UC-027/072 cancellation non-return'
                            ),
                        ]
                    );
            }

            $remaining = $this->funds
                ->availableAmountForInscription(
                    $this->db,
                    (int) $snapshot['enrollment_id'],
                    true
                );
            if ($this->cents($remaining) !== 0) {
                throw SifException::conflict(
                    'Cancellation economic decision did not fully resolve enrollment funds'
                );
            }

            $result = [
                'economic' => $economic,
                'fund_reconciliation' => $fundReconciliation,
                'remaining_enrollment_funds' => $remaining,
                'fiscal' => [
                    'status' => 'RESOLVED',
                    'action' => $decision['fiscal_action'],
                    'classification_event_uuid' =>
                        $decision['classification_event_uuid'],
                    'uuid_rectifying_invoice' =>
                        $decision['uuid_rectifying_invoice'],
                ],
                'can_apply_academic' => true,
            ];

            $role = $this->firstRole($roles);
            $operationalUuid = $this->operations->append(
                $this->db,
                [
                    'operation_type' => 'ENROLLMENT_CANCELLATION',
                    'source_type' => 'INSCRIPCIO',
                    'source_id' =>
                        (string) $snapshot['enrollment_id'],
                    'uuid_factura' =>
                        $uuidFactura !== '' ? $uuidFactura : null,
                    'uuid_payment' =>
                        $refundPaymentUuid !== ''
                            ? $refundPaymentUuid
                            : null,
                    'fiscal_impact' =>
                        $decision['fiscal_action'],
                    'economic_impact' =>
                        $decision['economic_action'],
                    'status' => 'COMPLETED',
                    'reason_code' =>
                        (string) $case['REASON_CODE'],
                    'before_snapshot' => $snapshot,
                    'after_snapshot' => [
                        'decision' => $decision,
                        'result' => $result,
                    ],
                    'actor_type' => 'INTERNAL_USER',
                    'actor_id' => $actorId,
                    'actor_role' => $role,
                    'source_channel' => 'INTRANET',
                    'correlation_id' => $correlationId,
                    'occurred_at' => $now,
                ]
            );

            $this->cancellations->append(
                $this->db,
                [
                    'uuid_operational_event' => $operationalUuid,
                    'enrollment_id' =>
                        (int) $snapshot['enrollment_id'],
                    'cancellation_reason' => (string) (
                        $decision['administrative_reason']
                    ),
                    'effective_at' => $now,
                    'economic_decision' =>
                        $decision['economic_action'],
                    'return_amount' =>
                        $decision['return_amount'],
                    'credit_amount' =>
                        $decision['credit_amount'],
                    'non_return_reason' =>
                        $decision['economic_reason'],
                    'fiscal_decision' =>
                        $decision['fiscal_action'],
                    'uuid_rectifying_invoice' =>
                        $decision['uuid_rectifying_invoice'],
                    'uuid_refund_payment' =>
                        $refundPaymentUuid,
                    'uuid_credit' => $creditUuid,
                ]
            );

            $case = $this->cases->recordDecision(
                $this->db,
                $requestId,
                $decision,
                array_merge(
                    $result,
                    [
                        'uuid_operational_event' =>
                            $operationalUuid,
                    ]
                ),
                false
            );

            if (!$sharedTransaction) { $this->db->commit(); }
        } catch (\Throwable $exception) {
            if (!$sharedTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }

        return [
            'ok' => true,
            'request_id' => $requestId,
            'state' => (string) $case['STATE'],
            'decision' => $decision,
            'result' => $result,
            'can_apply_academic' => true,
            'idempotency_reused' => false,
        ];
    }

    private function assertFiscalEvidence(array $snapshot, array $decision, bool $linkedCanonical=false): void
    {
        $invoiceCount = (int) ($snapshot['invoice_count'] ?? 0);
        if ($invoiceCount === 0) {
            if ($decision['fiscal_action'] !== 'NO_FISCAL_EFFECT') {
                throw SifException::validation(
                    'Cancellation without issued invoice has no rectification to execute'
                );
            }
            return;
        }

        if ($invoiceCount !== 1) {
            throw SifException::conflict(
                'Multiple issued invoices require explicit fiscal reconciliation'
            );
        }

        $root = (array) ($snapshot['fiscal_roots'][0] ?? []);
        $uuidOriginal = (string) ($root['uuid_factura'] ?? '');
        if ($uuidOriginal === '') {
            throw SifException::conflict(
                'Cancellation fiscal root invoice could not be resolved'
            );
        }

        if(($root['enrollment_attribution']??null)==='GROUPED_UC004_MEMBER'){
            if(($decision['fiscal_action']??null)!=='RECTIFICATION_COMPLETED'
                ||!in_array($decision['uuid_rectifying_invoice']??null,array_column($root['rectifications']??[],'UUID_FACTURA_RECTIFICATIVA'),true))
                throw SifException::conflict('Grouped cancellation requires a rectification of this member');
        }

        if ($decision['fiscal_action'] === 'NO_FISCAL_EFFECT') {
            $event = $this->fiscalDecisions->findApprovedByUuid(
                $this->db,
                (string) $decision['classification_event_uuid']
            );
            // A RECTIFICATION classification cannot authorize NO_FISCAL_EFFECT.
            // Fail closed before any cancellation refund or academic transition.
            (new CancellationNoFiscalEffectEvidenceGuard())->assertApproved(
                $event,
                $uuidOriginal
            );
            return;
        }

        if ($decision['fiscal_action'] === 'RECTIFICATION_COMPLETED') {
            $matchingRelation = null;
            foreach ($this->invoices->findRectifications($this->db, $uuidOriginal) as $row) {
                if ((string) ($row['UUID_FACTURA_RECTIFICADA'] ?? '') === $uuidOriginal
                    && strtolower((string) ($row['UUID_FACTURA_RECTIFICATIVA'] ?? ''))
                        === strtolower((string) $decision['uuid_rectifying_invoice'])
                ) {
                    $matchingRelation = $row;
                    break;
                }
            }
            if ($matchingRelation === null) {
                throw SifException::conflict(
                    'Declared rectification is not linked to the cancellation invoice'
                );
            }

            $rectification = $this->invoices->findByUuid(
                $this->db,
                (string) $decision['uuid_rectifying_invoice']
            );
            if ($rectification === null) {
                throw SifException::conflict('Declared rectifying invoice was not found');
            }
            $event = $this->fiscalDecisions->findApprovedByUuid(
                $this->db,
                (string) $decision['classification_event_uuid']
            );
            (new CancellationRectificationEvidenceGuard())->assertApproved(
                $event,
                $uuidOriginal,
                $rectification,
                (string) ($matchingRelation['MODE_RECTIFICACIO'] ?? '')
            );
            if ($linkedCanonical) {
                $executed=$this->invoices->findRectificationExecutionByDecisionEvent($this->db,(string)$decision['classification_event_uuid']);
                if (($executed['RESOURCE_ID']??null)!==(string)$decision['uuid_rectifying_invoice'])
                    throw SifException::conflict('Cancellation rectification execution evidence differs');
            }
            if(($root['enrollment_attribution']??null)==='GROUPED_UC004_MEMBER')
                GroupedUc004Coverage::assertApprovedMemberCorrection($this->db,$uuidOriginal,(string)$decision['uuid_rectifying_invoice'],(int)($snapshot['enrollment_id']??0),$event);
            return;
        }

        throw SifException::conflict(
            'Issued invoice requires fiscal resolution before academic cancellation'
        );
    }

    private function cents(mixed $value): int
    {
        $raw = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation(
                'Invalid cancellation monetary value during reconciliation'
            );
        }
        [$whole, $decimal] = array_pad(explode('.', $raw, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($decimal, 2, '0');
    }

    private function hash(array $value): string
    {
        return hash(
            'sha256',
            json_encode(
                $value,
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION
                | JSON_THROW_ON_ERROR
            )
        );
    }

    private function decode(string $json): array
    {
        $value = json_decode($json, true);
        return is_array($value) ? $value : [];
    }

    private function firstRole(array $roles): ?string
    {
        foreach ($roles as $role) {
            $role = strtoupper(trim((string) $role));
            if ($role !== '') {
                return $role;
            }
        }
        return null;
    }
}
