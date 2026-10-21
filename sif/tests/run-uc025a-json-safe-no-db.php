<?php

declare(strict_types=1);

// Full production inspection Service + Repository with synthetic PDO SELECT rows.
// No PDO driver, MySQL, business data or network required.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Repository\IdpagInspectionRepository;
use Prisma\Sif\Service\IdpagInspectionService;

final class Uc025JsonSafePdo extends PDO
{
    public array $sql = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        return new Uc025JsonSafeStatement($query);
    }
}

final class Uc025JsonSafeStatement extends PDOStatement
{
    private array $arguments = [];
    public function __construct(private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->arguments = $params ?? [];
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (!str_contains($this->sql, 'FROM inscripcions')) return [];
        if (!str_contains($this->sql, 'GROUP BY IDPAG')) {
            if ((string) ($this->arguments[0] ?? '') !== '9007199254740993') return [];
            return [
                ['ID' => 1, 'IDPAG' => 9007199254740993, 'TIPUS_INSC' => 'P'],
                ['ID' => 2, 'IDPAG' => 9007199254740993, 'TIPUS_INSC' => 'P'],
            ];
        }
        $after = (string) ($this->arguments[0] ?? '0');
        $all = [
            ['IDPAG' => 9007199254740993, 'ENROLLMENT_COUNT' => 2],
            ['IDPAG' => 9007199254740995, 'ENROLLMENT_COUNT' => 2],
        ];
        $filtered = array_values(array_filter($all,
            static fn (array $row): bool => (string) $row['IDPAG'] > $after));
        preg_match('/LIMIT (\d+)$/D', trim($this->sql), $limit);
        return array_slice($filtered, 0, (int) ($limit[1] ?? 2));
    }
}

$assertions = 0;
$check = static function (bool $ok, string $title) use (&$assertions): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $title);
    ++$assertions;
    echo '[PASS] ' . $title . PHP_EOL;
};
$web = new Uc025JsonSafePdo();
$sif = new Uc025JsonSafePdo();
$service = new IdpagInspectionService(new IdpagInspectionRepository());
$first = $service->inspect($web, $sif, [
    'action' => 'search_idpag_candidates', 'after_idpag' => '9007199254740991', 'limit' => 1,
]);
$check($first['candidates'][0]['IDPAG'] === '9007199254740993', 'candidate 1 exact string');
$check($first['next_after_idpag'] === '9007199254740993', 'cursor 1 exact string');
$check(str_contains(json_encode($first, JSON_THROW_ON_ERROR), '"IDPAG":"9007199254740993"'), 'JSON candidate quoted');
$check(str_contains(json_encode($first, JSON_THROW_ON_ERROR), '"next_after_idpag":"9007199254740993"'), 'JSON cursor quoted');
$second = $service->inspect($web, $sif, [
    'action' => 'search_idpag_candidates', 'after_idpag' => $first['next_after_idpag'], 'limit' => 1,
]);
$check($second['candidates'][0]['IDPAG'] === '9007199254740995', 'second page exact value');
$check($second['next_after_idpag'] === null, 'last page no cursor');
$check($second['creates_payments'] === false && $second['creates_invoices'] === false, 'search diagnostic only');
$snapshot = $service->inspect($web, $sif, [
    'action' => 'inspect_idpag', 'idpag' => '9007199254740993',
]);
$check($snapshot['idpag'] === '9007199254740993', 'snapshot idpag exact string');
$check($snapshot['snapshot']['enrollments'][0]['IDPAG'] === '9007199254740993', 'enrollment value exact string');
$check(count($snapshot['snapshot']['enrollments']) === 2, 'enrollments retained');
$check(str_contains(json_encode($snapshot, JSON_THROW_ON_ERROR), '"idpag":"9007199254740993"'), 'snapshot JSON exact string');
$check($snapshot['creates_payments'] === false && $snapshot['bank_settlement_verified'] === false, 'snapshot diagnostic only');
$check(count($web->sql) >= 3 && count($sif->sql) >= 1, 'both sources queried');
$check(array_reduce(array_merge($web->sql, $sif->sql), static fn ($all, $sql) =>
    $all && str_starts_with($sql, 'SELECT '), true), 'only SELECT statements');
echo "UC025a JSON-safe no-DB: {$assertions} PASS / 0 FAIL\n";
