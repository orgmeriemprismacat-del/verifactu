<?php
declare(strict_types=1);
// Immutable HMAC root/UC006 contract only; no WEB or PAY side effects.
require_once __DIR__.'/../app/Cur010IntranetBatchOwner.php';

function check(bool $ok,string $label):void {if (!$ok) throw new RuntimeException($label);echo "PASS $label\n";}
function reject(Closure $f,string $label):void {
    try {$f();} catch (DomainException $e) {
        check($e->getMessage()==='CUR010_CHILD_BINDING_UNVERIFIED',$label);return;
    }
    throw new RuntimeException('Unexpected acceptance: '.$label);
}
function signManifest(array $m):array {
    unset($m['digest']);return $m+['digest'=>hash('sha256',json_encode($m,JSON_THROW_ON_ERROR))];
}
$operation=str_repeat('a',32);$event='01234567-0123-4123-8123-0123456789ab';$actor='meriem_developer';
$m=['operation_id'=>$operation,'event_uuid'=>$event,'actor'=>$actor,'edition_id'=>'2027:01:LOGO',
    'year'=>'2027','month'=>'01','course_code'=>'LOGO','previous_state'=>'ACTIU','target_state'=>'ANUL·LAT',
    'reason'=>'CURS ANUL·LAT','children'=>[]];
$requests=[];
foreach ([101=>'ORDINARY',102=>'ORDINARY',103=>'GRUP'] as $id=>$owner) {
    $key=CourseCancellationPreview::childKey($operation,$id);
    $m['children'][]=['enrollment_id'=>$id,'original_state'=>'0','child_key'=>$key,'commercial_owner'=>$owner];
    $requests[$id]='CANCEL-'.substr(hash('sha256','CUR010:UC006:'.$event.':'.$key),0,32);
}
$m=signManifest($m);$root=['manifest'=>$m,'baixa_requests'=>$requests,'fingerprint'=>str_repeat('b',64)];
$root=json_decode(json_encode($root,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
Cur010IntranetBatchOwner::validateOriginalRoot($root);
foreach ([101,102] as $id) {
    $h=Cur010IntranetBatchOwner::ordinaryChildHandoff($root,$id,$actor);
    $binding=IntranetCancellationCommand::batchBinding($h,$id,$actor);
    check($binding['baixa_request']===$requests[$id]&&$binding['operation_id']===$operation&&$binding['manifest_digest']===$m['digest'],'Original UC006 binding '.$id);
}
reject(fn()=>Cur010IntranetBatchOwner::ordinaryChildHandoff($root,101,'other'),'No borrowed actor');
reject(fn()=>Cur010IntranetBatchOwner::ordinaryChildHandoff($root,104,$actor),'No outside enrollment');
reject(fn()=>Cur010IntranetBatchOwner::ordinaryChildHandoff($root,103,$actor),'No specialist through UC006');
$wrong=$root;unset($wrong['baixa_requests'][101]);
reject(fn()=>Cur010IntranetBatchOwner::validateOriginalRoot($wrong),'Incomplete persisted map');
reject(fn()=>Cur010IntranetBatchOwner::ordinaryChildHandoff($wrong,101,$actor),'Missing child cannot be reconstructed');
$wrong=$root;$wrong['baixa_requests'][101]=$requests[102];
reject(fn()=>Cur010IntranetBatchOwner::validateOriginalRoot($wrong),'No replacing original request with another child');
reject(fn()=>Cur010IntranetBatchOwner::ordinaryChildHandoff($wrong,101,$actor),'No borrowing child request');
$wrong=$root;$wrong['baixa_requests'][104]='CANCEL-'.str_repeat('d',32);
reject(fn()=>Cur010IntranetBatchOwner::validateOriginalRoot($wrong),'No extra child');
$wrong=$root;$wrong['manifest']['actor']='other';
reject(fn()=>Cur010IntranetBatchOwner::validateOriginalRoot($wrong),'No tampered manifest');
$wrong=$root;$wrong['manifest']['children'][1]=$wrong['manifest']['children'][0];$wrong['manifest']=signManifest($wrong['manifest']);
reject(fn()=>Cur010IntranetBatchOwner::validateOriginalRoot($wrong),'No duplicate enrollment even with digest');
$empty=$root;$empty['manifest']['children']=[];$empty['manifest']=signManifest($empty['manifest']);$empty['baixa_requests']=[];
Cur010IntranetBatchOwner::validateOriginalRoot($empty);
check(true,'Empty original roster accepted');
$bridge=file_get_contents(__DIR__.'/../app/CourseStatusExecutionBridge.php');
$executor=file_get_contents(__DIR__.'/../app/CourseCancellationBatchExecutor.php');
$owner=file_get_contents(__DIR__.'/../app/Cur010IntranetBatchOwner.php');
check(str_contains($bridge,'$owner->readOrdinaryChild(...),$owner->childFence(...)'),'Live bridge supplies original root reader and fence');
check(str_contains($executor,'IntranetCancellationCommand::runCourseCancellationChild(')
    &&!str_contains($executor,'runSignedCourseCancellationChild('),'No secondary legacy UC006 child GET in batch');
check(str_contains($executor,'IntranetCancellationCommand::batchBinding($readChild($id,$actor),$id,$actor)'),'FAC044 uses same binding');
check(str_contains($owner,'self::validateOriginalRoot($root);')&&str_contains($owner,'finally {$this->manifest=null;$this->root=null;}'),'Validate root and clear on exit');
check(Cur010CommandDiagnostics::classify(new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409))==='CUR010_CHILD_BINDING_UNVERIFIED','Specific safe diagnostic');
