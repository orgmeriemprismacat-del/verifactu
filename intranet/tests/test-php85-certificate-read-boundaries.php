<?php
// CLI only, no live database, mail, or configuration.
if (PHP_SAPI !== 'cli') { exit(2); }
error_reporting(E_ALL);
set_error_handler(static function ($s,$m,$f,$l) { throw new ErrorException($m,0,$s,$f,$l); });
require_once __DIR__.'/../app/IntranetCertificateReadGuard.php';
$n=0;
function checkCertBoundary(bool $ok, string $label): void {
    global $n;
    if (!$ok) throw new RuntimeException($label.' case '.($n+1));
    ++$n;
}
foreach ([[0,true],['0.00',true],['80.50',true],[-2,true],[1.5,true],['1e2',true],[null,false],['',false],['80,50',false],['80 EUR',false],[false,false],[[],false],[INF,false],[NAN,false],['1e999',false]] as [$v,$ok]) {
    checkCertBoundary(IntranetCertificateReadGuard::numericAmount($v)===$ok,'Amount');
}
foreach ([['Curs',true],['0',true],[' ',false],[null,false],[[],false],[42,false]] as [$v,$ok]) {
    checkCertBoundary(IntranetCertificateReadGuard::nonEmptyText($v)===$ok,'Text');
}
foreach ([[2026,'01',30,true],['2026',12,'15',true],[2026,1,1.5,true],[null,1,30,false],[2026,0,30,false],[2026,13,30,false],[2026,'x',30,false],['26',1,30,false],['0000',1,30,false],[2026,1,0,false],[2026,1,null,false],[2026,1,'30 hores',false],[2026,1,INF,false]] as [$y,$m,$h,$ok]) {
    checkCertBoundary(IntranetCertificateReadGuard::validEdition($y,$m,$h)===$ok,'Edition');
}
if (in_array('--guard-only',$argv,true)) { echo "PASS $n guard cases\n"; exit(0); }
class CertBoundaryStmt {
    private array $targets=[];
    private int $pos=0;
    public function __construct(private array $spec) {}
    public function bind_param($types,&...$params) { return $this->spec['param'] ?? true; }
    public function execute() { return $this->spec['execute'] ?? true; }
    public function store_result() { return $this->spec['store'] ?? true; }
    public function num_rows() { return $this->spec['count'] ?? count($this->spec['rows']); }
    public function bind_result(&...$targets) { $this->targets=$targets; return $this->spec['bind'] ?? true; }
    public function fetch() {
        if (isset($this->spec['failAt']) && $this->pos===$this->spec['failAt']) return false;
        if ($this->pos>=count($this->spec['rows'])) return null;
        $row=$this->spec['rows'][$this->pos++];
        foreach ($this->targets as $i=>&$target) { $target=$row[$i]; }
        return true;
    }
}
class LegacyConnexioWeb {
    public static array $queue=[];
    public static int $closed=0;
    public static int $disconnected=0;
    private $active=null;
    public function connectarBD() {}
    public function prepare($sql) {
        if ($this->active!==null || !self::$queue) throw new RuntimeException('Unexpected prepare');
        $spec=array_shift(self::$queue);
        if ($spec===false) return false;
        return $this->active=new CertBoundaryStmt($spec);
    }
    public function closeStmt() { if ($this->active!==null) { ++self::$closed; $this->active=null; } }
    public function desconectarBD() { ++self::$disconnected; }
}
function runCertBoundary($object,string $method,array $args,array $queue,int $expectedError,?callable $assertion,int $connections): void {
    LegacyConnexioWeb::$queue=$queue;
    LegacyConnexioWeb::$closed=LegacyConnexioWeb::$disconnected=0;
    try {
        $value=$object->$method(...$args);
        checkCertBoundary($expectedError===0,'Expected error not thrown');
        if ($assertion!==null) checkCertBoundary($assertion($value),'Return value');
    } catch (Exception $e) {
        if ($expectedError===0 || $e->getCode()!==$expectedError) throw $e;
        checkCertBoundary(true,'Expected error');
    }
    checkCertBoundary(LegacyConnexioWeb::$disconnected===$connections,'Disconnect');
}
$course1=['A','Curs A','2026-01-31'];
$course2=['B','Curs B','2026-01-31'];
$student=[42,'A','','ALTA','Nom','Cognoms','test@example.org','','','','80.00','80.00',''];
$unpaid=$student; $unpaid[11]='20.00';
$bad=$student; $bad[11]=null;
foreach (['Intranet.php','IntranetProva.php'] as $i=>$file) {
    $source=file_get_contents(__DIR__.'/../app/'.$file);
    token_get_all($source,TOKEN_PARSE);
    $methods=['mostrarTable_Alumnes_EnviarCertficat','mostrarTable_Alumnes_EnviarCertficat_Curs','__buscarAnyMesEdicioNoHaFinalitzat'];
    $bodies='';
    foreach ($methods as $name) {
        $a=strpos($source,'function '.$name.'(');
        $b=$a===false?false:strpos($source,"\n\t}",$a);
        if ($a===false || $b===false) throw new RuntimeException('Missing method '.$name);
        $body=substr($source,$a,$b+3-$a);
        $require="require_once __DIR__ . '/IntranetCertificateReadGuard.php';";
        checkCertBoundary(substr_count($body,$require)===1,'Known require');
        $bodies.='public '.str_replace($require,'',$body)."\n";
    }
    $class='CertBoundaryCandidate'.$i;
    eval('class '.$class.' { private $consultesBD_Web=["cnsCursosAlumnesCert"=>"courses","cnsCursosAlumnesCertCurs"=>"courses","cnsInfoAlumnesCertif"=>"students","cnsInfoAlumnesCertifAula"=>"students","buscar1EdNoFinaltizada"=>"edition"]; public function obtenirLabel($id,$class,$label){return $label;} '.$bodies.' }');
    $object=new $class();
    foreach (array_slice($methods,0,2) as $method) {
        $args=$method===$methods[0]?[2026,'01',30]:[2026,'01','A','A'];
        runCertBoundary($object,$method,$args,[['rows'=>[$course1,$course2]],['rows'=>[$student]],['rows'=>[]]],0,static fn($h)=>str_contains($h,'enviarCorreusCertificat')&&!str_contains($h,'No existeixen certificats a enviar.'),2);
        runCertBoundary($object,$method,$args,[['rows'=>[$course1]],['rows'=>[$unpaid]]],0,static fn($h)=>str_contains($h,'NO ENVIAR'),2);
        runCertBoundary($object,$method,$args,[['rows'=>[]]],0,static fn($h)=>!str_contains($h,'enviarCorreusCertificat'),2);
        runCertBoundary($object,$method,$args,[['rows'=>[$course1]],['rows'=>[$bad]]],4419,null,2);
        runCertBoundary($object,$method,$args,[['rows'=>[$course1]],['rows'=>[$student],'failAt'=>0]],4419,null,2);
        runCertBoundary($object,$method,$args,[['rows'=>[$course1],'failAt'=>0]],4418,null,2);
        runCertBoundary($object,$method,$args,[false],4418,null,2);
    }
    $method=$methods[2];
    runCertBoundary($object,$method,[],[['rows'=>[[2026,'01',30]]]],0,static fn($v)=>$v==='2026|01|30',1);
    runCertBoundary($object,$method,[],[['rows'=>[]]],0,static fn($v)=>$v==='||',1);
    runCertBoundary($object,$method,[],[['rows'=>[[2026,13,30]]]],4420,null,1);
    runCertBoundary($object,$method,[],[['rows'=>[[2026,'01',30]],'failAt'=>0]],4420,null,1);
    runCertBoundary($object,$method,[],[false],4420,null,1);
}
restore_error_handler();
echo "PASS $n cases (pure guards and exact extracted methods with fake BD)\n";
