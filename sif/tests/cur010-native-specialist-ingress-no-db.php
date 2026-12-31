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
    public function closeCursor():bool{return true;}
    public function fetchColumn(int $column=0):mixed{return $this->rows===[]?false:array_values($this->rows[0])[$column];}
}
final class NativeDb extends PDO {
    public array $locks=[];public int $reads=0;public bool $busy=false;public bool $rootPending=false;public ?string $marker=null;public int $markerError=0;public int $legacy=0;public int $markerTable=0;
    public bool $changeMembership=false;public string $state='1';public int $idpag=99;public string $enrollmentState='0';public bool $movePending=false;private int $pendingReads=0;
    public function __construct(public string $schema,public int $id){}
    public function getAttribute(int $attr):mixed {return match($attr){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false};}
    public function inTransaction():bool{return false;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$s=$this->prepare($query);$s->execute();return $s;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{
        return new NativeStmt(function(array $args)use($sql):array{
            $this->reads++;
            if($sql==='SELECT @@server_uuid') return [['fixture-server']];
            if($sql==='SELECT DATABASE()') return [[$this->schema]];
            if($sql==='SELECT CONNECTION_ID()')return [[$this->id]];
            if(str_contains($sql,'GET_LOCK')) {
                if($this->busy)return [[0]];
                $this->locks[$args[0]]=$this->id;return [[1]];
            }
            if(str_contains($sql,'IS_USED_LOCK')&&str_contains($sql,'CONNECTION_ID'))return [[isset($this->locks[$args[0]])?1:0]];
            if(str_contains($sql,'IS_USED_LOCK'))return [[$this->locks[$args[0]]??null]];
            if(str_contains($sql,'RELEASE_LOCK')){unset($this->locks[$args[0]]);return [[1]];}
            if(str_contains($sql,'information_schema.COLUMNS')) return [[$this->legacy]];
            if(str_contains($sql,'information_schema.TABLES')) return [[$this->markerTable]];
            if(str_contains($sql,'SELECT 1 FROM web_dev.curs')) return [];
            if(str_contains($sql,'FROM web_dev.intra_cur010_edition_admission')) {
                if(!isset($this->locks[Roots::editionLock(implode(':',$args))]))throw new LogicException('marker read without edition lock');
                if($this->markerError){$e=new PDOException('fixture');$e->errorInfo=['HY000',$this->markerError,'fixture'];throw $e;}
                return $this->marker===null?[]:[[$this->marker]];
            }
            if(str_contains($sql,'SELECT * FROM edition_lifecycle_event'))return $this->rootPending?[['METADATA_JSON'=>'broken']]:[];
            if(str_contains($sql,'FROM intra_course_change_2007'))return [];
            if(str_contains($sql,'FROM inscripcions')) {
                $id=(int)$args[0];$row=['ID'=>$id,'IDPAG'=>$id===10?100:$this->idpag,'ANY'=>'2027','MES'=>'01','CURS'=>$id===10?'OTHER':'ACO'];
                if(str_contains($sql,'AS state')){$row['state']=$id===10?'0':$this->enrollmentState;if($this->changeMembership)$row['CURS']='OTHER';if($this->movePending && ++$this->pendingReads===2)$row['CURS']='OTHER';}
                return [$row];
            }
            if(str_contains($sql,'FROM curs'))return [['ANY'=>'2027','MES'=>'01','CURS'=>$args[2],'ESTAT'=>$this->state]];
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
$w->locks=&$s->locks;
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
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
$s->busy=false;$s->rootPending=false;$w->changeMembership=false;$w->state='1';$w->idpag=0;
ok(Fence::withPendingEnrollment($s,$w,9,$run)===['ok'=>true]&&$ran===2&&$s->locks===[]&&$w->locks===[],'pending secretary decision without IDPAG is fenced');
foreach(['moved','withdrawn','pending','cancelled'] as $case){
    $w->movePending=$case==='moved';$w->enrollmentState=$case==='withdrawn'?'X':'0';
    $s->rootPending=$case==='pending';$w->state=$case==='cancelled'?'0':'1';
    try{Fence::withPendingEnrollment($s,$w,9,$run);throw new LogicException('accepted '.$case);}
    catch(SifException $e){ok($ran===2&&$s->locks===[]&&$w->locks===[],'pending decision denied '.$case);}
}
$s->rootPending=false;$w->state='1';$w->movePending=false;$w->enrollmentState='M';$w->idpag=99;
$stage=static function(array $scope)use($s,$w):array{
    ok(isset($s->locks[Roots::editionLock('2027:01:ACO')],$s->locks[Roots::editionLock('2027:01:OTHER')],
        $w->locks['intra-cancel-2008:9'],$w->locks['intra-cancel-2008:10']),'both staged USOC edition and enrollment leases held');
    return $scope;
};
try{Fence::withStagedCourseChange($s,$w,9,10,$stage);throw new LogicException('M accepted for ordinary owner');}
catch(SifException){ok($s->locks===[]&&$w->locks===[],'ordinary staged owner still rejects M');}
$scope=Fence::withStagedCourseChange($s,$w,9,10,$stage,true);
ok($scope[9]['idpag']===99&&$scope[10]['idpag']===100&&$s->locks===[]&&$w->locks===[],'USOC M source allowed with exact two scopes');
$w->enrollmentState='0';
$before=$ran;
$w->marker=str_repeat('a',32);
try{Fence::withCurrentEnrollment($s,$w,9,99,$run);throw new LogicException('orphan marker accepted');}
catch(SifException){ok($ran===$before&&$s->locks===[]&&$w->locks===[],'orphan WEB admission blocks native write before root');}
$w->marker=null;
foreach([[1142,0,0],[1054,1,0],[1146,1,0],[0,0,1]] as [$errno,$visible,$legacy]){
    $w->markerError=$errno;$w->markerTable=$visible;$w->legacy=$legacy;
    try{Fence::withCurrentEnrollment($s,$w,9,99,$run);throw new LogicException('uncertain marker schema accepted');}
    catch(SifException){ok($ran===$before&&$s->locks===[]&&$w->locks===[],'invalid or mixed marker schema blocked');}
}
$w->legacy=0;$w->markerError=1146;$w->markerTable=0;
ok(Fence::withCurrentEnrollment($s,$w,9,99,$run)===['ok'=>true]&&$ran===$before+1,'confirmed pre-migration absence preserves native path');
echo "CUR010 specialist ingress fake PDO PASS\n";
