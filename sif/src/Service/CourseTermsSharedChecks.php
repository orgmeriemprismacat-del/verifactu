<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\TransitionalEnrollmentFundAvailability as Availability;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** #2006 consumer. Caller already owns the CURS advisory lock and enrollment flow lock. */
final class CourseTermsSharedChecks
{
    public static function verify(PDO $sif, array $row, array $funds): int
    {
        $id=(int)($row['ID']??0);
        $idpag=(int)($row['IDPAG']??0);
        if (!$sif->inTransaction() || $id<=0 || $idpag<=0 || ($row['TIPUS_INSC']??null)!=='I') {
            throw new \DomainException('REVIEW');
        }
        if (getenv('SIF_ENV')!=='development' || getenv('SIF_COURSE_TERMS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || !class_exists(PendingRefundCases::class) || !class_exists(Availability::class)) {
            throw new \LogicException('Course terms dependencies unavailable');
        }

        // Reuse the checkout guard. Missing notifications must be checked across old
        // IDPAGs of this enrollment and other CURS sources sharing the current IDPAG.
        (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($sif,$id,$idpag);
        $intents=new RedsysPaymentIntentRepository();
        if ($intents->findUnnotifiedBySource($sif,'CURS',(string)$id,true,null,true)!==[]
            || $intents->findUnnotifiedByIdpag($sif,'CURS',$idpag,true,true)!==[]) {
            throw new \DomainException('REVIEW');
        }

        $lots=(new PendingRefundCases($sif))->reservations($id);
        $ledger=(new EnrollmentFundMovementRepository(new UuidGenerator()))
            ->availableAmountForInscription($sif,$id,true);
        if (!$sif->inTransaction()) throw new \LogicException('Lost course terms lock');
        return self::reconcile($funds,$lots,TransitionalCourseTerms::cents($ledger),
            TransitionalCourseTerms::cents((string)$row['PAGAMENT']));
    }

    /** Only reconciled receipts are returned. This never grants a right to spend an excess. */
    public static function reconcile(array $funds,array $lots,int $ledger,int $web): int
    {
        if (($funds['confirmed_cents']??null)!==$ledger || $ledger<0 || $web<0
            || !is_int($funds['protected_cents']??null) || $funds['protected_cents']<0
            || (array_key_exists('reservations_clear',$funds) && $funds['reservations_clear']!==true)) {
            throw new \DomainException('REVIEW');
        }
        $reserved=0;
        foreach ($lots as $cents) {
            if (!is_int($cents) || $cents<=0 || $cents>PHP_INT_MAX-$reserved) {
                throw new \DomainException('REVIEW');
            }
            $reserved+=$cents;
        }
        $view=Availability::calculate($ledger,$web,$funds['protected_cents'],$reserved,
            ($funds['receipts_verified']??null)===true,($funds['owner_verified']??null)===true);
        if (($view['status']??null)!=='CALCULATED' || ($view['held_cents']??null)!==$ledger
            || ($view['reserved_cents']??null)!==0 || $reserved!==0) throw new \DomainException('REVIEW');
        return $ledger;
    }
}
