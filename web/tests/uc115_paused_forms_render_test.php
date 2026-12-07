<?php
declare(strict_types=1);
/** Real legacy renderers; synthetic params/course metadata only. No DB/HTTP/SMTP. */
error_reporting(E_ALL & ~E_DEPRECATED);
set_error_handler(static function(int $type,string $message): bool { if ($type===E_DEPRECATED) return true; throw new RuntimeException($message); });
putenv('SIF_ENV=development');
$web=dirname(__DIR__);
set_include_path($web.PATH_SEPARATOR.get_include_path());
require_once $web.'/Text.php';
require_once $web.'/Numero.php';
require_once $web.'/Edicio.php';
require_once $web.'/EdicioPack.php';
final class FakeParamsStatement {
 public function bind_param(string $types,&...$args):void {}
 public function execute():void {}
 public function bind_result(&...$args):void {}
 public function store_result():void {}
 public function num_rows():int {return $GLOBALS['paramsEnabled']?1:0;}
}
final class ConnexioBBDDSTMT {
 public function connectarBD():void {}
 public function prepare(string $query):FakeParamsStatement {if (!str_contains($query,'FROM params')) throw new RuntimeException('Unexpected query'); return new FakeParamsStatement();}
 public function closeStmt():void {}
 public function desconectarBD():void {}
}
final class FakeCourse {
 public function obtenirCodi():Text{return new Text('SYNTHETIC');}
 public function obtenirUrl():object{return new class{public function obtenirLink():string{return '/cursos/synthetic';}};}
}
final class FakeInfo {public function obtenirTitol():Text{return new Text('Synthetic course');}}
function edition(string $class):object {
 $ref=new ReflectionClass($class);$obj=$ref->newInstanceWithoutConstructor();
 $props=['datai'=>new Text('2026-11-01'),'dataf'=>new Text('2026-11-30'),'curs_escolar'=>new Text('2026/27'),'codi_gtaf'=>new Text('SYNTHETIC'),'data_res'=>null,'any'=>new Numero(2026),'mes'=>new Text('11'),'hores'=>new Numero(30),'estat'=>new Text('T'),'curs'=>new FakeCourse()];
 if($class==='Edicio')$props['tipusCurs']=new Text('S');
 if($class==='EdicioPack')$props['info']=new FakeInfo();
 foreach($props as $key=>$value){if($ref->hasProperty($key))$ref->getProperty($key)->setValue($obj,$value);else$obj->$key=$value;}
 return $obj;
}
$checks=0;$cases=[];
foreach([false,true] as $enabled){
 $GLOBALS['paramsEnabled']=$enabled;
 foreach([['Edicio','mostrarEdicioInfo'],['Edicio','mostrarEdicioInfoMixt'],['EdicioPack','mostrarEdicioInfo']] as [$class,$method]){
  $obj=edition($class);$out=$class==='Edicio'?$obj->$method('synthetic'):$obj->$method();
  if(str_contains($out,'llista-espera-indisponible')!==$enabled)throw new RuntimeException('Notice condition drift');$checks++;
  if(preg_match('/<(?:input|button|form)\b|modalLlista|data-toggle/s',$out))throw new RuntimeException('Interactive waitlist remains');$checks++;
  if($enabled&&!str_contains($out,"La llista d'espera no està disponible temporalment."))throw new RuntimeException('Missing honest notice');$checks++;
  if(!str_contains($out,$method==='mostrarEdicioInfoMixt'?'Inscripcions tancades!':'Edició completa!'))throw new RuntimeException('Closed edition state lost');$checks++;
  $cases[]=['class'=>$class,'method'=>$method,'paramsEnabled'=>$enabled,'html'=>$out];
 }
}
echo json_encode(['suite'=>'independent actual PHP closed-edition render','scope'=>'actual Edicio/EdicioPack/Text/Date/Numero; synthetic params statement/course metadata; no database, HTTP or SMTP','cases'=>count($cases),'checks'=>$checks,'result'=>'PASS'],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT),"\n";
