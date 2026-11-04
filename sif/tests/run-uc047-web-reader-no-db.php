<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Repository/LegacySummaryRevisionRepository.php';
require dirname(__DIR__, 2) . '/web/app/PagamentRegalAutomatic.php';

use Prisma\Sif\Repository\LegacySummaryRevisionRepository;

final class Uc047WebReadConnection
{
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public bool $throwPrepare = false;
    public bool $throwBind = false;
    public bool $throwExecute = false;
    public bool $throwStore = false;
    public bool $throwFetch = false;
    public bool $failFetch = false;
    public array $queries = [];
    public function __construct(public array $rows) {}
    public function prepare(string $sql): Uc047WebReadStatement|false {
        $this->queries[] = $sql;
        if ($this->throwPrepare) throw new RuntimeException('private mysql host and user in error');
        return $this->failPrepare ? false : new Uc047WebReadStatement($this);
    }
}
final class Uc047WebReadStatement
{
    private array $bindings = [];
    // Mirror the native mysqli_stmt read-only property; do not invent num_rows().
    public readonly int $num_rows;
    public function __construct(private Uc047WebReadConnection $connection) {
        $this->num_rows = count($connection->rows);
    }
    public function bind_param(string $types, mixed &...$values): bool {
        if ($this->connection->throwBind) throw new RuntimeException('private bind diagnostics');
        return true;
    }
    public function execute(): bool {
        if ($this->connection->throwExecute) throw new RuntimeException('private execute diagnostics');
        return !$this->connection->failExecute;
    }
    public function store_result(): bool {
        if ($this->connection->throwStore) throw new RuntimeException('private store diagnostics');
        return true;
    }
    public function bind_result(mixed &...$values): bool {
        foreach ($values as &$value) $this->bindings[] =& $value;
        return true;
    }
    public function fetch(): bool {
        if ($this->connection->throwFetch) throw new RuntimeException('private fetch diagnostics');
        if ($this->connection->failFetch) return false;
        foreach (array_values($this->connection->rows[0]) as $index => $value) $this->bindings[$index] = $value;
        return true;
    }
}
$webPassed = 0;
function webCheck(bool $condition, string $label): void {
    global $webPassed;
    if (!$condition) throw new RuntimeException($label);
    $webPassed++;
    echo "[PASS] {$label}\n";
}
function webReject(callable $action, string $label, int $code): void {
    try { $action(); } catch (RuntimeException $error) {
        webCheck($error->getCode() === $code, $label); return;
    }
    throw new RuntimeException('Expected rejection: ' . $label);
}
$pageSource = file_get_contents(dirname(__DIR__, 2) . '/web/app/PagamentRegalAutomatic.php');
webCheck(is_string($pageSource) && !str_contains($pageSource, '->num_rows()'),
    'REGAL page constructor follows native mysqli_stmt num_rows property');
webCheck(str_contains($pageSource, 'if ($this->sifSummary !== null || $factura != -1)'),
    'REGAL page gives structured SIF state precedence over missing legacy FACT_REL');
webCheck(str_contains($pageSource, 'if (is_object($connexio->sentencia))'),
    'REGAL page preserves reader 503 when prepare returns false and closes only real statements');
$invoice = '11111111-1111-4111-8111-111111111111';
function webRow(string $state): array {
    global $invoice;
    return ['UUID_FACTURA'=>$invoice, 'VERSION_NO'=>'2', 'NUM_VISIBLE'=>'A2026/7',
        'ESTAT_COBRAMENT'=>$state, 'SNAPSHOT_HASH'=>LegacySummaryRevisionRepository::hash('A2026/7', $state)];
}
foreach (['PENDING','PARTIAL','PAID','OVERPAID','REFUNDED','PARTIALLY_REFUNDED'] as $state) {
    $connection = new Uc047WebReadConnection([webRow($state)]);
    $summary = SifLegacySummaryReader::read($connection, 'REGAL', 77);
    webCheck($summary['estat_cobrament'] === $state && $summary['revision'] === 2
        && SifLegacySummaryReader::paid($summary) === in_array($state, ['PAID','OVERPAID'], true),
        'Structured WEB reader accepts current ' . $state);
    webCheck(count($connection->queries) === 1 && str_starts_with($connection->queries[0], 'SELECT '),
        'WEB reader performs only a bound read for ' . $state);
}
webCheck(SifLegacySummaryReader::read(new Uc047WebReadConnection([]), 'REGAL', 77) === null, 'Untracked historical gift has no invented SIF state');
webReject(fn () => SifLegacySummaryReader::read(new Uc047WebReadConnection([webRow('PAID'),webRow('REFUNDED')]), 'REGAL',77),
    'Multiple invoice identities fail closed instead of picking a payment note',409);
foreach (['VERSION_NO'=>0, 'ESTAT_COBRAMENT'=>'PAID_IN_NOTES', 'SNAPSHOT_HASH'=>str_repeat('0',64), 'UUID_FACTURA'=>'invalid'] as $field=>$value) {
    $row=webRow('PAID'); $row[$field]=$value;
    webReject(fn () => SifLegacySummaryReader::read(new Uc047WebReadConnection([$row]),'REGAL',77), 'Corrupt WEB field '.$field.' is rejected',409);
}
$down = new Uc047WebReadConnection([webRow('PAID')]); $down->failPrepare=true;
webReject(fn () => SifLegacySummaryReader::read($down,'REGAL',77), 'Missing WEB projection never falls back to a paid marker',503);
$down->failPrepare=false; $down->failExecute=true;
webReject(fn () => SifLegacySummaryReader::read($down,'REGAL',77), 'Failed WEB query remains unavailable',503);
$down->failExecute = false;
foreach (['throwPrepare', 'throwBind', 'throwExecute', 'throwStore', 'throwFetch', 'failFetch'] as $driverFailure) {
    $broken = new Uc047WebReadConnection([webRow('PAID')]);
    $broken->{$driverFailure} = true;
    try {
        SifLegacySummaryReader::read($broken, 'REGAL', 77);
        throw new RuntimeException('Expected DB exception for ' . $driverFailure);
    } catch (RuntimeException $error) {
        webCheck($error->getCode() === 503 && $error->getMessage() === 'SIF_SUMMARY_UNAVAILABLE',
            'Strict mysqli ' . $driverFailure . ' is sanitized into 503 without paid fallback');
    }
}
$invalidEncoding = webRow('PAID');
$invalidEncoding['NUM_VISIBLE'] = "\xC3\x28";
webReject(fn () => SifLegacySummaryReader::read(new Uc047WebReadConnection([$invalidEncoding]), 'REGAL', 77),
    'Invalid UTF-8 in WEB summary is rejected as 409, not leaked JSON exception', 409);
webReject(fn () => SifLegacySummaryReader::read(new Uc047WebReadConnection([]),'REGAL',-1), 'Invalid source ID blocked before query',422);

// Invoke the real page's presentation predicates without DB, templates or transport.
$page = (new ReflectionClass(PagamentRegal::class))->newInstanceWithoutConstructor();
$reflection = new ReflectionClass($page);
$legacy = $reflection->getProperty('factrel'); $structured = $reflection->getProperty('sifSummary');
$paid = $reflection->getMethod('estaPagat'); $notice = $reflection->getMethod('avisEstatSif');
$transfer = $reflection->getMethod('__mostrarPagamentTransferencia');
webCheck($transfer->invoke($page, 1) === '', 'Disabled REGAL transfer returns a defined empty fragment');
$legacy->setValue($page,1234);
foreach (['PENDING','PARTIAL','REFUNDED','PARTIALLY_REFUNDED'] as $state) {
    $structured->setValue($page,['estat_cobrament'=>$state]);
    webCheck($paid->invoke($page) === false, 'Real REGAL page ignores stale FACT_REL for '.$state);
}
$structured->setValue($page,['estat_cobrament'=>'REFUNDED']);
webCheck(str_contains($notice->invoke($page),'retornat'), 'Real REGAL page displays the refund state');
$structured->setValue($page,['estat_cobrament'=>'PARTIAL']);
webCheck(str_contains($notice->invoke($page),'pagament parcial'), 'Real REGAL page does not offer the original full amount as a new partial balance');
$structured->setValue($page,['estat_cobrament'=>'PARTIALLY_REFUNDED']);
webCheck(str_contains($notice->invoke($page),'devolució parcial'), 'Real REGAL page separates partial refund from paid');
$legacy->setValue($page,0); $structured->setValue($page,['estat_cobrament'=>'PAID']);
webCheck($paid->invoke($page) === true, 'Real REGAL page recognises structured paid state without legacy invoice number');
$structured->setValue($page,null); $legacy->setValue($page,1234);
webCheck($paid->invoke($page) === true, 'Historical gift fallback is preserved when no SIF projection exists');
echo "UC-047 WEB reader/presentation no-DB: {$webPassed} PASS / 0 FAIL (no constructor, templates or HTTP execution)\n";
