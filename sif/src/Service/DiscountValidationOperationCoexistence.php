<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * One enrollment may carry independent novice and documentary reviews.
 * Matching an enrollment number alone never authorizes a second operation.
 * Both source namespaces are read, and every existing purpose/participant is
 * checked. This helper neither changes prices nor creates payment rights.
 */
final class DiscountValidationOperationCoexistence
{
    /** Read-only preflight for USOC; it never certifies a payment or tax right. */
    public static function assertNoviceReviewOnly(\PDO $db,array $operation,int $id,int $idpag,
        string $course,string $identity): void
    {
        if (self::purpose($operation,$id,$course,$idpag)!=='NOVICE'
            || !in_array($operation['STATUS']??null,
                ['PENDING_VALIDATION','READY_FOR_PAYMENT',NoviceSecretaryOperationPolicy::REVIEW_COMPLETE],true)
            || !empty($operation['UUID_INTENT']) || !empty($operation['UUID_PAYMENT'])
            || !empty($operation['UUID_FACTURA'])) {
            throw SifException::conflict('Novice operation has economic effects or an incompatible purpose.');
        }
        $people=self::rows($db,'SELECT PARTY_KEY,PARTY_ROLE,NIF_CIF FROM commercial_operation_party
            WHERE UUID_OPERATION=?',[(string)($operation['UUID_OPERATION']??'')]);
        if (count($people)!==1 || ($people[0]['PARTY_ROLE']??null)!=='PARTICIPANT'
            || trim((string)($people[0]['PARTY_KEY']??''))===''
            || self::identity($identity)===''
            || self::identity((string)($people[0]['NIF_CIF']??''))!==self::identity($identity)) {
            throw SifException::conflict('Novice operation participant is not the enrollment participant.');
        }
        self::assertNoviceValidation($db,$operation,(string)$people[0]['PARTY_KEY']);
    }

    public static function assertCanStage(\PDO $db,int $id,string $course,string $identity,int $idpag,
        string $purpose,?string $ownOperation=null): void
    {
        if (!$db->inTransaction() || $id<1 || !in_array($purpose,['NOVICE','DOCUMENTARY'],true)) {
            throw SifException::conflict('Discount review coexistence requires a locked enrollment context.');
        }
        $identity=self::identity($identity);
        if ($identity==='') throw SifException::conflict('Discount review participant is missing.');
        $rows=self::rows($db,"SELECT * FROM commercial_operation
            WHERE SOURCE_ID=? AND SOURCE_TYPE IN ('CURS','INSCRIPCIO') FOR UPDATE",[(string)$id]);
        $seen=[];
        foreach ($rows as $op) {
            $uuid=(string)($op['UUID_OPERATION']??'');
            $kind=self::purpose($op,$id,$course,$idpag);
            if (isset($seen[$kind]) || ($kind===$purpose && $uuid!==$ownOperation)
                || ($uuid===$ownOperation && $kind!==$purpose)) {
                throw SifException::conflict('Duplicate or conflicting enrollment validation operation.');
            }
            $seen[$kind]=true;
            // Introducing another review after an economic commitment is not
            // an enrollment backfill: it needs the separate reconciliation path.
            if ($uuid!==$ownOperation && (!in_array($op['STATUS']??null,
                    ['PENDING_VALIDATION','READY_FOR_PAYMENT',NoviceSecretaryOperationPolicy::REVIEW_COMPLETE],true)
                || !empty($op['UUID_INTENT']) || !empty($op['UUID_PAYMENT']) || !empty($op['UUID_FACTURA']))) {
                throw SifException::conflict('Committed enrollment operation cannot gain another review implicitly.');
            }
            $people=self::rows($db,'SELECT PARTY_KEY,PARTY_ROLE,NIF_CIF,SNAPSHOT_JSON
                FROM commercial_operation_party WHERE UUID_OPERATION=? FOR UPDATE',[$uuid]);
            $academic=[];
            foreach ($people as $person) {
                $role=(string)($person['PARTY_ROLE']??'');
                if (in_array($role,['PAYER','BILLING_RECIPIENT','BANK_PAYER','INVOICE_PAYER','INVOICE_RECIPIENT','FISCAL_RECIPIENT'],true)) {
                    // The staging inputs contain no approved payer contract.
                    throw SifException::conflict('Enrollment payer requires explicit reconciliation before another review.');
                }
                \Prisma\Sif\Repository\CommercialOperationPartyRepository::assertAcademicBeneficiaryRole($role);
                $academic[]=$person;
            }
            if (count($academic)!==1 || trim((string)($academic[0]['PARTY_KEY']??''))===''
                || self::identity((string)($academic[0]['NIF_CIF']??''))!==$identity) {
                throw SifException::conflict('Enrollment validation participants disagree.');
            }
            if ($kind==='NOVICE') self::assertNoviceValidation($db,$op,(string)$academic[0]['PARTY_KEY']);
        }
    }

    private static function purpose(array $op,int $id,string $course,int $idpag): string
    {
        if (($op['PRODUCT_TYPE']??null)!=='CURS' || ($op['PRODUCT_CODE']??null)!==$course
            || (string)($op['SOURCE_ID']??'')!==(string)$id) {
            throw SifException::conflict('Another enrollment product is already staged.');
        }
        $key=(string)($op['IDEMPOTENCY_KEY']??'');
        $price=json_decode((string)($op['PRICE_SNAPSHOT_JSON']??''),true);
        if (($op['SOURCE_TYPE']??null)==='CURS'
            && ($key==='NOVICE|JASOM|INSCRIPCIO:'.$id && $course==='JASOM'
                || $key==='NOVICE|REVIEW|INSCRIPCIO:'.$id && is_array($price)
                    && ($price['schema']??null)===NoviceSecretaryOperationPolicy::REVIEW_SCHEMA
                    && ($price['idpag']??null)===$idpag)) {
            NoviceSecretaryOperationPolicy::administrative($op);
            return 'NOVICE';
        }
        if (($op['SOURCE_TYPE']??null)==='INSCRIPCIO' && is_array($price)
            && ($key==='UC020B|WEB_PENDING|ID_INSC:'.$id
                    && ($price['schema']??null)==='UC020B_WEB_PENDING_V1'
                    && preg_match('/^[a-f0-9]{64}$/D',(string)($price['request_sha256']??''))===1
                || $key==='UC020B|LEGACY_PENDING|ID_INSC:'.$id
                    && ($price['schema']??null)==='UC020B_LEGACY_PENDING_V1'
                    && preg_match('/^[a-f0-9]{64}$/D',(string)($price['legacy_binding_sha256']??''))===1)
            && ($price['source_id']??null)===$id && ($price['idpag']??null)===$idpag
        ) {
            return 'DOCUMENTARY';
        }
        throw SifException::conflict('Enrollment operation has no approved validation purpose.');
    }

    private static function identity(string $value): string
    { return strtoupper((string)preg_replace('/[\s.\-]+/u','',trim($value))); }

    private static function assertNoviceValidation(\PDO $db,array $op,string $party): void
    {
        $rows=self::rows($db,"SELECT UUID_VALIDATION,SUBJECT_PARTY_KEY,STATUS,RULE_VERSION,RULE_SNAPSHOT_JSON
            FROM discount_validation WHERE UUID_OPERATION=? AND DISCOUNT_TYPE='NOVICE_TEACHER'"
            .($db->inTransaction()?' FOR UPDATE':''),[(string)$op['UUID_OPERATION']]);
        $snapshot=count($rows)===1?json_decode((string)($rows[0]['RULE_SNAPSHOT_JSON']??''),true):null;
        $states=($op['STATUS']??null)==='PENDING_VALIDATION'?['PENDING']:['VALIDATED','REJECTED'];
        if (count($rows)!==1 || ($rows[0]['SUBJECT_PARTY_KEY']??null)!==$party
            || !in_array($rows[0]['STATUS']??null,$states,true) || !is_array($snapshot)
            || ($snapshot['origin_program']??null)!==($op['PRODUCT_CODE']??null)
            || ($snapshot['secretary_manual_review_required']??$snapshot['secretary_manual_review']??false)!==true) {
            throw SifException::conflict('Novice operation has no matching manual validation authority.');
        }
        if (($op['PRODUCT_CODE']??null)!=='JASOM' && ($snapshot['promotion_eligible']??null)!==false) {
            throw SifException::conflict('Non-JASOM novice review cannot grant promotional credit.');
        }
    }
    private static function rows(\PDO $db,string $sql,array $args): array
    {
        $q=$db->prepare($sql);
        if ($q===false || !$q->execute($args)) throw SifException::unavailable('Validation coexistence read failed.');
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($q->errorCode(),['00000','02000'],true))
            throw SifException::unavailable('Validation coexistence read incomplete.');
        return $rows;
    }
}
