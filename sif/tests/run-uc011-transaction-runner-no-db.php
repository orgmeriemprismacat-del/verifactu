<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Database\TransactionRunner;
class TestTxPdo extends PDO {
 public bool $started=false;
 public int $beginCount=0,$commitCount=0,$rollbackCount=0,$callbacks=0;
 public bool $failBegin=false,$failCommit=false,$throwCommit=false,$throwRollback=false;
 public function __construct(){}
 public function beginTransaction():bool{$this->beginCount++;if($this->failBegin)return false;$this->started=true;return true;}
 public function inTransaction():bool{return $this->started;}
 public function commit():bool{$this->commitCount++;if($this->throwCommit)throw new RuntimeException('COMMIT_EXCEPTION');if($this->failCommit)return false;$this->started=false;return true;}
 public function rollBack():bool{$this->rollbackCount++;if($this->throwRollback)throw new RuntimeException('ROLLBACK_EXCEPTION');$this->started=false;return true;}
}
$passed=0;$failed=[];
function case_run(string $name,callable $callback):void{global $passed,$failed;try{$callback();$passed++;echo "PASS $name\n";}catch(Throwable $e){$failed[]=$name.':'.get_class($e).':'.$e->getMessage();echo "FAIL $name\n";}}
function expect(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function throws(callable $fn,int $code):void{try{$fn();}catch(SifException $e){if($e->getCode()===$code)return;throw $e;}throw new RuntimeException('Expected SifException '.$code);}
case_run('begin-false-does-not-run-writer',function(){ $db=new TestTxPdo;$db->failBegin=true;
 throws(fn()=>(new TransactionRunner($db))->run(function()use($db){$db->callbacks++;}),503);
 expect($db->callbacks===0&&$db->commitCount===0&&$db->rollbackCount===0,'Callback executed after failed BEGIN');});
case_run('commit-false-not-success',function(){ $db=new TestTxPdo;$db->failCommit=true;
 throws(fn()=>(new TransactionRunner($db))->run(function()use($db){$db->callbacks++;return 'OK';}),503);
 expect($db->callbacks===1&&$db->commitCount===1&&$db->rollbackCount===1,'Wrong false COMMIT handling');});
case_run('commit-exception-rollback',function(){ $db=new TestTxPdo;$db->throwCommit=true;
 try{(new TransactionRunner($db))->run(fn()=>true);throw new RuntimeException('Unexpected success');}catch(RuntimeException $e){expect($e->getMessage()==='COMMIT_EXCEPTION','Error swallowed');}
 expect($db->rollbackCount===1,'No rollback after thrown COMMIT');});
case_run('callback-failure-preserved',function(){ $db=new TestTxPdo;
 try{(new TransactionRunner($db))->run(function(){throw new RuntimeException('WRITER_ORIGIN_FAILED');});throw new RuntimeException('Unexpected success');}catch(RuntimeException $e){expect($e->getMessage()==='WRITER_ORIGIN_FAILED','Error changed');}
 expect($db->rollbackCount===1&&$db->commitCount===0,'Unexpected commit');});
case_run('rollback-failure-preserves-original',function(){ $db=new TestTxPdo;$db->throwRollback=true;
 try{(new TransactionRunner($db))->run(function(){throw new RuntimeException('ORIGINAL_CAUSE');});throw new RuntimeException('Unexpected success');}catch(RuntimeException $e){expect($e->getMessage()==='ORIGINAL_CAUSE','Rollback masked original');}});
case_run('success-returns-identity',function(){ $db=new TestTxPdo;
 $v=(new TransactionRunner($db))->run(function()use($db){$db->callbacks++;return ['uuid'=>'synthetic'];});
 expect(($v['uuid']??null)==='synthetic'&&$db->commitCount===1&&$db->rollbackCount===0,'Successful transaction failed');});
echo json_encode(['passed'=>$passed,'failed'=>count($failed),'failures'=>$failed],JSON_PRETTY_PRINT)."\n";
exit($failed===[]&&$passed===6?0:1);
