<?php

declare(strict_types=1);

// UC-011 false-return PDO regressions. No MySQL, no fiscal/financial writes.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Repository\HistoricalInvoiceLegacyCoverageRepository;
use Prisma\Sif\Repository\HistoricalInvoiceRectificationLinkRepository;
use Prisma\Sif\Service\HistoricalInvoiceMigrationPreflight;
use Prisma\Sif\Service\HistoricalRectificationEvidence;

final class Uc011SilentStatement extends PDOStatement
{
    public function __construct(private bool $successful, private ?string $sqlState = '00000') {}

    public function errorCode(): ?string { return $this->sqlState; }

    public function execute(?array $params = null): bool
    {
        return $this->successful;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed
    {
        return false;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return false;
    }
}

final class Uc011SilentPdo extends PDO
{
    public array $sql = [];

    public function __construct(private string $failingTable, private bool $prepareFails = false,
        private ?string $sqlState = '00000') {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        if ($this->prepareFails && str_contains($query, $this->failingTable)) {
            return false;
        }
        return new Uc011SilentStatement(!str_contains($query, $this->failingTable), $this->sqlState);
    }
}

$repo = new HistoricalInvoiceMigrationRepository(new UuidGenerator());
$claims = new HistoricalInvoiceLegacyCoverageRepository();
$rectifications = new HistoricalInvoiceRectificationLinkRepository();
$preflight = new HistoricalInvoiceMigrationPreflight();

$payload = [
    'idempotency_key' => 'HISTORIC|FACT:A2024/1', 'num_visible' => 'A2024/1',
    'series' => 'A', 'year' => 2024, 'num_seq' => 1,
    'type' => 'F1', 'issue_date' => '2024-02-01 12:00:00',
    'invoice_status' => 'HISTORICAL', 'payment_status' => 'UNKNOWN',
    'aeat_status' => 'NO_VERIFACTU', 'source_channel' => 'MIGRACIO',
    'source_type' => 'HISTORIC_WEB_FACTURES',
    'billing' => ['name' => 'Synthetic', 'nif' => 'TEST0001'],
    'created_by' => 'synthetic-reviewer',
    'issuer' => ['nif' => 'G00000001'],
    'totals' => ['import_base' => '10.00', 'taxable_base' => '10.00', 'total' => '10.00'],
    'lines' => [[
        'concept' => 'Synthetic historical invoice', 'quantity' => '1.00',
        'unit_price' => '10.00', 'base' => '10.00', 'total' => '10.00',
    ]],
    'relations' => [[
        'source_type' => 'HISTORIC_WEB_FACTURES', 'source_id' => 9123,
        'relation_type' => 'HISTORIC_LINK',
    ]],
];

$passed = 0;
$failed = [];
$check = static function (string $name, callable $run) use (&$passed, &$failed): void {
    try {
        $run();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $error) {
        $failed[] = $name . ':' . get_class($error);
        echo "[FAIL] {$name}\n";
    }
};
$mustReject = static function (callable $run): void {
    try {
        $run();
    } catch (SifException $error) {
        if ($error->getCode() === 503) return;
        throw $error;
    }
    throw new RuntimeException('Unchecked PDO failure returned success');
};
$reflect = static function (string $name, array $args) use ($repo): void {
    (new ReflectionMethod($repo, $name))->invokeArgs($repo, $args);
};
foreach ([
    ['findByIdempotencyKey','SELECT * FROM factura',[$payload['idempotency_key'],true]],
    ['insertInvoice','INSERT INTO factura',[$payload,'synthetic-uuid',[]]],
    ['insertLines','INSERT INTO factura_linia',[$payload,'synthetic-uuid']],
    ['insertRelations','INSERT INTO fact_rels',[$payload,'synthetic-uuid']],
] as [$name, $fragment, $args]) {
    foreach ([false,true] as $prepareFails) {
        $check($name.'-'.($prepareFails ? 'prepare-false' : 'execute-false'),
            static function () use ($repo,$name,$fragment,$args,$prepareFails,$reflect,$mustReject): void {
                $db = new Uc011SilentPdo($fragment,$prepareFails);
                $arguments = array_merge([$db],$args);
                $mustReject(static fn () => $name === 'findByIdempotencyKey'
                    ? $repo->findByIdempotencyKey(...$arguments)
                    : $reflect($name,$arguments));
            });
    }
}
foreach (['INSERT INTO historical_invoice_legacy_coverage', 'SELECT SOURCE_TYPE'] as $fragment) {
    foreach ([false,true] as $prepareFails) {
        $check('claim-'.$fragment.'-'.($prepareFails?'prepare':'execute'),
            static function () use ($claims,$fragment,$prepareFails,$mustReject):void {
                $db = new Uc011SilentPdo($fragment,$prepareFails);
                $mustReject(static fn () => str_starts_with($fragment, 'INSERT')
                    ? $claims->claim($db,9123,'synthetic-uuid','synthetic-key')
                    : $claims->findClaim($db,9123));
            });
    }
}
foreach ([false,true] as $prepareFails) {
    $check('R-original-'.($prepareFails?'prepare':'execute'),
        static function () use ($rectifications,$prepareFails,$mustReject):void {
            $db = new Uc011SilentPdo('FROM factura WHERE UUID_FACTURA', $prepareFails);
            $r = [
                'series' => 'R', 'type' => 'R4', 'legacy_id' => 9124,
                'issuer' => ['nif' => 'G00000001'],
                'rectification' => HistoricalRectificationEvidence::prepare([
                    'rectification' => [
                        'original_link_verified' => true,
                        'mode_verified' => true,
                        'reason_verified' => true,
                        'original_legacy_id' => 9123,
                        'original_uuid_factura' => '11111111-2222-3333-4444-555555555555',
                        'original_num_visible' => 'A2024/101',
                        'mode' => 'DIFERENCIES',
                        'reason' => 'RETORN_PARCIAL',
                        'review_reference' => 'UC011-SYNTHETIC-REVIEW-9123',
                    ],
                ], 9124),
            ];
            $mustReject(static fn () => $rectifications->reconcile($db,$r,
                ['uuid_factura'=>'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee']));
        });
    $check('number-preflight-'.($prepareFails?'prepare':'execute'),
        static function () use ($preflight,$prepareFails,$mustReject,$payload):void {
            $db = new Uc011SilentPdo('FROM factura', $prepareFails);
            $mustReject(static fn () => $preflight->assertSafe($db,$payload));
        });
}
// Successful execute() does not prove a valid read when ERRMODE_SILENT
// reports HY000 or cannot provide SQLSTATE. Never treat a failed fetch as EOF.
foreach (['HY000', null] as $state) {
    foreach (['lookup', 'insert'] as $operation) {
        $check('claim-sqlstate-' . $operation . '-' . ($state ?? 'NULL'),
            static function () use ($claims, $mustReject, $operation, $state): void {
                $db = new Uc011SilentPdo('unrelated-table', false, $state);
                $mustReject(static fn () => $operation === 'lookup'
                    ? $claims->findClaim($db, 9123)
                    : $claims->claim($db, 9123, 'synthetic-uuid', 'synthetic-key'));
            });
    }
}
echo json_encode([
    'suite'=>'uc011-pdo-false-returns',
    'passed'=>$passed,'failed'=>count($failed),'failures'=>$failed,
    'real_mysql'=>'NOT_EXECUTED', 'fiscal_write'=>false,
], JSON_THROW_ON_ERROR), "\n";
exit($passed === 20 && $failed === [] ? 0 : 1);
