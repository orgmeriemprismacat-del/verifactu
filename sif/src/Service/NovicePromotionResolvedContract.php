<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * Read the final documentary contract without rewriting the JASOM quote.
 * A changed WEB amount is not authority. A completed UC020b review/projection
 * must match the immutable canonical CURS intent behind confirmed receipts.
 * The caller still verifies every issued invoice and its net cash in full.
 */
final class NovicePromotionResolvedContract
{
    public static function read(\PDO $db,array $novice): array
    {
        $id=filter_var($novice['SOURCE_ID']??null,FILTER_VALIDATE_INT);
        $original=self::cents($novice['NET_AMOUNT']??null);
        if(!$db->inTransaction()||!is_int($id)||$id<1||$original<=0
            ||($novice['SOURCE_TYPE']??null)!=='CURS'||($novice['PRODUCT_CODE']??null)!=='JASOM')
            throw SifException::conflict('Novice contract requires its locked JASOM origin.');
        $origins=self::rows($db,"SELECT op.* FROM commercial_operation op
            WHERE op.SOURCE_TYPE='INSCRIPCIO' AND op.SOURCE_ID=? AND EXISTS
                (SELECT 1 FROM discount_validation v WHERE v.UUID_OPERATION=op.UUID_OPERATION
                 AND v.DISCOUNT_TYPE IN ('5','6','7','8')) LIMIT 2 FOR UPDATE",[(string)$id]);
        if($origins===[])return NovicePromotionUsocResolvedContract::read($db,$novice)
            ?? ['amount_cents'=>$original,'provenance'=>'ORIGINAL_JASOM_QUOTE'];
        if(count($origins)!==1)throw SifException::conflict('Novice documentary contract is ambiguous.');
        $op=$origins[0];$source=self::json($op['PRICE_SNAPSHOT_JSON']??null);
        $legacy=($source['schema']??null)==='UC020B_LEGACY_PENDING_V1';
        if(($op['SOURCE_TYPE']??null)!=='INSCRIPCIO'||(string)($op['SOURCE_ID']??'')!==(string)$id
            ||($op['PRODUCT_CODE']??null)!=='JASOM'||($op['CURRENCY']??null)!=='EUR'
            ||($op['IDEMPOTENCY_KEY']??null)!==($legacy?'UC020B|LEGACY_PENDING|ID_INSC:':'UC020B|WEB_PENDING|ID_INSC:').$id
            ||!in_array($source['schema']??null,['UC020B_WEB_PENDING_V1','UC020B_LEGACY_PENDING_V1'],true)
            ||!self::sha($source[$legacy?'legacy_binding_sha256':'request_sha256']??null)
            ||($source['source_id']??null)!==$id||!is_int($source['idpag']??null)||$source['idpag']<1
            ||self::cents($source['net']??null)!==$original||self::cents($op['NET_AMOUNT']??null)!==$original
            ||self::cents($source['gross']??null)!==self::cents($op['GROSS_AMOUNT']??null))
            throw SifException::conflict('Novice and documentary original contracts do not match.');
        $cases=self::rows($db,"SELECT * FROM discount_validation WHERE UUID_OPERATION=?
            AND DISCOUNT_TYPE IN ('5','6','7','8') LIMIT 2 FOR UPDATE",[$op['UUID_OPERATION']]);
        if(count($cases)!==1||!in_array($cases[0]['STATUS']??null,['APPROVED','REJECTED'],true)
            ||trim((string)($cases[0]['VALIDATED_BY']??''))===''||trim((string)($cases[0]['VALIDATED_AT']??''))==='')
            throw SifException::conflict('Novice documentary decision is not final.');
        $case=$cases[0];$uuid=$case['UUID_VALIDATION'];
        $works=self::rows($db,"SELECT * FROM discount_evidence_work WHERE UUID_VALIDATION=?
            AND WORK_KIND IN ('REVIEW','PRICE_PROJECTION') ORDER BY WORK_KIND FOR UPDATE",[$uuid]);
        $byKind=[];
        foreach($works as $work){
            $kind=$work['WORK_KIND']??'';
            if(isset($byKind[$kind])||!in_array($kind,['REVIEW','PRICE_PROJECTION'],true)
                ||($work['UUID_VALIDATION']??null)!==$uuid||($work['STATUS']??null)!=='DONE')
                throw SifException::conflict('Novice waits for completed documentary journals.');
            $byKind[$kind]=$work;
        }
        if(count($byKind)!==2)throw SifException::conflict('Novice documentary journals are incomplete.');
        $review=$byKind['REVIEW'];$projection=$byKind['PRICE_PROJECTION'];
        DiscountEvidenceReviewRecord::decode($case,$review);
        $payload=SensitiveDiscountProjectionPayload::decodeVerified(
            $projection['PAYLOAD_JSON']??null,$projection['PAYLOAD_HASH']??null,'DONE');
        if(($review['UUID_EVIDENCE']??null)!==($projection['UUID_EVIDENCE']??null)
            ||($payload['review_sha256']??null)!==($review['PAYLOAD_HASH']??null)
            ||($payload['actor_sha256']??null)!==hash('sha256',(string)($projection['ACTOR_ID']??'')))
            throw SifException::conflict('Novice documentary journal lineage changed.');
        $people=self::rows($db,"SELECT p.NIF_CIF,p.PARTY_KEY,v.SUBJECT_PARTY_KEY,v.STATUS
            FROM commercial_operation_party p JOIN discount_validation v
              ON v.UUID_OPERATION=p.UUID_OPERATION AND v.DISCOUNT_TYPE='NOVICE_TEACHER'
            WHERE p.UUID_OPERATION=? AND p.PARTY_ROLE='PARTICIPANT' LIMIT 2 FOR UPDATE",[$novice['UUID_OPERATION']]);
        $documentaryPeople=self::rows($db,'SELECT PARTY_KEY,PARTY_ROLE,NIF_CIF FROM commercial_operation_party
            WHERE UUID_OPERATION=? AND PARTY_KEY=? LIMIT 2 FOR UPDATE',[$op['UUID_OPERATION'],$case['SUBJECT_PARTY_KEY']]);
        $identity=count($people)===1?self::identity((string)($people[0]['NIF_CIF']??'')):'';
        if($identity===''||count($documentaryPeople)!==1
            ||($people[0]['PARTY_KEY']??null)!==($people[0]['SUBJECT_PARTY_KEY']??null)
            ||!in_array($people[0]['STATUS']??null,['VALIDATED','REJECTED'],true)
            ||self::identity((string)($documentaryPeople[0]['NIF_CIF']??''))!==$identity)
            throw SifException::conflict('Novice and documentary participants disagree.');
        \Prisma\Sif\Repository\CommercialOperationPartyRepository::assertAcademicBeneficiaryRole(
            (string)$documentaryPeople[0]['PARTY_ROLE']);

        // LEFT JOIN makes an unbound/manual receipt a hard conflict for this
        // revised contract, rather than silently trusting another paid amount.
        $receipts=self::rows($db,"SELECT pt.UUID_PAYMENT,pt.IMPORT,pt.DS_ORDER,pt.IDPAG AS PAYMENT_IDPAG,
                pa.UUID_FACTURA,pa.IMPORT_ASSIGNAT,i.UUID_INTENT,i.IDPAG,i.SOURCE_TYPE,i.SOURCE_ID,
                i.CURRENCY,i.EXPECTED_AMOUNT,i.SNAPSHOT_JSON
            FROM payment_transaction pt JOIN payment_allocation pa ON pa.UUID_PAYMENT=pt.UUID_PAYMENT
            LEFT JOIN redsys_payment_intent i ON BINARY i.DS_ORDER=BINARY pt.DS_ORDER
            WHERE pt.ESTAT='CONFIRMED' AND pt.TIPUS_MOVIMENT='CHARGE' AND EXISTS
                (SELECT 1 FROM fact_rels rel JOIN factura f ON f.UUID_FACTURA=rel.UUID_FACTURA
                 WHERE rel.UUID_FACTURA=pa.UUID_FACTURA AND rel.SOURCE_TYPE='INSCRIPCIO'
                   AND rel.SOURCE_ID=? AND f.TIPUS_FACTURA IN ('F1','F2'))
            ORDER BY pt.UUID_PAYMENT,pa.UUID_FACTURA FOR UPDATE",[$id]);
        if($receipts===[])throw SifException::conflict('Novice revised contract has no canonical confirmed payment.');
        $amount=null;$seen=[];$allocated=[];
        foreach($receipts as $receipt){
            $snapshot=self::json($receipt['SNAPSHOT_JSON']??null);
            if(!isset($snapshot['documentary_price_projection'])
                &&($snapshot['discount']['rule_version']??null)==='UC020B_DOCUMENTARY_REVIEW_V2') {
                $snapshot=self::recoverHistoricalAp($db,$snapshot,$novice,$case,$payload,$identity,$source);
            }
            $frozen=$snapshot['documentary_price_projection']??null;
            $inscription=$snapshot['inscription']??null;$payment=$snapshot['payment']??null;
            $key=(string)$receipt['UUID_PAYMENT'].'|'.(string)$receipt['UUID_FACTURA'];
            if(isset($seen[$key])||!is_array($frozen)||!is_array($inscription)||!is_array($payment)
                ||trim((string)($receipt['UUID_INTENT']??''))===''
                ||($receipt['SOURCE_TYPE']??null)!=='CURS'||(string)($receipt['SOURCE_ID']??'')!==(string)$id
                ||($receipt['CURRENCY']??null)!=='EUR'||(int)($receipt['IDPAG']??0)!==$source['idpag']
                ||(int)($receipt['PAYMENT_IDPAG']??0)!==$source['idpag']
                ||($frozen['provenance']??null)!=='UC020B_VERIFIED'||($frozen['decision']??null)!==$case['STATUS']
                ||($frozen['enrollment_id']??null)!==$id||($frozen['idpag']??null)!==$source['idpag']
                ||($frozen['receipt_sha256']??null)!==$payload['web_receipt_sha256']
                ||(int)($inscription['ID']??0)!==$id||(int)($inscription['IDPAG']??0)!==$source['idpag']
                ||($inscription['CURS']??null)!=='JASOM'||self::identity((string)($inscription['DNI']??''))!==$identity
                ||(string)($inscription['MES']??'')!==(string)($op['PRODUCT_EDITION']??'')
                ||($novice['PRODUCT_EDITION']??null)!==(string)($inscription['ANY']??'').'/'.(string)($inscription['MES']??'')
                ||(int)($payment['idpag']??0)!==$source['idpag'])
                throw SifException::conflict('Novice revised contract is not bound to its paid canonical snapshot.');
            $seen[$key]=true;
            $paymentUuid=(string)$receipt['UUID_PAYMENT'];
            $allocated[$paymentUuid]=($allocated[$paymentUuid]??0)+self::cents($receipt['IMPORT_ASSIGNAT']??null);
            if($paymentUuid===''||$allocated[$paymentUuid]>self::cents($receipt['IMPORT']??null))
                throw SifException::conflict('Novice documentary allocations exceed their confirmed payment.');
            $current=self::cents($frozen['payable_amount']??null);
            $gross=self::cents($source['gross']??null);
            $type=(string)($inscription['TIPUS_DESC']??'');
            if($current<=0||$current>$gross||self::cents($frozen['gross_amount']??null)!==$gross
                ||self::cents($frozen['discount_amount']??null)!==$gross-$current
                ||self::cents($inscription['A_PAGAR']??null)!==$current
                ||self::cents($payment['contract_total']??null)!==$current
                ||self::cents($receipt['IMPORT']??null)!==self::cents($receipt['EXPECTED_AMOUNT']??null)
                ||self::cents($payment['amount']??null)!==self::cents($receipt['EXPECTED_AMOUNT']??null)
                ||self::cents($receipt['IMPORT_ASSIGNAT']??null)<=0
                ||($amount!==null&&$amount!==$current)
                ||($case['STATUS']==='APPROVED'&&($type!==(string)$case['DISCOUNT_TYPE']
                    ||(string)($inscription['VALID_DESC']??'')!=='1'||$current!==$original))
                ||($case['STATUS']==='REJECTED'&&(!in_array($type,['0','1'],true)
                    ||(string)($inscription['VALID_DESC']??'')!=='2')))
                throw SifException::conflict('Novice final contract amounts or decision changed.');
            $amount=$current;
        }
        return ['amount_cents'=>$amount,'provenance'=>'UC020B_VERIFIED',
            'receipt_sha256'=>$payload['web_receipt_sha256'],'validation_ref'=>$uuid,
            'original_amount_cents'=>$original];
    }

    /** Old AP producers kept the same receipt proof on their immutable operation/validation. */
    private static function recoverHistoricalAp(\PDO $db,array $snapshot,array $novice,array $case,
        array $projection,string $identity,array $source):array
    {
        $operation=$snapshot['operation']??null;$discount=$snapshot['discount']??null;
        $inscription=$snapshot['inscription']??null;
        if($case['STATUS']!=='REJECTED'||!is_array($operation)||!is_array($discount)||!is_array($inscription)
            ||($discount['origin']??null)!=='ALUMNE_PRISMA'||($discount['mode']??null)!=='FIXED_PRICE'
            ||!self::uuid($operation['uuid']??null)||!self::uuid($operation['line_uuid']??null)
            ||!self::uuid($discount['validation_uuid']??null)
            ||(isset($inscription['TIPUS_DESC'])&&(string)$inscription['TIPUS_DESC']!=='1')
            ||(isset($inscription['VALID_DESC'])&&(string)$inscription['VALID_DESC']!=='2'))
            throw SifException::conflict('Novice historical documentary AP snapshot is not qualified.');
        $ops=self::rows($db,'SELECT * FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$operation['uuid']]);
        $validations=self::rows($db,'SELECT * FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE',[$discount['validation_uuid']]);
        $lines=self::rows($db,'SELECT * FROM commercial_operation_line WHERE UUID_LINE=? FOR UPDATE',[$operation['line_uuid']]);
        $people=self::rows($db,"SELECT PARTY_KEY,NIF_CIF FROM commercial_operation_party
            WHERE UUID_OPERATION=? AND PARTY_ROLE='PARTICIPANT' LIMIT 2 FOR UPDATE",[$operation['uuid']]);
        if(count($ops)!==1||count($validations)!==1||count($lines)!==1||count($people)!==1)
            throw SifException::conflict('Novice historical documentary AP authority is ambiguous.');
        $op=$ops[0];$validation=$validations[0];$line=$lines[0];
        $price=self::json($op['PRICE_SNAPSHOT_JSON']??null);$rule=self::json($validation['RULE_SNAPSHOT_JSON']??null);
        $gross=self::cents($price['gross_amount']??null);$net=self::cents($price['net_amount']??null);
        $reduction=self::cents($price['discount_amount']??null);$id=$source['source_id'];
        if(($op['UUID_OPERATION']??null)!==$operation['uuid']||$operation['uuid']===($novice['UUID_OPERATION']??null)
            ||($op['SOURCE_TYPE']??null)!=='CURS'||(string)($op['SOURCE_ID']??'')!==(string)$id
            ||($op['PRODUCT_CODE']??null)!=='JASOM'||($op['PRODUCT_EDITION']??null)!==($novice['PRODUCT_EDITION']??null)
            ||($op['CURRENCY']??null)!=='EUR'||($op['IDEMPOTENCY_KEY']??null)!=='UC020|ALUMNE_PRISMA|INSCRIPCIO:'.$id
            ||($price['price_rule_version']??null)!=='UC020B_DOCUMENTARY_REVIEW_V2'
            ||($price['price_source']['receipt_sha256']??null)!==$projection['web_receipt_sha256']
            ||$gross!==self::cents($source['gross'])||$net<=0||$reduction<=0||$gross!==$net+$reduction
            ||self::cents($op['NET_AMOUNT']??null)!==$net||self::cents($op['GROSS_AMOUNT']??null)!==$gross
            ||self::cents($op['DISCOUNT_AMOUNT']??null)!==$reduction
            ||self::cents($discount['base']??null)!==$gross||self::cents($discount['amount']??null)!==$reduction
            ||($validation['UUID_VALIDATION']??null)!==$discount['validation_uuid']
            ||($validation['UUID_OPERATION']??null)!==$operation['uuid']
            ||($validation['DISCOUNT_TYPE']??null)!=='ALUMNE_PRISMA'||($validation['STATUS']??null)!=='VALIDATED'
            ||($validation['RULE_VERSION']??null)!=='UC020B_DOCUMENTARY_REVIEW_V2'
            ||self::cents($validation['RESULT_DISCOUNT_AMOUNT']??null)!==$reduction
            ||($rule['decision']??null)!=='ELIGIBLE'||($rule['reason']??null)!=='DOCUMENTARY_REVIEW_FALLBACK'
            ||($rule['rule_version']??null)!=='UC020B_DOCUMENTARY_REVIEW_V2'
            ||($rule['evidence']['source_type']??null)!=='DOCUMENTARY_REVIEW'
            ||($rule['evidence']['source_id']??null)!==$id
            ||($rule['evidence']['receipt_sha256']??null)!==$projection['web_receipt_sha256']
            ||($validation['SUBJECT_PARTY_KEY']??null)!==($people[0]['PARTY_KEY']??null)
            ||trim((string)($people[0]['PARTY_KEY']??''))===''||self::identity((string)($people[0]['NIF_CIF']??''))!==$identity
            ||($line['UUID_LINE']??null)!==$operation['line_uuid']||($line['UUID_OPERATION']??null)!==$operation['uuid']
            ||($line['PARTICIPANT_PARTY_KEY']??null)!==$people[0]['PARTY_KEY']
            ||($line['PRODUCT_CODE']??null)!=='JASOM'||($line['PRODUCT_EDITION']??null)!==$novice['PRODUCT_EDITION']
            ||($line['PRICE_RULE_VERSION']??null)!=='UC020B_DOCUMENTARY_REVIEW_V2'
            ||self::cents($line['NET_AMOUNT']??null)!==$net)
            throw SifException::conflict('Novice historical documentary AP contract lineage changed.');
        // Add to this local verified view only. The original intent and price
        // snapshots stay byte-for-byte unchanged in their owning tables.
        $snapshot['inscription']['TIPUS_DESC']=1;$snapshot['inscription']['VALID_DESC']=2;
        $snapshot['documentary_price_projection']=['provenance'=>'UC020B_VERIFIED','decision'=>'REJECTED',
            'enrollment_id'=>$id,'idpag'=>$source['idpag'],'payable_amount'=>DecimalAmount::format($net),
            'gross_amount'=>DecimalAmount::format($gross),'discount_amount'=>DecimalAmount::format($reduction),
            'receipt_sha256'=>$projection['web_receipt_sha256'],'quote_revision'=>$price['price_source']['quote_revision']??null];
        return $snapshot;
    }

    private static function rows(\PDO $db,string $sql,array $arguments):array
    {
        $q=$db->prepare($sql);
        if($q===false||$q->execute($arguments)!==true)throw SifException::unavailable('Novice final contract read failed.');
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($q->errorCode(),['00000','02000'],true))
            throw SifException::unavailable('Novice final contract read incomplete.');
        return $rows;
    }
    private static function json(mixed $raw):array
    {
        try{$value=is_string($raw)?json_decode($raw,true,64,JSON_THROW_ON_ERROR):null;}
        catch(\JsonException){$value=null;}
        if(!is_array($value))throw SifException::conflict('Novice final contract snapshot invalid.');
        return $value;
    }
    private static function cents(mixed $raw):int
    {
        try{return DecimalAmount::cents($raw);}
        catch(\InvalidArgumentException){throw SifException::conflict('Novice final contract amount invalid.');}
    }
    private static function sha(mixed $raw):bool{return is_string($raw)&&preg_match('/^[a-f0-9]{64}$/D',$raw)===1;}
    private static function uuid(mixed $raw):bool{return is_string($raw)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$raw)===1;}
    private static function identity(string $raw):string{return strtoupper((string)preg_replace('/[\s.\-]+/u','',trim($raw)));}
}
