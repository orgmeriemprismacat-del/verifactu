<?php
declare(strict_types=1);
// Actual endpoint, workflow and origin/CSRF checks, with synthetic session/SIF/WEB.
$root=dirname(__DIR__);$tmp=sys_get_temp_dir().'/uc006-http-'.bin2hex(random_bytes(6));
mkdir($tmp.'/app/ajax/alumnes',0700,true);
foreach(['EnrollmentCancellationEndpoint.php','EnrollmentCancellationWorkflow.php','LegacyInvoiceMutationAuthorization.php','SifAuthenticatedActor.php'] as $f)copy($root.'/app/'.$f,$tmp.'/app/'.$f);
foreach(['sifBaixa.php','confirmacioBaixaSif_DonarBaixa.php'] as $f)copy($root.'/app/ajax/alumnes/'.$f,$tmp.'/app/ajax/alumnes/'.$f);
file_put_contents($tmp.'/app/LegacyInvoiceReadContext.php', <<<'STUB'
<?php
class LegacyInvoiceReadContext {
 public static function open(string $p):array {
  session_start();if(!($_SESSION['auth']??false))throw new RuntimeException('Unauthenticated',401);
  return [new class {
   public function getUsuari():string{return 'server-actor';}
   public function getRols():array{return ['GESTIO'];}
   public function tePermisVisualitzacio(string $r):bool{return $_SESSION['edit']??false;}
  },new class{public function consultaRolsEdiicio(string $p):string{return 'GESTIO';}}];
 }
 public static function persist($u,$i):void{}
}
STUB);
file_put_contents($tmp.'/app/EnrollmentCancellationRuntime.php', <<<'STUB'
<?php
class EnrollmentCancellationRuntime {
 public static function transitionalEnabled():bool{return $_SESSION['transitional']??false;}
 public static function academic():object{return new class {
  public function assertEligible(int $i):void{if($i===999)throw new RuntimeException('USOC entity',409);}
  public function complete(...$a):array{throw new RuntimeException('Academic writer must not run',500);}
 };}
}
STUB);
file_put_contents($tmp.'/app/SifInternalApiClient.php', <<<'STUB'
<?php
class SifInternalApiClient {
 public function manageEnrollmentCancellation(string $a,array $r,array $p):array {
  if($a!=='server-actor'||$r!==['GESTIO'])throw new RuntimeException('Wrong actor',500);
  if($p['action']==='status'){
   if(!isset($_SESSION['case']))return ['ok'=>false,'_http_status'=>404];
   return ['ok'=>true,'case'=>$_SESSION['case'],'_http_status'=>200];
  }
  if($p['action']==='preview'){
   $_SESSION['case']=['request_id'=>$p['request_id'],'enrollment_id'=>$p['id_insc'],'state'=>'DECISION_REQUIRED'];
   return ['ok'=>true,'request_id'=>$p['request_id'],'state'=>'DECISION_REQUIRED','snapshot'=>['available_funds'=>'0.00'],'_http_status'=>200];
  }
  return ['ok'=>false,'error'=>'Review required','_http_status'=>409];
 }
}
STUB);
file_put_contents($tmp.'/app/login.php', <<<'STUB'
<?php
session_start();$_SESSION=['auth'=>true,'transitional'=>isset($_GET['transitional']),'edit'=>($_GET['edit']??'1')==='1','csrf_alumnes_lifecycle'=>str_repeat('a',64)];
header('Content-Type: application/json');echo '{"ok":true}';
STUB);
$s=stream_socket_server('tcp://127.0.0.1:0');$address=stream_socket_get_name($s,false);fclose($s);
$env=array_merge(getenv(),['SIF_ENROLLMENT_CANCELLATION_UI_ENABLED'=>'1','INTRANET_ALLOWED_ORIGINS'=>'http://'.$address]);
$process=proc_open([PHP_BINARY,'-d','session.save_path='.$tmp,'-S',$address,'-t',$tmp.'/app'],[0=>['pipe','r'],1=>['file',$tmp.'/server.log','a'],2=>['file',$tmp.'/server.log','a']],$pipes,null,$env);
if(!is_resource($process))throw new RuntimeException('Server unavailable');fclose($pipes[0]);$pass=0;
try {
 $ready=false;
 for($i=0;$i<100;$i++){$s=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($s){fclose($s);$ready=true;break;}usleep(20000);}
 if(!$ready)throw new RuntimeException('Server did not start');
 $cookie='';
 $send=static function(string $path,string $method,array|string $body=[],array $override=[],bool $session=true)use($address,&$cookie):array {
  $headers=array_replace(['Content-Type'=>'application/json','Origin'=>'http://'.$address,'X-Requested-With'=>'XMLHttpRequest','X-CSRF-Token'=>str_repeat('a',64)],$override);
  if($session&&$cookie!=='')$headers['Cookie']=$cookie;
  $lines=[];foreach($headers as $k=>$v)if($v!==null)$lines[]=$k.': '.$v;
  $context=stream_context_create(['http'=>['method'=>$method,'ignore_errors'=>true,'timeout'=>5,'header'=>implode("\r\n",$lines),'content'=>is_string($body)?$body:json_encode($body)]]);
  $raw=file_get_contents('http://'.$address.$path,false,$context);
  foreach($http_response_header as $line)if(preg_match('/^Set-Cookie: ([^;]+)/i',$line,$m))$cookie=$m[1];
  preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);
  return [(int)$m[1],json_decode($raw,true,512,JSON_THROW_ON_ERROR)];
 };
 $check=static function(int $expected,array $response)use(&$pass):void{if($response[0]!==$expected)throw new RuntimeException('Expected '.$expected.', got '.json_encode($response));++$pass;};
 foreach(['sifBaixa.php','confirmacioBaixaSif_DonarBaixa.php'] as $f){
  $check(405,$send('/ajax/alumnes/'.$f,'GET'));
  $check(401,$send('/ajax/alumnes/'.$f,'POST',[],[],false));
 }
 $check(200,$send('/login.php','GET'));$path='/ajax/alumnes/sifBaixa.php';$payload=['action'=>'preview','id_insc'=>10];
 foreach([['X-CSRF-Token'=>null],['X-CSRF-Token'=>str_repeat('b',64)],['Origin'=>'https://foreign.test'],['Origin'=>null],['X-Requested-With'=>null]]as$h)$check(403,$send($path,'POST',$payload,$h));
 $check(415,$send($path,'POST',$payload,['Content-Type'=>'text/plain']));
 $check(400,$send($path,'POST','{bad json'));
 foreach(['request_id'=>'invented','actor_id'=>'invented','roles'=>['ADMIN']]as$k=>$v)$check(422,$send($path,'POST',$payload+[$k=>$v]));
 $check(409,$send($path,'POST',['action'=>'execute','id_insc'=>10,'decision'=>[]]));
 $check(409,$send($path,'POST',['action'=>'preview','id_insc'=>999]));
 $r=$send($path,'POST',$payload);$check(200,$r);$request=$r[1]['request_id'];
 $again=$send($path,'POST',$payload);$check(200,$again);
 if($again[1]['request_id']!==$request||!str_starts_with($request,'CANCEL-'))throw new RuntimeException('Request was not retained');++$pass;
 $check(409,$send('/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php','POST',['id_insc'=>10,'motiu'=>'Reason']));
 $check(200,$send('/login.php?edit=0','GET'));$check(403,$send($path,'POST',$payload));
 // The transitional modal owns the operation, including recovery.
 $check(200,$send('/login.php?transitional=1','GET'));
 $check(409,$send($path,'POST',$payload));
 $check(409,$send('/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php','POST',['id_insc'=>10,'motiu'=>'Reason']));
 $check(403,$send($path,'POST',$payload,['X-CSRF-Token'=>null]));
 echo "UC006 endpoint HTTP: {$pass} PASS / 0 FAIL\n";
} finally {
 proc_terminate($process);proc_close($process);
 $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($files as $f)$f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());rmdir($tmp);
}
