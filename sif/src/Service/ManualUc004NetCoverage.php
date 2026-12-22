<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Net capacity for the single-course workspace UC004 invoice, whose discount
 * rows deliberately have no enrollment identifier. Never assign a discount
 * row funds. Older UC002 invoices retain the existing attribution rules.
 * Reads the immutable UC069 acceptance, not today's catalog or a UI amount.
 */
final class ManualUc004NetCoverage
{
    private const PREFIX='INTRANET|FACTURA_ABANS_COBRAR|WORKSPACE:';

    public static function isWorkspace(mixed $key):bool
    { return is_string($key)&&str_starts_with($key,self::PREFIX); }

    /**
     * @return ?array The actual positive line ID with its proved net capacity.
     * Null means a different invoice family. A malformed workspace claim is
     * an error, never a fallback into the legacy UC002 reader.
     */
    public static function read(PDO $db,string $invoice,int $id,bool $locked):?array
    {
        if(!$db->inTransaction()&&$locked)throw SifException::conflict('UC004 capacity requires owning transaction');
        $suffix=$locked?' FOR UPDATE':'';
        $f=self::rows($db,'SELECT IDEMPOTENCY_KEY,ESTAT_FACTURA,TIPUS_FACTURA,TIPUS_SERIE,EMESA_ABANS_COBRAMENT,TOTAL
            FROM factura WHERE UUID_FACTURA=?'.$suffix,[$invoice],1)[0]??null;
        if(!is_array($f))throw SifException::conflict('Missing invoice for UC004 capacity');
        if(!self::isWorkspace($f['IDEMPOTENCY_KEY']))return null;
        $key=$f['IDEMPOTENCY_KEY'];
        if($id<1||!preg_match('/^'.preg_quote(self::PREFIX,'/').'([1-9][0-9]*)[:]([1-9][0-9]*)$/D',$key,$m)
            ||$m[1]!== (string)$id||$f['ESTAT_FACTURA']!=='ISSUED'||$f['TIPUS_FACTURA']!=='F1'
            ||$f['TIPUS_SERIE']!=='A'||(string)$f['EMESA_ABANS_COBRAMENT']!=='1')
            throw SifException::conflict('Invalid workspace UC004 fiscal identity');
        $idpag=(int)$m[2];
        if((string)$idpag!==$m[2]||$idpag<1)throw SifException::conflict('Invalid workspace payment identity');
        $claims=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDEMPOTENCY_KEY FROM invoice_before_payment_coverage
            WHERE UUID_FACTURA=?'.$suffix,[$invoice],2);
        $relations=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE FROM fact_rels
            WHERE UUID_FACTURA=?'.$suffix,[$invoice],2);
        if(count($claims)!==1||$claims[0]['SOURCE_TYPE']!=='INSCRIPCIO'||(string)$claims[0]['SOURCE_ID']!==(string)$id
            ||$claims[0]['IDEMPOTENCY_KEY']!==$key||count($relations)!==1
            ||$relations[0]['SOURCE_TYPE']!=='INSCRIPCIO'||(string)$relations[0]['SOURCE_ID']!==(string)$id
            ||(string)$relations[0]['IDPAG']!==(string)$idpag||$relations[0]['RELATION_TYPE']!=='ORIGIN')
            throw SifException::conflict('UC004 coverage or origin not exact');
        if(self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1'.$suffix,[$invoice,$invoice],1)!==[]
            ||count(self::rows($db,"SELECT UUID_FACTURA FROM factura_registres WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA' LIMIT 2".$suffix,[$invoice],2))!==1)
            throw SifException::conflict('UC004 has no unrectified issued coverage');
        $profiles=self::rows($db,"SELECT SNAPSHOT_HASH,BILLING_SNAPSHOT_JSON,VERSION_NO FROM billing_profile_history
            WHERE SUBJECT_TYPE='FACTURA' AND SUBJECT_ID=? ORDER BY VERSION_NO".$suffix,[$invoice],2);
        if(count($profiles)!==1||(int)$profiles[0]['VERSION_NO']!==1)
            throw SifException::conflict('UC004 immutable fiscal acceptance unavailable');
        $profile=$profiles[0];
        $snapshot=json_decode($profile['BILLING_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $hash=$profile['SNAPSHOT_HASH'];
        if(!is_array($snapshot)||!is_string($hash)||!hash_equals($hash,(new PayloadIdempotencyValidator())->calculateHash($snapshot))
            ||($snapshot['idempotency_key']??null)!==$key)
            throw SifException::conflict('UC004 fiscal acceptance differs');
        $audits=self::rows($db,"SELECT REQUEST_ID,ACTOR_ID FROM sif_audit_event
            WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND ACTION='CONFIRM_FISCAL_SNAPSHOT'
            AND RESULT='SUCCEEDED' AND REASON_CODE='UC069_FISCAL_CONFIRMED' AND AFTER_HASH=?".$suffix,[$invoice,$hash],2);
        if(count($audits)!==1)throw SifException::conflict('UC004 fiscal acceptance audit missing');
        $a=$audits[0];
        $dispatch=self::rows($db,"SELECT AFTER_HASH,CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='UC004_WORKSPACE_COMMAND' AND RESOURCE_ID=? AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ?
            AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND REASON_CODE='UC004_WORKSPACE_DISPATCH'".$suffix,
            [$a['REQUEST_ID'],$a['REQUEST_ID'],$a['ACTOR_ID']],2);
        $j=count($dispatch)===1?json_decode($dispatch[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR):null;
        if(!is_array($j)||$dispatch[0]['AFTER_HASH']!==$hash||($j['inscription_id']??null)!==$id
            ||($j['idpag']??null)!==$idpag||($j['idempotency_key']??null)!==$key||($j['amount']??null)!==$f['TOTAL'])
            throw SifException::conflict('UC004 durable dispatch does not bind invoice');
        $lines=self::rows($db,'SELECT ID,ORDRE,SOURCE_TYPE,SOURCE_ID,CONCEPTE,IMPORT_BASE,DESC_IMPORT,DESC_ORIGEN,TOTAL
            FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE,ID'.$suffix,[$invoice],21);
        return self::capacity($snapshot,$lines,$id,$idpag,$f['TOTAL']);
    }

    /** Pure proof of exact original product and signed discount lines. */
    public static function capacity(array $snapshot,array $rows,int $id,int $idpag,string $total):array
    {
        $totals=$snapshot['totals']??[];
        $approved=$snapshot['lines']??null;
        $relations=$snapshot['relations']??null;
        if(($snapshot['uc004_invoice_before_payment']??null)!==1||isset($snapshot['payment'])
            ||($snapshot['uc004_context']['workspace_schema']??null)!=='UC004_MANUAL_CURS_V1'
            ||($snapshot['uc004_context']['inscription_ids']??null)!==[$id]
            ||($snapshot['idempotency_key']??null)!==self::PREFIX.$id.':'.$idpag
            ||!is_array($relations)||count($relations)!==1
            ||($relations[0]['source_type']??null)!=='INSCRIPCIO'||($relations[0]['source_id']??null)!==$id
            ||($relations[0]['idpag']??null)!==$idpag||($relations[0]['relation_type']??null)!=='ORIGIN'
            ||!is_array($approved)||count($approved)!==count($rows)||count($rows)<1||count($rows)>21
            ||self::cents($total)!==self::cents($totals['total']??null))
            throw SifException::conflict('UC004 frozen course and fiscal lines differ');
        $seen=[];$discountIds=[];$gross=0;$discount=0;
        foreach($rows as $i=>$row){
            $line=$approved[$i]??[];
            $lineId=(int)($row['ID']??0);
            if($lineId<1||isset($seen[$lineId])||(int)($row['ORDRE']??0)!==$i+1
                ||($row['CONCEPTE']??null)!==($line['concept']??null)
                ||self::signed($row['TOTAL']??null)!==self::signed($line['total']??null)
                ||self::cents($row['IMPORT_BASE']??null)!==self::cents($line['import_base']??null)
                ||self::cents($row['DESC_IMPORT']??null)!==self::cents($line['discount_amount']??null))
                throw SifException::conflict('UC004 persisted line differs from accepted fiscal line');
            $seen[$lineId]=true;
            $value=self::signed($row['TOTAL']);
            $desc=self::cents($row['DESC_IMPORT']);
            if($i===0){
                if($row['SOURCE_TYPE']!=='INSCRIPCIO'||(string)$row['SOURCE_ID']!==(string)$id
                    ||($line['source_type']??null)!=='INSCRIPCIO'||($line['source_id']??null)!==$id
                    ||$value<=0||$desc!==0||self::cents($row['IMPORT_BASE'])!==$value)
                    throw SifException::conflict('UC004 original product line not exact');
                $gross=$value;
            }else{
                if(trim((string)$row['SOURCE_TYPE'])!==''||trim((string)$row['SOURCE_ID'])!==''
                    ||isset($line['source_type'])||isset($line['source_id'])
                    ||$value>=0||-$value!==$desc||self::cents($row['IMPORT_BASE'])!==0
                    ||trim((string)($row['DESC_ORIGEN']??''))===''||$row['DESC_ORIGEN']!==($line['discount_origin']??null))
                    throw SifException::conflict('UC004 row is not an unassigned approved discount');
                $discount+=$desc;$discountIds[]=$lineId;
            }
        }
        $net=self::cents($total);
        if($net<=0||$gross-$discount!==$net||$gross!==self::cents($totals['import_base']??null)
            ||$discount!==self::cents($totals['discount']??null))
            throw SifException::conflict('UC004 gross less approved discounts does not equal net');
        $anchor=$rows[0];$anchor['TOTAL']=ManualLinkedSettlementPolicy::money($net);
        $anchor['DISCOUNT_LINE_IDS']=$discountIds;
        return $anchor;
    }
    private static function cents(mixed $value):int
    {return ManualLinkedSettlementPolicy::cents($value);}
    private static function signed(mixed $value):int
    {return is_string($value)&&str_starts_with($value,'-')?-self::cents(substr($value,1)):self::cents($value);}
    private static function rows(PDO $db,string $sql,array $args,int $limit):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('UC004 capacity evidence unavailable');
        try{$rows=$q->fetchAll(PDO::FETCH_ASSOC);if(count($rows)>$limit||$q->errorCode()!=='00000')
            throw SifException::conflict('UC004 capacity evidence ambiguous');return $rows;}
        finally{$q->closeCursor();}
    }
}
