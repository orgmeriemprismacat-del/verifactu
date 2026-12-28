<?php
declare(strict_types=1);
// Pure contract test; no operations against a real DB.
require __DIR__.'/../app/Cur010WebEditionAdmission.php';
final class EditionStmt extends PDOStatement {
    public function __construct(private array $values) {}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->values;}
    public function fetchColumn(int $column=0):mixed{return $this->values[0]??false;}
}
final class EditionDb extends PDO {
    public bool $tx=true;public array $parent=['1'];public array $marker=[];public int $legacy=0;public array $reads=[];
    public function __construct(){}
    public function inTransaction():bool{return $this->tx;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if($query==='SELECT DATABASE()')return new EditionStmt(['web_dev']);
        if(str_contains($query,'information_schema.COLUMNS'))return new EditionStmt([$this->legacy]);
        throw new LogicException('unexpected query');
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        $this->reads[]=$query;
        if(str_contains($query,'SELECT ESTAT FROM curs'))return new EditionStmt($this->parent);
        if(str_contains($query,'SELECT REQUEST_ID FROM intra_cur010_edition_admission'))return new EditionStmt($this->marker);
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
