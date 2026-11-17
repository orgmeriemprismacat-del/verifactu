<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Service/CoursePaymentFiscalMailAttachment.php';
require_once dirname(__DIR__) . '/src/Service/FiscalInvoiceMailAeatGate.php';

use Prisma\Sif\Service\FiscalInvoiceMailAeatGate;

final class InvoiceGateStatement extends PDOStatement
{
    private array $rows = [];

    public function __construct(private array $invoices, private bool $ok = true) {}

    public function execute(?array $params = null): bool
    {
        if (!$this->ok) return false;
        $this->rows = $this->invoices[$params[0] ?? ''] ?? [];
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

final class InvoiceGatePdo extends PDO
{
    public function __construct(
        private array $invoices,
        private bool $transaction = false,
        private bool $ok = true
    ) {}

    public function inTransaction(): bool { return $this->transaction; }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($query !== 'SELECT ESTAT_FACTURA, ESTAT_AEAT FROM factura WHERE UUID_FACTURA = ?') {
            throw new LogicException('Unexpected SQL');
        }
        return new InvoiceGateStatement($this->invoices, $this->ok);
    }
}

function assertPackMail(bool $condition, string $label): void
{
    if (!$condition) throw new RuntimeException($label);
    echo "PASS: {$label}\n";
}

function invoiceRow(string $status, string $fiscal = 'ISSUED'): array
{
    return [['ESTAT_FACTURA' => $fiscal, 'ESTAT_AEAT' => $status]];
}

$uuid1 = '11111111-1111-4111-8111-111111111111';
$uuid2 = '22222222-2222-4222-8222-222222222222';
$gate = new FiscalInvoiceMailAeatGate();
foreach (['ACCEPTED', 'ACCEPTED_WITH_ERRORS'] as $accepted) {
    assertPackMail(
        $gate->check(new InvoiceGatePdo([$uuid1 => invoiceRow($accepted)]), [$uuid1])
            === ['ready' => true],
        "Registered state {$accepted}"
    );
}
foreach (['PENDING', 'QUEUED', 'RETRY', 'PROCESSING'] as $state) {
    assertPackMail(
        $gate->check(new InvoiceGatePdo([$uuid1 => invoiceRow($state)]), [$uuid1])
            === ['ready' => false, 'reason' => 'WAIT_AEAT'],
        "Waiting state {$state}"
    );
}
foreach (['REJECTED', 'REVIEW', 'DEAD_LETTER', 'ERROR', 'NO_VERIFACTU', ''] as $state) {
    assertPackMail(
        $gate->check(new InvoiceGatePdo([$uuid1 => invoiceRow($state)]), [$uuid1])
            === ['ready' => false, 'reason' => 'REVIEW_AEAT'],
        "Review state {$state}"
    );
}
assertPackMail(
    $gate->check(new InvoiceGatePdo([
        $uuid1 => invoiceRow('ACCEPTED'),
        $uuid2 => invoiceRow('ACCEPTED_WITH_ERRORS'),
    ]), [$uuid1, $uuid2]) === ['ready' => true],
    'All PACK invoices registered'
);
assertPackMail(
    $gate->check(new InvoiceGatePdo([
        $uuid1 => invoiceRow('PENDING'),
        $uuid2 => invoiceRow('REJECTED'),
    ]), [$uuid1, $uuid2]) === ['ready' => false, 'reason' => 'REVIEW_AEAT'],
    'One rejected PACK invoice blocks all'
);
assertPackMail(
    $gate->check(new InvoiceGatePdo([
        $uuid1 => invoiceRow('ACCEPTED'),
        $uuid2 => invoiceRow('PENDING'),
    ]), [$uuid1, $uuid2]) === ['ready' => false, 'reason' => 'WAIT_AEAT'],
    'One pending PACK invoice blocks all'
);
assertPackMail(
    $gate->check(new InvoiceGatePdo([$uuid1 => invoiceRow('ACCEPTED')]), [$uuid1, $uuid1])
        === ['ready' => true],
    'Duplicate invoice allocations are idempotent'
);
foreach ([
    [new InvoiceGatePdo([], true), [$uuid1], 'Open transaction'],
    [new InvoiceGatePdo([]), ['bad'], 'Malformed UUID'],
    [new InvoiceGatePdo([]), [$uuid1], 'Missing invoice'],
    [new InvoiceGatePdo([$uuid1 => invoiceRow('ACCEPTED', 'DRAFT')]), [$uuid1], 'Unissued invoice'],
    [new InvoiceGatePdo([], false, false), [$uuid1], 'SQL error'],
    [new InvoiceGatePdo([$uuid1 => [invoiceRow('ACCEPTED')[0], invoiceRow('ACCEPTED')[0]]]), [$uuid1], 'Ambiguous row'],
] as [$db, $uuids, $label]) {
    try {
        $gate->check($db, $uuids);
        throw new RuntimeException('Expected fail closed: ' . $label);
    } catch (RuntimeException $error) {
        assertPackMail(!str_starts_with($error->getMessage(), 'Expected fail closed'), 'Fail closed: ' . $label);
    }
}
assertPackMail(
    $gate->check(new InvoiceGatePdo([]), []) === ['ready' => true],
    'Receipt without attached invoice stays receipt-only'
);

// Static consumer wiring: guard both PACK templates and recipient-scoped PACK,
// while leaving GRUP receipt-only notifications unchanged.
$root = dirname(__DIR__) . '/src/Service/';
$standard = file_get_contents($root . 'NotificationMailComposer.php');
$scoped = file_get_contents($root . 'RecipientScopedReceiptMailComposer.php');
$worker = file_get_contents($root . 'PrivatePaymentNotificationWorker.php');
assertPackMail(str_contains($standard, "['PACK_PAYMENT_CONFIRMED', 'PACK_RECEIPT_CONFIRMED']")
    && str_contains($standard, 'new FiscalInvoiceMailAeatGate()'), 'Standard PACK composer is gated');
assertPackMail(str_contains($scoped, "($scope['source_type'] ?? null) === 'PACK'")
    && str_contains($scoped, 'new FiscalInvoiceMailAeatGate()'), 'Scoped PACK composer is gated');
assertPackMail(str_contains($worker, "'WAIT_AEAT' => '+2 minutes'")
    && str_contains($worker, "'REVIEW_AEAT' => '+5 minutes'"), 'Worker postpones AEAT holds');
