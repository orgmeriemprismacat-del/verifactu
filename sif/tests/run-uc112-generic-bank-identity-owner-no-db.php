<?php
declare(strict_types=1);

/**
 * UC-112: exercise the real generic RedsysPaymentIntentService bank identity
 * methods via Reflection, plus create() rejection before any PDO method.
 *
 * No network, real database, bank, fiscal settlement, migration or flags.
 * Owner: #852. Main's strict signed-bank values must survive the F-03 guard.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysPaymentIntentService;

final class Uc112BankIdentityNoSqlPdo extends PDO
{
    public int $calls = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->calls;
        throw new RuntimeException('No SQL is allowed before bank identity validation');
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        ++$this->calls;
        throw new RuntimeException('No SQL is allowed before bank identity validation');
    }
}

$instance = (new ReflectionClass(RedsysPaymentIntentService::class))->newInstanceWithoutConstructor();
$pass = $fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $ok ? ++$pass : ++$fail;
};

// The private methods are invoked from the actual class, never recreated.
$methodCases = [
    'dsOrder' => [
        ['four-digits', '2026', '2026'],
        ['exact-12-chars', '2026ABCDEFGH', '2026ABCDEFGH'],
        ['mixed-alphanumeric', '2026aB0', '2026aB0'],
        ['missing', '', null],
        ['leading-space', ' 2026AB', null],
        ['trailing-space', '2026AB ', null],
        ['three-leading-digits', '202ABC', null],
        ['too-short', '202', null],
        ['too-long', '2026ABCDEFGHI', null],
        ['slash', '2026/A', null],
        ['underscore', '2026_A', null],
        ['unicode', '2026ÁB', null],
    ],
    'currency' => [
        ['eur', 'EUR', 'EUR'],
        ['eur-lowercase', 'eur', 'EUR'],
        ['usd', 'USD', null],
        ['numeric-978', '978', null],
        ['leading-space', ' EUR', null],
        ['trailing-space', 'EUR ', null],
        ['missing', '', null],
    ],
    'terminal' => [
        ['one-digit', '1', '1'],
        ['leading-zero', '01', '01'],
        ['three-digits', '999', '999'],
        ['empty', '', null],
        ['leading-space', ' 1', null],
        ['trailing-space', '1 ', null],
        ['four-digits', '1234', null],
        ['letter', 'A1', null],
        ['dot', '1.0', null],
    ],
];

foreach ($methodCases as $method => $rows) {
    $reflection = new ReflectionMethod(RedsysPaymentIntentService::class, $method);
    foreach ($rows as [$label, $value, $expected]) {
        $ok = false;
        try {
            $result = $reflection->invoke($instance, $value);
            $ok = $expected !== null && $result === $expected;
        } catch (SifException $e) {
            $ok = $expected === null && $e->getCode() === 422;
        } catch (Throwable $e) {
            $ok = false;
        }
        $check($method . '/' . $label, $ok);
    }
}

// In F-03 the school-takeover guard issues SQL: malformed bank identity must
// fail before that guard can issue its first statement.
$base = [
    'snapshot' => ['reference' => 'uc112-bank-identity'],
    'idpag' => 42,
    'source_type' => 'GRUP',
    'source_id' => 'IDPAG:42|PAID_BEFORE:0',
    'expected_amount' => '10.00',
    'ds_order' => '2026UC11201',
    'currency' => 'EUR',
    'terminal' => '1',
];

foreach ([
    ['order-nonliteral', ['ds_order' => ' 2026UC11201']],
    ['order-invalid-prefix', ['ds_order' => 'ABCD2026']],
    ['order-too-long', ['ds_order' => '2026ABCDEFGHI']],
    ['order-punctuation', ['ds_order' => '2026_A']],
    ['currency-usd', ['currency' => 'USD']],
    ['currency-numeric', ['currency' => '978']],
    ['currency-spaces', ['currency' => ' EUR']],
    ['terminal-padded', ['terminal' => '1 ']],
    ['terminal-four-digits', ['terminal' => '1234']],
    ['terminal-symbol', ['terminal' => '-1']],
] as [$name, $changes]) {
    $db = new Uc112BankIdentityNoSqlPdo();
    // These invalid inputs MUST fail before touching any constructor-injected
    // dependency. Calling the original create() on an unconstructed instance
    // makes an accidental late validation a deterministic test failure.
    $service = $instance;
    $before = $db->calls;
    $ok = false;
    try {
        $service->create($db, array_replace($base, $changes));
    } catch (SifException $error) {
        $ok = $error->getCode() === 422 && $db->calls === $before;
    } catch (Throwable $error) {
        $ok = false;
    }
    $check('create/pre-sql/' . $name, $ok);
}

echo "UC-112 bank identity owner #852: {$pass} PASS / {$fail} FAIL" . PHP_EOL;
exit($fail === 0 && $pass === 38 ? 0 : 1);
