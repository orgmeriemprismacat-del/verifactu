<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptFiscalDocumentReader;

final class Uc088FakeDocumentStatement extends PDOStatement
{
    private ?array $current = null;
    public array $seen = [];

    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool
    {
        $uuid = (string) ($params[0] ?? '');
        $this->seen[] = $uuid;
        $this->current = $this->rows[$uuid] ?? null;
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->current ?? false;
    }
}

final class Uc088FakeDocumentPDO extends PDO
{
    private Uc088FakeDocumentStatement $statement;
    public string $lastQuery = '';
    public function __construct(array $rows, private bool $open = true)
    {
        $this->statement = new Uc088FakeDocumentStatement($rows);
    }
    public function inTransaction(): bool { return $this->open; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->lastQuery = $query;
        return $this->statement;
    }
    public function readIds(): array { return $this->statement->seen; }
}

$uuid1 = '11111111-1111-4111-8111-111111111111';
$uuid2 = '22222222-2222-4222-8222-222222222222';
$record = static fn (string $uuid, string $num): array => [
    'UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => $num,
    'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_COBRAMENT' => 'PARTIAL',
    'ESTAT_AEAT' => 'PENDING',
];
$rows = [$uuid1 => $record($uuid1, 'A-1'), $uuid2 => $record($uuid2, 'A-2')];
$receipt = ['ok' => true, 'uuid_payment' => '33333333-3333-4333-8333-333333333333',
    'new_invoice_uuid' => null,
    'invoice_allocations' => [
        ['uuid_factura' => $uuid1, 'amount' => '100.00'],
        ['uuid_factura' => $uuid2, 'amount' => '100.00'],
    ],
];

$pass = 0;
$check = static function (string $name, callable $fn) use (&$pass): void {
    if ($fn() !== true) throw new RuntimeException('FAIL: ' . $name);
    ++$pass;
    echo "PASS {$name}\n";
};
$reject = static function (string $name, int $code, callable $run) use ($check): void {
    $check($name, static function () use ($run, $code): bool {
        try { $run(); } catch (SifException $e) { return $e->getCode() === $code; }
        return false;
    });
};

$db = new Uc088FakeDocumentPDO($rows);
$projected = (new SharedReceiptFiscalDocumentReader())->projectLocked($db, $receipt, '200.00');
$check('N invoice document projection', static fn (): bool =>
    ($projected['fiscal_document_count'] ?? null) === 2
    && ($projected['fiscal_document_scope'] ?? null) === 'MULTIPLE'
    && ($projected['status'] ?? null) === 'PROCESSED'
);
$check('all fiscal invoices reread under row locks', static fn (): bool =>
    $db->readIds() === [$uuid1, $uuid2] && str_contains($db->lastQuery, 'FOR UPDATE')
);
$check('queue retains anchor and one CHARGE', static fn (): bool =>
    $projected['uuid_factura'] === $uuid1
    && $projected['uuid_payment'] === $receipt['uuid_payment']
);
$single = $receipt;
$single['invoice_allocations'] = [['uuid_factura' => $uuid1, 'amount' => '200.00']];
$check('single invoice remains compatible', static function () use ($rows, $single, $uuid1): bool {
    $r = (new SharedReceiptFiscalDocumentReader())->projectLocked(new Uc088FakeDocumentPDO($rows), $single, '200.00');
    return $r['fiscal_document_count'] === 1 && $r['uuid_factura'] === $uuid1;
});
$reject('requires active transaction', 409,
    static fn () => (new SharedReceiptFiscalDocumentReader())->projectLocked(new Uc088FakeDocumentPDO($rows, false), $receipt, '200.00'));
$reject('missing second invoice aborts settlement', 409,
    static fn () => (new SharedReceiptFiscalDocumentReader())->projectLocked(new Uc088FakeDocumentPDO([$uuid1 => $rows[$uuid1]]), $receipt, '200.00'));
$reject('mismatched receipt amount aborts settlement', 409,
    static fn () => (new SharedReceiptFiscalDocumentReader())->projectLocked(new Uc088FakeDocumentPDO($rows), $receipt, '199.99'));
$bad = $receipt;
$bad['invoice_allocations'][1]['uuid_factura'] = $uuid1;
$reject('duplicate invoice aborts settlement', 409,
    static fn () => (new SharedReceiptFiscalDocumentReader())->projectLocked(new Uc088FakeDocumentPDO($rows), $bad, '200.00'));
$badRows = $rows;
$badRows[$uuid2]['ESTAT_FACTURA'] = 'DRAFT';
$reject('non-issued invoice aborts settlement', 409,
    static fn () => (new SharedReceiptFiscalDocumentReader())->projectLocked(new Uc088FakeDocumentPDO($badRows), $receipt, '200.00'));
$bad = $receipt;
$bad['invoice_allocations'][0]['uuid_factura'] = 'not-uuid';
$reject('bad invoice UUID rejected', 422,
    static fn () => (new SharedReceiptFiscalDocumentReader())->projectLocked(new Uc088FakeDocumentPDO($rows), $bad, '200.00'));

echo "UC-088 precommit fiscal reader: {$pass} PASS / 0 FAIL (simulated PDO, no DB)" . PHP_EOL;
