<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require dirname(__DIR__).'/connection-check.php';

function check(bool $ok):void{if(!$ok)throw new RuntimeException('check failed');}
function refuses(callable $f,string $reason):void{
    try{$f();throw new LogicException('not refused');}
    catch(DomainException $e){check($e->getMessage()===$reason);}
}
$bundle=['dsn'=>'mysql:host=localhost;dbname=web_dev;charset=utf8mb4','user'=>'example','password'=>'example-secret'];
check(lotCheckDsn($bundle,$bundle,'web_dev')===$bundle['dsn']);
refuses(fn()=>lotCheckDsn($bundle,array_replace($bundle,['password'=>'other']),'web_dev'),'CONFIG_MISMATCH');
refuses(fn()=>lotCheckDsn($bundle,$bundle,'gestio_dev'),'DSN_INVALID');
foreach(['mysql:host=localhost;dbname=web_dev;dbname=web','mysql:host=localhost;dbname=web_dev;port=0',
    'mysql:host=p:localhost;dbname=web_dev','mysql:unix_socket=/tmp/mysql.sock;dbname=web_dev',
    'mysql:host=localhost;dbname=web_dev;charset=latin1'] as $dsn){
    $bad=array_replace($bundle,['dsn'=>$dsn]);
    refuses(fn()=>lotCheckDsn($bad,$bad,'web_dev'),'DSN_INVALID');
}
$bad=$bundle+['options'=>[1=>2]];
refuses(fn()=>lotCheckDsn($bad,$bad,'web_dev'),'CONFIG_MISMATCH');
$e=new PDOException('private password');$e->errorInfo=['28000',1045,'private password'];
check(lotCheckError($e)==='ACCESS_DENIED (1045)');
check(lotCheckError(new RuntimeException('Transitional database privilege boundary not verified'))==='WEB_GRANT_BOUNDARY');
check(lotCheckError(new RuntimeException('Cross-channel fence not qualified; retry original operation'))==='FENCE_NOT_QUALIFIED');
check(lotCheckError(new RuntimeException('private message'))==='NO_VERIFICAT');
class ProbeStatement extends PDOStatement{
    public function __construct(private mixed $value){}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
    public function closeCursor():bool{return true;}
}
class ProbeDb extends PDO{
    public array $queries=[];
    public function __construct(private string $schema,private int $readOnly){}
    public function exec(string $statement):int|false{$this->queries[]=$statement;return 0;}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        $this->queries[]=$query;
        return new ProbeStatement(match($query){
            'SELECT @@session.transaction_read_only'=>$this->readOnly,
            'SELECT DATABASE()'=>$this->schema,
            'SELECT 1 FROM inscripcions LIMIT 1'=>1,
            default=>throw new RuntimeException('unexpected query'),
        });
    }
}
$d=new ProbeDb('web_dev',1);
lotCheckRead($d,'web_dev');
check($d->queries===['SET SESSION TRANSACTION READ ONLY','SELECT @@session.transaction_read_only','SELECT DATABASE()','SELECT 1 FROM inscripcions LIMIT 1']);
$d=new ProbeDb('web_dev',0);
refuses(fn()=>lotCheckRead($d,'web_dev'),'READ_ONLY_FAILED');
check(count($d->queries)===2);
$d=new ProbeDb('web',1);
refuses(fn()=>lotCheckRead($d,'web_dev'),'WRONG_SCHEMA');
check(count($d->queries)===3);
// The guards must return before accessing any PDO, filesystem or authentication.
$r=lotDevConnectionCheck(['scope'=>'WEB','environment'=>'production'],[]);
check($r['web_dev']['read']==='NO_VERIFICAT');
$r=lotDevConnectionCheck(['scope'=>'DEV','environment'=>'development','permit'=>['some'=>'permit']],[]);
check($r['sif_dev']['read']==='NO_VERIFICAT');
echo "connection-check: PASS\n";
