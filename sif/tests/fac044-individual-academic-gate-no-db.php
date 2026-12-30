<?php
declare(strict_types=1);

// Exact owner SQL and event trace are exercised against a controlled PDO
// fixture. No WEB, Moodle, PAY or SIF effects are executed by this test.
require __DIR__.'/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\EnrollmentCancellationReservation as Reservation;

final class AcademicGateStatement extends PDOStatement
{
    public function __construct(private array $rows,private array $expected) {}
    public function execute(?array $params=null):bool
    {
        if ($params!==$this->expected) throw new LogicException('Unexpected binding');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array { return $this->rows; }
}
final class AcademicGatePdo extends PDO
{
    public bool $active=true;
    public array $cases=[],$events=[],$eventParams=[];
    public int $reads=0;
    public function __construct(private string $uuid) {}
    public function inTransaction():bool { return $this->active; }
    public function prepare(string $sql,array $options=[]):PDOStatement|false
    {
        ++$this->reads;
        if ($sql==='SELECT * FROM enrollment_cancellation_case WHERE UUID_CASE=? FOR UPDATE')
            return new AcademicGateStatement($this->cases,[$this->uuid]);
        if (str_contains($sql,'JOIN enrollment_cancellation_event')&&str_ends_with($sql,'FOR UPDATE'))
            return new AcademicGateStatement($this->events,$this->eventParams);
        throw new LogicException('Unexpected SQL');
    }
}
$uuid='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$request='CANCEL-'.str_repeat('c',32);
$id=43;
$db=new AcademicGatePdo($uuid);
$reservation=['case_id'=>$uuid,'origin_key'=>hash('sha256','BAIXA:'.$id.':'.$uuid,true)];
$decision=[
    'mode'=>'INTRA_2008','economic_action'=>'REFUND_PARTIAL','paid'=>18000,'refund'=>6000,'keep'=>12000,'hold'=>0,
    'source_hash'=>'source','input_hash'=>'input','release_hash'=>'release','authority_hash'=>'authority',
    'parts_hash'=>'parts','classification_event_uuid'=>'classification','uuid_rectifying_invoice'=>'rectification',
    'uuid_original'=>'original','fiscal_action'=>'RECTIFICATION',
];
$result=['reservation_id'=>$uuid,'refund_confirmed'=>false,'uuid_operational_event'=>'operational','uuid_cancellation'=>'cancellation',
    'academic'=>['result'=>'SUCCEEDED','legacy_status'=>'CANCELLED','moodle_status'=>'REVOKED',
        'uuid_academic_event'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb']];
$case=['UUID_CASE'=>$uuid,'REQUEST_ID'=>$request,'STATE'=>'ACADEMIC_APPLIED','ENROLLMENT_ID'=>$id,
    'REASON_CODE'=>'ADMIN_CANCELLATION','ACTOR_ID'=>'actor','SNAPSHOT_HASH'=>'snapshot',
    'DECISION_JSON'=>json_encode($decision,JSON_THROW_ON_ERROR),'RESULT_JSON'=>json_encode($result,JSON_THROW_ON_ERROR)];
$event=['UUID_CANCELLATION'=>'cancellation'];
foreach (['BEFORE'=>Reservation::auditSource($case,$decision),'AFTER'=>Reservation::auditSnapshot($decision,$result)] as $key=>$value) {
    $event[$key.'_SNAPSHOT_JSON']=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $event[$key.'_HASH']=hash('sha256',$event[$key.'_SNAPSHOT_JSON']);
}
$db->eventParams=['operational',$id,'actor','CANCELLATION|'.$request,'original',$id,'REFUND_PARTIAL','RECTIFICATION','rectification','rectification'];
$reset=static function ()use($db,$case,$event):void { $db->cases=[$case];$db->events=[$event];$db->active=true;$db->reads=0; };
$pass=0;
$test=static function (string $name,bool $allowed,callable $change)use($reset,$db,$reservation,$id,&$pass):void {
    $reset();
    [$row,$ids]=$change($db,$reservation,[$id])??[$reservation,[$id]];
    try { Reservation::assertAcademicReady($db,$row,$ids); $actual=true; }
    catch (SifException $e) { if ($e->getCode()!==409||$e->getMessage()!==Reservation::ACADEMIC_PENDING) throw $e; $actual=false; }
    if ($actual!==$allowed) throw new RuntimeException('Unexpected outcome: '.$name);
    ++$pass;echo "PASS $name\n";
};
foreach (['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'] as $state)
    $test($state,true,static function($db)use($state){$db->cases[0]['STATE']=$state;});
foreach (['ECONOMIC_FISCAL_APPLIED','ACADEMIC_REVIEW_REQUIRED','DECISION_REQUIRED'] as $state)
    $test($state,false,static function($db)use($state){$db->cases[0]['STATE']=$state;});
$test('missing native origin owner',false,static function($db){$db->cases=[];});
$test('wrong enrollment',false,static function($db){$db->cases[0]['ENROLLMENT_ID']=99;});
$test('wrong request',false,static function($db){$db->cases[0]['REQUEST_ID']='OTHER';});
$test('same canonical UC006 reserve after ACK, other reason',true,static function($db){$db->cases[0]['REASON_CODE']='UC012_FINAL';});
$test('wrong reservation link',false,static function($db)use($result){$db->cases[0]['RESULT_JSON']=json_encode(array_replace($result,['reservation_id'=>'other']));});
$test('Moodle still pending despite state',false,static function($db)use($result){$result['academic']['moodle_status']='REVIEW_REQUIRED';$db->cases[0]['RESULT_JSON']=json_encode($result);});
$test('missing academic ACK',false,static function($db)use($result){unset($result['academic']);$db->cases[0]['RESULT_JSON']=json_encode($result);});
$test('invalid operational trace',false,static function($db){$db->events[0]['AFTER_HASH']='tampered';});
$test('no operational trace',false,static function($db){$db->events=[];});
$test('multiple enrollment membership',false,static fn($db,$row,$ids)=>[$row,[$ids[0],99]]);
$test('independent FAC044 origin unaffected',true,static function($db,$row,$ids){$db->cases=[];$row['origin_key']=hash('sha256','ANUL_CURS:other',true);return [$row,$ids];});
if ($db->reads!==0) throw new LogicException('Unrelated FAC044 case queried UC006');
echo "$pass academic gate cases passed\n";
