<?php

declare(strict_types=1);

/** Runs the actual candidate include in a temporary legacy-compatible fixture. */
final class Text
{
    public function __construct(private string $value) {}
    public function get(): string { return $this->value; }
}
require_once dirname(__DIR__) . '/Usuari.php';

final class Uc007FakeDb
{
    public static string $key = 'legacy-test-key';
    public static string $username = 'staff-007';
    public static string $password = '';
    public static ?string $roles = 'SUPPORT';
    public static int $keyRows = 1;
    public static int $userRows = 1;
    public static bool $failIntranet = false;
    public static array $queries = [];
    public static int $closed = 0;
}

final class Uc007FakeStatement
{
    public int $num_rows = 0;
    private array $rows = [];
    private mixed $bound = null;
    private array $outputs = [];

    public function __construct(private string $kind, private string $sql) {}
    public function bind_param(string $type, mixed &$value): void
    {
        if ($type !== 's') throw new RuntimeException('Expected bound string');
        $this->bound =& $value;
    }
    public function execute(): void
    {
        Uc007FakeDb::$queries[] = [$this->kind, $this->sql, $this->bound];
        if ($this->kind === 'web') {
            $this->rows = $this->bound === 'keyEncriptar'
                ? array_fill(0, Uc007FakeDb::$keyRows, [Uc007FakeDb::$key]) : [];
        } else {
            $this->rows = $this->bound === Uc007FakeDb::$username
                ? array_fill(0, Uc007FakeDb::$userRows, [Uc007FakeDb::$password, Uc007FakeDb::$roles, 'menu']) : [];
        }
    }
    public function store_result(): void { $this->num_rows = count($this->rows); }
    public function num_rows(): int { return count($this->rows); }
    public function bind_result(&...$outputs): void
    {
        foreach ($outputs as $i => &$v) $this->outputs[$i] =& $v;
    }
    public function fetch(): bool
    {
        if ($this->rows === []) return false;
        $row = array_shift($this->rows);
        foreach ($row as $i => $v) $this->outputs[$i] = $v;
        return true;
    }
}

class Uc007FakeConnection
{
    public function __construct(private string $kind) {}
    public function connectarBD(): void
    {
        if ($this->kind === 'intranet' && Uc007FakeDb::$failIntranet) {
            throw new RuntimeException('DB down');
        }
    }
    public function prepare(string $sql): Uc007FakeStatement
    {
        return new Uc007FakeStatement($this->kind, $sql);
    }
    public function closeStmt(): void { Uc007FakeDb::$closed++; }
    public function desconectarBD(): void {}
}
class ConnexioWeb extends Uc007FakeConnection { public function __construct() { parent::__construct('web'); } }
class ConnexioIntranet extends Uc007FakeConnection { public function __construct() { parent::__construct('intranet'); } }

function uc007Cipher(string $plain): string
{
    $iv = random_bytes(16);
    $payload = openssl_encrypt($plain, 'AES-128-CBC', Uc007FakeDb::$key, OPENSSL_RAW_DATA, $iv);
    if (!is_string($payload)) throw new RuntimeException('Could not encrypt fixture');
    return base64_encode($iv . hash_hmac('sha256', $payload, Uc007FakeDb::$key, true) . $payload);
}

function uc007Session(string $credentials): string
{
    $user = new Usuari();
    $user->setUsuari('staff-007');
    $user->setHashPass($credentials);
    $user->setRols('ADMIN|SUPPORT');
    return serialize($user);
}

function uc007Run(string $file, ?array &$diagnostic = null): bool
{
    $configOk = null;
    include $file;
    $diagnostic = [$intraSessionStage, $intraSessionFailureStatus];
    return $configOk === true;
}

function uc007RemoveTree(string $path): void
{
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    rmdir($path);
}

$passed = 0;
$failed = [];
function uc007Assert(string $name, bool $result): void
{
    global $passed, $failed;
    if ($result) ++$passed;
    else $failed[] = $name;
}

if (session_status() === PHP_SESSION_NONE) session_start();
$root = sys_get_temp_dir() . '/uc007-bootstrap-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
mkdir($root . '/inc', 0700);
foreach (['ConnexioIntranet.php', 'ConnexioWeb.php', 'Text.php', 'Usuari.php'] as $name) {
    file_put_contents($root . '/' . $name, "<?php\n");
}
$original = dirname(__DIR__) . '/app/inc/comprovarSessio.php';
copy($original, $root . '/inc/comprovarSessio.php');
$cwd = getcwd();
chdir($root);
try {
    Uc007FakeDb::$password = uc007Cipher('password-valid');
    $_SESSION['usuari'] = uc007Session(Uc007FakeDb::$password);
    uc007Assert('verified credentials accepted', uc007Run($root . '/inc/comprovarSessio.php'));
    $user = unserialize($_SESSION['usuari'], ['allowed_classes' => [Usuari::class, Text::class]]);
    uc007Assert('revoked ADMIN removed', $user instanceof Usuari && $user->getRols() === ['SUPPORT']);
    uc007Assert('updated roles exclude ADMIN', !$user->tePermisVisualitzacio('ADMIN'));
    uc007Assert('username uses exact SQL equality', str_contains(Uc007FakeDb::$queries[1][1] ?? '', 'USUARI = ?'));
    uc007Assert('statements closed on success', Uc007FakeDb::$closed >= 2);

    Uc007FakeDb::$roles = '';
    $_SESSION['usuari'] = uc007Session(Uc007FakeDb::$password);
    uc007Assert('valid login with zero grants refreshes', uc007Run($root . '/inc/comprovarSessio.php'));
    $user = unserialize($_SESSION['usuari'], ['allowed_classes' => [Usuari::class, Text::class]]);
    uc007Assert('all roles revoked', $user instanceof Usuari && $user->getRols() === []);

    Uc007FakeDb::$roles = 'SUPPORT';
    $prior = $_SESSION['usuari'] = uc007Session(uc007Cipher('password-wrong'));
    uc007Assert('wrong password rejected', !uc007Run($root . '/inc/comprovarSessio.php'));
    uc007Assert('failed login does not mutate snapshot', $_SESSION['usuari'] === $prior);

    $badTag = base64_decode(Uc007FakeDb::$password, true);
    $badTag[16] = chr(ord($badTag[16]) ^ 1);
    $_SESSION['usuari'] = uc007Session(base64_encode($badTag));
    uc007Assert('modified HMAC rejected', !uc007Run($root . '/inc/comprovarSessio.php'));

    $_SESSION['usuari'] = 'bogus-serialized';
    uc007Assert('invalid serialized snapshot fails closed', !uc007Run($root . '/inc/comprovarSessio.php'));

    Uc007FakeDb::$userRows = 2;
    $_SESSION['usuari'] = uc007Session(Uc007FakeDb::$password);
    uc007Assert('duplicate user records rejected', !uc007Run($root . '/inc/comprovarSessio.php'));
    Uc007FakeDb::$userRows = 1;

    Uc007FakeDb::$keyRows = 0;
    uc007Assert('missing encryption key rejected', !uc007Run($root . '/inc/comprovarSessio.php', $diagnostic));
    uc007Assert('missing key diagnostic', $diagnostic === ['SESSION_WEB_KEY_CARDINALITY', 503]);
    Uc007FakeDb::$keyRows = 1;

    Uc007FakeDb::$failIntranet = true;
    uc007Assert('database error fails closed', !uc007Run($root . '/inc/comprovarSessio.php', $diagnostic));
    uc007Assert('database failure diagnostic', $diagnostic === ['SESSION_INTRA_CONNECTION', 503]);
    Uc007FakeDb::$failIntranet = false;

    $_SESSION['usuari'] = uc007Session('not base64 !!!');
    uc007Assert('bad ciphertext rejected', !uc007Run($root . '/inc/comprovarSessio.php'));

    unset($_SESSION['usuari']);
    uc007Assert('missing session rejected', !uc007Run($root . '/inc/comprovarSessio.php', $diagnostic));
    uc007Assert('missing principal diagnostic', $diagnostic === ['SESSION_PRINCIPAL', 401]);
} finally {
    chdir($cwd);
    uc007RemoveTree($root);
}

foreach ($failed as $name) fwrite(STDERR, "FAIL: $name\n");
echo sprintf("UC-007 session bootstrap: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
