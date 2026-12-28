<?php
declare(strict_types=1);
// Pure contract test; no operations against a real DB.
require __DIR__.'/../app/Cur010WebEditionAdmission.php';
final class EditionStmt extends PDOStatement {
    public function __construct(private array $values,private ?Closure $resolver=null) {}
    public function execute(?array $params=null):bool{if($this->resolver!==null)$this->values=($this->resolver)($params);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->values;}
    public function fetchColumn(int $column=0):mixed{return $this->values[0]??false;}
}
final class EditionDb extends PDO {
    public bool $tx=true;public array $parent=['1'];public array $marker=[];public int $legacy=0;public array $reads=[];public ?array $byEdition=null;public array $identity=[['ANY'=>'2027','MES'=>'1','CURS'=>'ACO']];public int $owned=1;public int $acquired=1;
    public function __construct(){}
    public function inTransaction():bool{return $this->tx;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if($query==='SELECT DATABASE()')return new EditionStmt(['web_dev']);
        if(str_contains($query,'information_schema.COLUMNS'))return new EditionStmt([$this->legacy]);
        throw new LogicException('unexpected query');
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        $this->reads[]=$query;
        if(str_contains($query,'SELECT `ANY`,MES,CURS FROM inscripcions'))return new EditionStmt($this->identity);
        if(str_contains($query,'GET_LOCK'))return new EditionStmt([$this->acquired]);
        if(str_contains($query,'IS_USED_LOCK'))return new EditionStmt([$this->owned]);
        if(str_contains($query,'SELECT ESTAT FROM curs'))return new EditionStmt($this->parent);
        if(str_contains($query,'SELECT REQUEST_ID FROM intra_cur010_edition_admission'))return new EditionStmt($this->marker,$this->byEdition===null?null:fn($args)=>$this->byEdition[implode(':',$args)]??[]);
        throw new LogicException('unexpected query');
    }
}
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$db=new EditionDb();
Cur010WebEditionAdmission::assertClearForWrite($db,'2027:01:ACO');
check(count($db->reads)===2&&str_contains($db->reads[0],'FROM curs')&&str_contains($db->reads[0],'FOR SHARE')&&str_contains($db->reads[1],'FOR SHARE'),'parent then marker shared locking reads');
$db->marker=[str_repeat('a',32)];
check(Cur010WebEditionAdmission::marker($db,'2027:01:ACO','UPDATE')===$db->marker[0],'exclusive claim reader uses same marker');
foreach(['marker','ambiguous','legacy','transaction','missing parent'] as $case){
    $db->marker=match($case){'marker'=>[str_repeat('a',32)],'ambiguous'=>['x','y'],default=>[]};
    $db->legacy=$case==='legacy'?1:0;$db->tx=$case!=='transaction';$db->parent=$case==='missing parent'?[]:['1'];
    try{Cur010WebEditionAdmission::assertClearForWrite($db,'2027:01:ACO');throw new LogicException('accepted '.$case);}
    catch(RuntimeException|DomainException $e){check(true,'blocked '.$case);}
}

$db=new EditionDb();
$root='2027:01:ACO';$sibling='2027:02:ACO';$request=str_repeat('a',32);
$db->byEdition=[$root=>[$request]];
Cur010WebEditionAdmission::assertCommercialMarkers($db,[$root,$sibling],$root,$request,'SHARE');
check(true,'commercial root exact and sibling clear');
foreach ([[$root=>[$request],$sibling=>[str_repeat('b',32)]],[$root=>[str_repeat('b',32)]],[]] as $markers) {
    $db->byEdition=$markers;
    try{Cur010WebEditionAdmission::assertCommercialMarkers($db,[$root,$sibling],$root,$request,'SHARE');throw new LogicException('accepted wrong commercial marker');}
    catch(DomainException $e){check(true,'rejected orphan sibling or mismatched root');}
}

// Existing flag evaluated only within this isolated contract-test process.
$oldEnv=getenv('SIF_ENV');$oldFence=getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV');
try {
    putenv('SIF_ENV=development');putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
    $db=new EditionDb();$db->tx=false;
    check(Cur010WebEditionAdmission::acquireEnrollmentEdition($db,1)===null&&!$db->reads,'OFF leaves original writer untouched');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
    $name=Cur010WebEditionAdmission::acquireEnrollmentEdition($db,1);$db->tx=true;
    Cur010WebEditionAdmission::assertEnrollmentWrite($db,$db->identity[0],$name);
    check(true,'identity writer holds canonical edition lease');
    $db->owned=0;
    try{Cur010WebEditionAdmission::assertEnrollmentWrite($db,$db->identity[0],$name);throw new LogicException('lost lease accepted');}
    catch(DomainException $e){check(true,'lost identity lease rejected');}
    $db->owned=1;$db->identity[0]['MES']='2';
    try{Cur010WebEditionAdmission::assertEnrollmentWrite($db,$db->identity[0],$name);throw new LogicException('moved enrollment accepted');}
    catch(DomainException $e){check(true,'moved identity enrollment rejected');}
} finally {
    putenv($oldEnv===false?'SIF_ENV':'SIF_ENV='.$oldEnv);
    putenv($oldFence===false?'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV':'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV='.$oldFence);
}
