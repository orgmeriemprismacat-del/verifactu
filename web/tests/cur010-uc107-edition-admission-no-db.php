<?php
declare(strict_types=1);
// Unit test of the mysqli adapter/lease lifecycle, not a MySQL concurrency test.
if (extension_loaded('mysqli')) {echo "SKIP: native mysqli; qualify against MySQL separately\n";exit(0);}
final class LeaseState {public array $locks=[];public ?array $parent=['2027','01','ACO','1'];public ?string $marker=null;public int $legacy=0;public bool $taller=false;}
class mysqli_result {
    public function __construct(private int $value){}
    public function fetch_row():array{return [$this->value];}
    public function free():void{}
}
class mysqli {
    public int $errno=0;
    public function __construct(public LeaseState $state,public int $id){}
    public function prepare(string $sql):mysqli_stmt{return new mysqli_stmt($this,$sql);}
    public function query(string $sql):mysqli_result {
        if(str_contains($sql,'information_schema.COLUMNS'))return new mysqli_result($this->state->legacy);
        throw new LogicException('unexpected metadata query');
    }
}
class mysqli_stmt {
    public int $num_rows=0;
    private array $args=[],$rows=[],$sinks=[];
    public function __construct(private mysqli $db,private string $sql){}
    public function bind_param(string $types,mixed &...$args):bool{$this->args=$args;return true;}
    public function execute():bool {
        $s=$this->db->state;$id=$this->db->id;$sql=$this->sql;$n=$this->args[0]??null;
        $this->rows=match(true){
            $sql==='SELECT DATABASE()'=>[['web_dev']],
            str_contains($sql,'IS_USED_LOCK')=>[[($s->locks[$n]??null)===$id?1:0]],
            str_contains($sql,'GET_LOCK')=>[[isset($s->locks[$n])?0:(($s->locks[$n]=$id)>0?1:0)]],
            str_contains($sql,'RELEASE_LOCK')=>[[$this->unlock($n)]],
            str_contains($sql,'FROM curs')=>$s->parent===null?[]:[$s->parent],
            str_contains($sql,'FROM info_taller')=>$s->taller?[['ACO']]:[],
            str_contains($sql,'FROM intra_cur010_edition_admission')=>$s->marker===null?[]:[[$s->marker]],
            str_contains($sql,'FROM inscripcions')=>[],
            default=>throw new LogicException($sql),
        };return true;
    }
    private function unlock(string $n):int{if(($this->db->state->locks[$n]??null)!==$this->db->id)return 0;unset($this->db->state->locks[$n]);return 1;}
    public function store_result():bool{$this->num_rows=count($this->rows);return true;}
    public function bind_result(mixed &...$sinks):bool{$this->sinks=$sinks;return true;}
    public function fetch():?bool{if(!$this->rows)return null;$row=array_shift($this->rows);foreach($row as $i=>$v)$this->sinks[$i]=$v;return true;}
    public function close():void{}
}
require __DIR__.'/../app/inc/Uc107EnrollmentWriteScope.php';
require __DIR__.'/../app/inc/Uc107MysqliEnrollmentMutexStore.php';
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
putenv('SIF_ENV=development');putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
$state=new LeaseState;$a=new Uc107MysqliEnrollmentMutexStore(new mysqli($state,1));$b=new Uc107MysqliEnrollmentMutexStore(new mysqli($state,2));
$identity=static fn($dni)=>['dni'=>$dni,'any'=>'2027','mes'=>'01','curs'=>'ACO'];
$edition='cur010:'.substr(hash('sha256','edition:2027:01:ACO'),0,56);
$one=Uc107EnrollmentWriteScope::acquire($a,$identity('A'),0,null,false);
$two=Uc107EnrollmentWriteScope::acquire($a,$identity('B'),0,null,false);
check(($state->locks[$edition]??null)===1&&count($state->locks)===3,'GRUP members share one owned edition lock');
try{Uc107EnrollmentWriteScope::acquire($b,$identity('C'),0,null,false);throw new LogicException('competing writer admitted');}
catch(RuntimeException $e){check($e->getMessage()==='CUR010_EDITION_BUSY'&&count($state->locks)===3,'competing member rejected, no leaked academic lease');}
$one->release();check(isset($state->locks[$edition]),'first member cannot release shared edition');
$two->release();check($state->locks===[],'last member releases edition');
$state->marker=str_repeat('a',32);
try{Uc107EnrollmentWriteScope::acquire($b,$identity('D'),0,null,false);throw new LogicException('marker bypass');}
catch(RuntimeException $e){check($e->getMessage()==='CUR010_EDITION_EXCLUDED'&&$state->locks===[],'orphan marker stops new registration');}
$state->marker=null;$state->parent[3]='0';
try{Uc107EnrollmentWriteScope::acquire($b,$identity('E'),0,null,false);throw new LogicException('cancelled edition bypass');}
catch(RuntimeException $e){check($e->getMessage()==='CUR010_EDITION_EXCLUDED'&&$state->locks===[],'cancelled edition stops registration');}
$state->parent=null;
try{Uc107EnrollmentWriteScope::acquire($b,$identity('MISSING'),0,null,false);throw new LogicException('missing course parent accepted');}
catch(RuntimeException $e){check($e->getMessage()==='CUR010_EDITION_PARENT_MISSING'&&$state->locks===[],'missing course parent fails closed');}
$taller=new Uc107MysqliEnrollmentMutexStore(new mysqli($state,3),null,[],false,true);
try{Uc107EnrollmentWriteScope::acquire($taller,$identity('TALLER'),0,null,false);throw new LogicException('missing taller parent accepted');}
catch(RuntimeException $e){check($e->getMessage()==='CUR010_EDITION_PARENT_MISSING'&&$state->locks===[],'missing taller parent fails closed');}
$state->taller=true;$scope=Uc107EnrollmentWriteScope::acquire($taller,$identity('TALLER'),0,null,false);
check(count($state->locks)===2,'explicit native taller parent retains both leases');$scope->release();
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');$state->parent=['2027','01','ACO','1'];$state->marker=str_repeat('b',32);
$scope=Uc107EnrollmentWriteScope::acquire($b,$identity('F'),0,null,false);
check(count($state->locks)===1,'existing OFF behavior unchanged');$scope->release();
