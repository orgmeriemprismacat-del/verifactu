<?php
declare(strict_types=1);
// Pure contract shared by the read-only source planner and gated PROD motor.
final class MigrationInitialSource
{
    const FORMAT='GESTIO_INITIAL_WEB_V1';
    const PAGE=500;
    public static function check(bool $ok,string $code):void{if(!$ok)throw new DomainException($code);}
    public static function hash(mixed $v):string{return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));}
    /** Strengthen only the isolated migration session, never server/global
     * settings. Retain all original SQL modes; no disabling integrity checks.
     * A legacy value rejected by strict MySQL still blocks the actual lot. */
    public static function sessionProfile(array $v):array{
        return ['utf8mb4'=>($v['cs']??null)==='utf8mb4','foreign_keys'=>(int)($v['fk']??0)===1,
            'unique_checks'=>(int)($v['uq']??0)===1,'strict'=>in_array('STRICT_ALL_TABLES',explode(',',(string)($v['modes']??'')),true)
                ||in_array('STRICT_TRANS_TABLES',explode(',',(string)($v['modes']??'')),true)];
    }
    public static function prepareSession(PDO $d):array{
        $query='SELECT @@character_set_connection cs,@@foreign_key_checks fk,@@unique_checks uq,@@session.sql_mode modes';
        $before=$d->query($query)->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($before),'INITIAL_SESSION');
        $profile=self::sessionProfile($before);$transaction=$d->inTransaction();
        if(!$profile['utf8mb4'])self::check($d->exec('SET NAMES utf8mb4')!==false,'INITIAL_SESSION');
        if(!$profile['foreign_keys'])self::check($d->exec('SET SESSION foreign_key_checks=1')!==false,'INITIAL_SESSION');
        if(!$profile['unique_checks'])self::check($d->exec('SET SESSION unique_checks=1')!==false,'INITIAL_SESSION');
        if(!$profile['strict'])self::check($d->exec("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@session.sql_mode,''),'STRICT_ALL_TABLES')")!==false,'INITIAL_SESSION');
        $after=$d->query($query)->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($after)&&$d->inTransaction()===$transaction,'INITIAL_SESSION');
        $effective=self::sessionProfile($after);
        self::check(!in_array(false,$effective,true),'INITIAL_SESSION');
        return ['before'=>$profile,'effective'=>$effective,'strengthened'=>$profile!==$effective];
    }
    public static function digest(array $row,array $cols):string{
        $values=[];
        foreach($cols as $col){
            self::check(array_key_exists($col,$row),'INITIAL_COLUMN');$v=$row[$col];
            if($v!==null&&strtolower($col)==='import'){
                self::check(preg_match('/^(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)===1,'INITIAL_MONEY');
                $v=($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
            }elseif($v!==null)$v=(string)$v;
            $values[]=$v;
        }
        return self::hash($values);
    }
    public static function key(array $row,array $pk):array{
        return array_map(static function($col)use($row){self::check(isset($row[$col]),'INITIAL_KEY');return (string)$row[$col];},$pk);
    }
    public static function page(array $rows,array $spec):string{
        return self::hash(array_map(fn($r)=>[self::key($r,$spec['pk']),self::digest($r,$spec['cols'])],$rows));
    }
    public static function invoice(array $row):string{
        ksort($row,SORT_STRING);return self::digest($row,array_keys($row));
    }
    public static function tables(array $map):array{
        $first=['curs','preu','perfils','provincies','personal','cursos','packs','descomptes','promocions','info_pack','descomptes_grup','respGrups'];
        self::check(count($map)===62&&!array_diff($first,array_keys($map))&&isset($map['inscripcions']),'INITIAL_MAP');
        return [...$first,...array_diff(array_keys($map),$first,['inscripcions']),'inscripcions'];
    }
    public static function hex(mixed $v):bool{return is_string($v)&&preg_match('/^[0-9a-f]{64}$/D',$v)===1;}
    // Inventory contains only bounded page hashes and source PK cursors, never DEV rows.
    public static function groups(array $m,array $map,string $server):array{
        self::check(($m['format']??null)===self::FORMAT&&($m['source']??null)==='gestio'&&($m['server']??null)===$server
            &&($m['page_size']??null)===self::PAGE&&($m['map']??null)===self::hash($map)
            &&($m['finished']??false)===true&&array_keys($m['tables']??[])===self::tables($map),'INITIAL_MANIFEST');
        $groups=[];
        foreach($m['tables'] as $t=>$table){
            $total=$table['count']??null;$pages=$table['pages']??null;
            self::check(is_int($total)&&$total>=0&&is_array($pages)&&array_is_list($pages),'INITIAL_COUNT');
            $after=[];$sum=0;
            foreach($pages as $i=>$p){
                $n=$p['n']??null;$end=$p['end']??null;
                self::check(is_int($n)&&$n>0&&$n<=self::PAGE&&is_array($end)&&array_is_list($end)
                    &&count($end)===count($map[$t]['pk'])&&!array_filter($end,fn($x)=>!is_string($x))
                    &&$end!==$after&&($p['after']??null)===$after&&self::hex($p['digest']??null)
                    &&($i===count($pages)-1||$n===self::PAGE),'INITIAL_PAGE');
                $sum+=$n;
                $groups[]=['class'=>'INITIAL_WEB.'.$t,'table'=>$t,'n'=>$n,'sealed_after'=>$after,'sealed_end'=>$end,
                    'source_digest'=>$p['digest'],'table_count'=>$total,'table_end'=>$i===count($pages)-1];
                $after=$end;
            }
            self::check($sum===$total,'INITIAL_COUNT');
        }
        return $groups;
    }
}
