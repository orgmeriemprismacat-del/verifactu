<?php
declare(strict_types=1);
namespace Prisma\Sif\Domain { final class UuidGenerator { public function generate():string{return '12345678-1234-4234-8234-123456789012';} } }
namespace Prisma\Sif\Repository {
    final class NotificationOutboxRepository {
        public function __construct(\Prisma\Sif\Domain\UuidGenerator $uuid) {}
        public function enqueue(\PDO $db,array $plan):array {
            $key=$plan['idempotency_key'];$existing=$db->notices[$key]??null;
            if($existing!==null && $existing!==$plan)throw new \RuntimeException('Changed notice replay');
            $db->notices[$key]=$plan;
            return ['status'=>'PENDING','idempotency_reused'=>$existing!==null];
        }
    }
}
namespace {
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Service/DiscountEvidenceNoticePlan.php';
require dirname(__DIR__).'/src/Service/DiscountEvidenceNoticeQueueService.php';
use Prisma\Sif\Service\DiscountEvidenceNoticeQueueService;
use Prisma\Sif\Exception\SifException;
final class FakeNoticeDb extends PDO {
    public bool $tx=false;
    public array $notices=[];
    public bool $bad=false;
    public function __construct(public string $kind){}
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->tx=true;return true;}
    public function commit():bool{$this->tx=false;return true;}
    public function rollBack():bool{$this->tx=false;return true;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return new FakeNoticeStmt($this,$sql);}
}
final class FakeNoticeStmt extends PDOStatement {
    private array $data=[];
    public function __construct(private FakeNoticeDb $db,private string $sql){}
    public function execute(?array $params=null):bool {
        $q=$this->sql;
        if($this->db->kind==='sif'){
            if(!str_contains($q,'FROM discount_evidence_work w'))throw new RuntimeException('Unexpected SIF query');
            $this->data=[['SOURCE_ID'=>'42','IDPAG'=>'17','REQUEST_ID'=>$params[0],
                'SOURCE_TYPE'=>'UC116_DOC','CLASSIFICATION'=>'NON_BILLABLE',
                'UUID_INTENT'=>null,'UUID_FACTURA'=>null,
                'WORK_STATUS'=>$this->db->bad?'PENDING_PROJECTION':'PROJECTED','DECISION_STATUS'=>'APPROVED']];
        } else if(str_contains($q,'FROM inscripcions WHERE IDPAG')){
            $this->data=[['ID'=>42,'IDPAG'=>17,'TIPUS_DESC'=>'5','VALID_DESC'=>$this->db->bad?'0':'1',
                'INSC CURS'=>'0','PAGAMENT'=>'0.00','CORREU'=>'student@example.test']];
        } else if(str_contains($q,'FROM discount_documentary_projection')) {
            $this->data=[['ID_INSC'=>42,'IDPAG'=>17,'REQUEST_ID'=>'UC116:REVIEW:12345',
                'ORIGINAL_TYPE'=>5,'STATE'=>'APPLIED']];
        } else throw new RuntimeException('Unexpected WEB query: '.$q);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,...$args):array{return $this->data;}
}
$counter=0;
function ok(bool $good,string $name):void{global $counter;if(!$good)throw new RuntimeException('FAIL '.$name);$counter++;}
$sif=new FakeNoticeDb('sif');$web=new FakeNoticeDb('web');$service=new DiscountEvidenceNoticeQueueService();
$dry=$service->queue($sif,$web,'UC116:REVIEW:12345',false);
ok($dry['checked']&&$dry['enqueue']===false,'dry-run validates');
ok($sif->notices===[],'dry-run no storage');
ok(!$sif->inTransaction()&&!$web->inTransaction(),'dry-run rollback');
$queued=$service->queue($sif,$web,'UC116:REVIEW:12345',true);
ok($queued['enqueue']===true&&!$queued['idempotency_reused'],'queued first time');
ok(count($sif->notices)===1,'single notice');
$replay=$service->queue($sif,$web,'UC116:REVIEW:12345',true);
ok($replay['idempotency_reused']===true,'duplicate idempotent');
ok(count($sif->notices)===1,'no duplicate');
$web->bad=true;
try{$service->queue($sif,$web,'UC116:REVIEW:12345',true);throw new RuntimeException('WEB source drift accepted');}
catch(SifException $e){ok($e->getCode()===409,'WEB drift rejected');}
$web->bad=false;$sif->bad=true;
try{$service->queue($sif,$web,'UC116:REVIEW:12345',true);throw new RuntimeException('Nonterminal source accepted');}
catch(SifException $e){ok($e->getCode()===409,'SIF nonterminal rejected');}
ok(count($sif->notices)===1,'no mutation on reject');
ok(!$sif->inTransaction(),'transaction cleaned');
echo "UC116 notice queue: {$counter} PASS / 0 FAIL\n";
}
