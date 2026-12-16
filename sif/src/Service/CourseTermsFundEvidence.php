<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** #2179 consumes the read-only #2182 snapshot. No transfer or debit authority. */
final class CourseTermsFundEvidence
{
    public static function supported(array $providers): bool
    {
        return class_exists(TransitionalEnrollmentFundSnapshot::class)
            && class_exists(TransitionalEnrollmentCommercialEvidence::class)
            && ($providers['protection']??null) instanceof \Closure
            && self::ownershipProvider($providers) !== null;
    }


    /**
     * Private server composition, shared with #2182. The receipt reader is
     * independent of the student, current payer profile, OTP and debt assignment.
     * It must read an approved, non-revoked receipt for this exact lot/root
     * under the caller's locks. The consent reader must independently establish
     * the destination's owner and consent for this exact source/target and lot.
     * Neither callback may authorize a payment, mutate funds or commit.
     *
     * Legacy ownership callback remains available for existing compositions;
     * do not combine it with the split-source contract.
     */
    public static function ownershipProvider(array $providers): ?\Closure
    {
        $split=array_key_exists('ownership_receipt',$providers)
            ||array_key_exists('destination_consent',$providers);
        if (!$split) return ($providers['ownership']??null) instanceof \Closure
            ?$providers['ownership']:null;
        if (array_key_exists('ownership',$providers)
            ||!($providers['ownership_receipt']??null) instanceof \Closure
            ||!($providers['destination_consent']??null) instanceof \Closure) return null;
        $receipt=$providers['ownership_receipt'];
        $consent=$providers['destination_consent'];
        return static function(PDO $sif,PDO $web,string $lot,array $root,array $source,?array $target) use ($receipt,$consent):array {
            self::assertOwnershipScope($sif,$web);
            if (!class_exists(TransitionalEnrollmentCommercialEvidence::class)) return [];
            $proof=$receipt($sif,$web,$lot,$root,$source);
            self::assertOwnershipScope($sif,$web);
            if (!is_array($proof)) return [];
            // A receipt cannot smuggle destination consent or override it.
            $destinationFields=['destination_enrollment_id','destination_idpag','destination_owner_key',
                'consent_verified','consent_ref','consent_lot_uuid','consent_cents'];
            foreach ($destinationFields as $field) if (array_key_exists($field,$proof)) return [];
            $owner=TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$proof);
            if ($owner===null) return [];
            // Only the shared opaque evidence fields leave the private reader.
            $proof=array_intersect_key($proof,array_flip(['verified','evidence_source','evidence_ref',
                'lot_uuid','root_movement_uuid','uuid_payment','uuid_factura','line_id',
                'root_enrollment_id','current_enrollment_id','current_idpag','remaining_cents','owner_key']));
            if ($target===null) return $proof;
            $approval=$consent($sif,$web,$lot,$root,$source,$target,$owner);
            self::assertOwnershipScope($sif,$web);
            if (!is_array($approval)) return [];
            // Consent must be bound to the same current receipt, not just
            // the payer or destination; never allow it to replace root evidence.
            foreach (['lot_uuid','root_movement_uuid','uuid_payment','uuid_factura','line_id',
                'root_enrollment_id','current_enrollment_id','current_idpag','remaining_cents','owner_key'] as $field) {
                if (!array_key_exists($field,$approval)||$approval[$field]!==$proof[$field]) return [];
            }
            if (($approval['consent_ref']??null)===($proof['evidence_ref']??null)) return [];
            foreach ($destinationFields as $field) {
                if (!array_key_exists($field,$approval)) return [];
                $proof[$field]=$approval[$field];
            }
            // Reuse the shared verifier for the exact target, owner and amount.
            return TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,$target,$proof)===$owner
                ?$proof:[];
        };
    }

    private static function assertOwnershipScope(PDO $sif,PDO $web):void
    {
        if (getenv('SIF_ENV')!=='development'||$sif===$web||!$sif->inTransaction()||!$web->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Locked separate DEV evidence transactions required');
        }
    }

    public static function read(PDO $sif,PDO $web,array $row,array $providers,array $proof): array
    {
        if (!self::supported($providers)||$web===$sif||!$web->inTransaction()||!$sif->inTransaction()
            || ($row['TIPUS_INSC']??null)!=='I'||(int)$row['IDPAG']<=0) throw new \DomainException('REVIEW');
        $evidence=new TransitionalEnrollmentCommercialEvidence($web,$providers['protection'],
            self::ownershipProvider($providers)??throw new \LogicException('Missing ownership provider'));
        $view=(new TransitionalEnrollmentFundSnapshot())->read($sif,(int)$row['ID'],$evidence);
        if (!$web->inTransaction()||!$sif->inTransaction()) throw new \LogicException('Lost transaction');
        return self::bind($proof,$view,TransitionalCourseTerms::cents((string)$row['PAGAMENT']),
            TransitionalCourseTerms::cents((string)$row['A_PAGAR']));
    }

    public static function bind(array $proof,array $view,int $paid,int $price): array
    {
        if ($paid<0||$price<0||($view['ledger_cents']??null)!==$paid||($view['web_cents']??null)!==$paid
            || ($view['protected_cents']??null)!==$price || ($view['receipts_verified']??null)!==true
            || ($view['owner_verified']??null)!==true) throw new \DomainException('REVIEW');
        foreach (['confirmed_cents'=>$paid,'protected_cents'=>$price,'receipts_verified'=>true,'owner_verified'=>true] as $k=>$v) {
            if (array_key_exists($k,$proof)&&$proof[$k]!==$v) throw new \DomainException('REVIEW');
            $proof[$k]=$v;
        }
        return $proof;
    }

    /** Explicit opt-in for the existing terms authority, preserving its authorization checks. */
    public static function decorate(array $providers): \Closure
    {
        if (!self::supported($providers)) throw new \LogicException('Missing shared funds evidence');
        return static function(PDO $sif,PDO $web,string $actor,array $context,array $row,array $command) use ($providers): array {
            $proof=($providers['funds'])($sif,$web,$actor,$context,$row,$command);
            return self::read($sif,$web,$row,$providers,$proof);
        };
    }
}
