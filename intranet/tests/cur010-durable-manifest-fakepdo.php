<?php
declare(strict_types=1);
require_once __DIR__.'/../app/CourseCancellationBatchPlan.php';
require_once __DIR__.'/../../sif/src/Domain/UuidGenerator.php';
require_once __DIR__.'/../../sif/src/Repository/EditionCancellationManifestRepository.php';
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Root;

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function rejected(Closure $f):bool {try{$f();}catch(DomainException){return true;}return false;}

final class RootStatement extends PDOStatement {
    private array $rows=[]; private mixed $column=false;
    public function __construct(private RootDb $db,private string $sql){}
    public function execute(?array $p=null):bool {
        $p??=[]; $s=$this->sql; $d=$this->db; $r=$d->row;
        if(str_contains($s,'GET_LOCK')) {$d->locks[]=$p[0];$this->column=1;}
        elseif(str_contains($s,'RELEASE_LOCK')) {check(array_pop($d->locks)===$p[0],'release in reverse order');$this->column=1;}
        elseif(str_starts_with($s,'INSERT')) {
            check($d->tx && count($d->locks)===2 && count($p)===15 && substr_count($s,'?')===15,'insert exact bindings under locks and transaction');
            $d->pending=array_combine(['UUID_EDITION_EVENT','PRODUCT_TYPE','PRODUCT_CODE','PRODUCT_EDITION',
              'ACTION','RESULT','STATUS_BEFORE','STATUS_AFTER','REASON_CODE','AFFECTED_OPERATION_COUNT',
              'ACTOR_ID','CORRELATION_ID','SNAPSHOT_BEFORE_HASH','SNAPSHOT_AFTER_HASH','METADATA_JSON'],$p);
        } elseif(str_contains($s,'CORRELATION_ID=?')) {$this->rows=$r && $r['CORRELATION_ID']===$p[1]?[$r]:[];}
        elseif(str_contains($s,'PRODUCT_EDITION=?')) {$this->column=$r && $r['PRODUCT_EDITION']===$p[2]?$r['UUID_EDITION_EVENT']:false;}
        elseif(str_contains($s,'UUID_EDITION_EVENT=?')) {$this->rows=$r && $r['UUID_EDITION_EVENT']===$p[0]?[$r]:[];}
        else throw new RuntimeException('Unexpected SQL '.$s);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
    public function fetchColumn(int $column=0):mixed{return $this->column;}
}
final class RootDb extends PDO {
    public bool $tx=false;public array $locks=[];public ?array $row=null;public ?array $pending=null;
    public function __construct(){}
    public function getAttribute(int $a):mixed{return PDO::ERRMODE_EXCEPTION;}
    public function prepare(string $q,array $options=[]):PDOStatement|false{return new RootStatement($this,$q);}
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->tx=true;return true;}
    public function commit():bool{$this->row=$this->pending??$this->row;$this->pending=null;$this->tx=false;return true;}
    public function rollBack():bool{$this->pending=null;$this->tx=false;return true;}
}
putenv('SIF_ENV=development');
$source=['edition'=>['key'=>'2026:12:ABC','state'=>'P'],'rooms'=>[],'legacy_rooms'=>[],'tutors'=>[],'future_editions'=>[],'enrollments'=>[]];
foreach([2=>'0',1=>'0',3=>'X'] as $id=>$state)$source['enrollments'][]=['id'=>$id,'state'=>$state,'web_paid_cents'=>0,'web_due_cents'=>0,'invoice_hint'=>false,'payment_link_hint'=>false];
$command=['edition'=>['any'=>'2026','mes'=>'12','curs'=>'ABC'],'actor'=>'operator','from'=>'PENDENT','to'=>'ANUL·LAT'];
$id=str_repeat('a',32);$calls=0;
$builder=function(string $uuid)use($command,$id,$source,&$calls):array{$calls++;return CourseCancellationBatchPlan::freezeConfirmed($command,$id,$uuid,$source);};
$fence=static fn(PDO $db,string $edition,string $request):bool=>$edition==='2026:12:ABC' && count($db->locks)===2;
$db=new RootDb();$repo=new Root();
$run=function(array $root)use($db):array{check($db->row!==null&&!$db->tx,'effect callback only after root commit');return $root;};
$call=fn(string $fp='',?Closure $build=null,?Closure $lease=null,?string $request=null)=>$repo->withRoot($db,$request??$id,'2026:12:ABC','operator','PENDENT',$fp,$build??$builder,$lease??$fence,$run);
check(rejected(fn()=>$call(str_repeat('b',64)))&&$db->row===null,'stale fingerprint before insert');
check(rejected(fn()=>$call('',null,static fn()=>false))&&$db->row===null,'no root without edition fence');
$root=$call();$m=$root['manifest'];
check(array_keys($root['baixa_requests'])===[1,2],'exact sorted original roster');
check($root['baixa_requests'][1]!==$root['baixa_requests'][2]&&preg_match('/^CANCEL-[a-f0-9]{32}$/D',$root['baixa_requests'][1])===1,'distinct UC006 request keys');
check($db->row['STATUS_AFTER']==='PENDENT'&&$db->row['RESULT']==='PREPARED','preparation is not academic commit');
$before=$calls;
check($call('',static fn()=>throw new RuntimeException('must not rebuild'))===$root&&$calls===$before,'recovery does not reread roster');
check(rejected(fn()=>$call(str_repeat('c',64))),'recovery rejects conflicting fingerprint');
check(rejected(fn()=>$call('',null,null,str_repeat('d',32))),'second root blocked until canonical terminal protocol');
$metadata=json_decode($db->row['METADATA_JSON'],true,64,JSON_THROW_ON_ERROR);
$metadata['baixa_requests']=array_reverse($metadata['baixa_requests'],true);
$db->row['METADATA_JSON']=json_encode(array_reverse($metadata,true),JSON_THROW_ON_ERROR);
check(Root::decode($db->row)===$root,'MySQL JSON key order does not alter identity');
$db->beginTransaction();
$child=$repo->child($db,$m['event_uuid'],$m['edition_id'],1,$m['actor']);
check($child['baixa_request']===$root['baixa_requests'][1]&&$child['manifest']===$m,'FAC044 child read from durable root');
check(rejected(fn()=>$repo->child($db,$m['event_uuid'],$m['edition_id'],3,$m['actor'])),'non-roster enrollment rejected');
check(rejected(fn()=>$repo->child($db,$m['event_uuid'],$m['edition_id'],1,'other')),'wrong actor rejected');
$db->rollBack();
$metadata['baixa_requests'][1]='CANCEL-'.str_repeat('f',32);$db->row['METADATA_JSON']=json_encode($metadata,JSON_THROW_ON_ERROR);
check(rejected(fn()=>Root::decode($db->row)),'tampered request rejected');
