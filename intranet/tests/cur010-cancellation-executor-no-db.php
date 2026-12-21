<?php
declare(strict_types=1);
require __DIR__.'/../app/CourseCancellationBatchExecutor.php';
putenv('SIF_ENV=development');
$id=str_repeat('a',32);
$command=['actor'=>'secretaria','edition'=>['any'=>'2026','mes'=>'12','curs'=>'ABC'],
    'from'=>'PENDENT','to'=>'ANUL·LAT','reason'=>'CURS ANUL·LAT'];
$source=['edition'=>['key'=>'2026:12:ABC','state'=>'P'],'rooms'=>[],'legacy_rooms'=>[],
    'tutors'=>[],'future_editions'=>[],'enrollments'=>[
        ['id'=>1,'state'=>'0','web_paid_cents'=>0,'web_due_cents'=>0,'invoice_hint'=>false,'payment_link_hint'=>false]]];
$m=CourseCancellationBatchPlan::freeze($id,'11111111-2222-3333-4444-555555555555','secretaria',$source);
$owner=new class($source,$m) implements CourseCancellationBatchOwner {
    public array $steps=[];public array $f;public bool $unknown=false;public bool $stall=false;
    public function __construct(private array $source,public array $m) {
        $this->f=['manifest_digest'=>$m['digest'],'event_uuid'=>$m['event_uuid'],'operation_id'=>$m['operation_id'],
            'owner_protocol_verified'=>true,'edition_fence'=>'VERIFIED','roster_verified'=>true,
            'children'=>[1=>$m['children'][0]+['pay'=>'VERIFIED','handoff'=>'VERIFIED','academic'=>'NOT_STARTED','reservation'=>'NOT_STARTED']],
            'edition_commit'=>'NOT_STARTED','notifications'=>'NOT_STARTED'];
    }
    public function previewSource(array $command):array {return $this->source;}
    public function withOperation(array $command,string $requestId,string $fingerprint,Closure $run):array {
        if ($fingerprint!=='' && $fingerprint!==CourseCancellationPreview::build($this->source)['fingerprint'])
            throw new DomainException('STALE');
        return $run($this->m);
    }
    public function facts(array $manifest):array {return $this->f;}
    public function step(array $manifest,array $action):void {
        $this->steps[]=$action['action'];
        if ($this->unknown) throw new RuntimeException('LOST ACK');
        if ($this->stall) return;
        switch ($action['action']) {
            case 'OWNER_RECONCILE_CHILD':
                $this->f['children'][1]['academic']='COMMITTED';
                $this->f['children'][1]['reservation']='NO_CASE_VERIFIED';break;
            case 'OWNER_FINALIZE_ACADEMIC_EDITION':$this->f['edition_commit']='COMMITTED';break;
            case 'OWNER_STAGE_SHARED_NOTICES':$this->f['notifications']='ACKNOWLEDGED';break;
            default: throw new RuntimeException('UNEXPECTED ACTION');
        }
    }
};
$run=new CourseCancellationBatchExecutor($owner);
$check=static function(bool $v):void {if(!$v)throw new RuntimeException('FAIL executor');};
$initial=$owner->f;
$owner->unknown=true;
$check($run->confirm($command,$id,'')['status']==='OWNER_RESULT_UNKNOWN');
$check($owner->steps===['OWNER_RECONCILE_CHILD']);
$owner->unknown=false;$owner->stall=true;$owner->steps=[];
$check($run->confirm($command,$id,'')['status']==='OWNER_ACK_PENDING');
$check($owner->steps===['OWNER_RECONCILE_CHILD']);
$owner->stall=false;$owner->steps=[];$owner->f=$initial;
$check($run->confirm($command,$id,'')['status']==='ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE');
$check($owner->steps===['OWNER_RECONCILE_CHILD','OWNER_FINALIZE_ACADEMIC_EDITION','OWNER_STAGE_SHARED_NOTICES']);
$owner->steps=[];
$check($run->confirm($command,$id,'')['http_status']===200 && $owner->steps===[]);
$owner->f=$initial;$owner->f['manifest_digest']='bad';
$check($run->confirm($command,$id,'')['status']==='REVIEW_IDENTITY' && $owner->steps===[]);
$owner->f=$initial;$owner->f['owner_protocol_verified']=false;
$check($run->confirm($command,$id,'')['status']==='BLOCKED_SHARED_PROTOCOL' && $owner->steps===[]);
echo "PASS coordinator progression, lost ACK, replay and owner rejection (fake owner)\n";
