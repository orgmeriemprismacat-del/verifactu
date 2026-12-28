<?php
declare(strict_types=1);
require_once __DIR__.'/../../sif/src/autoload.php';
require_once __DIR__.'/../app/CourseCancellationWebAdmissionFence.php';
// Isolate marker state-machine checks from deployed qualification evidence.
final class AdmissionQualificationFixture {
    public static function qualified(PDO $db):bool {return $db->ready&&$db->giftReady&&$db->payerReady;}
}
class_alias(AdmissionQualificationFixture::class,'Prisma\Sif\Service\Cur010PhpAdmissionReadiness');

final class AdmissionStmt extends PDOStatement {
    private array $rows=[];private int $changed=0;
    public function __construct(private Closure $call) {}
    public function execute(?array $params=null):bool {[$this->rows,$this->changed]=($this->call)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
        return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>array_values($r)[0],$this->rows):$this->rows;
    }
    public function fetchColumn(int $column=0):mixed {return array_values($this->rows[0]??[])[$column]??false;}
    public function rowCount():int {return $this->changed;}
}
final class AdmissionDb extends PDO {
    public bool $tx=false;public ?string $marker=null;public ?string $root=null;public bool $otherRoot=false;public bool $ready=true;public bool $giftReady=true;public bool $payerReady=true;
    public int $writes=0;private ?string $before=null;
    public function __construct(public string $schema) {}
    public function getAttribute(int $attr):mixed {return PDO::ERRMODE_EXCEPTION;}
    public function inTransaction():bool {return $this->tx;}
    public function beginTransaction():bool {$this->before=$this->marker;$this->tx=true;return true;}
    public function commit():bool {$this->tx=false;return true;}
    public function rollBack():bool {$this->marker=$this->before;$this->tx=false;return true;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        $s=new AdmissionStmt(fn()=>[[[$this->schema]],0]);$s->execute();return $s;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return new AdmissionStmt(function(array $args)use($query):array {
            if(str_contains($query,'IS_USED_LOCK'))return [[[1]],0];
            if(str_contains($query,'SELECT PRODUCT_EDITION,ACTOR_ID'))return [
                $this->root===$args[0]?[['PRODUCT_EDITION'=>'2027:01:ACO','ACTOR_ID'=>'operator']]:[],0];
            if(str_contains($query,'SELECT * FROM edition_lifecycle_event'))
                return [($this->root!==null||$this->otherRoot)?[['ACTION'=>'CORRUPT_PENDING_ROOT']]:[],0];
            if(str_contains($query,'SELECT ESTAT FROM curs')) {
                if ($this->tx&&!str_contains($query,'FOR UPDATE')) throw new LogicException('parent not locked');
                return [[['1']],0];
            }
            if(str_contains($query,'SELECT REQUEST_ID FROM intra_cur010_edition_admission'))return [$this->marker===null?[]:[[$this->marker]],0];
            if(str_contains($query,'INSERT INTO intra_cur010_edition_admission')) {
                if(!$this->tx||$this->marker!==null)throw new LogicException('unfenced claim');
                $this->marker=$args[3];$this->writes++;return [[],1];
            }
            if(str_contains($query,'DELETE FROM intra_cur010_edition_admission')) {
                if(!$this->tx||$args[3]!==$this->marker)throw new LogicException('unfenced release');
                $this->marker=null;$this->writes++;return [[],1];
            }
            throw new LogicException('unexpected SQL '.$query);
        });
    }
}
function verify(bool $ok,string $label):void {if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
putenv('SIF_ENV=development');
$scope=['edition_id'=>'2027:01:ACO','request_id'=>str_repeat('a',32),'actor'=>'operator'];
$s=new AdmissionDb('sif_dev');$w=new AdmissionDb('web_dev');$live=true;
$lease=static function()use(&$live):bool{return $live;};
$make=static fn()=>new CourseCancellationWebAdmissionFence($s,$w,$scope,$lease);
$w->ready=false;
try{$make()->run(fn()=>[],false);throw new LogicException('expected rejection');}
catch(DomainException $e){verify($e->getCode()===503&&$w->writes===0,'missing qualified WEB owners denies before marker');}
$w->ready=true;$w->giftReady=false;
try{$make()->run(fn()=>[],false);throw new LogicException('expected rejection');}
catch(DomainException $e){verify($e->getCode()===503&&$w->writes===0,'missing linked gift owner evidence denies before marker');}
$w->giftReady=true;$w->payerReady=false;
try{$make()->run(fn()=>[],false);throw new LogicException('expected rejection');}
catch(DomainException $e){verify($e->getCode()===503&&$w->writes===0,'missing group payer owner evidence denies before marker');}
$w->payerReady=true;
$guard=$make();
$result=$guard->run(function()use($guard,$w,$scope){
    verify($guard->held()&&$w->marker===$scope['request_id']&&!$w->tx,'marker committed before census/root');
    return ['status'=>'PREVIEW_MISMATCH'];
},false);
verify($result['status']==='PREVIEW_MISMATCH'&&$w->marker===null,'no canonical root allows marker cleanup');
$guard=$make();
$guard->run(function()use($s,$scope){$s->root=$scope['request_id'];return ['status'=>'OWNER_ACK_PENDING'];},false);
verify($w->marker===$scope['request_id'],'pending or unverifiable canonical root retains marker');
$guard=$make();$guard->run(function()use($guard){verify($guard->held(),'same canonical request recovers marker');return [];},true);
verify($w->marker===$scope['request_id'],'recovery does not clear pending root');
$s->root=null;
try{$make()->run(fn()=>throw new LogicException('must not create root'),true);throw new LogicException('expected rejection');}
catch(DomainException $e){verify($e->getCode()===409&&$w->marker===null,'proven orphan recovered without new root');}
$w->marker=str_repeat('b',32);
try{$make()->run(fn()=>[],false);throw new LogicException('expected rejection');}
catch(DomainException $e){verify($e->getCode()===409&&$w->marker===str_repeat('b',32),'foreign request never overwritten');}
$w->marker=null;
$guard=$make();$guard->run(function()use(&$live){$live=false;return ['status'=>'UNKNOWN'];},false);
verify($w->marker===$scope['request_id'],'lost lease retains marker even without a root read');
$live=true;$w->marker=null;
$before=$w->writes;$s->otherRoot=true;
try{$make()->run(fn()=>[],false);throw new LogicException('expected rejection');}
catch(Throwable){verify($w->writes===$before&&$w->marker===null,'other or corrupt root prevents new marker');}
echo "CUR010 admission fence fake PDO PASS\n";
