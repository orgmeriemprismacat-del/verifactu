<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\GiftRedemptionEvidenceReader;

/** Selected-member wallet only. Shared receipts are not fungible family cash.
 * This reader is never a transfer, reservation or refund approval. */
final class StudentWalletFamilyEvidence
{
    /** Discovery precedes any WEB row lock so all family FLOW locks can be
     * acquired in numerical order. Repeat under the owning transactions. */
    public static function discover(PDO $web,int $id,string $dni):?array
    {
        $lock=$web->inTransaction()?' FOR SHARE':'';
        $q=$web->prepare('SELECT ID,IDPAG,TIPUS_INSC,TIPUS_DESC,`ANY`,MES,CURS
            FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ?'.$lock);
        if (!$q->execute([$id,$dni])||count($rows=$q->fetchAll(PDO::FETCH_ASSOC))!==1)
            throw new \DomainException('Selected enrollment changed');
        $row=$rows[0];
        $q=$web->prepare('SELECT g.ID FROM regal g JOIN inscripcions i ON i.ID=g.USAT
            WHERE i.IDPAG=? LIMIT 2'.$lock);
        if (!$q->execute([$row['IDPAG']])) throw new \RuntimeException('Gift association unavailable');
        $owner=self::classify($row['TIPUS_INSC'],$row['TIPUS_DESC'],$q->fetchAll(PDO::FETCH_COLUMN)!==[]);
        if ($owner===null) return null;
        return CourseCancellationSpecialistLease::load($web,['enrollment_id'=>$id,'owner'=>$owner,
            'edition_id'=>sprintf('%s:%02d:%s',$row['ANY'],(int)$row['MES'],$row['CURS'])]);
    }

    public static function classify(mixed $type,mixed $discount,bool $gift):?string
    {
        $owners=[];
        if ($type==='P') $owners[]='PACK';
        if ($type==='G') $owners[]='GRUP';
        if ((string)$discount==='4') $owners[]='USOC';
        if ($type==='R'||$gift) $owners[]='REGAL';
        if (count($owners)>1) throw new \DomainException('Ambiguous wallet owner');
        return $owners[0]??null;
    }

    public static function baselineFamily(?array $scope):array
    {
        if ($scope===null || $scope['owner']==='REGAL'
            || ($scope['owner']==='USOC'&&$scope['members'][$scope['enrollment_id']]['usoc_model']==='AFFILIATE_DISCOUNT'))
            return [];
        $id=$scope['enrollment_id'];
        return [$id=>RefundRegistrationSharedFamily::normalize(['owner'=>$scope['owner'],
            'members'=>array_column($scope['members'],'edition','id')],$id)];
    }

    /** Gift entitlement does not establish a cash balance for its holder.
     * No gift identity, buyer or purchase amount is returned. */
    public static function gift(PDO $sif,PDO $web,array $scope):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        CourseCancellationSpecialistLease::assertIdlePay($sif,$scope);
        $id=$scope['enrollment_id'];
        return (new GiftRedemptionEvidenceReader())->read($web,$sif,$id,$scope['gift_id'])
            ===GiftRedemptionEvidenceReader::VERIFIED
            ?StudentWalletSummary::giftEntitlement($id):StudentWalletSummary::review($id);
    }

    /** Current source obligation and direct member roots under the same
     * transactions/fence. Independent evidence is still mandatory. */
    public static function evidence(PDO $web,array $providers,array $scope):\Closure
    {
        $protect=$providers['protection']??null;
        if (!$protect instanceof \Closure) throw new \LogicException('Wallet protection provider unavailable');
        return static function(PDO $sif,int $id,array $roots,?int $destination=null)use($web,$protect,$scope):array {
            if ($destination!==null||$scope['enrollment_id']!==$id
                ||!in_array($scope['owner'],['PACK','GRUP','USOC'],true))
                throw new \DomainException('Shared wallet is not a debit permit');
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            $sessions=PendingRefundRegistration::devSessionIdentity($sif,$web);
            $member=$scope['members'][$id];
            $q=$web->prepare('SELECT `INSC CURS` FROM inscripcions WHERE ID=? FOR UPDATE');
            if (!$q->execute([$id])||count($states=$q->fetchAll(PDO::FETCH_COLUMN))!==1)
                throw new \DomainException('Wallet member state unavailable');
            $source=['enrollment_id'=>$id,'idpag'=>$scope['idpag'],'state'=>(string)$states[0],
                'payment_cents'=>$member['payment_cents'],'price_cents'=>$member['price_cents']];
            // USOC entity funding and student cash are separate. Do not treat
            // any entity funding as a student residual, even if WEB is mixed.
            if ($scope['owner']==='USOC') {
                $case=(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new \Prisma\Sif\Domain\UuidGenerator()))
                    ->findByInscriptionAndIdpag($sif,$id,$scope['idpag'],true);
                if (!is_array($case)
                    || self::cents($case['STUDENT_AMOUNT']??null)!==$source['price_cents'])
                    throw new \DomainException('USOC student obligation differs');
            }
            $proof=$protect($sif,$web,$source);
            $protected=TransitionalEnrollmentCommercialEvidence::protectedAmount($source,is_array($proof)?$proof:[]);
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$sessions);
            $verified=[];
            foreach ($roots as $lot=>$root) {
                $owner=CourseCancellationSpecialistFac044::verifiedReceiptOwner($sif,$web,$scope,$lot,$root);
                $verified[$lot]=CourseReceiptOwnershipJournal::sha($owner['certificate_fingerprint']??null);
            }
            PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$sessions);
            return ['web_cents'=>$source['payment_cents'],'protected_cents'=>$protected,'verified_lots'=>$verified];
        };
    }

    private static function cents(mixed $value):?int
    {
        if ((!is_string($value)&&!is_int($value))||preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$value,$m)!==1)
            return null;
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }
}
