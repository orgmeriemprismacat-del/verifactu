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
     * the destination's owner and consent for this exact source/target and lot
     * in the legacy consent-bound composition. The private course-change
     * composition instead carries the original economic owner to the new
     * enrollment; it does not request, consume or manufacture consent.
     * Neither callback may authorize a payment, mutate funds or commit.
     *
     * Legacy ownership callback remains available for existing compositions;
     * do not combine it with the split-source contract.
     */
    public static function ownershipProvider(array $providers): ?\Closure
    {
        // FAC044 only needs the original receipt owner. Explicitly allow
        // canonical receipt-only composition without inventing a consent
        // source. It cannot verify a transfer, even if a caller supplies a
        // destination. Preserve the existing full-composition requirements.
        // Explicit private opt-in for #2112 only. The original owner follows
        // each CHARGE lot; a new enrollment is not a new economic owner.
        // Never reinterpret FAC044 receipt-only or legacy consent contracts.
        $courseChange=array_key_exists('ownership_course_change',$providers);
        if ($courseChange&&($providers['ownership_course_change']!==true
            ||!($providers['ownership_receipt_approval']??null) instanceof \Closure
            ||array_key_exists('ownership_receipt_only',$providers)
            ||array_key_exists('ownership',$providers)
            ||array_key_exists('ownership_receipt',$providers)
            ||array_key_exists('destination_consent',$providers)
            ||array_key_exists('destination_consent_service',$providers))) return null;
        $receiptOnly=array_key_exists('ownership_receipt_only',$providers);
        if ($receiptOnly&&($providers['ownership_receipt_only']!==true
            ||!($providers['ownership_receipt_approval']??null) instanceof \Closure
            ||array_key_exists('ownership',$providers)
            ||array_key_exists('ownership_receipt',$providers)
            ||array_key_exists('destination_consent',$providers)
            ||array_key_exists('destination_consent_service',$providers))) return null;
        // Use the very same consent service for capture and for the shared
        // engine's read. Do not allow a private configuration to mix a
        // managed journal with a different destination consent callback.
        if (array_key_exists('destination_consent_service',$providers)) {
            if (array_key_exists('destination_consent',$providers)
                ||!($providers['destination_consent_service'] instanceof CourseDestinationConsent)
                ||!($providers['ownership_receipt_approval']??null) instanceof \Closure) return null;
            $providers['destination_consent']=$providers['destination_consent_service']->provider();
        }
        $canonical=array_key_exists('ownership_receipt_approval',$providers);
        // Independent, server-composed accounting authority. Never interpret
        // a generic/provider callback or the student's payer declaration as
        // approval of a bank transfer or migrated receipt.
        $accountingConfigured=array_key_exists('ownership_accounting_receipt_approval',$providers);
        if ($accountingConfigured&&(!$canonical||!($providers['ownership_accounting_receipt_approval'] instanceof \Closure))) return null;
        $split=$canonical||array_key_exists('ownership_receipt',$providers)
            ||array_key_exists('destination_consent',$providers);
        if (!$split) return ($providers['ownership']??null) instanceof \Closure
            ?$providers['ownership']:null;
        if (array_key_exists('ownership',$providers)
            ||(!$receiptOnly&&!$courseChange&&!($providers['destination_consent']??null) instanceof \Closure)) return null;
        if ($canonical) {
            // Explicit composition of the existing UC090 receipt reader;
            // never silently replace a caller's other evidence source.
            if (array_key_exists('ownership_receipt',$providers)
                ||!($providers['ownership_receipt_approval']??null) instanceof \Closure) return null;
            $receipt=self::verifiedReceiptReader($providers['ownership_receipt_approval'],!$receiptOnly&&!$courseChange,
                $providers['ownership_accounting_receipt_approval']??null);
        } else {
            if (!($providers['ownership_receipt']??null) instanceof \Closure) return null;
            $receipt=$providers['ownership_receipt'];
        }
        $consent=$providers['destination_consent']??null;
        return static function(PDO $sif,PDO $web,string $lot,array $root,array $source,?array $target) use ($receipt,$consent,$canonical,$receiptOnly,$courseChange):array {
            self::assertOwnershipScope($sif,$web);
            if ($receiptOnly&&$target!==null) return [];
            if (!class_exists(TransitionalEnrollmentCommercialEvidence::class)) return [];
            try {
                $proof=$receipt($sif,$web,$lot,$root,$source);
            } finally {
                self::assertOwnershipScope($sif,$web);
            }
            if (!is_array($proof)) return [];
            // A receipt cannot smuggle destination consent or override it.
            $destinationFields=['destination_enrollment_id','destination_idpag','destination_owner_key',
                'consent_verified','consent_ref','consent_lot_uuid','consent_cents'];
            foreach ($destinationFields as $field) if (array_key_exists($field,$proof)) return [];
            $owner=TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$proof);
            if ($owner===null) return [];
            $private=$canonical?($proof['_private_receipt']??null):null;
            // Only the shared opaque evidence fields leave the private reader.
            $proof=array_intersect_key($proof,array_flip(['verified','evidence_source','evidence_ref',
                'lot_uuid','root_movement_uuid','uuid_payment','uuid_factura','line_id',
                'root_enrollment_id','current_enrollment_id','current_idpag','remaining_cents','owner_key']));
            if ($target===null) return $proof;
            if ($courseChange) {
                // Bind the intended destination without replacing the original
                // receipt owner. The shared #2182 course-change verifier must
                // validate the destination under lock and preserve this owner
                // in the writer; old consent-bound verifiers still fail closed.
                $destination=$target['enrollment_id']??null;
                $destinationIdpag=$target['idpag']??null;
                if (!is_int($destination)||$destination<=0||$destination>2147483647
                    ||$destination===$source['enrollment_id']
                    ||!is_int($destinationIdpag)||$destinationIdpag<=0||$destinationIdpag>2147483647
                    ||$destinationIdpag===$source['idpag']) return [];
                return $proof+['destination_enrollment_id'=>$destination,
                    'destination_idpag'=>$destinationIdpag,'destination_owner_key'=>$owner];
            }
            // Canonical composition also supplies the already revalidated
            // receipt anchors to the private consent reader (legacy closures
            // retain the original seven arguments and output contract).
            try {
                $approval=$canonical
                    ?$consent($sif,$web,$lot,$root,$source,$target,$owner,$proof,$private)
                    :$consent($sif,$web,$lot,$root,$source,$target,$owner);
            } finally {
                self::assertOwnershipScope($sif,$web);
            }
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

    /**
     * Candidate receipt reader using the existing immutable provider/accounting
     * certificate, not a declared payer. The separate private revalidator must
     * confirm the original evidence is still current and uses a canonical
     * owner reference (no alias inference). No default approval.
     * Direct individual roots only; transferred or historical roots REVIEW.
     */
    public static function verifiedReceiptReader(\Closure $approvalCurrent,bool $includePrivate=false,
        ?\Closure $accountingApprovalCurrent=null,?StudentWalletHistoricalReadEvidence $historicalRead=null):\Closure
    {
        return static function(PDO $sif,PDO $web,string $lot,array $root,array $source) use ($approvalCurrent,$includePrivate,$accountingApprovalCurrent,$historicalRead):array {
            self::assertOwnershipScope($sif,$web);
            if ($lot!==($root['root_movement_uuid']??null)
                || ($root['root_enrollment_id']??null)!==($source['enrollment_id']??null)
                || !is_int($source['enrollment_id']??null)||$source['enrollment_id']<=0
                || !is_int($source['idpag']??null)||$source['idpag']<=0
                || !is_string($root['uuid_payment']??null)
                || !is_int($root['remaining_cents']??null)||$root['remaining_cents']<=0) return [];
            try {
                if ($accountingApprovalCurrent!==null) {
                    $accounting=AccountingReceiptOwnership::read($sif,$web,$lot,$root,$source,$accountingApprovalCurrent,null,$historicalRead);
                    // null alone means another rail. An absent, revoked or
                    // unverified accounting certificate returns []: do NOT fall
                    // through to the unrelated TPV identity authority.
                    if ($accounting!==null) {
                        if (!$includePrivate) unset($accounting['_private_receipt']);
                        return $accounting;
                    }
                }
                $read=(new LateDiscountVerifiedReceiptPayerReader())
                    ->inspect($sif,$root['uuid_payment'],$source['enrollment_id'],true);
                $owner=$read['economic_owner']??null;
                if (!is_array($owner)||($read['uuid_payment']??null)!==$root['uuid_payment']
                    || ($owner['original_idpag']??null)!==$source['idpag']
                    || ($owner['root_enrollment_id']??null)!==$source['enrollment_id']
                    || !is_string($owner['receipt_reference']??null)
                    || preg_match('/^[A-Za-z0-9]{1,40}$/D',$owner['receipt_reference'])!==1
                    || !is_string($owner['uuid_operation']??null)
                    || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$owner['uuid_operation'])!==1) return [];
                foreach (['certificate_fingerprint','coverage_fingerprint'] as $field) {
                    if (!is_string($owner[$field]??null)||preg_match('/^[a-f0-9]{64}$/D',$owner[$field])!==1) return [];
                }
                $rows=(new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator()))
                    ->findLogicalExternalAllocationsForPayment($sif,$root['uuid_payment'],true);
                $gross=$owner['confirmed_charge_cents']??null;
                if (!is_int($gross)||$gross<=0||$gross>999999999999||count($rows)>200) return [];
                $matched=[];$seen=[];$total=0;
                foreach ($rows as $row) {
                    $movement=$row['UUID_MOVEMENT']??null;
                    if (!is_string($movement)||preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$movement)!==1
                        ||isset($seen[$movement])||($row['UUID_PAYMENT']??null)!==$root['uuid_payment']
                        ||(string)($row['ID_INSC_DESTI']??'')!==(string)$source['enrollment_id']
                        ||($row['CURRENCY']??null)!=='EUR'||!is_string($row['IMPORT']??null)
                        ||preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$row['IMPORT'])!==1) return [];
                    $amount=TransitionalCourseTerms::cents($row['IMPORT']);
                    if ($amount<=0||$amount>$gross-$total) return [];
                    $total+=$amount;$seen[$movement]=true;
                    if ($movement===$lot) $matched[]=$row;
                }
                if (count($matched)!==1||$total!==$gross) return [];
                $row=$matched[0];
                if (($row['UUID_PAYMENT']??null)!==$root['uuid_payment']
                    || ($row['UUID_FACTURA']??null)!==($root['uuid_factura']??null)
                    || (string)($row['ID_FACTURA_LINIA']??'')!==(string)($root['line_id']??0)
                    || (string)($row['ID_INSC_DESTI']??'')!==(string)$source['enrollment_id']
                    || ($row['CURRENCY']??null)!=='EUR'
                    || !is_string($row['IMPORT']??null)
                    || TransitionalCourseTerms::cents($row['IMPORT'])<$root['remaining_cents']) return [];
                $proof=[
                    'verified'=>true,'evidence_source'=>$owner['evidence_source'],'evidence_ref'=>$owner['evidence_ref'],
                    'owner_key'=>$owner['owner_key'],'lot_uuid'=>$lot,'root_movement_uuid'=>$lot,
                    'uuid_payment'=>$root['uuid_payment'],'uuid_factura'=>$root['uuid_factura'],
                    'line_id'=>$root['line_id'],'root_enrollment_id'=>$root['root_enrollment_id'],
                    'current_enrollment_id'=>$source['enrollment_id'],'current_idpag'=>$source['idpag'],
                    'remaining_cents'=>$root['remaining_cents'],
                ];
                if (!class_exists(TransitionalEnrollmentCommercialEvidence::class)
                    || TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$proof)===null) return [];
                // Revalidation must be tied to the original certified amount as
                // well as today's residual. These fields remain private to it.
                $approvalScope=$proof+[
                    'confirmed_charge_cents'=>$gross,
                    'original_lot_cents'=>TransitionalCourseTerms::cents($row['IMPORT']),
                    'original_idpag'=>$owner['original_idpag'],
                    'receipt_reference'=>$owner['receipt_reference'],
                    'uuid_operation'=>$owner['uuid_operation'],
                    'certificate_fingerprint'=>$owner['certificate_fingerprint'],
                    'coverage_fingerprint'=>$owner['coverage_fingerprint'],
                ];
                if (str_starts_with($proof['evidence_ref'],'course-owner-v1:')) {
                    $managed=$owner['managed_approval']??null;
                    if (!is_array($managed)||count($managed)!==3
                        ||!CourseReceiptOwnershipJournal::sha($managed['proof_reference_hash']??null)
                        ||!CourseReceiptOwnershipJournal::sha($managed['proof_hash']??null)
                        ||!CourseReceiptOwnershipJournal::date($managed['valid_until']??null)) return [];
                    $approvalScope['managed_approval']=$managed;
                }
                $current=$approvalCurrent($sif,$web,$approvalScope);
                self::assertOwnershipScope($sif,$web);
                if ($current!==true) return [];
                if ($includePrivate) $proof['_private_receipt']=[
                    'certificate_fingerprint'=>$owner['certificate_fingerprint'],
                    'coverage_fingerprint'=>$owner['coverage_fingerprint'],
                ];
                return $proof;
            } catch (\DomainException $e) {
                self::assertOwnershipScope($sif,$web);
                return [];
            } catch (\Prisma\Sif\Exception\SifException $e) {
                self::assertOwnershipScope($sif,$web);
                if (in_array($e->getCode(),[409,422],true)) return [];
                throw $e;
            }
        };
    }

    private static function assertOwnershipScope(PDO $sif,PDO $web):void
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
    }

    /**
     * Single composition for #2179 and #2182/#2181 callers. Return the
     * original shared adapter, not a second snapshot/availability engine.
     * Caller still owns CURS/FLOW/WEB/SIF locks, authorization and reserves.
     */
    public static function commercialEvidence(PDO $web,array $providers,?\Closure $authorizedCourseChange=null, ?array $courseChangeContext=null, ?\Closure $reviewScope=null):TransitionalEnrollmentCommercialEvidence
    {
        if (getenv('SIF_ENV')!=='development'||!self::supported($providers))
            throw new \LogicException('Missing shared funds evidence');
        // The shared adapter reads WEB before invoking any proof callbacks.
        // In the lazy FAC044 composition this check runs before that read.
        CourseReceiptOwnershipJournal::assertEvidenceWebConnection($web);
        $courseChange=($providers['ownership_course_change']??false)===true;
        if ($reviewScope!==null && ($authorizedCourseChange!==null || $courseChangeContext!==null))
            throw new \LogicException('Read-only course change cannot carry execution authorization');
        if ($courseChange!==($authorizedCourseChange!==null || $reviewScope!==null))
            throw new \LogicException('Course change requires independent server authorization');
        if (($courseChangeContext!==null) !== ($authorizedCourseChange!==null))
            throw new \LogicException('Course change authorization requires exact event context');
        $wrapScope=static function(?\Closure $producer):?\Closure {
            if ($producer===null) return null;
            return static function(PDO $sif,PDO $legacy,array $source,array $target)
                use ($producer):mixed {
                self::assertOwnershipScope($sif,$legacy);
                try {
                    return $producer($sif,$legacy,$source,$target);
                } finally {
                    self::assertOwnershipScope($sif,$legacy);
                }
            };
        };
        $authorizedCourseChange=$wrapScope($authorizedCourseChange);
        $reviewScope=$wrapScope($reviewScope);
        $protection=$providers['protection'];
        $ownership=self::ownershipProvider($providers)??throw new \LogicException('Missing ownership provider');
        // Preserve the legacy callback contract returned by ownershipProvider.
        // Only the shared DEV composition adds the missing connection boundary;
        // split and canonical readers already revalidate their callbacks.
        if (array_key_exists('ownership',$providers)) {
            $legacyOwner=$ownership;
            $ownership=static function(PDO $sif,PDO $legacy,string $lot,array $root,array $source,?array $target)
                use ($legacyOwner):mixed {
                self::assertOwnershipScope($sif,$legacy);
                try {
                    return $legacyOwner($sif,$legacy,$lot,$root,$source,$target);
                } finally {
                    self::assertOwnershipScope($sif,$legacy);
                }
            };
        }
        return new TransitionalEnrollmentCommercialEvidence($web,
            static function(PDO $sif,PDO $legacy,array $source) use ($protection):array {
                self::assertOwnershipScope($sif,$legacy);
                // Check even if the proof source throws a recoverable domain
                // error after changing a connection or closing a transaction.
                try {
                    $result=$protection($sif,$legacy,$source);
                } finally {
                    self::assertOwnershipScope($sif,$legacy);
                }
                return is_array($result)?$result:[];
            },
            $ownership,$authorizedCourseChange,$courseChangeContext,$reviewScope);
    }

    public static function read(PDO $sif,PDO $web,array $row,array $providers,array $proof): array
    {
        if (!self::supported($providers)||$web===$sif||!$web->inTransaction()||!$sif->inTransaction()
            || ($row['TIPUS_INSC']??null)!=='I'||(int)$row['IDPAG']<=0) throw new \DomainException('REVIEW');
        self::assertOwnershipScope($sif,$web);
        $evidence=self::commercialEvidence($web,$providers);
        $view=(new TransitionalEnrollmentFundSnapshot())->read($sif,(int)$row['ID'],$evidence);
        self::assertOwnershipScope($sif,$web);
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
            self::assertOwnershipScope($sif,$web);
            try {
                $proof=($providers['funds'])($sif,$web,$actor,$context,$row,$command);
            } finally {
                self::assertOwnershipScope($sif,$web);
            }
            return self::read($sif,$web,$row,$providers,$proof);
        };
    }
}
