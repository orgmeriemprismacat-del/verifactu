<?php
declare(strict_types=1);
/** Run with php -n: actual connectors/bootstrap and synthetic mysqli transport, no DB/network. */
if (extension_loaded('mysqli')) { fwrite(STDERR, "Run with php -n; this test supplies a synthetic mysqli transport.\n"); exit(2); }
final class IdentityFixture {
    public static array $connections = [];
    public static array $queries = [];
    public static string $credential = '';
    public static string $roles = 'REVIEWER';
    public static string $key = 'synthetic-identity-key';
}
class mysqli {
    public int $connect_errno = 0;
    public function __construct(public string $host, public string $user, public string $password, public string $database, public int $port) {
        IdentityFixture::$connections[] = [$host, $database, $port];
    }
    public function set_charset(string $value): bool { if ($value !== 'utf8mb4') throw new RuntimeException('Unexpected charset'); return true; }
    public function prepare(string $sql): mysqli_stmt { return new mysqli_stmt($this->database, $sql); }
    public function close(): void {}
}
class mysqli_stmt {
    public int $num_rows = 0;
    private array $outputs = [];
    private array $row = [];
    private mixed $parameter = null;
    public function __construct(private string $database, private string $sql) {}
    public function bind_param(string $types, mixed &$value): void { $this->parameter =& $value; }
    public function execute(): bool {
        IdentityFixture::$queries[] = [$this->database, $this->sql, $this->parameter];
        $this->row = match (true) {
            str_contains($this->sql, 'FROM params') => [IdentityFixture::$key],
            str_contains($this->sql, 'FROM usuaris') => [IdentityFixture::$credential, IdentityFixture::$roles, 'menu'],
            str_contains($this->sql, 'ROLS_VISUALITZAR') => ['REVIEWER'],
            str_contains($this->sql, 'ROLS_EDITAR') => ['REVIEWER'],
            default => throw new RuntimeException('Unexpected identity SQL'),
        };
        $this->num_rows = 1; return true;
    }
    public function store_result(): void {}
    public function bind_result(&...$outputs): void { foreach ($outputs as $i => &$v) $this->outputs[$i] =& $v; }
    public function fetch(): bool { foreach ($this->row as $i => $value) $this->outputs[$i] = $value; return true; }
    public function close(): void {}
}
$root = dirname(__DIR__);
foreach (['IntranetIdentityEnvironment','InvoiceReadDatabaseConnection','ConnexioWeb','ConnexioIntranet',
    'Uc001ReadChannelGate','Uc076SubsanationConfig','Text','Usuari','LegacyInvoiceReadContext',
    'SifInvoiceReadContext','SifAuthenticatedActor','Uc076SubsanationAccess','LegacyInvoiceMutationAuthorization','Intranet'] as $class) {
    require_once $root . '/' . $class . '.php';
}
$checks = 0; $failures = [];
function check(bool $value, string $message): void { global $checks,$failures; ++$checks; if (!$value) $failures[]=$message; }
function deny(callable $run, string $message, int $status=503): void {
    try { $run(); check(false,$message); } catch (Throwable $error) { check($error->getCode()===$status,$message.': '.$error->getMessage()); }
}
function blob(string $path): string { $bytes=file_get_contents($path);return sha1('blob '.strlen($bytes)."\0".$bytes); }
function profile(string $environment): array {
    global $root;
    $pre=$environment==='preproduction';
    return [
        'SIF_ENV'=>$environment,'SIF_INTRANET_PREPARED_IDENTITY_ENABLED'=>'1',
        'SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256'=>IntranetIdentityEnvironment::sourceDigest(),
        'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB'=>blob($root.'/app/inc/comprovarSessio.php'),
        'SIF_UC001_APPROVED_READ_CONTEXT_BLOB'=>blob($root.'/app/LegacyInvoiceReadContext.php'),
        'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB'=>blob($root.'/app/SifInvoiceReadContext.php'),
        'SIF_LEGACY_DB_DSN'=>'mysql:host=identity.synthetic.invalid;dbname='.($pre?'web_pre':'gestio').';charset=utf8mb4',
        'SIF_LEGACY_DB_USER'=>'synthetic_web_reader','SIF_LEGACY_DB_PASSWORD'=>'synthetic_web_secret',
        'SIF_LEGACY_INTRANET_DB_DSN'=>'mysql:host=identity.synthetic.invalid;dbname='.($pre?'intra_pre':'intranet_prisma').';charset=utf8mb4',
        'SIF_LEGACY_INTRANET_DB_USER'=>'synthetic_intra_reader','SIF_LEGACY_INTRANET_DB_PASSWORD'=>'synthetic_intra_secret',
        'SIF_UC076_INTRANET_ENABLED'=>'1','SIF_UC007_QUERY_ENABLED'=>'1','SIF_UC001_INVOICE_PAGE_ENABLED'=>'1',
        'SIF_INTERNAL_API_URL'=>'https://'.($pre?'pay-pre.prisma.cat':'pay.prisma.cat').'/api/factures/query.php',
        'SIF_INTERNAL_API_SIGNED_PATH'=>'/api/factures/query.php',
        'SIF_INTERNAL_API_KEY_ID'=>'synthetic','SIF_INTERNAL_API_SECRET'=>str_repeat('S',48),
    ];
}
function apply(array $values): void { foreach ($values as $key=>$value) $value===null ? putenv($key) : putenv($key.'='.$value); }
$config=['enabled'=>true,'approval_roles'=>['REVIEWER'],'execution_roles'=>['EXECUTOR'],'reason_codes'=>['SYNTHETIC_RECORD_ERROR']];
$sessionPath=sys_get_temp_dir().'/uc076-identity-'.bin2hex(random_bytes(6));mkdir($sessionPath,0700);
session_save_path($sessionPath);session_id(bin2hex(random_bytes(12)));session_start();
try {
    foreach (['preproduction','production'] as $environment) {
        $base=profile($environment);apply($base);
        putenv('SIF_INTRANET_PREPARED_IDENTITY_ENABLED');
        deny(fn()=>Uc076SubsanationConfig::assertReady($config),$environment.' UC076 flag cannot enable identity channel');
        deny(fn()=>(new ConnexioWeb())->connectarBD(),$environment.' connector blocked before transport');
        apply($base);IntranetIdentityEnvironment::assertPrepared();check(true,$environment.' explicit synthetic profile admitted');
        foreach (['SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256','SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
            'SIF_UC001_APPROVED_READ_CONTEXT_BLOB','SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB'] as $pin) {
            putenv($pin.'=invalid');deny(fn()=>Uc076SubsanationConfig::assertReady($config),$environment.' missing/invalid source pin '.$pin);apply($base);
            putenv($pin.'='.str_repeat('0',$pin==='SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256'?64:40));
            deny(fn()=>IntranetIdentityEnvironment::assertPrepared(),$environment.' changed source pin '.$pin);apply($base);
        }
        foreach (['SIF_LEGACY_DB_DSN'=>'mysql:host=synthetic;dbname=web_dev',
            'SIF_LEGACY_INTRANET_DB_DSN'=>'mysql:host=synthetic;dbname=intra_dev',
            'SIF_LEGACY_DB_USER'=>'','SIF_LEGACY_INTRANET_DB_PASSWORD'=>'',
            'SIF_LEGACY_DB_PASSWORD'=>$base['SIF_LEGACY_INTRANET_DB_PASSWORD']] as $key=>$bad) {
            putenv($key.'='.$bad);$before=count(IdentityFixture::$connections);
            deny(fn()=>(new ConnexioWeb())->connectarBD(),$environment.' invalid pair '.$key);
            check(count(IdentityFixture::$connections)===$before,$environment.' validates entire pair before opening WEB');apply($base);
        }
        foreach (['mysql:host=x;dbname=x;dbname=gestio','mysql:host=x;dbname=gestio;port=0',
            'mysql:host=x;dbname=gestio;unix_socket=/tmp/x','sqlite::memory:'] as $bad) {
            putenv('SIF_LEGACY_DB_DSN='.$bad);deny(fn()=>IntranetIdentityEnvironment::assertPrepared(),$environment.' malformed/foreign DSN rejected');apply($base);
        }
        Uc001ReadChannelGate::assertReady('SIF_UC007_QUERY_ENABLED');
        Uc076SubsanationConfig::assertReady($config);check(true,$environment.' common/native share prepared boundary');
        $host=$environment==='preproduction'?'pay-pre.prisma.cat':'pay.prisma.cat';
        Uc001ReadChannelGate::assertSifTarget('https://'.$host.'/api/factures/query.php','/api/factures/query.php');check(true,$environment.' exact SIF host');
        foreach (['https://pay-dev.prisma.cat/api/factures/query.php','http://'.$host.'/api/factures/query.php',
            'https://'.$host.':8443/api/factures/query.php','https://other.invalid/api/factures/query.php',
            'https://'.$host.'/api/factures/query.php?x=1'] as $target) {
            deny(fn()=>Uc001ReadChannelGate::assertSifTarget($target,'/api/factures/query.php'),$environment.' foreign target rejected');
        }
        if ($environment==='production') {
            putenv('SIF_LEGACY_DB_DSN=mysql:host=synthetic;dbname=web;charset=utf8mb4');
            deny(fn()=>IntranetIdentityEnvironment::assertPrepared(),'future WEB cutover is not silently selected');apply($base);
        }
        // Actual cipher/bootstrap, contexts and role checks; only mysqli wire is synthetic.
        $iv=random_bytes(16);$cipher=openssl_encrypt('synthetic-login-secret','AES-128-CBC',IdentityFixture::$key,OPENSSL_RAW_DATA,$iv);
        IdentityFixture::$credential=base64_encode($iv.hash_hmac('sha256',$cipher,IdentityFixture::$key,true).$cipher);
        IdentityFixture::$roles='REVIEWER';$user=new Usuari();$user->setUsuari('synthetic-reviewer');$user->setHashPass(IdentityFixture::$credential);$user->setRols('STALE_ADMIN');
        $_SESSION['usuari']=serialize($user);
        $intranet=(new ReflectionClass(Intranet::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Intranet::class,'consultesBD_Intra'))->setValue($intranet,['cnsRolsEditarApartat'=>'SELECT ROLS_EDITAR FROM apartats WHERE URL = ?']);
        $_SESSION['intranet']=serialize($intranet);
        [$actor,$roles]=SifInvoiceReadContext::authenticate();
        check($actor==='synthetic-reviewer' && $roles===['REVIEWER'],$environment.' common context refreshes actual session roles');
        [$user,$intranet]=LegacyInvoiceReadContext::open();$access=Uc076SubsanationAccess::resolve($user,$intranet,$config);
        check($access['can_approve'] && !$access['can_execute'],$environment.' actual native access uses refreshed roles and menu');
        $queries=array_slice(IdentityFixture::$queries,-7);
        check(count(array_filter($queries,fn($q)=>str_contains($q[1],'FROM usuaris')))>=1,$environment.' authoritative user reread executed');
        IdentityFixture::$roles='REVOKED';deny(fn()=>SifInvoiceReadContext::authenticate(),$environment.' revoked read permission rejects stale actor',403);
        IdentityFixture::$roles='REVIEWER';IdentityFixture::$credential='rotated';deny(fn()=>LegacyInvoiceReadContext::open(),$environment.' credential rotation invalidates native session',401);
        $connection=new ConnexioIntranet();$connection->connectarBD();deny(fn()=>$connection->prepare('DELETE FROM usuaris'),'writer remains rejected');
        $connection->desconectarBD();
    }
    apply(profile('preproduction'));putenv('SIF_ENV=test');
    deny(fn()=>(new ConnexioWeb())->connectarBD(),'TEST cannot consume PRE database');
    check(count(IdentityFixture::$connections)>0,'actual canonical connectors used synthetic transport');
} finally {
    session_destroy();foreach (glob($sessionPath.'/*')?:[] as $file) unlink($file);rmdir($sessionPath);
}
foreach ($failures as $failure) fwrite(STDERR,'[FAIL] '.$failure."\n");
echo json_encode(['checks'=>$checks,'failed'=>count($failures),'scope'=>'real PHP connectors/bootstrap/contexts; synthetic mysqli wire, session files; no MySQL, network or environment activation'],JSON_PRETTY_PRINT),"\n";
exit($failures===[]?0:1);
