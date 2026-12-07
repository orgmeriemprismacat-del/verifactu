<?php

declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountPendingEnrollmentGuard;

if (PHP_SAPI !== 'cli') {http_response_code(404);exit(1);}
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Domain/DecimalAmount.php';
require __DIR__.'/../src/Service/SensitiveDiscountPendingEnrollmentGuard.php';

final class Uc020bPendingWebPdo extends PDO
{
    public bool $active = false;
    public bool $failBegin = false;
    public bool $failCommit = false;
    public bool $failRollback = false;
    public bool $sawForShare = false;
    public int $commits = 0;
    public int $rollbacks = 0;
    public string $schema = 'web_dev';
    public string $engine = 'InnoDB';
    public bool $missing = false;
    public bool $duplicate = false;
    public bool $failPrepare = false;
    public bool $throwFetch = false;
    public bool $throwFetchAll = false;
    public array $enrollment = [
        'ID'=>712,'TIPUS_DESC'=>5,'VALID_DESC'=>0,'IDPAG'=>0,'PAGAMENT'=>'0.00',
        'A_PAGAR'=>'80.00','CURS'=>'COURSE_A','MES'=>'OCT2026',
    ];
    public int $statements = 0;
    public function __construct() {}
    public function inTransaction(): bool {return $this->active;}
    public function beginTransaction():bool {
        if($this->active)throw new RuntimeException('Fake nested WEB TX');
        if($this->failBegin)return false;
        $this->active=true;return true;
    }
    public function commit():bool {if($this->failCommit)return false; ++$this->commits;$this->active=false;return true;}
    public function rollBack():bool {if($this->failRollback)return false; ++$this->rollbacks;$this->active=false;return true;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        ++$this->statements;
        if($this->failPrepare) return false;
        return new Uc020bPendingWebStmt($this,$sql);
    }
}
final class Uc020bPendingWebStmt extends PDOStatement
{
    private array $rows=[];
    public function __construct(private Uc020bPendingWebPdo $db,private string $sql) {}
    public function hasLock():bool{return str_contains($this->sql,'FOR SHARE');}
    public function execute(?array $args=null):bool {
        if(str_contains($this->sql,'SELECT DATABASE() AS')) {
            $this->rows=[['schema_name'=>$this->db->schema]];
        }elseif(str_contains($this->sql,'information_schema.TABLES')){
            $this->rows=[['TABLE_NAME'=>'inscripcions','ENGINE'=>$this->db->engine]];
        }elseif(str_contains($this->sql,'FROM inscripcions WHERE ID=')) {
            $this->db->sawForShare = str_contains($this->sql,'FOR SHARE');
            if($this->db->sawForShare && !$this->db->inTransaction())throw new LogicException('FOR SHARE without transaction');
            if(($args[0]??null)!==712 || $this->db->missing){$this->rows=[];}
            else{
                $this->rows=[$this->db->enrollment];
                if($this->db->duplicate)$this->rows[]=$this->db->enrollment;
            }
        }else throw new LogicException('Unexpected UC020b read-only WEB query: '.$this->sql);
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed {
        if ($this->db->throwFetch) throw new PDOException('UC020B_PENDING_FETCH_FAILED');
        return $this->rows[0]??false;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
        if ($this->db->throwFetchAll) throw new PDOException('UC020B_PENDING_FETCH_ALL_FAILED');
        return $this->rows;
    }
}
function operation(): array {
    return [
        'UUID_OPERATION'=>'11111111-1111-4111-8111-111111111111',
        'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'712','CURRENCY'=>'EUR',
        'PRODUCT_CODE'=>'COURSE_A','PRODUCT_EDITION'=>'OCT2026',
        'GROSS_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
        'UUID_INTENT'=>null,'UUID_PAYMENT'=>null,'UUID_FACTURA'=>null,
    ];
}
$pass=0;$fail=0;
function check(bool $v,string $label):void {
    global $pass,$fail;
    if($v){++$pass;echo '[PASS] '.$label.PHP_EOL;}
    else{++$fail;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}
}
function rejects(int $code,callable $call,string $label):void {
    try{$call();check(false,$label);}
    catch(SifException $e){check($e->getCode()===$code,$label);}
    catch(Throwable $e){check(false,$label.' unexpected '.$e::class);}
}
function probe(Uc020bPendingWebPdo $db,?array $operation=null,string $type='5'):void {
    (new SensitiveDiscountPendingEnrollmentGuard($db))->assertPending($operation??operation(),$type);
}
$db=new Uc020bPendingWebPdo();probe($db);
check($db->statements===3&&!$db->inTransaction(),'valid WEB-DEV pending enrollment read-only');
$db=new Uc020bPendingWebPdo();$db->schema='gestio';rejects(503,fn()=>probe($db),'production WEB schema cannot be used in DEV intake');
$db=new Uc020bPendingWebPdo();$db->schema='sif_dev';rejects(503,fn()=>probe($db),'SIF schema cannot masquerade as WEB');
$db=new Uc020bPendingWebPdo();$db->engine='MyISAM';rejects(503,fn()=>probe($db),'non-transactional enrollment denied');
$db=new Uc020bPendingWebPdo();$db->missing=true;rejects(409,fn()=>probe($db),'missing enrollment denied');
$db=new Uc020bPendingWebPdo();$db->duplicate=true;rejects(409,fn()=>probe($db),'ambiguous enrollment denied');
$db=new Uc020bPendingWebPdo();$db->failPrepare=true;rejects(503,fn()=>probe($db),'WEB read unavailable fails closed');
$db=new Uc020bPendingWebPdo();$db->throwFetch=true;
rejects(503,fn()=>probe($db),'pending WEB single fetch PDO exception cannot be absence');
$db=new Uc020bPendingWebPdo();$db->throwFetchAll=true;
rejects(503,fn()=>probe($db),'pending WEB set fetch PDO exception cannot be absence');
$db=new Uc020bPendingWebPdo();$db->active=true;rejects(409,fn()=>probe($db),'cannot borrow WEB transaction');
$db=new Uc020bPendingWebPdo();$db->enrollment['TIPUS_DESC']=6;rejects(409,fn()=>probe($db),'document type mismatch denied');
$db=new Uc020bPendingWebPdo();$db->enrollment['VALID_DESC']=1;rejects(409,fn()=>probe($db),'previously approved enrollment not re-registered');
$db=new Uc020bPendingWebPdo();$db->enrollment['VALID_DESC']=2;rejects(409,fn()=>probe($db),'previously rejected enrollment not re-registered');
$db=new Uc020bPendingWebPdo();$db->enrollment['A_PAGAR']='79.99';rejects(409,fn()=>probe($db),'WEB amount differs from SIF');
$db=new Uc020bPendingWebPdo();$db->enrollment['A_PAGAR']='80.001';rejects(409,fn()=>probe($db),'subcent amount refused');
$db=new Uc020bPendingWebPdo();$db->enrollment['CURS']='COURSE_B';rejects(409,fn()=>probe($db),'course identity mismatch');
$db=new Uc020bPendingWebPdo();$db->enrollment['MES']='NOV2026';rejects(409,fn()=>probe($db),'edition identity mismatch');
$db=new Uc020bPendingWebPdo();$op=operation();$op['SOURCE_ID']='999';rejects(409,fn()=>probe($db,$op),'no WEB enrollment with SIF source ID');
$db=new Uc020bPendingWebPdo();$op=operation();$op['SOURCE_ID']=true;rejects(409,fn()=>probe($db,$op),'boolean SIF ID invalid');
$db=new Uc020bPendingWebPdo();$op=operation();$op['SOURCE_TYPE']='PAGAMENT';rejects(409,fn()=>probe($db,$op),'non enrollment op denied');
$db=new Uc020bPendingWebPdo();$op=operation();$op['CURRENCY']='USD';rejects(409,fn()=>probe($db,$op),'wrong currency denied');
$db=new Uc020bPendingWebPdo();$op=operation();$op['UUID_PAYMENT']='paid';rejects(409,fn()=>probe($db,$op),'existing SIF payment denied');
$db=new Uc020bPendingWebPdo();$op=operation();$op['UUID_INTENT']='pending';rejects(409,fn()=>probe($db,$op),'existing SIF intent denied');
$db=new Uc020bPendingWebPdo();$op=operation();$op['NET_AMOUNT']='81.00';rejects(409,fn()=>probe($db,$op),'SIF snapshot arithmetic incoherent');
$db=new Uc020bPendingWebPdo();$op=operation();$op['NET_AMOUNT']='80.001';rejects(409,fn()=>probe($db,$op),'SIF exact amount precision denied');
$db=new Uc020bPendingWebPdo();rejects(409,fn()=>probe($db,null,'4'),'USOC enrollment type cannot use sensitive guard');
$db=new Uc020bPendingWebPdo();$op=operation();$op['PRODUCT_EDITION']='';rejects(409,fn()=>probe($db,$op),'missing authoritative product edition denied');
$db=new Uc020bPendingWebPdo();$g=new SensitiveDiscountPendingEnrollmentGuard($db);
$g->assertPendingHoldingLock(operation(),'5');
check($g->holdingLock()&&$db->sawForShare&&$db->commits===0,'successful lock kept after validation for SIF write');
$g->releaseHeld(true);
check(!$g->holdingLock()&&$db->commits===1,'WEB shared lock released only after SIF commit');
$db=new Uc020bPendingWebPdo();$g=new SensitiveDiscountPendingEnrollmentGuard($db);
$g->assertPendingHoldingLock(operation(),'5');$g->releaseHeld(false);
check($db->rollbacks===1&&!$db->inTransaction(),'SIF error releases WEB shared lock with rollback');
$db=new Uc020bPendingWebPdo();$db->failBegin=true;
rejects(503,fn()=>(new SensitiveDiscountPendingEnrollmentGuard($db))->assertPendingHoldingLock(operation(),'5'),'unavailable WEB BEGIN fails closed');
check($db->statements===0,'failed BEGIN never reads WEB row');
$db=new Uc020bPendingWebPdo();$db->enrollment['VALID_DESC']=1;$g=new SensitiveDiscountPendingEnrollmentGuard($db);
rejects(409,fn()=>$g->assertPendingHoldingLock(operation(),'5'),'nonpending WEB row cannot be locked as pending');
check(!$db->inTransaction()&&$db->rollbacks===1,'invalid WEB state releases lock on exception');
$db=new Uc020bPendingWebPdo();$g=new SensitiveDiscountPendingEnrollmentGuard($db);
$g->assertPendingHoldingLock(operation(),'5');
rejects(409,fn()=>$g->assertPendingHoldingLock(operation(),'5'),'second WEB shared lock on same connection denied');
$g->releaseHeld(false);
$db=new Uc020bPendingWebPdo();$g=new SensitiveDiscountPendingEnrollmentGuard($db);
$g->assertPendingHoldingLock(operation(),'5');$db->failCommit=true;
rejects(409,fn()=>$g->releaseHeld(true),'WEB lock COMMIT false cannot silently release');
check(!$db->inTransaction()&&$db->rollbacks===1,'uncertain WEB lock commit triggers rollback attempt');
$db=new Uc020bPendingWebPdo();$g=new SensitiveDiscountPendingEnrollmentGuard($db);
$g->assertPendingHoldingLock(operation(),'5');$db->active=false;
rejects(409,fn()=>$g->releaseHeld(true),'lost WEB lock detected before reporting admission success');


foreach(['1.00','-1.00',null] as $paid){
    $db=new Uc020bPendingWebPdo();$db->enrollment['PAGAMENT']=$paid;
    rejects(409,fn()=>probe($db),'paid or unknown WEB enrollment cannot open documentary intake');
}
$db=new Uc020bPendingWebPdo();$db->enrollment['IDPAG']=901;probe($db);
check(!$db->inTransaction(),'reserved payer with zero payment is not itself a charge');

echo 'UC020b pending WEB intake: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail?1:0);
