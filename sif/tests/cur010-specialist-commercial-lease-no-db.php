<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\CourseCancellationSpecialistLease as Lease;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function rejects(Closure $f,string $label):void {try{$f();}catch(DomainException){check(true,$label);return;}throw new RuntimeException('Unexpected acceptance: '.$label);}
function row(int $id,string $course,string $type='P'):array {
    return ['ID'=>$id,'IDPAG'=>42,'ANY'=>'2027','MES'=>1,'CURS'=>$course,'TIPUS_INSC'=>$type,
        'TIPUS_DESC'=>0,'USOC_PAYMENT_MODEL'=>null,'A_PAGAR'=>'90.00','PAGAMENT'=>'55.10'];
}
$b=['owner'=>'PACK','edition_id'=>'2027:01:ACO','enrollment_id'=>1];
$a=row(1,'ACO');$c=row(2,'GEST');
$x=Lease::scope($b,[$c,$a],[]);
check($x['editions']===['2027:01:ACO','2027:01:GEST']&&array_keys($x['members'])===[1,2],'PACK captures complete sorted family');
check($x['members'][2]['payment_cents']===5510&&$x['members'][2]['price_cents']===9000,'prices and projections in invariant');
$c['A_PAGAR']='95.00';check($x!==Lease::scope($b,[$a,$c],[]),'repricing detected');
$c['A_PAGAR']='90.00';$c['PAGAMENT']='50.00';check($x!==Lease::scope($b,[$a,$c],[]),'sibling debit detected');
rejects(fn()=>Lease::scope($b,[$a,$a],[]),'duplicate member rejected');
rejects(fn()=>Lease::scope($b,[$a,row(2,'GEST','G')],[]),'mixed receipt rejected');
rejects(fn()=>Lease::scope($b,[$a,$c],[['ID'=>32,'USAT'=>2]]),'gift inside shared family rejected');
$g=$b;$g['owner']='GRUP';check(Lease::scope($g,[row(1,'ACO','G'),row(2,'ACO','G')],[])['editions']===['2027:01:ACO'],'GRUP same edition deduplicated');
$u=$b;$u['owner']='USOC';$one=row(1,'ACO','I');$one['TIPUS_DESC']=4;$one['USOC_PAYMENT_MODEL']='ENTITY_FINANCING';
check(Lease::scope($u,[$one],[])['members'][1]['usoc_model']==='ENTITY_FINANCING','USOC exact model retained');
$unknown=$one;$unknown['USOC_PAYMENT_MODEL']=null;rejects(fn()=>Lease::scope($u,[$unknown],[]),'unknown USOC model rejected');
$r=$b;$r['owner']='REGAL';$gift=row(1,'ACO','R');$link=['ID'=>11,'USAT'=>1,'code_hash'=>str_repeat('a',64)];
check(Lease::scope($r,[$gift],[$link])['gift_id']===11,'REGAL exact consumed link scope');
rejects(fn()=>Lease::scope($r,[$gift],[]),'missing gift link rejected');
rejects(fn()=>Lease::scope($r,[$gift],[array_replace($link,['USAT'=>2])]),'gift belongs to another enrollment rejected');
echo "CUR010 specialist commercial scope PASS\n";

final class SpecialistStmt extends PDOStatement {
    private array $rows=[];
    public function __construct(private Closure $call){}
    public function execute(?array $params=null):bool {$this->rows=($this->call)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
        return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>array_values($r)[0],$this->rows):$this->rows;
    }
    public function errorCode():?string{return "00000";}
    public function closeCursor():bool{return true;}
    public function fetchColumn(int $column=0):mixed{return $this->rows===[]?false:array_values($this->rows[0])[$column];}
}
final class SpecialistDb extends PDO {
    public array $markers=[]; public array $locks=[]; public array $members=[]; public bool $pendingPay=false;
    public function __construct(public string $schema,public int $id){}
    public function getAttribute(int $attr):mixed {return match($attr){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false};}
    public function inTransaction():bool{return false;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$s=$this->prepare($query);$s->execute();return $s;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return new SpecialistStmt(function(array $args)use($sql):array{
            if($sql==='SELECT @@server_uuid') return [['fixture-server']];
            if($sql==='SELECT DATABASE()') return [[$this->schema]];
            if($sql==='SELECT CONNECTION_ID()')return [[$this->id]];
            if(str_contains($sql,'GET_LOCK')){if(isset($this->locks[$args[0]]))return [[0]];$this->locks[$args[0]]=$this->id;return [[1]];}
            if(str_contains($sql,'IS_USED_LOCK')&&str_contains($sql,'CONNECTION_ID'))return [[($this->locks[$args[0]]??null)===$this->id?1:0]];
            if(str_contains($sql,'IS_USED_LOCK'))return [[$this->locks[$args[0]]??null]];
            if(str_contains($sql,'RELEASE_LOCK')){unset($this->locks[$args[0]]);return [[1]];}
            if(str_contains($sql,'SELECT * FROM edition_lifecycle_event'))return [];
            if(str_contains($sql,'FROM intra_course_change_2007'))return [];
            if(str_contains($sql,'LEFT JOIN intra_cur010_edition_admission'))return [[$this->markers[implode(':',$args)]??null]];
            if(str_contains($sql,'SELECT IDPAG FROM inscripcions'))return [[42]];
            if(str_contains($sql,'FROM inscripcions WHERE IDPAG'))return $this->members;
            if(str_contains($sql,'FROM regal g JOIN inscripcions'))return [];
            if(str_contains($sql,'SELECT DISTINCT i.SOURCE_TYPE'))return [];
            if(str_contains($sql,'LEFT JOIN payment_transaction'))return $this->pendingPay?[[1]]:[];
            throw new LogicException('Unexpected query '.$sql);
        });
    }
}
foreach(['SIF_ENV=development','SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0','SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED=1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1','SIF_REDSYS_COURSE_CUTOVER_ENABLED=1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1'] as $setting)putenv($setting);
$s=new SpecialistDb('sif_dev',8);$w=new SpecialistDb('web_dev',9);
$root=Roots::editionLock('2027:01:ACO');$sibling=Roots::editionLock('2027:01:GEST');
$s->locks[$root]=8;$w->locks['intra-cancel-2008:1']=9;$w->members=[row(1,'ACO'),row(2,'GEST')];
$individual=$b;
$b['operation_id']=str_repeat('a',32);
$w->markers[$b['edition_id']]=$b['operation_id'];
$ran=0;
$fence=fn()=>($s->locks[$root]??null)===8;
$run=function(Closure $held,array $scope)use(&$ran,$s,$w,$sibling):int {
    check($held()===true&&($s->locks[$sibling]??null)===8&&($w->locks['intra-cancel-2008:2']??null)===9,'all member locks live during native writer');
    return ++$ran;
};
check(Lease::run($s,$w,$b,$fence,$run)===1,'native writer executed once');
check($s->locks===[$root=>8]&&$w->locks===['intra-cancel-2008:1'=>9],'preserve borrowed root and release sibling locks');
$s->locks[$sibling]=12;
rejects(fn()=>Lease::run($s,$w,$b,$fence,$run),'busy sibling denies before writer');
check($s->locks===[$root=>8,$sibling=>12]&&$ran===1,'foreign lock preserved');
unset($s->locks[$sibling]);$s->pendingPay=true;
rejects(fn()=>Lease::run($s,$w,$b,$fence,$run),'unreconciled PAY denies before writer');
check($s->locks===[$root=>8]&&$w->locks===['intra-cancel-2008:1'=>9]&&$ran===1,'PAY denial releases owned locks');
$s->pendingPay=false;
rejects(fn()=>Lease::run($s,$w,$b,$fence,function()use($w){$w->members[1]['A_PAGAR']='100.00';}),'changed price is not a successful native receipt');
check($s->locks===[$root=>8]&&$w->locks===['intra-cancel-2008:1'=>9],'uncertain result releases owned locks');
echo "CUR010 specialist lease fake PDO PASS\n";

$w->members=[row(1,'ACO'),row(2,'GEST')];
$w->locks=[];
rejects(fn()=>Lease::runIndividualPreview($s,$w,$individual,$fence,$run),'individual preview rejects mass admission');
$w->markers=[];
check(Lease::runIndividualPreview($s,$w,$individual,$fence,$run)===2,'individual preview without a mass request');
check($s->locks===[$root=>8]&&$w->locks===[],'individual preview releases all family locks');
foreach ([\Prisma\Sif\Service\TransitionalProjectionIngress::lockName(2),'sif:uc014:course:2'] as $busy) {
    $s->locks[$busy]=12;
    rejects(fn()=>Lease::runIndividualPreview($s,$w,$individual,$fence,$run),'foreign payment lock blocks individual preview');
    check($s->locks===[$root=>8,$busy=>12]&&$w->locks===[]&&$ran===2,'contention preserves foreign payment lock');
    unset($s->locks[$busy]);
}
try {
    Lease::runIndividualWrite($s,$w,$individual,$fence,$run);
    throw new LogicException('Missing writer evidence accepted');
} catch (DomainException $error) {
    check($error->getMessage()==='FAC044_WRITER_COVERAGE_UNVERIFIED' && $ran===2,'write requires independent FAC044 evidence');
}
