<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** The shared native owner gains protected retain/split only when the hosting
 * owner provisions both independent current proof readers. No inferred
 * agreement, default proof, or new authorization/ledger. */
final class NativeProtectedRefundProjectionOwner extends NativeCourseCancellationProjectionOwner
    implements PendingRefundRetentionEvidenceProvider
{
    public function __construct(array $config,array $writer,\Closure $coverage,
        ?\Closure $cancellationProtection,?\Closure $cancellationReceiptApproval,
        private \Closure $retentionProof,private \Closure $retentionReceipt)
    {
        parent::__construct($config,$writer,$coverage,$cancellationProtection,$cancellationReceiptApproval);
    }

    private function scope(PDO $sif,PDO $web,array $source):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $lease=[$source['enrollment_id']=>['idpag'=>$source['idpag'],'before_cents'=>$source['payment_cents']]];
        if (!$this->held($sif,$web,$lease))
            throw new \DomainException('FAC044 independent retention lease unavailable');
        return $lease;
    }

    public function retentionProtection(PDO $sif,PDO $web,array $source,array $scope):array
    {
        $lease=$this->scope($sif,$web,$source);
        if (TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$source['enrollment_id'])!==$source)
            throw new \DomainException('FAC044 retention source changed');
        $proof=($this->retentionProof)($sif,$web,$source,$scope);
        $this->scope($sif,$web,$source);
        if (!$this->held($sif,$web,$lease))
            throw new \DomainException('FAC044 retention lease lost after proof');
        return self::validateProof($source,$scope,$proof);
    }

    public static function validateProof(array $source,array $scope,mixed $proof):array
    {
        $proof=PendingRefundCases::assertRetentionProof($scope,$source,$proof);
        $before=$scope['before']??null;$after=$scope['after']??null;
        if (!is_array($before)||!is_array($after)||$before===[] || array_keys($before)!==array_keys($after))
            throw new \DomainException('FAC044 retention allocation differs');
        $retained=0;
        foreach ($before as $lot=>$n) {
            if (!CourseReceiptOwnershipJournal::uuid($lot)||!is_int($n)||$n<=0
                || !is_int($after[$lot])||$after[$lot]<0||$after[$lot]>$n||$n-$after[$lot]>999999999999-$retained)
                throw new \DomainException('FAC044 invalid retention allocation');
            $retained+=$n-$after[$lot];
        }
        if ($retained<=0 || TransitionalEnrollmentCommercialEvidence::protectedAmount($source,$proof)!==$retained)
            throw new \DomainException('FAC044 independently approved protection differs');
        return $proof;
    }

    public function retentionReceiptApproval(PDO $sif,PDO $web,array $receiptScope):bool
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $id=$receiptScope['current_enrollment_id']??null;
        if (!is_int($id)||$id<1) return false;
        $row=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
        if (($receiptScope['current_idpag']??null)!==$row['idpag']) return false;
        $lease=$this->scope($sif,$web,$row);
        $ok=($this->retentionReceipt)($sif,$web,$receiptScope);
        $this->scope($sif,$web,$row);
        return $ok===true && $this->held($sif,$web,$lease);
    }
}
