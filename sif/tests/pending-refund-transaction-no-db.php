<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundRegistration as Bridge;
require dirname(__DIR__).'/src/autoload.php';

final class Fac044TxProbe extends PDO
{
    public array $calls=[];
    public bool $active=false;
    public string $mode='ok';
    public mixed $release=1;
    public function __construct() {}
    public function inTransaction():bool { return $this->active; }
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
        if ($query!=='SELECT RELEASE_LOCK(?)') throw new LogicException('Unexpected SQL');
        $this->calls[]='release';
        return new Fac044ReleaseProbe($this->release);
    }
}
final class Fac044ReleaseProbe extends PDOStatement
{
    public function __construct(private mixed $result) {}
    public function execute(?array $params=null):bool
    {
        if ($params!==['fac044:test']) throw new LogicException('Wrong lock');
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
function rejectFac044(callable $fn):RuntimeException
{
    try { $fn(); } catch (RuntimeException $e) { return $e; }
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
    $db=new Fac044TxProbe(); $db->active=$active;
    invokeFac044('finish',$db,'fac044:test',null);
    checkFac044(!$db->active && $db->calls===($active?['rollback','release']:['release'])); ++$count;
}
$primary=new DomainException('primary');
foreach (['false','throw','stuck'] as $mode) {
    $db=new Fac044TxProbe(); $db->active=true; $db->mode=$mode;
    $e=rejectFac044(fn()=>invokeFac044('finish',$db,'fac044:test',$primary));
    checkFac044($db->calls===['rollback','release'] && $e->getPrevious()===$primary); ++$count;
}
foreach ([0,null,false] as $release) {
    $db=new Fac044TxProbe(); $db->release=$release;
    $e=rejectFac044(fn()=>invokeFac044('finish',$db,'fac044:test',$primary));
    checkFac044($db->calls===['release'] && $e->getPrevious()===$primary); ++$count;
}
echo "PASS FAC044 transaction boundaries: $count checks\n";
