<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Domain\PendingRefundCasePolicy as Policy;
use Prisma\Sif\Domain\TransitionalEnrollmentFundAvailability as Availability;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository as Locks;

/** All changes join the caller's SIF transaction. No payment or fiscal writes here. */
final class PendingRefundCases
{
    private const EVENTS = [
        'start' => 'En tramitació',
        'incident' => 'Incidència comunicada',
        'cancel_return' => 'Retorn cancel·lat · pendent de decidir',
        'resolve' => 'Incidència resolta',
        'retain' => 'Diners conservats',
        'authorize' => 'Retorn autoritzat',
        'split' => 'Retorn parcial autoritzat · resta conservada',
        'authorize_partial' => 'Retorn parcial autoritzat · resta reservada per decidir',
        'note' => 'Observació interna',
        'change_pending' => 'Canvi de curs pendent',
        'transfer_pending' => 'Traspàs registrat',
        'transfer_confirmed' => 'Traspàs conciliat',
        'fiscal_review' => 'Revisió fiscal pendent',
        'entitlement_review' => 'Dret REGAL pendent de decidir',
        'unallocated_review' => 'Cobrament bancari sense assignar · revisió pendent',
        'unallocated_disposition' => 'Derivació al propietari econòmic acreditada',
        'custody_balance' => 'Saldo bancari en custòdia conciliat',
        'custody_enrollment_projection_pending' => 'Assignació de custòdia · projecció WEB pendent',
        'custody_enrollment_assigned' => 'Cobrament en custòdia aplicat a matrícula i factura',
        'gift_buyer_principal_authorized' => 'Retorn al comprador REGAL autoritzat',
        'gift_buyer_principal_partial' => 'Retorn parcial al comprador REGAL acreditat',
        'gift_buyer_principal_return' => 'Retorn autoritzat al comprador REGAL acreditat',
        'gift_buyer_excess_return' => 'Retorn de l’excés al comprador REGAL acreditat',
        'custody_gift_assigned' => 'Cobrament en custòdia aplicat a factura REGAL',
        'custody_balance_settled' => 'Saldo de custòdia retornat íntegrament',
        'custody_returned' => 'Retorn bancari íntegre conciliat',
        'custody_disposition' => 'Conciliació bancària acreditada · sense retorn pendent',
        'quarantine_review' => 'Rebut en quarantena · revisió de custòdia',
        'unallocated_assigned' => 'Cobrament assignat · disposició econòmica pendent de verificar',
        'uc004_entity_review' => 'Línia lliure UC004 · revisió independent',
        'uc004_entity_authorized' => 'Retorn de línia lliure autoritzat',
        'uc004_entity_return' => 'Retorn de línia lliure acreditat',
        'usoc_entity_review' => 'Quota de l’entitat USOC · revisió independent',
        'usoc_entity_decision' => 'Decisió de retorn de la quota de l’entitat',
        'usoc_entity_fiscal' => 'Resolució fiscal de la quota de l’entitat',
        'usoc_entity_return' => 'Retorn acreditat al compte de l’entitat',
    ];

    public function __construct(private PDO $db)
    {
        if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Exception mode required');
        }
    }

    private function query(string $sql, array $params): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($params);
        return $q;
    }

    private static function requireValid(bool $ok): void
    {
        if (!$ok) throw new \DomainException('Pending refund conflict');
    }

    private function transactionRequired(): void
    {
        self::requireValid($this->db->inTransaction());
    }

    /** For #1986 consumers, under the same enrollment lock as the ledger debit. */
    public function reservations(int $enrollment): array
    {
        $this->transactionRequired();
        (new Locks())->lockInscription($this->db, $enrollment);
        $lots = [];
        foreach ($this->query('SELECT lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE enrollment_id=? AND reserved_cents>0 ORDER BY lot_uuid,case_id FOR UPDATE', [$enrollment]) as $r) {
            $id = $r['lot_uuid'];
            $lots[$id] = ($lots[$id] ?? 0) + (int)$r['reserved_cents'];
        }
        return $lots;
    }

    /** Exact selected-enrollment decision projection. Never aggregate a
     * shared case or reveal totals including inaccessible cases. Zero is
     * only valid after a complete bounded read under the FLOW lock. */
    public function walletCaseAmounts(int $id,string $actor,string $dni,int $held):?array
    {
        $this->transactionRequired();
        // Monetary FAC044 cases retain their lot rows even after release.
        // Fiscal-only / entitlement cases without lots carry no enrollment
        // reserve or bank settlement. They remain visible in the case panel.
        $links=$this->query('SELECT case_id FROM pending_refund_lot WHERE enrollment_id=?
            ORDER BY case_id,lot_uuid LIMIT 1001 FOR UPDATE',[$id])->fetchAll(PDO::FETCH_COLUMN);
        if (count($links)>1000) return null;
        $ids=array_values(array_unique($links));
        if (count($ids)>100) return null;
        $totals=['reserved'=>0,'confirmed'=>0,'committed'=>0,'undecided'=>0];
        $confirmedVerified=true;
        foreach ($ids as $caseId) {
            $row=$this->query('SELECT c.*,a.actor_id AS visible_actor FROM pending_refund_case c
                LEFT JOIN pending_refund_access a ON a.case_id=c.case_id AND a.actor_id=?
                WHERE c.case_id=? FOR UPDATE',[$actor,$caseId])->fetch(PDO::FETCH_ASSOC);
            if (!$row) return null;
            $display=json_decode($row['display_json'],true,16,JSON_THROW_ON_ERROR);
            if ($row['visible_actor']!==$actor || ($display['dni']??null)!==$dni
                || ($display['enrollment_ids']??null)!==[$id]
                || ($display['unallocated_receipt']??false) || ($display['usoc_entity_account']??false) || ($display['uc004_entity_account']??false)
                || ($display['gift_buyer_principal_account']??false)
                || !in_array($row['state'],['REQUESTED','DECISION_REQUIRED','AUTHORIZED',
                    'IN_PROGRESS','PARTIAL','REVIEW','COMPLETED','CANCELLED'],true)
                || ($display['resolution']??null)==='TRANSFER_PROJECTION_PENDING') return null;
            $reserved=self::persistedCents($row['reserved_cents']);
            $confirmed=self::persistedCents($row['confirmed_cents']);
            $authorized=self::persistedCents($row['authorized_cents']);
            $requested=self::persistedCents($row['requested_cents']);
            $lots=$this->query('SELECT enrollment_id,reserved_cents FROM pending_refund_lot
                WHERE case_id=? ORDER BY enrollment_id,lot_uuid LIMIT 101 FOR UPDATE',[$row['case_id']])->fetchAll(PDO::FETCH_ASSOC);
            if (!$lots||count($lots)>100) return null;
            $sum=0;
            foreach ($lots as $lot) {
                if ((string)$lot['enrollment_id']!==(string)$id) return null;
                $sum+=self::persistedCents($lot['reserved_cents']);
            }
            if ($sum!==$reserved||$confirmed>$authorized||$authorized>$requested
                ||$reserved>$requested-$confirmed||$authorized-$confirmed>$reserved) return null;
            if ($confirmed>0 && $this->caseProjection($row['case_id'],(int)$row['version'],$confirmed,true)[0]!=='ACKNOWLEDGED')
                $confirmedVerified=false;
            $totals['reserved']+=$reserved;
            $totals['confirmed']+=$confirmed;
            $totals['committed']+=$authorized-$confirmed;
            $totals['undecided']+=$reserved-($authorized-$confirmed);
            foreach ($totals as $amount) if ($amount>999999999999) return null;
        }
        if ($totals['reserved']!==$held) return null;
        $totals['confirmed_verified']=$confirmedVerified;
        return $totals;
    }

    /**
     * Server-side guard for other debits and new reservations. The snapshot
     * supplies gross eligible lots BEFORE FAC044 and must read them under lock.
     * Call in the debit transaction. Never add the lot caps to the global cap.
     */
    public function lockedAvailability(int $enrollment, callable $snapshot,?array $receiptScope=null): array
    {
        $held=$this->reservations($enrollment);
        $source=$snapshot($this->db,$enrollment);
        $this->transactionRequired();
        if($receiptScope!==null){
            // A previously scoped case may have spent some of its original lots.
            $current=Fac044OriginalTpvReturn::read($this->db,$enrollment,$source,$receiptScope['uuid_payment'],Fac044OriginalTpvReturn::selectedScope($receiptScope));
            $expected=$receiptScope;$expected['lots']=$current['lots'];
            self::requireValid(Fac044OriginalTpvReturn::sameScope($expected,$current)
                &&array_diff($current['lots'],$receiptScope['lots'])===[]);
            $source['original_tpv_scope']=$current;
            return self::availabilityForLots($source,$held,$current);
        }
        return self::availabilityForLots($source,$held);
    }

    public static function availabilityForLots(array $source,array $held,?array $originalTpv=null): array
    {
        if (!class_exists(Availability::class)) throw new \LogicException('Missing #2182 availability policy');
        foreach (['ledger_cents','web_cents'] as $field) {
            self::requireValid(is_int($source[$field]??null) && $source[$field]>=0);
        }
        foreach ($held as $lot=>$amount) {
            self::requireValid(is_string($lot) && is_int($amount) && $amount>0);
        }
        $view=Availability::calculate($source['ledger_cents'],$source['web_cents'],
            $source['protected_cents']??null,array_sum($held),
            ($source['receipts_verified']??null)===true,($source['owner_verified']??null)===true
                ||($originalTpv!==null && Fac044OriginalTpvReturn::matches($source,$originalTpv)));
        if ($view['status']!=='CALCULATED') return $view+['available_by_lot'=>[]];
        $gross=$source['eligible_lots']??null;
        $free=[];
        $review=$view;
        $review['status']='REVIEW';
        $review['reason']='UNRECONCILED_LOT_RESERVATIONS';
        $review['available_cents']=0;
        $review['available_by_lot']=[];
        if (!is_array($gross) || array_diff_key($held,$gross)) return $review;
        foreach ($gross as $lot=>$amount) {
            $reserved=$held[$lot]??0;
            if (!is_string($lot) || !is_int($amount) || $amount<$reserved || $amount>$source['ledger_cents']) {
                return $review;
            }
            $free[$lot]=min($amount-$reserved,$view['available_cents']);
        }
        if (array_sum($gross)>$source['ledger_cents']) return $review;
        if($originalTpv!==null && Fac044OriginalTpvReturn::selectedScope($originalTpv))
            $free=array_intersect_key($free,array_fill_keys($originalTpv['lots'],true));
        $view['available_cents']=min($view['available_cents'],array_sum($free));
        return $view+['available_by_lot'=>$free];
    }

    /** Validate the exact debit, including combined limits across several lots. */
    public function assertAvailableDebit(int $enrollment,array $parts,callable $snapshot,?array $originalTpv=null): void
    {
        if($originalTpv===null) $view=$this->lockedAvailability($enrollment,$snapshot);
        else {
            $held=$this->reservations($enrollment);
            $source=$snapshot($this->db,$enrollment);
            $this->transactionRequired();
            self::requireValid(Fac044OriginalTpvReturn::matches($source,$originalTpv));
            $view=self::availabilityForLots($source,$held,$originalTpv);
        }
        self::requireValid($parts!==[] && $view['status']==='CALCULATED');
        foreach ($parts as $lot=>$amount) {
            self::requireValid(is_int($amount) && $amount>0 && $amount<=($view['available_by_lot'][$lot]??0));
        }
        self::requireValid(array_sum($parts)<=$view['available_cents']);
    }

    /** Private FAC044 read contract for #2112/#2182. The caller must hold
     * the shared origin/destination FLOW locks and supply the actual actor
     * and cancellation identity. This proves case membership and own holds
     * only, not ownership of money, consent, fiscal approval or permission
     * to transfer. Never use a summary or browser payload as this handoff.
     */
    public function lockedCourseCancellation(string $edition,int $enrollment,string $event,
        int $version,string $actor,bool $allowSettledRemainder=false): array
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development' && $version>0 && trim($actor)!=='');
        $key=hash('sha256',TransitionalMassCancellationFundPlan::originKey($edition,$enrollment,$event),true);
        (new Locks())->lockInscription($this->db,$enrollment);
        $row=$this->query('SELECT c.* FROM pending_refund_case c
            JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE c.origin_key=? AND a.actor_id=? AND a.can_decide=1 FOR UPDATE',
            [$key,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($row!==false);
        $lots=$this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY enrollment_id,lot_uuid FOR UPDATE',[$row['case_id']])->fetchAll(PDO::FETCH_ASSOC);
        $result=self::courseCancellationHandoff($row,$lots,$edition,$enrollment,$event,$version,$allowSettledRemainder);
        if ($result['case']['confirmed_cents']>0) {
            self::requireValid($allowSettledRemainder
                && $this->caseProjection($row['case_id'],$version,$result['case']['confirmed_cents'],true)[0]==='ACKNOWLEDGED');
            $held=[];
            foreach ($lots as $lot) $held[$enrollment][$lot['lot_uuid']]=self::persistedCents($lot['reserved_cents']);
            self::authorizedCaps($this->db,$row,$held);
        }
        if (array_key_exists('change_discount_percent',$result)) {
            $allocation=$this->query("SELECT allocation_json FROM pending_refund_event
                WHERE case_id=? AND action_name='change_pending' AND version<=? ORDER BY version DESC LIMIT 1 FOR UPDATE",
                [$row['case_id'],$version])->fetchColumn();
            self::requireValid(is_string($allocation)
                && self::pendingChangeDiscount(json_decode($allocation,true,8,JSON_THROW_ON_ERROR))===$result['change_discount_percent']);
        }
        $this->transactionRequired();
        return $result;
    }

    /**
     * Private owner-only connection of the shared exact-lot writer to a
     * FAC044 course-cancellation hold. No HTTP entry. The owning academic
     * operation supplies its independent durable execution approval, exact
     * commercial evidence and already held all-channel lease. The existing
     * REVIEW planner is deliberately NOT execution approval.
     *
     * All movements, PREPARE and reduction of the case's own hold join the
     * same SIF savepoint. No reserve is released to the ordinary availability
     * path first. On error the owner must roll back/discard its sessions.
     */
    public function transferReservedCourseCancellation(PDO $web,string $edition,int $origin,string $event,
        int $version,string $actor,string $name,int $destination,string $operationKey,array $context,
        TransitionalEnrollmentCommercialEvidence $commercial,PendingRefundRuntimeFence $fence,
        \Closure $readExecutionApproval,EnrollmentFundTransferService $writer,array $audit,bool $preview=false):array
    {
        return $this->transferReserved($web,$edition,$origin,$event,$version,$actor,$name,$destination,
            $operationKey,$context,$commercial,$fence,$readExecutionApproval,$writer,$audit,null,$preview);
    }

    /** Direct ordinary withdrawal only. This is a private transaction owner,
     * not the CUR-010 specialist or an authorization supplied by the browser.
     * Explicit own-lot selection; the same PREPARE/ACK, ledger and
     * historical recovery as the mass cancellation owner. */
    public function transferReservedWithdrawal(PDO $web,string $caseId,int $origin,int $version,
        string $actor,string $name,int $destination,array $context,
        callable $commercial,PendingRefundRuntimeFence $fence,
        \Closure $readExecutionApproval,EnrollmentFundTransferService $writer,array $audit,bool $preview=false,?array $selection=null,?string $reviewToken=null):array
    {
        return $this->transferReserved($web,null,$origin,null,$version,$actor,$name,$destination,
            'FAC044|DIRECT|'.$caseId.'|'.$version,$context,$commercial,$fence,$readExecutionApproval,$writer,$audit,$caseId,$preview,$selection,$reviewToken);
    }

    private function lockedDirectReservedTransfer(string $id,int $version,string $actor,int $origin):array
    {
        $this->transactionRequired();
        (new Locks())->lockInscription($this->db,$origin);
        $rows=$this->query('SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_decide=1 AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(count($rows)===1);
        $lots=$this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY lot_uuid FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
        $scope=self::directReservedScope($rows[0],$lots,$id,$version,$origin);
        EnrollmentCancellationReservation::assertAcademicReady($this->db,$rows[0],[$origin]);
        if ($scope['prior_transferred_cents']>0) {
            $proof=$this->reservedTransferProof($id,$version,true);
            self::requireValid(isset($proof['reservation']) && $scope['own']===$proof['reservation']['after']
                && $scope['prior_transferred_cents']===$proof['reservation']['prior_transferred_cents']+$proof['transferred_cents']
                && PendingRefundReservedTransferProof::verify($this->db,$proof)==='ACKNOWLEDGED'
                && $this->query("SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=? FOR UPDATE",[$id,$proof['case_version']+2])->fetchColumn()==='transfer_confirmed');
        }
        return $scope;
    }

    /** Never route a specialist registration through the ordinary owner. */
    private static function assertDirectIndividual(PDO $web,int $id):void
    {
        $q=$web->prepare('SELECT TIPUS_INSC,TIPUS_DESC,USOC_PAYMENT_MODEL FROM inscripcions WHERE ID=? FOR UPDATE');
        if (!$q || !$q->execute([$id])) throw new \RuntimeException('FAC044 commercial identity unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(count($rows)===1 && ($rows[0]['TIPUS_INSC']??null)==='I'
            && isset($rows[0]['TIPUS_DESC']) && (string)$rows[0]['TIPUS_DESC']!=='4'
            && array_key_exists('USOC_PAYMENT_MODEL',$rows[0]) && trim((string)$rows[0]['USOC_PAYMENT_MODEL'])==='');
        $q=$web->prepare('SELECT USAT FROM regal WHERE USAT=? LIMIT 1 FOR UPDATE');
        if (!$q || !$q->execute([$id])) throw new \RuntimeException('FAC044 gift identity unavailable');
        self::requireValid($q->fetchColumn()===false);
    }

    /** Pure validation of the locked physical case; no inferred ownership. */
    public static function directReservedScope(array $row,array $lots,string $id,int $version,int $origin):array
    {
        $display=json_decode((string)($row['display_json']??''),true,16,JSON_THROW_ON_ERROR);
        self::requireValid(CourseReceiptOwnershipJournal::uuid($id) && $origin>0 && $version>0 && $version<4294967294
            && ($row['case_id']??null)===$id && self::persistedCents($row['version']??null)===$version
            && ($row['state']??null)==='DECISION_REQUIRED' && (($display['origin']??null)==='Baixa'
                ||(($display['origin']??null)==='Anul·lació de curs'&&Fac044NativeDisposition::receiptScope($display['original_tpv_scope']??null,$origin)))
            && ($display['enrollment_ids']??null)===[$origin] && ($display['resolution']??'DECISION_PENDING')==='DECISION_PENDING'
            && !array_key_exists('change_discount_percent',$display)
            && self::persistedCents($row['authorized_cents']??null)===0 && self::persistedCents($row['confirmed_cents']??null)===0);
        $requested=self::persistedCents($row['requested_cents']??null);
        $reserved=self::persistedCents($row['reserved_cents']??null);
        $prior=$display['transferred_cents']??0;
        self::requireValid(is_int($prior) && $prior>=0 && $prior<=$requested
            && $requested===$reserved+$prior && $reserved>0 && $lots!==[]
            && ($prior===0?!array_key_exists('destination_enrollment_id',$display):is_int($display['destination_enrollment_id']??null)));
        if ($prior===0) self::requireValid(!array_key_exists('transferred_cents',$display));
        Policy::project('DECISION_REQUIRED',$requested,0,0,$reserved);
        $own=[];$seen=[];$sum=0;
        foreach ($lots as $lot) {
            $uuid=$lot['lot_uuid']??null;$n=self::persistedCents($lot['reserved_cents']??null);
            self::requireValid(self::persistedCents($lot['enrollment_id']??null)===$origin
                && CourseReceiptOwnershipJournal::uuid($uuid) && !isset($seen[$uuid]) && ($n>0 || $prior>0) && $n<=$reserved-$sum);
            $seen[$uuid]=true;
            if ($n>0) $own[$uuid]=$n;
            $sum+=$n;
        }
        self::requireValid($sum===$reserved);ksort($own,SORT_STRING);
        return ['case'=>['case_id'=>$id,'origin_key'=>$row['origin_key']??null,'enrollment_id'=>$origin,'version'=>$version,
            'state'=>'DECISION_REQUIRED','requested_cents'=>$requested,'authorized_cents'=>0,'confirmed_cents'=>0,'reserved_cents'=>$reserved],
            'own'=>$own,'prior_transferred_cents'=>$prior]
            +(Fac044NativeDisposition::receiptScope($display['original_tpv_scope']??null,$origin)?['native_receipt'=>$display['original_tpv_scope']]:[]);
    }

    /** A UI selection is a vector of exact integer cents in canonical UUID order;
     * the server translates it after locking and never chooses FIFO. */
    public static function withdrawalSelection(array $own,?array $selection):array
    {
        ksort($own,SORT_STRING);
        self::requireValid($own!==[] && count($own)<=100);
        if ($selection===null) return $own;
        self::requireValid(array_is_list($selection) && count($selection)===count($own));
        $parts=[];$i=0;
        foreach ($own as $lot=>$cap) {
            $n=$selection[$i++];
            self::requireValid(is_int($n) && $n>=0 && $n<=$cap);
            if ($n>0) $parts[$lot]=$n;
        }
        self::requireValid($parts!==[]);
        return $parts;
    }

    private function transferReserved(PDO $web,?string $edition,int $origin,?string $event,
        int $version,string $actor,string $name,int $destination,string $operationKey,array $context,
        callable $commercial,PendingRefundRuntimeFence $fence,
        \Closure $readExecutionApproval,EnrollmentFundTransferService $writer,array $audit,?string $directCase=null,bool $preview=false,?array $selection=null,?string $reviewToken=null):array
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development'
            && getenv('SIF_PENDING_REFUNDS_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
            && getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'
            && $origin>0 && $destination>0 && $origin!==$destination && trim($name)!==''
            && ($audit['actor_id']??null)===$actor
            && $operationKey!=='' && trim($operationKey)===$operationKey && strlen($operationKey)<=160
            && CourseReceiptOwnershipJournal::uuid($context['uuid_operation']??null)
            && ($directCase!==null ? ($edition===null && $event===null && CourseReceiptOwnershipJournal::uuid($directCase)
                && !array_key_exists('uuid_event',$context) && $operationKey==='FAC044|DIRECT|'.$directCase.'|'.$version)
                : ($edition!==null && $event!==null && CourseReceiptOwnershipJournal::uuid($context['uuid_event']??null)
                && $context['uuid_event']!==$context['uuid_operation'])));
        CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        $session=PendingRefundRegistration::devSessionIdentity($this->db,$web);
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
        SensitiveDiscountPaymentFence::lockAndAssertIds($this->db,$ids);
        $projector=new TransitionalEnrollmentPaymentProjection();
        $baseline=$projector->capturePreEffectBaseline($this->db,$web,$ids);
        $checkpoint=function() use($web,$session,$fence,$baseline):void {
            CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
            PendingRefundRegistration::assertDevSessionIdentity($this->db,$web,$session);
            self::requireValid($fence->held($this->db,$web,$baseline));
        };
        $checkpoint();
        $readCase=fn():array=>$directCase===null
            ? $this->lockedCourseCancellation($edition,$origin,$event,$version,$actor,true)
            : $this->lockedDirectReservedTransfer($directCase,$version,$actor,$origin);
        $handoff=$readCase();
        self::requireValid(($directCase!==null || array_key_exists('change_discount_percent',$handoff))
            && $baseline[$destination]['before_cents']===0 && $this->reservations($destination)===[]);
        $case=$handoff['case'];$own=$handoff['own'];
        self::requireValid($directCase!==null || $selection===null);
        $parts=$directCase!==null?self::withdrawalSelection($own,$selection):$own;
        $prior=$handoff['prior_transferred_cents']??0;
        $amount=array_sum($parts);$remaining=array_sum($own)-$amount;
        $partial=$directCase!==null && ($remaining>0 || $prior>0);
        $id=$case['case_id'];
        $moneyRows=[];$academicRows=[];
        foreach ($ids as $enrollment) {
            if ($directCase!==null) self::assertDirectIndividual($web,$enrollment);
            $moneyRows[$enrollment]=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$enrollment);
            $q=$web->prepare('SELECT ID,IDPAG,ANY,MES,CURS,DNI FROM inscripcions WHERE ID=? FOR UPDATE');
            if (!$q || !$q->execute([$enrollment])) throw new \RuntimeException('FAC044 academic identity unavailable');
            $rows=$q->fetchAll(PDO::FETCH_ASSOC);
            self::requireValid(count($rows)===1);
            $academicRows[$enrollment]=$rows[0];
        }
        self::requireValid(in_array($moneyRows[$origin]['state'],['X','C'],true)
            && $moneyRows[$destination]['state']==='0' && is_int($moneyRows[$destination]['price_cents'])
            && $moneyRows[$destination]['price_cents']>=$amount);
        $academic=TransitionalCourseChangeFunds::massAcademicIdentity($moneyRows,$academicRows,$origin,$destination);
        if ($directCase===null) TransitionalCourseChangeFunds::assertMassEdition($edition,$academic);
        $snapshot=new TransitionalEnrollmentFundSnapshot();
        $nativeReceipt=$directCase!==null?($handoff['native_receipt']??null):null;
        $nativeFiscal=$nativeReceipt===null?null:Fac044NativeDisposition::fiscal($this->db,$nativeReceipt);
        $source=$nativeReceipt===null?$snapshot->read($this->db,$origin,$commercial,$destination,$directCase===null?'COURSE_CHANGE':'CONSENT_BOUND')
            :Fac044NativeDisposition::snapshot($this->db,$moneyRows[$origin],$nativeReceipt,$nativeFiscal);
        $held=$this->reservations($origin);ksort($held,SORT_STRING);
        $view=self::availabilityForLots($source,$held,$nativeReceipt===null?null:$source['original_tpv_scope']);
        self::requireValid($view['status']==='CALCULATED'
            && $source['ledger_cents']===$baseline[$origin]['before_cents']
            && ($context['source_idpag']??null)===$baseline[$origin]['idpag']
            && ($context['destination_idpag']??null)===$baseline[$destination]['idpag']);
        $roots=array_intersect_key($source['receipt_roots_by_lot'],$parts);ksort($roots,SORT_STRING);
        $partition=TransitionalMassCancellationFundPlan::reservationPartition($source['eligible_lots'],$held,$own,$parts,'TRANSFER',false);
        $remainder=$partition['pending_by_lot'];
        $reservation=$partial?['prior_transferred_cents'=>$prior,'before'=>$own,'after'=>$remainder]:null;
        $input=['idempotency_key'=>$operationKey,'source_enrollment_id'=>$origin,'target_enrollment_id'=>$destination,
            'amount'=>RefundRegistrationSourceResolver::amount($amount),'uuid_operation'=>$context['uuid_operation']];
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($input);
        TransitionalEnrollmentFundTransferGuard::assertCourseChangeBinding($source,$payload,$directCase===null?$context:null);
        $children=TransitionalEnrollmentFundTransferGuard::batchChildren($payload,$parts,$roots);
        // Distinct execution proof issued by the proprietary owner, NOT
        // massCancellationPlan()'s REVIEW output or the FAC044 option alone.
        $scope=['case_id'=>$id,'case_version'=>$version,'actor_id'=>$actor,'edition'=>$edition,
            'cancellation_event'=>$event,'origin'=>$origin,'destination'=>$destination,'operation_key'=>$operationKey,
            'context'=>$context,'baseline'=>$baseline,'money_rows'=>$moneyRows,'parts'=>$parts,'roots'=>$roots,
            'academic_sha256'=>$academic['identity_sha256'],'change_discount_percent'=>$handoff['change_discount_percent']??null,
            'economic_sha256'=>$nativeReceipt===null?TransitionalCourseChangeFunds::massEconomicDigest($source,$view,$held)
                :TransitionalCourseChangeEventBinding::digest([$source,$view,$held])];
        if ($nativeReceipt!==null) {
            // Every native fund remains held until this exact scoped transfer
            // plus WEB ACK. Existing destination F1 is mandatory; no new
            // fiscal document or personal ownership proof is manufactured.
            self::requireValid($view['protected_cents']===0&&$held===$own&&$nativeFiscal['rectification']!==null);
            $invoice=Fac044NativeDisposition::destination($this->db,$destination,$baseline[$destination],
                $nativeFiscal,$academicRows[$origin]['DNI'],$amount);
            $scope['native_receipt']=Fac044OriginalTpvReturn::orderedScope($nativeReceipt);
            $scope['native_destination']=$invoice;
            $readExecutionApproval=static function(PDO $s,PDO $w,array $locked)use($invoice,$preview,$reviewToken,$nativeFiscal,$nativeReceipt):array {
                self::requireValid(Fac044NativeDisposition::fiscal($s,$nativeReceipt)===$nativeFiscal);
                $approval=Fac044NativeDisposition::transferDecision($locked,$invoice);
                self::requireValid($preview||($reviewToken!==null&&hash_equals(ReservedWithdrawalApproval::token($locked,$approval),$reviewToken)));
                return $approval;
            };
        }
        if ($reservation!==null) $scope['reservation']=$reservation;
        if ($preview) {
            $checkpoint();
            $ready=false;$token=TransitionalCourseChangeEventBinding::digest($scope);$scopedCount=0;
            try {
                $authorization=$readExecutionApproval($this->db,$web,$scope);
                self::assertReservedTransferApproval($scope,$authorization);
                if ($authorization['requires_invoice_scope']) {
                    $proposal=PendingRefundScopedTransfer::prepare($this->db,$payload,$parts,$source,$authorization);
                    $scopedCount=count($proposal['manifest']['groups']);
                }
                $token=ReservedWithdrawalApproval::token($scope,$authorization);
                $ready=true;
            } catch (\DomainException|\LogicException|\Prisma\Sif\Exception\SifException|\JsonException $unavailable) {
                // Missing/revoked approval is a valid review, never a write grant.
            }
            $checkpoint();
            return ['status'=>'REVIEW','case_id'=>$id,'version'=>$version,'origin'=>$origin,'destination'=>$destination,
                'amount_cents'=>$amount,'remaining_cents'=>$remaining,
                'receipt_count'=>count(array_unique($roots)),
                'source_invoice_count'=>count(array_unique(array_column(array_intersect_key($source['receipt_attributions_by_lot'],$parts),'uuid_factura'))),
                'scope_sha256'=>$token,'invoice_scope_count'=>$scopedCount,
                'approval_ready'=>$ready];
        }
        $approved=$readExecutionApproval($this->db,$web,$scope);
        $checkpoint();
        self::assertReservedTransferApproval($scope,$approved);
        $scopedPlan=$approved['requires_invoice_scope']
            ? PendingRefundScopedTransfer::prepare($this->db,$payload,$parts,$source,$approved):null;
        self::requireValid($readCase()===$handoff
            && $this->reservations($origin)===$held && $this->reservations($destination)===[]
            && $projector->capturePreEffectBaseline($this->db,$web,$ids)===$baseline);
        $fresh=$nativeReceipt===null?$snapshot->read($this->db,$origin,$commercial,$destination,$directCase===null?'COURSE_CHANGE':'CONSENT_BOUND')
            :Fac044NativeDisposition::snapshot($this->db,$moneyRows[$origin],$nativeReceipt,$nativeFiscal);
        self::requireValid($fresh===$source);
        $checkpoint();
        // Fresh execution only. Recovery must inspect the original case /
        // projection, never reuse the low-level writer to backfill evidence.
        self::requireValid($this->query('SELECT UUID_MOVEMENT FROM enrollment_fund_movement
            WHERE UUID_OPERATION=? LIMIT 1 FOR UPDATE',[$context['uuid_operation']])->fetchColumn()===false);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        $prefix='FUND|1986|BATCH|'.hash('sha256',strtolower($operationKey)).'|';
        self::requireValid($this->query('SELECT IDEMPOTENCY_KEY FROM enrollment_fund_movement
            WHERE IDEMPOTENCY_KEY LIKE ? LIMIT 1 FOR UPDATE',[$prefix.'%'])->fetchColumn()===false);
        foreach (array_keys($children) as $key)
            self::requireValid($repo->findByIdempotencyKey($this->db,$key,true)===null);
        $sp='fac044_reserved_'.bin2hex(random_bytes(8));
        if ($this->db->exec('SAVEPOINT '.$sp)===false) throw new \RuntimeException('FAC044 transfer savepoint unavailable');
        try {
            $movements=[];$expectedDest=[];$expectedRoots=[];
            // Existing shared exact-parts writer; no modification to its
            // internals and no temporary reserve release or ordinary debit.
            $scopeSeal=null;
            if ($scopedPlan!==null) {
                [$movements,$expectedDest,$expectedRoots,$scopeSeal]=PendingRefundScopedTransfer::write(
                    $this->db,$scopedPlan,$approved,$writer,$snapshot,$audit);
            } else foreach ($children as $key=>$child) {
                $result=$writer->transferInTransaction($this->db,$child['input'],$child['parts']);
                $persisted=$repo->findByIdempotencyKey($this->db,$key,true);
                self::requireValid($persisted!==null);
                TransitionalEnrollmentFundTransferGuard::assertSingleTransferIdentity($persisted,$result,false);
                $movements[]=$result['uuid_movement'];
                $expectedDest[$result['uuid_movement']]=array_sum($child['parts']);
                $expectedRoots[$result['uuid_movement']]=$child['root'];
            }
            $checkpoint();
            $projection=$scopedPlan===null?$projector->prepareTransfer($this->db,$movements,$baseline,$audit)
                : TransitionalEnrollmentPaymentProjection::plan('TRANSFER',array_map(
                    static fn(string $movement):array=>['movement_uuid'=>$movement,'origin'=>$origin,'destination'=>$destination,
                        'cents'=>$expectedDest[$movement]],$movements),$baseline);
            $proof=PendingRefundReservedTransferProof::allocation($id,$version,$origin,$destination,
                $context['uuid_operation'],$parts,$roots,$baseline,$projection,$directCase!==null,
                $directCase===null&&$scopeSeal===null?null:([
                    'scope_sha256'=>TransitionalCourseChangeEventBinding::digest($scope),'approval_ref'=>$approved['approval_ref']]
                    +($directCase===null?['operation_key'=>$operationKey]:[])),$reservation,$scopeSeal);
            if ($scopedPlan!==null) self::requireValid($projector->prepareReservedScopedTransfer($this->db,$proof,$audit)===$projection);
            self::requireValid(PendingRefundReservedTransferProof::verify($this->db,$proof)==='PENDING');
            // Physically reconcile both ledgers after writing; the WEB value
            // remains the pre-effect baseline until the canonical recovery.
            // This read-only callback cannot authorize another debit.
            $diagnostic=static fn(PDO $db,int $enrollment,array $r,?int $d=null):array=>
                ['web_cents'=>$baseline[$enrollment]['before_cents'],'protected_cents'=>null,'verified_lots'=>[]];
            $after=$snapshot->read($this->db,$origin,$diagnostic);
            $destAfter=$snapshot->read($this->db,$destination,$diagnostic);
            $actualDest=$destAfter['eligible_lots'];ksort($actualDest,SORT_STRING);ksort($expectedDest,SORT_STRING);
            $actualRoots=$destAfter['receipt_roots_by_lot'];ksort($actualRoots,SORT_STRING);ksort($expectedRoots,SORT_STRING);
            self::requireValid($actualDest===$expectedDest && $actualRoots===$expectedRoots
                && $after['ledger_cents']===$baseline[$origin]['before_cents']-$amount
                && $destAfter['ledger_cents']===$amount
                && $this->reservations($destination)===[] && $this->reservations($origin)===$held
                && $readCase()===$handoff);
            // The execution approval must remain durable and identical
            // under the same lease after the writer, before any reserve reduction.
            $currentApproval=$readExecutionApproval($this->db,$web,$scope);
            $checkpoint();
            self::assertReservedTransferApproval($scope,$currentApproval);
            self::requireValid(TransitionalCourseChangeEventBinding::digest($approved)
                ===TransitionalCourseChangeEventBinding::digest($currentApproval));
            foreach ($ids as $enrollment) {
                if ($directCase!==null) self::assertDirectIndividual($web,$enrollment);
                self::requireValid(TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$enrollment)===$moneyRows[$enrollment]);
                $q=$web->prepare('SELECT ID,IDPAG,ANY,MES,CURS,DNI FROM inscripcions WHERE ID=? FOR UPDATE');
                self::requireValid($q && $q->execute([$enrollment])
                    && $q->fetchAll(PDO::FETCH_ASSOC)===[$academicRows[$enrollment]]);
            }
            foreach ($parts as $lot=>$n) $this->reduceOwnLot($id,$origin,$lot,$own[$lot],$own[$lot]-$n);
            $heldAfter=$this->reservations($origin);
            TransitionalMassCancellationFundPlan::assertTransferReservationPostcondition(
                $source['eligible_lots'],$held,$own,$parts,$after['eligible_lots'],$heldAfter,$this->positiveCaseLots($id,$origin,true));
            $row=$this->query('SELECT display_json FROM pending_refund_case WHERE case_id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($row!==false);
            $display=json_decode($row['display_json'],true,16,JSON_THROW_ON_ERROR);
            $display['resolution']='TRANSFER_PROJECTION_PENDING';
            $display['destination_enrollment_id']=$destination;
            $display['transferred_cents']=$prior+$amount;
            Policy::project('REVIEW',$case['requested_cents'],$case['authorized_cents'],$case['confirmed_cents'],$remaining);
            $changed=$this->query("UPDATE pending_refund_case SET state='REVIEW',reserved_cents=?,display_json=?,version=version+1
                WHERE case_id=? AND version=? AND state='DECISION_REQUIRED' AND authorized_cents=? AND confirmed_cents=? AND reserved_cents=?",
                [$remaining,json_encode($display,JSON_THROW_ON_ERROR),$id,$version,$case['authorized_cents'],$case['confirmed_cents'],$case['reserved_cents']]);
            self::requireValid($changed->rowCount()===1);
            $this->event($id,$version+1,$actor,$name,'transfer_pending','Traspàs registrat; projecció WEB pendent',$proof);
            $persisted=$this->query('SELECT version,state,reserved_cents,display_json FROM pending_refund_case WHERE case_id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($persisted!==false && self::persistedCents($persisted['version'])===$version+1
                && $persisted['state']==='REVIEW' && self::persistedCents($persisted['reserved_cents'])===$remaining
                && json_decode($persisted['display_json'],true,16,JSON_THROW_ON_ERROR)===$display
                && $this->reservedTransferProof($id,$version+1,true)===$proof
                && PendingRefundReservedTransferProof::verify($this->db,$proof)==='PENDING');
            $checkpoint();
            if ($this->db->exec('RELEASE SAVEPOINT '.$sp)===false) throw new \RuntimeException('FAC044 transfer savepoint release failed');
            return ['case_id'=>$id,'version'=>$version+1,'projection'=>$projection,'status'=>'PENDING'];
        } catch (\Throwable $e) {
            try {
                TransitionalEnrollmentFundTransferGuard::rethrowAfterSavepointCleanup($e,function()use($sp):void {
                    if (!$this->db->inTransaction() || $this->db->exec('ROLLBACK TO SAVEPOINT '.$sp)===false
                        || $this->db->exec('RELEASE SAVEPOINT '.$sp)===false)
                        throw new \RuntimeException('FAC044 transfer rollback uncertain');
                });
            } catch (\Prisma\Sif\Exception\OwningTransactionRollbackRequired $failure) {
                \Prisma\Sif\Database\TransactionRollbackState::mark($this->db,$failure);
                throw $failure;
            }
        }
    }

    /** Independent execution authority; no implicit approval from REVIEW. */
    public static function assertReservedTransferApproval(array $scope,mixed $approval):void
    {
        $scoped=is_array($approval) && ($approval['requires_invoice_scope']??null)===true;
        $mass=$scoped&&($scope['edition']??null)!==null;
        self::requireValid(is_array($approval) && count($approval)===($scoped?9:7)
            && ($approval['schema']??null)===($mass?'FAC044_COURSE_CANCELLATION_SCOPED_EXECUTION_V1':($scoped?'FAC044_RESERVED_TRANSFER_EXECUTION_V2':'FAC044_RESERVED_TRANSFER_EXECUTION_V1'))
            && ($approval['approved']??null)===true && ($approval['fiscal_resolved']??null)===true
            && ($approval['requires_invoice_scope']??null)===$scoped
            && is_array($approval['scope']??null) && count($scope)===count($approval['scope'])
            && array_diff_key($scope,$approval['scope'])===[]
            && TransitionalCourseChangeEventBinding::digest($scope)===TransitionalCourseChangeEventBinding::digest($approval['scope'])
            && is_string($approval['approval_ref']??null) && trim($approval['approval_ref'])!==''
            && strlen($approval['approval_ref'])<=160
            && !array_key_exists('ownership_review_only',$approval)
            && ($approval['executable']??null)===true);
        if ($scoped) self::requireValid(ReservedWithdrawalApproval::validScopedOrigin($scope)
            && CourseReceiptOwnershipJournal::sha($approval['decision_sha256']??null)
            && ReservedWithdrawalApproval::destinations($scope,$approval['destinations']??null)===$approval['destinations']);
    }


    private function positiveCaseLots(string $caseId,int $origin,bool $locked):array
    {
        $parts=[];
        foreach ($this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot WHERE case_id=? ORDER BY lot_uuid'
            .($locked?' FOR UPDATE':''),[$caseId]) as $row) {
            $lot=$row['lot_uuid'];$n=self::persistedCents($row['reserved_cents']);
            self::requireValid(self::persistedCents($row['enrollment_id'])===$origin && CourseReceiptOwnershipJournal::uuid($lot));
            if ($n>0) {self::requireValid(!isset($parts[$lot]));$parts[$lot]=$n;}
        }
        return $parts;
    }

    /** Exact immutable transfer chain. An older tranche must already have
     * its original ACK and finalization event before a new one is possible. */
    private function reservedTransferProof(string $caseId,int $version,bool $locked):array
    {
        $rows=$this->query("SELECT version,allocation_json FROM pending_refund_event
            WHERE case_id=? AND version<=? AND action_name='transfer_pending' ORDER BY version LIMIT 101"
            .($locked?' FOR UPDATE':''),[$caseId,$version])->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(count($rows)>0 && count($rows)<=100);
        $prior=null;$sum=0;
        foreach ($rows as $row) {
            self::requireValid(is_string($row['allocation_json']));
            $proof=PendingRefundReservedTransferProof::decode(json_decode($row['allocation_json'],true,16,JSON_THROW_ON_ERROR));
            self::requireValid($proof['case_id']===$caseId && $proof['case_version']+1===(int)$row['version']);
            if ($prior!==null) {
                self::requireValid(isset($prior['reservation'],$proof['reservation'])
                    && $prior['reservation']['after']===$proof['reservation']['before']
                    && $prior['origin']===$proof['origin'] && $proof['case_version']>=$prior['case_version']+2
                    && PendingRefundReservedTransferProof::verify($this->db,$prior,$locked)==='ACKNOWLEDGED'
                    && $this->query('SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=?'
                        .($locked?' FOR UPDATE':''),[$caseId,$prior['case_version']+2])->fetchColumn()==='transfer_confirmed');
            }
            self::requireValid(($proof['reservation']['prior_transferred_cents']??0)===$sum);
            $sum+=$proof['transferred_cents'];
            self::requireValid($sum<=999999999999);
            $prior=$proof;
        }
        return $prior;
    }

    /** This exact event, not the aggregate of past transfers, owns recovery. */
    private function assertTransferCase(array $row,array $display,array $proof,bool $locked):array
    {
        $requested=self::persistedCents($row['requested_cents']);
        $authorized=self::persistedCents($row['authorized_cents']);
        $confirmed=self::persistedCents($row['confirmed_cents']);
        $reserved=self::persistedCents($row['reserved_cents']);
        $remaining=$proof['reservation']['after']??[];
        $total=($proof['reservation']['prior_transferred_cents']??0)+$proof['transferred_cents'];
        self::requireValid($authorized===$confirmed && $requested-$confirmed===$total+$reserved
            && $reserved===array_sum($remaining)
            && ($display['enrollment_ids']??null)===[$proof['origin']]
            && (($display['origin']??null)===(PendingRefundReservedTransferProof::isCourseCancellation($proof)?'Anul·lació de curs':'Baixa')
                ||(!PendingRefundReservedTransferProof::isCourseCancellation($proof)&&($display['origin']??null)==='Anul·lació de curs'
                    &&Fac044NativeDisposition::receiptScope($display['original_tpv_scope']??null,$proof['origin'])))
            && ($display['destination_enrollment_id']??null)===$proof['destination']
            && ($display['transferred_cents']??null)===$total
            && $this->positiveCaseLots($proof['case_id'],$proof['origin'],$locked)===$remaining);
        if (isset($proof['reservation'])) self::requireValid($confirmed===0);
        return [$requested,$authorized,$confirmed,$reserved,$reserved>0?'DECISION_REQUIRED':($confirmed>0?'COMPLETED':'CANCELLED'),
            $reserved>0?'DECISION_PENDING':'TRANSFERRED'];
    }

    /** Resolve exactly the original transfer event under the case grant.
     * This is a private server lookup, never an externally supplied plan.
     * The shared projector takes both FLOW locks before locked revalidation.
     */
    public function transferRecoveryContext(string $actor,string $id,int $version,bool $locked):array
    {
        if ($locked) $this->transactionRequired();
        self::requireValid(trim($actor)!=='' && CourseReceiptOwnershipJournal::uuid($id)
            && $version>1 && $version<=4294967295);
        $row=$this->query('SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a
            ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1'
            .($locked?' FOR UPDATE':''),[$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($row!==false);
        $current=self::persistedCents($row['version']);
        self::requireValid(in_array($current,[$version,$version+1],true));
        $proof=$this->reservedTransferProof($id,$current,$locked);
        self::requireValid($proof['case_version']+1===$version);
        if ($locked) self::requireValid($this->lockEnrollments($id)===[$proof['origin']]);
        else {
            $origins=$this->query('SELECT DISTINCT enrollment_id FROM pending_refund_lot WHERE case_id=? ORDER BY enrollment_id',[$id])
                ->fetchAll(PDO::FETCH_COLUMN);
            self::requireValid(array_map('intval',$origins)===[$proof['origin']]);
        }
        $display=json_decode($row['display_json'],true,16,JSON_THROW_ON_ERROR);
        [,,$confirmed,,$closed,$resolution]=$this->assertTransferCase($row,$display,$proof,$locked);
        if ($confirmed>0) self::requireValid($this->caseProjection($id,$current,$confirmed,$locked)[0]==='ACKNOWLEDGED');
        $status=PendingRefundReservedTransferProof::verify($this->db,$proof,$locked);
        if ($current===$version) {
            self::requireValid($row['state']==='REVIEW' && ($display['resolution']??null)==='TRANSFER_PROJECTION_PENDING');
        } else {
            self::requireValid($status==='ACKNOWLEDGED' && $row['state']===$closed
                && ($display['resolution']??null)===$resolution
                && $this->query("SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=?"
                    .($locked?' FOR UPDATE':''),[$id,$current])->fetchColumn()==='transfer_confirmed');
        }
        return ['proof'=>$proof,'status'=>$status];
    }

    /** Re-enter the existing TRANSFER PREPARE -> WEB -> ACK. No monetary
     * writer, fiscal effect, academic change, or UC028 registration here.
     * The route/case grants are not UC028 roles and never authorize a refund.
     */
    public static function recoverReservedTransfer(PDO $sif,PDO $web,string $caseId,int $version,
        array $identity,array $config,\Closure $allChannelFence,?\Closure $held=null):array
    {
        PendingRefundRuntimeOwner::assertRouteGrant($identity);
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1' || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1' || getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1'
            || $sif===$web || $sif->inTransaction() || $web->inTransaction()
            || $sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($sif->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            || !in_array($web->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)) {
            throw new \LogicException('Fresh enabled DEV transfer recovery required');
        }
        $session=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $actor=$identity['actor_id']??null;
        self::requireValid(is_string($actor) && trim($actor)!=='');
        $queue=new self($sif);
        $context=$queue->transferRecoveryContext($actor,$caseId,$version,false);
        $proof=$context['proof'];$plan=$proof['projection'];$operation=$plan['operation'];
        // Signed route grant is recorded as such; must not be used as an
        // economic UC028 role. No receipt/payment identity is invented.
        $identity['effective_role']='FAC044_WRITE';
        $audit=(new PaymentAuditContextFactory())->build($config,$identity,[],
            'RECOVER_TRANSFER','INTRANET','FAC044_RESERVED_TRANSFER');
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
        $result=(new TransitionalEnrollmentPaymentProjection())->recover($sif,$web,$operation,$audit,
            static function(PDO $s,PDO $w,array $lockedPlan)use
                ($sif,$web,$queue,$actor,$caseId,$version,$proof,$plan,$session,$allChannelFence):bool {
                if ($s!==$sif || $w!==$web || !$s->inTransaction() || !$w->inTransaction() || $lockedPlan!==$plan)
                    return false;
                PendingRefundRegistration::assertDevSessionIdentity($s,$w,$session);
                if ($queue->transferRecoveryContext($actor,$caseId,$version,true)!==['proof'=>$proof,'status'=>'PENDING'])
                    return false;
                if ($allChannelFence($s,$w,$lockedPlan)!==true || !$s->inTransaction() || !$w->inTransaction())
                    return false;
                PendingRefundRegistration::assertDevSessionIdentity($s,$w,$session);
                $matches=$queue->transferRecoveryContext($actor,$caseId,$version,true)===['proof'=>$proof,'status'=>'PENDING'];
                PendingRefundRegistration::assertDevSessionIdentity($s,$w,$session);
                return $matches && $s->inTransaction() && $w->inTransaction();
            },null,$held);
        self::requireValid(($result['status']??null)==='ACKNOWLEDGED' && ($result['operation']??null)===$operation
            && is_bool($result['reused']??null) && !$sif->inTransaction() && !$web->inTransaction());
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
        self::requireValid($queue->transferRecoveryContext($actor,$caseId,$version,false)===['proof'=>$proof,'status'=>'ACKNOWLEDGED']);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
        return ['status'=>'ACKNOWLEDGED']; // Never expose internal operation/lot IDs.
    }

    /** Mechanical closure of the ORIGINAL transfer after canonical ACK.
     * No amount, destination, projection key, fiscal effect, or new debit
     * is accepted from a browser. Apartats i rols and case manage ACL apply.
     */
    public function finalizeReservedTransfer(string $actor,string $name,string $id,int $version,string $reason):void
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development' && getenv('SIF_PENDING_REFUNDS_DEV')==='1'
            && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1' && CourseReceiptOwnershipJournal::uuid($id)
            && $version>0 && trim($name)!=='' && trim($reason)!=='' && mb_strlen($reason)<=850);
        // Initial ACL-scoped untrusted hint only for canonical lock ordering.
        $initial=$this->query('SELECT c.version FROM pending_refund_case c JOIN pending_refund_access a
            ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1',[$id,$actor])->fetchColumn();
        self::requireValid($initial!==false && in_array((int)$initial,[$version,$version+1],true));
        $proof=$this->reservedTransferProof($id,(int)$initial,false);
        $ids=[$proof['origin'],$proof['destination']];sort($ids,SORT_NUMERIC);
        foreach ($ids as $enrollment) (new Locks())->lockInscription($this->db,$enrollment);
        $row=$this->query('SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a
            ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($row!==false && in_array((int)$row['version'],[$version,$version+1],true)
            && $this->reservedTransferProof($id,(int)$row['version'],true)===$proof
            && $this->lockEnrollments($id)===[$proof['origin']]);
        $display=json_decode($row['display_json'],true,16,JSON_THROW_ON_ERROR);
        [$requested,$authorized,$confirmed,$reserved,$closed,$resolution]=$this->assertTransferCase($row,$display,$proof,true);
        self::requireValid(PendingRefundReservedTransferProof::verify($this->db,$proof)==='ACKNOWLEDGED');
        if ($confirmed>0) self::requireValid($this->caseProjection($id,(int)$row['version'],$confirmed,true)[0]==='ACKNOWLEDGED');
        if ((int)$row['version']===$version+1) {
            $prior=$this->query('SELECT action_name,actor_id,reason FROM pending_refund_event WHERE case_id=? AND version=? FOR UPDATE',
                [$id,$version+1])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($row['state']===$closed && ($display['resolution']??null)===$resolution
                && $prior && $prior['action_name']==='transfer_confirmed' && $prior['actor_id']===$actor && $prior['reason']===$reason);
            return;
        }
        self::requireValid($row['state']==='REVIEW' && ($display['resolution']??null)==='TRANSFER_PROJECTION_PENDING'
            && $version===$proof['case_version']+1);
        Policy::project($closed,$requested,$authorized,$confirmed,$reserved);
        $display['resolution']=$resolution;
        $changed=$this->query('UPDATE pending_refund_case SET state=?,display_json=?,version=version+1
            WHERE case_id=? AND version=? AND state=? AND reserved_cents=? AND confirmed_cents=? AND authorized_cents=?',
            [$closed,json_encode($display,JSON_THROW_ON_ERROR),$id,$version,'REVIEW',$reserved,$confirmed,$authorized]);
        self::requireValid($changed->rowCount()===1);
        $this->event($id,$version+1,$actor,$name,'transfer_confirmed',$reason);
    }


    /** Normalize only locked persisted rows. Zero-money fiscal review,
     * authorized refunds and already closed decisions cannot enter TRANSFER.
     * Keep all personally identifying display fields outside the handoff.
     */
    public static function courseCancellationHandoff(array $row,array $lots,string $edition,
        int $enrollment,string $event,int $version,bool $allowSettledRemainder=false): array
    {
        $key=hash('sha256',TransitionalMassCancellationFundPlan::originKey($edition,$enrollment,$event),true);
        $id=$row['case_id']??null;
        $display=json_decode((string)($row['display_json']??''),true,16,JSON_THROW_ON_ERROR);
        self::requireValid(is_string($id) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$id)===1
            && ($row['origin_key']??null)===$key && $version>0
            && self::persistedCents($row['version']??null)===$version
            && ($row['state']??null)==='DECISION_REQUIRED'
            && ($display['origin']??null)==='Anul·lació de curs'
            && ($display['cancelled_edition']??null)===$edition
            && ($display['enrollment_ids']??null)===[$enrollment]
            && in_array($display['resolution']??'DECISION_PENDING',['DECISION_PENDING','CHANGE_PENDING'],true));
        $requested=self::persistedCents($row['requested_cents']??null);
        $reserved=self::persistedCents($row['reserved_cents']??null);
        $authorized=self::persistedCents($row['authorized_cents']??null);
        $confirmed=self::persistedCents($row['confirmed_cents']??null);
        Policy::project('DECISION_REQUIRED',$requested,$authorized,$confirmed,$reserved);
        self::requireValid($requested-$confirmed===$reserved && $authorized===$confirmed && $lots!==[]
            && ($allowSettledRemainder || $confirmed===0));
        $own=[];$seen=[];$total=0;
        foreach ($lots as $lot) {
            $uuid=$lot['lot_uuid']??null;
            $n=self::persistedCents($lot['reserved_cents']??null);
            self::requireValid(self::persistedCents($lot['enrollment_id']??null)===$enrollment
                && is_string($uuid) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$uuid)===1
                && !isset($seen[$uuid]) && $n<=$reserved-$total && ($n>0 || ($allowSettledRemainder && $confirmed>0)));
            $seen[$uuid]=true;
            if ($n===0) continue;
            $own[$uuid]=$n;
            $total+=$n;
        }
        self::requireValid($total===$reserved);
        ksort($own,SORT_STRING);
        $result=['case'=>['case_id'=>$id,'origin_key'=>$key,'enrollment_id'=>$enrollment,
            'version'=>$version,'state'=>'DECISION_REQUIRED','requested_cents'=>$requested,
            'authorized_cents'=>$authorized,'confirmed_cents'=>$confirmed,'reserved_cents'=>$reserved],
            'own'=>$own];
        // An older pending change without an explicit option is not a normal
        // change by default. The new course-change owner must obtain its option.
        if (array_key_exists('change_discount_percent',$display)) {
            self::requireValid(($display['resolution']??null)==='CHANGE_PENDING');
            self::pendingChangeAllocation($display['change_discount_percent']);
            $result['change_discount_percent']=$display['change_discount_percent'];
        }
        return $result;
    }

    private static function persistedCents(mixed $value): int
    {
        self::requireValid((is_int($value)||is_string($value))
            && preg_match('/^(0|[1-9][0-9]{0,11})$/D',(string)$value)===1);
        return (int)$value;
    }

    /** A no-case outcome is not permission to discard an existing FAC044
     * decision (including a closed case), an active hold or an unacknowledged
     * projection. The owning producer must recover its durable event instead.
     * Shared by individual and mass cancellation, under the same FLOW lock.
     */
    private function assertNoCaseDisposition(int $enrollment,string $originKey): void
    {
        $this->transactionRequired();
        (new Locks())->lockInscription($this->db,$enrollment);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->db,[$enrollment]);
        $old=$this->query('SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
            [hash('sha256',$originKey,true)])->fetchColumn();
        self::requireValid($old===false && $this->reservations($enrollment)===[]);
        $this->transactionRequired();
    }

    /** #2113 server-side handoff after approval. No browser data or guessed lot selection. */
    public function reserveCancellation(string $eventId,int $enrollment,string $choice,
        int $released,int $requested,string $caseId,string $actor,string $name,
        array $display,array $lots,array $grants,callable $commercialEvidence,?array $receiptScope=null): ?string
    {
        $this->transactionRequired();
        self::requireValid(trim($eventId)!=='' && $enrollment>0);
        $decision=self::cancellationDecision($choice,$released,$requested);
        $originKey='BAIXA:'.$enrollment.':'.$eventId;
        if ($decision===null) {
            self::requireValid($lots===[]);
            // KEEP and NO_PAYMENT create no case, but must not contradict a
            // previously recorded refund decision or a pending WEB projection.
            // FAC044 owns this absence check; the cancellation owner retains
            // independent approval, fiscal evidence and the whole fund split.
            $this->assertNoCaseDisposition($enrollment,$originKey);
            return null;
        }
        $total=0;
        foreach ($lots as $part) {
            self::requireValid(($part['enrollment_id']??null)===$enrollment && is_int($part['cents']??null)
                && $part['cents']>0);
            $total+=$part['cents'];
        }
        self::requireValid($total===($decision?$released:$requested));
        $display['origin']='Baixa';
        unset($display['kept_at_origin_cents']);
        if ($choice==='REFUND_PARTIAL') $display['kept_at_origin_cents']=$released-$requested;
        return $this->reserveDirect($caseId,$originKey,$actor,$name,
            $display,$lots,$grants,$decision,$commercialEvidence,$receiptScope);
    }

    /** #2179 receipt-only composition for FAC044, not a transfer approval.
     * The owner supplies independent protection and current receipt approval
     * readers; no caller-supplied ownership/consent substitution. The existing
     * #2179/#2182 adapters own the proof and snapshot, not FAC044.
     * Lazy composition preserves zero-money and already-reserved paths which
     * do not need a new receipt read. The callback never changes transactions.
     */
    public function receiptCommercialEvidence(PDO $web,\Closure $protection,
        \Closure $receiptApproval,?PendingRefundApprovedIntake $intake=null,bool $receiptFallback=false): \Closure
    {
        $this->transactionRequired();
        if (getenv('SIF_ENV')!=='development' || $web===$this->db
            || !$web->inTransaction() || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Locked separate DEV evidence connections required');
        }
        $sif=$this->db;
        return static function(PDO $db,int $enrollment,array $roots,?int $destination=null)
            use($sif,$web,$protection,$receiptApproval,$intake,$receiptFallback):array {
            if ($db!==$sif || !$sif->inTransaction() || !$web->inTransaction()
                || $destination!==null || $enrollment<=0
                || !is_callable([CourseTermsFundEvidence::class,'commercialEvidence'])) {
                throw new \LogicException('FAC044 receipt-only evidence unavailable or outside scope');
            }
            $providers=$intake===null?[
                'protection'=>$protection,
                'ownership_receipt_only'=>true,
                'ownership_receipt_approval'=>$receiptApproval,
            ]:[
                'protection'=>$intake->protection(...),
                'ownership'=>$intake->ownership(...),
            ];
            $reader=CourseTermsFundEvidence::commercialEvidence($web,$providers);
            try{$result=$reader($db,$enrollment,$roots,null);}
            catch(\Prisma\Sif\Exception\SifException $e){
                if(!$receiptFallback||$e->getCode()!==503)throw $e;
                // Cancellation-only fallback when the personal certificate
                // store is unavailable. Protection is still evaluated by the
                // same authority, and the next step re-reads the exact receipt.
                $reader=CourseTermsFundEvidence::commercialEvidence($web,[
                    'protection'=>$protection,'ownership'=>static fn():array=>[]]);
                $result=$reader($db,$enrollment,$roots,null);
            }
            if (!$sif->inTransaction() || !$web->inTransaction()) {
                throw new \LogicException('FAC044 evidence owner lost transaction');
            }
            return $result;
        };
    }

    /** Canonical #2008 mass-cancellation entry with #2179 receipt evidence.
     * Same FAC044 origin key, locks, reservation and idempotency as before.
     * A missing/revoked owner remains REVIEW via the shared availability
     * checks; never reinterpret an unverifiable positive amount as zero.
     */
    public function reserveCourseCancellationWithReceiptEvidence(PDO $web,int $enrollment,
        string $edition,string $actor,string $name,callable $readApproved,
        \Closure $protection,\Closure $receiptApproval,?array $refundConfig=null): ?string
    {
        $evidence=$this->receiptCommercialEvidence($web,$protection,$receiptApproval,null,true);
        return $this->reserveCourseCancellation($enrollment,$edition,$actor,$name,$readApproved,$evidence,$refundConfig);
    }

    /**
     * Trusted bulk-cancellation producer only. The caller must re-read the
     * committed academic cancellation and verified fiscal/fund evidence under
     * the enrollment lock. No browser payload, academic write or fiscal writer.
     * Same edition/enrollment is the durable idempotency identity.
     */
    public function reserveCourseCancellation(int $enrollment,string $edition,string $actor,string $name,
        callable $readApproved,callable $commercialEvidence,?array $refundConfig=null): ?string
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development' && $enrollment>0
            && trim($edition)!=='' && strlen($edition)<=160 && trim($actor)!=='');
        (new Locks())->lockInscription($this->db,$enrollment);
        $a=$readApproved($this->db,$enrollment,$edition);
        $this->transactionRequired();
        self::requireValid(($a['approved']??null)===true && ($a['enrollment_id']??null)===$enrollment
            && ($a['edition']??null)===$edition && is_array($a['display']??null)
            && is_array($a['lots']??null) && is_array($a['grants']??null)
            && is_int($a['released_cents']??null) && $a['released_cents']>=0
            && is_string($a['case_id']??null));
        $display=$a['display'];
        $display['origin']='Anul·lació de curs';
        $display['cancelled_edition']=$edition;
        $display['cancellation_date']=$a['cancellation_date']??null;
        $display['fiscal_status']=$a['fiscal_status']??null;
        unset($display['kept_at_origin_cents'],$display['destination_enrollment_id']);
        self::requireValid(self::validCourseCancellationDisplay($display));
        $total=0;
        foreach ($a['lots'] as $part) {
            self::requireValid(($part['enrollment_id']??null)===$enrollment
                && is_int($part['cents']??null) && $part['cents']>0 && $part['cents']<=999999999999);
            $total+=$part['cents'];
            self::requireValid($total<=999999999999);
        }
        self::requireValid($total===$a['released_cents']);
        $key='ANUL_CURS:'.hash('sha256',json_encode([$edition,$enrollment],JSON_THROW_ON_ERROR));
        // A linked origin remains occupied even after its original hold is
        // consumed or released. No second case on a later cancellation replay.
        $linked=$this->linkedCancellation($enrollment,$key);
        if ($linked!==null || array_key_exists('reuse',$a)) {
            return $this->reuseCancellation($enrollment,$key,$actor,$name,$a,$display,$linked,$commercialEvidence,$refundConfig);
        }
        if ($total===0 && $display['fiscal_status']==='NOT_REQUIRED') {
            $this->assertNoCaseDisposition($enrollment,$key);
            return null;
        }
        // Existing reservations from other origins are not silently superseded.
        // The producer must reconcile them; never reserve the same funds twice.
        $existing=$this->query('SELECT DISTINCT c.case_id FROM pending_refund_case c
            JOIN pending_refund_lot l ON l.case_id=c.case_id
            WHERE l.enrollment_id=? AND l.reserved_cents>0 AND c.origin_key<>?',
            [$enrollment,hash('sha256',$key,true)])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid($existing===[]);
        if ($total===0) {
            self::requireValid($display['fiscal_status']==='PENDING_REVIEW' && !empty($display['invoices']));
            return $this->reserve($a['case_id'],$key,$actor,$name,$display,[],$a['grants'],true,
                static fn()=>throw new \LogicException('No monetary reservation'),$enrollment);
        }
        return $this->reserveDirect($a['case_id'],$key,$actor,$name,$display,$a['lots'],$a['grants'],true,$commercialEvidence);
    }

    /** Both zero and positive native cases occupy the original course
     * cancellation permanently, even after an independent resolution. */
    private function assertNoSpecialistOrigin(int $enrollment,string $edition):void
    {
        $prior=$this->query("SELECT case_id FROM pending_refund_case
            WHERE JSON_UNQUOTE(JSON_EXTRACT(display_json,'$.cancelled_edition'))=?
            AND JSON_CONTAINS(JSON_EXTRACT(display_json,'$.enrollment_ids'),?)
            AND JSON_EXTRACT(display_json,'$.specialist_role') IS NOT NULL
            LIMIT 1 FOR UPDATE",[$edition,json_encode($enrollment,JSON_THROW_ON_ERROR)])->fetchColumn();
        self::requireValid($prior===false);
    }

    /** CUR010 native specialist receiver. The caller has independently reconciled
     * the graph, root, academic journal, payer evidence and full current snapshot.
     * Each role gets its own origin, exact lots, grants and initial decision event.
     * No partial commit: caller rolls back every partition on any failure. */
    public function reserveSpecialistCourseCancellation(array $binding,array $partitions,string $name,
        callable $snapshot):array
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development'
            && getenv('SIF_PENDING_REFUNDS_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
            && getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1');
        $id=$binding['enrollment_id'];$actor=$binding['actor'];$edition=$binding['edition_id'];
        (new Locks())->lockInscription($this->db,$id);
        $base=CourseCancellationPendingDecision::originKey($edition,$id,$binding['event_uuid']);
        // Never reinterpret an older ordinary or external hold as a new one.
        self::requireValid($this->linkedCancellation($id,$base)===null
            && $this->query('SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
                [hash('sha256',$base,true)])->fetchColumn()===false
            && $this->reservations($id)===[]);
        $this->assertNoSpecialistOrigin($id,$edition);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->db,[$id]);
        $parts=CourseCancellationSpecialistFac044::validatePartitions($binding,$partitions);
        $out=[];
        foreach ($parts as $role=>$part) {
            $key=CourseCancellationSpecialistFac044::originKey($binding,$role);
            // Even a closed case or zero-money entitlement occupies the origin.
            self::requireValid($this->query('SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
                [hash('sha256',$key,true)])->fetchColumn()===false);
            $case=(new UuidGenerator())->generate();
            $display=$part['display'];
            $display['origin']='Anul·lació de curs';$display['cancelled_edition']=$edition;
            $display['specialist_role']=$role==='REGAL'?'REGAL':($role==='STUDENT'?'ALUMNE':($role==='ENTITY'?'ENTITAT':$binding['owner']));
            $display['reason']='CURS ANUL·LAT · Pendent de decidir';
            $display['fiscal_status']=$role==='REGAL'?'ENTITLEMENT_PENDING':($part['invoice_ids']===[]?'NOT_REQUIRED':'PENDING_REVIEW');
            unset($display['kept_at_origin_cents'],$display['destination_enrollment_id']);
            $amount=array_sum($part['lots']);
            $lots=[];
            foreach ($part['lots'] as $lot=>$cents) $lots[$lot]=['enrollment_id'=>$id,'cents'=>$cents];
            $entitlement=$role==='REGAL';
            $kind=$entitlement?'ENTITLEMENT_REVIEW':($amount>0?'DECISION_REQUIRED':($part['invoice_ids']!==[]?'FISCAL_REVIEW':'NO_CASE'));
            if ($kind==='NO_CASE') {$out[$role]=['case_id'=>null,'cents'=>0,'kind'=>$kind];continue;}
            if ($amount>0) {
                // Same physical root occupancy and availability guard as the
                // direct writer; no reattribution, protection release or refund.
                $written=$this->reserve($case,$key,$actor,$name,$display,$lots,$part['grants'],true,
                    function(PDO $db,int $enrollment)use($snapshot,$part,$id):array{
                        self::requireValid($db===$this->db && $enrollment===$id);
                        $source=$snapshot($db,$enrollment);
                        $this->assertNewProducerReceiptCase($enrollment,$part['lots'],$source);
                        return $source;
                    });
            } else {
                $written=$this->reserveInternal($case,$key,$actor,$name,$display,[],$part['grants'],true,
                    static fn()=>throw new \LogicException('No monetary reservation'),$id,null,null,$entitlement);
            }
            self::requireValid($written===$case);
            $out[$role]=['case_id'=>$case,'cents'=>$amount,'kind'=>$kind];
        }
        return $out;
    }

    public function assertIndividualSpecialistReady(int $id):void
    {
        $this->transactionRequired();
        (new Locks())->lockInscription($this->db,$id);
        self::requireValid($this->reservations($id)===[]);
        self::requireValid($this->query("SELECT case_id FROM pending_refund_case
            WHERE JSON_UNQUOTE(JSON_EXTRACT(display_json,'$.origin')) IN ('Baixa','Anul·lació de curs')
            AND JSON_CONTAINS(JSON_EXTRACT(display_json,'$.enrollment_ids'),?)
            LIMIT 1 FOR UPDATE",[json_encode($id,JSON_THROW_ON_ERROR)])->fetchColumn()===false);
    }

    /** Individual withdrawal only; caller holds the complete family lease and
     * an independently verified WEB academic receipt. Atomic with its SIF ACK. */
    public function reserveIndividualSpecialistCancellation(array $binding,array $partitions,
        string $request,string $reason,callable $snapshot):array
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development' && ManualLinkedRuntime::fenceEnabled()
            && getenv('SIF_PENDING_REFUNDS_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
            && getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'
            && in_array($binding['owner'],['PACK','GRUP','USOC'],true));
        $id=$binding['enrollment_id'];$actor=$binding['actor'];
        (new Locks())->lockInscription($this->db,$id);
        $this->assertIndividualSpecialistReady($id);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->db,[$id]);
        $parts=CourseCancellationSpecialistFac044::validatePartitions($binding,$partitions);
        $out=[];
        foreach($parts as $role=>$part){
            $key=CourseCancellationSpecialistFac044::individualOriginKey($binding,$role);
            self::requireValid($this->query('SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
                [hash('sha256',$key,true)])->fetchColumn()===false);
            $display=$part['display'];
            $display['origin']='Baixa';$display['reference']=$request;
            $display['reason']=$reason.' · Pendent de decidir';
            $display['specialist_role']=$role==='STUDENT'?'ALUMNE':($role==='ENTITY'?'ENTITAT':$binding['owner']);
            $display['fiscal_status']=$part['invoice_ids']===[]?'NOT_REQUIRED':'PENDING_REVIEW';
            $amount=array_sum($part['lots']);
            if($amount===0&&$part['invoice_ids']===[]){$out[$role]=['case_id'=>null,'cents'=>0];continue;}
            $case=(new UuidGenerator())->generate();$lots=[];
            foreach($part['lots'] as $lot=>$cents)$lots[$lot]=['enrollment_id'=>$id,'cents'=>$cents];
            $written=$this->reserve($case,$key,$actor,$actor,$display,$lots,$part['grants'],true,
                function(PDO $db,int $enrollment)use($snapshot,$part,$id):array{
                    self::requireValid($db===$this->db&&$enrollment===$id);
                    $source=$snapshot($db,$enrollment);
                    $this->assertNewProducerReceiptCase($enrollment,$part['lots'],$source);
                    return $source;
                },$amount===0?$id:null);
            self::requireValid($written===$case);
            $out[$role]=['case_id'=>$case,'cents'=>$amount];
        }
        return $out;
    }

    /** UC013 explicitly deferred its entity decision. The invoice account
     * is not a student's source lot, and this intake is not a refund approval.
     * Called within the lifecycle completion transaction, with private evidence. */
    public function recordDeferredUsocEntity(int $id,int $idpag,string $request,string $actor,array $payer,array $decision):?string
    {
        $this->transactionRequired();
        self::requireValid(UsocEntityRefundOwner::selected()&&ManualLinkedRuntime::fenceEnabled()
            &&getenv('SIF_PENDING_REFUNDS_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
            &&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'&&$id>0&&$idpag>0&&$actor!==''
            &&preg_match('/^[A-Za-z0-9._:-]{1,120}$/D',$request)===1);
        $deferredEconomy=$decision['economic_action']==='DEFER_REFUND';
        $deferredFiscal=$decision['fiscal_action']==='DEFER_FISCAL';
        if(!$deferredEconomy&&!$deferredFiscal)return null;
        $invoice=$payer['invoice_uuid']??null;
        self::requireValid(is_string($invoice)&&CourseReceiptOwnershipJournal::uuid($invoice));
        $account=UsocEntityRefundOwner::lockedAccount($this->db,$id,$invoice);
        self::requireValid($account['idpag']===$idpag&&($payer['payer_role']??null)==='entity');
        $amount=$deferredEconomy?$account['paid_cents']:0;
        if($amount===0&&!$deferredFiscal)return null;
        $frozen=$account['document'];$billing=$frozen['payload']['billing'];
        $name=trim((string)($billing['name']??''));$dni=trim((string)($billing['nif']??$billing['document']??''));
        self::requireValid($name!==''&&$dni!=='');
        $concepts=[];
        foreach($frozen['payload']['lines'] as $line){
            $concept=trim((string)($line['concept']??''));
            if($concept!=='')$concepts[$concept]=true;
        }
        self::requireValid($concepts!==[]);
        $charges=[];
        foreach($account['entries'] as $entry){
            if(!in_array($entry['TIPUS_MOVIMENT'],['CHARGE','COMPENSATION'],true))continue;
            $r=$this->query("SELECT DS_ORDER,METODE,DATA_MOVIMENT FROM payment_transaction WHERE UUID_PAYMENT=? AND ESTAT='CONFIRMED' FOR UPDATE",
                [$entry['UUID_PAYMENT']])->fetch(PDO::FETCH_ASSOC);
            self::requireValid(is_array($r)&&is_string($r['METODE']));
            $charges[]=['reference'=>$r['DS_ORDER']?:$entry['UUID_PAYMENT'],'owner'=>'Entitat USOC','method'=>$r['METODE'],
                'cents'=>\Prisma\Sif\Domain\DecimalAmount::cents($entry['IMPORT_ASSIGNAT']),'date'=>$r['DATA_MOVIMENT']];
        }
        // Display the actual payer, not the student or the student's balance.
        // Exclude from the enrollment summary (no student-side funds).
        $display=['reference'=>$request,'student'=>$name,'dni'=>$dni,'course'=>implode(' · ',array_keys($concepts)),
            'course_code'=>'USOC','origin'=>'Baixa','enrollment_ids'=>[],'specialist_role'=>'ENTITAT',
            'usoc_entity_account'=>true,'reason'=>'Quota de l’entitat · circuit UC013 independent',
            'fiscal_status'=>$deferredFiscal?'PENDING_REVIEW':'NOT_REQUIRED',
            'invoices'=>[['number'=>$frozen['invoice']['num_visible'],'type'=>$frozen['invoice']['type'],'related'=>null,'cents'=>$account['total_cents']]],
            'charges'=>$charges];
        $proof=['schema'=>'FAC044_USOC_ENTITY_V1','request'=>$request,'enrollment_id'=>$id,'idpag'=>$idpag,
            'account'=>$account['financing_case'],'invoice_uuid'=>$invoice,'invoice_hash'=>$account['invoice_hash'],
            'available_cents'=>$account['paid_cents'],'deferred_economic'=>$deferredEconomy,'deferred_fiscal'=>$deferredFiscal];
        $key=hash('sha256','UC013|ENTITY|'.$invoice,true);
        $hash=hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR),true);
        $existing=$this->query('SELECT case_id,input_hash FROM pending_refund_case WHERE origin_key=? FOR UPDATE',[$key])->fetch(PDO::FETCH_ASSOC);
        if($existing){self::requireValid(hash_equals($existing['input_hash'],$hash));return $existing['case_id'];}
        $case=(new UuidGenerator())->generate();$state=$amount>0?'REVIEW':'FISCAL_REVIEW';
        Policy::project($state,$amount,0,0,0);
        $this->query('INSERT INTO pending_refund_case
            (case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,confirmed_cents,reserved_cents)
            VALUES (?,?,?,?,?,?,?,?,?)',[$case,$key,$hash,json_encode($display,JSON_THROW_ON_ERROR),$state,$amount,0,0,0]);
        $this->query('INSERT INTO pending_refund_access(case_id,actor_id,can_manage,can_decide) VALUES(?,?,0,0)',[$case,$actor]);
        $this->event($case,1,$actor,$actor,'usoc_entity_review','Pendent de resolució pel propietari del compte fiscal de l’entitat.',$proof);
        return $case;
    }

    /** Existing FAC044 event journal is the durable origin association.
     * Only the internal writer can attach structured allocation metadata to
     * a note. Include closed cases; no reliance on a still-positive hold.
     * Caller already owns FLOW for this enrollment.
     */
    private function linkedCancellation(int $enrollment,string $key):?array
    {
        $this->transactionRequired();
        $rows=$this->query("SELECT e.case_id,e.actor_id,e.allocation_json FROM pending_refund_event e
            WHERE e.action_name='note'
            AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.schema'))='FAC044_CANCELLATION_LINK_V1'
            AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.origin'))=?
            AND EXISTS (SELECT 1 FROM pending_refund_lot l
                WHERE l.case_id=e.case_id AND l.enrollment_id=?)
            LIMIT 2 FOR UPDATE NOWAIT",[hash('sha256',$key),$enrollment])->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(count($rows)<=1);
        return $rows[0]??null;
    }

    /** Explicit persisted producer approval only. No automatic reuse by
     * amount, student, payer, or a guessed case. A note links the academic
     * origin without changing the prior economic decision or its grants.
     * A caller must roll back the entire transaction on every exception.
     */
    private function reuseCancellation(int $enrollment,string $key,string $actor,string $name,
        array $a,array $display,?array $linked,callable $commercialEvidence,?array $refundConfig):string
    {
        $reuse=$a['reuse']??null;
        $event=$a['cancellation_event']??null;
        self::requireValid(is_array($reuse) && is_string($event)
            && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$event)===1
            && is_string($reuse['baixa_event']??null) && trim($reuse['baixa_event'])!==''
            && strlen($reuse['baixa_event'])<=160
            && is_int($reuse['version']??null) && $reuse['version']>0 && $reuse['version']<4294967295
            && is_string($reuse['case_id']??null) && $reuse['case_id']===$a['case_id']
            && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$a['case_id'])===1
            && $a['released_cents']>0 && trim($name)!=='');
        $id=$reuse['case_id'];
        $parts=$a['lots'];ksort($parts,SORT_STRING);
        $grants=$a['grants'];
        $registrations=$reuse['settlements']??[];
        self::requireValid(is_array($registrations) && array_is_list($registrations)
            && count($registrations)<=100);
        foreach ($registrations as $registration) self::requireValid(is_string($registration)
            && preg_match('/^[a-f0-9]{64}$/D',$registration)===1);
        self::requireValid(count(array_unique($registrations))===count($registrations));
        sort($registrations,SORT_STRING);
        $input=[$id,$reuse['version'],$reuse['baixa_event'],$event,$actor,$a['released_cents'],$parts,$grants,$display];
        // Preserve the original V1 hash for already-linked full reservations.
        if ($registrations!==[]) $input[]=$registrations;
        $retention=$reuse['retention']??null;
        if (array_key_exists('retention',$reuse)) {
            self::requireValid(is_array($retention) && count($retention)===2
                && is_string($retention['request_id']??null)
                && preg_match('/^CANCEL-[a-f0-9]{32}$/D',$retention['request_id'])===1
                && is_string($retention['decision_hash']??null)
                && preg_match('/^[a-f0-9]{64}$/D',$retention['decision_hash'])===1);
            // Tagged extension preserves all earlier link hashes.
            $input[]=['retention'=>['request_id'=>$retention['request_id'],
                'decision_hash'=>$retention['decision_hash']]];
        }
        $originalReservation=$reuse['original_reservation']??null;
        if (array_key_exists('original_reservation',$reuse)) {
            self::requireValid(is_array($originalReservation) && count($originalReservation)===2
                && is_string($originalReservation['request_id']??null)
                && preg_match('/^CANCEL-[a-f0-9]{32}$/D',$originalReservation['request_id'])===1
                && is_string($originalReservation['decision_hash']??null)
                && preg_match('/^[a-f0-9]{64}$/D',$originalReservation['decision_hash'])===1);
            $input[]=['original_reservation'=>['request_id'=>$originalReservation['request_id'],
                'decision_hash'=>$originalReservation['decision_hash']]];
        }
        $splitVersion=$reuse['split_version']??null;
        if (array_key_exists('split_version',$reuse)) {
            self::requireValid($retention===null && is_int($splitVersion)
                && $splitVersion>=2 && $splitVersion<=$reuse['version']);
            $input[]=['split_version'=>$splitVersion];
        }
        $proof=['schema'=>'FAC044_CANCELLATION_LINK_V1','origin'=>hash('sha256',$key),
            'proof'=>hash('sha256',json_encode($input,JSON_THROW_ON_ERROR))];
        // Never allow an alias alongside an actual mass-cancellation case.
        self::requireValid($this->query('SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
            [hash('sha256',$key,true)])->fetchColumn()===false);
        $row=$this->query('SELECT c.* FROM pending_refund_case c
            JOIN pending_refund_access a ON c.case_id=a.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 AND a.can_decide=1 FOR UPDATE',
            [$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($row!==false && $row['origin_key']===hash('sha256',
            'BAIXA:'.$enrollment.':'.$reuse['baixa_event'],true));
        if ($linked!==null) {
            $saved=json_decode($linked['allocation_json'],true,16,JSON_THROW_ON_ERROR);
            self::requireValid($linked['case_id']===$id && $linked['actor_id']===$actor
                && is_array($saved) && count($saved)===3
                && ($saved['schema']??null)===$proof['schema'] && ($saved['origin']??null)===$proof['origin']
                && ($saved['proof']??null)===$proof['proof']);
            $this->transactionRequired();
            return $id;
        }
        // A physical enrollment can only link its individual case to one
        // mass origin. An approved replay uses the immutable note above.
        self::requireValid($this->query("SELECT version FROM pending_refund_event
            WHERE case_id=? AND action_name='note'
            AND JSON_UNQUOTE(JSON_EXTRACT(allocation_json,'$.schema'))='FAC044_CANCELLATION_LINK_V1'
            LIMIT 1 FOR UPDATE NOWAIT",[$id])->fetchColumn()===false);
        $lots=$this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY enrollment_id,lot_uuid FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
        $consumed=$this->verifiedReuseConsumption($row,$enrollment,$registrations,$actor,$refundConfig);
        $retained=$this->verifiedReuseRetention($row,$enrollment,$reuse['baixa_event'],$retention,$parts,$consumed);
        $splitRetained=$this->verifiedReuseSplit($row,$enrollment,$splitVersion,$parts,$consumed,$originalReservation!==null);
        $verifiedOriginal=null;
        if ($originalReservation!==null)
            $verifiedOriginal=$this->verifyNativeOriginalReservation($row,$enrollment,$actor,$originalReservation,$parts,$consumed,$splitRetained);
        if ($splitRetained!==[]) $retained=array_sum($splitRetained);
        $own=self::validateCancellationReuse($row,$lots,$enrollment,$reuse['version'],$a['released_cents'],$parts,$display,$consumed,$retained,$splitRetained);
        // No ACL expansion. Every grant requested by the mass producer must
        // already be covered by the original case's permissions.
        self::requireValid($grants!==[]);
        foreach ($grants as $grant) {
            self::requireValid(is_string($grant['actor_id']??null) && trim($grant['actor_id'])!==''
                && is_bool($grant['manage']??null) && is_bool($grant['decide']??null));
            $old=$this->query('SELECT can_manage,can_decide FROM pending_refund_access
                WHERE case_id=? AND actor_id=? FOR UPDATE',[$id,$grant['actor_id']])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($old!==false && (!$grant['manage']||(int)$old['can_manage']===1)
                && (!$grant['decide']||(int)$old['can_decide']===1));
        }
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->db,[$enrollment]);
        $held=$this->reservations($enrollment);ksort($held,SORT_STRING);
        self::requireValid($held===$own);
        $reader=new TransitionalEnrollmentFundSnapshot();
        $receiptScope=json_decode($row['display_json'],true,16,JSON_THROW_ON_ERROR)['original_tpv_scope']??null;
        $view=$this->lockedAvailability($enrollment,static fn(PDO $db,int $id):array=>
            $reader->read($db,$id,$commercialEvidence),$receiptScope);
        self::requireValid($view['status']==='CALCULATED' && $view['reserved_cents']===$a['released_cents']
            && $view['held_cents']-$view['protected_cents']===$a['released_cents']
            && ($retained===0 || $view['protected_cents']===$retained)
            && $view['available_cents']===0);
        $this->transactionRequired();
        // Native ordinary full-release children become visibly course
        // cancellations; the original BAIXA origin and link remain immutable.
        $historicalDisplay=$verifiedOriginal!==null
            && CourseCancellationPendingDecision::historicalFullHold($verifiedOriginal,$a)
            && ($verifiedOriginal['decision']['administrative_reason']??null)==='CURS ANUL·LAT'
            && ($verifiedOriginal['result']['communication']['status']??null)==='SUPPRESSED';
        if ($historicalDisplay) {
            $root=(new \Prisma\Sif\Repository\EditionCancellationManifestRepository())
                ->child($this->db,$event,$a['edition'],$enrollment,$actor);
            self::requireValid($root['baixa_request']===$originalReservation['request_id']);
        }
        $nativeDisplay=($receiptScope!==null||$historicalDisplay) && $retention===null && $splitVersion===null && $registrations===[]
            && $originalReservation!==null && ($row['state']??null)==='DECISION_REQUIRED';
        $changed=$this->query('UPDATE pending_refund_case SET version=version+1'.($nativeDisplay?',display_json=?':'').'
            WHERE case_id=? AND version=? AND state=? AND requested_cents=? AND authorized_cents=?
            AND confirmed_cents=? AND reserved_cents=?',
            array_merge($nativeDisplay?[json_encode($display,JSON_THROW_ON_ERROR)]:[],[$id,$reuse['version'],$row['state'],$row['requested_cents'],$row['authorized_cents'],
                $row['confirmed_cents'],$row['reserved_cents']]));
        self::requireValid($changed->rowCount()===1);
        $this->event($id,$reuse['version']+1,$actor,$name,'note','Vinculació a anul·lació de curs (expedient existent)',$proof);
        $this->transactionRequired();
        return $id;
    }

    /** A native handoff never treats today's remaining balance as the original
     * authorized lots. Reconstruct the original selection from the remaining
     * parts and independently checked UC028 settlements, then compare its hash. */
    private function verifyNativeOriginalReservation(array $row,int $enrollment,string $actor,
        array $reference,array $parts,array $consumed,array $splitRetained=[]):array
    {
        $repo=new \Prisma\Sif\Repository\EnrollmentCancellationCaseRepository(new UuidGenerator());
        $original=$repo->findByRequestId($this->db,$reference['request_id'],true);
        self::requireValid(is_array($original) && ($original['UUID_CASE']??null)===$row['case_id']
            && ($original['ACTOR_ID']??null)===$actor && ($original['DECISION_HASH']??null)===$reference['decision_hash']
            && self::persistedCents($original['ENROLLMENT_ID']??null)===$enrollment
            && in_array($original['STATE']??null,['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true));
        $stored=json_decode((string)($original['DECISION_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        $result=json_decode((string)($original['RESULT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        self::requireValid(is_array($stored) && is_array($result));
        $decision=CourseCancellationPendingDecision::restoreDecision($stored,$reference['decision_hash']);
        self::requireValid(($result['reservation_id']??null)===$row['case_id']
            && EnrollmentCancellationReservation::traceMatches($this->db,$original,$decision,$result));
        $selection=[];
        foreach ($parts as $lot=>$part) {
            self::requireValid(is_int($part['cents']??null) && $part['cents']>0);
            $selection[$lot]=$part['cents'];
        }
        foreach ($consumed as $lot=>$n) $selection[$lot]=($selection[$lot]??0)+$n;
        if ($splitRetained!==[]) self::requireValid(($decision['economic_action']??null)==='REVIEW' && ($decision['keep']??null)===0);
        foreach ($splitRetained as $lot=>$n) $selection[$lot]=($selection[$lot]??0)+$n;
        ksort($selection,SORT_STRING);
        self::requireValid(array_sum($selection)===self::persistedCents($row['requested_cents'])
            && array_sum($selection)===($decision['refund']??-1)+($decision['hold']??-1)
            && hash_equals($decision['parts_hash'],hash('sha256',json_encode($selection,JSON_THROW_ON_ERROR))));
        $this->transactionRequired();
        return ['case'=>$original,'decision'=>$decision,'result'=>$result];
    }

    /** Read the original UC028 effects and durable projection ACKs, not an
     * amount inferred from the current residual. Trusted config is supplied
     * by the server owner, never the persisted approval/browser. No writes.
     */
    private function verifiedReuseConsumption(array $row,int $enrollment,array $registrations,
        string $actor,?array $config):array
    {
        $this->transactionRequired();
        $confirmed=self::persistedCents($row['confirmed_cents']??null);
        $id=$row['case_id'];
        $settlements=$this->query('SELECT registration_id,uuid_payment,cents,version FROM pending_refund_settlement
            WHERE case_id=? ORDER BY registration_id LIMIT 101 FOR UPDATE NOWAIT',[$id])->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(array_column($settlements,'registration_id')===$registrations);
        if ($confirmed===0) {
            self::requireValid($registrations===[]);
            return [];
        }
        self::requireValid($row['state']==='PARTIAL' && $registrations!==[] && $config!==null
            && ($config['refund_registration']['enabled']??null)===true
            && ($config['refund_registration']['transitional_only']??null)===true);
        $workflow=new RefundRegistrationWorkflow($this->db,$config);
        self::requireValid($workflow->usesTransitionalProjectionConnection($this->db)===true);
        $consumed=[];$total=0;
        foreach ($settlements as $settlement) {
            $registration=$settlement['registration_id'];
            $n=self::persistedCents($settlement['cents']);
            self::requireValid($n>0 && $n<=$confirmed-$total
                && self::persistedCents($settlement['version'])<=self::persistedCents($row['version']));
            $plan=$workflow->verifiedSettledTransitionalProjectionPlan($registration);
            $handoff=$workflow->verifiedTransitionalSettlementHandoff($registration,$id);
            $joint=isset(((new RefundRegistrationJournal())->load($this->db,$registration))['reservation_proof']['cases']);
            self::requireValid(($joint||($plan['pending_case_id']??null)===$id) && ($handoff['pending_case_id']??null)===$id
                && ($plan['case_id']??null)===$registration && ($plan['uuid_payment']??null)===$settlement['uuid_payment']
                && ($plan['currency']??null)==='EUR'
                && ($joint?($handoff['plan']['refund_cents']??null)===$n:(($plan['refund_cents']??null)===$n
                && ($handoff['plan']??null)===array_diff_key($plan,['pending_case_id'=>true]))));
            $selection=$handoff['reserved_selection']??null;
            self::requireValid(is_array($selection) && array_keys($selection)===[$enrollment]
                && is_array($selection[$enrollment]) && $selection[$enrollment]!==[]);
            $subtotal=0;
            foreach ($selection[$enrollment] as $lot=>$cents) {
                self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                    && is_int($cents) && $cents>0 && $cents<=$n-$subtotal);
                $consumed[$lot]=($consumed[$lot]??0)+$cents;
                $subtotal+=$cents;
            }
            self::requireValid($subtotal===$n);
            $projection=$this->projectionForRegistration($registration,true);
            $manifest=$projection['plan'];
            $baseline=$handoff['baseline']??null;
            if($joint){
                self::requireValid(is_array($baseline)&&array_keys($baseline)===[$enrollment]
                    &&$projection['acknowledged']===true
                    &&$this->projectionRecoveryPayment($id,$actor,$manifest,true)===$settlement['uuid_payment']);
                $matching=array_values(array_filter($manifest['rows'],static fn($r)=>$r['enrollment_id']===$enrollment));
                self::requireValid(count($matching)===1&&$matching[0]['idpag']===$baseline[$enrollment]['idpag']
                    &&$matching[0]['before_cents']===$baseline[$enrollment]['before_cents']
                    &&$matching[0]['before_cents']-$matching[0]['after_cents']>=$n);
                $total+=$n;continue;
            }
            self::requireValid(is_array($baseline) && array_keys($baseline)===[$enrollment]
                && $projection['acknowledged']===true
                && $this->projectionRecoveryPayment($id,$actor,$manifest,true)===$settlement['uuid_payment']
                && count($manifest['rows'])===1 && $manifest['rows'][0]['enrollment_id']===$enrollment
                && $manifest['rows'][0]['idpag']===($baseline[$enrollment]['idpag']??null)
                && $manifest['rows'][0]['before_cents']===($baseline[$enrollment]['before_cents']??null)
                && $manifest['rows'][0]['before_cents']-$manifest['rows'][0]['after_cents']===$n
                && count($plan['enrollments'])===1 && $plan['enrollments'][0]['enrollment_id']===$enrollment
                && $plan['enrollments'][0]['refund_cents']===$n);
            $moves=$plan['enrollments'][0]['movement_uuids'];sort($moves,SORT_STRING);
            self::requireValid($moves===$manifest['movements']);
            $total+=$n;
        }
        self::requireValid($total===$confirmed);
        $this->transactionRequired();
        return $consumed;
    }

    /** Initial REFUND_PARTIAL decision only. Reuse the #2113 durable
     * decision and trace verifier, not display text as consent. Later split
     * decisions require a separate immutable approval contract.
     */
    private function verifiedReuseRetention(array $row,int $enrollment,string $baixaEvent,
        ?array $reference,array $parts,array $consumed):int
    {
        $this->transactionRequired();
        if ($reference===null) return 0;
        $repo=new \Prisma\Sif\Repository\EnrollmentCancellationCaseRepository(new UuidGenerator());
        $original=$repo->findByRequestId($this->db,$reference['request_id'],true);
        self::requireValid($original!==null && ($original['UUID_CASE']??null)===$baixaEvent
            && $baixaEvent===$row['case_id'] && ($original['REQUEST_ID']??null)===$reference['request_id']
            && ($original['DECISION_HASH']??null)===$reference['decision_hash']
            && self::persistedCents($original['ENROLLMENT_ID']??null)===$enrollment
            && in_array($original['STATE']??null,['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true));
        $decision=json_decode((string)($original['DECISION_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        $result=json_decode((string)($original['RESULT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        self::requireValid(is_array($decision) && is_array($result)
            && EnrollmentCancellationReservation::traceMatches($this->db,$original,$decision,$result));
        $retained=self::validateReuseRetention($row,$decision,$result,$parts,$consumed);
        $this->transactionRequired();
        return $retained;
    }

    /** Validate only the amounts and original lot hash from verified #2113
     * evidence; caller must attest the trace, current protection and owner.
     * No inference of retention from requested minus authorized.
     */
    public static function validateReuseRetention(array $row,array $decision,array $result,
        array $parts,array $consumed):int
    {
        $requested=self::persistedCents($row['requested_cents']??null);
        $authorized=self::persistedCents($row['authorized_cents']??null);
        $confirmed=self::persistedCents($row['confirmed_cents']??null);
        $reserved=self::persistedCents($row['reserved_cents']??null);
        $old=json_decode((string)($row['display_json']??''),true,16,JSON_THROW_ON_ERROR);
        $keep=$decision['keep']??null;
        self::requireValid(is_int($keep) && $keep>0 && $keep<=999999999999-$requested
            && ($old['kept_at_origin_cents']??null)===$keep
            && ($decision['mode']??null)==='INTRA_2008'
            && ($decision['economic_action']??null)==='REFUND_PARTIAL'
            && ($decision['refund']??null)===$requested && $authorized===$requested
            && ($decision['hold']??null)===0 && ($decision['paid']??null)===$requested+$keep
            && ($result['reservation_id']??null)===($row['case_id']??null)
            && is_string($row['case_id']??null) && ($result['refund_confirmed']??null)===false
            && $confirmed+$reserved===$requested && $reserved>0);
        $original=[];$sum=0;
        foreach ($parts as $lot=>$part) {
            $cents=$part['cents']??null;
            self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                && is_int($cents) && $cents>0 && $cents<=$reserved-$sum);
            $original[$lot]=$cents;$sum+=$cents;
        }
        self::requireValid($sum===$reserved);
        $sum=0;
        foreach ($consumed as $lot=>$cents) {
            self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                && is_int($cents) && $cents>0 && $cents<=$confirmed-$sum);
            $original[$lot]=($original[$lot]??0)+$cents;$sum+=$cents;
        }
        self::requireValid($sum===$confirmed);
        ksort($original,SORT_STRING);
        self::requireValid(($decision['parts_hash']??null)===hash('sha256',json_encode($original,JSON_THROW_ON_ERROR)));
        return $keep;
    }

    /** V5 split evidence must come from the original locked decision event.
     * Legacy positional selections cannot attest the released per-lot amounts.
     * The caller separately verifies UC028 consumption and live protection.
     */
    private function verifiedReuseSplit(array $row,int $enrollment,?int $version,
        array $parts,array $consumed,bool $requireSealed=false):array
    {
        $this->transactionRequired();
        if ($version===null) return [];
        $events=$this->query("SELECT version,actor_id,action_name,reason,allocation_json FROM pending_refund_event
            WHERE case_id=? AND action_name='split' ORDER BY version LIMIT 2 FOR UPDATE NOWAIT",
            [$row['case_id']])->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(count($events)===1 && self::persistedCents($events[0]['version'])===$version
            && $version>=2 && $version<=self::persistedCents($row['version'])
            && self::hasAgreementReference($events[0]['reason']));
        $proof=json_decode((string)$events[0]['allocation_json'],true,16,JSON_THROW_ON_ERROR);
        if ($requireSealed) self::requireValid(($proof['schema']??null)==='FAC044_SPLIT_V2');
        if (($proof['schema']??null)==='FAC044_SPLIT_V2') {
            $scope=self::decodeRetentionEvent($row['case_id'],$events[0]);
            self::requireValid($scope['enrollment_id']===$enrollment);
        }
        $retained=self::validateReuseSplit($row,$enrollment,$proof,$parts,$consumed);
        $this->transactionRequired();
        return $retained;
    }

    /** Reconstruct the authorized slice, never infer retention from a
     * difference alone. Zero-authorized lots remain in the original event.
     */
    public static function validateReuseSplit(array $row,int $enrollment,mixed $proof,
        array $parts,array $consumed):array
    {
        self::requireValid(is_array($proof) && !array_is_list($proof));
        self::splitReplaySelection($proof);
        $requested=self::persistedCents($row['requested_cents']??null);
        $authorized=self::persistedCents($row['authorized_cents']??null);
        $confirmed=self::persistedCents($row['confirmed_cents']??null);
        $reserved=self::persistedCents($row['reserved_cents']??null);
        self::requireValid($proof['requested_cents']===$requested
            && $proof['authorized_cents']===$authorized && $authorized===$confirmed+$reserved
            && $proof['retained_cents']===$requested-$authorized && $reserved>0);
        $selected=[];$retained=[];$seen=[];
        foreach ($proof['lots'] as $lot) {
            $uuid=$lot['lot_uuid'];
            self::requireValid($lot['enrollment_id']===$enrollment);
            $seen[$uuid]=true;
            $left=$parts[$uuid]['cents']??0;
            $used=$consumed[$uuid]??0;
            self::requireValid(is_int($left) && $left>=0 && is_int($used) && $used>=0
                && $left+$used===$lot['authorized_cents']);
            if ($left>0) $selected[$uuid]=$left;
            if ($lot['retained_cents']>0) $retained[$uuid]=$lot['retained_cents'];
        }
        self::requireValid(array_diff_key($parts,$seen)===[] && array_diff_key($consumed,$seen)===[]
            && array_sum($selected)===$reserved && array_sum($retained)===$proof['retained_cents']);
        return $retained;
    }

    /** Exact still-held residual of an individual cancellation. Prior returns
     * and retention require separately verified UC028 and #2113 evidence.
     * This pure validator is not authorization; its private caller verifies
     * the durable evidence and current protected amount.
     */
    public static function validateCancellationReuse(array $row,array $lots,int $enrollment,
        int $version,int $released,array $parts,array $display,array $consumed=[],int $retained=0,array $splitRetained=[]):array
    {
        $old=json_decode((string)($row['display_json']??''),true,16,JSON_THROW_ON_ERROR);
        $state=$row['state']??null;
        $requested=self::persistedCents($row['requested_cents']??null);
        $authorized=self::persistedCents($row['authorized_cents']??null);
        $confirmed=self::persistedCents($row['confirmed_cents']??null);
        $reserved=self::persistedCents($row['reserved_cents']??null);
        self::requireValid($enrollment>0 && $version>0 && self::persistedCents($row['version']??null)===$version
            && in_array($state,['DECISION_REQUIRED','AUTHORIZED','IN_PROGRESS','PARTIAL'],true)
            && $released>0 && $requested===$released+$confirmed+($splitRetained===[]?0:$retained)
            && $reserved===$released
            && ($state==='DECISION_REQUIRED' ? $authorized===0 && $confirmed===0 : $authorized===$released+$confirmed)
            && ($state==='PARTIAL' ? $confirmed>0 : $confirmed===0)
            && array_sum($consumed)===$confirmed
            && ($old['origin']??null)==='Baixa' && ($old['enrollment_ids']??null)===[$enrollment]
            && $retained>=0 && ($old['kept_at_origin_cents']??0)===($splitRetained===[]?$retained:0)
            && ($splitRetained===[] || ($retained>0 && array_sum($splitRetained)===$retained))
            && ($retained===0 || (in_array($state,['AUTHORIZED','IN_PROGRESS','PARTIAL'],true)
                && $authorized===$released+$confirmed))
            && !isset($old['destination_enrollment_id'])
            && ($display['fiscal_status']??null)==='NOT_REQUIRED'
            && is_string($old['course_code']??null) && $old['course_code']===($display['course_code']??null));
        Policy::project($state,$requested,$authorized,$confirmed,$reserved);
        foreach (['charges','invoices'] as $group) {
            $before=$old[$group]??null;$after=$display[$group]??null;
            self::requireValid(is_array($before)&&array_is_list($before)&&is_array($after)&&array_is_list($after));
            foreach ($before as &$entry) { self::requireValid(is_array($entry));ksort($entry,SORT_STRING); }
            unset($entry);
            foreach ($after as &$entry) { self::requireValid(is_array($entry));ksort($entry,SORT_STRING); }
            unset($entry);
            self::requireValid($before===$after);
        }
        self::requireValid(($old['net_coverage_cents']??null)===($display['net_coverage_cents']??null));
        $expected=[];$actual=[];$total=0;
        foreach ($parts as $lot=>$part) {
            self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                && ($part['enrollment_id']??null)===$enrollment && is_int($part['cents']??null)
                && $part['cents']>0 && $part['cents']<=$released-$total);
            $expected[$lot]=$part['cents'];$total+=$part['cents'];
        }
        self::requireValid($total===$released && $expected!==[]);
        $seen=[];$previous=0;
        foreach ($consumed as $uuid=>$cents) {
            self::requireValid(is_string($uuid) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)===1
                && is_int($cents) && $cents>0 && $cents<=$confirmed-$previous);
            $previous+=$cents;
        }
        foreach ($lots as $lot) {
            $uuid=$lot['lot_uuid']??null;
            $n=self::persistedCents($lot['reserved_cents']??null);
            self::requireValid(self::persistedCents($lot['enrollment_id']??null)===$enrollment
                && is_string($uuid) && !isset($seen[$uuid])
                && ($n>0 ? isset($expected[$uuid]) && $n===$expected[$uuid] : (isset($consumed[$uuid]) || isset($splitRetained[$uuid])) && !isset($expected[$uuid])));
            $seen[$uuid]=true;
            if ($n>0) $actual[$uuid]=$n;
        }
        self::requireValid(array_diff_key($consumed,$seen)===[] && array_diff_key($splitRetained,$seen)===[] && $previous===$confirmed);
        ksort($expected,SORT_STRING);ksort($actual,SORT_STRING);
        self::requireValid($expected===$actual);
        return $actual;
    }

    public static function hasAgreementReference(string $reason): bool
    {
        $parts=explode(' · Justificació: ',$reason,2);
        return count($parts)===2 && str_starts_with($parts[0],'Acord acreditat: ')
            && trim(substr($parts[0],strlen('Acord acreditat: ')))!=='' && trim($parts[1])!=='';
    }

    public static function validCourseCancellationDisplay(array $display): bool
    {
        $date=$display['cancellation_date']??null;
        return is_string($date) && preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$date,$m)===1
            && checkdate((int)$m[2],(int)$m[3],(int)$m[1])
            && is_string($display['cancelled_edition']??null) && trim($display['cancelled_edition'])!==''
            && mb_strlen($display['cancelled_edition'])<=160
            && is_string($display['reason']??null) && trim($display['reason'])!==''
            && in_array($display['fiscal_status']??null,['PENDING_REVIEW','NOT_REQUIRED','ENTITLEMENT_PENDING'],true);
    }

    /** true = reserve for review, false = authorized, null = no refund case. */
    public static function cancellationDecision(string $choice,int $released,int $requested): ?bool
    {
        self::requireValid($released>=0 && $requested>=0 && $requested<=$released);
        return match (true) {
            $choice==='NO_PAYMENT' && $released===0,
            $choice==='KEEP' && $requested===0 => null,
            $choice==='REVIEW' && $released>0 && $requested===0 => true,
            $choice==='REFUND_TOTAL' && $released>0 && $requested===$released,
            $choice==='REFUND_PARTIAL' && $requested>0 && $requested<$released => false,
            default=>throw new \DomainException('Invalid cancellation decision'),
        };
    }

    /** Locate the original case for an independently approved direct
     * request before reserving. All physical roots of the CHARGE are inspected,
     * including spent roots. A foreign or ambiguous case never discloses an ID.
     * This is a read-only review link, not an authorization or reopening. */
    public function existingDirectReceiptCase(array $approved,string $actor):?string
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development'
            && getenv('SIF_PENDING_REFUNDS_DEV')==='1'
            && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
            && is_int($approved['enrollment_id']??null) && is_string($approved['uuid_payment']??null));
        $enrollment=$approved['enrollment_id'];$payment=$approved['uuid_payment'];
        $request=PendingRefundDirectRequest::normalize($approved,$enrollment,$payment,$actor);
        (new Locks())->lockInscription($this->db,$enrollment);
        $rows=(new EnrollmentFundMovementRepository(new UuidGenerator()))
            ->findLogicalExternalAllocationsForPayment($this->db,$payment,true);
        $roots=PendingRefundDirectRequest::originalLotIds($request,$rows);
        $priorCases=$this->originalReceiptCases($enrollment,$roots);
        $occupied=$this->occupiedDirectReceipt($enrollment,$payment);
        if ($occupied!==null && !in_array($occupied,$priorCases,true)) $priorCases[]=$occupied;
        // No reserved_cents predicate: a closed case still occupies this origin.
        self::requireValid(count($priorCases)<=1);
        if ($priorCases===[]) return null;
        $id=$priorCases[0];
        self::requireValid(is_string($id) && CourseReceiptOwnershipJournal::uuid($id));
        $visible=$this->query('SELECT c.case_id FROM pending_refund_case c
            JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE c.case_id=? AND a.actor_id=? FOR UPDATE',[$id,$actor])->fetchColumn();
        self::requireValid($visible===$id);
        return $id;
    }

    /** Private receiver for an independently verified excess/duplicate request.
     * The owner re-reads the same canonical request from its durable source
     * under FLOW, supplies #2179 receipt/protection evidence and owns both DEV
     * sessions/transactions. Neither the browser nor FAC044 infers an excess
     * or duplicate. All such requests begin pending a financial decision.
     * On any exception the owner must roll back the entire SIF transaction.
     */
    public function reserveApprovedDirectRequest(PDO $web,int $enrollment,string $payment,
        string $actor,string $name,\Closure $readApproved,\Closure $protection,
        \Closure $receiptApproval,?PendingRefundApprovedIntake $intake=null,?array $operatorScope=null):string
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development'
            && getenv('SIF_PENDING_REFUNDS_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
            && $web->inTransaction() && $enrollment>0 && $enrollment<=2147483647
            && in_array($this->db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            && in_array($web->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$payment)===1
            && trim($actor)!=='' && trim($name)!=='');
        $owner=PendingRefundRegistration::devSessionIdentity($this->db,$web);
        self::requireValid($operatorScope===null||($intake===null&&Fac044OriginalTpvReturn::selectedScope($operatorScope)));
        $evidence=$operatorScope===null?$this->receiptCommercialEvidence($web,$protection,$receiptApproval,$intake):
            new TransitionalEnrollmentCommercialEvidence($web,$protection,static fn():array=>[]);
        $checkpoint=function() use($web,$owner):void {
            $this->transactionRequired();
            self::requireValid($web->inTransaction());
            PendingRefundRegistration::assertDevSessionIdentity($this->db,$web,$owner);
        };
        (new Locks())->lockInscription($this->db,$enrollment);
        $checkpoint();
        try {
            $approved=$readApproved($this->db,$web,$enrollment,$payment,$actor);
        } finally {
            $checkpoint();
        }
        self::requireValid(is_array($approved));
        if ($intake!==null) self::requireValid($approved===$intake->request());
        $request=PendingRefundDirectRequest::normalize($approved,$enrollment,$payment,$actor);
        $originalTpv=$intake?->originalTpvScope()??$operatorScope;
        if($operatorScope!==null)$request['evidence']['source_authority']='INTRANET_OPERATION';
        self::requireValid(($request['evidence']['original_tpv_scope']??null)===$originalTpv);
        // Optional audit-only binding from the trusted signed intake. Never
        // alter the canonical origin/input hash or issue a second reservation
        // just because the publisher renewed the same evidence.
        $attestation=$approved['_source_attestation']??null;
        if ($attestation!==null) {
            self::requireValid(is_array($attestation) && count($attestation)===2
                && CourseReceiptOwnershipJournal::sha($attestation['request_sha256']??null)
                && CourseReceiptOwnershipJournal::sha($attestation['ownership_sha256']??null));
        }
        $reader=new TransitionalEnrollmentFundSnapshot();
        $snapshot=function(PDO $db,int $id) use($reader,$evidence,$request,$enrollment,$payment,$checkpoint,$originalTpv):array {
            self::requireValid($id===$enrollment);
            try {
                $source=$reader->read($db,$id,$evidence);
                if($originalTpv!==null){
                    self::requireValid(Fac044OriginalTpvReturn::read($db,$id,$source,$payment,Fac044OriginalTpvReturn::selectedScope($originalTpv))===$originalTpv);
                    $source['original_tpv_scope']=$originalTpv;
                }
                $inventory=$request['evidence']['kind']==='DUPLICATE'?$reader->inspectInvoiceReceipts($db,$id):[];
                PendingRefundDirectRequest::assertSources($request,$source,$inventory,$originalTpv);
                // Review any prior case on this receipt, including closed
                // cases or a different original lot of the same CHARGE.
                // This executes only for a new origin, not for exact replay.
                $rows=(new EnrollmentFundMovementRepository(new UuidGenerator()))
                    ->findLogicalExternalAllocationsForPayment($db,$payment,true);
                $roots=PendingRefundDirectRequest::originalLotIds($request,$rows);
                if ($this->originalReceiptCases($enrollment,$roots)!==[]) {
                    // Do not leak an existing case identifier from a receipt
                    // lookup; the contextual view enforces its own case ACL.
                    throw new \DomainException('Existing FAC044 receipt case requires review');
                }
                return $source;
            } finally {
                $checkpoint();
            }
        };
        // Same immutable origin irrespective of how #2006 invoked it
        // (contextual consultation or verified payment request).
        $id=$this->reserveInternal($request['case_id'],$request['origin_key'],$actor,$name,
            $request['display'],$request['lots'],$request['grants'],true,$snapshot,null,$request['evidence'],$attestation,false,$originalTpv);
        $checkpoint();
        return $id;
    }

    /** Operator lookup before recalculating availability. Same physical
     * receipt and ACL checks as the signed path; closed cases occupy origin. */
    public function operatorReceiptCase(int $enrollment,string $payment,string $actor):?string
    {
        $this->transactionRequired();
        (new Locks())->lockInscription($this->db,$enrollment);
        $rows=(new EnrollmentFundMovementRepository(new UuidGenerator()))
            ->findLogicalExternalAllocationsForPayment($this->db,$payment,true);
        $roots=PendingRefundDirectRequest::originalLotIds(['evidence'=>['uuid_payment'=>$payment,
            'enrollment_id'=>$enrollment],'lots'=>[]],$rows);
        $prior=$this->originalReceiptCases($enrollment,$roots);
        $occupied=$this->occupiedDirectReceipt($enrollment,$payment);
        if($occupied!==null&&!in_array($occupied,$prior,true))$prior[]=$occupied;
        self::requireValid(count($prior)<=1);
        if($prior===[])return null;
        $id=$prior[0];
        $visible=$this->query('SELECT c.case_id FROM pending_refund_case c JOIN pending_refund_access a
            ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetchColumn();
        self::requireValid($visible===$id);
        return $id;
    }

    /** Shared occupied-origin selector. The caller owns the enrollment FLOW
     * lock and has re-read the physical allocation roots, including spent
     * roots. Never return case IDs directly to a producer or browser. */
    private function originalReceiptCases(int $enrollment,array $roots):array
    {
        $this->transactionRequired();
        self::requireValid($enrollment>0 && $roots!==[] && count($roots)<=200);
        $marks=implode(',',array_fill(0,count($roots),'?'));
        return $this->query("SELECT DISTINCT case_id FROM pending_refund_lot
            WHERE enrollment_id=? AND lot_uuid IN ($marks) LIMIT 2 FOR UPDATE",
            array_merge([$enrollment],$roots))->fetchAll(PDO::FETCH_COLUMN);
    }

    /** The immutable direct origin survives closed cases and missing lot rows.
     * Called only with the original enrollment FLOW lock held. */
    private function occupiedDirectReceipt(int $enrollment,string $payment):?string
    {
        $this->transactionRequired();
        $key=hash('sha256',PendingRefundDirectRequest::originKey($enrollment,$payment),true);
        $id=$this->query('SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
            [$key])->fetchColumn();
        if ($id===false) return null;
        self::requireValid(is_string($id) && CourseReceiptOwnershipJournal::uuid($id));
        return $id;
    }

    /** The inverse of the direct-intake duplicate check: a new BAIXA, CANVI
     * or ANUL_CURS disposition must not open a second case when an original
     * direct-request case already occupies this CHARGE and enrollment.
     * The caller holds FLOW and supplies the canonical snapshot, never a
     * display reference or browser fields. Match the durable DIRECT_REFUND
     * key even if all its lots are spent. Do not change the existing
     * relationship between independently approved non-direct producer cases
     * or infer consent across different enrollments. */
    private function assertNewProducerReceiptCase(int $enrollment,array $parts,array $source,?array $receiptScope=null):void
    {
        $this->transactionRequired();
        self::requireValid($enrollment>0 && $parts!==[]
            && ($source['receipts_verified']??null)===true
            && (($source['owner_verified']??null)===true||($receiptScope!==null&&Fac044OriginalTpvReturn::matches($source,$receiptScope)))
            && is_array($source['receipt_attributions_by_lot']??null));
        $byPayment=[];
        foreach ($parts as $lot=>$part) {
            $root=$source['receipt_attributions_by_lot'][$lot]??null;
            self::requireValid(is_array($root)
                && CourseReceiptOwnershipJournal::uuid($lot) && is_int($part) && $part>0
                && CourseReceiptOwnershipJournal::uuid($root['uuid_payment']??null)
                && CourseReceiptOwnershipJournal::uuid($root['root_movement_uuid']??null)
                && is_int($root['root_enrollment_id']??null) && $root['root_enrollment_id']>0
                && is_int($root['remaining_cents']??null) && $root['remaining_cents']>=$part);
            if(isset($root['compensation_receipt_uuid'])){
                self::requireValid($root['compensation_receipt_uuid']===$root['uuid_payment']
                    &&$root['root_movement_uuid']===$lot&&$root['root_enrollment_id']===$enrollment
                    &&is_array($root['physical_roots']??null)&&$root['physical_roots']!==[]);
                foreach($root['physical_roots'] as $physical){
                    self::requireValid(CourseReceiptOwnershipJournal::uuid($physical['uuid_payment']??null));
                    if(($physical['root_enrollment_id']??null)===$enrollment)$byPayment[$physical['uuid_payment']]=true;
                }
                $byPayment[$root['uuid_payment']]=true;continue;
            }
            if (isset($root['incoming_transfer_uuid'])) {
                self::requireValid($root['incoming_transfer_uuid']===$lot
                    && $root['root_movement_uuid']!==$lot);
                // The original case still occupies this origin if money
                // returned to it. A different destination is not the same
                // obligation and keeps the separate transfer policy.
                if ($root['root_enrollment_id']!==$enrollment) continue;
            } else {
                self::requireValid($root['root_enrollment_id']===$enrollment && $root['root_movement_uuid']===$lot);
            }
            $byPayment[$root['uuid_payment']]=true;
        }
        ksort($byPayment,SORT_STRING);
        foreach (array_keys($byPayment) as $payment) {
            if ($this->occupiedDirectReceipt($enrollment,$payment)!==null) {
                // No ID, grant, reopening or amount is returned. The
                // originating operator must review the original case.
                throw new \DomainException('Existing FAC044 receipt case requires review');
            }
        }
        $this->transactionRequired();
    }

    /** AL012 pre-issue check, under its existing locked snapshot. Closed
     * direct refund cases have no remaining reservation, but still occupy the
     * original receipt. Reuse the exact conflict guard of reserveDirect; no
     * case is opened, no ownership is granted and no amount is reserved here. */
    public function assertIndividualCancellationReceiptAvailable(int $enrollment,array $source,array $scope):void
    {
        $this->transactionRequired();
        self::requireValid(Fac044NativeDisposition::receiptScope($scope,$enrollment));
        $source['original_tpv_scope']=$scope;
        // The AL012 automatic path is restricted to one original receipt.
        // Checking all eligible lots therefore checks the same immutable
        // origin even for a partial return with fewer selected lots.
        $this->assertNewProducerReceiptCase($enrollment,$source['eligible_lots']??[],$source,$scope);
    }

    /** Entry point for direct confirmed charges. Only the commercial evidence comes from the producer. */
    public function reserveDirect(string $id,string $originKey,string $actor,string $name,
        array $display,array $lots,array $grants,bool $decision,callable $commercialEvidence,?array $receiptScope=null): string
    {
        $reader=new TransitionalEnrollmentFundSnapshot();
        $mass=str_starts_with($originKey,'ANUL_CURS:');
        if($receiptScope!==null||$mass){
            self::requireValid(getenv('SIF_ENV')==='development'&&($mass||str_starts_with($originKey,'BAIXA:')));
            $ids=array_values(array_unique(array_column($lots,'enrollment_id')));
            self::requireValid(count($ids)===1);
            $enrollment=$ids[0];(new Locks())->lockInscription($this->db,$enrollment);
            $old=$this->query('SELECT display_json FROM pending_refund_case WHERE origin_key=? FOR UPDATE',[hash('sha256',$originKey,true)])->fetchColumn();
            if($old!==false){
                $saved=json_decode($old,true,16,JSON_THROW_ON_ERROR)['original_tpv_scope']??null;
                if($receiptScope!==null)self::requireValid(is_array($saved)&&Fac044OriginalTpvReturn::sameScope($saved,$receiptScope));
                $receiptScope=$saved===null?null:Fac044OriginalTpvReturn::orderedScope($saved);
            }elseif($mass&&$receiptScope===null){
                $source=$reader->read($this->db,$enrollment,$commercialEvidence);
                if(($source['owner_verified']??false)!==true)$receiptScope=Fac044OriginalTpvReturn::candidateForSnapshot($this->db,$enrollment,$source);
            }
        }
        return $this->reserveInternal($id,$originKey,$actor,$name,$display,$lots,$grants,$decision,
            function(PDO $db,int $enrollment) use($reader,$commercialEvidence,$lots,$receiptScope):array {
                $source=$reader->read($db,$enrollment,$commercialEvidence);
                $parts=[];
                foreach ($lots as $lot=>$part) {
                    if ($part['enrollment_id']===$enrollment) $parts[$lot]=$part['cents'];
                }
                if($receiptScope!==null){
                    self::requireValid(Fac044OriginalTpvReturn::sameScope(Fac044OriginalTpvReturn::read($db,$enrollment,$source,$receiptScope['uuid_payment']),$receiptScope));
                    $source['original_tpv_scope']=$receiptScope;
                }
                $this->assertNewProducerReceiptCase($enrollment,$parts,$source,$receiptScope);
                // reserveInternal invokes this only for a new origin. Exact
                // committed replays return before the canonical snapshot.
                return $source;
            },null,null,null,false,$receiptScope);
    }

    /**
     * Trusted producer only (#2006/#2007/#2008). No HTTP creation from a browser.
     * snapshot re-reads reconciled owner, UC090 exclusions, funds and locked provenance
     * per enrollment, before subtracting this queue. Never accept a browser balance.
     */
    public function reserve(string $id, string $originKey, string $actor, string $name,
        array $display, array $lots, array $grants, bool $decision, callable $snapshot, ?int $fiscalEnrollment=null): string
    {
        return $this->reserveInternal($id,$originKey,$actor,$name,$display,$lots,$grants,$decision,$snapshot,$fiscalEnrollment,null);
    }

    /** Pure validation used by the original reservation writer and by a
     * UC071 pre-fiscal plan. It does not create or authorize a case. */
    public static function normalizedReservationDisplay(array $display):array
    {
        foreach (['reference','student','dni','course','course_code','origin'] as $k) {
            self::requireValid(is_string($display[$k] ?? null) && trim($display[$k]) !== '');
        }
        foreach (['invoices','charges'] as $k) self::requireValid(is_array($display[$k] ?? null) && array_is_list($display[$k]));
        foreach (['session_label','requester','reason','notes','payer','beneficiary'] as $field) {
            if (isset($display[$field])) self::requireValid(is_string($display[$field]) && mb_strlen($display[$field])<=($field==='notes'?1500:1000));
        }
        if (isset($display['destination_enrollment_id'])) self::requireValid(is_int($display['destination_enrollment_id'])
            && $display['destination_enrollment_id']>0);
        if (isset($display['kept_at_origin_cents'])) self::requireValid(is_int($display['kept_at_origin_cents'])
            && $display['kept_at_origin_cents']>=0 && $display['kept_at_origin_cents']<=999999999999);
        if (isset($display['net_coverage_cents'])) self::requireValid(is_int($display['net_coverage_cents']));
        $display = array_intersect_key($display, array_flip(['reference','student','dni','course','course_code','origin','invoices','charges','session_label','requester','reason','notes','payer','beneficiary','net_coverage_cents','kept_at_origin_cents','destination_enrollment_id','cancelled_edition','cancellation_date','fiscal_status','specialist_role']));
        foreach (['charges'=>['reference','owner','method','cents','date'],'invoices'=>['number','type','related','cents']] as $group=>$keys) {
            foreach ($display[$group] as $idx=>$row) {
                self::requireValid(is_array($row) && is_int($row['cents']??null));
                foreach ($keys as $field) {
                    if ($field!=='cents' && $field!=='related' && $field!=='date') self::requireValid(is_string($row[$field]??null));
                }
                $display[$group][$idx]=array_intersect_key($row,array_flip($keys));
            }
        }
        return $display;
    }

    private function reserveInternal(string $id,string $originKey,string $actor,string $name,
        array $display,array $lots,array $grants,bool $decision,callable $snapshot,?int $fiscalEnrollment,?array $directEvidence,?array $directAttestation=null,bool $entitlementOnly=false,?array $originalTpv=null):string
    {
        $this->transactionRequired();
        self::requireValid(str_starts_with($originKey,'DIRECT_REFUND:')===($directEvidence!==null));
        $fiscalOnly=$fiscalEnrollment!==null;
        self::requireValid($originKey !== '' && $actor !== '' && trim($name) !== '' && $grants !== []
            && ($fiscalOnly ? ($fiscalEnrollment>0 && $lots===[] && $decision
                && (($display['origin']??null)==='Anul·lació de curs'
                    || (!$entitlementOnly && ($display['origin']??null)==='Baixa' && str_starts_with($originKey,'BAIXA_SPECIALIST:')))
                && ($entitlementOnly ? (($display['specialist_role']??null)==='REGAL' && $display['invoices']===[] && $display['charges']===[])
                    : (($display['fiscal_status']??null)==='PENDING_REVIEW' && !empty($display['invoices']))))
                : $lots!==[]));
        if (($display['origin']??null)==='Anul·lació de curs') {
            self::requireValid($decision && self::validCourseCancellationDisplay($display));
        }
        $display=self::normalizedReservationDisplay($display);
        $byEnrollment = [];
        $amount = 0;
        ksort($lots);
        foreach ($lots as $lot => $part) {
            self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $lot) === 1
                && is_int($part['enrollment_id']) && $part['enrollment_id']>0 && is_int($part['cents']) && $part['cents']>0);
            $byEnrollment[$part['enrollment_id']][$lot] = $part['cents'];
            $amount += $part['cents'];
        }
        if ($fiscalOnly) $byEnrollment[$fiscalEnrollment]=[];
        $display['enrollment_ids']=array_keys($byEnrollment);
        if($originalTpv!==null){
            self::requireValid(!$fiscalOnly && ($directEvidence!==null||str_starts_with($originKey,'BAIXA:')||str_starts_with($originKey,'ANUL_CURS:')) && count($byEnrollment)===1
                && $display['enrollment_ids']===[$originalTpv['enrollment_id']] && array_diff(array_keys($lots),$originalTpv['lots'])===[]);
            $display['original_tpv_scope']=$originalTpv;
        }
        $state = $entitlementOnly?'ENTITLEMENT_REVIEW':($fiscalOnly ? 'FISCAL_REVIEW' : ($decision ? 'DECISION_REQUIRED' : 'AUTHORIZED'));
        $authorized = $decision ? 0 : $amount;
        Policy::totals([['case_id'=>$id,'state'=>$state,'requested_cents'=>$amount,
            'authorized_cents'=>$authorized,'confirmed_cents'=>0,'reserved_cents'=>$amount]]);
        if (!$fiscalOnly && !class_exists(Availability::class)) throw new \LogicException('Missing #2182 availability policy');
        $key = hash('sha256', $originKey, true);
        $input=[$actor,$display,$lots,$decision];
        // Preserve the historical hashes for all existing owner producers.
        if ($directEvidence!==null) $input[]=[$directEvidence,$grants];
        $hash=hash('sha256',json_encode($input,JSON_THROW_ON_ERROR),true);
        ksort($byEnrollment, SORT_NUMERIC);
        foreach (array_keys($byEnrollment) as $enrollment) (new Locks())->lockInscription($this->db, $enrollment);
        // The lower-level legacy producer must not bypass an existing
        // mass association by creating a new physical case for the alias.
        if (str_starts_with($originKey,'ANUL_CURS:')) {
            self::requireValid(count($byEnrollment)===1);
            self::requireValid($this->linkedCancellation((int)array_key_first($byEnrollment),$originKey)===null);
        }
        $old = $this->query('SELECT case_id,input_hash FROM pending_refund_case WHERE origin_key=? FOR UPDATE', [$key])->fetch(PDO::FETCH_ASSOC);
        if ($old) {
            if ($directEvidence!==null && !hash_equals($old['input_hash'],$hash)) {
                throw new \DomainException('Existing FAC044 direct request requires review');
            }
            self::requireValid(hash_equals($old['input_hash'], $hash));
            if ($directEvidence!==null) {
                // An authenticated request from another entry does not
                // restore a subsequently revoked live FAC044 grant.
                self::requireValid($this->query('SELECT actor_id FROM pending_refund_access
                    WHERE case_id=? AND actor_id=? AND can_manage=1 FOR UPDATE',
                    [$old['case_id'],$actor])->fetchColumn()===$actor);
            }
            return $old['case_id'];
        }
        // New monetary holds must not be based on a WEB projection still
        // awaiting ACK. An identical committed reservation replay above is
        // read-only and must remain recoverable even during that interval.
        if (!$fiscalOnly) {
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->db,array_keys($byEnrollment));
        }
        $reservationOwnership=[];
        foreach ($byEnrollment as $enrollment => $parts) {
            if (!$fiscalOnly) $this->assertAvailableDebit($enrollment,$parts,
                function(PDO $db,int $id)use($snapshot,$parts,&$reservationOwnership):array{
                    $source=$snapshot($db,$id);
                    if(isset($source['reservation_owner_keys'])){
                        foreach($parts as $lot=>$cents){
                            $key=$source['reservation_owner_keys'][$lot]??null;
                            $root=$source['receipt_attributions_by_lot'][$lot]??null;
                            self::requireValid(CourseReceiptOwnershipJournal::sha($key)&&is_array($root));
                            $reservationOwnership[$lot]=['owner_key'=>$key,'cents'=>$cents,
                                'mixed_ancestry'=>($root['mixed_credit_ownership']??false)===true,
                                'credit_approvals'=>$root['credit_owner_approvals']??[]];
                        }
                    }
                    return $source;
                },$originalTpv);
        }
        if($reservationOwnership!==[]){
            ksort($reservationOwnership,SORT_STRING);
            // Reserve the selected amounts, not an inferred money split or
            // automatic beneficiary. Keep the original request hash for replay.
            if(count(array_unique(array_column($reservationOwnership,'owner_key')))>1
                ||in_array(true,array_column($reservationOwnership,'mixed_ancestry'),true)){
                $decision=true;$state='DECISION_REQUIRED';$authorized=0;
            }
        }
        self::requireValid($this->db->inTransaction());
        $this->query('INSERT INTO pending_refund_case
            (case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,reserved_cents)
            VALUES (?,?,?,?,?,?,?,?)', [$id,$key,$hash,json_encode($display,JSON_THROW_ON_ERROR),$state,$amount,$authorized,$amount]);
        foreach ($lots as $lot=>$p) {
            $this->query('INSERT INTO pending_refund_lot(case_id,enrollment_id,lot_uuid,reserved_cents) VALUES(?,?,?,?)',
                [$id,$p['enrollment_id'],$lot,$p['cents']]);
        }
        foreach ($grants as $grant) {
            self::requireValid(is_string($grant['actor_id']) && trim($grant['actor_id']) !== '');
            $this->query('INSERT INTO pending_refund_access(case_id,actor_id,can_manage,can_decide) VALUES(?,?,?,?)',
                [$id,$grant['actor_id'],(int)($grant['manage']===true),(int)($grant['decide']===true)]);
        }
        $eventEvidence=$directEvidence??[];
        if($reservationOwnership!==[])$eventEvidence['reservation_ownership']=$reservationOwnership;
        if($originalTpv!==null)$eventEvidence['original_tpv_scope']=$originalTpv;
        if ($directAttestation!==null) $eventEvidence['source_attestation']=$directAttestation;
        $this->event($id,1,$actor,$name,$entitlementOnly?'entitlement_review':($fiscalOnly?'fiscal_review':($decision?'decision':'authorized')),
            $directEvidence!==null?$display['reason']:'',$eventEvidence);
        return $id;
    }

    /** The private Redsys owner supplies only a re-readable bank identity.
     * This is a REVIEW case, not an authorized refund. No lot or payment.
     * Caller holds the exact bank order lock and owns commit/rollback. */
    public function recordUnallocatedReceiptReview(array $proof,array $roster,bool $apply):string
    {
        $this->transactionRequired();
        $order=$proof['ds_order']??null;
        self::requireValid(is_string($order));
        $ids=RedsysUnallocatedReceiptOwner::identity($order);
        $q=$this->query('SELECT ID FROM redsys_callback_queue WHERE UUID_JOB=? LIMIT 2 FOR UPDATE',[$proof['uuid_job']??null])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid(count($q)===1 && RedsysUnallocatedReceiptOwner::lockedProof($this->db,(int)$q[0],$order)===$proof);
        $grants=RedsysUnallocatedReceiptOwner::roster($roster);
        $id=$ids['case_id'];$key=hash('sha256',$ids['origin_key'],true);
        $display=RedsysUnallocatedReceiptOwner::display($proof);
        $amount=$proof['bank_cents'];
        Policy::project('REVIEW',$amount,0,0,0);
        $hash=hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR),true);
        $current=$this->query('SELECT case_id,input_hash,state,requested_cents,authorized_cents,confirmed_cents,reserved_cents,display_json FROM pending_refund_case WHERE origin_key=? FOR UPDATE',[$key])->fetch(PDO::FETCH_ASSOC);
        if ($current) {
            // No second case and no silent restoration of changed ACL grants.
            self::requireValid($current['case_id']===$id && hash_equals($current['input_hash'],$hash)
                && $current['state']==='REVIEW' && (int)$current['requested_cents']===$amount
                && (int)$current['authorized_cents']===0 && (int)$current['confirmed_cents']===0 && (int)$current['reserved_cents']===0
                && (json_decode($current['display_json'],true,16,JSON_THROW_ON_ERROR)['unallocated_receipt']??false)===true);
            return 'REUSED';
        }
        if (!$apply) return 'READY';
        $this->query('INSERT INTO pending_refund_case
            (case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,confirmed_cents,reserved_cents)
            VALUES (?,?,?,?,?,?,?,?,?)',[$id,$key,$hash,json_encode($display,JSON_THROW_ON_ERROR),'REVIEW',$amount,0,0,0]);
        foreach ($grants as $actor) {
            $this->query('INSERT INTO pending_refund_access(case_id,actor_id,can_manage,can_decide) VALUES(?,?,0,0)',[$id,$actor]);
        }
        // Not the generic incident action: it must never enable resolve/start.
        // No outbox, money, fiscal document or WEB projection.
        $this->event($id,1,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','unallocated_review',
            'Rebut acreditat; encara no assignat ni disponible per retornar.',$proof);
        return 'CREATED';
    }

    /** Independent purchaser account (not a matrícula lot or custody case). */
    public function giftPrincipalTerminal(string $order):?array
    {
        $this->transactionRequired();
        $key=hash('sha256',RedsysGiftBuyerPrincipalReturn::origin($order),true);
        $r=$this->query('SELECT * FROM pending_refund_case WHERE origin_key=? FOR UPDATE',[$key])->fetch(PDO::FETCH_ASSOC);
        if(!$r)return null;
        $event=$this->query("SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name='gift_buyer_principal_return'",
            [$r['case_id']])->fetchColumn();
        self::requireValid(is_string($event)&&$r['state']==='COMPLETED'&&(int)$r['version']===1
            &&(int)$r['requested_cents']>0&&(int)$r['requested_cents']===(int)$r['authorized_cents']
            &&(int)$r['authorized_cents']===(int)$r['confirmed_cents']&&(int)$r['reserved_cents']===0);
        $e=json_decode($event,true,32,JSON_THROW_ON_ERROR);
        self::requireValid(($e['context']['ds_order']??null)===$order&&($e['case_id']??null)===$r['case_id']
            &&($e['return_cents']??null)===(int)$r['confirmed_cents']
            &&hash_equals($r['input_hash'],hex2bin($e['context_sha256']))
            &&$this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$r['case_id']])->fetchColumn()===false);
        return $e;
    }

    /** Called only by the purchaser terminal in the same SIF transaction as
     * the confirmed bank movement and entitlement cancellation event. */
    public function recordGiftPrincipalTerminal(string $order,array $display,array $event,array $roster):string
    {
        $this->transactionRequired();
        self::requireValid(RedsysUnallocatedReceiptOwner::enabled()&&$this->giftPrincipalTerminal($order)===null
            &&($event['context']['ds_order']??null)===$order&&($display['gift_buyer_principal_account']??false)===true
            &&($display['unallocated_receipt']??false)===true&&($display['enrollment_ids']??null)===[]);
        RedsysGiftBuyerPrincipalReturn::verify($this->db,$event,true);
        $grants=RedsysUnallocatedReceiptOwner::roster($roster);
        $id=(new UuidGenerator())->generate();$event['case_id']=$id;$amount=$event['return_cents'];
        $display['reason']='Principal retornat al comprador original; dret no utilitzat cancel·lat i rectificativa acreditada.';
        $display['allocation_status']='GIFT_BUYER_PRINCIPAL_RETURNED';
        Policy::project('COMPLETED',$amount,$amount,$amount,0);
        $this->query('INSERT INTO pending_refund_case (case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,confirmed_cents,reserved_cents)
            VALUES (?,?,?,?,?,?,?,?,?)',[$id,hash('sha256',RedsysGiftBuyerPrincipalReturn::origin($order),true),
            hex2bin($event['context_sha256']),json_encode($display,JSON_THROW_ON_ERROR),'COMPLETED',$amount,$amount,$amount,0]);
        foreach($grants as $actor)$this->query('INSERT INTO pending_refund_access(case_id,actor_id,can_manage,can_decide) VALUES(?,?,0,0)',[$id,$actor]);
        $this->event($id,1,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','gift_buyer_principal_return',
            'Retorn extern acreditat; cancel·lació del dret SIF i registre del comprador en una transacció.',$event);
        return $id;
    }

    /** A normal incident remains read-only until independent bank and
     * commercial evidence proves the entire receipt was already returned. */
    public function resolveUnallocatedFullReturn(int $job,string $order,bool $apply):string
    {
        $this->transactionRequired();
        $proof=RedsysUnallocatedReceiptOwner::lockedProof($this->db,$job,$order);
        $ids=RedsysUnallocatedReceiptOwner::identity($order);
        $r=$this->query('SELECT * FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
            [hash('sha256',$ids['origin_key'],true)])->fetch(PDO::FETCH_ASSOC);
        self::requireValid(is_array($r)&&$r['case_id']===$ids['case_id']&&$r['state']==='REVIEW'&&(int)$r['version']===1
            && hash_equals($r['input_hash'],hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR),true))
            && (int)$r['requested_cents']===$proof['bank_cents']
            && $this->query('SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=1',[$r['case_id']])->fetchColumn()==='unallocated_review');
        $owner=RedsysUnallocatedReturn::fromCurrentSource($this->db,$order,$job);
        if ($owner===null) {
            $balance=RedsysCustodyBalance::fromCurrentSource($this->db,$order,null);
            if ($balance===null) return 'WAITING_DISPOSITION';
            return $this->recordCustodyBalance($r,json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR),$balance,$apply);
        }
        return $this->recordFullCustodyReturn($r,json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR),$owner,$apply);
    }

    /** Revisit a materialized custody position before any worker-assignment
     * path. A changed evidence set cannot erase the existing economic journal. */
    public function revisitCustodyBalance(string $order,bool $apply):?string
    {
        $this->transactionRequired();
        $id=RedsysUnallocatedReceiptOwner::identity($order);
        $r=$this->query('SELECT * FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
            [hash('sha256',$id['origin_key'],true)])->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        $display=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
        if (!in_array($display['allocation_status']??null,['CUSTODY_OPEN','CUSTODY_BALANCE_SETTLED','CUSTODY_GIFT_ASSIGNED','CUSTODY_ENROLLMENT_ASSIGNED','CUSTODY_ENROLLMENT_PROJECTION_PENDING'],true)) return null;
        self::requireValid($r['case_id']===$id['case_id']);
        $e=$this->query('SELECT action_name,allocation_json FROM pending_refund_event WHERE case_id=? AND version=?',
            [$r['case_id'],$r['version']])->fetch(PDO::FETCH_ASSOC);
        if ($display['allocation_status']==='CUSTODY_ENROLLMENT_PROJECTION_PENDING') {
            RedsysCustodyEnrollmentAssignment::projectionProof($this->db,$r['case_id']);
            return 'ENROLLMENT_PROJECTION_PENDING';
        }
        if ($display['allocation_status']==='CUSTODY_ENROLLMENT_ASSIGNED') {
            self::requireValid(is_array($e)&&$e['action_name']==='custody_enrollment_assigned'&&$r['state']==='CANCELLED'
                &&(int)$r['requested_cents']===0&&(int)$r['authorized_cents']===0&&(int)$r['reserved_cents']===0
                &&(int)$r['confirmed_cents']===0&&RedsysCustodyEnrollmentAssignment::verifyFinal($this->db,$order,
                    json_decode($e['allocation_json'],true,32,JSON_THROW_ON_ERROR)));
            return 'REUSED';
        }
        if ($display['allocation_status']==='CUSTODY_GIFT_ASSIGNED') {
            self::requireValid(is_array($e)&&$e['action_name']==='custody_gift_assigned'&&$r['state']==='CANCELLED'
                && (int)$r['requested_cents']===0&&(int)$r['authorized_cents']===0&&(int)$r['reserved_cents']===0
                && (int)$r['confirmed_cents']===0&&RedsysCustodyGiftAssignment::verify($this->db,$order,
                    json_decode($e['allocation_json'],true,32,JSON_THROW_ON_ERROR)));
            return 'REUSED';
        }
        self::requireValid(is_array($e)&&in_array($e['action_name'],['custody_balance','custody_balance_settled'],true));
        $previous=json_decode($e['allocation_json'],true,32,JSON_THROW_ON_ERROR);
        self::requireValid(($display['custody_balance_cents']??null)===($previous['bank_balance_cents']??null)
            && ($display['custody_returned_cents']??null)===($previous['return_cents']??null)
            && (int)$r['requested_cents']===$previous['bank_balance_cents']
            && $r['state']===($previous['bank_balance_cents']===0?'CANCELLED':'REVIEW'));
        if ($previous['bank_balance_cents']===0&&RedsysCustodyBalance::verify($this->db,$order,$previous,true)) return 'REUSED';
        // A signed enrollment disposition must execute after this transaction
        // releases the order lock, with the original WEB/edition/FLOW leases.
        $ctx=RedsysCustodyBalance::existingContext($this->db,$order);
        if($ctx!==null){
            $signed=RedsysReceiptDisposition::published($order,$ctx['fingerprint']);
            if(in_array($signed['decision']??null,['CUSTODY_ASSIGN_ENROLLMENT_INVOICE','CUSTODY_ASSIGN_ENROLLMENT_REMAINDER'],true)){
                RedsysCustodyEnrollmentAssignment::assertAssignment($previous,$signed);
                return 'ENROLLMENT_DISPOSITION_READY';
            }
        }
        $gift=RedsysCustodyGiftAssignment::fromCurrentSource($this->db,$order,$previous);
        if ($gift!==null) {
            self::requireValid($r['state']==='REVIEW'&&(int)$r['authorized_cents']===0
                && (int)$r['confirmed_cents']===0&&(int)$r['reserved_cents']===0
                && $this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$r['case_id']])->fetchColumn()===false);
            if (!$apply) return 'DISPOSITION_READY';
            $repository=new \Prisma\Sif\Repository\PaymentRepository(new UuidGenerator(),new \Prisma\Sif\Domain\PaymentStatusCalculator());
            $repository->appendCustodyGiftAllocation($this->db,$gift);
            $event=$gift->event();
            self::requireValid(RedsysCustodyGiftAssignment::verify($this->db,$order,$event));
            $display['allocation_status']='CUSTODY_GIFT_ASSIGNED';
            $display['fiscal_status']='ACCOUNTED';
            $display['custody_balance_cents']=0;
            $display['custody_invoice_uuid']=$event['account']['invoice_uuid'];
            $display['reason']='Cobrament original aplicat a la factura del regal. La gestió comercial del dret correspon al propietari de REGAL.';
            $version=(int)$r['version']+1;
            Policy::project('CANCELLED',0,0,0,0);
            $update=$this->query("UPDATE pending_refund_case SET display_json=?,state='CANCELLED',requested_cents=0,version=? WHERE case_id=? AND version=?",
                [json_encode($display,JSON_THROW_ON_ERROR),$version,$r['case_id'],$version-1]);
            self::requireValid($update->rowCount()===1);
            $this->event($r['case_id'],$version,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','custody_gift_assigned',
                'Aplicació fiscal del cobrament original; sense nou cobrament, retorn ni dret emès.',$event);
            return 'DISPOSITION_LINKED';
        }
        $owner=RedsysCustodyBalance::fromCurrentSource($this->db,$order,$previous);
        if ($owner===null) return 'WAITING_DISPOSITION';
        if ($owner->unchanged()) return 'REUSED';
        return $this->recordCustodyBalance($r,$display,$owner,$apply);
    }

    /** Private reconciliation, called under the shared WEB and SIF leases.
     * This cannot be invoked by a browser or by the generic intake worker. */
    public function applyCustodyEnrollment(PDO $web,string $order,bool $apply):array
    {
        $this->transactionRequired();
        $id=RedsysUnallocatedReceiptOwner::identity($order);
        $r=$this->query('SELECT * FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
            [hash('sha256',$id['origin_key'],true)])->fetch(PDO::FETCH_ASSOC);
        self::requireValid(is_array($r)&&$r['case_id']===$id['case_id']);
        $display=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
        $e=$this->query('SELECT action_name,allocation_json FROM pending_refund_event WHERE case_id=? AND version=?',
            [$r['case_id'],$r['version']])->fetch(PDO::FETCH_ASSOC);
        self::requireValid(is_array($e)&&(int)$r['authorized_cents']===0&&(int)$r['confirmed_cents']===0&&(int)$r['reserved_cents']===0
            &&$this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$r['case_id']])->fetchColumn()===false);
        $old=json_decode($e['allocation_json'],true,32,JSON_THROW_ON_ERROR);
        if(($display['allocation_status']??null)==='CUSTODY_ENROLLMENT_ASSIGNED'){
            self::requireValid($e['action_name']==='custody_enrollment_assigned'&&$r['state']==='CANCELLED'
                &&(int)$r['requested_cents']===0&&RedsysCustodyEnrollmentAssignment::verifyFinal($this->db,$order,$old));
            return ['status'=>'REUSED','case_id'=>$r['case_id']];
        }
        self::requireValid(($display['allocation_status']??null)==='CUSTODY_OPEN'&&$r['state']==='REVIEW'
            &&$e['action_name']==='custody_balance'&&(int)$r['requested_cents']===($old['bank_balance_cents']??null)
            &&($display['custody_balance_cents']??null)===$old['bank_balance_cents']);
        $owner=RedsysCustodyEnrollmentAssignment::prepare($this->db,$web,$order,$old,$apply);
        if(!$apply)return ['status'=>'PREVIEW','case_id'=>$r['case_id'],'account'=>$owner];
        self::requireValid($owner instanceof RedsysCustodyEnrollmentAssignment);
        $repo=new \Prisma\Sif\Repository\PaymentRepository(new UuidGenerator(),new \Prisma\Sif\Domain\PaymentStatusCalculator());
        $event=$owner->event($repo->appendCustodyEnrollmentAllocation($this->db,$owner));
        self::requireValid(RedsysCustodyEnrollmentAssignment::verify($this->db,$order,$event));
        if (RedsysCustodyEnrollmentPriorScope::supported($event['account']['prior_scope_schema']??null)) {
            RedsysCustodyEnrollmentAssignment::assertPrior($this->db,$event['account'],$event['root_uuid']);
        }
        $needsProjection=$event['account']['web']['paid_cents']===RedsysCustodyEnrollmentAssignment::paidBefore($event['account']);
        $display['allocation_status']=$needsProjection?'CUSTODY_ENROLLMENT_PROJECTION_PENDING':'CUSTODY_ENROLLMENT_ASSIGNED';
        $display['fiscal_status']='ACCOUNTED';$display['custody_balance_cents']=0;
        $display['custody_invoice_uuid']=$event['account']['invoice_uuid'];
        $display['reason']=$needsProjection?'Cobrament original assignat. Projecció WEB pendent de confirmació.':
            'Cobrament original aplicat a la matrícula i factura prèvia. Saldo WEB ja conciliat.';
        $version=(int)$r['version']+1;$state=$needsProjection?'FISCAL_REVIEW':'CANCELLED';
        Policy::project($state,0,0,0,0);
        $update=$this->query("UPDATE pending_refund_case SET display_json=?,state=?,requested_cents=0,version=? WHERE case_id=? AND version=?",
            [json_encode($display,JSON_THROW_ON_ERROR),$state,$version,$r['case_id'],$version-1]);
        self::requireValid($update->rowCount()===1);
        $this->event($r['case_id'],$version,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària',
            $needsProjection?'custody_enrollment_projection_pending':'custody_enrollment_assigned',
            'Assignació fiscal i arrel de fons de la matrícula; sense nou cobrament ni retorn.',$event);
        if($needsProjection){
            (new TransitionalEnrollmentPaymentProjection())->prepareCustodyCharge($this->db,$r['case_id']);
            return ['status'=>'ENROLLMENT_PROJECTION_PENDING','case_id'=>$r['case_id']];
        }
        return ['status'=>'DISPOSITION_LINKED','case_id'=>$r['case_id']];
    }

    /** Only the matching causal ACK can close a custody projection case. */
    public function ackCustodyEnrollment(string $order,string $operation):void
    {
        $this->transactionRequired();
        $case=RedsysUnallocatedReceiptOwner::identity($order)['case_id'];
        $proof=RedsysCustodyEnrollmentAssignment::projectionProof($this->db,$case);
        $state=(new TransitionalEnrollmentPaymentProjection())->load($this->db,$operation);
        $event=$proof['event'];$a=$event['account'];
        $expected=TransitionalEnrollmentPaymentProjection::plan('CUSTODY_CHARGE',[
            ['movement_uuid'=>$event['root_uuid'],'origin'=>null,'destination'=>$a['id'],'cents'=>$a['amount_cents']]],
            [$a['id']=>['idpag'=>$a['idpag'],'before_cents'=>RedsysCustodyEnrollmentAssignment::paidBefore($a)]],$case);
        self::requireValid($state!==null&&$state['acknowledged']===true&&$state['plan']===$expected);
        $r=$this->query('SELECT * FROM pending_refund_case WHERE case_id=? FOR UPDATE',[$case])->fetch(PDO::FETCH_ASSOC);
        $display=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
        self::requireValid($r['state']==='FISCAL_REVIEW'&&($display['allocation_status']??null)==='CUSTODY_ENROLLMENT_PROJECTION_PENDING');
        $display['allocation_status']='CUSTODY_ENROLLMENT_ASSIGNED';
        $display['reason']='Cobrament original assignat; projecció WEB confirmada.';
        $version=(int)$r['version']+1;
        $update=$this->query("UPDATE pending_refund_case SET display_json=?,state='CANCELLED',version=? WHERE case_id=? AND version=?",
            [json_encode($display,JSON_THROW_ON_ERROR),$version,$case,$version-1]);
        self::requireValid($update->rowCount()===1);
        $this->event($case,$version,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','custody_enrollment_assigned',
            'Projecció WEB confirmada pel journal original.', $event+['projection_operation'=>$operation]);
    }

    private function recordCustodyBalance(array $r,array $display,RedsysCustodyBalance $owner,bool $apply):string
    {
        self::requireValid(($display['unallocated_receipt']??false)===true&&($display['enrollment_ids']??null)===[]
            && in_array($r['state'],['REVIEW','FISCAL_REVIEW','CANCELLED'],true)
            && (int)$r['authorized_cents']===0&&(int)$r['confirmed_cents']===0&&(int)$r['reserved_cents']===0
            && $this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$r['case_id']])->fetchColumn()===false);
        if (!$apply) return 'DISPOSITION_READY';
        $service=new PaymentService(new \Prisma\Sif\Database\TransactionRunner($this->db),new PaymentPayloadValidator(),
            new \Prisma\Sif\Repository\PaymentRepository(new UuidGenerator(),new \Prisma\Sif\Domain\PaymentStatusCalculator()));
        $event=$service->registerCustodyBalanceInTransaction($this->db,$owner);
        $balance=$event['bank_balance_cents'];$state=$balance===0?'CANCELLED':'REVIEW';
        $display['allocation_status']=$balance===0?'CUSTODY_BALANCE_SETTLED':'CUSTODY_OPEN';
        $display['fiscal_status']='NO_FISCAL_DOCUMENT';
        $display['custody_balance_cents']=$balance;
        $display['custody_returned_cents']=$event['return_cents'];
        $display['quarantine_fingerprint']=$event['custody_fingerprint'];
        $display['reason']=$balance===0?'Saldo bancari retornat íntegrament i conciliat.':
            'Saldo rebut en custòdia sense assignació; el retorn acreditat es registra, no s’autoritza cap nou moviment.';
        $version=(int)$r['version']+1;
        Policy::project($state,$balance,0,0,0);
        $update=$this->query("UPDATE pending_refund_case SET display_json=?,state=?,requested_cents=?,version=? WHERE case_id=? AND version=?",
            [json_encode($display,JSON_THROW_ON_ERROR),$state,$balance,$version,$r['case_id'],$version-1]);
        self::requireValid($update->rowCount()===1);
        $this->event($r['case_id'],$version,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària',
            $balance===0?'custody_balance_settled':'custody_balance',
            'Saldo i retorns bancaris acreditats; cap lot ni instrucció de retorn.',$event);
        return 'DISPOSITION_LINKED';
    }

    private function recordFullCustodyReturn(array $r,array $display,RedsysUnallocatedReturn $owner,bool $apply):string
    {
        self::requireValid(($display['unallocated_receipt']??false)===true&&($display['enrollment_ids']??null)===[]
            && in_array($r['state'],['REVIEW','FISCAL_REVIEW'],true)
            && (int)$r['authorized_cents']===0&&(int)$r['confirmed_cents']===0&&(int)$r['reserved_cents']===0
            && $this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$r['case_id']])->fetchColumn()===false);
        if (!$apply) return 'DISPOSITION_READY';
        $service=new PaymentService(new \Prisma\Sif\Database\TransactionRunner($this->db),new PaymentPayloadValidator(),
            new \Prisma\Sif\Repository\PaymentRepository(new UuidGenerator(),new \Prisma\Sif\Domain\PaymentStatusCalculator()));
        $event=$service->registerFullyReturnedCustodyInTransaction($this->db,$owner);
        $display['allocation_status']='CUSTODY_RETURNED';
        $display['fiscal_status']='NO_FISCAL_DOCUMENT';
        $display['custody_returned_cents']=$event['return_cents'];
        $display['quarantine_fingerprint']=$event['custody_fingerprint'];
        $display['reason']='Retorn bancari íntegre acreditat i registrat; cap saldo disponible.';
        $version=(int)$r['version']+1;
        Policy::project('CANCELLED',0,0,0,0);
        $update=$this->query("UPDATE pending_refund_case SET display_json=?,state='CANCELLED',requested_cents=0,version=? WHERE case_id=? AND version=?",
            [json_encode($display,JSON_THROW_ON_ERROR),$version,$r['case_id'],$version-1]);
        self::requireValid($update->rowCount()===1);
        $this->event($r['case_id'],$version,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','custody_returned',
            'Retorn ja realitzat pel banc; registre atòmic del cobrament i del retorn acreditats.',$event);
        return 'DISPOSITION_LINKED';
    }

    private function verifyReturnedCustody(array $r,array $display,string $order):void
    {
        $e=$this->query('SELECT action_name,allocation_json FROM pending_refund_event WHERE case_id=? AND version=?',
            [$r['case_id'],$r['version']])->fetch(PDO::FETCH_ASSOC);
        self::requireValid(is_array($e)&&$e['action_name']==='custody_returned');
        $event=json_decode($e['allocation_json'],true,16,JSON_THROW_ON_ERROR);
        self::requireValid(($display['custody_returned_cents']??null)===($event['return_cents']??null)
            && RedsysUnallocatedReturn::verifyTerminal($this->db,$order,$event));
    }

    /** Reconcile an existing custody case with the actual processed CHARGE.
     * Never mark a duplicate or excess as resolved merely because the money
     * is now assigned; the monetary owner must independently decide. */
    public function recordUnallocatedReceiptAssigned(int $job,string $order,bool $apply,?PDO $specialistWeb=null,array $roster=[]):string
    {
        $this->transactionRequired();
        $proof=RedsysUnallocatedReceiptOwner::lockedAssignedProof($this->db,$job,$order);
        $ids=RedsysUnallocatedReceiptOwner::identity($order);
        $key=hash('sha256',$ids['origin_key'],true);
        $id=$ids['case_id'];
        $r=$this->query('SELECT * FROM pending_refund_case WHERE origin_key=? FOR UPDATE',[$key])->fetch(PDO::FETCH_ASSOC);
        // A committed specialist handoff can be retried after the attestation
        // expires, without reopening or duplicating the monetary reservation.
        if (is_array($r)&&$r['case_id']===$id&&$r['state']==='CANCELLED'
            &&(int)$r['version']===3&&(int)$r['requested_cents']===0
            &&(int)$r['authorized_cents']===0&&(int)$r['confirmed_cents']===0&&(int)$r['reserved_cents']===0) {
            $d=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
            $e=$this->query('SELECT action_name,allocation_json FROM pending_refund_event WHERE case_id=? AND version=3',[$id])->fetch(PDO::FETCH_ASSOC);
            $j=$e?json_decode($e['allocation_json'],true,32,JSON_THROW_ON_ERROR):[];
            $fp=hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR));
            if (($j['schema']??null)==='FAC044_REGAL_BUYER_EXCESS_V1') {
                self::requireValid($e['action_name']==='gift_buyer_excess_return'&&($j['ds_order']??null)===$order
                    &&($j['custody_fingerprint']??null)===$fp&&($j['uuid_payment']??null)===$proof['uuid_payment']
                    &&($j['gift_id']??null)===$proof['original']['source_id']&&$proof['original']['source_type']==='REGAL'
                    &&($d['allocation_status']??null)==='GIFT_BUYER_EXCESS_RETURNED'
                    &&($d['custody_returned_cents']??null)===($j['return_cents']??null)
                    &&($d['unallocated_receipt']??false)===true&&($d['enrollment_ids']??null)===[]
                    &&$this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$id])->fetchColumn()===false);
                RedsysGiftBuyerExcessReturn::verifyReturn($this->db,$j);
                return 'REUSED';
            }
            if (($j['decision']??null)==='ACCOUNTED_SPECIALIST_RESERVE') {
                self::requireValid($e['action_name']==='unallocated_disposition'
                    &&($j['schema']??null)==='FAC044_SPECIALIST_HANDOFF_V1'&&($j['ds_order']??null)===$order
                    &&($j['custody_fingerprint']??null)===$fp&&($j['uuid_payment']??null)===$proof['uuid_payment']
                    &&($d['allocation_status']??null)==='HANDED_OFF'&&($d['quarantine_fingerprint']??null)===$fp
                    &&($d['unallocated_receipt']??false)===true&&($d['enrollment_ids']??null)===[]
                    &&$this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$id])->fetchColumn()===false);
                return 'REUSED';
            }
        }
        self::requireValid(is_array($r) && $r['case_id']===$id && $r['state']==='REVIEW'
            && hash_equals($r['input_hash'],hash('sha256',json_encode($proof['original'],JSON_THROW_ON_ERROR),true))
            && (int)$r['requested_cents']===$proof['original']['bank_cents']
            && (int)$r['authorized_cents']===0 && (int)$r['confirmed_cents']===0 && (int)$r['reserved_cents']===0);
        $display=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
        self::requireValid(($display['unallocated_receipt']??false)===true && $display['enrollment_ids']===[]);
        if ((int)$r['version']===2) {
            $e=$this->query('SELECT action_name,allocation_json FROM pending_refund_event WHERE case_id=? AND version=2',[$id])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($e && $e['action_name']==='unallocated_assigned'
                && ($display['allocation_status']??null)==='ASSIGNED_REVIEW'
                && RedsysUnallocatedReceiptOwner::sameAssignmentProof(json_decode($e['allocation_json'],true,16,JSON_THROW_ON_ERROR),$proof));
            return $this->linkUnallocatedDisposition($r,$display,$proof,$apply,$specialistWeb,$roster);
        }
        self::requireValid((int)$r['version']===1 && $this->query('SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=1',[$id])->fetchColumn()==='unallocated_review'
            && $this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$id])->fetchColumn()===false);
        if (!$apply) return 'ASSIGNMENT_READY';
        $display['allocation_status']='ASSIGNED_REVIEW';
        $display['reason']='Cobrament assignat íntegrament a SIF; pendent de verificar la disposició econòmica.';
        $update=$this->query('UPDATE pending_refund_case SET display_json=?,version=2 WHERE case_id=? AND version=1',
            [json_encode($display,JSON_THROW_ON_ERROR),$id]);
        self::requireValid($update->rowCount()===1);
        $this->event($id,2,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','unallocated_assigned',
            'Assignació confirmada. No acredita ni executa cap devolució.',$proof);
        return 'ASSIGNMENT_RECORDED';
    }

    /** Only hand off to an independently attested real FAC044 monetary case.
     * Full multi-payer/line disposition requires a specialist proof and is
     * deliberately left open rather than guessing a partial owner. */
    private function linkUnallocatedDisposition(array $r,array $display,array $proof,bool $apply,?PDO $specialistWeb=null,array $roster=[]):string
    {
        $payment=$proof['uuid_payment'];$gross=$proof['original']['bank_cents'];
        $matches=$this->query("SELECT c.*,e.allocation_json FROM pending_refund_event e
            JOIN pending_refund_case c ON c.case_id=e.case_id
            WHERE e.version=1 AND e.action_name='decision'
            AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.schema'))='FAC044_DIRECT_REQUEST_V1'
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.uuid_payment'))=BINARY ?
            LIMIT 2 FOR UPDATE",[$payment])->fetchAll(PDO::FETCH_ASSOC);
        if (count($matches)!==1) {
            $order=$proof['original']['ds_order'];
            $fingerprint=hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR));
            $signed=RedsysReceiptDisposition::published($order,$fingerprint);
            if (($signed['decision']??null)==='ACCOUNTED_GIFT_EXCESS_RETURN') {
                self::requireValid($matches===[]&&$this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$r['case_id']])->fetchColumn()===false);
                $event=RedsysGiftBuyerExcessReturn::register($this->db,$proof,$signed,$apply);
                if (!$apply) return 'DISPOSITION_READY';
                $display['allocation_status']='GIFT_BUYER_EXCESS_RETURNED';
                $display['fiscal_status']='ACCOUNTED';$display['custody_returned_cents']=$event['return_cents'];
                $display['reason']='Excés retornat al comprador original del regal i conciliat. Dret del beneficiari intacte.';
                Policy::project('CANCELLED',0,0,0,0);
                $update=$this->query("UPDATE pending_refund_case SET display_json=?,state='CANCELLED',requested_cents=0,version=3 WHERE case_id=? AND version=2",
                    [json_encode($display,JSON_THROW_ON_ERROR),$r['case_id']]);
                self::requireValid($update->rowCount()===1);
                $this->event($r['case_id'],3,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','gift_buyer_excess_return',
                    'Retorn ja realitzat pel banc; registre i conciliació del compte del comprador.',$event);
                return 'DISPOSITION_LINKED';
            }
            if (($signed['decision']??null)==='ACCOUNTED_SPECIALIST_RESERVE') {
                self::requireValid($matches===[]&&$signed['uuid_payment']===$payment&&$signed['amount_cents']===$gross
                    &&$signed['receipt_sha256']===$proof['original']['receipt_sha256']
                    &&in_array($proof['original']['source_type'],['PACK','GRUP','USOC_ALUMNE'],true)
                    &&in_array($proof['original']['diagnostic_kind'],['DUPLICATE_REVIEW','EXCESS_REVIEW'],true));
                if (!$apply||$specialistWeb===null) return 'SPECIALIST_RESERVATION_READY';
                $handoff=RedsysSpecialistExcessReservation::reserve($this->db,$specialistWeb,$order,$signed,$proof,$roster);
                return $this->finishSpecialistHandoff($r,$display,$order,$fingerprint,$handoff,true);
            }
            if (($signed['decision']??null)==='ACCOUNTED_SPECIALIST_HANDOFF') {
                self::requireValid($signed['uuid_payment']===$payment&&$signed['amount_cents']===$gross
                    && $signed['receipt_sha256']===$proof['original']['receipt_sha256']);
                return $this->recordSpecialistCustodyHandoff($r,$display,$order,$fingerprint,$signed,$apply);
            }
            if ($matches!==[]) return 'WAITING_DISPOSITION';
            return $this->resolveAssignedWithoutRefund($r,$display,$proof,$apply);
        }
        $m=$matches[0];$e=json_decode($m['allocation_json'],true,16,JSON_THROW_ON_ERROR);
        $a=$e['source_attestation']??[];
        $enrollment=$e['enrollment_id']??null;
        $amount=$e['requested_cents']??null;
        if (!is_int($enrollment)||$enrollment<=0||!is_int($amount)||$amount<=0||$amount>$gross
            || ($e['case_id']??null)!==$m['case_id'] || ($e['uuid_payment']??null)!==$payment
            || !CourseReceiptOwnershipJournal::uuid($e['uuid_factura']??null)
            || !is_int($e['line_id']??null)||$e['line_id']<=0
            || !CourseReceiptOwnershipJournal::sha($a['request_sha256']??null)
            || !CourseReceiptOwnershipJournal::sha($a['ownership_sha256']??null)
            || !hash_equals($m['origin_key'],hash('sha256',PendingRefundDirectRequest::originKey($enrollment,$payment),true))
            || (int)$m['requested_cents']!==$amount
            || !in_array($m['state'],['DECISION_REQUIRED','AUTHORIZED','IN_PROGRESS','PARTIAL','REVIEW','COMPLETED'],true)
            || (int)$m['reserved_cents']+(int)$m['confirmed_cents']<=0) return 'WAITING_DISPOSITION';
        // All attributable roots, including spent ones, must belong to this
        // exact enrollment and fiscal line. A shared receipt is not a direct case.
        $roots=(new EnrollmentFundMovementRepository(new UuidGenerator()))
            ->findLogicalExternalAllocationsForPayment($this->db,$payment,true);
        $lots=$this->query('SELECT lot_uuid,enrollment_id FROM pending_refund_lot WHERE case_id=? FOR UPDATE',[$m['case_id']])->fetchAll(PDO::FETCH_ASSOC);
        if ($roots===[]||$lots===[]||count($roots)>200||count($lots)>200) return 'WAITING_DISPOSITION';
        $ids=[];$total=0;
        foreach ($roots as $root) {
            if (($root['UUID_PAYMENT']??null)!==$payment || ($root['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'
                || ($root['CURRENCY']??null)!=='EUR'||(int)($root['ID_INSC_DESTI']??0)!==$enrollment
                || ($root['UUID_FACTURA']??null)!==$e['uuid_factura']||(int)($root['ID_FACTURA_LINIA']??0)!==$e['line_id']
                || !CourseReceiptOwnershipJournal::uuid($root['UUID_MOVEMENT']??null)
                || isset($ids[$root['UUID_MOVEMENT']])||!preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',(string)($root['IMPORT']??''))) return 'WAITING_DISPOSITION';
            $ids[$root['UUID_MOVEMENT']]=true;$total+=(int)str_replace('.','',$root['IMPORT']);
        }
        if ($total!==$gross) return 'WAITING_DISPOSITION';
        foreach ($lots as $lot) if (!isset($ids[$lot['lot_uuid']])||(int)$lot['enrollment_id']!==$enrollment) return 'WAITING_DISPOSITION';
        self::requireValid($this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$r['case_id']])->fetchColumn()===false);
        if (!$apply) return 'DISPOSITION_READY';
        Policy::project('CANCELLED',0,0,0,0);
        $display['allocation_status']='HANDED_OFF';
        $display['reason']='Revisió de custòdia derivada al propietari econòmic acreditat. No és una devolució executada.';
        $display['bank_cents_snapshot']=$gross;
        $update=$this->query("UPDATE pending_refund_case SET display_json=?,state='CANCELLED',requested_cents=0,version=3 WHERE case_id=? AND version=2",
            [json_encode($display,JSON_THROW_ON_ERROR),$r['case_id']]);
        self::requireValid($update->rowCount()===1);
        $this->event($r['case_id'],3,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','unallocated_disposition',
            'Derivació acreditada; cap moviment econòmic executat.', ['schema'=>'FAC044_CUSTODY_HANDOFF_V1','uuid_payment'=>$payment,
                'monetary_case_id'=>$m['case_id'],'source_attestation'=>$a,'bank_cents'=>$gross]);
        return 'DISPOSITION_LINKED';
    }

    private function recordSpecialistCustodyHandoff(array $r,array $display,string $order,string $fp,array $signed,bool $apply):string
    {
        $proof=RedsysReceiptDisposition::checkSpecialistHandoff($this->db,$order,$signed);
        return $this->finishSpecialistHandoff($r,$display,$order,$fp,$proof,$apply);
    }

    private function finishSpecialistHandoff(array $r,array $display,string $order,string $fp,array $proof,bool $apply):string
    {
        self::requireValid(($display['unallocated_receipt']??false)===true&&($display['enrollment_ids']??null)===[]
            && in_array($r['state'],['REVIEW','FISCAL_REVIEW'],true)
            && (int)$r['authorized_cents']===0&&(int)$r['confirmed_cents']===0&&(int)$r['reserved_cents']===0
            && $this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$r['case_id']])->fetchColumn()===false);
        if (!$apply) return 'DISPOSITION_READY';
        $display['allocation_status']='HANDED_OFF';
        $display['reason']='Custòdia derivada als expedients monetaris especialitzats acreditats. No és un retorn executat.';
        $display['quarantine_fingerprint']=$fp;
        $version=(int)$r['version']+1;Policy::project('CANCELLED',0,0,0,0);
        $update=$this->query("UPDATE pending_refund_case SET display_json=?,state='CANCELLED',requested_cents=0,version=? WHERE case_id=? AND version=?",
            [json_encode($display,JSON_THROW_ON_ERROR),$version,$r['case_id'],$version-1]);
        self::requireValid($update->rowCount()===1);
        $this->event($r['case_id'],$version,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','unallocated_disposition',
            'Derivació múltiple acreditada; cap moviment executat.',
            ['schema'=>'FAC044_SPECIALIST_HANDOFF_V1','ds_order'=>$order,'custody_fingerprint'=>$fp]+$proof);
        return 'DISPOSITION_LINKED';
    }

    private function resolveAssignedWithoutRefund(array $r,array $display,array $proof,bool $apply):string
    {
        $original=$proof['original'];$order=$original['ds_order'];
        $fingerprint=hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR));
        $disposition=RedsysReceiptDisposition::published($order,$fingerprint);
        if ($disposition===null) return 'WAITING_DISPOSITION';
        self::requireValid($disposition['decision']==='ACCOUNTED_NO_REFUND_DUE'
            && $disposition['uuid_payment']===$proof['uuid_payment']
            && $disposition['receipt_sha256']===$original['receipt_sha256']
            && $disposition['amount_cents']===$original['bank_cents']);
        $e=RedsysReceiptDisposition::check($this->db,$order,['evidence'=>[[
            'sha256'=>$original['receipt_sha256'],'response'=>'0000','reported_cents'=>$original['bank_cents']
        ]]],$disposition);
        self::requireValid($this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$r['case_id']])->fetchColumn()===false);
        if (!$apply) return 'DISPOSITION_READY';
        $display['allocation_status']='CUSTODY_RESOLVED';$display['fiscal_status']='ACCOUNTED';
        $display['reason']='Aplicació fiscal i monetària acreditada; cap retorn pendent segons el propietari comercial.';
        $display['bank_cents_snapshot']=$original['bank_cents'];
        Policy::project('CANCELLED',0,0,0,0);
        $update=$this->query("UPDATE pending_refund_case SET display_json=?,state='CANCELLED',requested_cents=0,version=3 WHERE case_id=? AND version=2",
            [json_encode($display,JSON_THROW_ON_ERROR),$r['case_id']]);
        self::requireValid($update->rowCount()===1);
        $this->event($r['case_id'],3,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','custody_disposition',
            'Disposició de custòdia acreditada; sense efectes econòmics executats.',
            ['schema'=>'FAC044_CUSTODY_DISPOSITION_EVENT_V1','ds_order'=>$order,'custody_fingerprint'=>$fingerprint]+$e);
        return 'DISPOSITION_LINKED';
    }

    /** Same custody case identity, even when previously classified as valid.
     * A later quarantine escalates review; it cannot change any money case. */
    public function recordQuarantinedReceiptReview(string $order,array $roster,bool $apply):string
    {
        $this->transactionRequired();
        $proof=RedsysQuarantinedReceiptOwner::lockedProof($this->db,$order);
        $grants=RedsysUnallocatedReceiptOwner::roster($roster);
        $ids=RedsysUnallocatedReceiptOwner::identity($order);
        $id=$ids['case_id'];$key=hash('sha256',$ids['origin_key'],true);
        $display=RedsysQuarantinedReceiptOwner::display($proof);
        $excess=RedsysQuarantinedReceiptOwner::overcapture($this->db,$order,$proof);
        if ($excess!==null) {
            $display['origin']='Excés de cobrament';
            $display['reported_excess_cents']=$excess;
            $display['reason']='El rebut declarat supera l’import de la intenció original; pendent de verificar l’excés econòmic.';
        }
        Policy::project('FISCAL_REVIEW',0,0,0,0);
        $r=$this->query('SELECT * FROM pending_refund_case WHERE origin_key=? FOR UPDATE',[$key])->fetch(PDO::FETCH_ASSOC);
        $version=1;
        if ($r) {
            $old=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
            self::requireValid($r['case_id']===$id && ($old['unallocated_receipt']??false)===true
                && ($old['enrollment_ids']??null)===[] && in_array($r['state'],['REVIEW','FISCAL_REVIEW','CANCELLED'],true)
                && (int)$r['authorized_cents']===0 && (int)$r['confirmed_cents']===0 && (int)$r['reserved_cents']===0
                && $this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$id])->fetchColumn()===false);
            if (($old['quarantine_fingerprint']??null)===$display['quarantine_fingerprint']) {
                if ($r['state']==='CANCELLED' && ($old['allocation_status']??null)==='CUSTODY_RESOLVED') {
                    self::requireValid($this->query("SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=?",
                        [$id,$r['version']])->fetchColumn()==='custody_disposition');
                    return 'REUSED';
                }
                if ($r['state']==='CANCELLED' && ($old['allocation_status']??null)==='CUSTODY_RETURNED') {
                    $this->verifyReturnedCustody($r,$old,$order);
                    return 'REUSED';
                }
                if ($r['state']==='CANCELLED'&&($old['allocation_status']??null)==='HANDED_OFF') {
                    $event=$this->query('SELECT action_name,allocation_json FROM pending_refund_event WHERE case_id=? AND version=?',[$id,$r['version']])->fetch(PDO::FETCH_ASSOC);
                    if ($event&&$event['action_name']==='unallocated_disposition'&&(json_decode($event['allocation_json'],true,32,JSON_THROW_ON_ERROR)['schema']??null)==='FAC044_SPECIALIST_HANDOFF_V1') return 'REUSED';
                }
                if ($r['state']==='FISCAL_REVIEW') return 'REUSED';
            }
            $version=(int)$r['version']+1;
        }
        if (!$apply) return 'READY';
        if ($r) {
            $update=$this->query("UPDATE pending_refund_case SET display_json=?,state='FISCAL_REVIEW',requested_cents=0,version=? WHERE case_id=? AND version=?",
                [json_encode($display,JSON_THROW_ON_ERROR),$version,$id,$version-1]);
            self::requireValid($update->rowCount()===1);
        } else {
            $this->query('INSERT INTO pending_refund_case
                (case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,confirmed_cents,reserved_cents)
                VALUES (?,?,?,?,?,?,?,?,?)',[$id,$key,hex2bin($display['quarantine_fingerprint']),json_encode($display,JSON_THROW_ON_ERROR),'FISCAL_REVIEW',0,0,0,0]);
            foreach ($grants as $actor) $this->query('INSERT INTO pending_refund_access(case_id,actor_id,can_manage,can_decide) VALUES(?,?,0,0)',[$id,$actor]);
        }
        $this->event($id,$version,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','quarantine_review',
            'Custòdia en quarantena; cap import disponible per retornar.',$proof);
        return $r?'UPDATED':'CREATED';
    }

    /** Resolution is an immutable review event, not an instruction to bank
     * or worker. It is valid only for this exact set of custody hashes. */
    public function resolveQuarantinedReceipt(string $order,bool $apply):string
    {
        $this->transactionRequired();
        $proof=RedsysQuarantinedReceiptOwner::lockedProof($this->db,$order);
        $display=RedsysQuarantinedReceiptOwner::display($proof);
        $fingerprint=$display['quarantine_fingerprint'];
        $ids=RedsysUnallocatedReceiptOwner::identity($order);
        $r=$this->query('SELECT * FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
            [hash('sha256',$ids['origin_key'],true)])->fetch(PDO::FETCH_ASSOC);
        if (!$r) return 'WAITING_DISPOSITION';
        $old=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
        self::requireValid($r['case_id']===$ids['case_id']&&($old['unallocated_receipt']??false)===true
            && ($old['enrollment_ids']??null)===[]&&(int)$r['requested_cents']===0
            && (int)$r['authorized_cents']===0&&(int)$r['confirmed_cents']===0&&(int)$r['reserved_cents']===0
            && ($old['quarantine_fingerprint']??null)===$fingerprint
            && $this->query('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$r['case_id']])->fetchColumn()===false);
        if ($r['state']==='CANCELLED'&&($old['allocation_status']??null)==='CUSTODY_RESOLVED') {
            self::requireValid($this->query('SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=?',[$r['case_id'],$r['version']])->fetchColumn()==='custody_disposition');
            return 'REUSED';
        }
        if ($r['state']==='CANCELLED'&&($old['allocation_status']??null)==='HANDED_OFF') {
            $event=$this->query('SELECT action_name,allocation_json FROM pending_refund_event WHERE case_id=? AND version=?',[$r['case_id'],$r['version']])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($event&&$event['action_name']==='unallocated_disposition'&&(json_decode($event['allocation_json'],true,32,JSON_THROW_ON_ERROR)['schema']??null)==='FAC044_SPECIALIST_HANDOFF_V1');
            return 'REUSED';
        }
        if ($r['state']==='CANCELLED'&&($old['allocation_status']??null)==='CUSTODY_RETURNED') {
            $this->verifyReturnedCustody($r,$old,$order);
            return 'REUSED';
        }
        self::requireValid($r['state']==='FISCAL_REVIEW'&&($old['allocation_status']??null)==='QUARANTINE_REVIEW');
        $disposition=RedsysReceiptDisposition::published($order,$fingerprint);
        if ($disposition===null) return 'WAITING_DISPOSITION';
        if ($disposition['decision']==='ACCOUNTED_SPECIALIST_HANDOFF') {
            $selected=array_filter($proof['evidence'],static fn(array $e):bool=>$e['sha256']===$disposition['receipt_sha256']
                && (int)$e['response']<=99&&$e['reported_cents']===$disposition['amount_cents']);
            self::requireValid(count($selected)===1);
            return $this->recordSpecialistCustodyHandoff($r,$display,$order,$fingerprint,$disposition,$apply);
        }
        if ($disposition['decision']==='CUSTODY_BALANCE_UNALLOCATED') {
            $owner=RedsysCustodyBalance::fromCurrentSource($this->db,$order,null);
            self::requireValid($owner!==null);
            return $this->recordCustodyBalance($r,$display,$owner,$apply);
        }
        if ($disposition['decision']==='FULL_RETURN_UNALLOCATED') {
            $owner=RedsysUnallocatedReturn::fromCurrentSource($this->db,$order,null);
            self::requireValid($owner!==null);
            return $this->recordFullCustodyReturn($r,$display,$owner,$apply);
        }
        $e=RedsysReceiptDisposition::check($this->db,$order,$proof,$disposition);
        if (!$apply) return 'DISPOSITION_READY';
        $display['allocation_status']='CUSTODY_RESOLVED';
        $display['fiscal_status']=$e['decision']==='NO_CAPTURE'?'NO_CAPTURE':'ACCOUNTED';
        $display['reason']=$e['decision']==='NO_CAPTURE'?'Absència de cobrament acreditada per les fonts independents.':
            'Cobrament i aplicació fiscal acreditats; no hi ha retorn pendent segons el propietari comercial.';
        $version=(int)$r['version']+1;
        Policy::project('CANCELLED',0,0,0,0);
        $update=$this->query("UPDATE pending_refund_case SET display_json=?,state='CANCELLED',version=? WHERE case_id=? AND version=?",
            [json_encode($display,JSON_THROW_ON_ERROR),$version,$r['case_id'],$version-1]);
        self::requireValid($update->rowCount()===1);
        $this->event($r['case_id'],$version,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària','custody_disposition',
            'Disposició de custòdia acreditada; sense efectes econòmics executats.',
            ['schema'=>'FAC044_CUSTODY_DISPOSITION_EVENT_V1','ds_order'=>$order,'custody_fingerprint'=>$fingerprint]+$e);
        return 'DISPOSITION_LINKED';
    }

    private function event(string $id,int $version,string $actor,string $name,string $action,string $reason,array $allocation=[]): void
    {
        $this->query('INSERT INTO pending_refund_event(case_id,version,actor_id,actor_name,action_name,reason,allocation_json)
            VALUES(?,?,?,?,?,?,?)',[$id,$version,$actor,$name,$action,$reason,$allocation===[]?null:json_encode($allocation,JSON_THROW_ON_ERROR)]);
        $paid=in_array($action,['PARTIAL','COMPLETED'],true);
        $initial=$version===1 && in_array($action,['decision','authorized','fiscal_review','entitlement_review'],true);
        $resolution=$version>=2 && $action==='resolve';
        $transfer=$version>=2 && in_array($action,['transfer_pending','transfer_confirmed'],true);
        if ($action==='incident' || $paid || $initial || $resolution || $transfer) {
            $targets=($initial || $resolution || $transfer)?['intranet'=>self::INCIDENT_TARGETS['intranet']]
                :($paid?self::MANAGEMENT_TARGETS:self::INCIDENT_TARGETS);
            $prefix=$transfer?'REFUND_TRANSFER_':($initial?'REFUND_CASE_':($resolution?'REFUND_RESOLUTION_':($paid?'REFUND_MANAGEMENT_':'REFUND_INCIDENT_')));
            // The sender must re-read the event and check current grants. Do not copy
            // the subject, reason, student or operator into a transport payload.
            $outbox = new NotificationOutboxRepository(new UuidGenerator());
            foreach ($targets as $target=>$address) {
                $outbox->enqueue($this->db,[
                    'template_code'=>$prefix.($target==='intranet'?'INTRA':'EMAIL'),
                    'template_version'=>'FAC044-v1',
                    'correlation_id'=>$id,
                    'recipient_type'=>'REFUND_OPERATOR',
                    'recipient_hash'=>hash('sha256',$address),
                    'idempotency_key'=>hash('sha256',"FAC044|$id|$version|$target"),
                    'payload'=>['case_id'=>$id,'version'=>$version,'target'=>$target],
                ]);
            }
        }
    }

    public const MANAGEMENT_TARGETS = [
        'resguard'=>'resguard.gestio@formacio.prisma.cat',
        'intranet'=>'FAC044_AUTHORIZED_OPERATORS',
    ];

    public const INCIDENT_TARGETS = [
        'secretaria'=>'secretaria@prisma.cat',
        'gestio'=>'gestio@prisma.cat',
        'suport'=>'suport.informatic@prisma.cat',
        'intranet'=>'FAC044_AUTHORIZED_OPERATORS',
    ];

    public static function next(string $state,string $action,int $confirmed): string
    {
        return match (true) {
            $state==='AUTHORIZED' && $action==='start' => 'IN_PROGRESS',
            in_array($state,['AUTHORIZED','IN_PROGRESS','PARTIAL'],true) && $action==='incident' => 'REVIEW',
            in_array($state,['AUTHORIZED','IN_PROGRESS','PARTIAL'],true) && $action==='cancel_return' => 'DECISION_REQUIRED',
            $state==='REVIEW' && $action==='resolve' => $confirmed > 0 ? 'PARTIAL' : 'IN_PROGRESS',
            $state==='DECISION_REQUIRED' && $confirmed===0 && in_array($action,['change_pending'],true) => 'DECISION_REQUIRED',
            $state==='DECISION_REQUIRED' && $confirmed===0 && $action==='retain' => 'CANCELLED',
            $state==='DECISION_REQUIRED' && $confirmed===0 && $action==='split' => 'AUTHORIZED',
            $state==='DECISION_REQUIRED' && in_array($action,['authorize','authorize_partial'],true) => $confirmed>0?'PARTIAL':'AUTHORIZED',
            $action==='note' && in_array($state,['AUTHORIZED','IN_PROGRESS','PARTIAL','DECISION_REQUIRED','FISCAL_REVIEW','ENTITLEMENT_REVIEW'],true) => $state,
            default => throw new \DomainException('Invalid transition'),
        };
    }

    /** One explicit allocation per locked lot, ordered by immutable UUID. Never guess a FIFO split. */
    public static function splitPlan(array $reserved,array $selected): array
    {
        self::requireValid(array_is_list($selected) && count($reserved)===count($selected) && count($selected)<=100);
        foreach (array_values($reserved) as $i=>$cap) {
            self::requireValid(is_int($cap) && is_int($selected[$i]) && $selected[$i]>=0 && $selected[$i]<=$cap);
        }
        $total=array_sum($selected);
        self::requireValid($total>0 && $total<array_sum($reserved));
        return ['authorized'=>$total,'retained'=>array_sum($reserved)-$total];
    }

    /** Return the already locked scope, in the same canonical FLOW order. */
    private function lockEnrollments(string $id): array
    {
        $ids=$this->query('SELECT DISTINCT enrollment_id FROM pending_refund_lot WHERE case_id=? ORDER BY enrollment_id',
            [$id])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid($ids!==[]);
        $ids=array_map('intval',$ids);
        foreach ($ids as $enrollment) (new Locks())->lockInscription($this->db,$enrollment);
        return $ids;
    }

    /** FAC044 only: reduce an exact row of its own reservation. Both economic
     * decisions and UC028 settlement use this CAS; no release/re-reserve gap.
     * The owner must roll back the entire transaction on any failure.
     */
    private function reduceOwnLot(string $id,int $enrollment,string $lot,int $before,int $after): void
    {
        $this->transactionRequired();
        self::requireValid($enrollment>0 && $after>=0 && $after<=$before);
        // MySQL reports zero changed rows for an unchanged amount. Do not
        // manufacture an update; the caller checks all rows after the write.
        if ($before===$after) return;
        $changed=$this->query('UPDATE pending_refund_lot SET reserved_cents=?
            WHERE case_id=? AND enrollment_id=? AND lot_uuid=? AND reserved_cents=?',
            [$after,$id,$enrollment,$lot,$before]);
        self::requireValid($changed->rowCount()===1);
    }

    /** Existing split event: seal exact before/authorized/retained amounts
     * per immutable lot. Keep the positional selection for historical replay.
     * The caller owns FLOW, ACL, agreement and the original transaction.
     */
    public static function splitDecisionEvidence(array $locked,array $selected,int $requested):array
    {
        self::requireValid(array_is_list($locked) && array_is_list($selected)
            && count($locked)===count($selected) && count($locked)>0 && count($locked)<=100
            && $requested>0 && $requested<=999999999999);
        $rows=[];$caps=[];$sum=0;$previous='';
        foreach ($locked as $i=>$lot) {
            $id=self::persistedCents($lot['enrollment_id']??null);
            $uuid=$lot['lot_uuid']??null;
            $before=self::persistedCents($lot['reserved_cents']??null);
            self::requireValid($id>0 && is_string($uuid)
                && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)===1
                && strcmp($previous,$uuid)<0 && $before>=0 && $before<=$requested-$sum
                && is_int($selected[$i]) && $selected[$i]>=0 && $selected[$i]<=$before);
            $previous=$uuid;$sum+=$before;$caps[]=$before;
            $rows[]=['enrollment_id'=>$id,'lot_uuid'=>$uuid,'before_cents'=>$before,
                'authorized_cents'=>$selected[$i],'retained_cents'=>$before-$selected[$i]];
        }
        self::requireValid($sum===$requested);
        $plan=self::splitPlan($caps,$selected);
        return ['schema'=>'FAC044_SPLIT_V1','selected'=>$selected,'requested_cents'=>$requested,
            'authorized_cents'=>$plan['authorized'],'retained_cents'=>$plan['retained'],'lots'=>$rows];
    }

    /** Old events remain replayable, but do not prove the released lot split. */
    public static function splitReplaySelection(mixed $allocation):array
    {
        self::requireValid(is_array($allocation));
        if (array_is_list($allocation)) return $allocation;
        $sealed=($allocation['schema']??null)==='FAC044_SPLIT_V2';
        if ($sealed) {
            self::requireValid(is_string($allocation['retention_scope_hash']??null)
                && preg_match('/^[a-f0-9]{64}$/D',$allocation['retention_scope_hash'])===1);
            unset($allocation['retention_scope_hash'],$allocation['native_free_retention']);
            $allocation['schema']='FAC044_SPLIT_V1';
        }
        self::requireValid(($allocation['schema']??null)==='FAC044_SPLIT_V1'
            && is_array($allocation['lots']??null) && array_is_list($allocation['lots'])
            && is_array($allocation['selected']??null)
            && is_int($allocation['requested_cents']??null));
        $locked=[];
        foreach ($allocation['lots'] as $lot) {
            self::requireValid(is_array($lot));
            $locked[]=['enrollment_id'=>$lot['enrollment_id']??null,'lot_uuid'=>$lot['lot_uuid']??null,
                'reserved_cents'=>$lot['before_cents']??null];
        }
        $canonical=self::splitDecisionEvidence($locked,$allocation['selected'],$allocation['requested_cents']);
        // JSON object keys may be reordered by MySQL. Check values and types,
        // including every lot, without depending on JSON object key order.
        self::requireValid(count($allocation)===count($canonical)
            && ($allocation['authorized_cents']??null)===$canonical['authorized_cents']
            && ($allocation['retained_cents']??null)===$canonical['retained_cents']
            && count($allocation['lots'])===count($canonical['lots']));
        foreach ($canonical['lots'] as $i=>$row) {
            $actual=$allocation['lots'][$i];
            self::requireValid(count($actual)===count($row));
            foreach ($row as $k=>$v) self::requireValid(($actual[$k]??null)===$v);
        }
        return $canonical['selected'];
    }

    /** Existing HTTP/legacy entry: no independent protection provider.
     * Exact committed replays remain available, new reserve releases fail closed.
     */
    public function transition(string $actor,string $name,string $id,int $version,string $action,string $reason,array $selected=[],
        mixed $changeDiscount=null): void
    {
        if ($action==='confirm_transfer') {
            self::requireValid($selected===[] && $changeDiscount===null);
            $this->finalizeReservedTransfer($actor,$name,$id,$version,trim($reason));
            return;
        }
        $this->transitionInternal($actor,$name,$id,$version,$action,$reason,$selected,null,$changeDiscount);
    }

    /** FAC044 records the agreement only. No price calculation, destination
     * eligibility, consent, fiscal decision or execution is implied. */
    public static function pendingChangeAllocation(mixed $discount): array
    {
        self::requireValid(in_array($discount,[0,25],true));
        return ['schema'=>'FAC044_CHANGE_OPTION_V1','discount_percent'=>$discount];
    }

    /** Decode independently of JSON object key order, without type coercion. */
    public static function pendingChangeDiscount(mixed $allocation): int
    {
        self::requireValid(is_array($allocation) && count($allocation)===2
            && ($allocation['schema']??null)==='FAC044_CHANGE_OPTION_V1');
        return self::pendingChangeAllocation($allocation['discount_percent']??null)['discount_percent'];
    }

    /** Private server-owner entry, not an HTTP action. Protection must be
     * independently persisted, current and visible to every funds consumer.
     * It must bind the exact decision scope and agreement; never construct
     * the provider from the operator's submitted text or proposed amount.
     * Caller owns CURS/all-channel fence, WEB and SIF transactions, and must
     * roll back on every exception. No payment, fiscal or protection writer.
     */
    public function transitionWithProtectedRetention(PDO $web,string $actor,string $name,string $id,
        int $version,string $action,string $reason,array $selected,\Closure $protection,\Closure $receiptApproval,
        bool $requireSealedReplay=false):void
    {
        $this->transactionRequired();
        self::requireValid(in_array($action,['retain','split'],true));
        // Reuse #2179's physical preflight BEFORE the first FAC044/FLOW read.
        // Unsafe context is not a missing-proof REVIEW.
        CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        $guard=function(array $scope,array $before,array $after) use($web,$protection,$receiptApproval):void {
            $evidence=$this->receiptCommercialEvidence($web,
                static function(PDO $sif,PDO $legacy,array $source) use($protection,$scope):array {
                    $proof=$protection($sif,$legacy,$source,$scope);
                    return self::assertRetentionProof($scope,$source,$proof);
                },$receiptApproval);
            $held=$this->reservations($scope['enrollment_id']);ksort($held,SORT_STRING);
            self::requireValid($held===$before);
            $snapshot=(new TransitionalEnrollmentFundSnapshot())->read($this->db,$scope['enrollment_id'],$evidence);
            self::assertProtectedRetention($snapshot,$before,$after);
            if (!$web->inTransaction()) throw new \LogicException('Retention WEB transaction lost');
            $this->transactionRequired();
        };
        try {
            $this->transitionInternal($actor,$name,$id,$version,$action,$reason,$selected,$guard,null,$requireSealedReplay);
        } finally {
            CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        }
    }

    /** The authenticated operator's agreement and the real fiscal net are
     * sufficient for a direct ordinary receipt. No new ownership assertion,
     * protection certificate or external signature is created. */
    public function transitionWithNativeRetention(PDO $web,string $actor,string $name,string $id,int $version,
        string $action,string $reason,array $selected,\Closure $check):void
    {
        $this->transactionRequired();
        CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        $guard=function(array $scope,array $before,array $after)use($web,$id,$check):?array {
            $row=$this->query('SELECT display_json FROM pending_refund_case WHERE case_id=? FOR UPDATE',[$id])->fetchColumn();
            $display=json_decode((string)$row,true,16,JSON_THROW_ON_ERROR);
            $receipt=$display['original_tpv_scope']??null;
            self::requireValid(Fac044NativeDisposition::receiptScope($receipt,$scope['enrollment_id'])
                &&in_array($display['origin']??null,['Baixa','Anul·lació de curs'],true));
            $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$scope['enrollment_id']);
            $check($source,$receipt);
            $fiscal=Fac044NativeDisposition::fiscal($this->db,$receipt);
            $snapshot=Fac044NativeDisposition::snapshot($this->db,$source,$receipt,$fiscal);
            $held=$this->reservations($scope['enrollment_id']);ksort($held,SORT_STRING);
            self::requireValid($held===$before);
            if($fiscal['net_cents']===0){
                // The exact released reservation becomes a FREE residual of
                // this same ledger, not a second credit or payment.
                Fac044NativeDisposition::assertStudent($web,$scope['enrollment_id'],(string)($display['dni']??''),$fiscal);
                self::assertFreeRetention($snapshot,$before,$after,$snapshot['original_tpv_scope'],$fiscal);
                return Fac044NativeDisposition::freeSeal($scope,$snapshot['original_tpv_scope'],$fiscal);
            }
            self::assertProtectedRetention($snapshot,$before,$after,$snapshot['original_tpv_scope']);
            return null;
        };
        $this->transitionInternal($actor,$name,$id,$version,$action,$reason,$selected,$guard,null,true);
    }

    /** Full direct root held before the operation; after it, reserved
     * plus reusable balance must exhaust the reconciled residual. */
    public static function assertFreeRetention(array $snapshot,array $before,array $after,array $receipt,array $fiscal):void
    {
        self::requireValid(Fac044NativeDisposition::receiptScope($receipt,$receipt['enrollment_id']??0)
            &&($fiscal['net_cents']??null)===0&&($fiscal['uuid']??null)===$receipt['uuid_factura']
            &&CourseReceiptOwnershipJournal::uuid($fiscal['rectification']??null)
            &&($snapshot['protected_cents']??null)===0&&count($before)===1
            &&array_keys($before)===array_keys($after)&&array_keys($before)===$receipt['lots']
            &&($snapshot['eligible_lots']??null)===$before&&($snapshot['ledger_cents']??null)===array_sum($before)
            &&($snapshot['web_cents']??null)===array_sum($before)&&Fac044OriginalTpvReturn::matches($snapshot,$receipt));
        $held=array_filter($after,static fn(int $n):bool=>$n>0);
        foreach($after as $lot=>$n)self::requireValid(is_int($n)&&$n>=0&&$n<=$before[$lot]);
        $free=array_sum($before)-array_sum($after);
        $view=self::availabilityForLots($snapshot,$held,$receipt);
        self::requireValid($free>0&&$view['status']==='CALCULATED'&&$view['protected_cents']===0
            &&$view['reserved_cents']===array_sum($after)&&$view['available_cents']===$free);
    }

    /** Extra decision binding; the shared commercial adapter still validates
     * the authoritative WEB identity, approved flag, state and protected amount.
     */
    public static function assertRetentionProof(array $scope,array $source,mixed $proof):array
    {
        self::requireValid(is_array($proof) && ($proof['basis']??null)==='VERIFIED_RETENTION_DECISION'
            && ($proof['approved']??null)===true
            && is_string($scope['agreement_ref']??null) && is_string($scope['scope_hash']??null)
            && ($proof['evidence_ref']??null)===$scope['agreement_ref']
            && ($proof['retention_scope_hash']??null)===$scope['scope_hash']
            && ($source['enrollment_id']??null)===$scope['enrollment_id']
            && in_array($source['state']??null,['X','C'],true));
        return $proof;
    }

    /** Bounded first slice: all funds of a cancelled individual enrollment
     * are held by this case. Prospective protected money and remaining hold
     * must exhaust the reconciled ledger. No foreign holds, free remainder,
     * inferred ownership, or partial ledger provenance accepted.
     */
    public static function assertProtectedRetention(array $snapshot,array $before,array $after,?array $directScope=null):void
    {
        self::requireValid($before!==[] && array_diff_key($after,$before)===[] && array_diff_key($before,$after)===[]);
        $total=0;$remaining=0;
        foreach ($before as $lot=>$n) {
            $target=$after[$lot]??0;
            self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                && is_int($n) && $n>0 && $n<=999999999999-$total
                && is_int($target) && $target>=0 && $target<=$n);
            $total+=$n;$remaining+=$target;
        }
        $release=$total-$remaining;
        $gross=$snapshot['eligible_lots']??null;
        self::requireValid($release>0 && is_array($gross)
            && ($snapshot['ledger_cents']??null)===$total
            && ($snapshot['web_cents']??null)===$total
            && ($snapshot['protected_cents']??null)===$release
            && ($snapshot['receipts_verified']??null)===true && (($snapshot['owner_verified']??null)===true
                ||($directScope!==null&&Fac044OriginalTpvReturn::matches($snapshot,$directScope))));
        ksort($gross,SORT_STRING);ksort($before,SORT_STRING);
        self::requireValid($gross===$before);
        // Existing shared availability policy evaluates the proposed final
        // hold, not the temporarily overlapping pre-release hold/protection.
        $remainingLots=array_filter($after,static fn(int $n):bool=>$n>0);
        $view=self::availabilityForLots($snapshot,$remainingLots,$directScope);
        self::requireValid($view['status']==='CALCULATED' && $view['reserved_cents']===$remaining
            && $view['protected_cents']===$release && $view['available_cents']===0);
    }

    /** Exact scope of the original decision, for independent proof readers. */
    public static function retentionScope(string $id,int $version,string $actor,string $action,string $reason,
        int $enrollment,array $before,array $after):array
    {
        self::requireValid(preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$id)===1
            && $version>0 && trim($actor)!=='' && $enrollment>0 && in_array($action,['retain','split'],true)
            && self::hasAgreementReference($reason));
        $agreement=explode(' · Justificació: ',$reason,2);
        $reference=trim(substr($agreement[0],strlen('Acord acreditat: ')));
        self::requireValid(strlen($reference)<=160);
        ksort($before,SORT_STRING);ksort($after,SORT_STRING);
        $scope=['case_id'=>$id,'version'=>$version,'actor_id'=>$actor,'action'=>$action,
            'enrollment_id'=>$enrollment,'agreement_ref'=>$reference,'reason_hash'=>hash('sha256',$reason),
            'before'=>$before,'after'=>$after];
        return $scope+['scope_hash'=>hash('sha256',json_encode($scope,JSON_THROW_ON_ERROR))];
    }

    /** Evidence anchor, not an independent approval record. Seal only after
     * the private guard has successfully verified the original protection.
     */
    public static function sealRetentionAllocation(array $scope,array $allocation):array
    {
        $before=$scope['before'];$after=$scope['after'];
        if ($scope['action']==='split') {
            self::splitReplaySelection($allocation);
            self::requireValid(($allocation['schema']??null)==='FAC044_SPLIT_V1');
            $allocation['schema']='FAC044_SPLIT_V2';
        } else {
            self::requireValid($scope['action']==='retain' && $allocation===[]
                && array_sum($after)===0);
            $allocation=['schema'=>'FAC044_RETAIN_V1','requested_cents'=>array_sum($before),
                'lots'=>[]];
            foreach ($before as $lot=>$n) {
                $allocation['lots'][]=['enrollment_id'=>$scope['enrollment_id'],'lot_uuid'=>$lot,
                    'before_cents'=>$n,'authorized_cents'=>0,'retained_cents'=>$n];
            }
        }
        $allocation['retention_scope_hash']=$scope['scope_hash'];
        // Verify the exact allocation also matches the independently
        // checked scope, not merely the total being released.
        $reconstructed=self::retentionEventMaps($allocation,$scope['action']);
        self::requireValid($reconstructed['before']===$before && $reconstructed['after']===$after
            && $reconstructed['enrollment_id']===$scope['enrollment_id']);
        return $allocation;
    }

    private static function retentionEventMaps(array $allocation,string $action):array
    {
        self::requireValid(in_array($action,['retain','split'],true)
            && ($allocation['schema']??null)===($action==='split'?'FAC044_SPLIT_V2':'FAC044_RETAIN_V1')
            && is_string($allocation['retention_scope_hash']??null)
            && preg_match('/^[a-f0-9]{64}$/D',$allocation['retention_scope_hash'])===1
            && is_array($allocation['lots']??null) && array_is_list($allocation['lots'])
            && count($allocation['lots'])>0 && count($allocation['lots'])<=100
            && is_int($allocation['requested_cents']??null));
        if ($action==='split') self::splitReplaySelection($allocation);
        else self::requireValid(count($allocation)===(isset($allocation['native_free_retention'])?5:4));
        $before=[];$after=[];$sum=0;$enrollment=null;$prev='';
        foreach ($allocation['lots'] as $row) {
            self::requireValid(is_array($row) && count($row)===5);
            $lot=$row['lot_uuid']??null;$id=$row['enrollment_id']??null;
            $n=$row['before_cents']??null;$target=$row['authorized_cents']??null;
            self::requireValid(is_int($id) && $id>0 && ($enrollment===null||$enrollment===$id)
                && is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                && strcmp($prev,$lot)<0 && is_int($n) && ($action==='split'?$n>=0:$n>0) && $n<=999999999999-$sum
                && is_int($target) && $target>=0 && $target<=$n
                && ($row['retained_cents']??null)===$n-$target
                && ($action!=='retain'||$target===0));
            $enrollment=$id;$prev=$lot;$sum+=$n;
            if ($n>0) {$before[$lot]=$n;$after[$lot]=$target;}
        }
        self::requireValid($sum===$allocation['requested_cents'] && array_sum($after)<$sum);
        return ['enrollment_id'=>$enrollment,'before'=>$before,'after'=>$after];
    }

    /** Decode a committed event's original protection scope. Historical V1
     * splits and empty retain allocations lack this anchor and remain REVIEW
     * for the new reader; their exact action replays remain supported.
     * Never treat the returned scope as current consent or protection.
     */
    public static function decodeRetentionEvent(string $caseId,array $event):array
    {
        $version=self::persistedCents($event['version']??null);
        $action=$event['action_name']??null;$actor=$event['actor_id']??null;$reason=$event['reason']??null;
        self::requireValid($version>=2 && $version<=4294967295 && is_string($action)
            && is_string($actor) && is_string($reason) && is_string($event['allocation_json']??null));
        $allocation=json_decode($event['allocation_json'],true,16,JSON_THROW_ON_ERROR);
        self::requireValid(is_array($allocation));
        $maps=self::retentionEventMaps($allocation,$action);
        if ($action==='split') {
            // transition stores a deterministic suffix, but the original
            // approval is bound to the exact reason before that suffix.
            $suffix=' · Retorn: '.RefundRegistrationSourceResolver::amount($allocation['authorized_cents']).' EUR'
                .' · Conservat: '.RefundRegistrationSourceResolver::amount($allocation['retained_cents']).' EUR';
            self::requireValid(str_ends_with($reason,$suffix));
            $reason=substr($reason,0,-strlen($suffix));
        }
        $scope=self::retentionScope($caseId,$version-1,$actor,$action,$reason,
            $maps['enrollment_id'],$maps['before'],$maps['after']);
        self::requireValid(hash_equals($scope['scope_hash'],$allocation['retention_scope_hash']));
        $free=$allocation['native_free_retention']??null;
        if($free!==null) Fac044NativeDisposition::assertFreeSeal($scope,$free);
        return $scope+['event_version'=>$version,'retained_cents'=>array_sum($maps['before'])-array_sum($maps['after'])]
            +($free===null?[]:['native_free_retention'=>$free]);
    }

    /** Private read for a future independent protection provider. The
     * original event is re-read under FLOW in the owning DEV transaction.
     * This is only an immutable anchor; caller must independently verify
     * ongoing validity, revocation, ownership and current obligation.
     */
    public function readCommittedRetentionScope(PDO $web,string $caseId,int $eventVersion,int $enrollment):array
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development' && $eventVersion>=2 && $enrollment>0);
        CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        try {
            // Caller owns the same physical CURS/WEB/SIF order as the funds reader.
            $ids=$this->lockEnrollments($caseId);
            self::requireValid($ids===[$enrollment]);
            $row=$this->query('SELECT version,display_json,requested_cents,authorized_cents,confirmed_cents,state,reserved_cents FROM pending_refund_case WHERE case_id=? FOR UPDATE',
                [$caseId])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($row!==false && self::persistedCents($row['version'])>=$eventVersion);
            $display=json_decode($row['display_json'],true,16,JSON_THROW_ON_ERROR);
            self::requireValid(in_array($display['origin']??null,['Baixa','Anul·lació de curs'],true));
            $events=$this->query("SELECT version,actor_id,action_name,reason,allocation_json FROM pending_refund_event
                WHERE case_id=? AND action_name IN ('retain','split') ORDER BY version LIMIT 2 FOR UPDATE NOWAIT",
                [$caseId])->fetchAll(PDO::FETCH_ASSOC);
            self::requireValid(count($events)===1 && self::persistedCents($events[0]['version'])===$eventVersion);
            $scope=self::decodeRetentionEvent($caseId,$events[0]);
            self::requireValid($scope['enrollment_id']===$enrollment);
            $transferred=$display['transferred_cents']??0;
            if ($transferred!==0) {
                $transfer=$this->reservedTransferProof($caseId,(int)$row['version'],true);
                self::requireValid(PendingRefundReservedTransferProof::verify($this->db,$transfer)==='ACKNOWLEDGED'
                    && $this->query('SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=? FOR UPDATE',
                        [$caseId,$transfer['case_version']+2])->fetchColumn()==='transfer_confirmed');
                self::assertTransferredRetention($row,$display,$scope,$transfer);
            } else {
                $confirmed=self::persistedCents($row['confirmed_cents']);
                $residual=$scope['action']==='retain' && $confirmed>0;
                if ($residual) {
                    self::requireValid($row['state']==='COMPLETED' && self::persistedCents($row['reserved_cents'])===0
                        && self::persistedCents($row['authorized_cents'])===$confirmed);
                }
                self::requireValid($scope['enrollment_id']===$enrollment
                    && array_sum($scope['before'])===self::persistedCents($row['requested_cents'])-($residual?$confirmed:0)
                    && array_sum($scope['after'])===self::persistedCents($row['authorized_cents'])-($residual?$confirmed:0));
            }
            $confirmed=self::persistedCents($row['confirmed_cents']);
            if ($scope['action']==='retain' && $confirmed>0)
                self::requireValid($this->caseProjection($caseId,(int)$row['version'],$confirmed,true)[0]==='ACKNOWLEDGED');
            return $scope;
        } finally {
            CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        }
    }

    /** This is the original case total, not a second balance. A sealed
     * retention after a transfer may protect only the actual remaining lots.
     * Caller independently verifies original transfer ACK and retention event. */
    public static function assertTransferredRetention(array $row,array $display,array $scope,array $transfer):void
    {
        $prior=$display['transferred_cents']??null;
        $requested=self::persistedCents($row['requested_cents']);
        $authorized=self::persistedCents($row['authorized_cents']);
        $confirmed=self::persistedCents($row['confirmed_cents']);
        $reserved=self::persistedCents($row['reserved_cents']);
        $after=$transfer['reservation']['after']??null;
        self::requireValid(is_int($prior) && $prior>0 && is_array($after) && $after!==[]
            && $prior===($transfer['reservation']['prior_transferred_cents']??0)+$transfer['transferred_cents']
            && ($display['destination_enrollment_id']??null)===$transfer['destination']
            && $scope['enrollment_id']===$transfer['origin'] && $scope['case_id']===$transfer['case_id']
            && $scope['event_version']>$transfer['case_version']+2
            && ($display['origin']??null)==='Baixa' && $confirmed<=$authorized
            && $requested===$prior+array_sum($after));
        foreach ($scope['before'] as $lot=>$n) self::requireValid(isset($after[$lot]) && $n<=$after[$lot]);
        $retained=$scope['retained_cents'];
        self::requireValid($retained>0 && $retained===array_sum($scope['before'])-array_sum($scope['after'])
            && $requested===$prior+$confirmed+$reserved+$retained);
        if ($scope['action']==='retain') {
            self::requireValid(($display['resolution']??null)==='RETAINED' && $reserved===0 && $authorized===$confirmed && array_sum($scope['after'])===0
                && array_sum($scope['before'])===$requested-$prior-$confirmed
                && ($row['state']??null)===($confirmed>0?'COMPLETED':'CANCELLED'));
        } else {
            self::requireValid($scope['action']==='split' && ($display['resolution']??null)==='PARTIAL_REFUND_AUTHORIZED'
                && array_sum($scope['before'])===$requested-$prior
                && array_sum($scope['after'])===$authorized && $authorized===$confirmed+$reserved
                && in_array($row['state']??null,['AUTHORIZED','IN_PROGRESS','PARTIAL','REVIEW','COMPLETED'],true));
        }
    }

    private function transitionInternal(string $actor,string $name,string $id,int $version,string $action,
        string $reason,array $selected,?\Closure $retentionGuard,mixed $changeDiscount=null,bool $requireSealedReplay=false):void
    {
        $this->transactionRequired();
        $reason = trim($reason);
        self::requireValid(isset(self::EVENTS[$action]) && $version>0 && trim($name)!==''
            && mb_strlen($reason)<=1000 && (in_array($action,['start','change_pending'],true)||$reason!==''));
        self::requireValid($action==='change_pending'||$changeDiscount===null);
        $changeAllocation=$action==='change_pending'?self::pendingChangeAllocation($changeDiscount):null;
        $decision=in_array($action,['retain','authorize','authorize_partial','split','change_pending','cancel_return'],true);
        $changesState=in_array($action,['start','incident','resolve'],true)||$decision;
        $lockedIds=($decision||$action==='resolve')?$this->lockEnrollments($id):[];
        // Starting or reporting an incident changes the state expected by
        // UC006 before its ACK. Only native BAIXA cases acquire this extra
        // FLOW lock; keep the existing incident path of other FAC044 owners.
        if (in_array($action,['start','incident'],true)) {
            $scope=$this->query('SELECT DISTINCT c.origin_key,l.enrollment_id FROM pending_refund_case c
                JOIN pending_refund_lot l ON l.case_id=c.case_id JOIN pending_refund_access a ON a.case_id=c.case_id
                WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1',[$id,$actor])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($scope as $origin) {
                if (hash_equals(hash('sha256','BAIXA:'.$origin['enrollment_id'].':'.$id,true),$origin['origin_key'])) {
                    $lockedIds=$this->lockEnrollments($id);
                    break;
                }
            }
        }
        $r = $this->query('SELECT c.*,a.can_manage,a.can_decide FROM pending_refund_case c
            JOIN pending_refund_access a ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=? FOR UPDATE',
            [$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid(in_array($action,['split','authorize_partial'],true) || $selected===[]);
        if ($action==='authorize_partial') {
            self::requireValid(array_is_list($selected) && count($selected)<=100);
            foreach ($selected as $v) self::requireValid(is_int($v) && $v>=0 && $v<=999999999999);
        }
        $agreementReason=$reason;
        self::requireValid($r && (int)$r[$decision?'can_decide':'can_manage']===1);
        if ($action==='split') {
            $stored=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
            $alreadyTransferred=$stored['transferred_cents']??0;
            self::requireValid(is_int($alreadyTransferred) && $alreadyTransferred>=0 && $alreadyTransferred<(int)$r['requested_cents']);
            self::requireValid(array_is_list($selected) && count($selected)<=100 && mb_strlen($reason)<=850);
            foreach ($selected as $v) self::requireValid(is_int($v) && $v>=0 && $v<=999999999999);
            $reason.=' · Retorn: '.RefundRegistrationSourceResolver::amount(array_sum($selected)).' EUR'
                .' · Conservat: '.RefundRegistrationSourceResolver::amount(max(0,(int)$r['requested_cents']-$alreadyTransferred-array_sum($selected))).' EUR';
        }
        if ($action==='cancel_return') self::requireValid((int)$r['can_manage']===1);
        if ((int)$r['version']!==$version) {
            $prior = $this->query('SELECT version,actor_id,action_name,reason,allocation_json FROM pending_refund_event WHERE case_id=? AND version=?',
                [$id,$version+1])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($prior && $prior['actor_id']===$actor && $prior['action_name']===$action && $prior['reason']===$reason
                && ($action!=='authorize_partial' || Policy::partialAuthorizationSelection(json_decode($prior['allocation_json'],true,16,JSON_THROW_ON_ERROR))===$selected)
                && ($action!=='split' || self::splitReplaySelection(json_decode($prior['allocation_json'],true,16,JSON_THROW_ON_ERROR))===$selected)
                && ($action!=='change_pending' || (is_string($prior['allocation_json'])
                    && self::pendingChangeDiscount(json_decode($prior['allocation_json'],true,8,JSON_THROW_ON_ERROR))===$changeDiscount)));
            if ($requireSealedReplay) {
                // A new protected runtime action must not report a legacy,
                // unsealed disposition as a verified protected replay.
                self::requireValid(in_array($action,['retain','split'],true) && is_string($prior['allocation_json']));
                self::decodeRetentionEvent($id,$prior);
            } elseif (in_array($action,['retain','split'],true) && is_string($prior['allocation_json'])) {
                $allocation=json_decode($prior['allocation_json'],true,16,JSON_THROW_ON_ERROR);
                if (in_array($allocation['schema']??null,['FAC044_RETAIN_V1','FAC044_SPLIT_V2'],true)) {
                    self::decodeRetentionEvent($id,$prior);
                }
            }
            return;
        }
        if ($changesState) EnrollmentCancellationReservation::assertAcademicReady($this->db,$r,$lockedIds);
        $display=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
        self::requireValid(($display['unallocated_receipt']??false)!==true && ($display['usoc_entity_account']??false)!==true && ($display['uc004_entity_account']??false)!==true);
        if(isset($display['original_tpv_scope'])) {
            $native=Fac044NativeDisposition::receiptScope($display['original_tpv_scope'],$lockedIds[0]??0)&&count($lockedIds)===1;
            if(in_array($action,['retain','split'],true)) self::requireValid($native&&$retentionGuard!==null);
            if($action==='change_pending') self::requireValid($native);
        }
        $courseCancellation=($display['origin']??null)==='Anul·lació de curs';
        $changePending=($display['resolution']??null)==='CHANGE_PENDING';
        if ($action==='change_pending') {
            self::requireValid($courseCancellation && $r['state']==='DECISION_REQUIRED');
            $display['change_discount_percent']=$changeDiscount;
        }
        // The authorized operator may update the agreed OPTION under the same
        // FLOW/version checks. Still no competing disposition, reopening,
        // reservation release or course execution from FAC044.
        if ($changePending) self::requireValid(in_array($action,['note','change_pending'],true));
        if (($courseCancellation || ($display['origin']??null)==='Baixa') && in_array($action,['retain','split'],true)) {
            self::requireValid(self::hasAgreementReference($agreementReason));
        }
        if (($courseCancellation || ($display['origin']??null)==='Baixa') && $decision) {
            $display['resolution']=match($action) {
                'change_pending'=>'CHANGE_PENDING','retain'=>'RETAINED','split'=>'PARTIAL_REFUND_AUTHORIZED',
                'authorize'=>'REFUND_AUTHORIZED','authorize_partial'=>'PARTIAL_REFUND_AUTHORIZED',default=>'DECISION_PENDING',
            };
        }
        if ($action==='cancel_return') {
            self::requireValid(!in_array($display['resolution']??null,['TRANSFER_PROJECTION_PENDING','TRANSFERRED','RETAINED'],true));
            $display['resolution']='DECISION_PENDING';
        }
        $confirmed = (int)$r['confirmed_cents'];
        $reserved = (int)$r['reserved_cents'];
        $amount = (int)$r['requested_cents'];
        $transferred=$display['transferred_cents']??0;
        if ($decision && $transferred!==0) {
            self::requireValid(is_int($transferred) && $transferred>0 && $transferred<$amount
                && in_array($action,['authorize','authorize_partial','cancel_return','retain','split'],true));
            $proof=$this->reservedTransferProof($id,$version,true);
            self::requireValid(isset($proof['reservation']) && $proof['reservation']['prior_transferred_cents']+$proof['transferred_cents']===$transferred
                && PendingRefundReservedTransferProof::verify($this->db,$proof)==='ACKNOWLEDGED'
                && $this->query('SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=? FOR UPDATE',[$id,$proof['case_version']+2])->fetchColumn()==='transfer_confirmed');
            if (in_array($action,['retain','split'],true)) {
                self::requireValid($retentionGuard!==null && $r['state']==='DECISION_REQUIRED');
                $display['resolution']=$action==='retain'?'RETAINED':'PARTIAL_REFUND_AUTHORIZED';
            }
        }
        $authorized = (int)$r['authorized_cents'];
        Policy::project($r['state'],$amount,$authorized,$confirmed,$reserved);
        $residualRetention=$action==='retain' && $confirmed>0 && $r['state']==='DECISION_REQUIRED'
            && $retentionGuard!==null && ($courseCancellation || ($display['origin']??null)==='Baixa');
        $residualChange=$action==='change_pending' && $confirmed>0 && $r['state']==='DECISION_REQUIRED' && $courseCancellation;
        $state = $residualRetention?'COMPLETED':($residualChange?'DECISION_REQUIRED':self::next($r['state'],$action,$confirmed));
        if ($action==='resolve') {
            $last = $this->query('SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=?',[$id,$version])->fetchColumn();
            self::requireValid($last==='incident');
            if ($reserved>$authorized-$confirmed) {
                // A legacy REVIEW may contain a hold with no exact approved
                // allocation. Do not turn that hold into a payable case.
                $held=[];
                foreach ($this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
                    WHERE case_id=? ORDER BY lot_uuid FOR UPDATE',[$id]) as $lot) {
                    $held[(int)$lot['enrollment_id']][$lot['lot_uuid']]=(int)$lot['reserved_cents'];
                }
                self::authorizedCaps($this->db,$r,$held);
            }
        }
        $expectedLots=null;
        $eventAllocation=$changeAllocation??$selected;
        if ($decision) {
            // Share the projector's durable fence (including UC028's
            // committed-before-settlement gap). Never bypass it by releasing
            // the reserve first. Notes, incidents, and exact action replays
            // do not dispose of money and remain available for reconciliation.
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->db,$lockedIds);
            $locked=$this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
                WHERE case_id=? ORDER BY lot_uuid FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
            $caps=array_map('intval',array_column($locked,'reserved_cents'));
            self::requireValid($locked!==[] && $reserved===$amount-$confirmed-$transferred && array_sum($caps)===$reserved);
            if ($confirmed>0) {
                // A subsequent decision is legal only after the previous
                // tranche was fully settled and its projection acknowledged.
                self::requireValid($this->caseProjection($id,$version,$confirmed,true)[0]==='ACKNOWLEDGED');
                $held=[];
                foreach ($locked as $i=>$lot) $held[(int)$lot['enrollment_id']][$lot['lot_uuid']]=$caps[$i];
                self::authorizedCaps($this->db,$r,$held);
            }
            $target=$caps;
            if ($action==='cancel_return') {
                // No money or fiscal movement: revoke only the unpaid authorization.
                // Do not cancel a committed UC028 return awaiting reconciliation.
                self::requireValid($authorized>$confirmed && $this->unlinkedRegistrationCandidates($id,$actor)===[]);
                $held=[];
                foreach ($locked as $i=>$lot) $held[(int)$lot['enrollment_id']][$lot['lot_uuid']]=$caps[$i];
                self::authorizedCaps($this->db,$r,$held);
                $authorized=$confirmed;
            } elseif ($action==='split') {
                $plan=self::splitPlan($caps,$selected);
                $target=$selected;
                $authorized=$reserved=$plan['authorized'];
            } elseif ($action==='authorize_partial') {
                $normalized=[];
                foreach ($locked as $i=>$lot) $normalized[]=['enrollment_id'=>(int)$lot['enrollment_id'],
                    'lot_uuid'=>$lot['lot_uuid'],'reserved_cents'=>$caps[$i]];
                $eventAllocation=Policy::partialAuthorization($normalized,$selected);
                $authorized+=$eventAllocation['authorized_cents'];
                // Keep EVERY original lot held. No retention proof or release
                // is required, because no available funds change.
            } elseif ($action==='retain') {
                $target=array_fill(0,count($caps),0);
                $reserved=0;
            }
            // Seal the pre-release and post-release lots in the existing
            // immutable event, before reducing any reservation. No new ledger.
            if ($action==='split' && ($courseCancellation || ($display['origin']??null)==='Baixa')) {
                $eventAllocation=self::splitDecisionEvidence($locked,$selected,$amount-$transferred);
            }
            if (in_array($action,['retain','split'],true)) {
                // All new dispositions releasing money require real protection.
                // Multi-enrollment/other origins remain REVIEW until their
                // specific protection contract is available.
                self::requireValid($retentionGuard!==null && count($lockedIds)===1
                    && ($courseCancellation || ($display['origin']??null)==='Baixa'));
                $before=[];$after=[];
                $enrollment=(int)$lockedIds[0];
                foreach ($locked as $i=>$lot) {
                    self::requireValid((int)$lot['enrollment_id']===$enrollment && !isset($before[$lot['lot_uuid']]));
                    // An earlier settled lot may now be exhausted. Keep its
                    // immutable row, but do not claim a new protection of zero.
                    if (($residualRetention || $transferred>0) && $caps[$i]===0) continue;
                    $before[$lot['lot_uuid']]=$caps[$i];$after[$lot['lot_uuid']]=$target[$i];
                }
                ksort($before,SORT_STRING);ksort($after,SORT_STRING);
                $scope=self::retentionScope($id,$version,$actor,$action,$agreementReason,$enrollment,$before,$after);
                $free=$retentionGuard($scope,$before,$after);
                $this->transactionRequired();
                $eventAllocation=self::sealRetentionAllocation($scope,$eventAllocation);
                if($free!==null){
                    Fac044NativeDisposition::assertFreeSeal($scope,$free);
                    self::requireValid(!isset($display['native_free_retention']));
                    $eventAllocation['native_free_retention']=$free;
                    $display['native_free_retention']=$free;
                }
            }
            $expectedLots=[];
            foreach ($locked as $i=>$lot) {
                $enrollment=(int)$lot['enrollment_id'];
                if ($action!=='cancel_return') $this->reduceOwnLot($id,$enrollment,$lot['lot_uuid'],$caps[$i],$target[$i]);
                $expectedLots[]=[$enrollment,$lot['lot_uuid'],$target[$i]];
            }
        }
        if ($action==='authorize') $authorized+=$reserved;
        Policy::project($state,$amount,$authorized,$confirmed,$reserved);
        $changed=$this->query('UPDATE pending_refund_case SET state=?,authorized_cents=?,reserved_cents=?,display_json=?,version=version+1
            WHERE case_id=? AND version=? AND state=? AND authorized_cents=? AND confirmed_cents=? AND reserved_cents=?',
            [$state,$authorized,$reserved,json_encode($display,JSON_THROW_ON_ERROR),$id,$version,
                $r['state'],$r['authorized_cents'],$r['confirmed_cents'],$r['reserved_cents']]);
        self::requireValid($changed->rowCount()===1);
        $this->event($id,$version+1,$actor,$name,$action,$reason,$eventAllocation);
        if ($expectedLots!==null) {
            $actual=[];
            foreach ($this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
                WHERE case_id=? ORDER BY lot_uuid FOR UPDATE',[$id]) as $lot) {
                $actual[]=[(int)$lot['enrollment_id'],$lot['lot_uuid'],(int)$lot['reserved_cents']];
            }
            self::requireValid($actual===$expectedLots);
            $after=$this->query('SELECT state,requested_cents,authorized_cents,confirmed_cents,reserved_cents,version
                FROM pending_refund_case WHERE case_id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($after && $after['state']===$state && (int)$after['requested_cents']===$amount
                && (int)$after['authorized_cents']===$authorized && (int)$after['confirmed_cents']===$confirmed
                && (int)$after['reserved_cents']===$reserved && (int)$after['version']===$version+1);
            if (in_array($action,['authorize','authorize_partial','cancel_return'],true)) {
                $held=[];
                foreach ($actual as [$enrollment,$uuid,$n]) $held[$enrollment][$uuid]=$n;
                self::authorizedCaps($this->db,$after+['case_id'=>$id],$held);
            }
            $this->transactionRequired();
        }
    }

    /** Shared UC028/FAC044 consumer of the immutable authorization event.
     * Caller holds FLOW, case and own lot locks. Other funds consumers still
     * see the FULL held lots through reservations(), not these payment caps.
     */
    public static function authorizedCaps(PDO $db,array $case,array $held):array
    {
        if (!$db->inTransaction()) throw new \LogicException('Locked authorization required');
        $pending=self::persistedCents($case['authorized_cents'])-self::persistedCents($case['confirmed_cents']);
        $q=$db->prepare("SELECT action_name,allocation_json FROM pending_refund_event
            WHERE case_id=? AND version<=? AND action_name IN ('authorize_partial','authorize','split','authorized','cancel_return')
            ORDER BY version DESC LIMIT 1 FOR UPDATE");
        $q->execute([$case['case_id'],$case['version']]);
        $event=$q->fetch(PDO::FETCH_ASSOC);
        $proof=null;
        if ($event && $event['action_name']==='cancel_return') {
            // The immutable cancellation supersedes the older authorization.
            // All held lots are still reserved, but none may be refunded.
            self::requireValid($pending===0 && ($case['state']??null)==='DECISION_REQUIRED');
            $caps=[];$sum=0;
            foreach ($held as $enrollment=>$lots) foreach ($lots as $uuid=>$n) {
                self::requireValid(is_int($n) && $n>=0);
                $caps[$enrollment][$uuid]=0;$sum+=$n;
            }
            self::requireValid($sum===self::persistedCents($case['reserved_cents']));
            return $caps;
        }
        if ($event && $event['action_name']==='authorize_partial') {
            $proof=json_decode($event['allocation_json'],true,16,JSON_THROW_ON_ERROR);
            Policy::partialAuthorizationSelection($proof);
        }
        return Policy::authorizedLotCaps($held,self::persistedCents($case['reserved_cents']),$pending,$proof);
    }

    /** Validate FAC044's local version history and the shape of the UC028 handoff.
     * UC028 has already verified the recorded movements and immutable selection.
     * Only non-economic events may occur between authorization proof and settlement.
     */
    public static function settlementSelection(array $handoff,int $currentVersion,array $events): array
    {
        $frozen=$handoff['reservation_version']??null;
        self::requireValid(is_int($frozen) && $frozen>0 && $currentVersion>=$frozen
            && count($events)===$currentVersion-$frozen);
        $version=$frozen;
        foreach ($events as $event) {
            self::requireValid((string)($event['version']??'')===(string)++$version
                && in_array($event['action_name']??null,['start','note','incident','resolve'],true));
        }
        $plan=$handoff['plan']??[];
        $used=$handoff['reserved_selection']??null;
        self::requireValid(is_array($used) && $used!==[] && is_array($plan['enrollments']??null));
        $totals=[];
        foreach ($plan['enrollments'] as $entry) {
            $id=$entry['enrollment_id']??null;
            $n=$entry['refund_cents']??null;
            self::requireValid(is_int($id) && $id>0 && is_int($n) && $n>0 && !isset($totals[$id]));
            $totals[$id]=$n;
        }
        self::requireValid(array_diff_key($totals,$used)===[] && array_diff_key($used,$totals)===[]);
        foreach ($used as $id=>$lots) {
            self::requireValid(is_array($lots) && $lots!==[]);
            foreach ($lots as $lot=>$cents) {
                self::requireValid(is_string($lot) && $lot!=='' && is_int($cents) && $cents>0);
            }
            self::requireValid(array_sum($lots)===$totals[$id]);
        }
        self::requireValid(array_sum($totals)===($plan['refund_cents']??null));
        return $used;
    }

    /** Discover the UC028 commit/settlement gap under the existing FLOW and
     * live FAC044 grant. A foreign settlement is a conflict, not an absence.
     * DISTINCT collapses repeated audit snapshots, not distinct registrations.
     * No inference of funds or authority from the discovery result.
     */
    public function unlinkedRegistrationCandidates(string $id,string $actor):array
    {
        $this->transactionRequired();
        self::requireValid(preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$id)===1
            && trim($actor)!=='');
        $this->lockEnrollments($id);
        $grant=$this->query('SELECT c.case_id FROM pending_refund_case c
            JOIN pending_refund_access a ON c.case_id=a.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetchColumn();
        self::requireValid($grant===$id);
        // Current read: do not rely on an earlier REPEATABLE READ snapshot.
        // Lock contention must abort the owning transaction, not permit retry.
        $candidates=$this->query("SELECT DISTINCT a.RESOURCE_ID FROM sif_audit_event a
            WHERE a.RESOURCE_TYPE='REFUND_REGISTRATION_CASE'
            AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.case.state'))='COMPLETED'
            AND (JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.case.input.decision_ref'))=?
                OR JSON_EXTRACT(a.CHANGESET_JSON,?) IS NOT NULL)
            AND NOT EXISTS (SELECT 1 FROM pending_refund_settlement s
                WHERE s.registration_id=a.RESOURCE_ID AND s.case_id=?)
            LIMIT 2 FOR UPDATE NOWAIT",['FAC044:'.$id,RefundRegistrationReservationScope::membershipPath($id),$id])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($candidates as $candidate) {
            self::requireValid(is_string($candidate) && preg_match('/^[a-f0-9]{64}$/D',$candidate)===1);
        }
        $this->transactionRequired();
        return $candidates;
    }

    /** Recover exactly one already committed, unlinked UC028 return from
     * the live case/version. No registration ID or amount from the browser.
     * The owner supplies a continuous lease on the original baseline before
     * the canonical settlement/PREPARE; no UC028 registration is executed. */
    public function reconcileCurrentUnlinkedRegistration(string $id,int $version,array $identity,
        string $name,array $config,\Closure $beforeSettlement):?string
    {
        $this->transactionRequired();
        $actor=$identity['actor_id']??null;
        self::requireValid(is_string($actor) && trim($actor)!=='' && trim($name)!==''
            && $version>0 && $version<=4294967295);
        $hint=$this->query("SELECT DISTINCT a.RESOURCE_ID FROM sif_audit_event a
            WHERE a.RESOURCE_TYPE='REFUND_REGISTRATION_CASE'
            AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.case.state'))='COMPLETED'
            AND (JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.case.input.decision_ref'))=?
                OR JSON_EXTRACT(a.CHANGESET_JSON,?) IS NOT NULL)
            AND NOT EXISTS (SELECT 1 FROM pending_refund_settlement s WHERE s.registration_id=a.RESOURCE_ID AND s.case_id=?)
            LIMIT 2",['FAC044:'.$id,RefundRegistrationReservationScope::membershipPath($id),$id])->fetchAll(PDO::FETCH_COLUMN);
        $candidate=self::uniqueUnlinkedRegistration($hint);
        if($candidate!==null){
            $stored=(new RefundRegistrationJournal())->load($this->db,$candidate,false);
            if(isset($stored['reservation_proof']['cases'])){
                $proofs=RefundRegistrationReservationScope::proofs($stored);
                self::requireValid(isset($proofs[$id]));
                RefundRegistrationReservationScope::lockFlows($this->db,array_keys($proofs),$actor);
            }
        }
        $candidates=$this->unlinkedRegistrationCandidates($id,$actor);
        self::requireValid($hint===$candidates);
        $row=$this->query('SELECT c.version,c.state FROM pending_refund_case c
            JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid(is_array($row) && (int)$row['version']===$version
            && in_array($row['state'],['AUTHORIZED','IN_PROGRESS','PARTIAL'],true));
        $registration=self::uniqueUnlinkedRegistration($candidates);
        if ($registration===null) return null;
        $baseline=$this->unlinkedSettlementBaseline($id,$registration,$config);
        self::requireValid($beforeSettlement($baseline)===true);
        $this->transactionRequired();
        return $this->reconcileUnlinkedRegistration($id,$registration,$identity,$name,$config);
    }

    /** DISTINCT removes repeated snapshots, never competing registrations. */
    public static function uniqueUnlinkedRegistration(array $candidates):?string
    {
        self::requireValid(array_is_list($candidates) && count($candidates)<=1);
        if ($candidates===[]) return null;
        self::requireValid(is_string($candidates[0]) && preg_match('/^[a-f0-9]{64}$/D',$candidates[0])===1);
        return $candidates[0];
    }

    private function unlinkedSettlementBaseline(string $caseId,string $registration,array $config):array
    {
        $this->transactionRequired();
        // Settlement and PREPARE are an atomic commit. An orphaned projection
        // journal on an unlinked registration is an integrity incident, not
        // permission to reconstruct the missing settlement on top of it.
        $orphan=$this->query("SELECT 1 FROM sif_audit_event
            WHERE RESOURCE_TYPE='TRANSITIONAL_FUND_PROJECTION'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.refund_case_id'))=?
            LIMIT 1 FOR UPDATE NOWAIT",[$registration])->fetchColumn();
        self::requireValid($orphan===false);
        $workflow=new RefundRegistrationWorkflow($this->db,$config);
        $journal=(new RefundRegistrationJournal())->load($this->db,$registration);
        RefundRegistrationReservationScope::proof($journal,$caseId);
        return $workflow->verifiedUnlinkedTransitionalProjectionBaseline($registration);
    }

    /** Server-only recovery of a previously committed UC028 effect whose
     * FAC044 settlement was interrupted. Expected registration comes from
     * the original durable operation, never from a browser or new approval.
     * Caller owns COMMIT and must roll back on every exception. Only after
     * COMMIT may the original PREPARE be offered to shared recover/ACK.
     * If already linked, reconcile verifies the original PREPARE without
     * consuming any additional reserve. Recovery may safely reuse the same
     * registration identity after an uncertain settlement COMMIT.
     */
    public function reconcileUnlinkedRegistration(string $id,string $registration,array $identity,
        string $name,array $config):string
    {
        $this->transactionRequired();
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || ($config['refund_registration']['enabled']??null)!==true
            || ($config['refund_registration']['transitional_only']??null)!==true) {
            throw new \LogicException('Enabled transitional DEV reconciliation required');
        }
        $actor=$identity['actor_id']??null;
        self::requireValid(is_string($actor) && trim($actor)!=='' && trim($name)!==''
            && preg_match('/^[a-f0-9]{64}$/D',$registration)===1);
        // Existing UC028 proof, exact own-lot CAS, settlement, event/outbox
        // and shared PREPARE. No new REFUND, baseline or notification path.
        $operation=$this->reconcile($id,$registration,$actor,$name,$config,true,$identity);
        self::requireValid($operation!==null);
        $this->transactionRequired();
        return $operation;
    }

    /**
     * Private UC028 recovery hook. The registration ID comes from the trusted
     * workflow, never from an operator entering an amount or a receipt filename.
     * Does not call registerPayment, touch WEB or enqueue a second UC028 notice.
     */
    public function reconcile(string $id, string $registration, string $actor, string $name, array $config, bool $apply=true, array $identity=[],string $observation=''): ?string
    {
        $this->transactionRequired();
        $observation=self::returnObservation($observation);
        self::requireValid(trim($name)!=='' && preg_match('/^[0-9a-f]{64}$/D',$registration)===1);
        // Discover the complete immutable case union before FLOW locks.
        $journal=(new RefundRegistrationJournal())->load($this->db,$registration,false);
        if(!isset($journal['reservation_proof']['cases']))return $this->reconcileOne($id,$registration,$actor,$name,$config,$apply,$identity,false,$observation);
        $proofs=RefundRegistrationReservationScope::proofs($journal);
        self::requireValid(isset($proofs[$id]));
        if(count($proofs)>1)RefundRegistrationReservationScope::assertSchema($this->db);
        RefundRegistrationReservationScope::lockFlows($this->db,array_keys($proofs),$actor);
        $workflow=new RefundRegistrationWorkflow($this->db,$config);
        $rows=$this->query('SELECT s.case_id,s.uuid_payment,s.cents,s.version,e.action_name
            FROM pending_refund_settlement s JOIN pending_refund_event e ON e.case_id=s.case_id AND e.version=s.version
            WHERE s.registration_id=? ORDER BY s.case_id FOR UPDATE',[$registration])->fetchAll(PDO::FETCH_ASSOC);
        $payment=$journal['result']['uuid_payment'];
        RefundRegistrationReservationScope::assertReceiptIdentity($this->db,$registration,$payment);
        if($rows!==[]){
            RefundRegistrationReservationScope::assertSettlements($rows,$proofs,$payment);
            foreach(array_keys($proofs) as $peer){
                $grant=$this->query('SELECT c.case_id FROM pending_refund_case c JOIN pending_refund_access a ON c.case_id=a.case_id
                    WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$peer,$actor])->fetchColumn();
                self::requireValid($grant===$peer);
            }
            $settled=$workflow->verifiedSettledTransitionalProjectionPlan($registration);
            if(!$apply)return null;
            $original=$this->projectionForRegistration($registration,true);
            $manifest=$workflow->prepareSettledTransitionalProjection($registration,self::settlementAudit($identity,$config,$actor,$settled['uuid_payment']));
            self::requireValid(TransitionalEnrollmentPaymentProjection::normalizeStored($manifest)===$original['plan']);
            return self::preparedRefundOperation($manifest,$registration);
        }
        // Validate ALL reservations, consume ALL children, and publish one
        // PREPARE in this same caller-owned transaction.
        foreach(array_keys($proofs) as $peer)$this->reconcileOne($peer,$registration,$actor,$name,$config,false,$identity,true,$peer===$id?$observation:'');
        if(!$apply)return null;
        foreach(array_keys($proofs) as $peer)$this->reconcileOne($peer,$registration,$actor,$name,$config,true,$identity,true,$peer===$id?$observation:'');
        $manifest=$workflow->prepareSettledTransitionalProjection($registration,self::settlementAudit($identity,$config,$actor,$payment));
        $this->transactionRequired();
        return self::preparedRefundOperation($manifest,$registration);
    }

    private function reconcileOne(string $id,string $registration,string $actor,string $name,array $config,bool $apply,array $identity,bool $joint,string $observation=''):?string
    {
        $this->transactionRequired();
        $this->lockEnrollments($id);
        $r=$this->query('SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a ON c.case_id=a.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid((bool)$r);
        $workflow=new RefundRegistrationWorkflow($this->db,$config);
        // UC028 owns the immutable consumed-lot proof and the settled replay check.
        // Never reconstruct an authorization from the current residual reserve.
        if (!method_exists($workflow,'verifiedTransitionalSettlementHandoff')
            || !method_exists($workflow,'verifiedSettledTransitionalProjectionPlan')
            || !method_exists($workflow,'prepareSettledTransitionalProjection')
            || !method_exists($workflow,'usesTransitionalProjectionConnection')
            || $workflow->usesTransitionalProjectionConnection($this->db)!==true) {
            throw new \LogicException('UC028 settlement handoff unavailable');
        }
        $prior=$this->query('SELECT case_id FROM pending_refund_settlement WHERE registration_id=?'.($joint?' AND case_id=?':'').' FOR UPDATE',
            $joint?[$registration,$id]:[$registration])->fetchColumn();
        if ($prior!==false) {
            self::requireValid($prior===$id);
            $settled=$workflow->verifiedSettledTransitionalProjectionPlan($registration);
            self::requireValid(($settled['pending_case_id']??null)===$id);
            if ($apply) {
                $audit=self::settlementAudit($identity,$config,$actor,$settled['uuid_payment']);
                // A linked settlement and PREPARE were committed together.
                // Missing/ambiguous PREPARE is an integrity incident, not
                // permission to reconstruct the intent on an ordinary replay.
                $original=$this->projectionForRegistration($registration,true);
                $manifest=$workflow->prepareSettledTransitionalProjection($registration,$audit);
                $this->transactionRequired();
                self::requireValid(TransitionalEnrollmentPaymentProjection::normalizeStored($manifest)===$original['plan']);
                return self::preparedRefundOperation($original['plan'],$registration);
            }
            return null;
        }
        self::requireValid(in_array($r['state'],['AUTHORIZED','IN_PROGRESS','PARTIAL'],true));
        // The current UC028 gap can be recovered, but a different, earlier
        // FAC044 settlement must already have its own canonical WEB ACK.
        $this->assertPriorSettlementAcknowledged($id,$r);
        // All new settlements (normal confirmation, explicit receipt link,
        // and private recovery) use the same unique current UC028 gap check.
        // A linked replay above does not depend on other pending returns.
        self::requireValid($this->unlinkedRegistrationCandidates($id,$actor)===[$registration]);
        $handoff=$workflow->verifiedTransitionalSettlementHandoff($registration,$id);
        $plan=$handoff['plan'];
        $n=$plan['refund_cents'];
        self::requireValid($plan['case_id']===$registration && $plan['currency']==='EUR'
            && ($handoff['pending_case_id']??null)===$id
            && is_int($n) && $n>0 && $n<=(int)$r['authorized_cents']-(int)$r['confirmed_cents']);
        $frozen=$handoff['reservation_version']??null;
        self::requireValid(is_int($frozen) && $frozen>0 && $frozen<=(int)$r['version']);
        $events=$this->query('SELECT version,action_name FROM pending_refund_event
            WHERE case_id=? AND version>? AND version<=? ORDER BY version FOR UPDATE',
            [$id,$frozen,(int)$r['version']])->fetchAll(PDO::FETCH_ASSOC);
        $consumption=self::settlementSelection($handoff,(int)$r['version'],$events);
        $journal=(new RefundRegistrationJournal())->load($this->db,$registration);
        self::requireValid(($journal['state']??null)==='COMPLETED');
        RefundRegistrationReservationScope::proof($journal,$id);
        // Recover the original observation even if UC028 committed before FAC044.
        $prefix=self::verifiedReturnReason('').' · Observacions: ';
        $storedReason=$journal['input']['reason']??'';
        if(($journal['input']['decision_ref']??null)==='FAC044:'.$id&&is_string($storedReason)&&str_starts_with($storedReason,$prefix)){
            $storedObservation=self::returnObservation(substr($storedReason,strlen($prefix)));
            self::requireValid($observation===''||$observation===$storedObservation);
            $observation=$storedObservation;
        }
        $verified=(new RefundRegistrationEvidenceSource($config))->load($journal['input']['evidence_id']);
        self::requireValid(hash_equals($journal['evidence_hash'],(new RefundRegistrationJournal())->hash($verified)));
        $locked=$this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY enrollment_id,lot_uuid FOR UPDATE',[$id]);
        $available=[];
        $sum=0;
        foreach ($locked as $lot) {
            $available[(int)$lot['enrollment_id']][$lot['lot_uuid']]=(int)$lot['reserved_cents'];
            $sum+=(int)$lot['reserved_cents'];
        }
        self::requireValid($sum===(int)$r['reserved_cents']);
        $caps=self::authorizedCaps($this->db,$r,$available);
        $allocated=0;
        foreach ($consumption as $enrollment=>$parts) {
            foreach ($parts as $lot=>$cents) {
                self::requireValid(($caps[$enrollment][$lot]??0)>=$cents);
                $allocated+=$cents;
            }
        }
        self::requireValid($allocated===$n);
        $remaining=(int)$r['reserved_cents']-$n;
        $confirmed=(int)$r['confirmed_cents']+$n;
        $state=Policy::afterSettlement((int)$r['authorized_cents']-$confirmed,$remaining);
        Policy::project($state,(int)$r['requested_cents'],(int)$r['authorized_cents'],$confirmed,$remaining);
        if (!$apply) return null;
        $audit=self::settlementAudit($identity,$config,$actor,$plan['uuid_payment']);
        $expected=$available;
        foreach ($consumption as $enrollment=>$parts) {
            foreach ($parts as $lot=>$cents) {
                $before=$available[$enrollment][$lot];
                $this->reduceOwnLot($id,$enrollment,$lot,$before,$before-$cents);
                $expected[$enrollment][$lot]-=$cents;
            }
        }
        $version=(int)$r['version']+1;
        $changed=$this->query('UPDATE pending_refund_case SET state=?,confirmed_cents=?,reserved_cents=?,version=?
            WHERE case_id=? AND version=? AND reserved_cents=? AND confirmed_cents=?',
            [$state,$confirmed,$remaining,$version,$id,$r['version'],$r['reserved_cents'],$r['confirmed_cents']]);
        self::requireValid($changed->rowCount()===1);
        $this->event($id,$version,$actor,$name,$state==='COMPLETED'?'COMPLETED':'PARTIAL',RefundRegistrationSourceResolver::amount($n).' EUR · '
            .$verified['method'].' · '.substr($verified['settled_at'],0,10).' · Justificant verificat'.self::observationSuffix($observation));
        $this->query('INSERT INTO pending_refund_settlement(registration_id,uuid_payment,case_id,version,cents)
            VALUES(?,?,?,?,?)',[$registration,$plan['uuid_payment'],$id,$version,$n]);
        // Read back all own reservation rows; foreign reservations are never updated.
        $actual=[];
        foreach ($this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY enrollment_id,lot_uuid FOR UPDATE',[$id]) as $lot) {
            $actual[(int)$lot['enrollment_id']][$lot['lot_uuid']]=(int)$lot['reserved_cents'];
        }
        self::requireValid($actual===$expected);
        self::authorizedCaps($this->db,array_replace($r,['version'=>$version,'state'=>$state,
            'confirmed_cents'=>$confirmed,'reserved_cents'=>$remaining]),$actual);
        $after=$this->query('SELECT state,confirmed_cents,reserved_cents,version FROM pending_refund_case
            WHERE case_id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($after && $after['state']===$state && (int)$after['confirmed_cents']===$confirmed
            && (int)$after['reserved_cents']===$remaining && (int)$after['version']===$version);
        // UC028 verifies the exact settlement and delegates the durable PREPARE to #2182.
        // All of this joins the owning SIF transaction: the caller MUST roll back on error.
        // No WEB write, ACK, new REFUND or extra projection journal here.
        if($joint)return null;
        $manifest=$workflow->prepareSettledTransitionalProjection($registration,$audit);
        $this->transactionRequired();
        return self::preparedRefundOperation($manifest,$registration);
    }

    /** Internal handoff only. Reuse #2182's manifest normalization and identity;
     * never compute a new operation or infer one from a receipt. A PREPARE is
     * not an ACK. Caller must commit before offering this ID to recover().
     */
    public static function preparedRefundOperation(array $manifest,string $registration): string
    {
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($manifest);
        self::requireValid($plan['kind']==='REFUND' && $plan['refund_case_id']===$registration);
        return $plan['operation'];
    }

    /** Discover the original shared intent after the HTTP response or approval
     * has expired. The server supplies a case and its settlement event version,
     * not a new amount or operation ID. Read only; the journal is the source
     * of truth and recoverCommittedProjection rechecks everything before use.
     */
    public function committedProjectionForSettlement(string $caseId,int $version,array $identity,array $config): array
    {
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || ($config['refund_registration']['enabled']??null)!==true
            || ($config['refund_registration']['transitional_only']??null)!==true
            || $this->db->inTransaction()) {
            throw new \LogicException('Committed DEV settlement discovery required');
        }
        (new ManualFirstFractionRuntimeDatabaseGuard())->assertSafeTarget($this->db,'development');
        $actor=$identity['actor_id']??null;
        self::requireValid(is_string($actor) && trim($actor)!==''
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$caseId)===1
            && $version>0 && $version<=4294967295);
        // Existing unique by_event identifies this partial, not the current
        // case version or last receipt. Do not select a different partial.
        $settlement=$this->query('SELECT s.registration_id,s.uuid_payment FROM pending_refund_settlement s
            JOIN pending_refund_access a ON a.case_id=s.case_id
            JOIN pending_refund_event e ON e.case_id=s.case_id AND e.version=s.version
            WHERE s.case_id=? AND s.version=? AND a.actor_id=? AND a.can_manage=1
            AND e.action_name IN (\'PARTIAL\',\'COMPLETED\')',[$caseId,$version,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($settlement!==false);
        $registration=$settlement['registration_id'];
        self::requireValid(is_string($registration) && preg_match('/^[a-f0-9]{64}$/D',$registration)===1);
        $state=$this->projectionForRegistration($registration,false);
        $plan=$state['plan'];
        $operation=$plan['operation'];
        $payment=$this->projectionRecoveryPayment($caseId,$actor,$plan,false);
        self::requireValid($payment===$settlement['uuid_payment']);
        // Validate current allowed role using the same audit identity boundary
        // as recovery. This creates no event or notification.
        self::settlementAudit($identity,$config,$actor,$payment);
        return ['operation'=>$operation,'acknowledged'=>$state['acknowledged']];
    }

    /** Shared discovery for committed recovery and locked settlement replay.
     * The projector verifies the whole causal journal. Never derive a new
     * operation hash from residual amounts. The locked caller already holds
     * FLOW and the original settlement; lock conflicts abort its transaction.
     */
    private function projectionForRegistration(string $registration,bool $locked):array
    {
        if ($locked) $this->transactionRequired();
        self::requireValid(preg_match('/^[a-f0-9]{64}$/D',$registration)===1);
        $operationMatches=$this->query("SELECT DISTINCT CORRELATION_ID FROM sif_audit_event
            WHERE RESOURCE_TYPE='TRANSITIONAL_FUND_PROJECTION'
            AND ACTION='FUND_PROJECTION_PREPARED' AND RESULT='PENDING'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.refund_case_id'))=?
            LIMIT 2".($locked?' FOR UPDATE NOWAIT':''),[$registration])->fetchAll(PDO::FETCH_COLUMN);
        $operation=self::uniquePreparedOperation($operationMatches);
        $state=(new TransitionalEnrollmentPaymentProjection())->load($this->db,$operation,$locked,$locked);
        self::requireValid($state!==null && is_bool($state['acknowledged']??null));
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($state['plan']);
        self::requireValid(self::preparedRefundOperation($plan,$registration)===$operation);
        if ($locked) $this->transactionRequired();
        return ['plan'=>$plan,'acknowledged'=>$state['acknowledged']];
    }

    /** Reject missing, malformed or ambiguous PREPARE identities. */
    public static function uniquePreparedOperation(array $matches): string
    {
        self::requireValid(array_is_list($matches) && count($matches)===1
            && is_string($matches[0]) && preg_match('/^[a-f0-9]{64}$/D',$matches[0])===1);
        return $matches[0];
    }

    /** Server-only reentry when the original response no longer exists.
     * The same recover path owns all validation, WEB effects and ACK.
     * Even a discovered ACK is rechecked by recoverCommittedProjection.
     */
    public static function recoverSettlement(PDO $sif,PDO $web,string $caseId,int $version,
        array $identity,array $config,\Closure $allChannelFence,?\Closure $held=null): array
    {
        // Reject non-DEV physical targets before even discovering a receipt.
        $owner=self::freshRecoveryOwner($sif,$web,$config);
        $discovered=(new self($sif))->committedProjectionForSettlement($caseId,$version,$identity,$config);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$owner);
        return self::recoverCommittedProjection($sif,$web,$caseId,$discovered['operation'],
            $identity,$config,$allChannelFence,$held);
    }

    /** Reenter from the original trusted UC028 confirmation identity, even
     * if the response and settlement event version were lost. No new REFUND
     * or settlement is issued here. The owner must close the original locked
     * registration scope only after PREPARE and provide fresh sessions.
     * An unlinked receipt or missing PREPARE remains in explicit review.
     */
    public static function recoverRegistration(PDO $sif,PDO $web,string $caseId,string $registration,
        array $identity,array $config,\Closure $allChannelFence,?string $expectedOperation=null,?\Closure $held=null): array
    {
        $owner=self::freshRecoveryOwner($sif,$web,$config);
        $actor=$identity['actor_id']??null;
        self::requireValid(is_string($actor) && trim($actor)!==''
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$caseId)===1
            && preg_match('/^[a-f0-9]{64}$/D',$registration)===1);
        $queue=new self($sif);
        $state=$queue->projectionForRegistration($registration,false);
        $plan=$state['plan'];
        $operation=$plan['operation'];
        self::requireValid($expectedOperation===null || $expectedOperation===$operation);
        // Recheck the exact settlement and live case grant before handing
        // off to the shared recovery; no latest-event or residual lookup.
        $payment=$queue->projectionRecoveryPayment($caseId,$actor,$plan,false);
        self::settlementAudit($identity,$config,$actor,$payment);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$owner);
        return self::recoverCommittedProjection($sif,$web,$caseId,$operation,$identity,$config,$allChannelFence,$held);
    }

    /** Validate the private recovery owner's two connections before lookup. */
    private static function freshRecoveryOwner(PDO $sif,PDO $web,array $config):array
    {
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || ($config['refund_registration']['enabled']??null)!==true
            || ($config['refund_registration']['transitional_only']??null)!==true
            || $sif===$web || $sif->inTransaction() || $web->inTransaction()
            || $sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($sif->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            || !in_array($web->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)) {
            throw new \LogicException('Fresh enabled DEV recovery sessions required');
        }
        // The shared projector owns the locks and writes, not provisioning
        // or choosing the environment. Never delegate a production target.
        return PendingRefundRegistration::devSessionIdentity($sif,$web);
    }

    /** Private post-COMMIT recovery entry for the trusted server owner.
     * No HTTP route or supplied browser operation ID. The shared projector
     * owns both transactions, FLOW, WEB CAS, durable ACK and cleanup.
     * The caller supplies fresh disposable sessions and the real cross-channel
     * fence; this adapter must never substitute an always-true callback.
     */
    public static function recoverCommittedProjection(PDO $sif,PDO $web,string $caseId,
        string $operation,array $identity,array $config,\Closure $allChannelFence,?\Closure $held=null): array
    {
        $owner=self::freshRecoveryOwner($sif,$web,$config);
        $actor=$identity['actor_id']??null;
        self::requireValid(is_string($actor) && trim($actor)!==''
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$caseId)===1
            && preg_match('/^[a-f0-9]{64}$/D',$operation)===1);
        $queue=new self($sif);
        $projector=new TransitionalEnrollmentPaymentProjection();
        $state=$projector->load($sif,$operation,false);
        self::requireValid($state!==null);
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($state['plan']);
        self::requireValid($plan['kind']==='REFUND' && $plan['operation']===$operation);
        // Read-only authorization even if the projector can reuse an existing ACK.
        $payment=$queue->projectionRecoveryPayment($caseId,$actor,$plan,false);
        $audit=self::settlementAudit($identity,$config,$actor,$payment);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$owner);
        $result=$projector->recover($sif,$web,$operation,$audit,
            static function(PDO $s,PDO $w,array $lockedPlan) use
                ($sif,$web,$queue,$caseId,$actor,$plan,$payment,$owner,$allChannelFence):bool {
                if ($s!==$sif || $w!==$web || !$s->inTransaction() || !$w->inTransaction()
                    || $lockedPlan!==$plan) return false;
                PendingRefundRegistration::assertDevSessionIdentity($s,$w,$owner);
                // The shared projector has already acquired its FLOW locks.
                // Recheck the original settlement and live grant, not residual
                // reservation or current WEB values as a new authorization.
                if ($queue->projectionRecoveryPayment($caseId,$actor,$lockedPlan,true)!==$payment)
                    return false;
                $fenced=$allChannelFence($s,$w,$lockedPlan)===true;
                PendingRefundRegistration::assertDevSessionIdentity($s,$w,$owner);
                if (!$fenced || !$s->inTransaction() || !$w->inTransaction()) return false;
                $matches=$queue->projectionRecoveryPayment($caseId,$actor,$lockedPlan,true)===$payment;
                PendingRefundRegistration::assertDevSessionIdentity($s,$w,$owner);
                return $matches && $s->inTransaction() && $w->inTransaction();
            },$config,$held);
        // The shared ACK replay can skip the fence callback, but not our
        // original identity check. Never claim success on an uncertain commit.
        self::requireValid(($result['status']??null)==='ACKNOWLEDGED'
            && ($result['operation']??null)===$operation && is_bool($result['reused']??null)
            && !$sif->inTransaction() && !$web->inTransaction());
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$owner);
        $ack=$projector->load($sif,$operation,false);
        self::requireValid($ack!==null && $ack['acknowledged']===true && $ack['plan']===$plan
            && $queue->projectionRecoveryPayment($caseId,$actor,$plan,false)===$payment);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$owner);
        return $result;
    }

    /** Read the original committed settlement, never regenerate REFUND or PREPARE.
     * UC028 owns journal integrity and settlement proof; #2182 owns effect
     * provenance and baseline validation during its recovery transaction.
     */
    private function projectionRecoveryPayment(string $caseId,string $actor,array $plan,bool $locked): string
    {
        if ($locked) $this->transactionRequired();
        $registration=$plan['refund_case_id'];
        $row=$this->query('SELECT s.case_id,s.uuid_payment,s.cents,s.version,e.action_name
            FROM pending_refund_settlement s JOIN pending_refund_access a ON a.case_id=s.case_id
            JOIN pending_refund_event e ON e.case_id=s.case_id AND e.version=s.version
            WHERE s.registration_id=? AND s.case_id=? AND a.actor_id=? AND a.can_manage=1'
            .($locked?' FOR UPDATE':''),[$registration,$caseId,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($row!==false);
        $case=(new RefundRegistrationJournal())->load($this->db,$registration,$locked);
        self::requireValid($case!==null);
        if(isset($case['reservation_proof']['cases'])){
            $rows=$this->query('SELECT s.case_id,s.uuid_payment,s.cents,s.version,e.action_name
                FROM pending_refund_settlement s JOIN pending_refund_event e ON e.case_id=s.case_id AND e.version=s.version
                WHERE s.registration_id=? ORDER BY s.case_id'.($locked?' FOR UPDATE':''),[$registration])->fetchAll(PDO::FETCH_ASSOC);
            $proofs=RefundRegistrationReservationScope::proofs($case);
            RefundRegistrationReservationScope::assertReceiptIdentity($this->db,$registration,$case['result']['uuid_payment'],$locked);
            RefundRegistrationReservationScope::assertSettlements($rows,$proofs,$case['result']['uuid_payment']);
            foreach(array_keys($proofs) as $peer){
                $grant=$this->query('SELECT case_id FROM pending_refund_access WHERE case_id=? AND actor_id=? AND can_manage=1'.($locked?' FOR UPDATE':''),[$peer,$actor])->fetchColumn();
                self::requireValid($grant===$peer);
            }
        }
        return self::assertProjectionRecoveryBinding($caseId,$plan,$row,$case);
    }

    /** Bind the canonical manifest to the exact UC028 case and its settlement.
     * Do not use the gross requested case amount: each partial has its own
     * registration and movement set. Called only with verified journal data.
     */
    public static function assertProjectionRecoveryBinding(string $caseId,array $manifest,array $row,array $case): string
    {
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($manifest);
        $registration=$case['case_id']??null;
        $payment=$case['result']['uuid_payment']??null;
        if(isset($case['reservation_proof']['cases']))$child=RefundRegistrationReservationScope::proof($case,$caseId);
        else {
            self::requireValid(($case['input']['decision_ref']??null)==='FAC044:'.$caseId
                &&($case['reservation_proof']['case_id']??null)===$caseId);
            $child=['version'=>$case['reservation_proof']['version']??null,'cents'=>RefundRegistrationSourceResolver::memberCents($case['evidence'])];
        }
        $version=$child['version'];
        self::requireValid($plan['kind']==='REFUND' && $plan['refund_case_id']===$registration
            && ($case['state']??null)==='COMPLETED'
            && is_int($version) && $version>0 && is_string($payment)
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$payment)===1);
        $cents=RefundRegistrationSourceResolver::memberCents($case['evidence']);
        $projected=0;
        foreach ($plan['rows'] as $entry) $projected+=$entry['before_cents']-$entry['after_cents'];
        self::requireValid($projected===$cents);
        RefundRegistrationSettlementProof::assertMatches($row,$caseId,$payment,$child['cents'],$version);
        return $payment;
    }

    /** Construct the existing audit context only from a server-authenticated identity. */
    private static function settlementAudit(array $identity,array $config,string $actor,string $payment): array
    {
        self::requireValid(($identity['actor_id']??null)===$actor);
        $allowed=array_map('strtoupper',array_filter($config['refund_registration']['write_roles']??[],'is_string'));
        $roles=array_map('strtoupper',array_filter($identity['roles']??[],'is_string'));
        $granted=array_values(array_intersect($roles,$allowed));
        self::requireValid($granted!==[]);
        $identity['roles']=$roles;
        $identity['effective_role']=$granted[0];
        $audit=(new PaymentAuditContextFactory())->build($config,$identity,[],'LINK_REFUND','INTRANET','FAC044_SETTLEMENT');
        $audit['uuid_payment']=$payment;
        return $audit;
    }

    /**
     * Match only a completed UC028 journal entry. The browser never supplies a
     * registration ID, operator identity, payment, allocation or remaining balance.
     */
    /** Optional internal observation; never a source of funds, fiscal reason or bank instruction. */
    public static function returnObservation(mixed $value):string
    {
        if($value===null||$value==='')return '';
        self::requireValid(is_string($value)&&preg_match('//u',$value)===1);
        $value=trim(preg_replace('/[\r\n\t]+/u',' ',$value));
        self::requireValid(mb_strlen($value)<=300&&preg_match('/[\x00-\x1f\x7f]/',$value)===0);
        return $value;
    }

    public static function observationSuffix(string $value):string
    {return $value===''?'':' · Observacions: '.$value;}

    public static function verifiedReturnReason(string $value):string
    {return 'Retorn efectiu acreditat · Gestió de devolucions'.self::observationSuffix($value);}

    public function matchReceipt(string $actor, string $name, array $cmd, array $config, bool $apply, array $identity=[],
        ?\Closure $beforeUnlinkedSettlement=null): array
    {
        // Lock ACL, enrollment and case before resolving the exact receipt.
        // A committed replay may legitimately have an older version or zero remaining reserve.
        $id=$cmd['case_id'];
        $matches=$this->query("SELECT DISTINCT RESOURCE_ID FROM sif_audit_event
            WHERE RESOURCE_TYPE='REFUND_REGISTRATION_CASE'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.case.state'))='COMPLETED'
            AND (JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.case.input.decision_ref'))=?
                OR JSON_EXTRACT(CHANGESET_JSON,?) IS NOT NULL)
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.case.evidence.source_evidence_sha256'))=?
            LIMIT 2",['FAC044:'.$id,RefundRegistrationReservationScope::membershipPath($id),$cmd['digest']])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid(count($matches)===1);
        $registration=$matches[0];
        if (($cmd['action']??null)==='confirm_registration') {
            self::requireValid(($cmd['registration']??null)===$registration);
        }
        $journal=new RefundRegistrationJournal();
        $case=$journal->load($this->db,$registration,false);
        self::requireValid(($case['state']??null)==='COMPLETED');
        if(isset($case['reservation_proof']['cases'])){
            $proofs=RefundRegistrationReservationScope::proofs($case);
            self::requireValid(isset($proofs[$id]));
            RefundRegistrationReservationScope::lockFlows($this->db,array_keys($proofs),$actor);
        }
        $row=$this->receiptContext($actor,$cmd,false);
        $lockedCase=$journal->load($this->db,$registration);
        self::requireValid($lockedCase===$case);
        $child=isset($case['reservation_proof']['cases'])?RefundRegistrationReservationScope::proof($case,$id):['version'=>$case['reservation_proof']['version']??null];
        self::requireValid(isset($case['reservation_proof']['cases'])||($case['input']['decision_ref']??null)==='FAC044:'.$id);
        $observation=self::returnObservation($cmd['observation']??null);
        $prefix=self::verifiedReturnReason('').' · Observacions: ';
        $stored=$case['input']['reason']??'';
        if(($case['input']['decision_ref']??null)==='FAC044:'.$id&&is_string($stored)&&str_starts_with($stored,$prefix))
            self::requireValid($observation===''||$observation===substr($stored,strlen($prefix)));
        $evidence=$case['evidence'];
        self::requireValid(hash_equals($case['evidence_hash'],$journal->hash($evidence)));
        self::verifyReceiptFields($evidence,$cmd);
        $settlement=$this->query('SELECT case_id,version FROM pending_refund_settlement
            WHERE registration_id=? AND case_id=? FOR UPDATE',[$registration,$id])->fetch(PDO::FETCH_ASSOC);
        if ($settlement!==false) {
            // Only replay a confirmed action, never issue a fresh approval for an old receipt.
            self::requireValid($apply && $settlement['case_id']===$id);
            self::assertReceiptReplayVersion($cmd,(int)$row['version'],(int)$settlement['version'],
                $child['version']);
            $operation=$this->reconcile($id,$registration,$actor,$name,$config,true,$identity);
            self::requireValid($operation!==null);
            return ['remaining'=>(int)$row['authorized_cents']-(int)$row['confirmed_cents'],'beneficiary'=>$evidence['beneficiary']['name'],
                'projection_operation'=>$operation];
        }
        // Confirmation replay must not become a fresh link action. A completed
        // but unlinked registration is handled by the existing link-only flow.
        self::requireValid(($cmd['action']??null)!=='confirm_registration');
        self::assertOpenReceiptContext($row,$cmd);
        if ($apply) {
            self::requireValid($beforeUnlinkedSettlement!==null
                && $beforeUnlinkedSettlement($this->unlinkedSettlementBaseline($id,$registration,$config))===true);
            $this->transactionRequired();
        }
        $operation=$this->reconcile($id,$registration,$actor,$name,$config,$apply,$identity,self::returnObservation($cmd['observation']??null));
        self::requireValid($apply===($operation!==null));
        $result=['remaining'=>(int)$row['authorized_cents']-(int)$row['confirmed_cents']-$cmd['cents'],
            'beneficiary'=>$evidence['beneficiary']['name']];
        $member=RefundRegistrationSourceResolver::memberCents($evidence);
        $total=RefundRegistrationSourceResolver::cents($evidence['amount']);
        if($total>$cmd['cents'])$result+=['receipt_total_cents'=>$total,'entity_refund_cents'=>$total-$member,
            'other_member_refund_cents'=>$member-$cmd['cents']];
        return $apply ? $result+['projection_operation'=>$operation] : $result;
    }

    public function receiptContext(string $actor,array $cmd,bool $requireOpen=true): array
    {
        $this->transactionRequired();
        $id=$cmd['case_id'];
        self::requireValid(is_string($id) && preg_match('/^[a-f0-9]{64}$/D',$cmd['digest'])===1
            && is_int($cmd['version']) && is_int($cmd['cents']) && $cmd['cents']>0
            && in_array($cmd['method'],['REDSYS','TRANSFERENCIA'],true));
        $ids=$this->query('SELECT DISTINCT l.enrollment_id FROM pending_refund_lot l
            JOIN pending_refund_access a ON a.case_id=l.case_id
            WHERE l.case_id=? AND a.actor_id=? AND a.can_manage=1 ORDER BY l.enrollment_id',
            [$id,$actor])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid($ids!==[]);
        foreach ($ids as $enrollment) (new Locks())->lockInscription($this->db,(int)$enrollment);
        $row=$this->query('SELECT c.version,c.state,c.reserved_cents,c.authorized_cents,c.confirmed_cents,c.display_json FROM pending_refund_case c
            JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid((bool)$row);
        $display=json_decode($row['display_json'],true,16,JSON_THROW_ON_ERROR);
        if(isset($display['original_tpv_scope'])&&$cmd['method']==='REDSYS')
            self::requireValid(Fac044OriginalTpvReturn::tpvScope($display['original_tpv_scope']));
        unset($row['display_json']);
        if ($requireOpen) {
            self::assertOpenReceiptContext($row,$cmd);
            $this->assertPriorSettlementAcknowledged($id,$row);
        }
        return $row;
    }

    /** Caller owns FLOW and the live case row, after ACL and version checks.
     * Do not gate exact linked replays or recovery of the previous projection.
     * The current unlinked UC028 effect is not included in confirmed_cents. */
    public function assertPriorSettlementAcknowledged(string $id,array $lockedCase):void
    {
        $this->transactionRequired();
        $confirmed=self::persistedCents($lockedCase['confirmed_cents']??null);
        $version=self::persistedCents($lockedCase['version']??null);
        self::requireValid($version>0);
        if ($confirmed>0) {
            self::requireValid($this->caseProjection($id,$version,$confirmed,true)[0]==='ACKNOWLEDGED');
        }
    }

    /** New financial actions always retain the original optimistic concurrency check. */
    public static function assertOpenReceiptContext(array $row,array $cmd): void
    {
        self::requireValid(is_int($cmd['version']??null) && $cmd['version']>0
            && is_int($cmd['cents']??null) && $cmd['cents']>0
            && (int)$row['version']===$cmd['version']
            && in_array($row['state'],['AUTHORIZED','IN_PROGRESS','PARTIAL'],true)
            && $cmd['cents']<=self::persistedCents($row['authorized_cents']??null)-self::persistedCents($row['confirmed_cents']??null)
            && $cmd['cents']<=self::persistedCents($row['reserved_cents']??null));
    }

    /** Exact previously approved versions only. A link holds the case lock
     * from review validation to settlement; a registration can have intervening
     * non-economic events after UC028 freezes its original reservation.
     */
    public static function assertReceiptReplayVersion(array $cmd,int $current,int $settled,mixed $frozen): void
    {
        $version=$cmd['version']??null;
        $action=$cmd['action']??null;
        self::requireValid(is_int($version) && $version>0 && is_int($frozen) && $frozen>0
            && $frozen<$settled && $settled<=$current && $version>=$frozen
            && (($action==='link_receipt' && $version===$settled-1)
                || ($action==='confirm_registration' && $version===$frozen)));
    }

    public static function verifyReceiptFields(array $evidence,array $cmd): void
    {
        self::requireValid(hash_equals($evidence['source_evidence_sha256'],$cmd['digest'])
            && $evidence['method']===$cmd['method']
            && $evidence['reference']===$cmd['reference']
            && substr($evidence['settled_at'],0,10)===$cmd['date']
            && RefundRegistrationReservationScope::caseCents($evidence,$cmd['case_id']??'')===$cmd['cents']);
    }

    /** Fetch only the attested source of this precise settlement, never a caller-supplied path. */
    public function receiptPart(string $actor,string $id,int $version,int $offset,array $config): array
    {
        $this->transactionRequired();
        self::requireValid($offset>=0 && $offset<4194304 && $offset%393216===0 && $version>1);
        $registration=$this->query("SELECT s.registration_id FROM pending_refund_settlement s
            JOIN pending_refund_access a ON a.case_id=s.case_id
            JOIN pending_refund_event e ON e.case_id=s.case_id AND e.version=s.version
            WHERE s.case_id=? AND s.version=? AND a.actor_id=? AND a.can_manage=1
              AND e.action_name IN ('PARTIAL','COMPLETED') AND s.cents>0",[$id,$version,$actor])->fetchColumn();
        self::requireValid(is_string($registration));
        $journal=new RefundRegistrationJournal();
        $case=$journal->load($this->db,$registration);
        self::requireValid(($case['state']??null)==='COMPLETED');
        if(isset($case['reservation_proof']['cases']))RefundRegistrationReservationScope::proof($case,$id);
        else self::requireValid(($case['input']['decision_ref']??null)==='FAC044:'.$id);
        $key=$case['input']['evidence_id'];
        $verified=(new RefundRegistrationEvidenceSource($config))->load($key);
        self::requireValid(hash_equals($case['evidence_hash'],$journal->hash($verified)));
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory($config['refund_registration']['private_evidence_dir']);
        $bytes=RefundRegistrationEvidenceSource::readPrivateFile($dir.'/'.$key.'.source',4194304);
        $digest=$verified['source_evidence_sha256'];
        self::requireValid($offset<strlen($bytes) && hash_equals($digest,hash('sha256',$bytes)));
        return ['digest'=>$digest,'size'=>strlen($bytes),'offset'=>$offset,
            'data'=>base64_encode(substr($bytes,$offset,393216))];
    }

    public function inbox(string $actor): array
    {
        $out=[];
        $after='';
        do {
            $page=$this->page($actor,$after);
            array_push($out,...$page['cases']);
            $after=$page['next_cursor'];
        } while ($after!==null);
        return $out;
    }

    /** #2179 and #2112 need aggregate amounts and links, never payment details or history. */
    /** Candidate only, not title, consent, amount availability or fiscal approval. */
    public static function canPreviewWithdrawalTransfer(array $case):bool
    {
        return ((($case['original_tpv_only']??false)!==true && !isset($case['original_tpv_scope']) && ($case['origin']??null)==='Baixa')
            || (($case['native_disposition_candidate']??false)===true && in_array($case['origin']??null,['Baixa','Anul·lació de curs'],true)))
            && ($case['state']??null)==='DECISION_REQUIRED'
            && ($case['resolution']??'DECISION_PENDING')==='DECISION_PENDING'
            && !array_key_exists('change_discount_percent',$case)
            && (!array_key_exists('transferred_cents',$case) ? !array_key_exists('destination_enrollment_id',$case)
                : (is_int($case['transferred_cents']) && $case['transferred_cents']>0 && ($case['transfer_projection_status']??null)==='ACKNOWLEDGED'))
            && is_array($case['enrollment_ids']??null) && array_is_list($case['enrollment_ids'])
            && count($case['enrollment_ids'])===1 && is_int($case['enrollment_ids'][0]) && $case['enrollment_ids'][0]>0
            && is_int($case['reserved_cents']??null) && $case['reserved_cents']>0
            && ($case['requested_cents']??null)===$case['reserved_cents']+($case['transferred_cents']??0)
            && ($case['authorized_cents']??null)===0 && ($case['confirmed_cents']??null)===0
            && is_int($case['version']??null) && $case['version']>0 && $case['version']<4294967294;
    }

    public static function enrollmentSummary(array $case): array
    {
        $summary=array_intersect_key($case,array_flip(['case_id','reference','dni','state','enrollment_ids',
            'requested_cents','authorized_cents','confirmed_cents','reserved_cents']));
        self::requireValid(count($summary)===9 && is_array($summary['enrollment_ids'])
            && array_is_list($summary['enrollment_ids']) && $summary['enrollment_ids']!==[]);
        foreach ($summary['enrollment_ids'] as $id) self::requireValid(is_int($id) && $id>0);
        // Status only: never disclose a journal, operation ID or settlement identity.
        if ($summary['confirmed_cents']>0) {
            $status=$case['projection_status']??null;
            $summary['projection_status']=in_array($status,['ACKNOWLEDGED','PENDING','REVIEW'],true)?$status:'REVIEW';
        }
        if (array_key_exists('transferred_cents',$case) || in_array($case['resolution']??null,['TRANSFER_PROJECTION_PENDING','TRANSFERRED'],true)) {
            // Distinguish the full-residual course cancellation transfer
            // from the ordinary #2210 partial own-hold disposition. No
            // destination identity, movement or projection digest leaves PAY.
            $summary['transfer_resolution']=in_array($case['resolution']??null,['TRANSFER_PROJECTION_PENDING','TRANSFERRED'],true)?$case['resolution']:'TRANSFER_PARTIAL';
            $status=$case['transfer_projection_status']??null;
            $summary['transfer_projection_status']=in_array($status,['ACKNOWLEDGED','PENDING','REVIEW'],true)?$status:'REVIEW';
            $n=$case['transferred_cents']??null;
            $summary['transferred_cents']=is_int($n) && $n>0 && $n<=999999999999
                && $summary['transfer_projection_status']!=='REVIEW'?$n:null;
            if (isset($case['retained_decision_cents']) && $summary['transfer_projection_status']==='ACKNOWLEDGED')
                $summary['retained_cents']=$case['retained_decision_cents'];
        }
        if (($case['withdrawal_transfer_candidate']??false)===true && self::canPreviewWithdrawalTransfer($case)) {
            $summary['withdrawal_transfer_version']=$case['version'];
            if (isset($case['withdrawal_transfer_lots'])) $summary['withdrawal_transfer_lots']=$case['withdrawal_transfer_lots'];
        }
        return $summary;
    }

    /**
     * Read-only presentation of an existing settlement, not a recovery
     * endpoint. The case already passed its per-actor ACL in page().
     * Reuse the canonical projector and UC028 binding; a missing, ambiguous
     * or inconsistent journal must never be shown as an acknowledged WEB
     * projection. Do not expose the registration or operation identity.
     */
    private function settlementProjectionStatus(string $caseId,array $row,bool $locked=false): string
    {
        try {
            $registration=$row['registration_id'];
            $state=$this->projectionForRegistration($registration,$locked);
            $case=(new RefundRegistrationJournal())->load($this->db,$registration,$locked);
            self::requireValid($case!==null
                && self::assertProjectionRecoveryBinding($caseId,$state['plan'],$row,$case)===$row['uuid_payment']);
            if(isset($case['reservation_proof']['cases'])){
                $rows=$this->query('SELECT s.case_id,s.uuid_payment,s.cents,s.version,e.action_name
                    FROM pending_refund_settlement s JOIN pending_refund_event e ON e.case_id=s.case_id AND e.version=s.version
                    WHERE s.registration_id=? ORDER BY s.case_id'.($locked?' FOR UPDATE':''),[$registration])->fetchAll(PDO::FETCH_ASSOC);
                RefundRegistrationReservationScope::assertReceiptIdentity($this->db,$registration,$row['uuid_payment'],$locked);
                RefundRegistrationReservationScope::assertSettlements($rows,RefundRegistrationReservationScope::proofs($case),$row['uuid_payment']);
            }
            return $state['acknowledged']?'ACKNOWLEDGED':'PENDING';
        } catch (\DomainException|\JsonException|\Prisma\Sif\Exception\SifException $e) {
            return 'REVIEW';
        }
    }

    /** Private notice reader: only a durable ACK of the exact UC028
     * settlement qualifies. A final-return notice also requires every earlier
     * settlement's ACK and the complete case total. No ACL or money change;
     * callers must validate the envelope and current recipient grants. */
    public function settlementNoticeStatus(string $caseId,int $version,string $action):string
    {
        self::requireValid(!$this->db->inTransaction() && $version>=2
            && in_array($action,['PARTIAL','COMPLETED'],true));
        $rows=$this->query("SELECT s.case_id,s.registration_id,s.uuid_payment,s.cents,s.version,e.action_name
            FROM pending_refund_settlement s JOIN pending_refund_event e
                ON e.case_id=s.case_id AND e.version=s.version
            WHERE s.case_id=? AND s.version=? AND e.action_name=?",[$caseId,$version,$action])->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) return 'REVIEW';
        if ($action==='PARTIAL') return $this->settlementProjectionStatus($caseId,$rows[0]);
        $case=$this->query("SELECT state,version,authorized_cents,confirmed_cents,reserved_cents
            FROM pending_refund_case WHERE case_id=?",[$caseId])->fetch(PDO::FETCH_ASSOC);
        if (!$case || $case['state']!=='COMPLETED' || self::persistedCents($case['version'])<$version
            || self::persistedCents($case['reserved_cents'])!==0
            || self::persistedCents($case['authorized_cents'])!==self::persistedCents($case['confirmed_cents'])
            || self::persistedCents($case['confirmed_cents'])===0) return 'REVIEW';
        return $this->caseProjection($caseId,(int)$case['version'],(int)$case['confirmed_cents'],false)[0];
    }

    /** Exact per-event status. Locked mode is used only after FLOW/case
     * locking to prevent a later economic decision on a missing ACK. */
    private function caseProjection(string $caseId,int $version,int $confirmed,bool $locked):array
    {
        if ($locked) $this->transactionRequired();
        self::requireValid($confirmed>0);
        $projections=[];
        $settlements=$this->query("SELECT s.case_id,s.registration_id,s.uuid_payment,s.cents,s.version,e.action_name
            FROM pending_refund_settlement s JOIN pending_refund_event e
                ON e.case_id=s.case_id AND e.version=s.version
            WHERE s.case_id=? AND s.version<=? ORDER BY s.version".($locked?' FOR UPDATE':''),[$caseId,$version]);
        $settledCents=0;
        foreach ($settlements as $settlement) {
            $v=(int)$settlement['version'];
            $settledCents+=self::persistedCents($settlement['cents']);
            $projections[$v]=isset($projections[$v])?'REVIEW':$this->settlementProjectionStatus($caseId,$settlement,$locked);
        }
        // A missing settlement for any historical return must not
        // be concealed by a matching total from the remaining rows.
        $eventVersions=array_map('intval',$this->query("SELECT version FROM pending_refund_event WHERE case_id=? AND version<=?
            AND action_name IN ('PARTIAL','COMPLETED') ORDER BY version".($locked?' FOR UPDATE':''),[$caseId,$version])->fetchAll(PDO::FETCH_COLUMN));
        $status=$settledCents!==$confirmed||$eventVersions!==array_keys($projections)
            ||in_array('REVIEW',$projections,true)
            ?'REVIEW':(in_array('PENDING',$projections,true)?'PENDING':'ACKNOWLEDGED');
        return [$status,$projections];
    }

    public function page(string $actor,string $after,bool $summary=false): array
    {
        self::requireValid($after==='' || preg_match('/^[a-f0-9-]{36}$/D',$after)===1);
        $rows = $this->query('SELECT c.*,a.can_manage,a.can_decide,DATEDIFF(CURRENT_DATE,c.created_at) age_days
            FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE a.actor_id=? AND c.case_id>?'.($summary?" AND JSON_EXTRACT(c.display_json,'$.unallocated_receipt') IS NULL AND JSON_EXTRACT(c.display_json,'$.usoc_entity_account') IS NULL AND JSON_EXTRACT(c.display_json,'$.uc004_entity_account') IS NULL":'').'
            ORDER BY c.case_id LIMIT 51',[$actor,$after])->fetchAll(PDO::FETCH_ASSOC);
        $more=count($rows)>50;
        if ($more) array_pop($rows);
        $bytes=0;
        $out=[];
        $labels = self::EVENTS + ['PARTIAL'=>'Retorn parcial registrat','COMPLETED'=>'Retorn complet registrat','decision'=>'Decisió pendent','authorized'=>'Retorn autoritzat'];
        foreach ($rows as $r) {
            $c=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
            if(isset($c['original_tpv_scope'])){
                // Keep the old flag as a compatibility indication for restricted
                // credit/retention actions, but distinguish available refund rails.
                $c['original_tpv_only']=true;
                $c['direct_receipt_return']=true;
                $c['original_tpv_available']=Fac044OriginalTpvReturn::tpvScope($c['original_tpv_scope']);
                $c['native_disposition_candidate']=Fac044NativeDisposition::receiptScope($c['original_tpv_scope'],$c['enrollment_ids'][0]??0)
                    &&in_array($c['origin']??null,['Baixa','Anul·lació de curs'],true);
                unset($c['original_tpv_scope']);
            }
            foreach (['case_id','state'] as $key) $c[$key]=$r[$key];
            foreach (['version','age_days','requested_cents','authorized_cents','confirmed_cents','reserved_cents'] as $key) $c[$key]=(int)$r[$key];
            // The persisted economic state is independent of WEB acknowledgement.
            // Recompute from the canonical journals even for the minimal read projection.
            unset($c['projection_status']);
            $projections=[];
            if ($c['confirmed_cents']>0 && ($c['gift_buyer_principal_account']??false)===true) {
                $c['projection_status']=RedsysGiftPrincipalAccount::projectionStatus($this->db,$r['case_id'],$c['version'],$c['confirmed_cents'])
                    ??RedsysGiftBuyerPrincipalReturn::projectionStatus($this->db,$r['case_id'],$c['version'],$c['confirmed_cents']);
            } elseif ($c['confirmed_cents']>0 && ($c['uc004_entity_account']??false)===true) {
                $c['projection_status']=Uc004MultilinePendingRefund::projectionStatus($this->db,$r['case_id'],$c['version'],$c['confirmed_cents']);
            } elseif ($c['confirmed_cents']>0 && ($c['usoc_entity_account']??false)===true) {
                $c['projection_status']=UsocEntityPendingRefund::projectionStatus($this->db,$r['case_id'],$c['version'],$c['confirmed_cents']);
            } elseif ($c['confirmed_cents']>0) {
                [$c['projection_status'],$projections]=$this->caseProjection($r['case_id'],$c['version'],$c['confirmed_cents'],false);
            }
            unset($c['transfer_projection_status'],$c['retained_decision_cents']);
            if (array_key_exists('transferred_cents',$c) || in_array($c['resolution']??null,['TRANSFER_PROJECTION_PENDING','TRANSFERRED'],true)) {
                $c['transfer_projection_status']='REVIEW';
                try {
                    $proof=$this->reservedTransferProof($r['case_id'],$c['version'],false);
                    self::requireValid(($c['transferred_cents']??null)===($proof['reservation']['prior_transferred_cents']??0)+$proof['transferred_cents']
                        && ($c['destination_enrollment_id']??null)===$proof['destination']);
                    $transferStatus=PendingRefundReservedTransferProof::verify($this->db,$proof,false);
                    if (isset($proof['reservation']) && in_array($c['resolution']??null,['RETAINED','PARTIAL_REFUND_AUTHORIZED'],true)) {
                        $events=$this->query("SELECT version,actor_id,action_name,reason,allocation_json FROM pending_refund_event
                            WHERE case_id=? AND version<=? AND action_name IN ('retain','split') ORDER BY version LIMIT 2",[$r['case_id'],$c['version']])->fetchAll(PDO::FETCH_ASSOC);
                        self::requireValid(count($events)===1 && $transferStatus==='ACKNOWLEDGED');
                        $retention=self::decodeRetentionEvent($r['case_id'],$events[0]);
                        self::assertTransferredRetention($r,$c,$retention,$proof);
                        $c['retained_decision_cents']=$retention['retained_cents'];
                    }
                    $c['transfer_projection_status']=$transferStatus;
                } catch (\DomainException|\JsonException|\Prisma\Sif\Exception\SifException $e) {
                    // Damaged or missing movement/journal never appears closed.
                }
            }
            if ($summary) {
                $c['withdrawal_transfer_candidate']=((int)$r['can_manage']===1 && (int)$r['can_decide']===1
                    && self::canPreviewWithdrawalTransfer($c));
                if ($c['withdrawal_transfer_candidate']) {
                    $parts=$this->positiveCaseLots($r['case_id'],$c['enrollment_ids'][0],false);
                    if (count($parts)>100 || array_sum($parts)!==$c['reserved_cents']) $c['withdrawal_transfer_candidate']=false;
                    else $c['withdrawal_transfer_lots']=array_map(static fn(string $lot,int $n):array=>
                        ['reference'=>substr($lot,-8),'cents'=>$n],array_keys($parts),array_values($parts));
                }
                $c=self::enrollmentSummary($c);
            } else {
                $c['manage']=($c['unallocated_receipt']??false)!==true && ($c['usoc_entity_account']??false)!==true && ($c['uc004_entity_account']??false)!==true && (bool)$r['can_manage'];
                $c['decide']=($c['unallocated_receipt']??false)!==true && ($c['usoc_entity_account']??false)!==true && ($c['uc004_entity_account']??false)!==true && (bool)$r['can_decide'];
                // Preview unless the HTTP composition confirms a provisioned owner.
                $c['retention_preview_only']=true;
                $c['history']=[];
                if ($c['decide'] && $c['state']==='DECISION_REQUIRED' && ($c['resolution']??null)!=='CHANGE_PENDING') {
                    $lots=$this->query('SELECT lot_uuid,enrollment_id,reserved_cents FROM pending_refund_lot WHERE case_id=? ORDER BY lot_uuid',[$r['case_id']]);
                    foreach ($lots as $lot) {
                        $c['decision_lots'][]=['enrollment'=>(int)$lot['enrollment_id'],'short'=>substr($lot['lot_uuid'],-8),
                            'cents'=>(int)$lot['reserved_cents']];
                    }
                }
                $c['can_resolve']=false;
                $events=$this->query('SELECT * FROM pending_refund_event WHERE case_id=? AND version<=? ORDER BY version DESC',[$r['case_id'],$r['version']]);
                foreach ($events as $e) {
                    if ((int)$e['version']===$c['version'] && $e['action_name']==='incident') $c['can_resolve']=true;
                    $entry=['action'=>$e['action_name'],'version'=>(int)$e['version'],'date'=>$e['created_at'],'actor'=>$e['actor_name'],
                        'event'=>$labels[$e['action_name']].($e['reason']===''?'':' · '.$e['reason'])];
                    if ($e['action_name']==='retain' && is_string($e['allocation_json']??null)) {
                        $proof=json_decode($e['allocation_json'],true,16,JSON_THROW_ON_ERROR);
                        if (($proof['schema']??null)==='FAC044_RETAIN_V1') {
                            $scope=self::decodeRetentionEvent($r['case_id'],$e);
                            $entry['event'].=' · Conservat a origen: '.RefundRegistrationSourceResolver::amount($scope['retained_cents']).' EUR';
                            // Present only the independently protected amount
                            // sealed in the event, never requested minus paid.
                            if (!array_key_exists('transferred_cents',$c)) $c['retained_decision_cents']=$scope['retained_cents'];
                        }
                    }
                    if ($e['action_name']==='change_pending' && is_string($e['allocation_json']??null)) {
                        $option=json_decode($e['allocation_json'],true,8,JSON_THROW_ON_ERROR);
                        $entry['event'].=self::pendingChangeDiscount($option)===25?' · Oferta exclusiva (25%)':' · Normal';
                    }
                    if ($e['action_name']==='authorize_partial') {
                        $proof=json_decode($e['allocation_json'],true,16,JSON_THROW_ON_ERROR);
                        Policy::partialAuthorizationSelection($proof);
                        $entry['event'].=' · Retorn: '.RefundRegistrationSourceResolver::amount($proof['authorized_cents'])
                            .' EUR · Pendent de decidir: '.RefundRegistrationSourceResolver::amount($proof['undecided_cents']).' EUR';
                    }
                    if ($e['action_name']==='transfer_pending') {
                        $entry['transfer_projection_status']='REVIEW';
                        try {
                            $historical=PendingRefundReservedTransferProof::decode(json_decode($e['allocation_json'],true,16,JSON_THROW_ON_ERROR));
                            self::requireValid($historical['case_id']===$r['case_id'] && $historical['case_version']+1===(int)$e['version']);
                            $entry['transfer_projection_status']=PendingRefundReservedTransferProof::verify($this->db,$historical,false);
                        } catch (\DomainException|\JsonException|\Prisma\Sif\Exception\SifException $failure) { /* fail closed */ }
                    }
                    if (in_array($e['action_name'],['PARTIAL','COMPLETED'],true)) {
                        $entry['projection_status']=$projections[(int)$e['version']]??'REVIEW';
                        if ($entry['projection_status']==='REVIEW') $c['projection_status']='REVIEW';
                    }
                    $c['history'][]=$entry;
                }
            }
            $bytes+=strlen(json_encode($c,JSON_THROW_ON_ERROR));
            if ($bytes>950000) {
                self::requireValid($out!==[]);
                $more=true;
                break;
            }
            $out[]=$c;
        }
        Policy::totals($out);
        return ['cases'=>$out,'next_cursor'=>$more?end($out)['case_id']:null];
    }
}
