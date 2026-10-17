<?php

declare(strict_types=1);

/**
 * UC-112 owner #976: GRUP's verified-retirement lookup must preserve the
 * exact IDPAG obligation and lock candidate intent rows during checkout.
 * Exercises the real repository with a fake PDO; static read of the real
 * call site. No MySQL, bank, HTTP, invoice or migration side effects.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class Uc112GroupRetirementScopePdo extends PDO
{
    public array $queries = [];
    public array $rows = [];
    public bool $missingRetirementTable = false;
    public bool $unrelatedSqlFailure = false;

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc112GroupRetirementScopeStmt($this, $query);
    }
}

final class Uc112GroupRetirementScopeStmt extends PDOStatement
{
    public function __construct(
        private Uc112GroupRetirementScopePdo $db,
        private string $sql
    ) {}

    public function execute(?array $params = null): bool
    {
        $this->db->queries[] = ['sql' => $this->sql, 'params' => $params ?? []];
        if ($this->db->unrelatedSqlFailure) {
            $error = new PDOException('synthetic permission failure');
            $error->errorInfo = ['42000', 1142, 'permission denied'];
            throw $error;
        }
        if ($this->db->missingRetirementTable
            && str_contains($this->sql, 'redsys_verified_intent_retirement')) {
            $error = new PDOException('synthetic table missing');
            $error->errorInfo = ['42S02', 1146, 'table missing'];
            throw $error;
        }
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->rows;
    }
}

$passed = 0; $failed = 0;
$assert = static function (string $name, bool $ok) use (&$passed, &$failed): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $ok ? ++$passed : ++$failed;
};
$repository = new RedsysPaymentIntentRepository();
$source = 'IDPAG:42|PAID_BEFORE:0';

$db = new Uc112GroupRetirementScopePdo();
$result = $repository->findUnnotifiedBySource($db, 'GRUP', $source, true, 42, true);
$sql = (string) ($db->queries[0]['sql'] ?? '');
$params = $db->queries[0]['params'] ?? [];
$assert('Scoped lock query returns empty fake result', $result === []);
$assert('Exact source/type/IDPAG SQL predicates',
    str_contains($sql, 'i.SOURCE_TYPE = ?')
    && str_contains($sql, 'i.SOURCE_ID = ?')
    && str_contains($sql, 'i.IDPAG = ?'));
$assert('Exact source/type/IDPAG bound parameters',
    $params === ['GRUP', $source, 42]);
$assert('Verified-retired ledger exclusion is explicit',
    str_contains($sql, 'redsys_verified_intent_retirement')
    && str_contains($sql, "i.STATUS = 'CANCELLED'")
    && str_contains($sql, 'BINARY r.DS_ORDER = BINARY i.DS_ORDER'));
$assert('Pending intent rows locked while operation transaction active',
    str_ends_with(trim($sql), 'FOR UPDATE'));
$assert('Lookup remains bounded to at most 2 rows',
    str_contains($sql, 'LIMIT 2'));

$legacy = new Uc112GroupRetirementScopePdo();
$repository->findUnnotifiedBySource($legacy, 'GRUP', $source, false, 42, false);
$legacySql = (string) ($legacy->queries[0]['sql'] ?? '');
$assert('Explicit opt-out remains legacy-compatible',
    !str_contains($legacySql, 'redsys_verified_intent_retirement')
    && !str_contains($legacySql, 'FOR UPDATE'));

$missing = new Uc112GroupRetirementScopePdo();
$missing->missingRetirementTable = true;
$oldIntent = ['UUID_INTENT' => 'synthetic-old-pending', 'STATUS' => 'PENDING'];
$missing->rows = [$oldIntent];
$got = $repository->findUnnotifiedBySource($missing, 'GRUP', $source, true, 42, true);
$fallback = (string) ($missing->queries[1]['sql'] ?? '');
$assert('Missing additive table preserves the existing pending block',
    $got === [$oldIntent] && count($missing->queries) === 2);
$assert('Fallback preserves IDPAG scoping and FOR UPDATE',
    ($missing->queries[1]['params'] ?? []) === ['GRUP', $source, 42]
    && str_contains($fallback, 'i.IDPAG = ?')
    && str_ends_with(trim($fallback), 'FOR UPDATE'));
$assert('Fallback never fabricates bank-verified retirement',
    !str_contains($fallback, 'redsys_verified_intent_retirement'));

$broken = new Uc112GroupRetirementScopePdo();
$broken->unrelatedSqlFailure = true;
$propagated = false;
try {
    $repository->findUnnotifiedBySource($broken, 'GRUP', $source, true, 42, true);
} catch (PDOException $error) {
    $propagated = ($error->errorInfo[1] ?? null) === 1142;
}
$assert('Unrelated SQL errors are not swallowed', $propagated);

// The independent repository-only mode can be run when an authenticated
// checkout cannot be materialized. It NEVER accredits the missing source wiring.
$repositoryOnly = in_array('--repository-only', $argv ?? [], true);
if (!$repositoryOnly) {
// Source wiring: audit the actual service, not a duplicated reimplementation.
$owner = @file_get_contents(__DIR__ . '/../src/Service/RedsysGroupPaymentIntentService.php');
$normalized = is_string($owner) ? preg_replace('~//[^\r\n]*~', '', $owner) : null;
$assert('GRUP producer passes exclusion, IDPAG and locking arguments',
    is_string($normalized)
    && preg_match(
        "~findUnnotifiedBySource\s*\(\s*\\\$sifDb\s*,\s*'GRUP'\s*,\s*\\\$eventSourceId\s*,\s*true\s*,\s*\\\$idpag\s*,\s*true\s*\)~s",
        $normalized
    ) === 1);
$assert('GRUP transaction and operation lock precede pending lookup',
    is_string($owner)
    && ($begin = strpos($owner, '$sifDb->beginTransaction()')) !== false
    && ($lock = strpos($owner, '$this->operations->findByUuid(')) !== false
    && ($lookup = strpos($owner, '$this->intentRecords->findUnnotifiedBySource(')) !== false
    && $begin < $lock && $lock < $lookup);

}
$expected = $repositoryOnly ? 11 : 13;
if ($repositoryOnly) {
    echo '[NOT EXECUTED] 2 GRUP service call-site checks (--repository-only)' . PHP_EOL;
}
echo "UC-112 GRUP scoped locked lookup: {$passed} PASS / {$failed} FAIL; mode="
    . ($repositoryOnly ? 'repository-only' : 'complete-owner-source') . PHP_EOL;
exit($failed === 0 && $passed === $expected ? 0 : 1);
