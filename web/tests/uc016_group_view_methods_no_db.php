<?php
declare(strict_types=1);
/**
 * UC-016: no-DB runtime test of the real WEB view methods using an isolated
 * Template stub. The production class is loaded from the canonical WEB path.
 * This test never reads user data, invokes HTTP, Redsys, SMTP or SIF SQL.
 */
$webRoot=dirname(__DIR__);
require_once $webRoot . '/Numero.php';
require_once $webRoot . '/Text.php';
require_once $webRoot . '/PagamentGrupAutomatic.php';

class UC016FakeEdition {
 public function mostrarEdicio():string {return '1 gener – 2 febrer';}
 public function mostrarEdicioPagamentPack():string {return 'Curs sintètic';}
}
class UC016FakeStatement {
 public static int $rows = 1;
 public static int $courses = 1;
 public int $num_rows;
 public function __construct() { $this->num_rows = self::$rows; }
 public function bind_param(string $type, &$id):bool {
  if($type!=='i')throw new RuntimeException('IDPAG must use integer binding');
  return true;
 }
 public function execute():bool {return true;}
 public function store_result():bool {return true;}
 public function bind_result(&$members, &$courses):bool {
  $members = self::$rows;
  $courses = self::$courses;
  return true;
 }
 public function fetch():?bool {return true;}
}
// Only the already-read GROUP view path uses this SQL stub; no real DB exists.
class ConnexioBBDDSTMT {
 public static bool $rejectPrepare = false;
 public static array $queries = [];
 public function connectarBD():void {}
 public function prepare(string $sql):UC016FakeStatement|false {
  self::$queries[] = $sql;
  return self::$rejectPrepare ? false : new UC016FakeStatement();
 }
 public function closeStmt():void {}
 public function desconectarBD():void {}
}
class UC016FakeTitle {public function obtenirTextHTML():string {return 'Curs de prova';}}
$oldEnvironment=[];
foreach(['SIF_ENV'=>'development','SIF_REDSYS_GROUP_CUTOVER_ENABLED'=>'0','SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED'=>'0'] as $name=>$value){$oldEnvironment[$name]=getenv($name);putenv($name.'='.$value);}
$baseDir=getcwd();$includePath=get_include_path();$temp=sys_get_temp_dir().'/uc016_view_methods_'.bin2hex(random_bytes(8));
if(!mkdir($temp,0700))throw new RuntimeException('Cannot make offline test directory');
$stub=<<<'PHPSTUB'
<?php
class Template {
 public function getTemplate_Web_Formulari_Nom():string{return '<input name="[ID_INPUT]">[NOM_LABEL]<span id="[ID_SPAN_ERRONI]"></span>';}
 public function getTemplate_Web_Formulari_Dni():string{return '<input name="[ID_INPUT]">[NOM_LABEL]';}
 public function getTemplate_Web_Formulari_Fraccionat():string{return '<input name="[ID_INPUT]">[NOM_LABEL]';}
 public function getTemplate_Web_Pagaments_PagamentAmbTargeta($vista,$type,$potsFracc,$frac):string{
  return "<form action='[URL_PAY]' method='post'>[FORM_NOM][FORM_DNI]".($frac?"[INPUT_FRACC]<input type='hidden' id='frac' name='frac' value='1'>":"<input type='hidden' id='frac' name='frac' value='0'>") ."[INPUTS_HIDDEN]<input name='import' value='[PAY_ORIG]'><input name='importPagat' value='[PAY_PAGAT]'></form>";
 }
 public function getTemplate_Pagament_VistaPack($count,$fraction):string{return 'PACK COUNT '.(int)$count.' FRAC '.($fraction?'YES':'NO').' [TITOL_PAGE] [TITOL] [VISTA_PAY] [TEXT_INFO_PACK]';}
 public function getTemplate_Pagament_VistaGrup($count,$fraction,$paid):string{return 'GROUP COUNT '.(int)$count.' FRAC '.($fraction?'YES':'NO').' [TITOL_PAGE] [TITOL] [DADES] [VISTA_PAY] [DATAI_FATAF] [DURADA]';}
}
PHPSTUB;
file_put_contents($temp.'/Template.php',$stub);
$passed=0;
$check=static function(bool $ok,string $label)use(&$passed):void{if(!$ok)throw new RuntimeException('FAIL UC016: '.$label);$passed++;};
$make=static function(array $properties) use ($webRoot):object { $class=new ReflectionClass(PagamentGrupAutomatic::class);$instance=$class->newInstanceWithoutConstructor();foreach($properties as $property=>$value)$class->getProperty($property)->setValue($instance,$value);return $instance;};
$exercise=static function(object $instance,string $method):array {
 $warnings=[];set_error_handler(static function(int $num,string $message)use(&$warnings):bool{$warnings[]=$message;return true;});
 try{$html=(new ReflectionMethod($instance,$method))->invoke($instance,1);}finally{restore_error_handler();}
 return [$html,$warnings];
};
try {
 set_include_path($temp.PATH_SEPARATOR.$includePath);chdir($temp);
 foreach([
 ['G',"490' data-evil='true",'X" onfocus="alert(1)',"a' onmouseover='alert(2)@example.invalid",false],
 ['P','491','12345678Z','contacte@example.invalid',false],
 ['G','492','87654321X','fraccio@example.invalid',true],
 ] as [$kind,$idpag,$dni,$email,$fraction]) {
  $instance=$make(['tipusInsc'=>$kind,'idpag'=>$idpag,'dni'=>new Text($dni),'email'=>new Text($email),'aPagar'=>new Numero('100.00'),'pagament'=>new Numero('20.00'),'fraccInsc'=>$fraction]);
  [$html,$warnings]=$exercise($instance,'__mostrarPagamentTargeta');
  $check($warnings===[],'renderer no warnings '.implode(';',$warnings));
  $check(str_contains($html,'id="nom_cognom_titular_erroni"'),'rendered name error span ID used by JavaScript');
  $check(!str_contains($html,'<span id=""></span>'),'no anonymous span after name substitution');

  foreach(['idPag'=>$idpag,'dniInscrit'=>$dni,'email'=>$email] as $field=>$v){
   $e=htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
   $check(str_contains($html,$e),'escaped attribute '.$field);
  }
  $check(!str_contains($html,"' data-evil='"),'no injected IDPAG field');
  $check(!str_contains($html,'" onfocus="'),'no injected DNI field');
  $check(!str_contains($html,"' onmouseover='"),'no injected email field');
  $check(str_contains($html,"action='https://pay-dev.prisma.cat/efectPagGrupsAuto/'"),'checkout URL on PAY-DEV');
  $check(str_contains($html,"name='import' value='".($fraction?'100.00':'80')."'"),'displayed total vs pending');
  $check(str_contains($html,"name='frac' value='".($fraction?'1':'0')."'"),'installment flag');
  $check(!str_contains($html,'group_checkout_token')&&!str_contains($html,'pack_checkout_token'),'flags remain OFF');
 }
 foreach([
 ['P',false,1,'PACK COUNT 1 FRAC NO'],['P',true,2,'PACK COUNT 2 FRAC YES'],['G',false,1,'GROUP COUNT 1 FRAC NO']
 ] as [$kind,$fraction,$editions,$expected]){
  $instance=$make(['tipusInsc'=>$kind,'idpag'=>149,'aPagar'=>new Numero('100.00'),'pagament'=>new Numero('100.00'),'titol'=>new UC016FakeTitle(),'hores'=>new Numero(30),'edicions'=>array_fill(0,$editions,new UC016FakeEdition()),'fraccInsc'=>$fraction]);
  [$html,$warnings]=$exercise($instance,'mostrar');
  $check($warnings===[],'main view no warnings '.implode(';',$warnings));
  $check(str_contains($html,$expected),'main view correct count/installment');
  $check(str_contains($html,'pagat en la seva totalitat'),'fully-paid message');
  $check(!str_contains($html,'[VISTA_PAY]'),'no unresolved payment content');
 }
 // The GRUP view may never fabricate a payment page on missing scope.
 $groupFactory=static fn():object => $make(['tipusInsc'=>'G','idpag'=>149,'aPagar'=>new Numero('100.00'),'pagament'=>new Numero('100.00'),'titol'=>new UC016FakeTitle(),'hores'=>new Numero(30),'edicions'=>[new UC016FakeEdition()],'fraccInsc'=>false]);
 UC016FakeStatement::$rows = 0;
 try { $exercise($groupFactory(),'mostrar'); $scopeRejected = false; }
 catch (RuntimeException $e) { $scopeRejected = $e->getMessage() === 'GROUP_VIEW_SCOPE_NOT_FOUND'; }
 $check($scopeRejected,'empty GRUP scope rejected, no payment page');
 UC016FakeStatement::$rows = 2001;
 try { $exercise($groupFactory(),'mostrar'); $oversizeRejected = false; }
 catch (RuntimeException $e) { $oversizeRejected = $e->getMessage() === 'GROUP_VIEW_SCOPE_NOT_FOUND'; }
 $check($oversizeRejected,'single-course GRUP with >2000 participants rejected');
 UC016FakeStatement::$rows = 1;
 $check(
  count(array_filter(ConnexioBBDDSTMT::$queries,
   static fn(string $q):bool => str_contains($q, 'COUNT(DISTINCT') &&
     str_contains($q, 'COUNT(*)') && str_contains($q, "TIPUS_INSC = 'G'"))) >= 1,
  'group member count includes all active GRUP rows independent of course count'
 );
 ConnexioBBDDSTMT::$rejectPrepare = true;
 try { $exercise($groupFactory(),'mostrar'); $queryRejected = false; }
 catch (RuntimeException $e) { $queryRejected = $e->getMessage() === 'GROUP_VIEW_SCOPE_QUERY_UNAVAILABLE'; }
 $check($queryRejected,'failed GRUP scope query rejected, no payment page');
 ConnexioBBDDSTMT::$rejectPrepare = false;
 if (!in_array('--method-only', $argv ?? [], true)) {
 $source=file_get_contents($webRoot.'/PagamentGrupAutomatic.php');
 $check(is_string($source),'main view source available');
 $check(substr_count($source,'->bind_param("i", $idPag);')===3,'three group IDPAG bindings integer');
 $check(str_contains($source,'$stmtAlumne->bind_param("i", $idPag);'),'PACK summary IDPAG integer');
 $check(str_contains($source,'$stmtInscAlumne->bind_param("i", $idPag);'),'PACK member IDPAG integer');
 }
 echo "PASS UC016 source WEB view methods: $passed assertions, fake Template and DB, no actual HTTP/DB\n";
} finally {
 set_include_path($includePath);if($baseDir!==false)chdir($baseDir);
 foreach($oldEnvironment as $name=>$value)putenv($value===false?$name:$name.'='.$value);
 if(is_file($temp.'/Template.php'))unlink($temp.'/Template.php');if(is_dir($temp))rmdir($temp);
}
