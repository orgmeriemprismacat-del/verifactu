<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalEnrollmentFundTransferGuard as Guard;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Event;
use Prisma\Sif\Service\TransitionalCourseChangeFunds as Funds;
use Prisma\Sif\Service\EnrollmentFundTransferPayloadBuilder as Builder;

require dirname(__DIR__).'/src/autoload.php';

$event='11111111-1111-4111-8111-111111111111';
$op='22222222-2222-4222-8222-222222222222';
$one='33333333-3333-4333-8333-333333333333';
$two='44444444-4444-4444-8444-444444444444';
$root='55555555-5555-4555-8555-555555555555';
$root2='66666666-6666-4666-8666-666666666666';
$a=['event'=>$event,'actor'=>'secretaria','actor_role'=>'SECRETARIA','origin'=>11,'destination'=>12,
    'origin_kind'=>'COURSE_CHANGE','approved'=>true,'fiscal_resolved'=>true,'requires_invoice_scope'=>false,
    'fiscal_action'=>'NONE','fiscal_evidence_ref'=>'independent-test-evidence',
    'source_edition'=>[2026,'12','A'],'target_edition'=>[2027,'01','B'],
    'amounts'=>['price'=>5000,'fee'=>0,'paid'=>5000,'due'=>0,'refund'=>0,'treatment'=>''],
    'parts'=>[$one=>3000,$two=>2000],'roots'=>[$one=>$root,$two=>$root2],
    'baseline'=>[11=>['idpag'=>101,'before_cents'=>5000],12=>['idpag'=>102,'before_cents'=>0]],
    'operation_key'=>'synthetic-uc071-operation','uuid_operation'=>$op];
$plan=Funds::approvedPartition($a,$event,'secretaria',11,12);
$payload=(new Builder())->build($plan['input']);
$makeRow=static function(array $approval):array {
    $digest=Event::digest($approval);
    return ['UUID_EVENT'=>$approval['event'],'ACTOR_ID'=>$approval['actor'],'ACTOR_ROLE'=>$approval['actor_role'],
        'STATUS'=>'ECONOMIC_PENDING','ECONOMIC_ACTION'=>'TRANSITIONAL_FUNDS','FISCAL_ACTION'=>'NONE',
        'SOURCE_ENROLLMENT_ID'=>11,'TARGET_ENROLLMENT_ID'=>12,'SOURCE_COURSE'=>'A','TARGET_COURSE'=>'B',
        'IDEMPOTENCY_KEY'=>$approval['operation_key'],'PREVIEW_FINGERPRINT'=>$digest,
        'DECISION_JSON'=>json_encode(['mode'=>'TRANSITIONAL_2007','approval_sha256'=>$digest,
            'target_enrollment_id'=>12,'uuid_operation'=>$approval['uuid_operation'],'fiscal_action'=>'NONE'],JSON_THROW_ON_ERROR)];
};
$makeContext=static fn(array $approval):array=>['uuid_event'=>$approval['event'],'uuid_operation'=>$approval['uuid_operation'],
    'authorization_ref'=>'uc071:'.Event::digest($approval),'source_enrollment_id'=>11,'destination_enrollment_id'=>12,
    'source_idpag'=>$approval['baseline'][11]['idpag'],'destination_idpag'=>$approval['baseline'][12]['idpag'],
    'original_approval'=>$approval];
$row=$makeRow($a);$context=$makeContext($a);
$movement=['IDEMPOTENCY_KEY'=>$a['operation_key'],'UUID_OPERATION'=>$op,'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER',
    'ID_INSC_ORIGEN'=>'11','ID_INSC_DESTI'=>'12','UUID_MOVEMENT'=>$one];
$n=0;
$check=static function(bool $ok)use(&$n):void{if(!$ok)throw new RuntimeException('Unexpected replay result');++$n;};
$reject=static function(callable $fn)use($check):void{
    try{$fn();}catch(DomainException){$check(true);return;}throw new RuntimeException('Unsafe replay accepted');
};
$check(Guard::assertReplayApproval($row,$movement,$payload,$a['parts'],$a['roots'],$context)===$a);
$check(Guard::assertReplayApproval(null,$movement,$payload,$a['parts'],$a['roots'],null)===null);
$check(Guard::assertReplayApproval(['ECONOMIC_ACTION'=>'OTHER'],$movement,$payload,$a['parts'],$a['roots'],null)===null);
$single=$a;$single['roots'][$two]=$root;
$check(Guard::assertReplayApproval($makeRow($single),$movement,$payload,$single['parts'],null,$makeContext($single))===$single);
$reject(fn()=>Guard::assertReplayApproval($row,$movement,$payload,$a['parts'],null,$context)); // mixed roots
$reject(fn()=>Guard::assertReplayApproval($row,$movement,$payload,$a['parts'],$a['roots'],null));
$reject(fn()=>Guard::assertReplayApproval(null,$movement,$payload,$a['parts'],$a['roots'],$context));
$bad=$context;unset($bad['original_approval']);
$reject(fn()=>Guard::assertReplayApproval($row,$movement,$payload,$a['parts'],$a['roots'],$bad));
foreach(['uuid_event'=>$root,'uuid_operation'=>$root,'authorization_ref'=>'uc071:'.str_repeat('0',64),
    'source_enrollment_id'=>13,'destination_enrollment_id'=>13,'source_idpag'=>999,'destination_idpag'=>999,
    'academic_handoff'=>'true','academic_ack'=>true] as $field=>$value){
    $bad=array_replace($context,[$field=>$value]);
    $reject(fn()=>Guard::assertReplayApproval($row,$movement,$payload,$a['parts'],$a['roots'],$bad));
}
$changed=$a;$changed['baseline'][11]['idpag']=999; // even a self-consistent forged digest must fail
$reject(fn()=>Guard::assertReplayApproval($row,$movement,$payload,$a['parts'],$a['roots'],$makeContext($changed)));
$changed=$a;$changed['actor']='other';
$reject(fn()=>Guard::assertReplayApproval($row,$movement,$payload,$a['parts'],$a['roots'],$makeContext($changed)));
foreach(['IDEMPOTENCY_KEY'=>'other','UUID_OPERATION'=>$root,'MOVEMENT_TYPE'=>'REVERSAL','ID_INSC_ORIGEN'=>13,'ID_INSC_DESTI'=>13] as $k=>$v){
    $bad=array_replace($movement,[$k=>$v]);
    $reject(fn()=>Guard::assertReplayApproval($row,$bad,$payload,$a['parts'],$a['roots'],$context));
}
foreach(['amount'=>'49.99','uuid_operation'=>$root,'idempotency_key'=>'other','id_insc_destination'=>13] as $k=>$v){
    $bad=array_replace($payload,[$k=>$v]);
    $reject(fn()=>Guard::assertReplayApproval($row,$movement,$bad,$a['parts'],$a['roots'],$context));
}
$reject(fn()=>Guard::assertReplayApproval($row,$movement,$payload,[$one=>2000,$two=>3000],$a['roots'],$context));
$reject(fn()=>Guard::assertReplayApproval($row,$movement,$payload,$a['parts'],[$one=>$root2,$two=>$root],$context));
$bad=array_replace($row,['PREVIEW_FINGERPRINT'=>str_repeat('0',64)]);
$reject(fn()=>Guard::assertReplayApproval($bad,$movement,$payload,$a['parts'],$a['roots'],$context));
$bad=array_replace($row,['STATUS'=>'FAILED']);
$reject(fn()=>Guard::assertReplayApproval($bad,$movement,$payload,$a['parts'],$a['roots'],$context));

// Run the actual private guard entry with the actual UC071 repository and
// event binding against a strict PDO double. Only locked event/history reads
// are accepted: no snapshot, WEB payment, movement writer or SQL mutation.
final class ReplayApprovalStatement extends PDOStatement {
    public function __construct(private array $values,private array $expected){}
    public function execute(?array $params=null):bool{if($params!==$this->expected)throw new LogicException('Unexpected query parameters');return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->values[0]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->values;}
}
final class ReplayApprovalPdo extends PDO {
    public array $queries=[];
    public function __construct(public array $row,public array $phases,public string $key,public string $event){}
    public function getAttribute(int $attribute):mixed{return PDO::ERRMODE_EXCEPTION;}
    public function inTransaction():bool{return true;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{
        $this->queries[]=$sql;
        if($sql==='SELECT * FROM course_change_event WHERE IDEMPOTENCY_KEY = ? FOR UPDATE')
            return new ReplayApprovalStatement([$this->row],[$this->key]);
        if($sql==='SELECT * FROM course_change_event WHERE UUID_EVENT = ? FOR UPDATE')
            return new ReplayApprovalStatement([$this->row],[$this->event]);
        if(str_contains($sql,'FROM course_change_economic_movement')||str_contains($sql,'FROM course_change_fiscal_effect'))
            return new ReplayApprovalStatement([],[$this->event]);
        if(str_contains($sql,'FROM course_change_phase_event')) return new ReplayApprovalStatement($this->phases,[$this->event]);
        throw new LogicException('Unexpected query or attempted mutation: '.$sql);
    }
}
putenv('SIF_ENV=development');
$phases=[
    ['PHASE'=>'CONFIRMATION','RESULT'=>'SUCCEEDED','ACTOR_ID'=>'secretaria','DETAILS_JSON'=>json_encode(['approval_sha256'=>Event::digest($a)])],
    ['PHASE'=>'EVENT','RESULT'=>'COMMITTED','ACTOR_ID'=>'secretaria','DETAILS_JSON'=>json_encode(['target_enrollment_id'=>12])]
];
$db=new ReplayApprovalPdo($row,$phases,$a['operation_key'],$event);
$guard=(new ReflectionClass(Guard::class))->newInstanceWithoutConstructor();
$method=new ReflectionMethod(Guard::class,'assertReplayAuthorization');
$method->invoke($guard,$db,$movement,$payload,$a['parts'],$a['roots'],$context);
$check(count($db->queries)===5);
$db->phases[0]['DETAILS_JSON']='{}';
$reject(fn()=>$method->invoke($guard,$db,$movement,$payload,$a['parts'],$a['roots'],$context));
$reject(fn()=>$method->invoke($guard,$db,$movement,$payload,$a['parts'],$a['roots'],null));
echo "PASS UC071 replay authorization: $n checks\n";
