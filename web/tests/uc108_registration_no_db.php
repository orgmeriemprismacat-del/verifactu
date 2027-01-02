<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Uc108Registration.php';
function check($ok,$label){if(!$ok)throw new RuntimeException($label);}
final class TestDb {
    public array $rows=[]; public int $writes=0; public bool $locked=false; public bool $race=false; public bool $failLock=false; public bool $failInsert=false;
    public function prepare($sql){return new TestStmt($this,$sql);}
    public function lastInsertId(){return 51;}
    public function reserveNamedLock($key,$seconds){if($this->failLock)throw new RuntimeException('lock');$this->locked=true;if($this->race)$this->rows=[[50,0]];}
    public function releaseNamedLock($key){$this->locked=false;}
}
final class TestStmt {
    public int $affected_rows=0; private array $out=[];private array $rows=[];private array $params=[];
    public function __construct(private TestDb $db,private string $sql){}
    public function bind_param($types,&...$params){$this->params=$params;return strlen($types)===count($params);}
    public function execute(){
        if(str_starts_with($this->sql,'SELECT ID FROM amigable'))$this->rows=[[42]];
        elseif(str_starts_with($this->sql,'SELECT CODI_CURS'))$this->rows=[['T1','Tastet']];
        elseif(str_starts_with($this->sql,'SELECT ID, INSC_CURS'))$this->rows=$this->db->rows;
        elseif(str_starts_with($this->sql,'SELECT TITOL'))$this->rows=[['Tastet']];
        elseif(str_starts_with($this->sql,'SELECT VALOR'))$this->rows=[['test-key']];
        elseif($this->sql===Uc108Registration::INSERT){
            check($this->db->locked,'insert without lock'); check(count($this->params)===9,'insert values');check($this->params[4]==='12345678Z','document');$this->db->writes++;
            $this->db->rows=[[51,0]]; if($this->db->failInsert)return false;
            $this->affected_rows=1;
        }else throw new RuntimeException('unexpected SQL');
        return true;
    }
    public function store_result(){return true;}
    public function bind_result(&...$values){$this->out=$values;return true;}
    public function fetch(){if(!$this->rows)return null;$row=array_shift($this->rows);foreach($row as $i=>$v)$this->out[$i]=$v;return true;}
    public function close(){}
}
function rejected(callable $f){try{$f();}catch(Throwable $e){return true;}return false;}
$post=['nom'=>'Anna','cog'=>'Prova','dni'=>'12345678Z','email'=>'TEST@example.org','email_conf'=>'test@example.org','poblacio'=>'Badalona','conegut'=>'Web','tipus_doc'=>'NIF/NIE','url'=>'/tastets/prova','codiCurs'=>'T1','mailing'=>1];
$c=Uc108Registration::command($post);
check($c['email']==='test@example.org','email normalization');
check(Uc108Registration::command(array_replace($post,['tipus_doc'=>'Altres','dni'=>'12345678-z']))['document']==='12345678Z','identity normalization');
check(rejected(fn()=>Uc108Registration::command(array_replace($post,['email_conf'=>'other@example.org']))),'invalid email');
$db=new TestDb();
check(Uc108Registration::precheck($db,$c)==='','precheck');check($db->writes===0,'precheck read only');
$r=Uc108Registration::register($db,$db,$c);
check($r['status']==='INSERTED'&&$db->writes===1&&!$db->locked,'successful insert');
check(Uc108ConfirmationToken::verify($r['token'],'/tastets/prova','test-key')['id']===51,'token verification');
check(Uc108ConfirmationToken::verify($r['token'],'/tastets/other','test-key')===null,'token route binding');
check(Uc108Registration::register($db,$db,$c)['status']==='DUPLICATE'&&$db->writes===1,'retry no duplicate');
foreach([[[7,0]],[[7,1]],[[7,0],[8,1]]] as $rows){$d=new TestDb();$d->rows=$rows;check(Uc108Registration::register($d,$d,$c)['status']==='DUPLICATE'&&$d->writes===0,'existing registration');}
$d=new TestDb();$d->race=true;check(Uc108Registration::register($d,$d,$c)['status']==='DUPLICATE'&&$d->writes===0&&!$d->locked,'recheck under lock');
$d=new TestDb();$d->failLock=true;check(rejected(fn()=>Uc108Registration::register($d,$d,$c))&&$d->writes===0,'lock failure');
$d=new TestDb();$d->failInsert=true;check(rejected(fn()=>Uc108Registration::register($d,$d,$c))&&$d->writes===1&&!$d->locked,'unknown result');check(Uc108Registration::register($d,$d,$c)['status']==='DUPLICATE'&&$d->writes===1,'no repeat after unknown insert');
$d=new TestDb();check(rejected(fn()=>Uc108Registration::register($d,$d,array_replace($c,['claimedCourseCode'=>'OTHER'])))&&$d->writes===0,'mismatched course');
echo "PASS UC108 registration no DB\n";
