<?php
declare(strict_types=1);
require_once __DIR__.'/CourseCancellationSpecialistBridge.php';
require_once __DIR__.'/Cur010NativeAcademicWriter.php';

use Prisma\Sif\Service\Cur010NativeEconomics;

/** Compatibility for the historical co-located private contract tests.
 * No browser runtime constructs this adapter. The live INTRA coordinator
 * calls the same native economic owner through HMAC. */
final class CourseCancellationNativeProducer implements CourseCancellationSpecialistReservationPort
{
    private Cur010NativeEconomics $economics;
    public function __construct(private string $product,private string $actor,private array $roles)
    {$this->economics=new Cur010NativeEconomics($product,$actor);}
    public function owner():string {return $this->product;}
    public static function installed(PDO $sif,PDO $web):bool {return Cur010NativeEconomics::installed($sif,$web);}
    public static function digest(array $a):string {return Cur010NativeEconomics::digest($a);}
    public static function sameCommercialScope(array $frozen,array $current,bool $acknowledged):bool
    {return Cur010NativeEconomics::sameCommercialScope($frozen,$current,$acknowledged);}
    private function guard(Closure $fence):Closure
    {
        require_once __DIR__.'/PendingRefundInbox.php';
        return fn():bool=>$fence()===true&&PendingRefundInbox::writable($this->actor,$this->roles);
    }
    public function read(PDO $sif,PDO $web,array $b,Closure $fence):array
    {return $this->economics->read($sif,$web,$b,$this->guard($fence));}
    public function step(PDO $sif,PDO $web,array $b,string $phase,string $proofHash,Closure $fence):void
    {
        $guard=$this->guard($fence);
        if ($phase==='ECONOMIC_READY') {$this->economics->approve($sif,$web,$b,$proofHash,$guard);return;}
        if ($phase!=='ACADEMIC_READY') throw new DomainException('CUR010 invalid native phase',409);
        $a=$this->economics->academicApproval($sif,$web,$b,$proofHash,$guard);
        $academic=Cur010NativeAcademicWriter::apply($web,$a,$a['scope'],$guard);
        $this->economics->recordAcademic($sif,$web,$b,$a['decision_hash'],$academic,$guard);
    }
    public function readReservationApproval(PDO $sif,PDO $web,array $b,array $native,Closure $fence):array
    {return $this->economics->readReservationApproval($sif,$web,$b,$native,$this->guard($fence));}
}
