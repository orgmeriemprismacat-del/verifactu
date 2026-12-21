<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** Additive capability of the existing deployment-owned continuous fence,
 * implemented by the canonical CUR010/UC006 owner. Never source evidence
 * from the requesting browser or create a substitute manifest/journal. */
interface PendingRefundCourseCancellationHandoffProvider
{
    /** Exact persisted #2193 manifest + child key + UC006 request/academic
     * event + immutable UC006 decision hash + approved FAC044 disposition, including current grants. */
    public function readCommittedCourseCancellation(PDO $sif,PDO $web,string $event,string $edition,
        int $enrollment,string $actor):array;
    public function courseCancellationProtection(PDO $sif,PDO $web,array $source,string $event,string $actor):array;
    public function courseCancellationReceiptApproval(PDO $sif,PDO $web,array $scope,string $event,string $actor):bool;
}
