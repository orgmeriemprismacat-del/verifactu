<?php

declare(strict_types=1);
// PHP 8.3+ no-DB contract on the real canonical repository; no fiscal writes.

require dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require dirname(__DIR__, 2) . '/src/Repository/LegacySummaryRevisionRepository.php';
require dirname(__DIR__, 2) . '/src/Repository/VersionedLegacySummaryRepository.php';
use Prisma\Sif\Repository\VersionedLegacySummaryRepository as Subject;
use Prisma\Sif\Repository\LegacySummaryRevisionRepository as Revision;
final class MockDb extends \PDO {
    public array $states=[];
    public array $history=[];
    public bool $retainOldKeyOnUpdate=false;
    public bool $mismatchInsertedHistoryKey=false;
    public function __construct() {}
    public function inTransaction():bool{return true;}
    public function prepare(string $query, array $options=[]): \PDOStatement|false {
        return new MockStatement($this,$query);
    }
}
final class MockStatement extends \PDOStatement {
    private array|false $row=false;
    public function __construct(private MockDb $db,private string $sql) {}
    public function execute(?array $params=null): bool {
        $p=$params??[];
        if (str_contains($this->sql,'FROM sif_legacy_summary_state')){
            $this->row=$this->db->states[$p[0].':'.$p[1].':'.$p[2]]??false;return true;
        }
        if (str_contains($this->sql,'FROM sif_legacy_summary_history')){
            if(count($p)===3){$this->row=false;$prefix=$p[0].':'.$p[1].':'.$p[2].':';foreach($this->db->history as $k=>$v){if(str_starts_with($k,$prefix)){$this->row=$v;break;}}}
            else $this->row=$this->db->history[$p[0].':'.$p[1].':'.$p[2].':'.$p[3]]??false;
            return true;
        }
        if (str_starts_with($this->sql,'INSERT INTO sif_legacy_summary_')) {
            $row=array_combine(['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','VERSION_NO','NUM_VISIBLE','ESTAT_COBRAMENT','SNAPSHOT_HASH','PROJECTION_KEY'],$p);
            $k=$p[0].':'.$p[1].':'.$p[2];
            if(str_contains($this->sql,'_history')){ $k.=':'.$p[3]; if($this->db->mismatchInsertedHistoryKey)$row['PROJECTION_KEY']=str_repeat('f',64); $this->db->history[$k]=$row; }
            else $this->db->states[$k]=$row;
            return true;
        }
        if(str_starts_with($this->sql,'UPDATE sif_legacy_summary_state')){
            $k=$p[5].':'.$p[6].':'.$p[7];$old=$this->db->states[$k];
            $this->db->states[$k]=array_combine(['VERSION_NO','NUM_VISIBLE','ESTAT_COBRAMENT','SNAPSHOT_HASH','PROJECTION_KEY'],array_slice($p,0,5)) + $old;
            if($this->db->retainOldKeyOnUpdate)$this->db->states[$k]['PROJECTION_KEY']=$old['PROJECTION_KEY'];
            return true;
        }
        throw new \RuntimeException('unexpected SQL '.$this->sql);
    }
    public function fetch(int $mode=\PDO::FETCH_DEFAULT,int $cursorOrientation=\PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->row;}
    public function fetchColumn(int $column=0):mixed{return $this->row===false?false:($this->row['VERSION_NO']??false);}
}
$repo=new Subject();$invoice='11111111-1111-4111-8111-111111111111';$type='INSCRIPCIO';$id=11;$number='A-2026/7';$state='PAID';$k=$invoice.':'.$type.':'.$id;
$v=['revision'=>1,'snapshot_hash'=>Revision::hash($number,$state),'projection_key'=>str_repeat('a',64)];
$passed=0;$failed=0;
function check(bool $condition,string $name):void{global $passed,$failed;if($condition){$passed++;echo "PASS $name\n";}else{$failed++;echo "FAIL $name\n";}}
function rejects(callable $f,string $name):void{try{$f();check(false,$name);}catch(\Throwable $e){check($e->getCode()===409,$name.' code='.$e->getCode());}}
function fresh():MockDb{global $repo,$invoice,$type,$id,$number,$state,$v; $db=new MockDb();$repo->apply($db,$invoice,$type,$id,$number,$state,$v);return $db;}
$db=fresh();check($repo->apply($db,$invoice,$type,$id,$number,$state,$v)==='ALREADY_SYNCED','idempotent same key');
$v2=$v;$v2['projection_key']=str_repeat('b',64);
check($repo->apply($db,$invoice,$type,$id,$number,$state,$v2)==='ALREADY_SYNCED','same revision different attempt key is idempotent');
$db=fresh();$db->states[$k]['PROJECTION_KEY']=str_repeat('0',64);
rejects(fn()=>$repo->apply($db,$invoice,$type,$id,$number,$state,$v2),'current key must match historical key');
$db=fresh();$db->history[$k.':1']['PROJECTION_KEY']=str_repeat('0',64);
rejects(fn()=>$repo->apply($db,$invoice,$type,$id,$number,$state,$v2),'history key must match current key');
$db=fresh();$db->states[$k]['PROJECTION_KEY']='invalid';
rejects(fn()=>$repo->apply($db,$invoice,$type,$id,$number,$state,$v),'malformed key fails closed');
$db=fresh();$db->retainOldKeyOnUpdate=true;$v3=['revision'=>2,'snapshot_hash'=>Revision::hash($number,'REFUNDED'),'projection_key'=>str_repeat('c',64)];
rejects(fn()=>$repo->apply($db,$invoice,$type,$id,$number,'REFUNDED',$v3),'lost post-update key cannot be VERIFIED');
$db=new MockDb();$db->mismatchInsertedHistoryKey=true;
rejects(fn()=>$repo->apply($db,$invoice,$type,$id,$number,$state,$v),'corrupt inserted immutable history key fails');
echo "UC-047 projection key provenance no-DB: $passed PASS $failed FAIL\n";exit($failed===0?0:1);
