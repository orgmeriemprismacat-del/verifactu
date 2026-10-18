<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Read-only UC111 balance for an already authenticated WEB enrollment. */
final class NovicePromotionVerifiedHolderSummary
{
    public function byEnrollment(\PDO $sif, \PDO $web, int $enrollmentId): array
    {
        if ($enrollmentId < 1 || $sif->inTransaction() || $web->inTransaction()) {
            throw SifException::validation('Invalid private balance context.');
        }
        $s = $sif->prepare("SELECT op.UUID_OPERATION, cp.PARTY_KEY, cp.NIF_CIF,
                         dv.SUBJECT_PARTY_KEY, dv.STATUS AS DECISION
            FROM commercial_operation op
            JOIN commercial_operation_party cp
              ON cp.UUID_OPERATION=op.UUID_OPERATION AND cp.PARTY_ROLE='PARTICIPANT'
            JOIN discount_validation dv
              ON dv.UUID_OPERATION=op.UUID_OPERATION AND dv.DISCOUNT_TYPE='NOVICE_TEACHER'
            WHERE op.SOURCE_TYPE='CURS' AND op.PRODUCT_TYPE='CURS'
              AND op.PRODUCT_CODE='JASOM' AND op.SOURCE_ID=? LIMIT 2");
        $s->execute([(string)$enrollmentId]);
        $rows=$s->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)!==1 || trim((string)$rows[0]['PARTY_KEY'])===''
            || !hash_equals((string)$rows[0]['PARTY_KEY'],(string)$rows[0]['SUBJECT_PARTY_KEY'])
            || !in_array((string)$rows[0]['DECISION'],['PENDING','VALIDATED','REJECTED'],true)) {
            throw SifException::conflict('JASOM holder association is not unique.');
        }
        $w=$web->prepare("SELECT i.DNI,i.CURS,r.VALIDAT
                           FROM inscripcions i JOIN recent_titulat r ON r.ID_INSC=i.ID
                           WHERE i.ID=? AND i.CURS='JASOM' LIMIT 2");
        $w->execute([$enrollmentId]);
        $legacy=$w->fetchAll(\PDO::FETCH_ASSOC);
        if(count($legacy)!==1 || (string)$legacy[0]['CURS']!=='JASOM') {
            throw SifException::conflict('JASOM holder is not available.');
        }
        $valid=NovicePromotionLegacyStatus::fromDatabase($legacy[0]['VALIDAT']??null);
        $expected=$valid===1?'VALIDATED':($valid===2?'REJECTED':'PENDING');
        if($expected!==$rows[0]['DECISION']) {
            throw SifException::conflict('WEB and SIF decisions are inconsistent.');
        }
        $id=static fn(string $v):string=>strtoupper((string)preg_replace('/[\s.\-]+/u','',trim($v)));
        $sifId=$id((string)$rows[0]['NIF_CIF']);
        if ($sifId==='' || !hash_equals($sifId,$id((string)$legacy[0]['DNI']))) {
            throw SifException::conflict('WEB/SIF holder mismatch.');
        }
        // Read the canonical ledger, even if this selected enrollment is
        // pending/rejected: a previous eligible JASOM could hold a valid
        // one-time right, and monetary credit has its own origin. A read does
        // not create a grant or treat manual approval as cash settlement.
        $summary=(new StudentBalanceSummaryService())->byIdentity($sif,$sifId);
        return self::publicProjection($summary);
    }

    public static function emptyBalance(): array
    {
        return ['total_available_amount'=>'0.00','monetary_available_amount'=>'0.00',
                'promotional_available_amount'=>'0.00','monetary_credits'=>[],
                'promotional_rights'=>[]];
    }

    /** Preserve allowed fields only; no identity, UUID, code, token, provider detail. */
    public static function publicProjection(array $summary): array
    {
        $money=[];
        foreach (['total_available_amount','monetary_available_amount','promotional_available_amount'] as $field) {
            $raw=$summary[$field]??null;
            if(!is_string($raw)||preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$raw)!==1) {
                throw SifException::conflict('Student balance contains an invalid amount.');
            }
            $money[$field]=$raw;
        }
        $rights=$summary['details']['promotional_rights']??null;
        if(!is_array($rights)||!array_is_list($rights)||count($rights)>100) {
            throw SifException::conflict('Student balance list is invalid.');
        }
        $monetary=$summary['details']['monetary_credits']??null;
        if(!is_array($monetary)||!array_is_list($monetary)||count($monetary)>100){
            throw SifException::conflict('Student credit list is invalid.');
        }
        $safeCredits=[];
        foreach($monetary as $credit){
            if(!is_array($credit)||!is_string($credit['source_type']??null)
                || !is_string($credit['original_amount']??null)
                || !is_string($credit['available_amount']??null)
                || !is_string($credit['status']??null)
                || !preg_match('/^[A-Z0-9_]{1,45}$/D',$credit['source_type'])){
                throw SifException::conflict('Student credit row is invalid.');
            }
            foreach(['original_amount','available_amount'] as $field){
                if(!preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$credit[$field])){
                    throw SifException::conflict('Student credit amount is invalid.');
                }
            }
            $safeCredits[]=['source_type'=>$credit['source_type'],
                'original_amount'=>$credit['original_amount'],
                'available_amount'=>$credit['available_amount'],
                'status'=>$credit['status']];
        }
        $filtered=[];
        foreach($rights as $right){
            if(!is_array($right))throw SifException::conflict('Invalid promotional right.');
            $item=[];
            foreach(['display_status','original_amount','applied_amount','reserved_amount',
                     'available_amount','issued_at','expires_at'] as $key){
                if(!is_string($right[$key]??null))throw SifException::conflict('Incomplete promotional right.');
                $item[$key]=$right[$key];
            }
            foreach(['original_amount','applied_amount','reserved_amount','available_amount'] as $field){
                if(!preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$item[$field])){
                    throw SifException::conflict('Promotion amount is invalid.');
                }
            }
            if(!in_array($item['display_status'],['ACTIVE','GRANTED','DELIVERED','CODE_PREPARED',
                'PARTIALLY_USED','PARTIALLY_RESERVED','CANCELLED','EXPIRED','EXHAUSTED'],true)){
                throw SifException::conflict('Promotion status is invalid.');
            }
            $origin=$right['origin']??null;
            if(!is_array($origin) || !is_string($origin['product_code']??null)
                || !is_string($origin['product_edition']??null)) {
                throw SifException::conflict('Incomplete promotional origin.');
            }
            $item['origin']=['product_code'=>$origin['product_code'],
                             'product_edition'=>$origin['product_edition']];
            // Application amounts and destination product are shown without invoices or internal IDs.
            $apps=$right['applications']??null;
            if(!is_array($apps)||!array_is_list($apps)||count($apps)>200) {
                throw SifException::conflict('Invalid promotional application list.');
            }
            $item['applications']=[];
            foreach($apps as $app){
                if(!is_array($app) || !is_string($app['status']??null)
                    || !is_string($app['amount']??null)
                    || !is_string($app['destination_product_code']??null)) {
                    throw SifException::conflict('Invalid promotional application.');
                }
                if(!preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$app['amount'])){
                    throw SifException::conflict('Promotion application amount is invalid.');
                }
                $item['applications'][]=['status'=>$app['status'],'amount'=>$app['amount'],
                    'destination_product_code'=>$app['destination_product_code']];
            }
            $filtered[]=$item;
        }
        return $money+['monetary_credits'=>$safeCredits,'promotional_rights'=>$filtered];
    }
}
