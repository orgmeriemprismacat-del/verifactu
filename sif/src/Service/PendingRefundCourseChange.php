<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** FAC044 receiver for a verified surplus remaining on the source enrollment.
 * The course-change transaction owns approval, fiscal effects and both
 * enrollment locks. Never pass a browser preview as the approval callback.
 */
final class PendingRefundCourseChange
{
    public function __construct(private PDO $db) {}

    /** Check the reconciled split, without recalculating prices or selecting lots. */
    public static function split(array $amounts,bool $consent=false): array
    {
        foreach (['price','fee','paid','refund'] as $field) {
            if (!is_int($amounts[$field]??null) || $amounts[$field]<0 || $amounts[$field]>999999999999) {
                throw new \DomainException('Invalid course change amount');
            }
        }
        $surplus=$amounts['paid']-$amounts['price']-$amounts['fee'];
        $refund=$amounts['refund'];
        $treatment=$amounts['treatment']??null;
        if (($amounts['due']??null)!==-$surplus) throw new \DomainException('Unreconciled course change');
        $valid=match ($treatment) {
            ''=>$surplus<=0 && $refund===0,
            'reserva'=>$surplus>0 && $refund===0,
            'reserva-vinculada'=>$amounts['fee']>0 && $surplus>0 && $refund===0,
            'decisio-pendent'=>$surplus>0 && $refund===0,
            'devolucio-total'=>$surplus>0 && $refund===$surplus,
            'parcial-pendent'=>$amounts['fee']>0 && $refund>0 && $refund<$surplus,
            'devolucio-parcial'=>$refund>0 && $refund<$surplus,
            default=>false,
        };
        if (!$valid) throw new \DomainException('Invalid surplus disposition');
        $decision=in_array($treatment,['decisio-pendent','parcial-pendent','reserva-vinculada'],true);
        $reserved=$decision?$surplus:$refund;
        return ['decision'=>$decision,'reserved'=>$reserved,'kept'=>max(0,$surplus)-$reserved];
    }

    /** FAC044 command for the ordinary change BEFORE any monetary debit.
     * The owner has reread the durable approval and validated the complete
     * transfer partition, roots and WEB baseline under both FLOW locks.
     * Only the undecided/return part stays at origin; retained excess moves
     * with the transfer. No browser preview or new fiscal decision here.
     */
    public static function beforeTransferCommand(string $event,string $actor,array $a): ?array
    {
        if (!self::uuid($event) || trim($actor)==='' || ($a['event']??null)!==$event
            || ($a['actor']??null)!==$actor || ($a['origin_kind']??null)!=='COURSE_CHANGE'
            || ($a['approved']??null)!==true || ($a['fiscal_resolved']??null)!==true
            || !is_bool($a['requires_invoice_scope']??null)
            || !is_int($a['origin']??null) || $a['origin']<=0
            || !is_int($a['destination']??null) || $a['destination']<=0 || $a['origin']===$a['destination']
            || !is_array($a['amounts']??null) || !is_array($a['reserve_parts']??null)
            || count($a['reserve_parts'])>256) {
            throw new \DomainException('Unverified course change surplus');
        }
        $plan=self::split($a['amounts']);
        // The signed scoped partition is mandatory before creating a hold.
        // Do not accept a generic FAC044 caller supplying only invoice IDs.
        if ($a['requires_invoice_scope'])
            TransitionalCourseChangeFunds::approvedPartition($a,$event,$actor,$a['origin'],$a['destination']);
        $lots=[];$sum=0;
        foreach ($a['reserve_parts'] as $lot=>$cents) {
            if (!self::uuid($lot) || !is_int($cents) || $cents<=0 || $cents>$plan['reserved']-$sum)
                throw new \DomainException('Invalid surplus allocation');
            $lots[$lot]=['enrollment_id'=>$a['origin'],'cents'=>$cents];
            $sum+=$cents;
        }
        if ($sum!==$plan['reserved']) throw new \DomainException('Incomplete surplus allocation');
        if ($lots===[]) return null;
        $display=self::reservationAuthority($a,$actor);
        ksort($display,SORT_STRING);ksort($lots,SORT_STRING);
        return ['case_id'=>$a['case_id'],'origin_key'=>'CANVI:'.$event,'actor_name'=>$a['actor_name'],
            'display'=>$display,'lots'=>$lots,'grants'=>$a['grants'],'decision'=>$plan['decision']];
    }

    /** The independent plan must supply the original case identity and ACL.
     * Pure preflight, without pretending that a monetary event already exists. */
    public static function reservationAuthority(array $a,string $actor):array
    {
        if (!self::uuid($a['case_id']??null) || !is_string($a['actor_name']??null)
            || trim($a['actor_name'])==='' || !is_array($a['display']??null)
            || !is_array($a['grants']??null) || $a['grants']===[]) {
            throw new \DomainException('Missing FAC044 case identity');
        }
        // The original actor must be able to recover the immutable case
        // through the existing FAC044 ACL after an uncertain response.
        $actors=[];$access=false;
        foreach ($a['grants'] as $grant) {
            if (!is_array($grant) || !is_string($grant['actor_id']??null)
                || trim($grant['actor_id'])==='' || isset($actors[$grant['actor_id']])
                || !is_bool($grant['manage']??null) || !is_bool($grant['decide']??null))
                throw new \DomainException('Invalid FAC044 grant');
            $actors[$grant['actor_id']]=true;
            if ($grant['actor_id']===$actor && ($grant['manage']||$grant['decide'])) $access=true;
        }
        if (!$access) throw new \DomainException('Missing FAC044 actor access');
        $display=$a['display'];
        unset($display['notes']);
        $display['origin']='Canvi de curs';
        $display['kept_at_origin_cents']=0;
        $display['destination_enrollment_id']=$a['destination'];
        return $display;
    }

    /** New ordinary change only. The caller owns the outer savepoint that
     * covers this reservation, the existing transfer writer and PREPARE.
     * An already committed change must go through original-case recovery,
     * never this entry. No transaction boundary or WEB mutation here.
     */
    public function reserveBeforeTransfer(string $event,string $actor,array $approval,callable $commercialEvidence): ?string
    {
        if (getenv('SIF_ENV')!=='development' || !$this->db->inTransaction()
            || $this->db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning DEV SIF transaction required');
        $command=self::beforeTransferCommand($event,$actor,$approval);
        if ($command===null) return null;
        SensitiveDiscountPaymentFence::lockAndAssertIds($this->db,[$approval['origin'],$approval['destination']]);
        $queue=new PendingRefundCases($this->db);
        if ($queue->reservations($approval['origin'])!==[])
            throw new \DomainException('REVIEW: existing source reservation');
        // reserveDirect's generic snapshot has no destination; it cannot
        // prove the replacing course's typed ownership or operation-specific
        // release of the source obligation. Use the existing owner reserve
        // with that exact destination/event bound snapshot instead.
        $destination=$approval['destination'];$origin=$approval['origin'];
        $partition=TransitionalCourseChangeFunds::approvedPartition($approval,$event,$actor,$origin,$destination);
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($partition['input']);
        $context=['uuid_event'=>$event,'uuid_operation'=>$approval['uuid_operation'],
            'authorization_ref'=>'uc071:'.TransitionalCourseChangeEventBinding::digest($approval),
            'source_enrollment_id'=>$origin,'destination_enrollment_id'=>$destination,
            'source_idpag'=>$approval['baseline'][$origin]['idpag'],'destination_idpag'=>$approval['baseline'][$destination]['idpag']];
        $id=$queue->reserve($command['case_id'],$command['origin_key'],$actor,$command['actor_name'],
            $command['display'],$command['lots'],$command['grants'],$command['decision'],
            static function(PDO $db,int $enrollment)use($commercialEvidence,$origin,$destination,$payload,$context,$partition):array {
                if ($enrollment!==$origin) throw new \DomainException('REVIEW: surplus origin differs');
                $source=(new TransitionalEnrollmentFundSnapshot())->read($db,$enrollment,$commercialEvidence,$destination,'COURSE_CHANGE');
                TransitionalEnrollmentFundTransferGuard::assertCourseChangeBinding($source,$payload,$context);
                if (isset($partition['invoice_scope_proposal'])||isset($partition['native_surplus_scope']))
                    TransitionalCourseChangeFunds::assertScopedSurplusAttribution($partition,$source);
                return $source;
            });
        $current=$queue->reservations($approval['origin']);ksort($current,SORT_STRING);
        $expected=array_map(static fn(array $part):int=>$part['cents'],$command['lots']);
        if (!$this->db->inTransaction() || $id!==$command['case_id'] || $current!==$expected)
            throw new \DomainException('REVIEW: surplus reservation differs');
        return $id;
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }

    /** Legacy post-transfer receptor; not used by the ordinary #2112 pre-debit handoff.
     * Re-read the approved event under lock. No HTTP entry, commit or transfer. */
    public function reserve(string $event,string $actor,callable $readApproved,callable $commercialEvidence): ?string
    {
        if (getenv('SIF_ENV')!=='development' || !$this->db->inTransaction()
            || trim($actor)==='' || trim($event)==='') throw new \LogicException('Locked DEV change required');
        $a=$readApproved($this->db,$event,$actor);
        if (!$this->db->inTransaction() || ($a['event']??null)!==$event || ($a['actor']??null)!==$actor
            || ($a['approved']??null)!==true || ($a['fiscal_resolved']??null)!==true
            || !is_int($a['origin']??null) || $a['origin']<1 || !is_int($a['destination']??null)
            || $a['destination']<1 || $a['origin']===$a['destination']
            || (array_key_exists('consent',$a) && !is_bool($a['consent'])) || !is_array($a['parts']??null)) {
            throw new \DomainException('Unverified course change');
        }
        $plan=self::split($a['amounts'],$a['consent']??false);
        $lots=[];
        $sum=0;
        foreach ($a['parts'] as $lot=>$cents) {
            if (!is_int($cents) || $cents<=0) throw new \DomainException('Invalid source lot');
            $lots[$lot]=['enrollment_id'=>$a['origin'],'cents'=>$cents];
            $sum+=$cents;
        }
        if ($sum!==$plan['reserved']) throw new \DomainException('Incomplete surplus allocation');
        if (!$lots) return null;
        $display=$a['display'];
        unset($display['notes']);
        $display['origin']='Canvi de curs';
        $display['kept_at_origin_cents']=$plan['kept'];
        $display['destination_enrollment_id']=$a['destination'];
        ksort($display,SORT_STRING);
        $queue=new PendingRefundCases($this->db);
        $id=$queue->reserveDirect($a['case_id'],'CANVI:'.$event,$actor,$a['actor_name'],$display,
            $lots,$a['grants'],$plan['decision'],$commercialEvidence);
        if ($id!==$a['case_id']) throw new \DomainException('Course change case mismatch');
        // Validate the retained amount as well as the reserved lots. The caller
        // must roll back the entire change if either verification fails.
        $reader=new TransitionalEnrollmentFundSnapshot();
        $view=$queue->lockedAvailability($a['origin'],static fn(PDO $db,int $id): array=>
            $reader->read($db,$id,$commercialEvidence));
        if ($view['status']!=='CALCULATED' || $view['reserved_cents']!==$sum
            || $view['available_cents']!==$plan['kept']) throw new \DomainException('Surplus no longer available');
        return $id;
    }
}
