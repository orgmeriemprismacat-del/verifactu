<?php

declare(strict_types=1);

// Native SQL contract: exact repository class, fake PDO, no MySQL/network.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Repository\TpvReconciliationRepository;

$repository = (new ReflectionClass(TpvReconciliationRepository::class))
    ->newInstanceWithoutConstructor();
$db = new class extends PDO {
    public array $observations = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $statement = new class($query, $this->observations) extends PDOStatement {
            public function __construct(
                public string $sql,
                private array &$observations
            ) {}
            public function execute(?array $params = null): bool
            {
                $this->observations[] = ['sql' => $this->sql, 'params' => $params];
                return true;
            }
            public function fetch(
                int $mode = PDO::FETCH_DEFAULT,
                int $orientation = PDO::FETCH_ORI_NEXT,
                int $offset = 0
            ): mixed { return false; }
            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
            { return []; }
        };
        return $statement;
    }
};
$order = '00AbC912';
$repository->findRedsysNotificationByOrder($db, $order);
$repository->findSignedEvidenceByOrder($db, $order);
$repository->findPaymentsByOrder($db, $order);

$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $label);
    ++$passed;
    echo '[PASS] ' . $label . PHP_EOL;
};
$check(count($db->observations) === 3, 'all three source queries executed');
foreach ($db->observations as $i => $observed) {
    $check(str_contains($observed['sql'], 'WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?'),
        'literal Redsys DS_ORDER predicate ' . $i);
    $check($observed['params'] === [$order, $order],
        'same original order bound twice ' . $i);
}
$check(str_contains($db->observations[0]['sql'], 'FROM redsys_notifications'),
    'notification source unchanged');
$check(str_contains($db->observations[1]['sql'], 'FROM redsys_signed_callback_evidence'),
    'signed evidence source unchanged');
$check(str_contains($db->observations[2]['sql'], 'FROM payment_transaction'),
    'payment source unchanged');
echo "UC025 exact DS_ORDER: {$passed} PASS / 0 FAIL (fake PDO)" . PHP_EOL;
