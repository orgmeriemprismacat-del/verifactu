<?php
declare(strict_types=1);

/** Real shared DEV session verifier and bootstrap with synthetic SQL readers.
 * No hosting, secrets, real account/password, or external database access.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

final class FixtureState {
    public static string $key = 'fixture-encryption-key';
    public static string $credential = '';
    public static int $id = 17;
    public static string $roles = '78';
    public static int $queries = 0;
    public static string $uuid = '00000000-0000-4000-8000-000000000001';
}
class FixtureStatement {
    public int $num_rows = 0;
    private array $rows = [];
    private mixed $bound = null;
    private array $outputs = [];
    public function __construct(private string $sql) {}
    public function bind_param(string $type, mixed &$value): bool { $this->bound =& $value; return true; }
    public function execute(): bool {
        ++FixtureState::$queries;
        $this->rows = match (true) {
            str_contains($this->sql,'DATABASE()') => [['intra_dev',FixtureState::$uuid]],
            str_contains($this->sql,'SELECT ID,USUARI,NOM,COGNOMS') => $this->bound === 'meriem_developer'
                ? [[FixtureState::$id,'meriem_developer','Nom','Fixture']] : [],
            str_contains($this->sql,'SELECT VALOR FROM params') => $this->bound === 'keyEncriptar' ? [[FixtureState::$key]] : [],
            str_contains($this->sql,'SELECT ROLS_VISUALITZAR FROM apartats') => $this->bound === '/alumnes/factura/' ? [['78']] : [],
            str_contains($this->sql,'SELECT PASSWORD, ROLS, MENU_EXT') => $this->bound === 'meriem_developer'
                ? [[FixtureState::$credential,FixtureState::$roles,'menu']] : [],
            default => throw new RuntimeException('Unexpected fixture SQL'),
        };
        return true;
    }
    public function store_result(): bool { $this->num_rows = count($this->rows); return true; }
    public function bind_result(&...$outputs): bool { foreach ($outputs as $i=>&$v) $this->outputs[$i] =& $v; return true; }
    public function fetch(): bool {
        if ($this->rows === []) return false;
        foreach (array_shift($this->rows) as $i=>$v) $this->outputs[$i] = $v;
        return true;
    }
}
class InvoiceReadDatabaseConnection {
    public function connectarBD(): void {}
    public function prepare(string $sql): FixtureStatement { return new FixtureStatement($sql); }
    public function closeStmt(): void {}
    public function desconectarBD(): void {}
}
class ConnexioIntranet extends InvoiceReadDatabaseConnection {}
class ConnexioWeb extends InvoiceReadDatabaseConnection {}
class IntranetRuntimeEnvironment { public static function load(): bool { return true; } }
// Rendering itself is out of scope; exercise actual context and actual ACL
// against a view stub that records the authenticated serialized principal.
class Intranet {
    public string $route = '';
    public function __construct(public string $principal) {}
    public function setUrl(string $route): void { $this->route=$route; }
}

$source = dirname(__DIR__);
$root = sys_get_temp_dir().'/fac044-dev-session-'.bin2hex(random_bytes(6));
$cwd = getcwd();
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
};
$fixtureFiles=['IntranetDevAccess.php','IntranetDevAllowedAccount.php','SifAuthenticatedActor.php','Text.php','Usuari.php','inc/comprovarSessio.php','LegacyInvoiceReadContext.php','LegacyInvoiceReadAuthorization.php','PendingRefundRoute.php'];
foreach (['app/inc','public/sessions','private/config'] as $directory) mkdir($root.'/'.$directory,0700,true);
foreach ($fixtureFiles as $file) copy($source.'/app/'.$file,$root.'/app/'.$file);
foreach (['ConnexioIntranet.php','ConnexioWeb.php','IntranetRuntimeEnvironment.php','Intranet.php'] as $file) file_put_contents($root.'/app/'.$file,"<?php\n");
file_put_contents($root.'/public/index.php',"<?php\n");
file_put_contents($root.'/public/gestio-devolucions.php',"<?php\n");
$scope = ['format'=>'PRISMA_INTRA_DEV_ACCESS_V2','account_id'=>17,'username'=>'meriem_developer',
    'server_uuid'=>FixtureState::$uuid,'operator_sha256'=>str_repeat('a',64),'setup_expires_at'=>0,'files'=>[]];
file_put_contents($root.'/private/config/intra-dev-access.json',json_encode($scope,JSON_THROW_ON_ERROR));
foreach (['SIF_ENV'=>'development','SIF_LEGACY_INTRANET_DB_DSN'=>'fixture','SIF_LEGACY_INTRANET_DB_USER'=>'fixture',
    'SIF_LEGACY_INTRANET_DB_PASSWORD'=>'fixture'] as $key=>$value) putenv($key.'='.$value);
putenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED');
require $root.'/app/IntranetDevAccess.php';
require $root.'/app/Text.php';
require $root.'/app/Usuari.php';

try {
    chdir($root.'/public');
    // Simulate the hosting hazard: identical relative storage must resolve
    // under public/ for the home and the FAC044 gateway, not the private root.
    ini_set('session.save_path','sessions');
    $_SERVER['HTTP_HOST']='intranet-dev.prisma.cat';
    $_SERVER['HTTPS']='on';
    $_SERVER['SERVER_PORT']='443';
    $_SERVER['DOCUMENT_ROOT']=$root.'/public';
    $_SERVER['SCRIPT_FILENAME']=$root.'/public/index.php';
    $_SERVER['REQUEST_URI']='/';
    $_SERVER['REQUEST_METHOD']='GET';

    $start = new ReflectionMethod(IntranetDevAccess::class,'session');
    $start->invoke(null);
    $iv=random_bytes(16);
    $cipher=openssl_encrypt('fixture-password','AES-128-CBC',FixtureState::$key,OPENSSL_RAW_DATA,$iv);
    FixtureState::$credential=base64_encode($iv.hash_hmac('sha256',$cipher,FixtureState::$key,true).$cipher);
    $user=new Usuari();
    $user->setUsuari('meriem_developer');
    $user->setHashPass(FixtureState::$credential);
    $user->setRols('999'); // stale grant must be removed by the common bootstrap
    $initial=serialize($user);
    $_SESSION['usuari']=$initial; $_SESSION['dev_seen_at']=time();
    $id=session_id();
    $stage=''; $status=0; $error=null;
    $validate=new ReflectionMethod(IntranetDevAccess::class,'currentSession');
    $home=$validate->invokeArgs(null,[$scope,&$stage,&$status,&$error]);
    $check($status===200 && $home['user']->getRols()===['78'],'home revalidates exact credential/current roles');
    $check($home['operator_name']==='Nom Fixture','operator name comes from current row');
    session_write_close();

    // A generic legacy gateway changes cwd before authentication. Resolve the
    // same relative configuration again as a fresh PHP request would.
    mkdir($root.'/sessions',0700);
    chdir($root);
    session_id($id);
    ini_set('session.save_path','sessions');
    $_SERVER['SCRIPT_FILENAME']=$root.'/public/index.php';
    $_SERVER['REQUEST_URI']='/comunicats/servei-atencio/';
    FixtureState::$roles='8|78';
    $general = static function () use ($root): array {
        $callerRoot = $root;
        require $root.'/app/inc/comprovarSessio.php';
        if ($root !== $callerRoot) throw new RuntimeException('Session bootstrap changed caller root');
        return [$configOk,$intraSessionStage,$intraSessionFailureStatus,$intraSessionDevIdentity];
    };
    [$ok,$generalStage,$generalStatus,$identity]=$general();
    $check($ok && $generalStage==='SESSION_OK' && $generalStatus===200 && session_id()===$id, 'private cwd opens the home session');
    $check(session_save_path()===$root.'/public/sessions', 'relative storage is pinned to the login directory');
    $live=unserialize($_SESSION['usuari'],['allowed_classes'=>['Usuari','Text']]);
    $check($live->getRols()===['8','78'] && $identity['operator_name']==='Nom Fixture', 'generic route uses live roles and verified identity');
    $check(!isset($_SESSION['intranet']), 'legacy view object is not an authentication prerequisite');
    require $root.'/app/LegacyInvoiceReadContext.php';
    [$reader,$context]=LegacyInvoiceReadContext::open();
    $check($reader->getRols()===['8','78'] && $context->route==='/alumnes/factura/', 'direct legacy read rebuilt after actual ACL');
    $check($context->principal===$_SESSION['usuari'], 'legacy read context has the current principal');
    FixtureState::$roles='8';
    try {
        LegacyInvoiceReadContext::open();
        $check(false,'legacy ACL cannot be bypassed');
    } catch (RuntimeException $denied) {
        $check($denied->getCode()===403,'direct legacy read denies revoked route role');
    }
    FixtureState::$roles='78';
    session_write_close();
    chdir($root.'/public');

    // Simulate the second request carrying the same login cookie; do not
    // create a principal from request parameters or bypass session storage.
    $_COOKIE['PRISMA_INTRA_DEV_SESSION']=$id;
    // CLI has no HTTP cookie parser; supply the ID selected by the SAPI.
    session_id($id);
    $_SERVER['SCRIPT_FILENAME']=$root.'/public/gestio-devolucions.php';
    $_SERVER['REQUEST_URI']='/facturacio/gestio-devolucions/';
    $fac=IntranetDevAccess::authenticatePendingRefundPage($stage,$error);
    $check(session_id()===$id && $fac['user']->getRols()===['78'],'FAC044 opens same session and refreshed roles');
    $check($fac['operator_name']==='Nom Fixture','FAC044 mutation operator verified without browser data');
    $check(session_name()==='PRISMA_INTRA_DEV_SESSION','one canonical session cookie');
    $_SERVER['HTTPS']='off'; $_SERVER['SERVER_PORT']='80';
    [$ok,$generalStage,$generalStatus]=$general();
    $check(!$ok && $generalStatus===401 && $generalStage==='SESSION_SCOPE','generic route fails closed without HTTPS');
    $_SERVER['HTTPS']='on'; $_SERVER['SERVER_PORT']='443';

    // Exercise denials via the exact common method, before business ACL/PAY.
    $deny = static function (string $expected, int $expectedStatus) use ($validate,$scope,$check): void {
        $stage='';$status=0;$error=null;
        $result=$validate->invokeArgs(null,[$scope,&$stage,&$status,&$error]);
        $check($result===null && $status===$expectedStatus && $stage===$expected, 'deny '.$expected);
    };
    $_SESSION['dev_seen_at']=time()-1801;$deny('SESSION_EXPIRED',401);
    $_SESSION['dev_seen_at']=time()+100;$deny('SESSION_TIMESTAMP',401);
    $_SESSION['dev_seen_at']=time();
    unset($_SESSION['usuari']);$deny('SESSION_PRINCIPAL_MISSING',401);
    $_SESSION['usuari']='broken';$deny('SESSION_PRINCIPAL_INVALID',401);
    $_SESSION['usuari']=$initial;FixtureState::$id=18;$deny('SESSION_ACCOUNT_MISMATCH',401);
    FixtureState::$id=17;$actual=FixtureState::$credential;FixtureState::$credential='changed';$deny('SESSION_CREDENTIAL_MATCH',401);
    FixtureState::$credential=$actual;
    // The existing role-78 grant is not assumed by auth; roles remain current DB data.
    FixtureState::$roles='8';
    $fresh=$validate->invokeArgs(null,[$scope,&$stage,&$status,&$error]);
    $check($fresh['user']->getRols()===['8'],'revocation reflected, no FAC044 grant minted');
    $page=file_get_contents($source.'/app/pages/gestio-devolucions.php');
    $gateway=file_get_contents($source.'/public/gestio-devolucions.php');
    $check(strpos($page,"getenv('INTRA_PENDING_REFUNDS_DEV') !== '1'") < strpos($page,'authenticatePendingRefundPage('),'gate precedes authentication');
    $check(strpos($page,'authenticatePendingRefundPage(') < strpos($page,'LegacyInvoiceReadAuthorization::assertCanView'),'auth precedes route ACL');
    $check(str_contains($page,"IntranetMutationCsrf::assertValid('pending_refund_cases'") && str_contains($page,"IntranetPaymentLinkAuthorization::assertSameOrigin()"),'CSRF and origin remain mandatory');
    $check(str_contains($gateway,'chdir(__DIR__)') && !str_contains($gateway,'chdir($intranetRoot)'), 'gateway retains login public working directory');
    echo "PASS shared FAC044 DEV authentication: $checks checks (fixture only)\n";
} finally {
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    chdir($cwd);
    $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); }
    rmdir($root);
}
