<?php

declare(strict_types=1);

/**
 * UC-016: pure GRUP notification composition, no MySQL, SMTP, filesystem or HTTP.
 * Uses the real NotificationMailComposer with PDO statement doubles and tests
 * that the fiscal PDFs of individual participants NEVER reach the responsible.
 */
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\NotificationMailComposer;

final class GroupReceiptMailStmt extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->rows[0] ?? false;
    }
}

final class GroupReceiptMailPdo extends PDO
{
    public int $queries = 0;
    public function __construct(private array $responses) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        if (str_contains($query, 'FROM respGrups')) {
            return new GroupReceiptMailStmt($this->responses['responsibles'] ?? []);
        }
        if (str_contains($query, 'FROM payment_transaction')) {
            return new GroupReceiptMailStmt($this->responses['payment'] ?? []);
        }
        throw new RuntimeException('Unexpected query: ' . substr($query, 0, 30));
    }
}

$paymentId = '11111111-1111-4111-8111-111111111111';
$invoiceA = '22222222-2222-4222-8222-222222222222';
$invoiceB = '33333333-3333-4333-8333-333333333333';
$email = 'responsable@example.invalid';
$dsOrder = '770000000001';
$payload = [
    'source_type' => 'GRUP',
    'confirmation_scope' => 'RECEIPT_ONLY',
    'ds_order' => $dsOrder,
    'idpag' => 940,
    'inscription_ids' => [701, 702],
    'receipt_amount' => '80.00',
    'uuid_payment' => $paymentId,
    'invoice_allocations' => [
        ['uuid_factura' => $invoiceA, 'num_visible' => 'SECRET-A-701', 'amount' => '30.00'],
        ['uuid_factura' => $invoiceB, 'num_visible' => 'SECRET-A-702', 'amount' => '50.00'],
    ],
    'recipient_resolution' => 'LEGACY_RESP_GRUPS_IDPAG_EMAIL_HASH',
];
$row = [
    'UUID_NOTIFICATION' => '44444444-4444-4444-8444-444444444444',
    'TEMPLATE_CODE' => 'GROUP_RECEIPT_CONFIRMED',
    'TEMPLATE_VERSION' => 'v1',
    'RECIPIENT_TYPE' => 'RESPONSABLE_GRUP',
    'RECIPIENT_HASH' => hash('sha256', $email),
    'UUID_PAYMENT' => $paymentId,
    'UUID_FACTURA' => null,
    'PAYLOAD_JSON' => json_encode($payload, JSON_THROW_ON_ERROR),
];
$payment = [
    'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED',
    'DS_ORDER' => $dsOrder, 'IDPAG' => 940, 'IMPORT' => '80.00',
];
$passed = 0;
$failed = [];
$assert = static function (bool $condition, string $reason): void {
    if (!$condition) throw new RuntimeException($reason);
};
$run = static function (
    array $sourceRow,
    array $sourcePayment,
    array $responsibles
): array {
    $sif = new GroupReceiptMailPdo(['payment' => [$sourcePayment]]);
    $legacy = new GroupReceiptMailPdo(['responsibles' => $responsibles]);
    $result = (new NotificationMailComposer())->prepare($sif, $legacy, $sourceRow, '');
    return [$result, $sif->queries, $legacy->queries];
};
$test = static function (string $label, callable $body) use (&$passed, &$failed): void {
    try { $body(); ++$passed; }
    catch (Throwable $e) { $failed[] = $label . ': ' . $e->getMessage(); }
};
$mustReject = static function (callable $body): void {
    try { $body(); }
    catch (Throwable $e) { return; }
    throw new RuntimeException('Unsafe group email unexpectedly composed');
};
$withPayload = static function (array $value) use ($row): array {
    $next = $row;
    $next['PAYLOAD_JSON'] = json_encode($value, JSON_THROW_ON_ERROR);
    return $next;
};

$test('valid receipt-only: no individual PDF or fiscal reference in mail', static function () use (
    $run, $row, $payment, $email, $assert
): void {
    [$result, $sqlSif, $sqlLegacy] = $run($row, $payment, [['CORREU' => $email]]);
    $assert(($result['ready'] ?? false) === true, 'Receipt is not ready');
    $assert($result['to'] === $email, 'Wrong responsible recipient');
    $assert($result['attachments'] === [], 'Individual PDFs must not be attached');
    $assert($sqlSif === 1 && $sqlLegacy === 1, 'Unexpected database reads');
    $assert(str_contains($result['text'], '80.00 EUR'), 'Missing exact receipt amount');
    $assert(str_contains($result['text'], 'no acredita necessàriament'), 'Missing receipt-only caveat');
    $assert(!str_contains($result['text'], 'SECRET-A-701')
        && !str_contains($result['html'], 'SECRET-A-702'), 'Leaked individual invoice reference');
});
$test('no mutation of immutable outbox input', static function () use ($run, $row, $payment, $email, $assert): void {
    $before = $row;
    $run($row, $payment, [['CORREU' => $email]]);
    $assert($row === $before, 'Composer mutated outbox row');
});

$badRows = [
    'changed recipient hash' => array_replace($row, ['RECIPIENT_HASH' => hash('sha256', 'other@example.invalid')]),
    'unexpected template recipient type' => array_replace($row, ['RECIPIENT_TYPE' => 'ALUMNE']),
    'payment identity mismatch' => array_replace($row, ['UUID_PAYMENT' => '99999999-9999-4999-8999-999999999999']),
    'wrong version' => array_replace($row, ['TEMPLATE_VERSION' => 'v2']),
];
foreach ($badRows as $label => $invalid) {
    $test($label, static fn () => $mustReject(
        static fn () => $run($invalid, $payment, [['CORREU' => $email]])
    ));
}
foreach ([
    'wrong source_type' => ['source_type' => 'PACK'],
    'wrong scope' => ['confirmation_scope' => 'PAID_FULL'],
    'wrong lookup contract' => ['recipient_resolution' => 'ARBITRARY_EMAIL'],
    'duplicate enrollment' => ['inscription_ids' => [701, 701]],
    'invalid enrollment' => ['inscription_ids' => [701, 0]],
    'no enrollments' => ['inscription_ids' => []],
    'invalid receipt amount' => ['receipt_amount' => '80.001'],
    'wrong charged total' => ['receipt_amount' => '79.99'],
    'duplicate fiscal allocation' => ['invoice_allocations' => [
        ['uuid_factura' => $invoiceA, 'amount' => '30.00'],
        ['uuid_factura' => $invoiceA, 'amount' => '50.00'],
    ]],
    'allocation sum mismatch' => ['invoice_allocations' => [
        ['uuid_factura' => $invoiceA, 'amount' => '30.00'],
        ['uuid_factura' => $invoiceB, 'amount' => '49.99'],
    ]],
] as $label => $overrides) {
    $bad = $withPayload(array_replace($payload, $overrides));
    $test($label, static fn () => $mustReject(
        static fn () => $run($bad, $payment, [['CORREU' => $email]])
    ));
}
foreach ([
    'rejected charge' => ['ESTAT' => 'REJECTED'],
    'refund rather than charge' => ['TIPUS_MOVIMENT' => 'REFUND'],
    'wrong group IDPAG' => ['IDPAG' => 941],
    'wrong confirmed amount' => ['IMPORT' => '79.99'],
    'wrong bank DS_ORDER' => ['DS_ORDER' => '770000000002'],
] as $label => $overrides) {
    $badPayment = array_replace($payment, $overrides);
    $test($label, static fn () => $mustReject(
        static fn () => $run($row, $badPayment, [['CORREU' => $email]])
    ));
}
$test('ambiguous duplicate group responsible', static fn () => $mustReject(
    static fn () => $run($row, $payment, [
        ['CORREU' => $email], ['CORREU' => 'other@example.invalid'],
    ])
));
$test('responsible address changed after settlement', static fn () => $mustReject(
    static fn () => $run($row, $payment, [['CORREU' => 'other@example.invalid']])
));

echo json_encode([
    'scope' => 'UC016_PRIVATE_GROUP_MAIL_NO_DB_NO_NETWORK',
    'passed' => $passed,
    'failed' => count($failed),
    'failures' => $failed,
    'smtp_sent' => false,
    'fiscal_pdf_exposed' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 1);
