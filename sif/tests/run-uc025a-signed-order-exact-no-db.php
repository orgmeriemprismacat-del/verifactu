<?php

declare(strict_types=1);

// Exact production repository; fake PDO only captures SELECT and parameters.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Repository\IdpagInspectionRepository;

$db = new class extends PDO {
    public array $calls = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new class($query, $this) extends PDOStatement {
            public function __construct(private string $sql, private PDO $owner) {}
            public function execute(?array $params = null): bool
            {
                $this->owner->calls[] = ['sql' => $this->sql, 'params' => $params];
                return true;
            }
            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
        };
    }
};

$repo = new IdpagInspectionRepository();
$snapshot = $repo->snapshot($db, $db, 19);
$passed = 0;
$check = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $name);
    ++$passed;
    echo '[PASS] ' . $name . PHP_EOL;
};
$check(count($db->calls) === 9 && count($snapshot) === 9, 'nine read-only snapshot sources');
$matches = array_values(array_filter($db->calls, static fn (array $call): bool =>
    str_contains($call['sql'], 'FROM redsys_signed_callback_evidence e')));
$check(count($matches) === 1, 'one signed evidence SELECT');
$sql = $matches[0]['sql'];
$check(substr_count($sql, 'EXISTS (SELECT 1 FROM') === 4, 'four bounded existence checks');
foreach (['p', 'n', 'r', 'i'] as $alias) {
    $check(str_contains($sql, 'BINARY e.DS_ORDER = BINARY ' . $alias . '.DS_ORDER'),
        'literal order equality for ' . $alias);
}
$check($matches[0]['params'] === [19, 19, 19, 19], 'one IDPAG bound per source');
$check(array_reduce($db->calls, static fn (bool $all, array $call): bool =>
    $all && str_starts_with(trim($call['sql']), 'SELECT '), true), 'no SQL writes');
echo "UC025a signed DS_ORDER: {$passed} PASS / 0 FAIL (fake PDO)" . PHP_EOL;
