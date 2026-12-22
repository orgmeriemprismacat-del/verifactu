<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseStateCommand.php';

$count=0;
function check(bool $ok):void {global $count;if(!$ok)throw new RuntimeException('FAIL case '.($count+1));++$count;}
function rejects(Closure $f,int $code):void {try{$f();}catch(RuntimeException $e){check($e->getCode()===$code);return;}check(false);}
$edition=['any'=>'2026','mes'=>'12','curs'=>'ABC'];
check(IntranetCourseStateManager::edition(array_reverse($edition,true))===$edition);
foreach ([['mes'=>'1'],['mes'=>'13'],['any'=>2026],['curs'=>'../ABC'],['curs'=>''],['extra'=>'x']] as $bad)
    rejects(fn()=>IntranetCourseStateManager::edition(array_replace($edition,$bad)),422);
foreach (['ACTIU>PENDENT','PENDENT>ACTIU','ACTIU>ANUL·LAT','PENDENT>ANUL·LAT','ANUL·LAT>ACTIU','ANUL·LAT>PENDENT'] as $pair){
    [$a,$b]=explode('>',$pair);check(IntranetCourseStateManager::transition($a,$b)===$pair);
}
foreach (['ANUL·LAT>ANUL·LAT','ACTIU>ACTIU','ACTIU>ANUL·LAR','UNKNOWN>ACTIU'] as $pair){
    [$a,$b]=explode('>',$pair);rejects(fn()=>IntranetCourseStateManager::transition($a,$b),409);
}
$id=str_repeat('b',32);
check(IntranetCourseStateManager::requestId($id)===$id);
rejects(fn()=>IntranetCourseStateManager::requestId('invalid'),422);
$server=['REQUEST_METHOD'=>'POST','HTTP_HOST'=>'intranet-dev.prisma.cat','HTTP_ORIGIN'=>'https://intranet-dev.prisma.cat','HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest','HTTP_SEC_FETCH_SITE'=>'same-origin','CONTENT_TYPE'=>'application/json'];
IntranetCourseStateCommand::checkRequest($server);check(true);
foreach ([['REQUEST_METHOD'=>'GET',405],['HTTP_HOST'=>'intranet.prisma.cat',403],['HTTP_ORIGIN'=>'',403],['HTTP_ORIGIN'=>'https://evil.example',403],['HTTP_X_REQUESTED_WITH'=>'',403],['HTTP_SEC_FETCH_SITE'=>'cross-site',403],['CONTENT_TYPE'=>'text/plain',415]] as $bad) {
    $code=$bad[0];unset($bad[0]);rejects(fn()=>IntranetCourseStateCommand::checkRequest(array_replace($server,$bad)),$code);
}
$p=['action'=>'confirm','edition'=>$edition,'from'=>'ACTIU','to'=>'PENDENT','reason'=>'','request_id'=>$id,'fingerprint'=>null,'confirmed'=>true];
check(IntranetCourseStateCommand::parse(json_encode($p))===$p);
foreach ([['confirmed'=>false],['confirmed'=>'true'],['actor'=>'forged'],['request_id'=>'invalid'],['action'=>'other'],['fingerprint'=>str_repeat('a',64)]] as $bad)
    rejects(fn()=>IntranetCourseStateCommand::parse(json_encode(array_replace($p,$bad))),422);
$noPreview=array_replace($p,['to'=>'ANUL·LAT']);
check(IntranetCourseStateCommand::parse(json_encode($noPreview))===$noPreview);
$cancel=array_replace($p,['to'=>'ANUL·LAT','fingerprint'=>str_repeat('a',64)]);
check(IntranetCourseStateCommand::parse(json_encode($cancel))===$cancel);
rejects(fn()=>IntranetCourseStateCommand::parse(json_encode(array_replace($cancel,['fingerprint'=>'invalid']))),422);
$resume=array_replace($noPreview,['action'=>'resume_cancellation']);
check(IntranetCourseStateCommand::parse(json_encode($resume))===$resume);
rejects(fn()=>IntranetCourseStateCommand::parse(json_encode(array_replace($resume,['fingerprint'=>str_repeat('a',64)]))),422);
rejects(fn()=>IntranetCourseStateCommand::parse(json_encode(array_replace($resume,['to'=>'ACTIU']))),422);
$preview=['action'=>'preview_cancellation','edition'=>$edition,'from'=>'PENDENT'];
check(IntranetCourseStateCommand::parse(json_encode($preview))===$preview);
rejects(fn()=>IntranetCourseStateCommand::parse('{'),422);
rejects(fn()=>IntranetCourseStateCommand::parse(str_repeat('x',8193)),413);
foreach (['prepare','resume','status'] as $action)
    rejects(fn()=>IntranetCourseStateCommand::parse(json_encode(['action'=>$action,'edition'=>$edition,'operation_id'=>$id])),422);
// Invalid runtime connection: a valid command cannot accidentally write to another DB.
$fake=new class extends PDO {
    public function __construct() {}
    public function inTransaction():bool {return false;}
    public function getAttribute(int $attribute):mixed {
        return $attribute===PDO::ATTR_DRIVER_NAME?'invalid':PDO::ERRMODE_EXCEPTION;
    }
};
$manager=new IntranetCourseStateManager($fake);
rejects(fn()=> $manager->confirm('operator',$edition,'ACTIU','ANUL·LAT','',$id,null),503);
rejects(fn()=> $manager->confirm('operator',$edition,'ACTIU','ANUL·LAT','',$id,'invalid'),422);
rejects(fn()=> $manager->confirm('operator',$edition,'ACTIU','PENDENT','',$id,null),503);
foreach (['ACTIU','PENDENT'] as $target) {
    $reopen=array_replace($p,['from'=>'ANUL·LAT','to'=>$target]);
    check(IntranetCourseStateCommand::parse(json_encode($reopen))===$reopen);
    rejects(fn()=> $manager->confirm('operator',$edition,'ANUL·LAT',$target,'',$id,null),503);
}
rejects(fn()=> $manager->previewCancellation('operator',$edition,'ACTIU'),503);
// Check the public-to-private port contract without a real DB or producer.
// The port is deliberately a test double; no claim of end-to-end execution.
final class CourseStateContractDb extends PDO {
    public array $queries=[];
    public function __construct(private string $schema='web_dev', private bool $active=false) {}
    public function inTransaction(): bool { return $this->active; }
    public function getAttribute(int $attribute): mixed {
        return match($attribute) { PDO::ATTR_DRIVER_NAME=>'mysql', PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            default=>throw new LogicException('Unexpected attribute') };
    }
    public function query(string $query, ?int $fetchMode=null, mixed ...$fetchModeArgs): PDOStatement|false {
        $this->queries[]=$query;
        if ($query!=='SELECT DATABASE()') throw new LogicException('Unexpected SQL');
        return new class($this->schema) extends PDOStatement {
            public function __construct(private string $schema) {}
            public function fetchColumn(int $column=0): mixed { return $this->schema; }
        };
    }
}
final class CourseStateContractPort implements IntranetCourseCancellationPort {
    public array $calls=[];
    public function preview(array $command): array {
        $this->calls[]=['preview',$command];
        return ['status'=>'PREVIEW_ONLY','execution_allowed'=>false];
    }
    public function confirm(array $command,string $requestId,string $fingerprint): array {
        $this->calls[]=['confirm',$command,$requestId,$fingerprint];
        return ['status'=>'TEST_DOUBLE_ONLY'];
    }
}
$db=new CourseStateContractDb();
$port=new CourseStateContractPort();
$manager=new IntranetCourseStateManager($db,null,null,$port);
$cmd=['actor'=>'operator','edition'=>$edition,'from'=>'ACTIU','to'=>'ANUL·LAT','reason'=>'CURS ANUL·LAT'];
check($manager->confirm('operator',$edition,'ACTIU','ANUL·LAT','',$id,null)===['status'=>'TEST_DOUBLE_ONLY']);
check($port->calls===[['confirm',$cmd,$id,'']]);
$hash=str_repeat('a',64);
check($manager->confirm('operator',$edition,'ACTIU','ANUL·LAT','',$id,$hash)===['status'=>'TEST_DOUBLE_ONLY']);
check($port->calls[1]===['confirm',$cmd,$id,$hash]);
check($manager->previewCancellation('operator',$edition,'ACTIU')===['status'=>'PREVIEW_ONLY','execution_allowed'=>false]);
check($port->calls[2]===['preview',$cmd]);
check($db->queries===array_fill(0,3,'SELECT DATABASE()'));
$wrong=new IntranetCourseStateManager(new CourseStateContractDb('gestio'),null,null,$port);
rejects(fn()=> $wrong->confirm('operator',$edition,'ACTIU','ANUL·LAT','',$id,null),503);
$active=new IntranetCourseStateManager(new CourseStateContractDb('web_dev',true),null,null,$port);
rejects(fn()=> $active->confirm('operator',$edition,'ACTIU','ANUL·LAT','',$id,null),503);
check(count($port->calls)===3);
echo "$count PASS\n";
