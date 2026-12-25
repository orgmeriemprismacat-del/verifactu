<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** One fiscal course line, individual immutable UC004 origin capacities. */
final class GroupedUc004Coverage
{
    public const SCHEMA = 'UC004_GROUPED_COURSE_V1';
    private const PREFIX = 'INTRANET|FACTURA_ABANS_COBRAR|SEL:';

    public static function normalizeAdditionalDetail(mixed $detail): string
    {
        if (!is_string($detail) || strlen($detail)>500 || preg_match('//u',$detail)!==1
            || preg_match('/[\x00-\x09\x0b-\x1f\x7f<>]|\p{Cf}/u',$detail)===1
            || ($detail!=='' && preg_match('/\A[\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD',$detail)!==1))
            throw SifException::validation('Invalid UC004 additional detail');
        return trim($detail);
    }

    /** Validate the accepted payload at issuance and again on every economic read.
     * Each relation records its own amount in the immutable fiscal record and UC069 snapshot.
     * No additional fiscal lines and no second mutable monetary ledger.
     */
    public static function validate(array $p): ?array
    {
        $ctx=$p['uc004_context']??[];
        if (($ctx['line_schema']??null)!==self::SCHEMA) {
            foreach (($p['relations']??[]) as $r) {
                if (is_array($r)&&array_key_exists('uc004_amount',$r)) throw SifException::conflict('Grouped amount requires grouped contract');
            }
            return null;
        }
        $lines=$p['lines']??null;$rels=$p['relations']??null;$ids=$ctx['inscription_ids']??null;
        $key=$p['idempotency_key']??null;
        if (($p['uc004_invoice_before_payment']??null)!==1 || ($p['emesa_abans_cobrament']??null)!==1
            || ($p['source_channel']??null)!=='INTRANET'||($p['series']??null)!=='A'||($p['type']??null)!=='F1'
            || !is_string($key)||!str_starts_with($key,self::PREFIX)||isset($p['payment'])
            || !is_array($lines)||!array_is_list($lines)||count($lines)!==1
            || !is_array($rels)||!array_is_list($rels)||count($rels)<1||count($rels)>200
            || !is_array($ids)||!array_is_list($ids)||count($ids)!==count($rels))
            throw SifException::conflict('Invalid grouped UC004 fiscal scope');
        $l=$lines[0];$map=[];$sum=0;
        foreach($rels as $r){
            $id=$r['source_id']??null;
            if(($r['source_type']??null)!=='INSCRIPCIO'||($r['relation_type']??null)!=='ORIGIN'
                ||!is_int($id)||$id<1||isset($map[$id]))
                throw SifException::conflict('Invalid grouped UC004 origin');
            $amount=self::cents($r['uc004_amount']??null);
            if($amount<=0||$sum>999999999999-$amount)throw SifException::conflict('Invalid grouped UC004 amount');
            $sum+=$amount;$map[$id]=['amount'=>$r['uc004_amount'],'idpag'=>$r['idpag']??null];
        }
        ksort($map,SORT_NUMERIC);
        if(array_keys($map)!==$ids)throw SifException::conflict('Grouped UC004 member set changed');
        $detail=$ctx['participant_detail']??null;$extra=self::normalizeAdditionalDetail($ctx['additional_detail']??null);
        if(!is_string($detail)||!str_starts_with($detail,'Realitzat per: ')||!str_ends_with($detail,'.')
            ||!is_string($l['concept']??null)||$l['concept']!==($ctx['course_title']??null)
            ||strlen($l['concept'])>720||preg_match_all('/./us',$l['concept'])>180
            ||($l['detail']??null)!==$detail.($extra===''?'':"\n".$extra)
            ||strlen($l['detail'])>64000||preg_match('//u',$l['detail'])!==1
            ||preg_match('/[\x00-\x09\x0b-\x1f\x7f<>]|\p{Cf}/u',$l['detail'])===1
            ||($l['quantity']??null)!=='1.00'||($l['iva_regim']??null)!=='EXEMPT'
            ||($l['exemption_reason']??null)!=='E1'
            ||self::cents($l['discount_amount']??null)!==0||self::cents($l['iva_import']??null)!==0
            ||self::cents($p['totals']['discount']??null)!==0||self::cents($p['totals']['iva_import']??null)!==0)
            throw SifException::conflict('Invalid grouped course fiscal line');
        foreach(['unit_price','base','import_base','taxable_base','total'] as $field)
            if(self::cents($l[$field]??null)!==$sum)throw SifException::conflict('Grouped line and member capacity disagree');
        foreach(['total','import_base','taxable_base'] as $field)
            if(self::cents($p['totals'][$field]??null)!==$sum)throw SifException::conflict('Grouped header and member capacity disagree');
        if(count($map)===1){
            if(($l['source_type']??null)!=='INSCRIPCIO'||($l['source_id']??null)!==$ids[0])
                throw SifException::conflict('Single member UC004 anchor changed');
        }elseif(($l['source_type']??null)!=='CURS'||isset($l['source_id'])){
            throw SifException::conflict('Shared UC004 line must not impersonate a member');
        }
        return $map;
    }

    /** Only called once a shared course line is detected; failure must not
     * degrade to assigning the full invoice total to a single enrollment.
     * Lock all relevant records if the invoking receipt owns a transaction.
     */
    public static function readAll(PDO $db,string $uuid,bool $locked):array
    {
        if($locked&&!$db->inTransaction())throw SifException::conflict('Grouped coverage requires owning transaction');
        $suffix=$locked?' FOR UPDATE':'';
        $f=self::rows($db,'SELECT IDEMPOTENCY_KEY,IDEMPOTENCY_PAYLOAD_HASH,ESTAT_FACTURA,TIPUS_FACTURA,TIPUS_SERIE,EMESA_ABANS_COBRAMENT,TOTAL
            FROM factura WHERE UUID_FACTURA=?'.$suffix,[$uuid],1)[0]??null;
        if(!$f||!str_starts_with((string)$f['IDEMPOTENCY_KEY'],self::PREFIX)||$f['ESTAT_FACTURA']!=='ISSUED'
            ||$f['TIPUS_FACTURA']!=='F1'||$f['TIPUS_SERIE']!=='A'||(string)$f['EMESA_ABANS_COBRAMENT']!=='1')
            throw SifException::conflict('Invalid grouped UC004 invoice');
        $profile=self::rows($db,"SELECT SNAPSHOT_HASH,BILLING_SNAPSHOT_JSON,VERSION_NO FROM billing_profile_history
            WHERE SUBJECT_TYPE='FACTURA' AND SUBJECT_ID=?".$suffix,[$uuid],1)[0]??null;
        if(!$profile||(int)$profile['VERSION_NO']!==1)throw SifException::conflict('Missing grouped UC069 acceptance');
        $p=json_decode((string)$profile['BILLING_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $hash=$profile['SNAPSHOT_HASH'];
        if(!is_array($p)||!is_string($hash)||!hash_equals($hash,(new PayloadIdempotencyValidator())->calculateHash($p))
            ||!hash_equals($hash,(string)$f['IDEMPOTENCY_PAYLOAD_HASH'])||($p['idempotency_key']??null)!==$f['IDEMPOTENCY_KEY']
            ||self::cents($f['TOTAL'])!==self::cents($p['totals']['total']??null))
            throw SifException::conflict('Grouped acceptance differs from invoice');
        $map=self::validate($p);
        if($map===null||count($map)<2)throw SifException::conflict('No grouped UC004 member proof');
        if(count(self::rows($db,"SELECT AFTER_HASH FROM sif_audit_event WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=?
            AND ACTION='CONFIRM_FISCAL_SNAPSHOT' AND RESULT='SUCCEEDED' AND AFTER_HASH=?".$suffix,[$uuid,$hash],1))!==1
            ||count(self::rows($db,"SELECT UUID_FACTURA FROM factura_registres WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA'".$suffix,[$uuid],1))!==1
            ||self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1'.$suffix,[$uuid,$uuid],1)!==[])
            throw SifException::conflict('Grouped fiscal evidence requires reconciliation');
        $line=self::rows($db,'SELECT ID,ORDRE,SOURCE_TYPE,SOURCE_ID,CONCEPTE,DETALL,TOTAL FROM factura_linia WHERE UUID_FACTURA=?'.$suffix,[$uuid],1)[0]??null;
        $approved=$p['lines'][0];
        if(!$line||(int)$line['ID']<=0||(int)$line['ORDRE']!==1||$line['SOURCE_TYPE']!=='CURS'||$line['SOURCE_ID']!==null
            ||$line['CONCEPTE']!==$approved['concept']||$line['DETALL']!==$approved['detail']
            ||self::cents($line['TOTAL'])!==self::cents($approved['total']))
            throw SifException::conflict('Grouped persisted line differs from acceptance');
        $claims=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDEMPOTENCY_KEY FROM invoice_before_payment_coverage WHERE UUID_FACTURA=?'.$suffix,[$uuid],200);
        $rels=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE,ID_FACTURA_LINIA FROM fact_rels WHERE UUID_FACTURA=?'.$suffix,[$uuid],200);
        return self::bind($map,$claims,$rels,$line,$f['IDEMPOTENCY_KEY']);
    }

    public static function bind(array $map,array $claims,array $rels,array $line,string $key):array
    {
        $seen=[];$bound=[];
        foreach($claims as $c){
            $id=(int)($c['SOURCE_ID']??0);
            if(!isset($map[$id])||isset($seen[$id])||(string)$id!==(string)$c['SOURCE_ID']
                ||$c['SOURCE_TYPE']!=='INSCRIPCIO'||$c['IDEMPOTENCY_KEY']!==$key)
                throw SifException::conflict('Invalid grouped coverage claim');
            $seen[$id]=true;
        }
        foreach($rels as $r){
            $id=(int)($r['SOURCE_ID']??0);
            if(!isset($seen[$id])||isset($bound[$id])||(string)$id!==(string)$r['SOURCE_ID']
                ||$r['SOURCE_TYPE']!=='INSCRIPCIO'||$r['RELATION_TYPE']!=='ORIGIN'
                ||(string)$r['ID_FACTURA_LINIA']!==(string)$line['ID']
                ||(string)($r['IDPAG']??'')!==(string)($map[$id]['idpag']??''))
                throw SifException::conflict('Invalid grouped fiscal line relation');
            $bound[$id]=array_replace($line,['TOTAL'=>$map[$id]['amount'],'IDPAG'=>$map[$id]['idpag'],'SHARED_UC004'=>true]);
        }
        ksort($bound,SORT_NUMERIC);
        if(array_keys($bound)!==array_keys($map)||count($seen)!==count($map))throw SifException::conflict('Incomplete grouped coverage');
        return $bound;
    }

    public static function belongsToMember(array $movement,int $id):bool
    {
        $field=($movement['MOVEMENT_TYPE']??null)==='REFUND_EXIT'?'ID_INSC_ORIGEN':'ID_INSC_DESTI';
        return (string)($movement[$field]??'')===(string)$id;
    }

    private static function cents(mixed $v):int
    {
        if(!is_string($v)||preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$v)!==1)
            throw SifException::conflict('Invalid grouped exact monetary amount');
        return (int)str_replace('.','',$v);
    }

    private static function rows(PDO $db,string $sql,array $args,int $limit):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('Grouped evidence unavailable');
        try{$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)>$limit||$q->errorCode()!=='00000')throw SifException::conflict('Grouped evidence ambiguous');
            return $rows;
        }finally{$q->closeCursor();}
    }
}
