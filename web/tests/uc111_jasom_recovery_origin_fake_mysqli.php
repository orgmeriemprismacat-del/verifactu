<?php

declare(strict_types=1);
/** UC-111 read-only origin proof, php -n, no real DB or remote PAY. */
if (extension_loaded('mysqli')) { fwrite(STDERR, "Use php -n\n"); exit(2); }
if (!class_exists('mysqli', false)) {
    class mysqli {
        public int $sessionChecks=0; public int $sessionFailAt=0;
        public array $sql=[]; public array $statements=[];public int $reads=0;
        public function __construct(public array $plans, public ?string $fault=null) {}
        public function prepare(string $sql): FakeOriginStmt|false {
            if ($this->fault==='prepare') return false;
            $this->sql[]=$sql;
            return $this->statements[]=new FakeOriginStmt($this->plans[$this->reads++]??[], $this->fault);
        }
    }
}
final class FakeOriginStmt {
    public bool $closed=false;public int $num_rows;public array $parameters=[];
    private array $targets=[];
    public function __construct(private array $rows,private ?string $fault){$this->num_rows=count($rows);}
    public function bind_param(string $type,int &$id,string &$key):bool {
        $this->parameters=[$type,$id,$key];return $this->fault!=='bind';
    }
    public function execute():bool{return $this->fault!=='execute';}
    public function store_result():bool{return $this->fault!=='store';}
    public function bind_result(&...$targets):bool{
        foreach($targets as &$v)$this->targets[]=&$v;
        return $this->fault!=='result';
    }
    public function fetch():?bool {
        if($this->fault==='fetch')return false;
        if(!$this->rows)return null;
        $row=array_shift($this->rows);
        foreach($row as $i=>$v)$this->targets[$i]=$v;
        return true;
    }
    public function close():void{$this->closed=true;}
}
final class SifNoviceEnrollmentStageClient {
    public array $calls=[];
    public function __construct(public mixed $reply,public mixed $onLookup=null){}
    public function lookupCommitted(int $id):mixed {
        $this->calls[]=$id;
        if (is_callable($this->onLookup))($this->onLookup)();
        if($this->reply instanceof Throwable)throw $this->reply;
        return $this->reply;
    }
}
// Session policy is exercised separately against the real guard; this double
// verifies that recovery calls it before PAY and before the second WEB read.
final class Uc111JasomStageSessionGuard {
    public static function assertOutsideTransaction(mysqli $db):void {
        if (++$db->sessionChecks === $db->sessionFailAt)
            throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNTRUSTED',503);
    }
}
require dirname(__DIR__).'/app/inc/Uc111JasomStageRecoveryPreview.php';
$pass=0;
function yes(bool $v,string $msg):void{global $pass;if(!$v)throw new RuntimeException('FAIL '.$msg);++$pass;}
function reject(callable $fn,string $err):void{global $pass;try{$fn();}catch(Throwable $e){if($e->getMessage()!==$err)throw $e;++$pass;return;}throw new RuntimeException('Accepted '.$err);}
function enabled():void{putenv('SIF_ENV=test');putenv('SIF_NOVICE_STAGE_RECOVERY_ENABLED=1');}
$uuid='a981d09c-f820-4f54-93aa-e33a17ab2012';
$token='b981d09c-f820-4f54-93aa-e33a17ab2014';
$digest=hash('sha256','uc111:stage-intent:v1|77|90');
function row(string $status='REVIEW_REQUIRED',?string $ack=null,?string $claim=null,int $attempts=1,int $novice=0):array{
 global $digest;
 return ['INSCRIPCIO','77','NOVICE_JASOM_STAGE_REQUESTED',$status,$ack,$claim,$digest,$attempts,'JASOM',90,$novice,'CURS','COMMITTED',90,
    '12345678Z','DNI','ES','Offline','Fixture',0,2026,'10','100.00',0,1,0,'{"original":"quote"}'];
}
function assoc(array $v):array{return array_combine(['kind','source_id','event','status','ack','claim','digest','attempts','course','idpag','novice','receipt_channel','receipt_status','receipt_idpag'],array_slice($v,0,14));}
$found=['found'=>true,'ack_eligible'=>true,'manual_review'=>false,'operation'=>['uuid_operation'=>$uuid,'uuid_validation'=>'a981d09c-f820-4f54-93aa-e33a17ab2013','status'=>'PENDING_VALIDATION','idempotency_reused'=>true]];
$absent=['found'=>false,'ack_eligible'=>false,'manual_review'=>true];
$db=new mysqli([[row()],[row()]]);$client=new SifNoviceEnrollmentStageClient($found);
$svc=new Uc111JasomStageRecoveryPreview($client);
putenv('SIF_ENV=production');reject(static fn()=>$svc->preview($db,77),'UC111_RECOVERY_PREVIEW_DISABLED');yes($db->reads===0&&$client->calls===[],'off before IO');
enabled();$out=$svc->preview($db,77);
yes($out===['classification'=>'PAY_FOUND_WEB_UNCERTAIN_MANUAL_REVIEW','manual_review'=>true],'uncertain preview');
yes($db->reads===2&&$client->calls===[77],'read twice and exactly one PAY');
yes($db->statements[0]->parameters===['is',77,'UC111|JASOM|INSCRIPCIO:77'],'bind id and key');
yes(array_reduce($db->statements,static fn($x,$v)=>$x&&$v->closed,true),'closed stmts');
yes(str_contains($db->sql[0],'JOIN inscripcions i')&&str_contains($db->sql[0],'JOIN recent_titulat r')&&str_contains($db->sql[0],'JOIN uc107_enrollment_receipt receipt'),'linked source');
yes(str_contains($db->sql[0],'INNODB')&&str_contains($db->sql[0],'LIMIT 2'),'coherent InnoDB single result');
yes(!str_contains(implode(' ',$db->sql),'UPDATE '),'no write');
foreach ([
 [row('ACKNOWLEDGED',$uuid,null,1,1),$found,'ALREADY_ACKNOWLEDGED_NO_ACTION'],
 [row('ACKNOWLEDGED',$uuid,null,1,2),$absent,'PAY_ABSENT_MANUAL_REVIEW'],
 [row('PROCESSING',null,$token,1,0),$found,'PAY_FOUND_WEB_UNCERTAIN_MANUAL_REVIEW'],
 [row('PENDING',null,null,0,0),$absent,'PAY_ABSENT_MANUAL_REVIEW'],
] as [$v,$reply,$expected]) {
  $db=new mysqli([[$v],[$v]]);$client=new SifNoviceEnrollmentStageClient($reply);
  $out=(new Uc111JasomStageRecoveryPreview($client))->preview($db,77);
  yes($out['classification']===$expected,'classification '.$expected);
  yes($out['manual_review']===($expected!=='ALREADY_ACKNOWLEDGED_NO_ACTION'),'no automatic ACK');
}
// Direct pure checks: invalid academic/fiscal-origin link must never be accepted.
foreach ([
 [0=>'OTHER'],[1=>'78'],[2=>'OTHER'],[6=>str_repeat('a',64)],
 [7=>-1],[7=>6],[7=>'1garbage'],[8=>'OTHER'],[9=>0],
 [9=>'090'],[9=>90.0],[10=>'1garbage'],[10=>3],[10=>true],
 [11=>'WEB'],[12=>'STARTED'],[13=>91],[13=>null],
] as $delta) {
    $bad=array_replace(row(),$delta);
    reject(static fn()=>Uc111JasomStageRecoveryPreview::validateEvidence(assoc($bad),77),
        array_key_exists(0,$delta)||array_key_exists(1,$delta)||array_key_exists(2,$delta)
            ?'UC111_RECOVERY_PREVIEW_ROW_UNTRUSTED':'UC111_RECOVERY_PREVIEW_ORIGIN_UNTRUSTED');
}
reject(static fn()=>Uc111JasomStageRecoveryPreview::validateEvidence(assoc(row('PROCESSING',null,$token,0)),77),'UC111_RECOVERY_PREVIEW_ORIGIN_UNTRUSTED');
reject(static fn()=>Uc111JasomStageRecoveryPreview::validateEvidence(assoc(row('ACKNOWLEDGED',$uuid,null,0)),77),'UC111_RECOVERY_PREVIEW_ORIGIN_UNTRUSTED');
// Every corrupt link fails on first WEB read, and never reaches PAY.
foreach ([ [6=>str_repeat('c',64)],[8=>'WRONG'],[13=>99],[10=>false]] as $patch) {
 $db=new mysqli([[array_replace(row(),$patch)]]);$client=new SifNoviceEnrollmentStageClient($found);
 reject(static fn()=>(new Uc111JasomStageRecoveryPreview($client))->preview($db,77),'UC111_RECOVERY_PREVIEW_WEB_UNAVAILABLE');
 yes($client->calls===[],'no PAY for corrupt WEB origin');
}
// A race can change attempts or secretary decision without changing ACK/CLAIM.
foreach ([ [7=>2],[10=>1],[9=>91,6=>hash('sha256','uc111:stage-intent:v1|77|91'),13=>91],
 [14=>'87654321X'],[15=>'PASSAPORT'],[16=>'FR'],[17=>'Edited'],[18=>'Changed'],
 [19=>1],[20=>2027],[21=>'11'],[22=>'101.00'],[23=>1],[24=>0],[25=>2],[26=>'{"edited":"quote"}'] ] as $patch) {
 $db=new mysqli([[row()],[array_replace(row(),$patch)]]);$client=new SifNoviceEnrollmentStageClient($found);
 reject(static fn()=>(new Uc111JasomStageRecoveryPreview($client))->preview($db,77),'UC111_RECOVERY_PREVIEW_SOURCE_CHANGED');
 yes($client->calls===[77],'no second PAY on source drift');
}
foreach (['prepare','bind','execute','store','result','fetch'] as $fail) {
 $db=new mysqli([[row()]],$fail);$client=new SifNoviceEnrollmentStageClient($found);
 reject(static fn()=>(new Uc111JasomStageRecoveryPreview($client))->preview($db,77),'UC111_RECOVERY_PREVIEW_WEB_UNAVAILABLE');
 yes($client->calls===[],'no PAY after WEB failure');
}
foreach ([[],[row(),row()]] as $rows) {
 $db=new mysqli([$rows]);$client=new SifNoviceEnrollmentStageClient($found);
 reject(static fn()=>(new Uc111JasomStageRecoveryPreview($client))->preview($db,77),'UC111_RECOVERY_PREVIEW_WEB_UNAVAILABLE');
 yes($client->calls===[],'no PAY after missing/ambiguous source');
}
$db=new mysqli([[row()],[row()]]);$client=new SifNoviceEnrollmentStageClient(new RuntimeException('secret'));reject(static fn()=>(new Uc111JasomStageRecoveryPreview($client))->preview($db,77),'UC111_RECOVERY_PREVIEW_PAY_UNAVAILABLE');
yes($db->reads===1,'no retry on network uncertainty');
foreach ([1,2] as $boundary) {
 $db=new mysqli([[row()],[row()]]);$db->sessionFailAt=$boundary;
 $client=new SifNoviceEnrollmentStageClient($found);
 reject(static fn()=>(new Uc111JasomStageRecoveryPreview($client))->preview($db,77),
     'UC111_STAGE_WEB_SESSION_UNTRUSTED');
 yes($db->reads===$boundary-1 && count($client->calls)===$boundary-1,
     'untrusted transaction cannot produce a recovery classification');
}
echo "UC111 proof-backed recovery preview offline: $pass PASS / 0 FAIL (no DB/HTTP).\n";
