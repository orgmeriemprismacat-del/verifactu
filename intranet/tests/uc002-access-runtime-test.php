<?php
declare(strict_types=1);
// Real access class in an isolated filesystem fixture, synthetic identity/DB only.
ob_start();
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/uc002-access-' . bin2hex(random_bytes(6));
mkdir($tmp . '/inc', 0700, true);
copy($root . '/Uc002PaymentAccess.php', $tmp . '/Uc002PaymentAccess.php');
copy($root . '/SifAuthenticatedActor.php', $tmp . '/SifAuthenticatedActor.php');
file_put_contents($tmp . '/inc/comprovarSessio.php', <<<'PHP'
<?php
if (!class_exists('Usuari')) {
    class Usuari {
        public function __construct(private array $roles) {}
        public function getUsuari(): string { return 'operator-7'; }
        public function getRols(): array { return $this->roles; }
        public function tePermisVisualitzacio(string $csv): bool { return array_intersect(explode(',', $csv), $this->roles) !== []; }
    }
}
$configOk = $GLOBALS['fixture_ok'];
$_SESSION['usuari'] = serialize(new Usuari($GLOBALS['fixture_roles']));
echo 'PRIVATE BOOTSTRAP OUTPUT';
PHP);
file_put_contents($tmp . '/ConnexioIntranet.php', <<<'PHP'
<?php
class ConnexioIntranet {
    public function connectarBD(): void {}
    public function prepare(string $sql): object {
        if (!str_contains($sql, 'SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats')) throw new RuntimeException('Unexpected SQL');
        return new class {
            public int $num_rows;
            private mixed $read;
            private mixed $edit;
            public function __construct() { $this->num_rows = $GLOBALS['fixture_count']; }
            public function bind_param(string $types, string &$route): bool { if ($route !== '/alumnes/pagaments/') throw new RuntimeException('Wrong route'); return true; }
            public function execute(): bool { return true; }
            public function store_result(): bool { return true; }
            public function bind_result(&$r, &$e): bool { $this->read = &$r; $this->edit = &$e; return true; }
            public function fetch(): bool { $this->read='READ'; $this->edit='EDIT'; return true; }
        };
    }
    public function desconectarBD(): void { ++$GLOBALS['fixture_closed']; }
}
PHP);
$passed = 0;
function accessCheck(string $name, callable $fn): void { global $passed; $fn(); ++$passed; echo "PASS $name\n"; }
function accessAssert(bool $v): void { if (!$v) throw new RuntimeException('Assertion failed'); }
function accessReject(callable $fn, int $code): void { try { $fn(); } catch (Throwable $e) { accessAssert((int) $e->getCode() === $code); return; } throw new RuntimeException('Expected denial'); }
try {
    require $tmp . '/Uc002PaymentAccess.php';
    $GLOBALS['fixture_ok'] = true; $GLOBALS['fixture_count'] = 1; $GLOBALS['fixture_closed'] = 0;
    $GLOBALS['fixture_roles'] = ['READ'];
    accessCheck('reader authenticates without serialized Intranet and cannot edit', function (): void {
        ob_start(); $result = Uc002PaymentAccess::open(); $noise = ob_get_clean();
        accessAssert($result === ['operator-7', ['READ'], false] && $noise === '');
    });
    accessCheck('write requires live edit permission', fn () => accessReject(fn () => Uc002PaymentAccess::open(true), 403));
    accessCheck('role refresh revokes a previously serialized grant', function (): void {
        $_SESSION['usuari'] = serialize(new Usuari(['READ','EDIT']));
        $GLOBALS['fixture_roles'] = [];
        accessReject(fn () => Uc002PaymentAccess::open(true), 403);
    });
    accessCheck('current reader/editor roles permit a payment command', function (): void {
        $GLOBALS['fixture_roles'] = ['READ','EDIT'];
        accessAssert(Uc002PaymentAccess::open(true) === ['operator-7',['READ','EDIT'],true]);
    });
    accessCheck('duplicate route policy is a denial', function (): void { $GLOBALS['fixture_count']=2; accessReject(fn () => Uc002PaymentAccess::open(),403); $GLOBALS['fixture_count']=1; });
    accessCheck('unverified session never obtains an actor', function (): void { $GLOBALS['fixture_ok']=false; accessReject(fn () => Uc002PaymentAccess::open(),401); });
    accessAssert($GLOBALS['fixture_closed'] === 5);

    require $root . '/IntranetMutationCsrf.php';
    require $root . '/LegacyInvoiceMutationAuthorization.php';
    session_start();
    $token = IntranetMutationCsrf::token(Uc002PaymentAccess::CSRF_SCOPE);
    accessCheck('same session/scope POST token accepted', fn () => IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE,['REQUEST_METHOD'=>'POST','HTTP_X_CSRF_TOKEN'=>$token]));
    accessCheck('other scope cannot reuse payment token', fn () => accessReject(fn () => IntranetMutationCsrf::assertValid('shared_receipt',['REQUEST_METHOD'=>'POST','HTTP_X_CSRF_TOKEN'=>$token]),403));
    accessCheck('GET cannot use payment CSRF', fn () => accessReject(fn () => IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE,['REQUEST_METHOD'=>'GET','HTTP_X_CSRF_TOKEN'=>$token]),405));
    accessCheck('expired payment token is denied', function () use ($token): void {
        $_SESSION['_sif_intranet_mutation_csrf'][Uc002PaymentAccess::CSRF_SCOPE]['created_at'] = time()-7201;
        accessReject(fn () => IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE,['REQUEST_METHOD'=>'POST','HTTP_X_CSRF_TOKEN'=>$token]),403);
    });
    putenv('INTRANET_ALLOWED_ORIGINS=https://intranet-dev.prisma.cat');
    $_SERVER=['HTTP_ORIGIN'=>'https://intranet-dev.prisma.cat','HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest'];
    accessCheck('configured same-origin AJAX accepted', fn () => LegacyInvoiceMutationAuthorization::assertSameOrigin());
    $_SERVER['HTTP_ORIGIN']='https://evil.invalid';
    accessCheck('foreign origin denied even with AJAX marker', fn () => accessReject(fn () => LegacyInvoiceMutationAuthorization::assertSameOrigin(),403));
    unset($_SERVER['HTTP_ORIGIN']);
    accessCheck('AJAX marker alone cannot establish origin', fn () => accessReject(fn () => LegacyInvoiceMutationAuthorization::assertSameOrigin(),403));
    session_destroy();
    echo "UC002 access runtime fixtures: $passed passed, 0 failed\n";
} finally {
    foreach ([$tmp.'/inc/comprovarSessio.php',$tmp.'/ConnexioIntranet.php',$tmp.'/SifAuthenticatedActor.php',$tmp.'/Uc002PaymentAccess.php'] as $file) unlink($file);
    rmdir($tmp.'/inc'); rmdir($tmp);
    ob_end_flush();
}
