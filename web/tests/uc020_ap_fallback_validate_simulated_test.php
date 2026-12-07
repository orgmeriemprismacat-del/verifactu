<?php
declare(strict_types=1);

/**
 * UC-020 simulated integration of the REAL CourseRegistrationPriceGuard.
 * Execute: php -n web/tests/uc020_ap_fallback_validate_simulated_test.php
 * -n avoids loading the native mysqli/SOAP classes; no connections are made.
 * Never substitute this for real MySQL/HTTP/SOAP/E2E verification.
 */
if (extension_loaded('mysqli') || extension_loaded('soap')) {
    throw new RuntimeException('Run with php -n; this isolated test requires fake DB/SOAP');
}
class mysqli {}
if (!defined('WSDL_CACHE_NONE')) { define('WSDL_CACHE_NONE', 0); }
class SoapClient {
    public static mixed $answer = false;
    public function __construct(string $url, array $options) {}
    public function __soapCall(string $name, array $args): object {
        return (object) ['return' => self::$answer];
    }
}
final class FakeStatement {
    public int $num_rows = 0;
    private array $args = [];
    private array $rows = [];
    private array $results = [];
    private int $cursor = 0;
    public function __construct(private FakeDatabase $db, private string $sql) {}
    public function bind_param(string $types, mixed &...$args): bool {
        $this->args = $args;
        return true;
    }
    public function execute(): bool {
        $this->rows = $this->db->lookup($this->sql, $this->args);
        return true;
    }
    public function store_result(): bool {
        $this->num_rows = count($this->rows);
        return true;
    }
    public function bind_result(mixed &...$results): bool {
        foreach ($results as $key => &$value) { $this->results[$key] =& $value; }
        return true;
    }
    public function fetch(): bool {
        if (!array_key_exists($this->cursor, $this->rows)) return false;
        foreach ($this->results as $key => &$ref) {
            $ref = $this->rows[$this->cursor][$key] ?? null;
        }
        $this->cursor++;
        return true;
    }
    public function close(): bool { return true; }
}
final class FakeDatabase extends mysqli {
    public array $queries = [];
    public function __construct(public bool $ap = false, public bool $journey = false,
        public array $prices = [1=>'90.00', 2=>'100.00', 3=>'95.00', 5=>'105.00'],
        public bool $breakHistory = false) {}
    public function prepare(string $sql): FakeStatement|false {
        $this->queries[] = $sql;
        if ($this->breakHistory && str_contains($sql, 'FROM inscripcions')) return false;
        return new FakeStatement($this, $sql);
    }
    public function lookup(string $sql, array $args): array {
        if (str_contains($sql, 'SELECT IMPORT, DATAI, DATAF FROM preu')) {
            return [['120.00', '2026-01-01 00:00:00', null]];
        }
        if (str_contains($sql, 'FROM inscripcions') && str_contains($sql, 'CURS LIKE')) {
            return $this->journey ? [[101]] : [];
        }
        if (str_contains($sql, 'FROM inscripcions')) return $this->ap ? [[102]] : [];
        if (str_contains($sql, 'SELECT PREU FROM descomptes')) {
            $type = (int)($args[1] ?? -1);
            return array_key_exists($type, $this->prices) ? [[$this->prices[$type]]] : [];
        }
        throw new RuntimeException('Unexpected SQL for UC-020 simulation');
    }
    public function historyQueries(): int {
        return count(array_filter($this->queries,
            fn(string $sql) => str_contains($sql, 'FROM inscripcions')));
    }
}

require_once dirname(__DIR__) . '/app/inc/CourseRegistrationPriceGuard.php';
putenv('WEB_CARNET_JOVE_ENABLED=1');
putenv('WEB_CARNET_JOVE_WSDL=https://sandbox.example.test/cj.wsdl');
putenv('WEB_CARNET_JOVE_USER=synthetic');
putenv('WEB_CARNET_JOVE_PASSWORD=fake-for-test');

$tests = 0;
function checkSame(mixed $actual, mixed $expected): void {
    global $tests;
    if ($actual !== $expected) throw new RuntimeException(
        'Expected ' . var_export($expected, true) . ' got ' . var_export($actual, true)
    );
    $tests++;
}
function price(FakeDatabase $db, int $type, string $net): array {
    return CourseRegistrationPriceGuard::validate($db, 1, 'C01', '30', '10', '00000000T', 'N', [
        'tipusDescompte' => (string)$type, 'preuCar' => '120.00', 'preuDescompte' => $net,
        'checkCarnet' => '1', 'checkDiscapacitat' => '1', 'aplicarSaldo' => '0'
    ]);
}
function expectedError(string $expected, callable $fn): void {
    global $tests;
    try { $fn(); } catch (RuntimeException $e) {
        if ($e->getMessage() !== $expected) throw $e;
        $tests++;
        return;
    }
    throw new RuntimeException('Expected ' . $expected);
}
SoapClient::$answer = true;
checkSame(price(new FakeDatabase(true), 2, '100.00')['discount_type'], 2);
SoapClient::$answer = false;
$db = new FakeDatabase(true);
expectedError('COURSE_DISCOUNT_CHANGED_RECONFIRM', fn() => price($db, 2, '100.00'));
checkSame($db->historyQueries(), 1); // fallback really queried AP
checkSame(price(new FakeDatabase(true), 1, '90.00')['net'], '90.00');
$db = new FakeDatabase(false);
expectedError('COURSE_DISCOUNT_CHANGED_RECONFIRM', fn() => price($db, 2, '100.00'));
checkSame(price(new FakeDatabase(false), 0, '120.00')['net'], '120.00');
SoapClient::$answer = null;
$db = new FakeDatabase(true);
expectedError('COURSE_CARNET_JOVE_RESPONSE_INVALID', fn() => price($db, 2, '100.00'));
checkSame($db->historyQueries(), 0); // provider errors never trigger AP
putenv('WEB_CARNET_JOVE_ENABLED=0');
$db = new FakeDatabase(true);
expectedError('COURSE_CARNET_JOVE_NOT_VERIFIED', fn() => price($db, 2, '100.00'));
checkSame($db->historyQueries(), 0);
putenv('WEB_CARNET_JOVE_ENABLED=1');
expectedError('COURSE_DISCOUNT_CHANGED_RECONFIRM', fn() => price(new FakeDatabase(true), 3, '95.00'));
checkSame(price(new FakeDatabase(true, true), 3, '95.00')['discount_type'], 3);
expectedError('COURSE_DISCOUNT_HISTORY_QUERY_FAILED',
    fn() => price(new FakeDatabase(false, false, [1=>'90.00'], true), 1, '90.00'));
expectedError('COURSE_DISCOUNT_PRICE_INVALID',
    fn() => price(new FakeDatabase(true, false, [1=>'125.00']), 1, '125.00'));
expectedError('COURSE_PRICE_CHANGED_RECONFIRM',
    fn() => price(new FakeDatabase(true), 1, '88.00'));
checkSame(price(new FakeDatabase(true), 5, '105.00')['discount_type'], 5);

echo "UC-020 simulated validate: {$tests} PASS (not real MySQL/SOAP/E2E)\n";
