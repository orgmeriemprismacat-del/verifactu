<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * UC116 pure checkout provenance. Call ONLY on backend snapshots reread under
 * the owning checkout locks when a UC116_DOC operation exists for ID_INSC.
 * This is not an independent payment authorization; existing fiscal/balance
 * guards must still run. No SQL, fiscal write, notification or document bytes.
 */
final class DiscountEvidenceCheckoutProvenancePolicy
{
    public static function assertEligible(
        array $enrollment,
        array $operation,
        array $validation,
        array $review,
        array $evidence,
        array $projection,
        ?array $acceptance,
        ?array $erasure = null
    ): array {
        $id=(int)($enrollment['ID']??0);
        $idpag=(int)($enrollment['IDPAG']??0);
        $origin=(string)($validation['DISCOUNT_TYPE']??'');
        $opUuid=(string)($operation['UUID_OPERATION']??'');
        $uuid=(string)($validation['UUID_VALIDATION']??'');
        $actor=(string)($validation['VALIDATED_BY']??'');
        $dni=strtoupper((string)preg_replace('/[\s.\-]+/u','',trim((string)($enrollment['DNI']??''))));
        $subject='legacy-dni-sha256:'.hash('sha256',$dni);
        if($id<1||$idpag<1||$dni===''||!in_array($origin,['5','6','7','8'],true)
            || $opUuid===''||$uuid===''||$actor===''||empty($validation['VALIDATED_AT'])
            ||(string)($operation['SOURCE_TYPE']??'')!=='UC116_DOC'
            ||(string)($operation['SOURCE_ID']??'')!==(string)$id
            ||(string)($operation['CLASSIFICATION']??'')!=='NON_BILLABLE'
            ||(string)($operation['UUID_FACTURA']??'')!==''
            ||(string)($operation['UUID_INTENT']??'')!==''
            ||(string)($validation['UUID_OPERATION']??'')!==$opUuid
            ||!hash_equals($subject,(string)($validation['SUBJECT_PARTY_KEY']??''))
            ||(string)($review['UUID_VALIDATION']??'')!==$uuid
            ||(string)($review['WORK_KIND']??'')!=='REVIEW'
            ||(string)($review['ACTOR_ID']??'')!==$actor
            ||(string)($review['UUID_EVIDENCE']??'')!==(string)($evidence['UUID_EVIDENCE']??'')
            ||(string)($evidence['UUID_VALIDATION']??'')!==$uuid
            ||(string)($evidence['EVIDENCE_TYPE']??'')!=='SOCIAL_DISCOUNT_PROOF'
            ||(string)($evidence['ACCESS_CLASSIFICATION']??'')!=='RESTRICTED'
            ||(string)($evidence['PURPOSE_CODE']??'')!=='DISCOUNT_VALIDATION'
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)($evidence['CONTENT_HASH']??''))
            ||(string)($projection['ID_INSC']??'')!==(string)$id
            ||(string)($projection['IDPAG']??'')!==(string)$idpag
            ||(string)($projection['REQUEST_ID']??'')!==(string)($review['REQUEST_ID']??'')
            ||(string)($projection['UUID_VALIDATION']??'')!==$uuid
            ||(string)($projection['ORIGINAL_TYPE']??'')!==$origin
            ||(string)($projection['DECISION']??'')!==(string)($validation['STATUS']??'')
        ) {
            throw SifException::conflict('UC116 checkout documentary lineage inconsistent.');
        }
        $storage=(string)($evidence['STORAGE_STATUS']??'');
        if($storage==='DELETED') {
            self::assertErasureProof($evidence,$erasure,$uuid);
        } elseif($storage!=='READY'||($evidence['DELETED_AT']??null)!==null) {
            throw SifException::conflict('UC116 proof has no valid custody lineage.');
        }
        try {
            $net=DecimalAmount::cents($enrollment['A_PAGAR']??null);
            $paid=DecimalAmount::cents($enrollment['PAGAMENT']??null);
            $target=DecimalAmount::cents($projection['TARGET_AMOUNT']??null);
            $original=DecimalAmount::cents($projection['ORIGINAL_AMOUNT']??null);
        } catch(\Throwable) {
            throw SifException::conflict('UC116 checkout price lineage is not exact.');
        }
        if($net<=0||$paid<0||$paid>$net||$net!==$target||$original<=0) {
            throw SifException::conflict('UC116 checkout commercial amount has drifted.');
        }
        $approved=(string)$validation['STATUS']==='APPROVED';
        $rejected=(string)$validation['STATUS']==='REJECTED';
        if($approved) {
            if((string)($review['STATUS']??'')!=='PROJECTED'
                ||(string)($projection['STATE']??'')!=='APPLIED'
                ||(string)($enrollment['TIPUS_DESC']??'')!==$origin
                ||(string)($projection['TARGET_TYPE']??'')!==$origin
                ||(string)($enrollment['VALID_DESC']??'')!=='1'
                ||$net!==$original||$acceptance!==null) {
                throw SifException::conflict('UC116 approved documentary payment lacks final projection.');
            }
            // The applied review journal freezes the original base.
            try{$gross=DecimalAmount::cents($projection['BASE_AMOUNT']??null);}
            catch(\InvalidArgumentException){$gross=0;}
            // Preserve legacy checkout approval when an old journal has no
            // usable base; the manual split still requires the positive proof.
            if($gross>$net)return ['provenance'=>'UC116_VERIFIED','decision'=>'APPROVED',
                'enrollment_id'=>$id,'idpag'=>$idpag,'payable_amount'=>DecimalAmount::format($net),
                'gross_amount'=>DecimalAmount::format($gross),'discount_amount'=>DecimalAmount::format($gross-$net),
                'approved_price_sha256'=>hash('sha256',json_encode([
                    $uuid,$review['REQUEST_ID'],$id,$idpag,DecimalAmount::format($gross),DecimalAmount::format($net)
                ],JSON_THROW_ON_ERROR))];
        } elseif($rejected) {
            if((string)($review['STATUS']??'')==='PROJECTED'
                &&(string)($projection['STATE']??'')==='APPLIED'){
                if(!in_array((string)($enrollment['TIPUS_DESC']??''),['0','1'],true)
                    ||(string)($projection['TARGET_TYPE']??'')!==(string)$enrollment['TIPUS_DESC']
                    ||(string)($enrollment['VALID_DESC']??'')!=='1'||$acceptance!==null){
                    throw SifException::conflict('UC116 denied tariff lacks its completed administrative projection.');
                }
                try{$gross=DecimalAmount::cents($projection['BASE_AMOUNT']??null);}
                catch(\InvalidArgumentException){throw SifException::conflict('UC116 reviewed base price is unavailable.');}
                if($gross<$net)throw SifException::conflict('UC116 reviewed price exceeds its base.');
                $pricingDigest=hash('sha256',json_encode([
                    'validation'=>$uuid,'review_request'=>$review['REQUEST_ID'],'id'=>$id,'idpag'=>$idpag,
                    'original_type'=>$origin,'target_type'=>(int)$enrollment['TIPUS_DESC'],
                    'gross'=>DecimalAmount::format($gross),'net'=>DecimalAmount::format($net),
                ],JSON_THROW_ON_ERROR));
                return ['provenance'=>'UC116_VERIFIED','decision'=>'REJECTED',
                    'enrollment_id'=>$id,'idpag'=>$idpag,'payable_amount'=>DecimalAmount::format($net),
                    'gross_amount'=>DecimalAmount::format($gross),'discount_amount'=>DecimalAmount::format($gross-$net),
                    'quote_revision'=>'UC116_MANUAL_REVIEW_V2','projection_sha256'=>$pricingDigest];
            }
            // Compatibility for historical, already accepted projections.
            // New reviews always produce PROJECTED/APPLIED, with no acceptance.
            if((string)($review['STATUS']??'')!=='AWAITING_RECONFIRMATION'
                ||(string)($projection['STATE']??'')!=='AWAITING_RECONFIRMATION'
                ||!in_array((string)($enrollment['TIPUS_DESC']??''),['0','1'],true)
                ||(string)($projection['TARGET_TYPE']??'')!==(string)$enrollment['TIPUS_DESC']
                ||(string)($enrollment['VALID_DESC']??'')!=='1'||!is_array($acceptance)
                ||(string)($acceptance['ID_INSC']??'')!==(string)$id
                ||(string)($acceptance['IDPAG']??'')!==(string)$idpag
                ||(string)($acceptance['ORIGINAL_TYPE']??'')!==$origin
                ||(string)($acceptance['TARGET_TYPE']??'')!==(string)$enrollment['TIPUS_DESC']
                ||(string)($acceptance['REVIEW_REQUEST_ID']??'')!==(string)$review['REQUEST_ID']
                ||(string)($acceptance['UUID_VALIDATION']??'')!==$uuid
                ||!preg_match('/^[a-f0-9]{64}$/D',(string)($acceptance['RECEIPT_REQUEST_HASH']??''))
                ||!in_array((string)($acceptance['CAPABILITY_KIND']??''),['UC107_REQUEST','AUDITED_REISSUE'],true)
                ||trim((string)($acceptance['REQUEST_ID']??''))==='') {
                throw SifException::conflict('UC116 denied documentary price lacks authenticated acceptance.');
            }
            try {$acceptedNet=DecimalAmount::cents($acceptance['TARGET_AMOUNT']??null);
                $acceptedOld=DecimalAmount::cents($acceptance['ORIGINAL_AMOUNT']??null);
            } catch(\Throwable){throw SifException::conflict('UC116 acceptance price malformed.');}
            if($acceptedNet!==$net||$acceptedOld!==$original){
                throw SifException::conflict('UC116 accepted quote no longer matches checkout.');
            }
        } else {
            throw SifException::conflict('UC116 documentary review not terminal.');
        }
        return ['provenance'=>'UC116_VERIFIED','decision'=>$approved?'APPROVED':'REJECTED',
            'enrollment_id'=>$id,'idpag'=>$idpag,'payable_amount'=>DecimalAmount::format($net)];
    }
    public static function assertErasureProof(array $evidence,?array $erasure,string $uuid):void
    {
            // Retention erasure does not retroactively withdraw the decision.
            $deletedAt=(string)($evidence['DELETED_AT']??'');
            $digest=(string)($evidence['DELETION_PROOF_HASH']??'');
            $evidenceUuid=(string)($evidence['UUID_EVIDENCE']??'');
            $bindingHash=(string)($erasure['PAYLOAD_HASH']??'');
            if($deletedAt==='' || !preg_match('/^[a-f0-9]{64}$/D',$digest)
                || !is_array($erasure)
                || (string)($erasure['WORK_KIND']??'')!=='ERASURE'
                || (string)($erasure['STATUS']??'')!=='DONE'
                || (string)($erasure['REQUEST_ID']??'')!=='uc116-erase:'.$evidenceUuid
                || (string)($erasure['UUID_VALIDATION']??'')!==$uuid
                || (string)($erasure['UUID_EVIDENCE']??'')!==$evidenceUuid
                || (string)($erasure['COMPLETED_AT']??'')!==$deletedAt
                || !preg_match('/^[a-f0-9]{64}$/D',$bindingHash)) {
                throw SifException::conflict('UC116 deleted evidence lacks a completed matching erasure journal.');
            }
            $expected=hash('sha256',json_encode([
                'request'=>$erasure['REQUEST_ID'],
                'binding_hash'=>$bindingHash,
                'absent_at'=>$deletedAt,
            ],JSON_THROW_ON_ERROR));
            if(!hash_equals($expected,$digest)){
                throw SifException::conflict('UC116 deleted evidence has an inconsistent physical erasure proof.');
            }
    }

}
