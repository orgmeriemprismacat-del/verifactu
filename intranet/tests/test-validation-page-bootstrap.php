<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

// The actual page, apartats guard, runtime gates, token producers, table view
// and portal renderer run in child PHP processes. Only session/DB IO and the
// surrounding shell's data are synthetic. No service or live database is used.
$root = getenv('INTRA_VALIDATION_PAGE_SOURCE_ROOT') ?: dirname(__DIR__);
$temp = sys_get_temp_dir() . '/validation-page-' . bin2hex(random_bytes(8));
foreach (['app/pages','app/inc','public/css','public/js','public/assets/css','sessions'] as $directory) {
    mkdir($temp . '/' . $directory,0700,true);
}
$files = ['app/pages/alumnes-validar-descomptes.php','app/pages/alumnes-validar-descomptes-alternatiu.php','app/Text.php','app/Usuari.php',
    'app/SifAuthenticatedActor.php','app/IntranetDiscountSectionAccess.php',
    'app/DiscountValidationQueueReader.php','app/UC116SecretaryAccess.php',
    'app/UC020bSecretaryEvidenceGate.php','app/IntranetRuntimeEnvironment.php',
    'app/DiscountValidationAvailability.php','app/NoviceSecretaryRuntimeGate.php','app/UC019SecretaryAccess.php',
    'app/IntranetDevAllowedAccount.php','app/IntranetDevAccess.php',
    'app/IntranetDiscountValidationView.php','app/IntranetDiscountValidationAlternativeView.php',
    'public/js/validar-descomptes-taules.js'];
foreach ($files as $file) {
    if (!copy($root . '/' . $file,$temp . '/' . $file)) throw new RuntimeException('Missing source '.$file);
}
foreach (['css/intra-dev-access.css','assets/css/general.min.css','assets/css/home-topics.css',
    'css/perfil-info.css','css/table.css','css/table-responsive.css',
    'css/alumnes-validar-descomptes.css','css/validar-descomptes-taules.css','css/validar-descomptes-alternatiu.css'] as $file) {
    file_put_contents($temp.'/public/'.$file,'/* Fixture bytes used only for the real asset hash operation. */');
}
file_put_contents($temp.'/app/ConnexioIntranet.php', <<<'STUB'
<?php
final class ValidationFixtureMysqli extends mysqli { public function __construct() {} }
final class ValidationFixtureStatement {
    public int $num_rows;
    private array $outputs=[];
    public function __construct() { $this->num_rows=$GLOBALS['fixture']['policy_rows']; }
    public function bind_param(string $types,mixed &$route): bool {
        if ($route!=='/alumnes/validar-descomptes/') throw new RuntimeException('Forbidden authorization fallback');
        $GLOBALS['trace']['acl_routes'][]=$route; return true;
    }
    public function execute(): bool { return true; }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &$read,mixed &$write): bool { $this->outputs=[&$read,&$write];return true; }
    public function fetch(): bool {
        [$this->outputs[0],$this->outputs[1]]=[$GLOBALS['fixture']['read_acl'],$GLOBALS['fixture']['write_acl']];return true;
    }
}
final class ConnexioIntranet {
    public ?mysqli $connexio=null;
    public function connectarBD(): void { ++$GLOBALS['trace']['connections'];$this->connexio=new ValidationFixtureMysqli(); }
    public function prepare(string $sql): ValidationFixtureStatement {
        if ($sql!=='SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2') {
            ++$GLOBALS['trace']['unexpected_data_reads'];throw new RuntimeException('Unexpected data query');
        }
        return new ValidationFixtureStatement();
    }
    public function closeStmt(): void {}
    public function desconectarBD(): void { ++$GLOBALS['trace']['closed']; }
}
STUB);
file_put_contents($temp.'/app/ConnexioWeb.php', <<<'STUB'
<?php
final class ConnexioWeb {
    public function connectarBD(): void {
        ++$GLOBALS['trace']['unexpected_data_reads'];throw new RuntimeException('Bootstrap must not enumerate WEB rows');
    }
}
STUB);
file_put_contents($temp.'/app/inc/comprovarSessio.php', <<<'STUB'
<?php
++ $GLOBALS['trace']['bootstraps'];
$configOk=$GLOBALS['fixture']['session_rechecked'];
require_once dirname(__DIR__).'/ConnexioWeb.php';
STUB);
file_put_contents($temp.'/app/IntranetDevHome.php', <<<'STUB'
<?php
final class IntranetDevHome {
    public static function render(ConnexioIntranet $db,object $user,string $roles,string $csrf,mixed $manager,array $page): string {
        ++$GLOBALS['trace']['shell_calls'];
        $GLOBALS['trace']['shell_route']=$page['route'];
        return '<main id="fixture-shell">'.$page['content'].'</main>';
    }
}
STUB);
file_put_contents($temp.'/runner.php', <<<'RUNNER'
<?php
declare(strict_types=1);
$fixture=json_decode($argv[1],true,16,JSON_THROW_ON_ERROR);
$trace=['bootstraps'=>0,'connections'=>0,'closed'=>0,'acl_routes'=>[],
    'shell_calls'=>0,'shell_route'=>null,'unexpected_data_reads'=>0];
foreach (['INTRA_RUNTIME_SECRETS_FILE','INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED',
    'SIF_UC116_SECRETARY_DEV_ENABLED','SIF_UC020B_SECRETARIA_DEV_ENABLED',
    'SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED','SIF_UC019_SECRETARIA_DEV_ENABLED',
    'SIF_NOVICE_SECRETARY_DECISION_ENABLED','SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED',
    'SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED'] as $key) putenv($key);
putenv('SIF_ENV='.$fixture['environment']);
// Deliberately incompatible historical role maps must not replace apartats.
putenv('SIF_USOC_MANAGE_ROLES=UNRELATED');
putenv('SIF_UC116_SECRETARY_ROLES=UNRELATED');
putenv('SIF_UC020B_SECRETARIA_ACTION_ROLES_JSON={}');
foreach ($fixture['flags'] as $key=>$value) putenv($key.'='.$value);
ini_set('error_log',__DIR__.'/expected-errors.log');
session_save_path(__DIR__.'/sessions');
require __DIR__.'/app/Text.php';require __DIR__.'/app/Usuari.php';
if ($fixture['session_active']) session_start();
$user=new Usuari();$user->setUsuari('validation-bootstrap-fixture');
(new ReflectionProperty(Usuari::class,'rols'))->setValue($user,$fixture['roles']);
$_SESSION=['usuari'=>$fixture['corrupt_session']?'invalid serialized principal':serialize($user),
    'dev_csrf'=>str_repeat('d',64)];
$_SERVER=['REQUEST_METHOD'=>$fixture['method'],'HTTP_HOST'=>'intranet-dev.prisma.cat',
    'DOCUMENT_ROOT'=>__DIR__.'/public','REQUEST_URI'=>'/alumnes/validar-descomptes/','HTTPS'=>'on'];
$_GET=[];$_POST=[];http_response_code(200);
ob_start();
register_shutdown_function(static function(): void {
    $html=(string)ob_get_clean();
    $tokens=[];
    foreach (['csrf_validacio_pendents','csrf_validar_descomptes','csrf_validar_docent_novell',
        'csrf_uc116_sensitive','csrf_uc020b_evidence'] as $key) $tokens[$key]=$_SESSION[$key]??null;
    echo json_encode(['status'=>http_response_code(),'html'=>$html,'trace'=>$GLOBALS['trace'],
        'tokens'=>$tokens,'session_actor'=>$_SESSION['usuari']??null],JSON_THROW_ON_ERROR);
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
});
require __DIR__.'/app/pages/'.(!empty($fixture['alternative'])
    ? 'alumnes-validar-descomptes-alternatiu.php' : 'alumnes-validar-descomptes.php');
RUNNER);

$passed=0;
$check=static function(bool $condition,string $label) use(&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL: '.$label);++$passed;
};
$run=static function(array $overrides=[]) use($temp): array {
    $fixture=array_replace(['method'=>'GET','session_active'=>true,'session_rechecked'=>true,
        'corrupt_session'=>false,'roles'=>['2'],'read_acl'=>'2','write_acl'=>'3',
        'policy_rows'=>1,'environment'=>'development','flags'=>[]],$overrides);
    $process=proc_open([PHP_BINARY,'-d','display_errors=stderr',$temp.'/runner.php',json_encode($fixture,JSON_THROW_ON_ERROR)],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start PHP fixture');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($process);
    if ($status!==0 || $errors!=='') throw new RuntimeException('PHP bootstrap fixture failed: '.$errors);
    return json_decode($output,true,32,JSON_THROW_ON_ERROR);
};
$assertPage=static function(array $result,bool $write,bool $documentRead,bool $documentWrite,string $label,bool $alternative=false) use($check): void {
    $html=$result['html'];
    $check($result['status']===200,$label.': authorized page renders');
    $check(substr_count($html,'data-validation-kind=')===2
        &&str_contains($html,'id="inscripcions_recent_titulat"')&&str_contains($html,'id="inscripcions"'),
        $label.': both pending tables');
    $check(str_contains($html,'data-can-write="'.($write?'1':'0').'"')
        &&str_contains($html,'data-documentary-read="'.($documentRead?'1':'0').'"')
        &&str_contains($html,'data-documentary-write="'.($documentWrite?'1':'0').'"'),$label.': exact READ/WRITE/runtime attributes');
    $check(!str_contains($html,'uc116-historic-list')&&!str_contains($html,'uc116-descompte-consulta.js')
        &&!str_contains($html,'uc019-secretaria.js')&&!str_contains($html,'uc111-secretaria.js'),
        $label.': history and superseded controllers are absent');
    $check(str_contains($html,'/js/validar-descomptes-taules.js?v='),$label.': actual table controller is loaded');
    $check(count(array_filter($result['tokens'],static fn($token): bool=>is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)===1))===5
        &&count(array_unique($result['tokens']))===5,$label.': five independent valid CSRF tokens exist');
    foreach ($result['tokens'] as $token) {
        $check(str_contains($html,'content="'.$token.'"'),$label.': token reaches real portal HTML');
    }
    $trace=$result['trace'];
    $route=$alternative ? '/alumnes/validar-descomptes-alternatiu/' : '/alumnes/validar-descomptes/';
    $check($trace['bootstraps']===1&&$trace['shell_calls']===1
        &&$trace['shell_route']===$route&&$trace['unexpected_data_reads']===0,
        $label.': canonical bootstrap/shell without WEB/SIF data access');
    $check($trace['acl_routes']===['/alumnes/validar-descomptes/','/alumnes/validar-descomptes/']
        &&$trace['connections']===$trace['closed'],$label.': only current apartats READ/WRITE and closed connections');
};

try {
    $assertPage($run(),false,false,false,'READ with every service OFF');
    $assertPage($run(['write_acl'=>'2']),true,false,false,'WRITE with every service OFF');
    $enabled=['SIF_UC116_SECRETARY_DEV_ENABLED'=>'1','SIF_UC020B_SECRETARIA_DEV_ENABLED'=>'1',
        'SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED'=>'1'];
    $assertPage($run(['flags'=>$enabled]),false,true,false,'READ with documentary services ON');
    $assertPage($run(['write_acl'=>'2','flags'=>$enabled]),true,true,true,'WRITE with documentary services ON');
    foreach (['GET'=>302,'POST'=>405] as $method=>$expected) {
        $retired=$run(['alternative'=>true,'method'=>$method,'flags'=>$enabled]);
        $trace=$retired['trace'];
        $check($retired['status']===$expected&&$retired['html']===''
            &&$trace['bootstraps']===0&&$trace['shell_calls']===0
            &&$trace['acl_routes']===[]&&$trace['unexpected_data_reads']===0
            &&count(array_filter($retired['tokens'],static fn($token): bool=>$token!==null))===0,
            'retired alternative '.$method.' is redirect or denial without rendering private data');
    }
    $enabled['SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED']='0';
    $assertPage($run(['write_acl'=>'2','flags'=>$enabled]),true,true,false,'projection OFF does not remove document READ');
    $assertPage($run(['write_acl'=>'2','environment'=>'production','flags'=>$enabled]),true,false,false,'documentary gates remain DEV only');

    foreach ([
        ['method'=>'POST','expected'=>405,'bootstrap'=>0,'acl'=>0],
        ['session_rechecked'=>false,'expected'=>401,'bootstrap'=>1,'acl'=>0],
        ['session_active'=>false,'expected'=>401,'bootstrap'=>1,'acl'=>0],
        ['corrupt_session'=>true,'expected'=>401,'bootstrap'=>1,'acl'=>0],
        ['read_acl'=>'3','write_acl'=>'2','expected'=>403,'bootstrap'=>1,'acl'=>1],
        ['policy_rows'=>0,'expected'=>403,'bootstrap'=>1,'acl'=>1],
        ['policy_rows'=>2,'expected'=>403,'bootstrap'=>1,'acl'=>1],
    ] as $case) {
        $result=$run($case);$trace=$result['trace'];
        $check($result['status']===$case['expected'],'expected denial '.$case['expected']);
        $check($trace['bootstraps']===$case['bootstrap']&&count($trace['acl_routes'])===$case['acl']
            &&$trace['shell_calls']===0&&$trace['unexpected_data_reads']===0,
            'denial precedes data/shell and never falls back to a different authorizer');
        $check(!str_contains($result['html'],'data-validation-kind=')
            &&count(array_filter($result['tokens'],static fn($token): bool=>$token!==null))===0,
            'denial exposes neither queue markup nor new action tokens');
    }
} finally {
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $entry) $entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($temp);
}
echo 'PASS '.$passed." real validation page bootstrap assertions (synthetic session/DB/shell IO; no live services)\n";
