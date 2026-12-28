<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Restrict new UC028 registrations; never manufacture a charge or relax evidence. */
final class RefundRegistrationTransitionalScope
{
    public static function assertPlan(array $evidence, array $plan): void
    {
        if (!in_array($evidence['method'] ?? null, ['REDSYS', 'TRANSFERENCIA'], true)) {
            throw SifException::conflict('Transitional refund requires a verified Redsys or bank transfer receipt');
        }
        foreach ($plan['parts'] as $part) {
            if (($part['uuid_credit'] ?? null) !== null || (array_key_exists('credit_ownership_bindings', $part)&&!self::indirectEnabled($evidence))) {
                throw SifException::conflict('Transitional refund cannot consume monetary credit; review the original case');
            }
        }
    }

    private static function indirectEnabled(array $evidence):bool
    {
        return ($evidence['environment']??null)==='development'&&getenv('SIF_ENV')==='development'
            &&ManualLinkedRuntime::fenceEnabled();
    }

    /** Previously applied money is not a new cash redemption of a wallet.
     * Each credit on a proven path must be explicitly covered by the signed
     * source part. The caller has already checked chronology, the actual
     * compensation payment, ownership, backing, applications and reservations
     * through RefundRegistrationMonetaryLineage. No promotional credit or
     * direct credit balance can become a cash refund through this exception. */
    public static function assertSources(array $sources,array $evidence=[]): void
    {
        if (!empty($sources['credits'])) {
            throw SifException::conflict('Transitional refund cannot redeem a monetary credit balance');
        }
        $parts=[];
        foreach($evidence['allocations']??[] as $part){
            if(RefundRegistrationSourceResolver::kind($part)!=='MEMBER')continue;
            $parts[$part['uuid_factura'].'|'.$part['source_enrollment_id']]=$part;
        }
        foreach ($sources['lineage'] ?? [] as $identity=>$source) {
            $lineage = $source['lineage'] ?? null;
            if (!is_array($lineage) || !is_array($lineage['credits']??null) || !is_array($lineage['movements'] ?? null)) {
                throw SifException::conflict('Transitional refund lineage requires review');
            }
            $credits=$lineage['credits'];
            $claims=[];
            if($credits!==[]){
                $part=$parts[$identity]??null;
                if(!self::indirectEnabled($evidence)||!is_array($part)||($part['uuid_credit']??null)!==null)
                    throw SifException::conflict('Transitional refund cannot use an unattested intermediate monetary credit');
                foreach($part['credit_ownership_bindings']??[] as $binding)$claims[$binding['uuid_credit']]=$binding;
                foreach($credits as $uuid=>$credit){
                    if(!isset($claims[$uuid])||($credit['credit']['UUID_CREDIT']??null)!==$uuid
                        ||empty($credit['backing'])||empty($credit['applications']))
                        throw SifException::conflict('Transitional refund lacks signed ownership of an applied monetary credit');
                }
            }
            foreach ($lineage['movements'] as $movement) {
                if (($movement['MOVEMENT_TYPE'] ?? null) === 'COMPENSATION_ALLOCATION' || ($movement['UUID_CREDIT'] ?? null) !== null) {
                    $uuid=$movement['UUID_CREDIT']??null;
                    if(!is_string($uuid)||!isset($credits[$uuid],$claims[$uuid])
                        ||!in_array($movement['MOVEMENT_TYPE'],['COMPENSATION_ALLOCATION','CREDIT_CREATE'],true))
                        throw SifException::conflict('Transitional refund cannot use unproven compensation funds');
                }
            }
        }
        if(!empty($sources['credit_ownership_bindings'])&&!self::indirectEnabled($evidence))
            throw SifException::conflict('Transitional refund cannot use unapproved credit ownership');
    }
}
