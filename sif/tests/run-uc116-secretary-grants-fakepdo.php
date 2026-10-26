<?php
declare(strict_types=1);
namespace Prisma\Sif\Exception{final class SifException extends \RuntimeException{
    public static function validation(string $m):self{return new self($m,422);}
    public static function conflict(string $m):self{return new self($m,409);}
    public static function forbidden(string $m):self{return new self($m,403);}
}}
namespace Prisma\Sif\Tests{
require dirname(__DIR__).'/src/Service/DiscountEvidenceGrantAdminService.php';
use Prisma\Sif\Service\DiscountEvidenceGrantAdminService;
final class FakeGrantDb extends \PDO{
    public array $state=['case'=>['STATUS'=>'PENDING','DISCOUNT_TYPE'=>'5','SOURCE_TYPE'=>'UC116_DOC','SOURCE_ID'=>'42'],
        'ready'=>[['UUID_EVIDENCE'=>'sample']],'grant'=>null];
    private ?array $saved=null;private bool $tx=false;
    public int $commits=0,$rollbacks=0;
    public function __construct(){}
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->saved=$this->state;$this->tx=true;return true;}
    public function commit():bool{$this->saved=null;$this->tx=false;$this->commits++;return true;}
    public function rollBack():bool{$this->state=$this->saved;$this->saved=null;$this->tx=false;$this->rollbacks++;return true;}
    public function prepare(string $sql,array $options=[]):\PDOStatement|false{return new FakeGrantStmt($this,$sql);}
}
final class FakeGrantStmt extends \PDOStatement{
    private array $rows=[];private int $count=0;
    public function __construct(private FakeGrantDb $db,private string $sql){}
    public function execute(?array $params=null):bool{
        $q=$this->sql;$p=$params??[];$s=&$this->db->state;$this->rows=[];$this->count=0;
        if(str_contains($q,'FROM discount_validation v'))$this->rows=$s['case']?[$s['case']]:[];
        elseif(str_contains($q,'FROM discount_evidence WHERE'))$this->rows=$s['ready'];
        elseif(str_contains($q,'FROM discount_evidence_access_grant'))$this->rows=$s['grant']?[$s['grant']]:[];
        elseif(str_starts_with($q,'INSERT INTO discount_evidence_access_grant')){
            $s['grant']=['ACTOR_ID'=>$p[1],'REVOKED_AT'=>null,'EXPIRES_AT'=>$p[4], 'GRANTED_BY'=>$p[3]];$this->count=1;
        }elseif(str_starts_with($q,'UPDATE discount_evidence_access_grant')){
            $s['grant']['REVOKED_AT']='2026-10-17 03:30:00';$this->count=1;
        }else throw new \RuntimeException('Unexpected SQL '.$q);
        return true;
    }
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,...$args):array{return $this->rows;}
    public function rowCount():int{return $this->count;}
}
$pass=0;
function ok(bool $v,string $m):void{global $pass;if(!$v)throw new \RuntimeException('FAIL '.$m);$pass++;}
function deny(callable $f,string $m):void{try{$f();}catch(\Throwable){ok(true,$m);return;}throw new \RuntimeException('unexpected success '.$m);}
$role=['READ_EVIDENCE'=>['SECRETARY'],'DECIDE_DISCOUNT'=>['SECRETARY']];
$id='12345678-1234-4234-8234-123456789012';$service=new DiscountEvidenceGrantAdminService();
$args=[$role,'admin',$id,'staff-user','SECRETARY','READ_EVIDENCE',24];
$db=new FakeGrantDb();$x=$service->change(...[$db,...$args,false]);
ok($x['allowed']&&!$x['applied']&&$db->state['grant']===null,'dry run no grant');
$x=$service->change(...[$db,...$args,true]);
ok($x['applied']&&$db->state['grant']!==null,'grant only when apply');
$x=$service->change(...[$db,...$args,true]);
ok($x['already_granted']&&!$x['applied'],'active grant not extended');
$x=$service->change(...[$db,...$args,false,true]);
ok($x['allowed']&&!$x['revoked'],'revoke dry run');
$x=$service->change(...[$db,...$args,true,true]);
ok($x['revoked']&&$db->state['grant']['REVOKED_AT']!==null,'explicit revoke');
deny(fn()=>$service->change(...[$db,...$args,true]),'revoked not regranted');
$db=new FakeGrantDb();$db->state['ready']=[];
deny(fn()=>$service->change(...[$db,...$args,true]),'absent READY rejected');
$db=new FakeGrantDb();$db->state['ready']=[['a'=>1],['b'=>2]];
deny(fn()=>$service->change(...[$db,...$args,true]),'multiple READY rejected');
foreach(['APPROVED','REJECTED'] as $state){$db=new FakeGrantDb();$db->state['case']['STATUS']=$state;
    deny(fn()=>$service->change(...[$db,...$args,true]),'resolved case '.$state);
}
$db=new FakeGrantDb();$db->state['case']['SOURCE_TYPE']='CURS';
deny(fn()=>$service->change(...[$db,...$args,true]),'fiscal source denied');
// Physical erasure has a separate role and grant. A pending review never
// receives it; the purge worker must be individually configured and enabled.
$purgeRoles=$role+['PURGE_EVIDENCE'=>['RETENTION_WORKER']];
$purgeArgs=[$purgeRoles,'admin',$id,'retention-worker','RETENTION_WORKER','PURGE_EVIDENCE',24];
$db=new FakeGrantDb();
deny(fn()=>$service->change(...[$db,...$purgeArgs,true]),'purge denied while review pending');
foreach(['APPROVED','REJECTED'] as $resolved) {
    $db=new FakeGrantDb();$db->state['case']['STATUS']=$resolved;
    $result=$service->change(...[$db,...$purgeArgs,false]);
    ok($result['allowed'] && !$result['applied'] && $db->state['grant']===null,
       'resolved purge grant dry-run '.$resolved);
    $result=$service->change(...[$db,...$purgeArgs,true]);
    ok($result['applied'] && $db->state['grant']!==null,
       'explicit purge grant '.$resolved);
    $result=$service->change(...[$db,...$purgeArgs,true]);
    ok($result['already_granted'] && !$result['applied'],
       'purge replay never extends TTL '.$resolved);
}
$db=new FakeGrantDb();$db->state['case']['STATUS']='APPROVED';
deny(fn()=>$service->change($db,$role,'admin',$id,'retention-worker','RETENTION_WORKER','PURGE_EVIDENCE',24,true),
    'purge refused without configured action role');
$db=new FakeGrantDb();deny(fn()=>$service->change($db,$role,'admin',$id,'staff-user','BILLING','READ_EVIDENCE',24,true),'unconfigured role denied');
$db=new FakeGrantDb();deny(fn()=>$service->change(...[$db,...array_slice($args,0,6),721,true]),'ttl denied');
ok(!$db->inTransaction(),'transactions released');
$priceRoles=['UC020B_APPLY'=>['SECRETARY']];
$priceArgs=[$priceRoles,'owner',$id,'staff-user','SECRETARY','UC020B_APPLY',24];
foreach(['APPROVED','REJECTED'] as $decision){
    $db=new FakeGrantDb();$db->state['case']=array_replace($db->state['case'],[
        'STATUS'=>$decision,'SOURCE_TYPE'=>'INSCRIPCIO',
        'RULE_SNAPSHOT_JSON'=>'{"kind":"SENSITIVE_DOCUMENTARY_PENDING","discount_type":"5"}']);
    $db->state['ready']=[]; // The file may already have reached its retention deadline.
    $result=$service->change(...[$db,...$priceArgs,true]);
    ok($result['applied']&&$db->state['grant']['GRANTED_BY']==='owner','owner explicitly grants documentary price action');
    $result=$service->change(...[$db,...$priceArgs,true,true]);
    ok($result['revoked'],'owner can revoke after manual resolution and physical erasure');
}
$db=new FakeGrantDb();$service->change(...[$db,...$args,true]);
$db->state['case']['STATUS']='APPROVED';$db->state['ready']=[];
ok($service->change(...[$db,...$args,true,true])['revoked'],'owner can revoke document access after erasure');
$db=new FakeGrantDb();$db->state['case']['STATUS']='APPROVED';
deny(fn()=>$service->change(...[$db,...$priceArgs,true]),'price grant rejects unrelated UC116_DOC source');
echo "UC116 secretary grant administration: $pass PASS / 0 FAIL\n";
}
