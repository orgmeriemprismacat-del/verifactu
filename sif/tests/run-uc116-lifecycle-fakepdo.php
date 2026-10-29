<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
require __DIR__.'/Support/Uc116LifecycleFakePdo.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountEvidenceServices;

$base=sys_get_temp_dir().'/uc116-lifecycle-'.bin2hex(random_bytes(8));
mkdir($base,0700);mkdir($base.'/private',0700);mkdir($base.'/public',0755);
$source=$base.'/synthetic.pdf';$bytes="%PDF-1.4\nSynthetic UC116 test\n%%EOF\n";file_put_contents($source,$bytes);
$id='12345678-1234-4234-8234-123456789abc';$v='22345678-1234-4234-8234-123456789abc';$ref='discount-evidence/'.$id.'.bin';
$db=new Uc116LifecycleFakePdo();
$policy=['private_root'=>$base.'/private','document_root'=>$base.'/public','max_bytes'=>1024,'mime_types'=>['application/pdf'],
    'discount_types'=>['5','6','7','8'],'retention_code'=>'UC116_TEST_3M',
    'roles_by_action'=>['READ_EVIDENCE'=>['SECRETARIA'],'DECIDE_DISCOUNT'=>['SECRETARIA'],'PURGE_EVIDENCE'=>['WORKER']]];
$services=new DiscountEvidenceServices($db,$policy,['SECRETARIA']);
$worker=new DiscountEvidenceServices($db,$policy,['WORKER']);
$reset=static function()use($db,$services,$source,$id,$v,$ref):void {
    $db->active=false;$db->afterCommit=null;$db->commits=0;$db->failCommitAt=null;$db->works=[];$db->hold=null;
    $db->validation=['UUID_VALIDATION'=>$v,'UUID_OPERATION'=>'op:1','SUBJECT_PARTY_KEY'=>'subject:1','DISCOUNT_TYPE'=>'5',
        'STATUS'=>'PENDING','VALIDATED_BY'=>null,'VALIDATED_AT'=>null];
    $db->evidence=['UUID_EVIDENCE'=>$id,'UUID_VALIDATION'=>$v,'EVIDENCE_TYPE'=>'SOCIAL_DISCOUNT_PROOF','STORAGE_REF'=>$ref,
        'CONTENT_HASH'=>hash_file('sha256',$source),'MIME_TYPE'=>'application/pdf','SIZE_BYTES'=>filesize($source),
        'ACCESS_CLASSIFICATION'=>'RESTRICTED','PURPOSE_CODE'=>'DISCOUNT_VALIDATION','RETENTION_POLICY_CODE'=>'UC116_TEST_3M',
        'STORAGE_STATUS'=>'READY','STORED_AT'=>'2026-01-16 10:00:00','DELETE_AFTER'=>null,'DELETED_AT'=>null,'DELETION_PROOF_HASH'=>null];
    $db->grants=['secretary:1|READ_EVIDENCE'=>true,'secretary:1|DECIDE_DISCOUNT'=>true,'worker:1|PURGE_EVIDENCE'=>true];
    $services->storage->putVerified($source,$ref,$db->evidence['CONTENT_HASH'],$db->evidence['SIZE_BYTES']);
};
$now=new DateTimeImmutable('2026-01-16 10:00:00',new DateTimeZone('UTC'));
$later=new DateTimeImmutable('2026-04-17 10:00:00',new DateTimeZone('UTC'));
$resolve=static fn(string $decision='APPROVED',string $request='review-request-001',?DateTimeImmutable $at=null)=>$services->resolution->resolve($db,'secretary:1',['SECRETARIA'],$v,'op:1','subject:1',$request,$decision,$db->evidence['CONTENT_HASH'],$at??$now);
$purge=static function(bool $dry=false,?DateTimeImmutable $at=null,bool $projected=true)use($worker,$db,$id,$later):array {
    // Simulate the separate SIF->WEB projector ACK explicitly for older
    // physical-storage tests. The pending-projection test opts out.
    $review=$db->works['review-request-001']??null;
    if($projected && is_array($review) && $review['STATUS']==='PENDING_PROJECTION') {
        $db->works['review-request-001']['STATUS']=
            'PROJECTED';
    }
    return $worker->purge->purge($db,'worker:1',['WORKER'],$id,$at??$later,$dry);
};
$assert=static function(bool $ok):void {if(!$ok)throw new RuntimeException('assertion failed');};
$reject=static function(callable $f,int $code)use($assert):void {try{$f();}catch(SifException $e){$assert($e->getCode()===$code);return;}throw new RuntimeException('expected rejection');};
$pass=0;$fail=0;
$test=static function(string $label,callable $f)use(&$pass,&$fail,$reset):void {
    try{$reset();$f();$pass++;echo "PASS $label\n";}catch(Throwable $e){$fail++;echo "FAIL $label: ".get_class($e).' '.$e->getMessage()."\n";}
};
try {
    $test('authorized read delivers exact bytes without reference',static function()use($services,$db,$v,$bytes,$assert){$r=$services->content->read($db,'secretary:1',['SECRETARIA'],$v,'op:1','subject:1');$assert($r['bytes']===$bytes&&!isset($r['storage_ref'])&&!$db->inTransaction());});
    $test('case grant required even for secretary role',static function()use($services,$db,$v,$reject){$db->grants=[];$reject(fn()=>$services->content->read($db,'secretary:1',['SECRETARIA'],$v,'op:1','subject:1'),403);});
    $test('grant alone does not give read role',static function()use($services,$db,$v,$reject){$reject(fn()=>$services->content->read($db,'secretary:1',['FACTURACIO'],$v,'op:1','subject:1'),403);});
    $test('cross-subject read rejected',static function()use($services,$db,$v,$reject){$reject(fn()=>$services->content->read($db,'secretary:1',['SECRETARIA'],$v,'op:1','other'),403);});
    $test('decision binds the exact previewed content version',static function()use($services,$db,$v,$now,$reject){$reject(fn()=>$services->resolution->resolve($db,'secretary:1',['SECRETARIA'],$v,'op:1','subject:1','review-request-001','APPROVED',str_repeat('a',64),$now),409);});
    $test('configured numeric role ids work without granting other roles',static function()use($db,$policy,$v,$bytes,$assert){$p=$policy;$p['roles_by_action']['READ_EVIDENCE']=['7'];$numeric=new DiscountEvidenceServices($db,$p,['7']);$r=$numeric->content->read($db,'secretary:1',['7'],$v,'op:1','subject:1');$assert($r['bytes']===$bytes);});
    $test('manual approval atomically records decision retention and outbox',static function()use($resolve,$db,$assert){$r=$resolve();$assert($r['status']==='APPROVED'&&$r['projection_status']==='PENDING_PROJECTION'&&$db->validation['STATUS']==='APPROVED'&&$db->evidence['DELETE_AFTER']==='2026-04-16 10:00:00'&&count($db->works)===1&&array_values($db->works)[0]['STATUS']==='PENDING_PROJECTION');});
    $test('denial records no sensitive reason and preserves commercial responsibility',static function()use($resolve,$db,$assert){$resolve('REJECTED');$assert($db->validation['REJECTION_REASON']==='NOT_CONFIRMED'&&!isset($db->validation['RESULT_DISCOUNT_AMOUNT']));});
    $test('decision replay is idempotent',static function()use($resolve,$db,$assert){$resolve();$r=$resolve();$assert($r['idempotency_reused']===true&&$r['projection_status']==='PENDING_PROJECTION'&&count($db->works)===1);});
    $test('decision replay cannot change decision',static function()use($resolve,$reject){$resolve();$reject(fn()=>$resolve('REJECTED'),409);});
    $test('decision replay requires current grant',static function()use($resolve,$db,$reject){$resolve();$db->grants=[];$reject(fn()=>$resolve(),403);});
    $test('new request cannot decide resolved case again',static function()use($resolve,$reject){$resolve();$reject(fn()=>$resolve('APPROVED','review-request-002'),409);});
    $test('resolution commit failure rolls back all metadata and outbox',static function()use($resolve,$db,$assert){$db->failCommitAt=1;try{$resolve();throw new LogicException('expected failure');}catch(RuntimeException $e){$assert($e->getMessage()==='Injected commit failure');}$assert($db->works===[]&&$db->validation['STATUS']==='PENDING'&&$db->evidence['DELETE_AFTER']===null);});
    $test('month-end review schedules April 30 and purges exactly when due',static function()use($resolve,$purge,$db,$assert){$resolve('APPROVED','review-request-001',new DateTimeImmutable('2026-01-31 10:00:00',new DateTimeZone('UTC')));$assert($db->evidence['DELETE_AFTER']==='2026-04-30 10:00:00');$assert($purge(false,new DateTimeImmutable('2026-04-30T10:00:00Z'))['deleted']===true);});
    $test('old missing retention deadline is recoverable without a dry-run write',static function()use($resolve,$purge,$db,$assert){$resolve('APPROVED','review-request-001',new DateTimeImmutable('2026-01-31T10:00:00Z'));$db->evidence['DELETE_AFTER']=null;$at=new DateTimeImmutable('2026-04-30T10:00:00Z');$assert($purge(true,$at,false)['eligible']===true&&$db->evidence['DELETE_AFTER']===null);$assert($purge(false,$at,false)['deleted']===true&&$db->evidence['DELETE_AFTER']==='2026-04-30 10:00:00');});
    $test('pending WEB projection does not extend document retention',
        static function()use($resolve,$purge,$assert){$resolve();$assert($purge(false,null,false)['deleted']===true);});
    $test('purge refuses review with an invalid terminal projection state',
        static function()use($resolve,$purge,$db,$reject){$resolve();$db->works['review-request-001']['STATUS']='UNKNOWN';
            $reject(fn()=>$purge(false,null,false),409);});
    $test('dry run neither journals nor removes',static function()use($resolve,$purge,$db,$assert,$base,$ref){$resolve();$before=$db->works;$r=$purge(true,null,false);$assert($r['dry_run']===true&&is_file($base.'/private/'.$ref)&&$db->works===$before);});
    $test('historical hold does not extend mandatory retention',static function()use($resolve,$purge,$db,$assert,$base,$ref){$resolve();$db->hold=['RELEASED_AT'=>null];$assert($purge()['deleted']===true&&!is_file($base.'/private/'.$ref));});
    $test('deadline not reached blocks purge',static function()use($resolve,$purge,$now,$reject){$resolve();$reject(fn()=>$purge(false,$now),409);});
    $test('purge role without case grant is denied',static function()use($resolve,$purge,$db,$reject){$resolve();unset($db->grants['worker:1|PURGE_EVIDENCE']);$reject(fn()=>$purge(),403);});
    $test('missing bytes without prior journal are corruption',static function()use($resolve,$purge,$base,$ref,$db,$reject,$assert){$resolve();unlink($base.'/private/'.$ref);$reject(fn()=>$purge(),503);$assert(count($db->works)===1);});
    $test('hold after durable intent does not extend mandatory retention',static function()use($resolve,$purge,$db,$base,$ref,$assert){$resolve();$db->afterCommit=static function($d){$d->hold=['RELEASED_AT'=>null];};$assert($purge()['deleted']===true&&!is_file($base.'/private/'.$ref));});
    $test('grant revoked after durable intent blocks before unlink',static function()use($resolve,$purge,$db,$base,$ref,$reject,$assert){$resolve();$db->afterCommit=static function($d){unset($d->grants['worker:1|PURGE_EVIDENCE']);};$reject(fn()=>$purge(),403);$assert(is_file($base.'/private/'.$ref));});
    $test('physical purge records tombstone and evidence proof',static function()use($resolve,$purge,$db,$base,$ref,$assert){$resolve();$r=$purge();$assert($r['deleted']===true&&!file_exists($base.'/private/'.$ref)&&$db->evidence['STORAGE_STATUS']==='DELETED'&&strlen($db->evidence['DELETION_PROOF_HASH'])===64);});
    $test('completed purge replay performs no new deletion',static function()use($resolve,$purge,$assert){$resolve();$purge();$assert($purge()['idempotency_reused']===true);});
    $test('crash after unlink is recoverable using durable matching intent',static function()use($resolve,$purge,$db,$base,$ref,$assert){$resolve();$db->commits=0;$db->failCommitAt=2;try{$purge();throw new LogicException('expected failure');}catch(RuntimeException $e){$assert($e->getMessage()==='Injected commit failure');}$assert(!file_exists($base.'/private/'.$ref)&&$db->evidence['STORAGE_STATUS']==='READY'&&$db->works['uc116-erase:'.$db->evidence['UUID_EVIDENCE']]['STATUS']==='PREPARED');$db->failCommitAt=null;$r=$purge();$assert($r['deleted']===true&&$r['idempotency_reused']===true);});
}finally {
    foreach(glob($base.'/private/discount-evidence/*')?:[] as $p)unlink($p);
    if(is_dir($base.'/private/discount-evidence'))rmdir($base.'/private/discount-evidence');
    unlink($source);rmdir($base.'/private');rmdir($base.'/public');rmdir($base);
}
echo "UC116 lifecycle: $pass PASS / $fail FAIL (synthetic filesystem + PDO fault injection)\n";
exit($fail===0?0:1);
