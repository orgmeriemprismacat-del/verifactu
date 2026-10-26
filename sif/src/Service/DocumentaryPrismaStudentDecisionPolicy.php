<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Consumes freshly verified documentary provenance, never a browser price or a historical AP guess. */
final class DocumentaryPrismaStudentDecisionPolicy
{
    public static function isDocumentaryRule(mixed $rule): bool
    {
        return in_array($rule,['UC020B_DOCUMENTARY_REVIEW_V2','UC116_DOCUMENTARY_REVIEW_V2'],true);
    }

    public static function fromProof(array $proof,array $snapshot,array $enrollment):array
    {
        $uc020b=($proof['provenance']??null)==='UC020B_VERIFIED';
        $uc116=($proof['provenance']??null)==='UC116_VERIFIED';
        $expectedRule=$uc020b?'UC020B_DOCUMENTARY_REVIEW_V2':'UC116_DOCUMENTARY_REVIEW_V2';
        $digestKey=$uc020b?'receipt_sha256':'projection_sha256';
        $digest=$proof[$digestKey]??null;
        if((!$uc020b&&!$uc116)||($proof['decision']??null)!=='REJECTED'
            ||($snapshot['price_rule_version']??null)!==$expectedRule
            ||(string)($enrollment['TIPUS_DESC']??'')!=='1'
            ||(string)($enrollment['VALID_DESC']??'')!==($uc020b?'2':'1')
            ||($proof['enrollment_id']??null)!==(int)($enrollment['ID']??0)
            ||($proof['idpag']??null)!==(int)($enrollment['IDPAG']??0)
            ||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest)
            ||($snapshot['price_source'][$digestKey]??null)!==$digest){
            throw SifException::conflict('Documentary AP checkout has no matching verified price decision.');
        }
        try{
            $gross=DecimalAmount::cents($snapshot['gross_amount']??null);
            $discount=DecimalAmount::cents($snapshot['discount_amount']??null);
            $net=DecimalAmount::cents($snapshot['net_amount']??null);
            if($gross!==DecimalAmount::cents($proof['gross_amount']??null)
                ||$discount!==DecimalAmount::cents($proof['discount_amount']??null)
                ||$net!==DecimalAmount::cents($proof['payable_amount']??null)
                ||$net!==DecimalAmount::cents($enrollment['A_PAGAR']??null)
                ||$net<=0||$discount<=0||$gross!==$net+$discount){
                throw SifException::conflict('Documentary AP checkout price differs from its completed review.');
            }
        }catch(\InvalidArgumentException){throw SifException::conflict('Documentary AP checkout price is not exact.');}
        return ['eligible'=>true,'discount_type'=>'ALUMNE_PRISMA','rule_version'=>$expectedRule,
            'reason'=>'DOCUMENTARY_REVIEW_FALLBACK','evidence'=>[
                'source_type'=>'DOCUMENTARY_REVIEW','source_id'=>$proof['enrollment_id'],
                $digestKey=>$digest,
            ]];
    }
}
