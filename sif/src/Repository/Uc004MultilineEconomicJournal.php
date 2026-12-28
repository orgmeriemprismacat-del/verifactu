<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupedUc004Coverage;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\Uc004MultilineEconomicPlan as Plan;
use Prisma\Sif\Service\Uc004MultilineModel;

/**
 * Append-only attribution of native fiscal/monetary facts. Never creates a
 * fiscal document or a payment; must run inside their owning transaction.
 * Fails closed for missing evidence or ambiguous native receipt scope.
 */
final class Uc004MultilineEconomicJournal
{
    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function one(PDO $db,string $sql,array $args):array
    {
        $rows=self::rows($db,$sql,$args);
        if(count($rows)!==1)throw SifException::conflict('Missing or ambiguous UC004 native evidence');
        return $rows[0];
    }

    private static function json(string $raw):array
    {
        $v=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        if(!is_array($v))throw SifException::conflict('Invalid UC004 persisted evidence');
        return $v;
    }

    private static function hash(array $value):string
    {
        return (new PayloadIdempotencyValidator())->calculateHash($value);
    }

    private static function signedCents(mixed $v):int
    {
        $s=(string)$v;
        return str_starts_with($s,'-')?-Plan::cents(substr($s,1)):Plan::cents($s);
    }

    /** Root invoice row is the first lock for all journal reads and appends. */
    private static function origin(PDO $db,string $uuid):array
    {
        if(!$db->inTransaction())throw SifException::conflict('UC004 journal requires native owning transaction');
        $f=self::one($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        if(!GroupedUc004Coverage::isCandidateKey($f['IDEMPOTENCY_KEY'])||$f['TIPUS_FACTURA']!=='F1'
            ||$f['TIPUS_SERIE']!=='A'||(int)$f['EMESA_ABANS_COBRAMENT']!==1
            ||!in_array($f['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true))
            throw SifException::conflict('UC004 invalid original fiscal document');
        $profile=self::one($db,"SELECT VERSION_NO,SNAPSHOT_HASH,BILLING_SNAPSHOT_JSON FROM billing_profile_history
            WHERE SUBJECT_TYPE='FACTURA' AND SUBJECT_ID=? FOR UPDATE",[$uuid]);
        $p=self::json($profile['BILLING_SNAPSHOT_JSON']);$hash=self::hash($p);
        if((int)$profile['VERSION_NO']!==1||!hash_equals($hash,$profile['SNAPSHOT_HASH'])
            ||!hash_equals($hash,$f['IDEMPOTENCY_PAYLOAD_HASH'])||$p['idempotency_key']!==$f['IDEMPOTENCY_KEY']
            ||($p['uc004_context']['line_schema']??null)!==Uc004MultilineModel::SCHEMA
            ||Plan::cents((string)$f['TOTAL'])!==Plan::cents($p['totals']['total']))
            throw SifException::conflict('UC004 original acceptance mismatch');
        self::one($db,"SELECT ID FROM sif_audit_event WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=?
            AND ACTION='CONFIRM_FISCAL_SNAPSHOT' AND RESULT='SUCCEEDED' AND AFTER_HASH=? FOR UPDATE",[$uuid,$hash]);
        $record=self::one($db,"SELECT PAYLOAD_JSON FROM factura_registres WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA' FOR UPDATE",[$uuid]);
        $alta=self::json($record['PAYLOAD_JSON']);
        foreach(['lines','relations','totals'] as $field)
            if(!hash_equals(self::hash($p[$field]),self::hash($alta[$field]??[])))
                throw SifException::conflict('UC004 ALTA differs from accepted draft');
        $lines=self::rows($db,'SELECT * FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE FOR UPDATE',[$uuid]);
        if(count($lines)!==count($p['lines']))throw SifException::conflict('UC004 fiscal line count changed');
        foreach($lines as $i=>$line){
            $approved=$p['lines'][$i];
            if((int)$line['ORDRE']!==$i+1||(int)$line['ID']<=0||$line['CONCEPTE']!==$approved['concept']
                ||(string)($line['DETALL']??'')!==(string)($approved['detail']??'')
                ||(string)($line['SOURCE_TYPE']??'')!==(string)($approved['source_type']??'')
                ||(string)($line['SOURCE_ID']??'')!==(string)($approved['source_id']??'')
                ||$line['IVA_REGIM']!==$approved['iva_regim'])
                throw SifException::conflict('UC004 persisted fiscal line mismatch');
            foreach(['IMPORT_BASE'=>'import_base','DESC_IMPORT'=>'discount_amount','BASE_IMPOSABLE'=>'taxable_base',
                'IVA_PCT'=>'iva_pct','IVA_IMPORT'=>'iva_import','TOTAL'=>'total'] as $col=>$field)
                if(Plan::cents((string)$line[$col])!==Plan::cents($approved[$field]))
                    throw SifException::conflict('UC004 persisted fiscal amount mismatch');
        }
        $map=Uc004MultilineModel::validate($p);
        $claims=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDEMPOTENCY_KEY FROM invoice_before_payment_coverage WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        $rels=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE,ID_FACTURA_LINIA FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        $members=GroupedUc004Coverage::bind($map,$claims,$rels,$lines[0],$f['IDEMPOTENCY_KEY']);
        return ['hash'=>$hash,'targets'=>Plan::targets($p),'course_line_id'=>(int)$lines[0]['ID'],'uuid'=>$uuid,'lines'=>$p['lines'],'billing'=>$p['billing'],'context'=>$p['uc004_context'],'members'=>$members];
    }

    private static function nativeReceipt(PDO $db,array $origin,array $event):void
    {
        $uuid=$event['uuid'];$root=$origin['uuid'];$kind=$event['kind'];$incoming=in_array($kind,['CHARGE','COMPENSATION'],true);
        $payment=self::one($db,'SELECT UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,IMPORT FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
        $allocations=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
        $sum=0;$own=0;$invoiceParts=[];
        foreach($allocations as $allocation){
            $id=$allocation['UUID_FACTURA'];$amount=Plan::cents((string)$allocation['IMPORT_ASSIGNAT']);
            if(isset($invoiceParts[$id])||$amount<=0||!in_array($allocation['TIPUS_ASSIGNACIO'],match($kind){'CHARGE'=>['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],'COMPENSATION'=>['CREDIT_COMPENSATION'],default=>['INVOICE_REFUND']},true))
                throw SifException::conflict('UC004 ambiguous native receipt allocation');
            $invoiceParts[$id]=$amount;$sum+=$amount;if($id===$root)$own=$amount;
        }
        if($payment['TIPUS_MOVIMENT']!==$kind||$payment['ESTAT']!=='CONFIRMED'
            ||Plan::cents((string)$payment['IMPORT'])!==$sum||$own!==($event['amount']??null)||$own===0)
            throw SifException::conflict('UC004 native receipt does not conserve attributed amount');
        if($kind==='COMPENSATION'){
            $p=self::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
            $credit=self::one($db,'SELECT UUID_CREDIT,IMPORT_ORIGINAL FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE',[$event['credit_uuid']]);
            if($p['METODE']!=='COMPENSACIO'||!\Prisma\Sif\Domain\CreditCompensationReceiptIdentity::matches($p,$credit['UUID_CREDIT'])
                ||self::rows($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND (UUID_CREDIT IS NULL OR UUID_CREDIT<>?)",[$uuid,$credit['UUID_CREDIT']])!==[])
                throw SifException::conflict('UC004 compensation backing identity differs');
        }
        $expected=[]; $refundRoots=[];
        if($incoming){
            foreach($event['allocations'] as $target=>$amount)
                if(str_starts_with($target,'M:'))$expected[$target]=$amount;
        }else{
            foreach($event['refunds'] as $r)
                if(str_starts_with($r['target'],'M:')){
                    $expected[$r['target']]=($expected[$r['target']]??0)+$r['amount'];
                    $refundRoots[$r['charge_uuid'].'|'.$r['target']]=$r['amount'];
                }
        }
        $moves=self::rows($db,'SELECT UUID_MOVEMENT,MOVEMENT_TYPE,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT
            FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
        $actual=[];$actualRoots=[];
        foreach($moves as $m){
            if($m['UUID_FACTURA']!==$root){
                if(!isset($invoiceParts[$m['UUID_FACTURA']]))throw SifException::conflict('UC004 receipt has an orphan fund lot');
                continue;
            }
            $target='M:'.($incoming?$m['ID_INSC_DESTI']:$m['ID_INSC_ORIGEN']);
            if($m['MOVEMENT_TYPE']!==(match($kind){'CHARGE'=>'EXTERNAL_ALLOCATION','COMPENSATION'=>'COMPENSATION_ALLOCATION',default=>'REFUND_EXIT'})
                ||$m['UUID_FACTURA']!==$root
                ||($incoming&&(int)$m['ID_FACTURA_LINIA']!==$origin['course_line_id'])
                ||($kind==='REFUND'&&$m['ID_FACTURA_LINIA']!==null&&(int)$m['ID_FACTURA_LINIA']!==$origin['course_line_id'])
                ||!isset($expected[$target]))
                throw SifException::conflict('UC004 receipt member lot does not belong to original fiscal line');
            $amount=Plan::cents((string)$m['IMPORT']);
            $actual[$target]=($actual[$target]??0)+$amount;
            if($kind==='REFUND'){
                $sources=self::rows($db,"SELECT p.IMPORT,m.UUID_PAYMENT,m.UUID_FACTURA,m.ID_FACTURA_LINIA,m.ID_INSC_DESTI,m.MOVEMENT_TYPE
                    FROM enrollment_fund_movement_provenance p JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
                    WHERE p.UUID_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES' FOR UPDATE",[$m['UUID_MOVEMENT']]);
                $sum=0;
                foreach($sources as $source){
                    if(!in_array($source['MOVEMENT_TYPE'],['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION'],true)||$source['UUID_FACTURA']!==$root
                        ||(int)$source['ID_FACTURA_LINIA']!==$origin['course_line_id']||'M:'.$source['ID_INSC_DESTI']!==$target)
                        throw SifException::conflict('UC004 non-native refund source requires specialized fund owner');
                    $key=$source['UUID_PAYMENT'].'|'.$target;$part=Plan::cents((string)$source['IMPORT']);
                    $actualRoots[$key]=($actualRoots[$key]??0)+$part;$sum+=$part;
                }
                if($sum!==$amount)throw SifException::conflict('UC004 refund lots lack exact original receipt provenance');
            }
        }
        ksort($actual);ksort($expected);ksort($actualRoots);ksort($refundRoots);
        if($actual!==$expected||$actualRoots!==$refundRoots)throw SifException::conflict('UC004 native member lots do not match attribution');
    }

    private static function nativeCreditExit(PDO $db,array $origin,array $event):void
    {
        $uuid=$event['uuid'];$root=$origin['uuid'];
        $credit=self::one($db,'SELECT * FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE',[$uuid]);
        if(!$credit||$credit['UUID_FACTURA_ORIGEN']!==$root||$credit['SOURCE_TYPE']!=='RECTIFICATION'||$credit['UUID_FACTURA_RECTIFICATIVA']!==$event['rectification_uuid']
            ||Plan::cents((string)$credit['IMPORT_ORIGINAL'])!==$event['amount'])
            throw SifException::conflict('UC004 credit origin differs');
        $exit=self::one($db,"SELECT * FROM enrollment_fund_movement WHERE UUID_CREDIT=? AND MOVEMENT_TYPE='CREDIT_CREATE' FOR UPDATE",[$uuid]);
        $target='M:'.$exit['ID_INSC_ORIGEN'];
        if(!$exit||$exit['UUID_FACTURA']!==$root||$exit['UUID_PAYMENT']!==null||$exit['ID_INSC_DESTI']!==null
            ||Plan::cents((string)$exit['IMPORT'])!==$event['amount'])
            throw SifException::conflict('UC004 credit exit differs');
        $actual=[];
        foreach(self::rows($db,"SELECT p.IMPORT,m.UUID_FACTURA,m.UUID_PAYMENT,m.MOVEMENT_TYPE,m.ID_FACTURA_LINIA,m.ID_INSC_DESTI
            FROM enrollment_fund_movement_provenance p JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
            WHERE p.UUID_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES' FOR UPDATE",[$exit['UUID_MOVEMENT']]) as $part){
            if($part['UUID_FACTURA']!==$root||!in_array($part['MOVEMENT_TYPE'],['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION'],true)
                ||(int)$part['ID_FACTURA_LINIA']!==$origin['course_line_id']||'M:'.$part['ID_INSC_DESTI']!==$target)
                throw SifException::conflict('UC004 credit exit crosses its member scope');
            $pay=$part['UUID_PAYMENT'];$actual[$pay]=($actual[$pay]??0)+Plan::cents((string)$part['IMPORT']);
        }
        $expected=[];
        foreach($event['refunds'] as $slice){
            if($slice['target']!==$target)throw SifException::conflict('UC004 credit member differs');
            $expected[$slice['charge_uuid']]=$slice['amount'];
        }
        ksort($actual);ksort($expected);
        if($actual!==$expected||array_sum($actual)!==$event['amount'])
            throw SifException::conflict('UC004 credit exit lacks exact original lot provenance');
    }

    private static function nativeCorrection(PDO $db,array $origin,array $event,array $effect):void
    {
        $uuid=$event['uuid'];
        $rel=self::one($db,'SELECT MODE_RECTIFICACIO FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICADA=? AND UUID_FACTURA_RECTIFICATIVA=? FOR UPDATE',[$origin['uuid'],$uuid]);
        $f=self::one($db,'SELECT TIPUS_SERIE,TIPUS_FACTURA,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        if($rel['MODE_RECTIFICACIO']!==$event['mode']||$f['TIPUS_SERIE']!=='R'||!str_starts_with($f['TIPUS_FACTURA'],'R')
            ||self::signedCents($f['TOTAL'])!==$effect['total'])
            throw SifException::conflict('UC004 native correction mismatch');
        $alta=self::json(self::one($db,"SELECT PAYLOAD_JSON FROM factura_registres WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA' FOR UPDATE",[$uuid])['PAYLOAD_JSON']);
        $proof=$event;unset($proof['uuid']);
        if(!hash_equals(self::hash($proof),self::hash($alta['uc004_multiline_economic_event']??[])))
            throw SifException::conflict('UC004 native correction lacks frozen target effect');
        $lines=self::rows($db,'SELECT BASE_IMPOSABLE,IVA_IMPORT,IVA_PCT,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE FOR UPDATE',[$uuid]);
        if(count($lines)!==count($effect['lines']))throw SifException::conflict('UC004 native correction line count differs');
        foreach(array_values($effect['lines']) as $i=>$expected){
            $line=$lines[$i];
            if(self::signedCents($line['BASE_IMPOSABLE'])!==$expected['base']||self::signedCents($line['IVA_IMPORT'])!==$expected['vat']
                ||self::signedCents($line['TOTAL'])!==$expected['total']||Plan::cents((string)$line['IVA_PCT'])!==$expected['rate']*100)
                throw SifException::conflict('UC004 native correction fiscal lines differ from economic effect');
        }
    }

    private static function verified(PDO $db,array $origin,?array $candidate):array
    {
        $rows=self::rows($db,'SELECT EVENT_UUID,EVENT_KIND,ORIGINAL_SNAPSHOT_HASH,EVENT_HASH,EVENT_JSON
            FROM uc004_multiline_economic_event WHERE UUID_FACTURA=? ORDER BY ID FOR UPDATE',[$origin['uuid']]);
        $events=[];$reused=false;
        foreach($rows as $r){
            $e=self::json($r['EVENT_JSON']);
            if($e['uuid']!==$r['EVENT_UUID']||$e['kind']!==$r['EVENT_KIND']
                ||!hash_equals($origin['hash'],$r['ORIGINAL_SNAPSHOT_HASH'])||!hash_equals(self::hash($e),$r['EVENT_HASH']))
                throw SifException::conflict('UC004 journal proof changed');
            if($candidate!==null&&($candidate['uuid']??null)===$e['uuid']){
                if(!hash_equals(self::hash($e),self::hash($candidate)))throw SifException::conflict('UC004 economic replay changed');
                $reused=true;
            }
            $events[]=$e;
        }
        if($candidate!==null&&!$reused)$events[]=$candidate;
        Plan::replay($origin['targets'],$events);
        $ids=[];$docs=[];$credits=[];$prefix=[];
        foreach($events as $e){
            $prefix[]=$e;
            if($e['kind']==='CORRECTION'){
                $state=Plan::replay($origin['targets'],$prefix);
                self::nativeCorrection($db,$origin,$e,$state['last_correction']);$docs[]=$e['uuid'];
            }elseif($e['kind']==='CREDIT_CREATE'){
                self::nativeCreditExit($db,$origin,$e);$credits[]=$e['uuid'];
            }else{
                self::nativeReceipt($db,$origin,$e);$ids[]=$e['uuid'];
            }
        }
        $state=Plan::replay($origin['targets'],$events);
        // Reject unjournalled native operations rather than infer ownership.
        $native=array_column(self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? FOR UPDATE',[$origin['uuid']]),'UUID_PAYMENT');
        $rects=array_column(self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$origin['uuid']]),'UUID_FACTURA_RECTIFICATIVA');
        $nativeCredits=array_column(self::rows($db,"SELECT UUID_CREDIT FROM enrollment_fund_movement WHERE UUID_FACTURA=? AND MOVEMENT_TYPE='CREDIT_CREATE' FOR UPDATE",[$origin['uuid']]),'UUID_CREDIT');
        sort($nativeCredits);sort($credits);
        if($nativeCredits!==$credits)throw SifException::conflict('UC004 unjournalled credit exit');
        sort($native);sort($ids);sort($rects);sort($docs);
        if($native!==$ids||$rects!==$docs)throw SifException::conflict('UC004 unjournalled native economic operations');
        return ['state'=>$state,'reused'=>$reused,'events'=>$events];
    }

    /** Non-locking discovery only; every monetary command revalidates the
     * complete signed origin after obtaining the member FLOW locks. */
    public static function discover(PDO $db,string $uuid):?array
    {
        $rows=self::rows($db,'SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=?',[$uuid]);
        if(count($rows)!==1||!GroupedUc004Coverage::isCandidateKey($rows[0]['IDEMPOTENCY_KEY']))return null;
        $profiles=self::rows($db,"SELECT BILLING_SNAPSHOT_JSON FROM billing_profile_history WHERE SUBJECT_TYPE='FACTURA' AND SUBJECT_ID=?",[$uuid]);
        if(count($profiles)!==1)return null; // legacy owner still validates its own evidence
        $p=self::json($profiles[0]['BILLING_SNAPSHOT_JSON']);
        if(($p['uc004_context']['line_schema']??null)!==Uc004MultilineModel::SCHEMA)return null;
        return Plan::targets($p);
    }

    public function account(PDO $db,string $uuid):array
    {
        $origin=self::origin($db,$uuid);
        return $origin+self::verified($db,$origin,null);
    }

    /** Consistent read for existing read-only enrollment screens. */
    public static function snapshot(PDO $db,string $uuid):array
    {
        $own=!$db->inTransaction();
        if($own&&!$db->beginTransaction())throw SifException::unavailable('UC004 member snapshot unavailable');
        try {
            $account=(new self())->account($db,$uuid);
            if($own)$db->commit();
            return $account;
        }finally{if($own&&$db->inTransaction())$db->rollBack();}
    }

    /** Strict reader. No write, no simulated receipt, no implicit backfill. */
    public function read(PDO $db,string $uuid):array
    {
        return self::verified($db,self::origin($db,$uuid),null)['state'];
    }

    /** Called after the real native payment/rectification and member fund
     * lots exist, before their transaction commits. Exact replay is a no-op. */
    public function append(PDO $db,string $uuid,array $event):array
    {
        $origin=self::origin($db,$uuid);
        $verified=self::verified($db,$origin,$event);
        if(!$verified['reused']){
            $db->prepare('INSERT INTO uc004_multiline_economic_event
                (UUID_FACTURA,EVENT_UUID,EVENT_KIND,ORIGINAL_SNAPSHOT_HASH,EVENT_HASH,EVENT_JSON)
                VALUES (?,?,?,?,?,?)')->execute([$uuid,$event['uuid'],$event['kind'],$origin['hash'],self::hash($event),
                    json_encode($event,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        }
        return $verified;
    }
}
