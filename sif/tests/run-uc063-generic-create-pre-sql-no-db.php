<?php
declare(strict_types=1);

/**
 * UC-063 / F-03 owner #852: exercise the complete generic production create()
 * method, not a copied private-parser fragment.
 *
 * A bank identifier with an invalid PHP type or representation MUST fail
 * with 422 before the school-takeover guard may read any SIF SQL state.
 * PDO has no connection and exposes no real payment, invoice or migration.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPaymentIntentService;

final class Uc063NoSqlBeforeIdentityPdo extends PDO
{
    public int $sqlAttempts = 0;

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->sqlAttempts;
        throw new LogicException('UC063_SQL_BEFORE_BANK_IDENTITY_VALIDATION');
    }
}

$service = new RedsysPaymentIntentService(
    new RedsysPaymentIntentRepository(),
    new UuidGenerator()
);
$baseline = [
    'source_type' => 'CURS',
    'source_id' => '1',
    'idpag' => 1,
    'expected_amount' => '10.00',
    'ds_order' => '1234AbCd',
    'currency' => 'EUR',
    'terminal' => '1',
    'snapshot' => ['inscription_id' => 1],
];

$cases = [
    ['order bool true', 'ds_order', true],
    ['order bool false', 'ds_order', false],
    ['order integer', 'ds_order', 1234],
    ['order float', 'ds_order', 1234.0],
    ['order array', 'ds_order', []],
    ['order object', 'ds_order', new stdClass()],
    ['order leading whitespace', 'ds_order', ' 1234'],
    ['order trailing whitespace', 'ds_order', '1234 '],
    ['order Unicode digits', 'ds_order', '１２３４'],
    ['order invalid character', 'ds_order', '1234/abc'],
    ['order missing', 'ds_order', null],
    ['IDPAG bool true', 'idpag', true],
    ['IDPAG bool false', 'idpag', false],
    ['IDPAG float', 'idpag', 1.0],
    ['IDPAG leading zero', 'idpag', '01'],
    ['IDPAG whitespace', 'idpag', ' 1'],
    ['IDPAG trailing whitespace', 'idpag', '1 '],
    ['IDPAG plus sign', 'idpag', '+1'],
    ['IDPAG scientific', 'idpag', '1e2'],
    ['IDPAG zero integer', 'idpag', 0],
    ['IDPAG overflow', 'idpag', (string) PHP_INT_MAX . '0'],
    ['IDPAG array', 'idpag', []],
];

$pass = 0;
$fail = 0;
foreach ($cases as [$label, $field, $value]) {
    $input = $baseline;
    $input[$field] = $value;
    $db = new Uc063NoSqlBeforeIdentityPdo();
    $rejected = false;
    $unexpected = null;
    try {
        $service->create($db, $input);
    } catch (SifException $exception) {
        $rejected = $exception->getCode() === 422;
        if (!$rejected) {
            $unexpected = 'SIF_HTTP_' . $exception->getCode();
        }
    } catch (Throwable $exception) {
        $unexpected = get_class($exception);
    }

    $ok = $rejected && $db->sqlAttempts === 0;
    echo ($ok ? '[PASS] ' : '[FAIL] '), $label, ' no SQL before 422';
    if (!$ok) {
        echo ' (sql=', $db->sqlAttempts, ', error=', $unexpected ?? 'missing 422', ')';
    }
    echo PHP_EOL;
    $ok ? ++$pass : ++$fail;
}
echo 'UC063_GENERIC_CREATE_BEFORE_SQL: ', $pass, ' PASS / ', $fail, ' FAIL', PHP_EOL;
exit($fail === 0 ? 0 : 1);
