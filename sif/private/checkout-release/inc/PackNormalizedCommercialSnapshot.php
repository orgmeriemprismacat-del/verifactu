<?php
declare(strict_types=1);

/** Derived checkout-only metadata from the independent WEB normalization
 * journal. Never writes OBSERVACIONS or changes a frozen intent/invoice. */
final class PackNormalizedCommercialSnapshot
{
    private const MARKERS=['PACK','PACK_ORDINAL','PACK_BASE','PACK_DISCOUNT','PACK_DISCOUNT_PCT','PACK_TOTAL'];
    private static function cents(string $v):int{
        if(!preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',$v))throw new RuntimeException('PACK_NORMALIZATION_SNAPSHOT_INVALID');
        [$a,$b]=array_pad(explode('.',$v,2),2,'');
        return (int)$a*100+(int)str_pad($b,2,'0');
    }
    private static function money(int $v):string{return intdiv($v,100).'.'.str_pad((string)($v%100),2,'0',STR_PAD_LEFT);}
    public static function needsOverlay(array $rows):bool{
        foreach($rows as $r){
            $meta=[];
            foreach(preg_split('/\s+/',trim((string)($r['OBSERVACIONS']??'')))?:[] as $token){
                $p=explode('|',$token,2);
                if(count($p)===2&&in_array(strtoupper($p[0]),self::MARKERS,true))$meta[strtoupper($p[0])]=$p[1];
            }
            foreach(self::MARKERS as $m)if(!isset($meta[$m]))return true;
            if(self::cents($meta['PACK_TOTAL'])!==self::cents((string)$r['A_PAGAR']))return true;
        }
        return false;
    }
    public static function overlay(array $rows,int $idpag,string $payload):array{
        $p=json_decode($payload,true,64,JSON_THROW_ON_ERROR);
        if(!is_array($p)||!is_int($p['pack_id']??null)||$p['pack_id']<=0||!is_array($p['lines']??null)||count($p['lines'])!==count($rows))
            throw new RuntimeException('PACK_NORMALIZATION_SNAPSHOT_INVALID');
        $lines=[];$ordinal=0;
        foreach($p['lines'] as $l){
            if(!is_int($l['id']??null)||$l['id']<=0||isset($lines[$l['id']])||($l['ordinal']??null)!==++$ordinal
                ||!is_int($l['base_cents']??null)||!is_int($l['net_cents']??null)||$l['base_cents']<0||$l['base_cents']>999999999999
                ||$l['net_cents']<0||$l['net_cents']>$l['base_cents']||($l['fee_cents']??null)!==0)
                throw new RuntimeException('PACK_NORMALIZATION_SNAPSHOT_INVALID');
            $lines[$l['id']]=$l;
        }
        foreach($rows as &$r){
            $id=(int)$r['ID'];$l=$lines[$id]??null;
            if($l===null||(int)$r['IDPAG']!==$idpag||$l['net_cents']!==self::cents((string)$r['A_PAGAR'])
                ||($l['observations_sha256']??null)!==hash('sha256',(string)($r['OBSERVACIONS']??'')))
                throw new RuntimeException('PACK_NORMALIZATION_SNAPSHOT_DRIFT');
            unset($lines[$id]);
            $tokens=[];
            foreach(preg_split('/\s+/',trim((string)($r['OBSERVACIONS']??'')))?:[] as $token){
                if($token!==''&&!in_array(strtoupper(explode('|',$token,2)[0]),self::MARKERS,true))$tokens[]=$token;
            }
            $base=$l['base_cents'];$net=$l['net_cents'];$d=$base-$net;
            $pct=$base?intdiv($d*10000+intdiv($base,2),$base):0;
            array_push($tokens,'PACK|'.$p['pack_id'],'PACK_ORDINAL|'.$l['ordinal'],'PACK_BASE|'.self::money($base),
                'PACK_DISCOUNT|'.self::money($d),'PACK_DISCOUNT_PCT|'.self::money($pct),'PACK_TOTAL|'.self::money($net));
            $r['OBSERVACIONS']=implode(' ',$tokens);
        }
        unset($r);
        if($lines)throw new RuntimeException('PACK_NORMALIZATION_SNAPSHOT_DRIFT');
        return $rows;
    }
}
