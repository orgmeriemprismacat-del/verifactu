<?php
if (PHP_SAPI !== 'cli') { http_response_code(405); exit(2); }
require __DIR__ . '/bootstrap.php';
// Explicit, pinned prototype source: this is not a runtime dependency.
$source = $argv[1] ?? '';
if (!is_file($source)) { fwrite(STDERR, "Pass the pinned IncidentOperationRecovery.php prototype path\n"); exit(2); }
$bytes = file_get_contents($source);
$blob = sha1('blob ' . strlen($bytes) . "\0" . $bytes);
if ($blob !== 'fdf6d52fd28617f0f111f24333b599469b7fa634') {
    fwrite(STDERR, "Prototype source does not match the reviewed blob\n"); exit(2);
}
require $source;
use Prisma\Sif\Tests\Support\TestDatabase;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Service\IncidentLifecycleService;
use Prisma\Sif\Service\IncidentOperationRecovery;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Exception\SifException;
$guardDb=TestDatabase::connect();
$actualName=(string)$guardDb->query('SELECT DATABASE()')->fetchColumn();
if (preg_match('/^sif_test_uc008_recovery(?:_[a-z0-9_]+)?$/D',$actualName)!==1) {
    throw new RuntimeException('Use an isolated sif_test_uc008_recovery* fixture database');
}
$guard=$guardDb->prepare('SELECT GET_LOCK(?,0)');
$guard->execute(['sif_tests:'.$actualName]);
if ((int)$guard->fetchColumn()!==1) throw new RuntimeException('Fixture database is busy');
$db=TestDatabase::fresh();
$actor=['actor_id'=>'recovery-manager','roles'=>['SIF_ADMIN'],'request_id'=>'synthetic-recovery'];
$service=new IncidentLifecycleService($db,new TransactionRunner($db),new IncidentRepository(),new IncidentActionRepository(),['AUDITOR_FISCAL'],['SIF_ADMIN']);
$id=$service->open($actor,['type'=>'RECOVERY_TEST','message'=>'Synthetic recovery inspection','idempotency_key'=>'TEST|RECOVERY|OPEN'])['incident_id'];
$correlation='12345678-1234-4234-8234-123456789abc';
$key='PANEL|ASSIGN|'.$id.'|'.$correlation;
$payload=['assignee_id'=>'synthetic-assignee','severity'=>'HIGH','reason_code'=>'TRIAGE','details'=>'Original synthetic note','correlation_id'=>$correlation,'idempotency_key'=>$key];
$service->assign($actor,$id,$payload);
$recovery=new IncidentOperationRecovery();
$request=['incident_id'=>$id,'command_action'=>'assign','correlation_id'=>$correlation,'idempotency_key'=>$key];
$count=(int)$db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn();
$checks=[];
$check=function(string $name, callable $fn) use (&$checks):void {$fn(); $checks[]=$name; echo "PASS $name\n";};
$check('Exact actor/key/action/correlation identifies an existing journal row',function()use($recovery,$db,$actor,$request){$r=$recovery->lookup($db,$actor,['SIF_ADMIN'],$request); Assert::same('RECORDED',$r['recovery_status']); Assert::same(false,$r['retry_authorized']);});
$check('Another actor cannot confirm the row',function()use($recovery,$db,$actor,$request){$r=$recovery->lookup($db,array_replace($actor,['actor_id'=>'different-manager']),['SIF_ADMIN'],$request);Assert::same('REVIEW_REQUIRED',$r['recovery_status']);});
$check('Read-only role cannot use manager recovery',function()use($recovery,$db,$actor,$request){Assert::throws(SifException::class,fn()=>$recovery->lookup($db,array_replace($actor,['roles'=>['AUDITOR_FISCAL']]),['SIF_ADMIN'],$request),403);});
$check('Missing journal is review, never a retry permission',function()use($recovery,$db,$actor,$request){$c='22345678-1234-4234-8234-123456789abc';$q=array_replace($request,['correlation_id'=>$c,'idempotency_key'=>'PANEL|ASSIGN|'.$request['incident_id'].'|'.$c]);$r=$recovery->lookup($db,$actor,['SIF_ADMIN'],$q);Assert::same('REVIEW_REQUIRED',$r['recovery_status']);Assert::same(false,$r['retry_authorized']);});
$check('Case-equivalent SQL candidate is not a byte-exact receipt',function()use($recovery,$db,$actor,$request){$c=strtoupper($request['correlation_id']);$q=array_replace($request,['correlation_id'=>$c,'idempotency_key'=>'PANEL|ASSIGN|'.$request['incident_id'].'|'.$c]);$r=$recovery->lookup($db,$actor,['SIF_ADMIN'],$q);Assert::same('REVIEW_REQUIRED',$r['recovery_status']);});
$check('Recovery response does not expose key/hash',function()use($recovery,$db,$actor,$request){$r=$recovery->lookup($db,$actor,['SIF_ADMIN'],$request);Assert::same(false,array_key_exists('idempotency_key',$r));Assert::same(false,array_key_exists('payload_hash',$r));});
$check('Recovery is read-only in the real database',function()use($db,$count){Assert::same($count,(int)$db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());});
$originalHash=hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR));
$changedHash=hash('sha256',json_encode(array_replace($payload,['details'=>'Different synthetic note']),JSON_THROW_ON_ERROR));
$r=$recovery->lookup($db,$actor,['SIF_ADMIN'],array_replace($request,['payload_sha256'=>$changedHash]));
Assert::same('RECORDED',$r['recovery_status']);
$result=['scope'=>'read-only identity receipt, not payload provenance','mysql'=>'8.4.13','passed'=>count($checks),'failed'=>0,'identity_status_with_different_declared_payload_hash'=>$r['recovery_status'],'different_payload_hash'=>$originalHash!==$changedHash,'payload_provenance_verified'=>false,'retry_authorized'=>$r['retry_authorized'],'runtime_imported'=>false,'ledger_created'=>false];
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),PHP_EOL;
