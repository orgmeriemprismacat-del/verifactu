<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    /** Trusted PHP fixture; the application class itself is not imitated. */
    final class SensitiveDiscountProjectionPreflight {
        public int $reads=0;
        public array $proposal;
        public function inspect(\PDO $sif,\PDO $web,string $actor,string $uuid):array {
            ++$this->reads;
            return $this->proposal;
        }
    }
}

namespace {
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountAuthorizedProjectionAdapter;
use Prisma\Sif\Service\SensitiveDiscountProjectionApplication;
use Prisma\Sif\Service\SensitiveDiscountProjectionCaseAuthority;
use Prisma\Sif\Service\SensitiveDiscountProjectionCoordinator;
use Prisma\Sif\Service\SensitiveDiscountProjectionPreflight;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Domain/DecimalAmount.php';
require __DIR__.'/../src/Service/DiscountEvidenceCaseAccess.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionCaseAuthority.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionCoordinator.php';
require __DIR__.'/../src/Service/SensitiveDiscountAuthorizedProjectionAdapter.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionApplication.php';

const VALIDATION='22222222-2222-4222-8222-222222222222';
const OPERATION='11111111-1111-4111-8111-111111111111';
const REQUEST='uc020b:projection:replay:01';

final class BoundaryPdo extends \PDO {
    public bool $active=false;
    public bool $allowGrant=true;
    public bool $failExecute=false;
    public bool $failLockedGrant=false;
    public array $work=[];
    public array $owner=[
        'UUID_VALIDATION'=>VALIDATION,'UUID_OPERATION'=>OPERATION,
        'SUBJECT_PARTY_KEY'=>'INSCRIPCIO:712',
        'DISCOUNT_TYPE'=>'5','STATUS'=>'APPROVED',
        'RULE_SNAPSHOT_JSON'=>'{"kind":"SENSITIVE_DOCUMENTARY_PENDING","discount_type":"5","price_applied":"NO"}',
        'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'712',
    ];
    public array $queries=[];
    public function __construct() {}
    public function inTransaction():bool {return $this->active;}
    public function prepare(string $sql,array $options=[]):\PDOStatement|false {
        $this->queries[]=$sql;return new BoundaryStatement($this,$sql);
    }
}
final class BoundaryStatement extends \PDOStatement {
    public array $rows=[];
    public function __construct(private BoundaryPdo $db,private string $sql){}
    public function execute(?array $params=null):bool {
        if ($this->db->failExecute) return false;
        if(str_contains($this->sql,'FROM discount_validation v')){
            $this->rows=($params[0]??null)===VALIDATION?[$this->db->owner]:[];
        }elseif(str_contains($this->sql,'FROM discount_evidence_work')){
            $this->rows=$this->db->work;
        }elseif(str_contains($this->sql,'FROM discount_evidence_access_grant g')){
            $this->rows=$this->db->allowGrant
                && ($params[0]??null)==='secretary'
                && ($params[1]??null)===VALIDATION ? [['UUID_VALIDATION'=>VALIDATION]]:[];
        }elseif(str_contains($this->sql,'FROM discount_evidence_access_grant ')){
            $this->rows=($this->db->allowGrant && !$this->db->failLockedGrant)
                ? [['UUID_VALIDATION'=>VALIDATION]]:[];
        }else{
            throw new \LogicException('Unexpected SELECT: '.$this->sql);
        }
        return true;
    }
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array {
        return $this->rows;
    }
    public function fetchColumn(int $column=0):mixed {
        return $this->rows[0]['UUID_VALIDATION']??false;
    }
}

$pass=0;$fail=0;
function check(bool $yes,string $label):void {
    global $pass,$fail;
    if($yes){++$pass;echo '[PASS] '.$label.PHP_EOL;}
    else{++$fail;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}
}
function blocks(int $code,callable $run,string $label):void {
    try{$run();check(false,$label);}
    catch(SifException $e){check($e->getCode()===$code,$label);}
    catch(\Throwable $e){check(false,$label.' '.get_class($e));}
}
$codes=[
    'inspect'=>'UC020B_INSPECT','prepare'=>'UC020B_PREPARE',
    'acknowledge'=>'UC020B_CONFIRM','complete'=>'UC020B_COMPLETE',
    'reconcile'=>'UC020B_RECOVER','reconcile-notification'=>'UC020B_NOTICE'
];
$roles=array_fill_keys(array_keys($codes),['SECRETARIA']);
$authority=new SensitiveDiscountProjectionCaseAuthority($roles,$codes);
$sif=new BoundaryPdo();$web=new BoundaryPdo();
$actor=['actor_id'=>'secretary','roles'=>['SECRETARIA'],
    'request_id'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'source_channel'=>'INTERNAL_API'];
$proposal=[
    'uuid_validation'=>VALIDATION,'uuid_operation'=>OPERATION,'id_insc'=>712,
    'decision'=>'APPROVED','expected_valid_desc'=>1,'new_discount_type'=>5,
    'proposed_net'=>'80.00','quote_revision'=>'rev1','proposal_fingerprint'=>str_repeat('b',64),
    'needs_reconfirmation'=>true,'price_applied'=>false,'payment_enabled'=>false
];
$preflight=new SensitiveDiscountProjectionPreflight();
$preflight->proposal=$proposal;
$events=[];
$coordinator=new SensitiveDiscountProjectionCoordinator(
    static function($db,$a,$rid,$quote)use(&$events):array{
        $events[]='prepare';
        return ['request_id'=>$rid,'status'=>'WAITING_RECONFIRMATION',
            'requires_reconfirmation'=>true,'idempotency_reused'=>false,
            'web_applied'=>false,'payment_enabled'=>false];
    },
    static function($db,$a,$rid,$quote,$proof,$now)use(&$events):array{
        $events[]='acknowledge';
        return ['request_id'=>$rid,'status'=>'READY_FOR_WEB','idempotency_reused'=>false,
            'web_applied'=>false,'payment_enabled'=>false];
    },
    static function($db,$web,$a,$rid,$quote)use(&$events):array{
        $events[]='web';
        return ['request_id'=>$rid,'status'=>'WEB_APPLIED_AWAITING_SIF','idempotency_reused'=>false,
            'web_applied'=>true,'payment_enabled'=>false,'receipt'=>['committed'=>true]];
    },
    static function($db,$web,$a,$rid)use(&$events):array{
        $events[]='finalize';
        return ['request_id'=>$rid,'uuid_validation'=>VALIDATION,'status'=>'DONE',
            'idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false];
    },
    static function($db,$web,$a,$rid)use(&$events):array{
        $events[]='notice';
        return ['request_id'=>$rid,'uuid_validation'=>VALIDATION,'uuid_notification'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'status'=>'PENDING','idempotency_reused'=>false,
            'delivery_performed'=>false,'payment_enabled'=>false];
    }
);
$adapter=new SensitiveDiscountAuthorizedProjectionAdapter($coordinator,static fn()=>true);
$app=new SensitiveDiscountProjectionApplication($authority,$preflight,$adapter);
$body=['action'=>'inspect','uuid_validation'=>VALIDATION,'request_id'=>REQUEST];

$r=$app->handle($sif,$web,$actor,$body);
check($r['status']==='QUOTE_PREVIEW'
    && $r['proposed_net']==='80.00'&&$r['payment_enabled']===false,'approved server quote preview is nonbillable');
check(!isset($r['proposal_fingerprint'])&&!isset($r['rule_snapshot'])&&!isset($r['reviewer']),
    'public preview exposes no reviewer or internal binding hash');
check($preflight->reads===1&&$events===[],'inspection does not invoke writers');
$invalid=$body;$invalid['proposed_net']='0.01';
blocks(422,fn()=>$app->handle($sif,$web,$actor,$invalid),'HTTP cannot override trusted price');
$invalid=$body;$invalid['roles']=['ADMIN'];
blocks(422,fn()=>$app->handle($sif,$web,$actor,$invalid),'HTTP cannot submit roles');
$invalid=$actor;$invalid['source_channel']='BROWSER';
blocks(401,fn()=>$app->handle($sif,$web,$invalid,$body),'unsigned browser actor not accepted');
$invalid=$actor;$invalid['roles']=['FACTURACIO'];
blocks(403,fn()=>$app->handle($sif,$web,$invalid,$body),'different signed role is not automatic case permission');
$sif->allowGrant=false;
blocks(403,fn()=>$app->handle($sif,$web,$actor,$body),'revoked grant denied');
$sif->allowGrant=true;
$sif->owner['SOURCE_TYPE']='UC116_DOC';
blocks(403,fn()=>$app->handle($sif,$web,$actor,$body),'UC116_DOC operation cannot masquerade as pending UC020b');
$sif->owner['SOURCE_TYPE']='INSCRIPCIO';
$sif->owner['STATUS']='PENDING';
blocks(403,fn()=>$app->handle($sif,$web,$actor,$body),'unreviewed case cannot be projected');
$sif->owner['STATUS']='APPROVED';
$sif->work=[['UUID_VALIDATION'=>'44444444-4444-4444-8444-444444444444',
    'WORK_KIND'=>'PRICE_PROJECTION','STATUS'=>'WAITING_RECONFIRMATION']];
blocks(403,fn()=>$app->handle($sif,$web,$actor,$body),'foreign business request binding denied');
$sif->work=[];
$events=[];
$result=$app->handle($sif,$web,$actor,['action'=>'prepare']+array_diff_key($body,['action'=>true]));
check($result['status']==='WAITING_RECONFIRMATION'&&$events===['prepare'],'prepare uses real coordinator and server proposal');
$sif->work=[['UUID_VALIDATION'=>VALIDATION,'WORK_KIND'=>'PRICE_PROJECTION','STATUS'=>'WAITING_RECONFIRMATION']];
$events=[];
$confirm=['action'=>'acknowledge','uuid_validation'=>VALIDATION,
    'request_id'=>REQUEST,'proof'=>str_repeat('x',32)];
$result=$app->handle($sif,$web,$actor,$confirm);
check($result['status']==='READY_FOR_WEB'&&$events===['acknowledge'],'server-time consent acknowledges existing journal');
$invalid=$confirm;$invalid['proof']='short';
blocks(422,fn()=>$app->handle($sif,$web,$actor,$invalid),'too short opaque reconfirmation denied');
foreach (["\0", "\r", "\n"] as $byte) {
    $invalid=$confirm;
    $invalid['proof']=str_repeat('x',32).$byte;
    blocks(422,fn()=>$app->handle($sif,$web,$actor,$invalid),
        'server rejects control byte in consent '.ord($byte));
}
$events=[];
$result=$app->handle($sif,$web,$actor,['action'=>'complete','uuid_validation'=>VALIDATION,'request_id'=>REQUEST]);
check($result['status']==='DONE'&&$events===['web','finalize','notice'],'completion orders WEB then SIF then neutral outbox');
check($result['payment_enabled']===false&&$result['notification_delivery_performed']===false,
    'completion is neither payment nor SMTP');
$events=[];$reads=$preflight->reads;
$result=$app->handle($sif,$web,$actor,['action'=>'reconcile','uuid_validation'=>VALIDATION,'request_id'=>REQUEST]);
check($result['status']==='DONE'&&$events===['finalize','notice'],'recovery never repeats WEB CAS');
check($preflight->reads===$reads,'recovery does not rerun PENDING quote preflight');
$events=[];
$result=$app->handle($sif,$web,$actor,['action'=>'reconcile-notification','uuid_validation'=>VALIDATION,'request_id'=>REQUEST]);
check($result['notification_recorded']===true&&$events===['notice'],'post-DONE notification retry is isolated');
$events=[];$sif->active=true;
$sif->failLockedGrant=true;
blocks(403,fn()=>$authority->assertAllowed($sif,'secretary',['SECRETARIA'],VALIDATION,REQUEST,'complete'),
    'grant changed during SIF transaction refused');
$sif->failLockedGrant=false;
$authority->assertAllowed($sif,'secretary',['SECRETARIA'],VALIDATION,REQUEST,'complete');
check(true,'SIF writer transaction holds explicit grant reader lock');
$sif->active=false;
$sif->failExecute=true;
blocks(503,fn()=>$app->handle($sif,$web,$actor,$body),'PDO execute false fails closed');
$sif->failExecute=false;
try{
    new SensitiveDiscountProjectionCaseAuthority(['prepare'=>['SECRETARIA']],['prepare'=>'DECIDE_DISCOUNT']);
    check(false,'UC116 grant code inheritance rejected');
}catch(SifException $e){check($e->getCode()===503,'UC116 evidence grant cannot authorize projection');}
echo "UC020b projection entry boundary: {$pass} PASS / {$fail} FAIL".PHP_EOL;
exit($fail?1:0);
}
