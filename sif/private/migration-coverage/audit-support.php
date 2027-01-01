<?php
declare(strict_types=1);
// Narrow observation primitives from the existing final SIF auditor.
// No inclusion of any final audit engine, write helper, or lot implementation.
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);

final class MigrationCoverageSupport
{
    const MAP_SHA='15f6107b0a13402bf1204538756500d546f25256c34dfa635dd3b767417a507e';
    static function check(bool $ok,string $why):void{MigrationInitialSource::check($ok,$why);}
    static function hash(mixed $v):string{return MigrationInitialSource::hash($v);}
    static function read(PDO $d,string $sql,array $args=[]):array{
        self::check($d->inTransaction(),'AUDIT_TRANSACTION');
        // Strict existing observation policy, including no locking/file reads.
        MigrationLiveAnalysis::readSql($sql);
        $q=$d->prepare($sql);$q->execute($args);$r=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();return $r;
    }
    static function map(string $bytes):array{
        $map=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);
        self::check(is_array($map)&&self::hash($map)===self::MAP_SHA&&($map['inscripcions']['pk']??null)===['ID'],'AUDIT_MAP');
        return $map['inscripcions'];
    }
    static function goodCoverage(array $rows,int $id):bool{
        return count($rows)===1&&($rows[0]['UUID_FACTURA']??null)!==null&&$rows[0]['CLAIM_UUID']===$rows[0]['UUID_FACTURA']
            &&$rows[0]['CLAIM_KEY']==='HISTORIC_WEB_FACTURES:'.$id&&$rows[0]['IDEMPOTENCY_KEY']===$rows[0]['CLAIM_KEY']
            &&$rows[0]['ESTAT_FACTURA']==='HISTORICAL'&&$rows[0]['ESTAT_AEAT']==='NO_VERIFACTU'&&$rows[0]['SOURCE_CHANNEL']==='MIGRACIO';
    }
    static function fieldMatch(array $row,array $expect,array $money=[]):bool{
        foreach($expect as $k=>$v)if(!array_key_exists($k,$row)||!(in_array($k,$money,true)?($v===null?$row[$k]===null:self::money($row[$k],$v)):self::same($row[$k],$v)))return false;
        return true;
    }
    static function coverage(PDO $d,array $ids):array{
        return self::groups(self::in($d,"SELECT h.SOURCE_ID AS AUDIT_SOURCE_ID,h.UUID_FACTURA AS CLAIM_UUID,h.IDEMPOTENCY_KEY AS CLAIM_KEY,f.* FROM historical_invoice_legacy_coverage h LEFT JOIN factura f ON f.UUID_FACTURA=h.UUID_FACTURA WHERE h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND h.SOURCE_ID IN",$ids,' ORDER BY h.SOURCE_ID,h.UUID_FACTURA'),'AUDIT_SOURCE_ID');
    }
    static function in(PDO $d,string $prefix,array $ids,string $suffix='',array $first=[]):array{
        $ids=array_values(array_unique($ids));$out=[];
        foreach(array_chunk($ids,500) as $set){
            $q=implode(',',array_fill(0,count($set),'?'));
            array_push($out,...self::read($d,$prefix.' ('.$q.')'.$suffix,[...$first,...$set]));
        }
        return $out;
    }
    static function groups(array $rows,string $col):array{
        $out=[];foreach($rows as $r)$out[(string)$r[$col]][]=$r;return $out;
    }
    static function money(mixed $a,mixed $b):bool{
        try{return $a!==null&&$b!==null&&self::cents($a)===self::cents($b);}catch(DomainException){return false;}
    }
    static function same(mixed $actual,mixed $expected):bool{
        return $actual===null||$expected===null?$actual===$expected:(string)$actual===(string)$expected;
    }
    static function connect(array $engine,array $runtime,array $opts,string $clock):array{
        self::check(($runtime['env']??null)==='production'&&getenv('SIF_ENV')==='production','AUDIT_PROD_ONLY');
        $db=[];$pins=[];
        foreach(['gestio','web','factures'] as $name){
            $pin=$engine['pins'][$name]??null;
            self::check(is_array($pin)&&is_string($pin['server']??null)&&preg_match('/^[a-f0-9-]{36}$/D',$pin['server'])===1
                &&is_string($pin['account']??null)&&$pin['account']!=='','AUDIT_PIN');
            $schema=$pin['schema']??$name;
            self::check(in_array($schema,$name==='web'?['web','web_prisma']:[$name],true),'AUDIT_SCHEMA');
            $raw=$name==='factures'?($runtime['db']??[]):($engine['connections'][$name]??[]);
            self::check(is_array($raw),'AUDIT_CONNECTION');
            // Same real pinned credentials; new connection, no engine/pool and
            // no caller-supplied PDO options. TLS is verified by the observer.
            $bundle=array_intersect_key($raw,array_flip(['dsn','user','password']));
            $ca=$opts['ca'][$name]??'';
            self::check(is_string($ca),'AUDIT_TLS_CONFIG');
            $d=MigrationAnalysisDb::connect($bundle,$schema,$ca,$name!=='gestio');$db[$name]=$d;
            MigrationAnalysisDb::prepareRead($d,$schema,$name!=='gestio');
            MigrationInitialSource::prepareSession($d);
            self::check($d->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ')!==false,'AUDIT_TRANSACTION');
            if($clock==='UTC')self::check($d->exec("SET SESSION time_zone='+00:00'")!==false,'AUDIT_CLOCK');
            self::check($d->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY')!==false&&$d->inTransaction(),'AUDIT_TRANSACTION');
            $actual=self::read($d,'SELECT DATABASE() db,@@server_uuid AS server,CURRENT_USER() AS account,@@session.time_zone AS clock')[0];
            self::check($actual['db']===$schema&&$actual['server']===$pin['server']&&$actual['account']===$pin['account']
                &&($clock!=='UTC'||$actual['clock']==='+00:00'),'AUDIT_PIN_CHANGED');
            // Fingerprint only, not account values/DSN, in checkpoint.
            $pins[$name]=self::hash([$schema,$actual['server'],$actual['account']]);
        }
        return [$db,$pins];
    }
    // Same exact decimal grammar as the canonical migration cents helper.
    static function cents(mixed $v):int{
        self::check(preg_match('/^(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)===1,'MONEY');
        return ($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
    }
}
