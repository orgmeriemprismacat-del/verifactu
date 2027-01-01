<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Composition for the ordinary UC071 owner only. Consume the explicit
 * obligation and receipt approvals inside the same two-signature envelope.
 * The canonical #2179 reader still obtains and verifies the real receipt
 * before invoking our callback. This is not a second owner/ledger reader. */
final class TransitionalCourseChangeApprovedEvidence
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new \DomainException('REVIEW: independent original obligation/receipt evidence missing');
    }

    private static function sha(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1; }

    /** Domain separate from the event/command hash. Only hashes of canonical
     * receipt scopes are stored in the signed original plan, not payer PII. */
    public static function fingerprint(array $scope):string
    {
        return TransitionalCourseChangeEventBinding::digest(['schema'=>'UC071_RECEIPT_APPROVAL_SCOPE_V1','scope'=>$scope]);
    }

    public static function assertEnvelope(array $a,int $sourcePrice):void
    {
        $origin=$a['origin']??null;$baseline=$a['baseline'][$origin]??null;
        $amount=$a['amounts']['paid']??null;$state=$a['academic']['source_state']??null;
        $obligation=$a['commercial_protection']??null;$receipts=$a['receipt_scope_sha256']??null;
        $parts=$a['parts']??null;$reserve=$a['reserve_parts']??[];
        self::check(is_int($origin)&&$origin>0&&is_array($baseline)&&is_int($baseline['idpag']??null)
            &&is_int($amount)&&$amount>0&&$sourcePrice>0&&in_array($state,['0','1'],true)
            &&is_array($obligation)&&count($obligation)===7&&is_array($receipts)&&is_array($parts)&&is_array($reserve));
        $source=['enrollment_id'=>$origin,'idpag'=>$baseline['idpag'],'state'=>$state,
            'price_cents'=>$sourcePrice,'payment_cents'=>$amount];
        self::check(TransitionalEnrollmentCommercialEvidence::protectedAmount($source,$obligation)===$sourcePrice);
        $lots=$parts;
        foreach ($lots as $cents) self::check(is_int($cents)&&$cents>0&&$cents<=$amount);
        foreach ($reserve as $lot=>$cents) {
            self::check(is_int($cents)&&$cents>0&&$cents<=$amount);
            $lots[$lot]=($lots[$lot]??0)+$cents;
        }
        self::check($lots!==[]&&count($lots)<=256&&count($receipts)===count($lots)
            &&array_diff_key($receipts,$lots)===[]&&array_diff_key($lots,$receipts)===[]);
        foreach ($receipts as $lot=>$digest)
            self::check(is_string($lot)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$lot)===1
                &&self::sha($digest)&&is_int($lots[$lot])&&$lots[$lot]>0);
        self::check(array_sum($lots)===$amount);
    }

    /** The existing shared canonical receipt reader calls this only after
     * rechecking the immutable charge certificate and current allocation.
     * Match the exact independently attested scope including the economic
     * owner, original IDPAG, certificate, coverage and current remaining cents. */
    public static function approvesReceipt(array $a,array $scope):bool
    {
        try {
            $lot=$scope['lot_uuid']??null;$origin=$a['origin']??null;
            if (!is_string($lot)||!self::sha($a['receipt_scope_sha256'][$lot]??null)
                ||($scope['current_enrollment_id']??null)!==$origin
                ||($scope['current_idpag']??null)!==($a['baseline'][$origin]['idpag']??null)
                ||($scope['verified']??null)!==true||!self::sha($scope['owner_key']??null))
                return false;
            $part=$a['parts'][$lot]??0;$reserved=$a['reserve_parts'][$lot]??0;
            if (!is_int($part)||!is_int($reserved)||$part<0||$reserved<0||$part+$reserved<=0
                ||($scope['remaining_cents']??null)!==$part+$reserved
                ||(isset($a['roots'][$lot])&&$a['roots'][$lot]!==($scope['root_movement_uuid']??null))) return false;
            return hash_equals($a['receipt_scope_sha256'][$lot],self::fingerprint($scope));
        } catch (\Throwable) {return false;}
    }

    /** read is provided only by OriginalApproval::withCurrent, whose stable
     * lock and independent RSA verification remain in force for all sessions. */
    public static function providers(\Closure $read,string $key,string $actor):array
    {
        $current=static function(PDO $sif,PDO $web)use($read,$key,$actor):array {
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            $a=$read($sif,$web,$key,$actor);
            self::check(is_array($a)&&($a['operation_key']??null)===$key&&($a['actor']??null)===$actor);
            return $a;
        };
        return [
            'protection'=>static function(PDO $sif,PDO $web,array $source)use($current):array {
                $a=$current($sif,$web);
                $proof=$a['commercial_protection']??null;
                self::check(is_array($proof)&&($source['enrollment_id']??null)===$a['origin']
                    &&($source['idpag']??null)===$a['baseline'][$a['origin']]['idpag']
                    &&($source['payment_cents']??null)===$a['amounts']['paid']
                    &&is_int($source['price_cents']??null)&&$source['price_cents']>0
                    &&TransitionalEnrollmentCommercialEvidence::protectedAmount($source,$proof)===$source['price_cents']);
                return $proof;
            },
            'ownership_receipt_approval'=>static fn(PDO $sif,PDO $web,array $scope):bool=>
                self::approvesReceipt($current($sif,$web),$scope),
            // Accounting is independently certified by its canonical reader;
            // this original also binds the exact certificate, owner and lot.
            'ownership_accounting_receipt_approval'=>static fn(PDO $sif,PDO $web,array $scope):bool=>
                is_array($scope['accounting_certificate']??null)
                &&self::approvesReceipt($current($sif,$web),$scope),
        ];
    }
}
