<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\CourseCancellationIngressFence as Fence;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Exception\SifException;

final class NativeStmt extends PDOStatement {
    private array $rows=[];
    public function __construct(private Closure $call){}
    public function execute(?array $params=null):bool {$this->rows=($this->call)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->rows===[]?false:array_values($this->rows[0])[$column];}
}
final class NativeDb extends PDO {
    public array $locks=[];public int $reads=0;public bool $busy=false;public bool $rootPending=false;
    public bool $changeMembership=false;public string $state='1';
    public function __construct(public string $schema,public int $id){}
    public function getAttribute(int $attr):mixed {return match($attr){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false};}
    public function inTransaction():bool{return false;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$s=$this->prepare($query);$s->execute();return $s;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{
        return new NativeStmt(function(array $args)use($sql):array{
            $this->reads++;
            if($sql==='SELECT DATABASE()') return [[$this->schema]];
            if($sql==='SELECT CONNECTION_ID()')return [[$this->id]];
            if(str_contains($sql,'GET_LOCK')) {
                if($this->busy)return [[0]];
                $this->locks[$args[0]]=$this->id;return [[1]];
            }
            if(str_contains($sql,'IS_USED_LOCK')&&str_contains($sql,'CONNECTION_ID'))return [[isset($this->locks[$args[0]])?1:0]];
            if(str_contains($sql,'IS_USED_LOCK'))return [[$this->locks[$args[0]]??null]];
            if(str_contains($sql,'RELEASE_LOCK')){unset($this->locks[$args[0]]);return [[1]];}
            if(str_contains($sql,'SELECT * FROM edition_lifecycle_event'))return $this->rootPending?[['METADATA_JSON'=>'broken']]:[];
            if(str_contains($sql,'FROM inscripcions')) {
                $row=['ID'=>9,'IDPAG'=>99,'ANY'=>'2027','MES'=>'01','CURS'=>'ACO'];
                if(str_contains($sql,'AS state')){$row['state']='0';if($this->changeMembership)$row['CURS']='OTHER';}
                return [$row];
            }
            if(str_contains($sql,'FROM curs'))return [['ANY'=>'2027','MES'=>'01','CURS'=>'ACO','ESTAT'=>$this->state]];
            throw new LogicException('unexpected query '.$sql);
        });
    }
}
function ok(bool $v,string $name):void{if(!$v)throw new RuntimeException('FAIL '.$name);echo "PASS $name\n";}
foreach(['SIF_ENV=development','SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0','SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED=1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0','SIF_REDSYS_COURSE_CUTOVER_ENABLED=1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1'] as $setting)putenv($setting);
$s=new NativeDb('sif_dev',8);$w=new NativeDb('web_dev',9);
ok(Fence::withCurrentEnrollment($s,$w,9,99,fn()=>42)===42&&$s->reads===0&&$w->reads===0,'OFF preserves original owner');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
$ran=0;$run=static function()use(&$ran,$s,$w):array{
    ++$ran;ok(isset($s->locks[Roots::editionLock('2027:01:ACO')],$w->locks['intra-cancel-2008:9']),'SIF edition and native WEB lock held during specialist writer');
    return ['ok'=>true];
};
$result=Fence::withCurrentEnrollment($s,$w,9,99,$run);
ok($result===['ok'=>true]&&$ran===1&&$s->locks===[]&&$w->locks===[],'verified native execution and cleanup');
foreach(['idpag','busy','membership','cancelled','pending','unqualified'] as $case){
    $s->busy=$case==='busy';$s->rootPending=$case==='pending';$w->changeMembership=$case==='membership';$w->state=$case==='cancelled'?'0':'1';
    putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED='.($case==='unqualified'?'0':'1'));
    try{Fence::withCurrentEnrollment($s,$w,9,$case==='idpag'?100:99,$run);throw new LogicException('accepted '.$case);}
    catch(SifException $e){ok($ran===1&&$s->locks===[]&&$w->locks===[],'denied '.$case.' before effect');}
}
echo "CUR010 specialist ingress fake PDO PASS\n";
