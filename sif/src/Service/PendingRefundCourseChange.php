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
            'decisio-pendent'=>$surplus>0 && $refund===0,
            'devolucio-total'=>$surplus>0 && $refund===$surplus,
            'devolucio-parcial'=>$refund>0 && $refund<$surplus,
            default=>false,
        };
        if (!$valid) throw new \DomainException('Invalid surplus disposition');
        $decision=$treatment==='decisio-pendent';
        $reserved=$decision?$surplus:$refund;
        return ['decision'=>$decision,'reserved'=>$reserved,'kept'=>max(0,$surplus)-$reserved];
    }

    /** Re-read the approved event under lock. No HTTP entry, commit or transfer. */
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
