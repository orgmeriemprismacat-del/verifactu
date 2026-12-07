<?php
declare(strict_types=1);

/**
 * UC-112 PACK pre-notification bank evidence guard, original class via
 * Reflection. --method-only skips ONLY full-source wiring, not bank logic.
 *
 * No database, real Redsys, invoice/CHARGE, environment or flags.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;

final class Uc112PackEvidencePdo extends PDO
{
    public array $queries = [];
    public bool $active = true;
    public ?string $blockedTable = null;
    public bool $missingTable = false;
    public function __construct() {}

    public function inTransaction(): bool
    {
        return $this->active;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc112PackEvidenceStatement($this, $query);
    }
}

final class Uc112PackEvidenceStatement extends PDOStatement
{
    public function __construct(
        private Uc112PackEvidencePdo $db,
        private string $sql
    ) {}

    public function execute(?array $params = null): bool
    {
        $this->db->queries[] = ['sql' => $this->sql, 'params' => $params ?? []];
        if ($this->db->missingTable) {
            $e = new PDOException('synthetic missing bank custody schema');
            $e->errorInfo = ['42S02', 1146, 'table missing'];
            throw $e;
        }
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->db->blockedTable !== null
            && str_contains($this->sql, 'FROM ' . $this->db->blockedTable)
            ? 1 : false;
    }
}

$passed = $failed = 0;
$check = static function (string $name, bool $valid) use (&$passed, &$failed): void {
    echo ($valid ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $valid ? ++$passed : ++$failed;
};
$instance = (new ReflectionClass(RedsysPackPaymentIntentService::class))
    ->newInstanceWithoutConstructor();
$method = new ReflectionMethod(RedsysPackPaymentIntentService::class, 'assertNoBankEvidenceForReuse');
$intent = [
    'DS_ORDER' => '2026UC112P1',
    'UUID_INTENT' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
];
$invoke = static function (Uc112PackEvidencePdo $db, array $row) use ($method, $instance): void {
    $method->invoke($instance, $db, $row);
};
$conflict = static function (Uc112PackEvidencePdo $db, array $row) use ($invoke): bool {
    try { $invoke($db, $row); }
    catch (SifException $e) { return $e->getCode() === 409; }
    return false;
};

$db = new Uc112PackEvidencePdo();
$invoke($db, $intent);
$check('No evidence keeps frozen PACK order eligible', count($db->queries) === 4);
$check('All bank evidence scans use current locking reads',
    count(array_filter($db->queries, static fn (array $q): bool =>
        str_ends_with(trim($q['sql']), 'FOR UPDATE'))) === 4);
$check('Literal DS_ORDER bound twice for journal and money reads',
    count(array_filter(array_slice($db->queries, 0, 2), static fn (array $q): bool =>
        $q['params'] === ['2026UC112P1', '2026UC112P1']
        && str_contains($q['sql'], 'BINARY DS_ORDER = BINARY ?'))) === 2);
$check('Exact external claim identity',
    $db->queries[2]['params'] === ['DS_ORDER|2026UC112P1']);
$check('Queue uses immutable UUID intent',
    $db->queries[3]['params'] === [$intent['UUID_INTENT']]);

foreach ([
    'redsys_signed_callback_evidence', 'payment_transaction',
    'payment_external_receipt_claim', 'redsys_callback_queue',
] as $source) {
    $db = new Uc112PackEvidencePdo();
    $db->blockedTable = $source;
    $check('Signed/money/claim/queue evidence blocks reuse: ' . $source,
        $conflict($db, $intent));
}
foreach ([
    ['invalid literal order', ['DS_ORDER' => ' 2026UC112P1']],
    ['missing immutable UUID', ['UUID_INTENT' => '']],
] as [$label, $overrides]) {
    $db = new Uc112PackEvidencePdo();
    $check($label . ' fails before any SQL',
        $conflict($db, array_replace($intent, $overrides)) && $db->queries === []);
}

$db = new Uc112PackEvidencePdo();
$db->active = false;
$check('No row-lock transaction rejects retry before SQL',
    $conflict($db, $intent) && $db->queries === []);

$db = new Uc112PackEvidencePdo();
$db->missingTable = true;
$schemaRejected = false;
try { $invoke($db, $intent); }
catch (PDOException $e) { $schemaRejected = ($e->errorInfo[1] ?? 0) === 1146; }
$check('Unmigrated bank custody schema fails closed', $schemaRejected);

$methodOnly = in_array('--method-only', $argv ?? [], true);
if (!$methodOnly) {
    $source = file_get_contents(__DIR__ . '/../src/Service/RedsysPackPaymentIntentService.php');
    $guardAt = strpos($source, '$this->assertNoBankEvidenceForReuse($db, $intent);');
    $returnAt = strpos($source, "'idempotency_reused' => true", $guardAt === false ? 0 : $guardAt);
    $check('Full PACK producer checks bank custody before returning an order',
        $guardAt !== false && $returnAt !== false && $guardAt < $returnAt);
} else {
    echo '[NO EXECUTAT] Full PACK producer wiring (--method-only)' . PHP_EOL;
}
$expected = $methodOnly ? 13 : 14;
echo "UC-112 PACK bank evidence guard: {$passed} PASS / {$failed} FAIL" . PHP_EOL;
exit($failed === 0 && $passed === $expected ? 0 : 1);
