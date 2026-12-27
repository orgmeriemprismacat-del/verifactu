<?php
declare(strict_types=1);
require_once __DIR__.'/CourseCancellationCommercialOwner.php';

use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\GiftRedemptionEvidenceReader;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\CourseCancellationOperationSummary;
use Prisma\Sif\Service\CourseCancellationSpecialistLease;
use Prisma\Sif\Service\CourseCancellationSpecialistFac044;

/**
 * Private native owner contract. A provider must read its own durable
 * approvals, economic and academic journals, and native PAY fence.
 * Do not implement this interface with HTTP input, inferred WEB payment,
 * an unverified execution response, or a generic UC006 fallback.
 * The provider owns its transactions, grants and external side effects.
 */
interface CourseCancellationSpecialistPort
{
    public function owner():string;
    public function read(PDO $sif,PDO $web,array $binding,Closure $assertFence):array;
    public function step(PDO $sif,PDO $web,array $binding,string $phase,string $proofHash,Closure $assertFence):void;
}

/** The same native authority provides the durable economic approval under
 * the supplied transactions. FAC044 independently reconciles the receipts,
 * writes the disjoint holds and persists the original child ACK. */
interface CourseCancellationSpecialistReservationPort extends CourseCancellationSpecialistPort
{
    public function readReservationApproval(PDO $sif,PDO $web,array $binding,array $native,Closure $assertFence):array;
}

/** Binds native specialist work to the original persisted CUR010 child. */
final class CourseCancellationSpecialistBridge
{
    public const OWNERS=['PACK','GRUP','USOC','REGAL'];
    public const PHASES=['ECONOMIC_READY','ACADEMIC_READY','FAC044_READY'];
    private array $owners=[];
    public function __construct(array $owners=[])
    {
        foreach ($owners as $port) {
            if (!$port instanceof CourseCancellationSpecialistPort || !in_array($port->owner(),self::OWNERS,true)
                || isset($this->owners[$port->owner()])) throw new DomainException('CUR010 invalid or duplicate specialist provider');
            $this->owners[$port->owner()]=$port;
        }
    }

    /** Refuse a new mixed cancellation before a durable root is allocated
     * when a required provider is not installed. Existing roots remain
     * recoverable using the original identity; no automatic migration. */
    public static function missingOwners(array $manifest,?self $registry):array
    {
        $missing=[];
        foreach ($manifest['children'] as $child) {
            $owner=$child['commercial_owner']??null;
            if ($owner==='ORDINARY') continue;
            if (!is_string($owner) || !in_array($owner,self::OWNERS,true)) {
                $missing['REVIEW']=true;continue;
            }
            if ($registry===null || !isset($registry->owners[$owner])
                || !$registry->owners[$owner] instanceof CourseCancellationSpecialistReservationPort) $missing[$owner]=true;
        }
        $result=array_keys($missing);sort($result,SORT_STRING);
        return $result;
    }

    /** Historical co-located contract adapter. The live INTRA runtime uses
     * the economic API; there is a single SIF receipt verifier. */
    public static function binding(array $m,array $child):array
    {return \Prisma\Sif\Service\Cur010NativeEconomics::binding($m,$child);}
    public static function validateNative(array $binding,array $native):array
    {return \Prisma\Sif\Service\Cur010NativeEconomics::validateNative($binding,$native);}

    private function guard(Closure $fence):void
    {if (getenv('SIF_ENV')!=='development' || $fence()!==true) throw new DomainException('CUR010 specialist lease unavailable');}

    private static function webRow(PDO $web,array $b):array
    {
        [$y,$m,$c]=explode(':',$b['edition_id'],3);
        $q=$web->prepare("SELECT i.ID,i.IDPAG,i.TIPUS_INSC,i.TIPUS_DESC,i.USOC_PAYMENT_MODEL,i.GENERAT,i.CORREU,i.OBSERVACIONS,
            i.`INSC CURS` AS state,i.PERENNE,i.QUI_BAIXA,i.MOTIU_BAIXA,
            (SELECT COUNT(*) FROM inscripcions o WHERE o.IDPAG=i.IDPAG) AS members,
            (SELECT COUNT(*) FROM regal g WHERE g.USAT=i.ID) AS gifts
            FROM inscripcions i WHERE i.ID=? AND i.`ANY`=? AND i.MES=? AND i.CURS=?"
            .($web->inTransaction()?' FOR SHARE':''));
        $q->execute([$b['enrollment_id'],$y,$m,$c]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || (int)$rows[0]['ID']!==$b['enrollment_id'] || !in_array($rows[0]['state'],['0','X'],true)
            || CourseCancellationCommercialOwner::specialist($rows[0])!==$b['owner']
            || in_array((string)$rows[0]['GENERAT'],['1','2'],true))
            throw new DomainException('CUR010 specialist original WEB enrollment changed');
        return $rows[0];
    }

    public static function completed(array $b,array $child,array $native,array $ack,array $row):array
    {return \Prisma\Sif\Service\Cur010NativeEconomics::completed($b,$child,$native,$ack,$row);}

    public function facts(PDO $sif,PDO $web,array $m,array $child,Closure $fence):array
    {
        $this->guard($fence);$b=self::binding($m,$child);$port=$this->owners[$b['owner']]??null;
        if (!$port instanceof CourseCancellationSpecialistReservationPort)
            return $child+['specialist'=>$b['owner'],'pay'=>'UNKNOWN','handoff'=>'UNKNOWN','academic'=>'UNKNOWN','reservation'=>'UNKNOWN'];
        return (new \Prisma\Sif\Service\Cur010NativeEconomics($b['owner'],$b['actor']))
            ->facts($sif,$web,$m,$child,$fence,$port,self::webRow(...));
    }

    public function step(PDO $sif,PDO $web,array $m,array $child,array $action,Closure $fence):void
    {
        $this->guard($fence);$b=self::binding($m,$child);
        if ($sif->inTransaction() || $web->inTransaction()) throw new DomainException('CUR010 specialist execution transaction unavailable');
        CourseCancellationSpecialistLease::run($sif,$web,$b,$fence,function(Closure $wholeFence,array $scope)use($sif,$web,$m,$child,$action,$b):void {
            $facts=$this->facts($sif,$web,$m,$child,$wholeFence);
            if (($action['owner']??null)!==$b['owner'] || ($action['enrollment_id']??null)!==$b['enrollment_id']
                || ($action['phase']??null)!==($facts['specialist_phase']??null)
                || ($action['proof_hash']??null)!==($facts['specialist_proof_hash']??null)
                || !in_array($action['phase']??null,self::PHASES,true))
                throw new DomainException('CUR010 specialist phase changed');
            $port=$this->owners[$b['owner']];
            if ($action['phase']==='FAC044_READY') {
                if (!$port instanceof CourseCancellationSpecialistReservationPort)
                    throw new DomainException('CUR010 specialist FAC044 approval owner unavailable');
                $native=self::validateNative($b,$port->read($sif,$web,$b,$wholeFence));
                if ($native['phase']!=='FAC044_READY' || $native['proof_hash']!==$action['proof_hash'])
                    throw new DomainException('CUR010 specialist approval changed');
                CourseCancellationSpecialistFac044::execute($sif,$web,$b,$scope,$native,$port->readReservationApproval(...),$wholeFence);
            } else {
                if (!$port instanceof CourseCancellationSpecialistReservationPort)
                    throw new DomainException('CUR010 specialist reservation owner unavailable');
                $port->step($sif,$web,$b,$action['phase'],$action['proof_hash'],$wholeFence);
            }
            $this->guard($wholeFence);
            if ($sif->inTransaction() || $web->inTransaction()) throw new DomainException('CUR010 specialist owner left transaction open');
            // Coordinator reads the canonical outcome again. No effect response
            // is ever converted to terminal or repeated after unknown outcome.
        });
    }
}

