<?php
declare(strict_types=1);
/** Policy and connection-initialization contract only; no real MySQL or fiscal mutation. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root=dirname(__DIR__).'/app';
require $root.'/IntranetIdentityEnvironment.php';
require $root.'/ConnexioGestio.php';
$checks=0;
function check(bool $ok, string $reason): void {
    global $checks;
    if (!$ok) throw new LogicException($reason);
    ++$checks;
}
function deny(callable $run, string $reason): void {
    try { $run(); } catch (RuntimeException $error) {
        check($error->getCode()===503, $reason);
        return;
    }
    throw new LogicException('Unexpected success: '.$reason);
}
$blob=static function(string $path): string {
    $data=file_get_contents($path);
    return sha1('blob '.strlen($data)."\0".$data);
};
$prefix='SIF_LEGACY_HISTORY_DB';
$settings=static fn()=>IntranetIdentityEnvironment::configuration('SIF_LEGACY_HISTORY_DB');
$environmentKeys=['SIF_DB','WEB_DB','GESTIO_ADMIN_DB','INTRA_LEGACY_WEB_DB'];
foreach ($environmentKeys as $other) {
    putenv($other.'_USER'); putenv($other.'_PASSWORD');
}
foreach (['preproduction','production'] as $mode) {
    $pre=$mode==='preproduction';
    $database=$pre?'gestio_pre':'gestio';
    $profile=[
        'SIF_ENV'=>$mode,'SIF_INTRANET_PREPARED_IDENTITY_ENABLED'=>'1',
        'SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256'=>IntranetIdentityEnvironment::sourceDigest(),
        'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB'=>$blob($root.'/inc/comprovarSessio.php'),
        'SIF_UC001_APPROVED_READ_CONTEXT_BLOB'=>$blob($root.'/LegacyInvoiceReadContext.php'),
        'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB'=>$blob($root.'/SifInvoiceReadContext.php'),
        'SIF_LEGACY_DB_DSN'=>'mysql:host=fixture.invalid;dbname='.($pre?'web_pre':'gestio'),
        'SIF_LEGACY_INTRANET_DB_DSN'=>'mysql:host=fixture.invalid;dbname='.($pre?'intra_pre':'intranet_prisma'),
        'SIF_LEGACY_DB_USER'=>'fixture_web','SIF_LEGACY_DB_PASSWORD'=>'fixture_web_key',
        'SIF_LEGACY_INTRANET_DB_USER'=>'fixture_intra','SIF_LEGACY_INTRANET_DB_PASSWORD'=>'fixture_intra_key',
        $prefix.'_DSN'=>'mysql:host=fixture.invalid;dbname='.$database.';charset=utf8mb4',
        $prefix.'_USER'=>'fixture_history',$prefix.'_PASSWORD'=>'fixture_history_key',
    ];
    foreach ($profile as $key=>$value) putenv($key.'='.$value);
    putenv($prefix.'_PRE_DATABASE');
    IntranetIdentityEnvironment::assertPrepared();
    check(IntranetIdentityEnvironment::configuration('SIF_LEGACY_DB')['database']===($pre?'web_pre':'gestio'),'WEB unaffected by missing history');
    if ($pre) {
        deny($settings, 'missing isolated PRE selector');
        foreach (['gestio','gestio_dev','gestio_test','gestio_prod_pre','web_pre','intra_pre','sif_pre','factures'] as $bad) {
            putenv($prefix.'_PRE_DATABASE='.$bad);
            deny($settings,'reject wrong PRE schema');
        }
        putenv($prefix.'_PRE_DATABASE=gestio_pre');
    }
    check($settings()['database']===$database && $settings()['user']==='fixture_history', 'historical target and separate identity');
    foreach (['web_pre','intra_pre','gestio_dev','factures', $pre?'gestio':'gestio_pre'] as $bad) {
        putenv($prefix.'_DSN=mysql:host=fixture.invalid;dbname='.$bad);
        deny($settings,'reject cross-environment/schema DSN');
    }
    foreach ([
        'mysql:host=p:fixture.invalid;dbname='.$database,
        'mysql:host=fixture.invalid;dbname='.$database.';port=0',
        'mysql:host=fixture.invalid;dbname='.$database.';dbname='.$database,
        'mysql:host=fixture.invalid;dbname='.$database.';unix_socket=/tmp/x',
        'mysql:host=fixture.invalid;dbname='.$database.';charset=latin1',
    ] as $bad) {
        putenv($prefix.'_DSN='.$bad);
        deny($settings, 'invalid DSN');
    }
    putenv($prefix.'_DSN='.$profile[$prefix.'_DSN']);
    foreach (['SIF_LEGACY_DB','SIF_LEGACY_INTRANET_DB'] as $other) {
        putenv($prefix.'_USER='.getenv($other.'_USER'));
        deny($settings,'shared reader user');
        putenv($prefix.'_USER='.$profile[$prefix.'_USER']);
        putenv($prefix.'_PASSWORD='.getenv($other.'_PASSWORD'));
        deny($settings,'shared reader password');
        putenv($prefix.'_PASSWORD='.$profile[$prefix.'_PASSWORD']);
    }
    foreach ($environmentKeys as $other) {
        putenv($other.'_USER='.$profile[$prefix.'_USER']);
        deny($settings,'shared other owner');
        putenv($other.'_USER');
    }
    putenv($prefix.'_PASSWORD');
    deny($settings,'missing credentials');
    IntranetIdentityEnvironment::assertPrepared(); // Missing history cannot break homepage identity.
    putenv($prefix.'_PASSWORD='.$profile[$prefix.'_PASSWORD']);
    putenv('SIF_INTRANET_PREPARED_IDENTITY_ENABLED=0');
    deny($settings,'existing gate still blocked');
    putenv('SIF_INTRANET_PREPARED_IDENTITY_ENABLED=1');
    putenv('SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256='.str_repeat('0',64));
    deny($settings,'stale source pin');
    putenv('SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256='.$profile['SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256']);
}
// Test actual hook with an isolated PHP transport fixture; no real connection.
if (extension_loaded('mysqli')) {
    class GestioFixtureResult extends mysqli_result {
        public function __construct(private string $schema) {}
        public function fetch_row(): array|null|false { return [$this->schema]; }
        public function free(): void {}
    }
    class GestioFixtureConnection extends mysqli {
        public array $queries=[];
        public function __construct(private string $schema, private bool $readonly=true) {}
        public function query(string $query, int $result_mode=MYSQLI_STORE_RESULT): mysqli_result|bool {
            $this->queries[]=$query;
            if ($query==='SELECT DATABASE()') return new GestioFixtureResult($this->schema);
            if ($query==='SET SESSION TRANSACTION READ ONLY') return $this->readonly;
            throw new LogicException('Unexpected query');
        }
    }
    $hook=new ReflectionMethod(ConnexioGestio::class,'initializeReadConnection');
    $connector=new ConnexioGestio();
    $ok=new GestioFixtureConnection('gestio');
    $hook->invoke($connector,$ok,'gestio');
    check($ok->queries===['SELECT DATABASE()','SET SESSION TRANSACTION READ ONLY'],'actual schema then read-only');
    $wrong=new GestioFixtureConnection('web_pre');
    deny(fn()=>$hook->invoke($connector,$wrong,'gestio'),'actual DB mismatch');
    check($wrong->queries===['SELECT DATABASE()'],'wrong DB never used');
    deny(fn()=>$hook->invoke($connector,new GestioFixtureConnection('gestio',false),'gestio'),'read-only session failed');
}
// Test atomic group merging in a fresh private INI (no DB opening).
$ini=tempnam(sys_get_temp_dir(),'gestio-pre-runtime-');
if ($ini===false) throw new LogicException('temp INI');
try {
    putenv('SIF_ENV=preproduction');
    putenv('SIF_LEGACY_HISTORY_DB_DSN=mysql:host=fixture.invalid;dbname=gestio_pre');
    putenv('SIF_LEGACY_HISTORY_DB_USER'); putenv('SIF_LEGACY_HISTORY_DB_PASSWORD'); putenv('SIF_LEGACY_HISTORY_DB_PRE_DATABASE');
    file_put_contents($ini, "SIF_ENV=preproduction\nSIF_LEGACY_HISTORY_DB_DSN=\"mysql:host=ini.invalid;dbname=gestio_pre\"\nSIF_LEGACY_HISTORY_DB_USER=ini_history\nSIF_LEGACY_HISTORY_DB_PASSWORD=ini_history_fixture\nSIF_LEGACY_HISTORY_DB_PRE_DATABASE=gestio_pre\n");
    check(IntranetRuntimeEnvironment::load($ini),'private runtime');
    check(getenv('SIF_LEGACY_HISTORY_DB_USER')===false
        && getenv('SIF_LEGACY_HISTORY_DB_PASSWORD')===false
        && getenv('SIF_LEGACY_HISTORY_DB_PRE_DATABASE')===false,'partial process history bundle not mixed with INI');
} finally { unlink($ini); }
echo "GESTIO PRE/PROD: $checks checks PASS (offline)\n";
