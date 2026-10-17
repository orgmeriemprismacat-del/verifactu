<?php
declare(strict_types=1);

/**
 * UC-112: real GRUP private method via Reflection + synthetic PDO.
 * Bank journal/claims/queue are independent from redsys_notifications.
 * No external bank, database, payment, migration, worker or fiscal writes.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;

final class Uc112GroupEvidenceProbePdo extends PDO
{
    public array $queries = [];
    public bool $transactionOpen = true;
    public ?string $blocked = null;
    public bool $missingTable = false;
    public function __construct() {}

    public function inTransaction(): bool
    {
        return $this->transactionOpen;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc112GroupEvidenceProbeStmt($this, $query);
    }
}

final class Uc112GroupEvidenceProbeStmt extends PDOStatement
{
    private array $params = [];

    public function __construct(
        private Uc112GroupEvidenceProbePdo $db,
        private string $sql
    ) {}

    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        $this->db->queries[] = ['sql' => $this->sql, 'params' => $this->params];
        if ($this->db->missingTable) {
            $error = new PDOException('synthetic table unavailable');
            $error->errorInfo = ['42S02', 1146, 'synthetic table unavailable'];
            throw $error;
        }
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->db->blocked !== null
            && str_contains($this->sql, 'FROM ' . $this->db->blocked)
            ? 1 : false;
    }
}

$passed = $failed = 0;
$check = static function (string $name, bool $ok) use (&$passed, &$failed): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $ok ? ++$passed : ++$failed;
};
$instance = (new ReflectionClass(RedsysGroupPaymentIntentService::class))
    ->newInstanceWithoutConstructor();
$method = new ReflectionMethod(
    RedsysGroupPaymentIntentService::class,
    'assertNoBankEvidenceForReuse'
);
$valid = [
    'DS_ORDER' => '2026UC112G1',
    'UUID_INTENT' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
];
$allow = static function (Uc112GroupEvidenceProbePdo $db, array $record) use ($method, $instance): bool {
    $method->invoke($instance, $db, $record);
    return true;
};
$conflict = static function (Uc112GroupEvidenceProbePdo $db, array $record) use ($allow): bool {
    try {
        $allow($db, $record);
    } catch (SifException $e) {
        return $e->getCode() === 409;
    }
    return false;
};

$db = new Uc112GroupEvidenceProbePdo();
$check('No bank evidence allows frozen pending candidate', $allow($db, $valid));
$check('Checks all five independent bank evidence sources', count($db->queries) === 5);
$check('All reads are locking current reads', count(array_filter($db->queries,
    static fn (array $row): bool =>
        str_ends_with(trim($row['sql']), 'FOR UPDATE'))) === 5);
$check('All DS_ORDER lookups preserve literal byte identity', count(array_filter(
    array_slice($db->queries, 0, 3),
    static fn (array $row): bool =>
        str_contains($row['sql'], 'BINARY DS_ORDER = BINARY ?')
        && $row['params'] === ['2026UC112G1', '2026UC112G1']
)) === 3);
$check('External claim scope is exact DS_ORDER',
    $db->queries[3]['params'] === ['DS_ORDER|2026UC112G1']);
$check('Queue lookup scoped by immutable UUID',
    $db->queries[4]['params'] === [$valid['UUID_INTENT']]);

foreach ([
    'redsys_signed_callback_evidence',
    'redsys_notifications',
    'payment_transaction',
    'payment_external_receipt_claim',
    'redsys_callback_queue',
] as $source) {
    $db = new Uc112GroupEvidenceProbePdo();
    $db->blocked = $source;
    $check('Evidence from ' . $source . ' blocks bank retry',
        $conflict($db, $valid) && count($db->queries) >= 1);
}

foreach ([
    ['expired/not-literal order', ['DS_ORDER' => ' 2026UC112G1']],
    ['missing immutable UUID', ['UUID_INTENT' => '']],
] as [$case, $override]) {
    $db = new Uc112GroupEvidenceProbePdo();
    $check($case . ' fails before SQL',
        $conflict($db, array_replace($valid, $override)) && $db->queries === []);
}
$db = new Uc112GroupEvidenceProbePdo();
$db->transactionOpen = false;
$check('No transaction rejects before SQL',
    $conflict($db, $valid) && $db->queries === []);

$db = new Uc112GroupEvidenceProbePdo();
$db->missingTable = true;
$missingWasRejected = false;
try {
    $allow($db, $valid);
} catch (PDOException $error) {
    $missingWasRejected = (int) ($error->errorInfo[1] ?? 0) === 1146;
}
$check('Missing bank evidence table fails closed', $missingWasRejected);

$methodOnly = in_array('--method-only', $argv ?? [], true);
if (!$methodOnly) {
    $src = file_get_contents(__DIR__ . '/../src/Service/RedsysGroupPaymentIntentService.php');
    $guard = strpos($src, 'assertNoBankEvidenceForReuse($sifDb, $unnotified[0])');
    $reuse = strpos($src, '$result = $this->reuseIntent(');
    $check('Full GRUP producer calls evidence guard before reusing intent',
        $guard !== false && $reuse !== false && $guard < $reuse);
} else {
    echo '[NO EXECUTAT] Full GRUP call-site (--method-only)' . PHP_EOL;
}
$expected = $methodOnly ? 15 : 16;
echo "UC-112 GRUP bank-evidence reuse: {$passed} PASS / {$failed} FAIL"
    . ($methodOnly ? ' (method-only)' : ' (full-source)') . PHP_EOL;
exit($failed === 0 && $passed === $expected ? 0 : 1);
