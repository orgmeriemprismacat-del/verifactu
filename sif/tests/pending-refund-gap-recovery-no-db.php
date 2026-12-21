<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\PendingRefundRuntimeOwner as Owner;
use Prisma\Sif\Service\PendingRefundRetentionEvidenceProvider;
require dirname(__DIR__).'/src/autoload.php';

function checkGap(bool $ok):void { if (!$ok) throw new Exception('FAC044 gap assertion failed'); }
function rejectGap(Closure $fn):void {
    try { $fn(); } catch (DomainException|LogicException|RuntimeException) { return; }
    throw new Exception('Unsafe FAC044 gap recovery accepted');
}

$id='11111111-1111-4111-8111-111111111111';
$key=str_repeat('a',64);
$cmd=['action'=>'recover_unlinked_registration','case_id'=>$id,'version'=>3];
checkGap(Owner::recoveryCommand($cmd)===[$id,3]);
foreach (['registration','operation','cents','actor_id','digest','name'] as $extra)
    rejectGap(fn()=>Owner::recoveryCommand($cmd+[$extra=>'unsafe']));
foreach ([0,-1,'3',4294967296,true] as $v) rejectGap(fn()=>Owner::recoveryCommand(array_replace($cmd,['version'=>$v])));
checkGap(Cases::uniqueUnlinkedRegistration([])===null);
checkGap(Cases::uniqueUnlinkedRegistration([$key])===$key);
foreach ([[$key,str_repeat('b',64)],[$key,$key],['bad'],[1=>$key],[null]] as $bad)
    rejectGap(fn()=>Cases::uniqueUnlinkedRegistration($bad));
$baseline=[42=>['idpag'=>73,'before_cents'=>10000]];
$rows=[42=>['enrollment_id'=>42,'idpag'=>73,'payment_cents'=>10000]];
Owner::assertGapBaseline($baseline,$rows);
foreach ([[],[43=>$rows[42]],$rows+[43=>$rows[42]],
    [42=>array_replace($rows[42],['idpag'=>74])],
    [42=>array_replace($rows[42],['payment_cents'=>6500])],
    [42=>array_replace($rows[42],['payment_cents'=>10001])]] as $bad)
    rejectGap(fn()=>Owner::assertGapBaseline($baseline,$bad));

// Exercise the actual owning wrapper with synthetic metadata, not a MySQL,
// WEB or real cross-channel fence. The callback never executes a registration.
final class GapStatement extends PDOStatement {
    public function __construct(private mixed $result) {}
    public function execute(?array $params=null):bool {return true;}
    public function fetchColumn(int $column=0):mixed {return $this->result;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->result;}
    public function errorCode():?string {return '00000';}
}
final class GapPdo extends PDO {
    public bool $active=false,$commitOk=true;
    public int $commits=0,$rollbacks=0;
    public ?Closure $afterCommit=null;
    public string $payment='100.00';
    public function __construct(public string $schema,public string $connection){}
    public function getAttribute(int $attr):mixed {
        return match($attr){PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_PERSISTENT=>false,
            PDO::ATTR_DRIVER_NAME=>'mysql',default=>throw new LogicException('Unexpected metadata')};
    }
    public function inTransaction():bool {return $this->active;}
    public function beginTransaction():bool {$this->active=true;return true;}
    public function rollBack():bool {++$this->rollbacks;$this->active=false;return true;}
    public function commit():bool {
        if (!$this->commitOk) return false;
        ++$this->commits;$this->active=false;
        if($this->afterCommit!==null)($this->afterCommit)();
        return true;
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return new GapStatement(match(true) {
            $sql==='SELECT DATABASE()'=>$this->schema,
            $sql==='SELECT CONNECTION_ID()'=>$this->connection,
            $this->schema==='web_dev' && str_starts_with($sql,'SELECT ID,IDPAG,TIPUS_INSC')=>[
                ['ID'=>42,'IDPAG'=>73,'TIPUS_INSC'=>'I','PAGAMENT'=>$this->payment,'A_PAGAR'=>'100.00','INSC CURS'=>'X']],
            $this->schema==='web_dev' && str_starts_with($sql,'SELECT ID FROM inscripcions WHERE IDPAG')=>[42],
            default=>throw new LogicException('Unexpected SQL in synthetic scope'),
        });
    }
}
final class GapFence implements PendingRefundRetentionEvidenceProvider {
    public int $acquireCount=0,$releaseCount=0,$openCount=0;
    public bool $grant=true,$live=true;
    public ?Closure $onAcquire=null,$onReceipt=null;
    public array $retentionProof=[];
    public bool $receiptApproved=true;
    public int $receiptChecks=0;
    public function __construct(public GapPdo $web){}
    public function openWeb(bool $writer):PDO {
        checkGap(!$writer);++$this->openCount;return $this->web;
    }
    public function acquire(PDO $sif,PDO $web,array $scope):bool {
        checkGap($sif->inTransaction()&&$web->inTransaction());
        ++$this->acquireCount;
        if($this->onAcquire!==null)($this->onAcquire)();
        return $this->grant;
    }
    public function held(PDO $sif,PDO $web,array $scope):bool{return $this->live;}
    public function retentionProtection(PDO $sif,PDO $web,array $source,array $scope):array {
        checkGap($sif->inTransaction()&&$web->inTransaction());
        return $this->retentionProof;
    }
    public function retentionReceiptApproval(PDO $sif,PDO $web,array $receiptScope):bool {
        checkGap($sif->inTransaction()&&$web->inTransaction());++$this->receiptChecks;
        if ($this->onReceipt!==null) ($this->onReceipt)();
        return $this->receiptApproved;
    }
    public function release(PDO $sif,PDO $web):bool {
        checkGap(!$sif->inTransaction()&&!$web->inTransaction());
        ++$this->releaseCount;return true;
    }
}
$identity=['actor_id'=>'current','roles'=>['FAC044_READ','FAC044_WRITE','SECRETARIA']];
$config=['refund_registration'=>['enabled'=>true,'transitional_only'=>true,'write_roles'=>['SECRETARIA']]];
foreach (['SIF_ENV=development','SIF_PENDING_REFUNDS_DEV=1','SIF_PENDING_REFUNDS_WRITE_DEV=1',
    'SIF_PENDING_REFUNDS_RECONCILE_DEV=1','SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV=1'] as $env) putenv($env);
$s=new GapPdo('sif_dev','17');$w=new GapPdo('web_dev','28');$f=new GapFence($w);
$ref=new ReflectionClass(Owner::class);$owner=$ref->newInstanceWithoutConstructor();
$ref->getConstructor()->invoke($owner,$f,[]);
$settle=new ReflectionMethod(Owner::class,'settleExisting');
$invoke=fn(Closure $work)=>$settle->invoke($owner,$s,$config,$identity,$id,$work);
putenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV=0');
rejectGap(fn()=>$invoke(fn()=>throw new Exception('Disabled work invoked')));
checkGap($f->openCount===0);
putenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV=1');
$noGap=fn()=>null;
checkGap($invoke($noGap)===null && $s->commits===0 && $s->rollbacks===1 && $w->rollbacks===1 && $f->acquireCount===0);
$apply=static function(Cases $queue,array $actor,Closure $before)use($baseline,$key):array {
    checkGap($actor===['actor_id'=>'current','roles'=>['SECRETARIA']]);
    if (!$before($baseline)) throw new DomainException('No channel lease');
    return ['projection_operation'=>$key];
};
$f->grant=false;
rejectGap(fn()=>$invoke($apply));
checkGap($s->commits===0 && $f->acquireCount===1 && $f->releaseCount===1);
$f->grant=true;$f->onAcquire=static function()use($w):void{$w->payment='65.00';};
rejectGap(fn()=>$invoke($apply));
checkGap($s->commits===0 && $f->acquireCount===2 && $f->releaseCount===2);
$w->payment='100.00';$f->onAcquire=null;
$lose=static function(Cases $queue,array $actor,Closure $before)use($baseline,$key,$f):array {
    checkGap($before($baseline));$f->live=false;return ['projection_operation'=>$key];
};
rejectGap(fn()=>$invoke($lose));checkGap($s->commits===0 && $f->releaseCount===3);
$f->live=true;$s->commitOk=false;
rejectGap(fn()=>$invoke($apply));checkGap($s->commits===0 && $f->releaseCount===4);
$s->commitOk=true;$s->afterCommit=static function()use($f):void{$f->live=false;};
rejectGap(fn()=>$invoke($apply));
checkGap($s->commits===1 && $f->releaseCount===5 && !$s->active && !$w->active);
echo "PASS FAC044 gap recovery commands, original baseline, rollback and lost-ACK boundary (synthetic)\n";

// Check the actual pre-COMMIT retention revalidation with two exact receipt
// scopes. This is a PDO/provider double: no real money, approval or MySQL.
$f->live=true;$s->afterCommit=null;$w->payment='65.00';$s->active=$w->active=true;
$source=['enrollment_id'=>42,'idpag'=>73,'state'=>'X','payment_cents'=>6500,'price_cents'=>10000];
$lotA='22222222-2222-4222-8222-222222222222';$lotB='33333333-3333-4333-8333-333333333333';
$before=[$lotA=>4000,$lotB=>2500];
$decision=Cases::retentionScope($id,3,'current','retain','Acord acreditat: RET-1 · Justificació: acord',42,
    $before,[$lotA=>0,$lotB=>0]);
$proof=['basis'=>'VERIFIED_RETENTION_DECISION','approved'=>true,'evidence_ref'=>'RET-1',
    'retention_scope_hash'=>$decision['scope_hash'],'protected_cents'=>6500];
$f->retentionProof=$proof;
$receipts=[];
foreach ($before as $lot=>$n) $receipts[$lot]=['lot_uuid'=>$lot,'current_enrollment_id'=>42,'current_idpag'=>73,'remaining_cents'=>$n];
$recheck=new ReflectionMethod(Owner::class,'assertRetentionStillProtected');
$held=static function()use($f):void {if (!$f->live) throw new RuntimeException('Lease lost');};
$verify=fn(array $candidate)=>$recheck->invoke($owner,$s,$w,$source,$decision,$proof,$candidate,$held);
$verify($receipts);checkGap($f->receiptChecks===2 && $s->commits===1);
foreach ([[],[$lotA=>$receipts[$lotA]],$receipts+['other'=>$receipts[$lotA]],
    array_replace($receipts,[$lotB=>array_replace($receipts[$lotB],['remaining_cents'=>2499])]),
    array_replace($receipts,[$lotB=>array_replace($receipts[$lotB],['current_idpag'=>74])])] as $bad)
    rejectGap(fn()=>$verify($bad));
$f->receiptApproved=false;rejectGap(fn()=>$verify($receipts));$f->receiptApproved=true;
$f->retentionProof=array_replace($proof,['protected_cents'=>6499]);
rejectGap(fn()=>$verify($receipts));$f->retentionProof=$proof;
$w->payment='64.99';rejectGap(fn()=>$verify($receipts));$w->payment='65.00';
$f->onReceipt=static function()use($f):void {$f->live=false;};
rejectGap(fn()=>$verify($receipts));$f->onReceipt=null;$f->live=true;
$f->onReceipt=static function()use($s):void {$s->active=false;};
rejectGap(fn()=>$verify($receipts));$f->onReceipt=null;
checkGap($s->commits===1);$w->rollBack();
echo "PASS FAC044 protected remainder pre-COMMIT receipt revocation, exact lot coverage, baseline and lost lease (synthetic)\n";
