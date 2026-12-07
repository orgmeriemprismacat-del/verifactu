<?php
declare(strict_types=1);
require_once __DIR__.'/../uc130/CommercialService.php';
use Prisma\Intranet\Uc130\{CommercialService,CommercialRepository,CommercialSources,CommercialValue,Uc130Error};
if (!str_contains(getenv('UC130_TEST_DSN')?:'','dbname=uc130_test')) { fwrite(STDERR,"Throwaway uc130_test DSN required\n"); exit(2); }
if (!preg_match('/(?:^|;)host=(127\.0\.0\.1|localhost|uc130-test-mysql)(?:;|$)/',substr(getenv('UC130_TEST_DSN'),6))) throw new RuntimeException('Local fixture host required');
function conn():PDO { return new PDO(getenv('UC130_TEST_DSN'),getenv('UC130_TEST_USER'),getenv('UC130_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); }
final class RaceSources implements CommercialSources
{
    public function assertCompanyAccess(string $actor,string $company):void { if ($actor!=='race-secretaria'||$company!=='RACE') throw new Uc130Error('FORBIDDEN',403); }
    public function companies(string $actor,string $query):array { return [['company_reference'=>'RACE']]; }
    public function enrollments(string $actor,string $company,string $query):array { return []; }
    public function quote(string $actor,string $company,array $ids,array $agreements):array {
        $rows=[];foreach ($ids as $id) $rows[]=['id_insc'=>$id,'display_name'=>'Race '.$id,'course_edition'=>'RACE','source_reference'=>'race-fixture','tariff_version'=>'1','current_cents'=>100,'candidate_cents'=>100,'price_basis'=>'tariff','fiscal_coverage'=>'none'];
        return ['lines'=>$rows,'source_hash'=>CommercialValue::hash($ids)];
    }
    public function coverage(string $actor,string $company,array $ids,bool $locked):array { return ['state'=>'EDITABLE','can_edit'=>true,'reason'=>'SYNTHETIC']; }
    public function withConfirmationFence(string $actor,string $company,array $ids,callable $operation):mixed { return $operation(); }
}
function service():CommercialService { return new CommercialService(new CommercialRepository(conn()),new RaceSources()); }
if (($argv[1]??null)==='worker') {
    $cmd=json_decode(base64_decode($argv[2]),true,512,JSON_THROW_ON_ERROR);
    try { if (($cmd['operation']??'confirm')==='journal') $result=service()->journal('race-secretaria',$cmd['group_id'],$cmd['request_id']); else $result=service()->confirm('race-secretaria',$cmd);echo json_encode(['status'=>200,'version'=>$result['group']['commercial_version']??null,'result'=>$result]); }
    catch (Throwable $e) { echo json_encode(['status'=>$e->getCode(),'error'=>$e->getMessage()]); }
    exit;
}
function confirmCmd(array $d,string $request):array { return ['group_id'=>$d['group']['group_id'],'group_version'=>$d['group']['commercial_version'],'draft_version'=>$d['draft']['draft_version'],'payload_hash'=>$d['draft']['payload_hash'],'request_id'=>$request]; }
function worker(array $cmd):array {
    $proc=proc_open([PHP_BINARY,__FILE__,'worker',base64_encode(json_encode($cmd,JSON_THROW_ON_ERROR))],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($proc))throw new RuntimeException('cannot start test worker');fclose($pipes[0]);return [$proc,$pipes];
}
function finish(array $worker):array { [$proc,$pipes]=$worker;$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($proc);if($exit!==0)throw new RuntimeException($out.$err);return json_decode($out,true,512,JSON_THROW_ON_ERROR); }
$fixture=conn();if($fixture->query('SELECT DATABASE()')->fetchColumn()!=='uc130_test'||!str_starts_with((string)$fixture->getAttribute(PDO::ATTR_SERVER_VERSION),'8.'))throw new RuntimeException('Exact MySQL8 uc130_test fixture required');
$svc=service();$nonce=bin2hex(random_bytes(6));$passed=0;
$check=static function(bool $ok,string $name)use(&$passed):void { if(!$ok)throw new RuntimeException('FAIL '.$name);++$passed; };
$base=$svc->create('race-secretaria',['company_reference'=>'RACE','label'=>'Concurrent versions','enrollment_ids'=>[900001],'request_id'=>$nonce.'-create']);
$guard=conn();$guard->beginTransaction();$q=$guard->prepare('SELECT group_id FROM uc130_commercial_group WHERE group_id=? FOR UPDATE');$q->execute([$base['group']['group_id']]);
$a=worker(confirmCmd($base,$nonce.'-confirm-a'));$b=worker(confirmCmd($base,$nonce.'-confirm-b'));
usleep(150000);$guard->commit();$r=[finish($a),finish($b)];$status=array_column($r,'status');sort($status);
$check($status===[200,409],'one winner, one stale version conflict under two actual connections');
$after=$svc->detail('race-secretaria',$base['group']['group_id']);$check($after['group']['commercial_version']===1,'one commercial version only');
$pdo=conn();$q=$pdo->prepare('SELECT COUNT(*) FROM uc130_commercial_line WHERE group_id=?');$q->execute([$base['group']['group_id']]);$check((int)$q->fetchColumn()===1,'no duplicate price snapshots');
$member=900000+random_int(10,100000);$one=$svc->create('race-secretaria',['company_reference'=>'RACE','label'=>'Exclusive A','enrollment_ids'=>[$member],'request_id'=>$nonce.'-a']);$two=$svc->create('race-secretaria',['company_reference'=>'RACE','label'=>'Exclusive B','enrollment_ids'=>[$member],'request_id'=>$nonce.'-b']);
$a=worker(confirmCmd($one,$nonce.'-claim-a'));$b=worker(confirmCmd($two,$nonce.'-claim-b'));$r=[finish($a),finish($b)];$status=array_column($r,'status');sort($status);$check($status===[200,409],'exclusive membership race has one owner');
$q=$pdo->prepare('SELECT COUNT(*) FROM uc130_membership WHERE enrollment_id=? AND ended_at IS NULL');$q->execute([$member]);$check((int)$q->fetchColumn()===1,'DB unique invariant across groups');
$versions=[$svc->detail('race-secretaria',$one['group']['group_id'])['group']['commercial_version'],$svc->detail('race-secretaria',$two['group']['group_id'])['group']['commercial_version']];sort($versions);$check($versions===[0,1],'loser retains coherent previous version');
// Recovery must wait until an original in-flight commercial transaction ends.
$guard=conn();$guard->beginTransaction();$q=$guard->prepare('SELECT group_id FROM uc130_commercial_group WHERE group_id=? FOR UPDATE');$q->execute([$base['group']['group_id']]);
$request=$nonce.'-journal-pending';$w=worker(['operation'=>'journal','group_id'=>$base['group']['group_id'],'request_id'=>$request]);usleep(150000);
$check(proc_get_status($w[0])['running'],'journal waits for in-flight group lock');
$q=$guard->prepare("INSERT INTO uc130_confirmation_journal (group_id,request_id,actor,payload_hash,state,result_version,result_json) VALUES (?,?,'race-secretaria',?,'COMMITTED',1,?)");$q->execute([$base['group']['group_id'],$request,str_repeat('a',64),'{"recovered":true}']);$guard->commit();$r=finish($w);
$check($r['status']===200&&$r['result']['state']==='COMMITTED'&&$r['result']['result']['recovered']===true,'journal observes committed outcome after wait');
// Deterministic creation recovery also waits for an uncommitted new group key.
$request=$nonce.'-create-inflight';$newId=CommercialValue::uuid('UC130:race-secretaria:'.$request);$guard=conn();$guard->beginTransaction();$q=$guard->prepare("INSERT INTO uc130_commercial_group (group_id,company_reference,label,responsible_reference,created_by) VALUES (?,'RACE','In-flight creation','','race-secretaria')");$q->execute([$newId]);
$w=worker(['operation'=>'journal','group_id'=>'','request_id'=>$request]);usleep(150000);$check(proc_get_status($w[0])['running'],'creation journal waits for uncommitted insert');
$q=$guard->prepare("INSERT INTO uc130_confirmation_journal (group_id,request_id,actor,payload_hash,state,result_version,result_json) VALUES (?,?,'race-secretaria',?,'COMMITTED',0,?)");$q->execute([$newId,$request,str_repeat('b',64),'{"created":true}']);$guard->commit();$r=finish($w);$check($r['status']===200&&$r['result']['state']==='COMMITTED','creation journal never reports premature not-found');
echo json_encode(['passed'=>$passed,'failed'=>0,'scope'=>'MySQL8, separate PHP processes/PDO connections, synthetic source fence (not a SIF payment race)'],JSON_PRETTY_PRINT)."\n";
