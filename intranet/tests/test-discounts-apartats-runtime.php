<?php
declare(strict_types=1);

/**
 * Execute the real section guard, actor parser and writer settings in a private
 * temporary tree. Only the ConnexioIntranet IO boundary is replaced. No MySQL,
 * HTTP, production credentials, persisted ACL changes or user records are used.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$sourceRoot = dirname(__DIR__) . '/app';
$fixture = sys_get_temp_dir() . '/discounts-apartats-' . bin2hex(random_bytes(8));
$app = $fixture . '/app';
if (!mkdir($app, 0700, true) || !mkdir($fixture . '/sessions', 0700)) {
    throw new RuntimeException('Cannot create isolated discount fixture');
}
$copied = ['Text.php', 'Usuari.php', 'SifAuthenticatedActor.php',
    'IntranetDiscountSectionAccess.php', 'IntranetRuntimeEnvironment.php',
    'NoviceSecretaryWebWriterConnection.php'];
$keys = ['INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED', 'INTRA_RUNTIME_SECRETS_FILE',
    'SIF_ENV', 'SIF_NOVICE_WEB_WRITE_DSN', 'SIF_NOVICE_WEB_WRITE_USER',
    'SIF_NOVICE_WEB_WRITE_PASSWORD', 'SIF_LEGACY_DB_DSN', 'SIF_LEGACY_DB_USER',
    'SIF_LEGACY_DB_PASSWORD'];
$previous = [];
foreach ($keys as $key) { $previous[$key] = getenv($key); putenv($key); }
$oldSessionPath = session_save_path();
$passed = 0;
$check = static function (bool $ok, string $message) use (&$passed): void {
    if (!$ok) throw new RuntimeException('Discount runtime fixture: ' . $message);
    ++$passed;
};
$denied = static function (callable $action, int $code, string $label) use ($check): void {
    try { $action(); } catch (RuntimeException $error) {
        $check($error->getCode() === $code, $label . ' returned expected denial status');
        return;
    }
    throw new RuntimeException('Discount runtime fixture granted: ' . $label);
};
try {
    foreach ($copied as $file) {
        if (!copy($sourceRoot . '/' . $file, $app . '/' . $file)) {
            throw new RuntimeException('Missing source ' . $file);
        }
    }
    file_put_contents($app . '/ConnexioIntranet.php', <<<'STUB'
<?php
final class DiscountFixtureMysqli extends mysqli {
    public function __construct() {}
}
final class DiscountFixtureStatement {
    public int $num_rows;
    private array $outputs = [];
    public function __construct(private array $rows) { $this->num_rows = count($rows); }
    public function bind_param(string $types, mixed &$route): void {
        $GLOBALS['discount_io']['bound'][] = [$types, $route];
    }
    public function execute(): bool { return true; }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &$read, mixed &$write): void {
        $this->outputs = [&$read, &$write];
    }
    public function fetch(): bool {
        if ($GLOBALS['discount_policy']['fetch_fails'] ?? false) return false;
        [$this->outputs[0], $this->outputs[1]] = $this->rows[0];
        return true;
    }
}
final class ConnexioIntranet {
    public ?mysqli $connexio = null;
    public function connectarBD(): void {
        ++$GLOBALS['discount_io']['opens'];
        if ($GLOBALS['discount_policy']['connect_fails'] ?? false) {
            throw new RuntimeException('FIXTURE_POLICY_UNAVAILABLE', 503);
        }
        $this->connexio = new DiscountFixtureMysqli();
    }
    public function prepare(string $sql): DiscountFixtureStatement {
        $GLOBALS['discount_io']['sql'][] = $sql;
        if (!str_starts_with($sql, 'SELECT ')) throw new LogicException('Unexpected mutation');
        $rows = $GLOBALS['discount_policy']['rows'];
        if (preg_match('/LIMIT\s+([0-9]+)\s*$/i', $sql, $match) === 1) {
            $rows = array_slice($rows, 0, (int) $match[1]);
        }
        return new DiscountFixtureStatement($rows);
    }
    public function closeStmt(): void { ++$GLOBALS['discount_io']['statements_closed']; }
    public function desconectarBD(): void { ++$GLOBALS['discount_io']['closes']; }
}
STUB);
    require $app . '/Text.php';
    require $app . '/Usuari.php';
    require $app . '/IntranetDiscountSectionAccess.php';
    require $app . '/NoviceSecretaryWebWriterConnection.php';
    $rolesProperty = new ReflectionProperty(Usuari::class, 'rols');
    $user = static function (mixed $roles) use ($rolesProperty): Usuari {
        $result = new Usuari();
        $result->setUsuari('secretary-fixture');
        $rolesProperty->setValue($result, $roles);
        return $result;
    };
    $sessionUser = static function (array $roles) use ($user): void {
        $_SESSION['usuari'] = serialize($user($roles));
    };
    $policy = static function (mixed $read, mixed $write): void {
        $GLOBALS['discount_policy'] = ['rows' => [[$read, $write]]];
    };
    $GLOBALS['discount_io'] = ['opens' => 0, 'closes' => 0, 'sql' => [],
        'bound' => [], 'statements_closed' => 0];
    $policy('2', '2');

    // Session authentication cannot be fabricated by providing actor bytes alone.
    $_SESSION = ['usuari' => serialize($user(['2']))];
    $denied(fn() => IntranetDiscountSectionAccess::actor(true), 401, 'inactive session');
    session_save_path($fixture . '/sessions');
    if (!session_start()) throw new RuntimeException('Fixture session failed');
    $sessionUser(['2']);
    $denied(fn() => IntranetDiscountSectionAccess::actor(false), 401, 'session not rechecked');
    foreach ([null, [], '', 'invalid serialized value', serialize(['usuari' => 'forged']), str_repeat('x', 65537)] as $bytes) {
        $_SESSION['usuari'] = $bytes;
        $denied(fn() => IntranetDiscountSectionAccess::actor(true), 401, 'invalid session bytes');
    }
    class DiscountFixtureUntrustedSession {
        public function __wakeup(): void { $GLOBALS['discount_wakeup'] = true; }
        public function getUsuari(): string { return 'forged'; }
        public function getRols(): array { return ['2']; }
    }
    $GLOBALS['discount_wakeup'] = false;
    $_SESSION['usuari'] = serialize(new DiscountFixtureUntrustedSession());
    $denied(fn() => IntranetDiscountSectionAccess::actor(true), 401, 'non-allowlisted session class');
    $check(!$GLOBALS['discount_wakeup'] && $GLOBALS['discount_io']['opens'] === 0,
        'invalid sessions instantiate no arbitrary class and perform no ACL query');

    $sessionUser(['2']);
    $serializedBefore = $_SESSION['usuari'];
    [$actor, $roles] = IntranetDiscountSectionAccess::actor(true);
    $check($actor === 'secretary-fixture' && $roles === ['2', 'INTRANET_DISCOUNTS_READ_GRANTED'],
        'READ issues only the signed READ assertion alongside current roles');
    $check($_SESSION['usuari'] === $serializedBefore,
        'ephemeral signed assertions never become persisted session roles');
    [$actor, $roles] = IntranetDiscountSectionAccess::actor(true, 'WRITE');
    $check($roles === ['2', 'INTRANET_DISCOUNTS_READ_GRANTED', 'INTRANET_DISCOUNTS_WRITE_GRANTED'],
        'WRITE issues both assertions after both ACLs succeed');
    $check($GLOBALS['discount_io']['bound'][0] === ['s', '/alumnes/validar-descomptes/'],
        'exact canonical route is bound without interpolation');
    $check($GLOBALS['discount_io']['opens'] === $GLOBALS['discount_io']['closes'],
        'successful permission reads release the connection');

    $policy('2', '9');
    $check(IntranetDiscountSectionAccess::actor(true)[0] === 'secretary-fixture', 'READ does not require EDIT');
    $denied(fn() => IntranetDiscountSectionAccess::actor(true, 'WRITE'), 403, 'READ only cannot mutate');
    $policy('9', '2');
    $denied(fn() => IntranetDiscountSectionAccess::actor(true, 'WRITE'), 403, 'EDIT cannot bypass missing READ');
    // Numeric roles, including those historically omitted from the menu, are
    // governed by apartats rather than a second hard-coded list or job title.
    foreach (['0', '1', '2', '9', '10', '11', '12', '72', '78', '2147483647'] as $role) {
        $sessionUser([$role]);
        $policy(' ' . $role . '|', '|' . $role . '|');
        $check(IntranetDiscountSectionAccess::actor(true, 'WRITE')[1][0] === $role,
            'ACL grants numeric role ' . $role);
    }
    $sessionUser(['1']);
    $policy('2', '2');
    $denied(fn() => IntranetDiscountSectionAccess::actor(true), 403, 'role 1 is not a wildcard');
    $sessionUser(['2', '72']);
    $policy('72', '2');
    $check(IntranetDiscountSectionAccess::actor(true, 'WRITE')[0] === 'secretary-fixture',
        'READ and EDIT may match different current roles');

    $sessionUser(['2']);
    $policy('2', '2');
    IntranetDiscountSectionAccess::actor(true, 'WRITE');
    $policy('9', '9');
    $denied(fn() => IntranetDiscountSectionAccess::actor(true), 403, 'ACL revocation is reread on next call');
    $policy('2', '2');
    $sessionUser(['9']);
    $denied(fn() => IntranetDiscountSectionAccess::actor(true), 403, 'current session role revocation is effective');
    $sessionUser(['2']);
    $GLOBALS['discount_policy']['rows'] = [];
    $denied(fn() => IntranetDiscountSectionAccess::actor(true), 403, 'missing route policy');
    $GLOBALS['discount_policy']['rows'] = [['2', '2'], ['2', '2']];
    $denied(fn() => IntranetDiscountSectionAccess::actor(true), 403, 'duplicate route policy');

    foreach ([null, 2, '', '|', '2|SUPERADMIN', '2|02', '2|-1', '2|2147483648', '2|2e0', '2|2 OR 1=1'] as $acl) {
        $policy($acl, '2');
        $denied(fn() => IntranetDiscountSectionAccess::actor(true), 403, 'corrupt READ ACL fails closed');
    }
    $policy('2', '2|invalid');
    $check(IntranetDiscountSectionAccess::actor(true)[0] === 'secretary-fixture',
        'corrupt EDIT ACL does not disable a valid independent READ ACL');
    $denied(fn() => IntranetDiscountSectionAccess::actor(true, 'WRITE'), 403, 'corrupt EDIT ACL never grants WRITE');
    $policy('2', '2');
    foreach ([null, '2', [], [''], ['02'], ['-1'], ['2147483648'], ['2e0'], ['SUPERADMIN'],
        ['INTRANET_DISCOUNTS_WRITE_GRANTED'], ['2', 'invalid'], array_fill(0, 33, '2')] as $rawRoles) {
        $candidate = $user($rawRoles);
        $denied(fn() => IntranetDiscountSectionAccess::authorize($candidate, 'READ'), 403,
            'corrupt current role set is rejected');
    }
    foreach (['read', 'DELETE', ''] as $permission) {
        try {
            IntranetDiscountSectionAccess::actor(true, $permission);
            throw new LogicException('Unsupported permission accepted');
        } catch (InvalidArgumentException $expected) {
            $check(true, 'unsupported permission rejected');
        }
    }
    putenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED=1');
    $check(IntranetDiscountSectionAccess::actor(true)[0] === 'secretary-fixture',
        'alternate RBAC flag does not replace canonical apartats permission');
    putenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED');
    $GLOBALS['discount_policy']['fetch_fails'] = true;
    $denied(fn() => IntranetDiscountSectionAccess::actor(true), 503, 'unavailable policy result');
    $check($GLOBALS['discount_io']['opens'] === $GLOBALS['discount_io']['closes'],
        'all post-connect denials release the connection');
    $GLOBALS['discount_policy']['connect_fails'] = true;
    $denied(fn() => IntranetDiscountSectionAccess::actor(true), 503, 'unavailable policy connection');

    // Exercise the actual explicit writer DSN parser; never open a database.
    $writerDefaults = [
        'SIF_ENV' => 'development',
        'SIF_NOVICE_WEB_WRITE_DSN' => 'mysql:host=db.fixture.invalid;dbname=web_dev;charset=utf8mb4;port=3306',
        'SIF_NOVICE_WEB_WRITE_USER' => 'fixture_writer',
        'SIF_NOVICE_WEB_WRITE_PASSWORD' => 'fixture-only-not-a-real-secret',
    ];
    $settings = static function (array $overrides = []) use ($writerDefaults): array {
        foreach (array_replace($writerDefaults, $overrides) as $key => $value) {
            if ($value === null) putenv($key); else putenv($key . '=' . $value);
        }
        return NoviceSecretaryWebWriterConnection::settings();
    };
    $config = $settings();
    $check($config['database'] === 'web_dev' && $config['user'] === 'fixture_writer'
        && $config['port'] === 3306, 'dedicated DEV writer settings accepted without opening DB');
    $config = $settings(['SIF_ENV' => 'test',
        'SIF_NOVICE_WEB_WRITE_DSN' => 'mysql:host=127.0.0.1;dbname=sif_test_uc001_identity_web']);
    $check($config['database'] === 'sif_test_uc001_identity_web', 'isolated local test writer accepted');
    foreach (['production', 'preproduction', 'local', ''] as $environment) {
        $denied(fn() => $settings(['SIF_ENV' => $environment]), 503, 'unknown/non-DEV writer environment');
    }
    foreach ([
        'mysql:host=db.fixture.invalid;dbname=web',
        'mysql:host=db.fixture.invalid;dbname=intra_dev',
        'mysql:host=db.fixture.invalid;dbname=web_dev;dbname=web',
        'mysql:host=db.fixture.invalid;host=127.0.0.1;dbname=web_dev',
        'mysql:host=db.fixture.invalid;dbname=web_dev;unix_socket=/tmp/mysql.sock',
        'mysql:host=db.fixture.invalid;dbname=web_dev;charset=latin1',
        'mysql:host=db.fixture.invalid;dbname=web_dev;port=0',
        'mysql:host=db.fixture.invalid;dbname=web_dev;port=65536',
        'mysql:host=db.fixture.invalid;dbname=web_dev;port=3306oops',
        'sqlite::memory:',
    ] as $dsn) {
        $denied(fn() => $settings(['SIF_NOVICE_WEB_WRITE_DSN' => $dsn]), 503,
            'unsafe/malformed writer DSN is refused');
    }
    $denied(fn() => $settings(['SIF_ENV' => 'test',
        'SIF_NOVICE_WEB_WRITE_DSN' => 'mysql:host=remote.fixture.invalid;dbname=sif_test_uc001_identity_web']),
        503, 'test writer cannot target remote database');
    foreach (['SIF_NOVICE_WEB_WRITE_DSN', 'SIF_NOVICE_WEB_WRITE_USER', 'SIF_NOVICE_WEB_WRITE_PASSWORD'] as $key) {
        $denied(fn() => $settings([$key => null]), 503, 'each writer credential must be explicitly configured');
    }
    putenv('SIF_LEGACY_DB_DSN=mysql:host=reader.fixture.invalid;dbname=web_dev');
    putenv('SIF_LEGACY_DB_USER=readonly_fixture');
    putenv('SIF_LEGACY_DB_PASSWORD=readonly-fixture-value');
    $denied(fn() => $settings(['SIF_NOVICE_WEB_WRITE_DSN' => null,
        'SIF_NOVICE_WEB_WRITE_USER' => null, 'SIF_NOVICE_WEB_WRITE_PASSWORD' => null]),
        503, 'read-only connection credentials are never a writer fallback');
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    session_save_path($oldSessionPath);
    foreach ($previous as $key => $value) {
        if ($value === false) putenv($key); else putenv($key . '=' . $value);
    }
    foreach ($copied as $file) @unlink($app . '/' . $file);
    @unlink($app . '/ConnexioIntranet.php');
    foreach (glob($fixture . '/sessions/*') ?: [] as $file) @unlink($file);
    @rmdir($fixture . '/sessions'); @rmdir($app); @rmdir($fixture);
}
echo "Discount apartats actor/ACL and explicit writer settings: {$passed} PASS / 0 FAIL; no DB/network.\n";
