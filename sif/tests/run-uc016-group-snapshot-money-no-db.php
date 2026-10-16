<?php

declare(strict_types=1);

// Pure boundary regression: synthetic PDO only. No DB, config, network or writes.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/src/Exception/SifException.php';
require_once dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
require_once dirname(__DIR__) . '/src/Repository/LegacyGroupSnapshotRepository.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;

final class Uc016GroupSnapshotStmt extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }
}
final class Uc016GroupSnapshotPdo extends PDO
{
    public int $prepares = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepares;
        if (str_contains($query, 'FROM inscripcions')) {
            return new Uc016GroupSnapshotStmt([[
                'ID' => 101, 'IDPAG' => 77, 'ANY' => 2025, 'MES' => '09',
                'CURS' => 'G01', 'NOM' => 'Participant', 'A_PAGAR' => '25.00',
            ]]);
        }
        if (str_contains($query, 'FROM respGrups')) {
            return new Uc016GroupSnapshotStmt([[
                'NOM' => 'Responsable', 'DNI' => 'TEST-NIF', 'CORREU' => 'fixture@example.invalid',
            ]]);
        }
        if (str_contains($query, 'FROM curs')) {
            return new Uc016GroupSnapshotStmt([['NOM_CURS' => 'Curs sintètic']]);
        }
        throw new RuntimeException('Unexpected query in pure UC016 snapshot test');
    }
}

$repo = new LegacyGroupSnapshotRepository();
$passed = 0;
$failures = [];
$test = static function (string $label, callable $body) use (&$passed, &$failures): void {
    try {
        $body();
        ++$passed;
    } catch (Throwable $error) {
        $failures[] = $label . ': ' . $error->getMessage();
    }
};
$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

foreach (['0.01' => '0.01', '120' => '120.00', '120.0' => '120.00',
    '120.00' => '120.00', '9999999999.99' => '9999999999.99'] as $in => $expected) {
    $test('valid-' . $in, static function () use ($repo, $assert, $in, $expected): void {
        $db = new Uc016GroupSnapshotPdo();
        $result = $repo->loadByIdpag($db, 77, $in);
        $assert($result['payment'] === ['amount' => $expected, 'idpag' => 77], 'Money/idpag snapshot mutated');
        $assert($db->prepares === 3, 'Unexpected number of SELECTs');
        $assert(count($result['items']) === 1, 'Missing enrollment');
    });
}
$test('valid-integer', static function () use ($repo, $assert): void {
    $db = new Uc016GroupSnapshotPdo();
    $assert($repo->loadByIdpag($db, 77, 12)['payment']['amount'] === '12.00', 'Integer was not normalized in cents');
});

$invalid = [
    'third-decimal' => '10.005', 'extra-zero-decimal' => '10.000',
    'scientific' => '1e2', 'comma' => '10,00', 'float' => 10.0,
    'infinity' => INF, 'nan' => NAN, 'bool' => true, 'array' => [],
    'stringable' => new class implements Stringable { public function __toString(): string { return '10.00'; } },
    'negative' => '-0.01', 'zero' => '0.00', 'over-limit' => '10000000000.00',
];
foreach ($invalid as $label => $value) {
    $test('reject-' . $label, static function () use ($repo, $assert, $value): void {
        $db = new Uc016GroupSnapshotPdo();
        try {
            $repo->loadByIdpag($db, 77, $value);
        } catch (SifException $exception) {
            $assert($exception->getCode() === 422, 'Expected SIF 422');
            $assert($db->prepares === 0, 'Invalid amount reached legacy SQL');
            return;
        }
        throw new RuntimeException('Invalid group payment amount accepted');
    });
}
$test('invalid-idpag-no-read', static function () use ($repo, $assert): void {
    $db = new Uc016GroupSnapshotPdo();
    try { $repo->loadByIdpag($db, 0, '10.00'); }
    catch (SifException $exception) {
        $assert($exception->getCode() === 422 && $db->prepares === 0, 'Invalid IDPAG reached DB');
        return;
    }
    throw new RuntimeException('Invalid IDPAG accepted');
});

$failed = count($failures);
echo json_encode([
    'scope' => 'UC016_GROUP_SNAPSHOT_MONEY_PURE', 'php' => PHP_VERSION,
    'passed' => $passed, 'failed' => $failed, 'failures' => $failures,
    'mysql' => 'NOT_EXECUTED', 'redsys' => 'NOT_EXECUTED',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === 0 ? 0 : 1);
