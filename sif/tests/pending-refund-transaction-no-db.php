<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundRegistration as Bridge;
use Prisma\Sif\Service\PendingRefundCases as Cases;
require dirname(__DIR__).'/src/autoload.php';

final class Fac044TxProbe extends PDO
{
    public array $calls=[];
    public bool $active=false;
    public string $mode='ok';
    public mixed $release=1;
    public mixed $acquire=1;
    public mixed $owner=null;
    public string $session='17';
    public string $database='sif_dev';
    public string $driver='mysql';
    public int $errmode=PDO::ERRMODE_EXCEPTION;
    public bool $persistent=false;
    public bool $lostResponse=false;
    public function __construct() {}
    public function inTransaction():bool { return $this->active; }
    public function getAttribute(int $attribute):mixed {
        return match($attribute) {
            PDO::ATTR_DRIVER_NAME=>$this->driver, PDO::ATTR_ERRMODE=>$this->errmode,
            PDO::ATTR_PERSISTENT=>$this->persistent, default=>throw new LogicException('Unexpected attribute'),
        };
    }
    private function effect(string $name,bool $next):bool
    {
        $this->calls[]=$name;
        if ($this->mode==='throw') throw new RuntimeException('fixture transaction failure');
        if ($this->mode==='false') return false;
        if ($this->mode!=='stuck') $this->active=$next;
        return true;
    }
    public function beginTransaction():bool { return $this->effect('begin',true); }
    public function commit():bool { return $this->effect('commit',false); }
    public function rollBack():bool { return $this->effect('rollback',false); }
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return new Fac044StatementProbe($this,$query);
    }
    public function answer(string $sql,array $params):mixed
    {
        if ($sql==='SELECT CONNECTION_ID()' && $params===[]) return $this->session;
        if ($sql==='SELECT DATABASE()' && $params===[]) return $this->database;
        if ($params!==['fac044:test']) throw new LogicException('Wrong lock');
        if ($sql==='SELECT IS_USED_LOCK(?)') return $this->owner;
        if ($sql==='SELECT GET_LOCK(?, 5)') {
            $this->calls[]='acquire';
            if (in_array($this->acquire,[1,'1'],true)) $this->owner=$this->session;
            if ($this->lostResponse) throw new PDOException('lost acquisition response');
            return $this->acquire;
        }
        if ($sql==='SELECT RELEASE_LOCK(?)') {
            $this->calls[]='release';
            if (in_array($this->release,[1,'1'],true)) $this->owner=null;
            return $this->release;
        }
        throw new LogicException('Unexpected SQL');
    }
}
final class Fac044StatementProbe extends PDOStatement
{
    private mixed $result;
    public function __construct(private Fac044TxProbe $db,private string $sql) {}
    public function execute(?array $params=null):bool
    {
        $this->result=$this->db->answer($this->sql,$params??[]);
        return true;
    }
    public function errorCode():?string { return '00000'; }
    public function fetchColumn(int $column=0):mixed { return $this->result; }
}
function invokeFac044(string $method,mixed ...$args):mixed
{
    return (new ReflectionMethod(Bridge::class,$method))->invoke(null,...$args);
}
function checkFac044(bool $ok):void { if (!$ok) throw new LogicException('Unexpected transaction outcome'); }
function rejectFac044(callable $fn,string $class=RuntimeException::class):Throwable
{
    try { $fn(); } catch (Throwable $e) { if ($e instanceof $class) return $e; throw $e; }
    throw new LogicException('Uncertain outcome accepted');
}
$count=0;
foreach (['begin','commit','rollback'] as $method) {
    $before=$method!=='begin';
    $db=new Fac044TxProbe(); $db->active=$before;
    invokeFac044($method,$db);
    checkFac044($db->active===!$before && $db->calls===[$method]); ++$count;
    foreach (['false','throw','stuck'] as $mode) {
        $db=new Fac044TxProbe(); $db->active=$before; $db->mode=$mode;
        rejectFac044(fn()=>invokeFac044($method,$db));
        checkFac044($db->calls===[$method]); ++$count;
    }
    $db=new Fac044TxProbe(); $db->active=!$before;
    rejectFac044(fn()=>invokeFac044($method,$db));
    checkFac044($db->calls===[]); ++$count;
}
foreach ([false,true] as $active) {
    $db=new Fac044TxProbe(); $db->active=$active;$db->owner='17';
    invokeFac044('finish',$db,'fac044:test',null,'17',true);
    checkFac044(!$db->active && $db->calls===($active?['rollback','release']:['release'])); ++$count;
}
$primary=new DomainException('primary');
foreach (['false','throw','stuck'] as $mode) {
    $db=new Fac044TxProbe(); $db->active=true; $db->mode=$mode;$db->owner='17';
    $e=rejectFac044(fn()=>invokeFac044('finish',$db,'fac044:test',$primary,'17',true));
    checkFac044($db->calls===['rollback','release'] && $e->getPrevious()===$primary); ++$count;
}
foreach ([0,null,false] as $release) {
    $db=new Fac044TxProbe(); $db->release=$release;$db->owner='17';
    $e=rejectFac044(fn()=>invokeFac044('finish',$db,'fac044:test',$primary,'17',true));
    checkFac044($db->calls===['release'] && $e->getPrevious()===$primary); ++$count;
}
$db=new Fac044TxProbe();
checkFac044(invokeFac044('withCaseLock',$db,'fac044:test',static function(Closure $checkpoint):array {
    $checkpoint();return ['ok'=>true];
})===['ok'=>true] && $db->calls===['acquire','release']);++$count;
foreach (['borrowed','busy','lost','foreign','replaced'] as $mode) {
    $db=new Fac044TxProbe();
    if ($mode==='borrowed') $db->owner='17';
    if ($mode==='busy') {$db->owner='99';$db->acquire=0;}
    if ($mode==='lost') $db->lostResponse=true;
    $ran=false;
    $work=static function(Closure $checkpoint) use($db,$mode,&$ran):array {
        $ran=true;
        if ($mode==='foreign') $db->owner='99';
        if ($mode==='replaced') {$db->session='18';$db->owner='18';}
        $checkpoint();return [];
    };
    rejectFac044(fn()=>invokeFac044('withCaseLock',$db,'fac044:test',$work),$mode==='busy'?DomainException::class:RuntimeException::class);
    $expected=match($mode) {'borrowed'=>[],'lost'=>['acquire','release'],default=>['acquire']};
    checkFac044($db->calls===$expected && $ran===in_array($mode,['foreign','replaced'],true));++$count;
}
$env=getenv('SIF_ENV');putenv('SIF_ENV=development');
try {
    $s=new Fac044TxProbe();$w=new Fac044TxProbe();$w->database='web_dev';$w->session='18';$w->active=true;
    $identity=invokeFac044('fencedSessionIdentity',$s,$w);
    checkFac044($identity===['17','18']);++$count;
    foreach (['sif_db','web_db','web_tx','sif_session','web_session','driver'] as $mode) {
        $a=new Fac044TxProbe();$b=new Fac044TxProbe();
        $b->database='web_dev';$b->session='18';$b->active=true;
        if ($mode==='sif_db') $a->database='factures';
        if ($mode==='web_db') $b->database='gestio';
        if ($mode==='web_tx') $b->active=false;
        if ($mode==='sif_session') $a->session='19';
        if ($mode==='web_session') $b->session='19';
        if ($mode==='driver') $b->driver='sqlite';
        rejectFac044(fn()=>invokeFac044('assertFencedSessionIdentity',$a,$b,$identity),LogicException::class);++$count;
    }
} finally {putenv($env===false?'SIF_ENV':'SIF_ENV='.$env);}
// Test the actual bridge helper, not a reconstruction of its finally.
foreach ([true,false,'result'] as $value) {
    $rechecks=0;
    $result=invokeFac044('withOwnerRecheck',static fn()=>$value,
        static function() use(&$rechecks):void { ++$rechecks; });
    checkFac044($result===$value && $rechecks===1); ++$count;
}
foreach ([false,true] as $lost) {
    $rechecks=0;
    $work=static function() use($primary):never { throw $primary; };
    $checkpoint=static function() use($lost,&$rechecks):void {
        ++$rechecks;
        if ($lost) throw new LogicException('fixture replaced connection');
    };
    $e=rejectFac044(fn()=>invokeFac044('withOwnerRecheck',$work,$checkpoint),
        $lost?RuntimeException::class:DomainException::class);
    checkFac044($rechecks===1 && ($lost?$e->getPrevious()===$primary:$e===$primary)); ++$count;
}
$checkpointFailure=new LogicException('fixture lost owner after successful operation');
$e=rejectFac044(fn()=>invokeFac044('withOwnerRecheck',static fn()=>['registered'=>true],
    static function() use($checkpointFailure):never { throw $checkpointFailure; }));
checkFac044($e->getPrevious()===$checkpointFailure); ++$count;

// Recovery is allowed on clean disposable DEV sessions only, and the same
// physical owner must persist even when the shared projector reuses ACK.
$gates=['SIF_ENV'=>'development','SIF_PENDING_REFUNDS_DEV'=>'1','SIF_PENDING_REFUNDS_WRITE_DEV'=>'1',
    'SIF_PENDING_REFUNDS_RECONCILE_DEV'=>'1'];
$old=[];
foreach ($gates as $key=>$value) { $old[$key]=getenv($key); putenv("$key=$value"); }
try {
    $config=['refund_registration'=>['enabled'=>true,'transitional_only'=>true]];
    $ownerMethod=new ReflectionMethod(Cases::class,'freshRecoveryOwner');
    $fresh=static function():array {
        $s=new Fac044TxProbe();$w=new Fac044TxProbe();$w->database='web_dev';$w->session='18';
        return [$s,$w];
    };
    [$s,$w]=$fresh();
    $owner=$ownerMethod->invoke(null,$s,$w,$config);
    checkFac044($owner===['17','18'] && $s->calls===[] && $w->calls===[]); ++$count;
    foreach (['production_sif','production_web','wrong_driver','persistent','errmode','sif_tx','web_tx','same_pdo','disabled'] as $mode) {
        [$s,$w]=$fresh();$cfg=$config;
        if ($mode==='production_sif') $s->database='factures';
        if ($mode==='production_web') $w->database='gestio';
        if ($mode==='wrong_driver') $w->driver='sqlite';
        if ($mode==='persistent') $w->persistent=true;
        if ($mode==='errmode') $s->errmode=PDO::ERRMODE_SILENT;
        if ($mode==='sif_tx') $s->active=true;
        if ($mode==='web_tx') $w->active=true;
        if ($mode==='same_pdo') $w=$s;
        if ($mode==='disabled') $cfg['refund_registration']['transitional_only']=false;
        rejectFac044(fn()=>$ownerMethod->invoke(null,$s,$w,$cfg),LogicException::class);
        checkFac044($s->calls===[] && $w->calls===[]); ++$count;
    }
    // Exercise both public recovery entry points: reject the DEV/production
    // mismatch before loading a settlement, journal or shared projector.
    foreach (['recoverSettlement','recoverCommittedProjection'] as $method) {
        [$s,$w]=$fresh(); $w->database='gestio';
        $id='12345678-1234-1234-1234-123456789abc';
        $arg=$method==='recoverSettlement'?2:str_repeat('a',64);
        $e=rejectFac044(fn()=>Cases::$method($s,$w,$id,$arg,['actor_id'=>'fixture'],$config,
            static fn()=>throw new LogicException('Fence must not run')),LogicException::class);
        checkFac044($e->getMessage()==='Refund owner physical DEV context lost'
            && $s->calls===[] && $w->calls===[]); ++$count;
    }
    foreach (['sif_session','web_session','sif_schema','web_schema'] as $mode) {
        [$s,$w]=$fresh();
        $e=rejectFac044(fn()=>invokeFac044('withOwnerRecheck',static function() use($s,$w,$mode):array {
            if ($mode==='sif_session') $s->session='19';
            if ($mode==='web_session') $w->session='19';
            if ($mode==='sif_schema') $s->database='factures';
            if ($mode==='web_schema') $w->database='gestio';
            return ['status'=>'ACKNOWLEDGED'];
        },static fn()=>Bridge::assertDevSessionIdentity($s,$w,$owner)));
        checkFac044($e->getPrevious() instanceof LogicException && $s->calls===[] && $w->calls===[]); ++$count;
    }
} finally {
    foreach ($old as $key=>$value) putenv($value===false?$key:"$key=$value");
}
echo "PASS FAC044 transaction and owner checkpoints: $count checks\n";
