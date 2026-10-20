<?php
declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Repository/RedsysNotificationRepository.php';
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Exception\SifException;
class S extends PDOStatement {
 public array $params=[];
 function __construct(public array $config){}
 function execute(?array $params=null):bool{
  $this->params=$params??[];
  if(($this->config['throw']??'')!==''){
   $err=new PDOException('PRIVATE_DATABASE_DETAILS');
   $err->errorInfo=match($this->config['throw']){'duplicate'=>['23000',1062], 'wrong-duplicate'=>['HY000',1062],default=>['HY000',1024]};
   throw $err;
  }
  return !($this->config['execute_false']??false);
 }
 function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
  if($this->config['fetch_throw']??false)throw new PDOException('PRIVATE_DATABASE_DETAILS');
  return $this->config['row']??false;
 }
 function errorCode():?string{
  if($this->config['error_throw']??false)throw new PDOException('PRIVATE_DATABASE_DETAILS');
  return array_key_exists('sqlstate',$this->config)?$this->config['sqlstate']:'00000';
 }
}
class D extends PDO {
 public array $queries=[],$stmts=[];
 private int $pos=0;
 function __construct(private array $steps,public string|false $last='17'){}
 function prepare(string $query,array $options=[]):PDOStatement|false{
  $this->queries[]=$query;
  if(!isset($this->steps[$this->pos]))throw new LogicException('Excess query');
  $q=$this->steps[$this->pos++];
  if($q['prepare_throw']??false)throw new PDOException('PRIVATE_DATABASE_DETAILS');
  if($q['prepare_false']??false)return false;
  $s=new S($q);$this->stmts[]=$s;return $s;
 }
 function lastInsertId(?string $name=null):string|false{return $this->last;}
}
function payload():array{return ['currency_code'=>'978','terminal'=>'001','signature_version'=>'HMAC_SHA256_V1','payload_hash'=>str_repeat('f',64)];}
function existing():array{return ['ID'=>17,'IDPAG'=>700,'IMPORT'=>'90.00','RESPONSE_CODE'=>'0000','CURRENCY_CODE'=>'978','TERMINAL'=>'001','SIGNATURE_VALID'=>1,'SIGNATURE_VERSION'=>'HMAC_SHA256_V1','PAYLOAD_HASH'=>str_repeat('f',64)];}
function insertCall(RedsysNotificationRepository $repo,D $db):array{return $repo->recordReceived($db,'20261020A',700,'90.00','0000',true,payload());}
function fails(callable $fn,int $code):bool{try{$fn();return false;}catch(Throwable $e){return $e instanceof SifException&&$e->getCode()===$code&&!str_contains($e->getMessage(),'PRIVATE');}}
$passed=0;$failed=0;function verify(string $name,bool $pass):void{global $passed,$failed;echo ($pass?'PASS ':'FAIL ').$name."\n";$pass?$passed++:$failed++;}
$repo=new RedsysNotificationRepository();
foreach(['prepare_false'=>['prepare_false'=>true],'prepare_throw'=>['prepare_throw'=>true], 'execute_false'=>['execute_false'=>true], 'execute_throw'=>['throw'=>'other'],'fetch_throw'=>['fetch_throw'=>true], 'error_throw'=>['error_throw'=>true],'unknown_state'=>['sqlstate'=>'HY000'],'null_state'=>['sqlstate'=>null]] as $name=>$steps){
 $db=new D([$steps]);verify('find-'.$name, fails(fn()=>$repo->findByDsOrder($db,'20261020A'),503));
}
foreach(['00000','02000'] as $state){verify('find-empty-'.$state,$repo->findByDsOrder(new D([['sqlstate'=>$state]]),'20261020A')===null);}
$db=new D([['row'=>existing()]]);$row=$repo->findByDsOrder($db,'20261020A',true);
verify('lookup-exact-binary',$row['ID']===17&&str_contains($db->queries[0],'BINARY DS_ORDER = BINARY ?')&&str_ends_with($db->queries[0],' FOR UPDATE')&&$db->stmts[0]->params===['20261020A','20261020A']);
foreach(['prepare_false'=>['prepare_false'=>true],'prepare_throw'=>['prepare_throw'=>true], 'execute_false'=>['execute_false'=>true], 'execute_throw'=>['throw'=>'other']] as $name=>$step){$db=new D([$step]);verify('insert-'.$name,fails(fn()=>insertCall($repo,$db),503));}
foreach([false,'0','18446744073709551616'] as $id){$db=new D([[]],$id);verify('invalid-insert-id-'.var_export($id,true),fails(fn()=>insertCall($repo,$db),503));}
$db=new D([[]],'17');$insert=insertCall($repo,$db);
verify('insert-receipt',$insert['duplicate']===false&&$insert['notification_id']===17&&count($db->stmts[0]->params)===11&&$db->stmts[0]->params[0]==='20261020A');
$db=new D([['throw'=>'duplicate'],['row'=>existing()]]);$duplicate=insertCall($repo,$db);
verify('duplicate-replay-safe',$duplicate['duplicate']===true&&$duplicate['notification_id']===17&&str_contains($db->queries[1],'BINARY DS_ORDER = BINARY ?')&&str_ends_with($db->queries[1],'FOR UPDATE'));
$db=new D([['throw'=>'duplicate'],['row'=>array_replace(existing(),['IDPAG'=>701])]]);verify('payer-conflict',fails(fn()=>insertCall($repo,$db),409));
$db=new D([['throw'=>'duplicate'],['row'=>array_replace(existing(),['SIGNATURE_VALID'=>0])]]);verify('signature-conflict',fails(fn()=>insertCall($repo,$db),409));
$db=new D([['throw'=>'duplicate'],['row'=>array_replace(existing(),['PAYLOAD_HASH'=>str_repeat('0',64)])]]);verify('hash-conflict',fails(fn()=>insertCall($repo,$db),409));
$db=new D([['throw'=>'duplicate'],['row'=>false]]);verify('duplicate-not-found-503',fails(fn()=>insertCall($repo,$db),503));
$db=new D([['throw'=>'wrong-duplicate']]);verify('wrong-sqlstate-failclosed',fails(fn()=>insertCall($repo,$db),503));
echo "TOTAL $passed PASS / $failed FAIL\n";exit($failed===0?0:1);
