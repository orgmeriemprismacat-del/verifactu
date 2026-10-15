<?php

declare(strict_types=1);

// Read-only repository fixtures; no MySQL, invoice issuance or PDF worker.
require dirname(__DIR__) . '/src/Repository/InvoiceReadRepository.php';

final class Uc007ReadStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private Uc007ReadPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->rows = $this->db->resolve($this->sql, $params ?? []);
        return true;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->rows === []) return false;
        $row = array_shift($this->rows);
        return is_array($row) ? array_values($row)[$column] : $row;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed
    {
        return $this->rows === [] ? false : array_shift($this->rows);
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

final class Uc007ReadPdo extends PDO
{
    public array $queries = [];
    public function __construct(public array $edges = [], public array $relations = [],
        public string|false $pdfStatus = false, public bool $custodied = false) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT')) throw new RuntimeException('Read query expected');
        return new Uc007ReadStatement($this, $query);
    }
    public function exec(string $statement): int|false { throw new RuntimeException('Write forbidden'); }
    public function resolve(string $sql, array $params): array
    {
        $this->queries[] = [$sql, $params];
        if (count($this->queries) > 30) throw new RuntimeException('Traversal did not terminate');
        if (str_contains($sql, 'SELECT UUID_FACTURA_RECTIFICADA')) {
            return array_column(array_values(array_filter($this->edges,
                fn ($r) => in_array($r['UUID_FACTURA_RECTIFICATIVA'], $params, true))), 'UUID_FACTURA_RECTIFICADA');
        }
        if (str_contains($sql, 'SELECT UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA')) {
            return array_values(array_filter($this->edges, fn ($r) =>
                in_array($r['UUID_FACTURA_RECTIFICATIVA'], $params, true)
                || in_array($r['UUID_FACTURA_RECTIFICADA'], $params, true)));
        }
        if (str_contains($sql, 'FROM fact_rels')) {
            $inherited = str_contains($sql, "RELATION_TYPE <> 'RECTIFIES'");
            return array_values(array_filter($this->relations, fn ($r) =>
                in_array($r['UUID_FACTURA'], $params, true)
                && (!$inherited || $r['RELATION_TYPE'] !== 'RECTIFIES')));
        }
        if (str_contains($sql, 'JOIN factura rect')) {
            return array_values(array_filter($this->edges, fn ($r) =>
                in_array($r['UUID_FACTURA_RECTIFICATIVA'], $params, true)
                || in_array($r['UUID_FACTURA_RECTIFICADA'], $params, true)));
        }
        if (str_contains($sql, 'FROM document_job')) return $this->pdfStatus === false ? [] : [$this->pdfStatus];
        if (str_contains($sql, 'FROM factura_documents')) return $this->custodied ? [1] : [];
        if (str_contains($sql, 'SUM(pa.IMPORT_ASSIGNAT)')) return [['UUID_PAYMENT' => 'payment-1', 'IMPORT_ASSIGNAT' => '10.25']];
        throw new RuntimeException('Unexpected repository SQL');
    }
}

$repo = new Prisma\Sif\Repository\InvoiceReadRepository();
$edge = fn ($rect, $original) => ['UUID_FACTURA_RECTIFICATIVA' => $rect, 'UUID_FACTURA_RECTIFICADA' => $original];
$relation = fn ($id, $invoice, $type) => ['ID' => $id, 'UUID_FACTURA' => $invoice, 'RELATION_TYPE' => $type];
$assert = static function (bool $condition): void { if (!$condition) throw new RuntimeException('Fixture expectation failed'); };
$cases = [
    'A-R1-R2 retains direct relation and resolves ancestors' => static function () use ($repo, $edge, $relation, $assert): void {
        $db = new Uc007ReadPdo([$edge('r2', 'r1'), $edge('r1', 'a')],
            [$relation(1, 'a', 'PARTICIPANT'), $relation(2, 'r1', 'RECTIFIES'), $relation(3, 'r2', 'RECTIFIES')]);
        $r = $repo->findResolvedRelations($db, 'r2');
        $assert(array_column($r, 'ID') === [3, 1]);
        $assert($r[0]['RELATION_RESOLUTION'] === 'DIRECT' && $r[1]['RELATION_RESOLUTION'] === 'RECTIFIED_ORIGIN');
        $assert($r[1]['RESOLVED_FOR_UUID'] === 'r2');
    },
    'cyclic ancestry terminates without duplicate inherited relations' => static function () use ($repo, $edge, $relation, $assert): void {
        $db = new Uc007ReadPdo([$edge('r2', 'a'), $edge('a', 'r2')], [$relation(1, 'a', 'PARTICIPANT')]);
        $assert(count($repo->findResolvedRelations($db, 'r2')) === 1);
        $assert(count($db->queries) === 4);
    },
    'multiple originals both contribute relations' => static function () use ($repo, $edge, $relation, $assert): void {
        $db = new Uc007ReadPdo([$edge('r2', 'a'), $edge('r2', 'b')],
            [$relation(1, 'a', 'PARTICIPANT'), $relation(2, 'b', 'PARTICIPANT')]);
        $assert(array_column($repo->findResolvedRelations($db, 'r2'), 'ID') === [1, 2]);
    },
    'full fiscal family returns both generations from original' => static function () use ($repo, $edge, $assert): void {
        $db = new Uc007ReadPdo([$edge('r1', 'a'), $edge('r2', 'r1')]);
        $assert(count($repo->findRectifications($db, 'a')) === 2);
        $params = $db->queries[array_key_last($db->queries)][1];
        $assert(count(array_unique($params)) === 3 && in_array('r2', $params, true));
    },
    'PDF job state remains authoritative over old custodied document' => static function () use ($repo, $assert): void {
        $db = new Uc007ReadPdo(pdfStatus: 'PENDING', custodied: true);
        $assert($repo->latestPdfStatus($db, 'a') === 'PENDING' && count($db->queries) === 1);
    },
    'custodied PDF without job reports READY without enqueue' => static function () use ($repo, $assert): void {
        $db = new Uc007ReadPdo(custodied: true);
        $assert($repo->latestPdfStatus($db, 'a') === 'READY');
    },
    'missing PDF and job report NOT_ENQUEUED' => static function () use ($repo, $assert): void {
        $assert($repo->latestPdfStatus(new Uc007ReadPdo(), 'a') === 'NOT_ENQUEUED');
    },
    'reconciliation payment read remains available' => static function () use ($repo, $assert): void {
        $assert($repo->findReconciliationPayments(new Uc007ReadPdo(), 'a')[0]['IMPORT_ASSIGNAT'] === '10.25');
    },
];
$passed = 0;
foreach ($cases as $name => $case) {
    try { $case(); echo '[PASS] ', $name, PHP_EOL; $passed++; }
    catch (Throwable $error) { echo '[FAIL] ', $name, ': ', $error->getMessage(), PHP_EOL; }
}
echo "UC-007 document read: {$passed}/", count($cases), " passed", PHP_EOL;
exit($passed === count($cases) ? 0 : 1);
