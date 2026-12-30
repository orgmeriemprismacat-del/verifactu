<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require dirname(__DIR__).'/connection-check.php';
require dirname(__DIR__,4).'/src/Database/TransitionalWebGrantBoundary.php';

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
// Diagnose using the canonical parser on exactly two metadata statements.
class GrantProbeStatement extends PDOStatement{
    public function __construct(private mixed $value){}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->value;}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
    public function closeCursor():bool{return true;}
}
class GrantProbeDb extends PDO{
    public array $queries=[];
    public function __construct(private array $grants,private mixed $mode){}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        $this->queries[]=$query;
        if($query==='SHOW GRANTS FOR CURRENT_USER()')return new GrantProbeStatement($this->grants);
        if($query==='SELECT @@GLOBAL.partial_revokes'){
            if($this->mode instanceof Throwable)throw $this->mode;
            return new GrantProbeStatement($this->mode);
        }
        throw new RuntimeException('Unexpected SQL');
    }
}
$escaped='web'.chr(92).'_dev';
$select='GRANT SELECT ON `'.$escaped.'`.* TO `private-user`@`secret-host`';
$usage='GRANT USAGE ON *.* TO `private-user`@`secret-host`';
$full='GRANT ALL PRIVILEGES ON `'.$escaped.'`.* TO `private-user`@`secret-host`';
$unknown=new PDOException('secret-text');$unknown->errorInfo=['HY000',1193,'secret-text'];
$denied=new PDOException('secret-text');$denied->errorInfo=['42000',1227,'secret-text'];
foreach([
    [[$usage,$select],0,'GRANTS_CONFORMES_EN_SESSIO_LECTURA · REBUIG_PAY_PENDENT'],
    [[$usage,$full],0,'PRIVILEGIS_NO_ADMESOS_PEL_PERFIL_SELECT'],
    [[$usage,'GRANT SELECT ON `web_dev`.* TO `private-user`@`secret-host`'],0,'ESQUEMA_AMBIGU_O_MULTIBD'],
    [[$usage,'GRANT SELECT ON `web_dev`.* TO `private-user`@`secret-host`'],1,'GRANTS_CONFORMES_EN_SESSIO_LECTURA · REBUIG_PAY_PENDENT'],
    [[$usage,$select,'GRANT SELECT ON `gestio`.`factures` TO `private-user`@`secret-host`'],0,'PERMIS_FORA_WEB_DEV'],
    [[$usage,'GRANT SELECT ON `web_dev`.`inscripcions` TO `private-user`@`secret-host`'],0,'FALTA_SELECT_GLOBAL_WEB_DEV'],
    [[$usage,'GRANT `secret-role` TO `private-user`@`secret-host`'],0,'ROL_O_GRANT_NO_ADMES'],
    [[$usage,$select.' WITH GRANT OPTION'],0,'ROL_O_GRANT_NO_ADMES'],
    [[$usage,$select],$unknown,'PARTIAL_REVOKES_NO_DISPONIBLE (1193)'],
    [[$usage,$select],$denied,'PARTIAL_REVOKES_NO_VERIFICAT · ACCESS_DENIED (1227)'],
    [[$usage,$select],null,'PARTIAL_REVOKES_NO_VERIFICAT'],
] as [$grants,$mode,$expected]){
    $d=new GrantProbeDb($grants,$mode);
    $actual=lotWebGrantDetail($d);
    check($actual===$expected);
    check($d->queries===['SHOW GRANTS FOR CURRENT_USER()','SELECT @@GLOBAL.partial_revokes']);
    check(!str_contains($actual,'private-user')&&!str_contains($actual,'secret-'));
}
// The guards must return before accessing any PDO, filesystem or authentication.
$r=lotDevConnectionCheck(['scope'=>'WEB','environment'=>'production'],[]);
check($r['web_dev']['read']==='NO_VERIFICAT');
$r=lotDevConnectionCheck(['scope'=>'DEV','environment'=>'development','permit'=>['some'=>'permit']],[]);
check($r['sif_dev']['read']==='NO_VERIFICAT');
echo "connection-check: PASS\n";
