<?php
declare(strict_types=1);

/**
 * UC-020a: execute the actual calcularPreu.php preview, SOAP adapter and
 * Prisma-student fallback with a disposable filesystem and synthetic doubles.
 *
 * Run: php -n web/tests/uc020a_preview_carnet_jove_offline_test.php
 * No network, mysqli connection, SMTP, payment, fiscal writes or real identities.
 * This is NOT a browser, external-provider or MySQL integration test.
 */
if (extension_loaded('soap')) {
    throw new RuntimeException('UC020A_PREVIEW_TEST_REQUIRES_PHP_N');
}
if (!defined('WSDL_CACHE_NONE')) {
    define('WSDL_CACHE_NONE', 0);
}

class SoapFault extends Exception {}
final class SoapClient
{
    public static mixed $answer = null;
    public static int $calls = 0;

    public function __construct(string $wsdl, array $options) {}

    public function __soapCall(string $name, array $args): mixed
    {
        ++self::$calls;
        if (self::$answer instanceof Throwable) {
            throw self::$answer;
        }
        return self::$answer;
    }
}

final class PreviewSyntheticData
{
    public static string $basePrice = '120.00';
    public static array $discounts = [];
    public static bool $prismaStudent = false;
    public static int $prismaLookups = 0;
    public static int $queries = 0;
}

final class PreviewSyntheticStatement
{
    public int $num_rows = 0;
    private array $rows = [];
    private array $bindings = [];
    private int $cursor = 0;

    public function __construct(private string $sql) {}

    public function bind_param(string $types, mixed &...$params): bool
    {
        return true;
    }

    public function execute(): bool
    {
        ++PreviewSyntheticData::$queries;
        if (str_contains($this->sql, 'SELECT IMPORT FROM preu')) {
            $this->rows = [[PreviewSyntheticData::$basePrice]];
        } elseif (str_contains($this->sql, 'FROM descomptes')) {
            $this->rows = PreviewSyntheticData::$discounts;
        } elseif (str_contains($this->sql, 'FROM inscripcions')) {
            ++PreviewSyntheticData::$prismaLookups;
            $this->rows = PreviewSyntheticData::$prismaStudent ? [[42]] : [];
        } else {
            throw new RuntimeException('UNEXPECTED_SYNTHETIC_SQL');
        }
        return true;
    }

    public function store_result(): bool
    {
        $this->num_rows = count($this->rows);
        return true;
    }

    public function bind_result(mixed &...$values): bool
    {
        foreach ($values as $index => &$value) {
            $this->bindings[$index] = &$value;
        }
        return true;
    }

    public function fetch(): bool
    {
        if (!isset($this->rows[$this->cursor])) {
            return false;
        }
        foreach ($this->bindings as $index => &$target) {
            $target = $this->rows[$this->cursor][$index] ?? null;
        }
        ++$this->cursor;
        return true;
    }
}

final class ConnexioBBDDSTMT
{
    public function connectarBD(): void {}
    public function desconectarBD(): void {}
    public function closeStmt(): void {}
    public function prepare(string $sql): PreviewSyntheticStatement
    {
        return new PreviewSyntheticStatement($sql);
    }
}

final class Numero
{
    public function __construct(private mixed $value) {}
    public function mostrarNumeroDecimalsSense0(): string
    {
        return (string) $this->value;
    }
}

function missatgeError(mixed $code): string { return 'UNEXPECTED_LEGACY_ERROR'; }
function mostrarPagina404(): string { return 'UNEXPECTED_404'; }

/** @return array{body:string,status:int,soap_calls:int,prisma_lookups:int,queries:int} */
function executePreview(string $fixtureRoot, mixed $answer, bool $ap, bool $enabled = true, int $checkCJ = 1): array
{
    PreviewSyntheticData::$prismaStudent = $ap;
    PreviewSyntheticData::$prismaLookups = 0;
    PreviewSyntheticData::$queries = 0;
    PreviewSyntheticData::$discounts = [
        [2, 'CJ acceptat|CJ denegat', 'Modal CJ acceptat|Modal CJ denegat', '80.00'],
        [1, 'Alumne PrisMa', 'Modal Alumne PrisMa', '90.00'],
    ];
    SoapClient::$answer = $answer;
    SoapClient::$calls = 0;
    $_GET = [
        'codi' => 'CURS_SYNTH', 'hores' => '30', 'idPreu' => '1', 'edicio' => '10',
        'checkCarnet' => (string) $checkCJ, 'checkUSOC' => '0',
        'checkDiscapacitat' => '0', 'checkFamNum' => '0',
        'checkFamMono' => '0', 'checkVictViolencia' => '0', 'doc' => '00000000T',
    ];
    putenv('WEB_CARNET_JOVE_ENABLED=' . ($enabled ? '1' : '0'));
    http_response_code(200);
    ob_start();
    try {
        // The preview and includes below are COPIES OF THE ACTUAL repository
        // files (not recreated algorithms); PHP's relative includes see the
        // disposable tree. The real SQL and SOAP decisions are executed.
        include $fixtureRoot . '/ajax/calcularPreu.php';
        $body = (string) ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw $error;
    }
    return [
        'body' => $body, 'status' => http_response_code(),
        'soap_calls' => SoapClient::$calls,
        'prisma_lookups' => PreviewSyntheticData::$prismaLookups,
        'queries' => PreviewSyntheticData::$queries,
    ];
}

function deleteSyntheticTree(string $root): void
{
    foreach (['ajax/calcularPreu.php', 'inc/buscarAlumneCarnetJove.php',
        'inc/buscarAlumnePrisMa.php', 'inc/buscarAlumneJornada.php',
        'inc/buscarPaginaStmt.php', 'inc/missatgesError.php',
        'ConnexioBBDD_PreparedStatment.php', 'Numero.php'] as $relative) {
        @unlink($root . '/' . $relative);
    }
    @rmdir($root . '/ajax');
    @rmdir($root . '/inc');
    @rmdir($root);
}

$web = dirname(__DIR__);
$root = sys_get_temp_dir() . '/uc020a-preview-' . bin2hex(random_bytes(8));
$previousDirectory = getcwd();
$oldEnv = [];
foreach (['WEB_CARNET_JOVE_ENABLED', 'WEB_CARNET_JOVE_WSDL',
    'WEB_CARNET_JOVE_USER', 'WEB_CARNET_JOVE_PASSWORD'] as $key) {
    $oldEnv[$key] = getenv($key);
}
$oldGet = $_GET;
$checks = 0;
$assert = static function (bool $condition, string $description) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('UC020A_PREVIEW_FAIL: ' . $description);
    }
    ++$checks;
};

try {
    if (!mkdir($root, 0700) || !mkdir($root . '/ajax', 0700)
        || !mkdir($root . '/inc', 0700)) {
        throw new RuntimeException('UC020A_CANNOT_CREATE_TEMP_FIXTURE');
    }
    foreach (['ajax/calcularPreu.php', 'inc/buscarAlumneCarnetJove.php',
        'inc/buscarAlumnePrisMa.php', 'inc/buscarAlumneJornada.php'] as $path) {
        if (!copy($web . '/' . $path, $root . '/' . $path)) {
            throw new RuntimeException('UC020A_CANNOT_COPY_RUNTIME: ' . $path);
        }
    }
    foreach (['ConnexioBBDD_PreparedStatment.php', 'Numero.php',
        'inc/buscarPaginaStmt.php', 'inc/missatgesError.php'] as $path) {
        if (file_put_contents($root . '/' . $path, "<?php // synthetic doubles declared in test\n") === false) {
            throw new RuntimeException('UC020A_CANNOT_CREATE_STUB: ' . $path);
        }
    }
    putenv('WEB_CARNET_JOVE_WSDL=https://soap.synthetic.invalid/cj?wsdl');
    putenv('WEB_CARNET_JOVE_USER=synthetic-user');
    putenv('WEB_CARNET_JOVE_PASSWORD=synthetic-secret');
    chdir($root . '/ajax');

    $ok = executePreview($root, (object) ['return' => true], true);
    $assert($ok['body'] === '2|80.00|CJ acceptat|Modal CJ acceptat', 'CJ granted: configured CJ price');
    $assert($ok['status'] === 200 && $ok['soap_calls'] === 1, 'CJ granted: SOAP once');
    $assert($ok['prisma_lookups'] === 0, 'CJ granted: no AP lookup');

    $ap = executePreview($root, (object) ['return' => false], true);
    $assert($ap['body'] === '1|90.00|Alumne PrisMa|Modal Alumne PrisMa|CJ_NOT_ASSOCIATED', 'CJ denied: AP price plus explicit CJ denial');
    $assert($ap['status'] === 200 && $ap['prisma_lookups'] === 1, 'CJ denied: AP checked once');

    $ordinary = executePreview($root, (object) ['return' => 'false'], false);
    $assert($ordinary['body'] === '0|0|0|0|CJ_NOT_ASSOCIATED', 'CJ and AP denied: ordinary offer plus explicit CJ denial');
    $assert($ordinary['prisma_lookups'] === 1, 'ordinary fallback: AP was checked');

    $cjString = executePreview($root, ['return' => 'true'], false);
    $assert($cjString['body'] === '2|80.00|CJ acceptat|Modal CJ acceptat', 'SOAP string true accepted');

    foreach ([null, (object) ['return' => null], (object) ['return' => '1'],
        (object) ['return' => 0], (object) []] as $reply) {
        $invalid = executePreview($root, $reply, true);
        $assert($invalid['status'] === 503, 'unknown SOAP reply returns 503');
        $assert($invalid['prisma_lookups'] === 0, 'unknown SOAP reply never triggers AP');
        $assert(!str_contains($invalid['body'], '80.00')
            && !str_contains($invalid['body'], '90.00')
            && !str_contains($invalid['body'], 'CJ_NOT_ASSOCIATED'), 'unknown SOAP reply never returns discount or CJ denial');
    }

    $failed = executePreview($root, new SoapFault('SYNTHETIC_SOAP_ERROR'), true);
    $assert($failed['status'] === 503 && $failed['prisma_lookups'] === 0
        && !str_contains($failed['body'], 'CJ_NOT_ASSOCIATED'),
        'transport fault is not interpreted as denial');

    $disabled = executePreview($root, (object) ['return' => false], true, false);
    $assert($disabled['status'] === 503 && $disabled['soap_calls'] === 0,
        'disabled provider fails closed without network');
    $assert($disabled['prisma_lookups'] === 0, 'disabled provider cannot trigger fallback');

    $onlyAP = executePreview($root, (object) ['return' => true], true, true, 0);
    $assert($onlyAP['body'] === '1|90.00|Alumne PrisMa|Modal Alumne PrisMa',
        'unselected CJ: existing AP eligibility preserved');
    $assert($onlyAP['soap_calls'] === 0, 'unselected CJ: no SOAP');

    $assert(!method_exists(PreviewSyntheticStatement::class, 'num_rows'),
        'mysqli_stmt exposes num_rows property, never a method');

    $connexio = new ConnexioBBDDSTMT();
    $codi = 'CURS_SYNTH';
    $doc = '00000000T';
    PreviewSyntheticData::$prismaStudent = true;
    include $root . '/inc/buscarAlumneJornada.php';
    $assert($alumneJornada === true, 'jornada existing student uses mysqli num_rows property');
    PreviewSyntheticData::$prismaStudent = false;
    include $root . '/inc/buscarAlumneJornada.php';
    $assert($alumneJornada === false, 'jornada ineligible returns false through native-style statement');

    echo "UC-020a preview real-file synthetic: {$checks} PASS (no DB/network/E2E)\n";
} finally {
    chdir($previousDirectory);
    foreach ($oldEnv as $key => $oldValue) {
        $oldValue === false ? putenv($key) : putenv($key . '=' . $oldValue);
    }
    $_GET = $oldGet;
    deleteSyntheticTree($root);
}
