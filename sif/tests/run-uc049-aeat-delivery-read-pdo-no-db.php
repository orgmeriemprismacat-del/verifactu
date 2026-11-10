<?php

declare(strict_types=1);

/**
 * Real AEAT delivery gate against PDO doubles. No SQL writer, SMTP, SOAP,
 * MySQL or fiscal queue mutation.
 */
if (PHP_SAPI !== 'cli') exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\AeatInvoiceDeliveryGate;

final class FiscalMailGateDb extends PDO
{
    public array $rows = [];
    public bool $transaction = false;
    public int $mode = PDO::ERRMODE_EXCEPTION;
    public bool $fail = false;
    public int $reads = 0;

    public function __construct() {}
    public function inTransaction(): bool { return $this->transaction; }
    public function getAttribute(int $attribute): mixed {
        return $attribute === PDO::ATTR_ERRMODE ? $this->mode : null;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (!str_starts_with(ltrim($query), 'SELECT ')
            || str_contains($query, 'FOR UPDATE') || str_contains($query, 'LOCK ')
            || !str_contains($query, 'FROM factura f')
            || !str_contains($query, 'FROM fiscal_queue qq')
            || !str_contains($query, 'FROM factura_registres rr')) {
            throw new RuntimeException('Gate must use only independent read-only joins');
        }
        ++$this->reads;
        return $this->fail ? false : new FiscalMailGateStatement($this);
    }
}

final class FiscalMailGateStatement extends PDOStatement
{
    public function __construct(private FiscalMailGateDb $db) {}
    public function execute(?array $params = null): bool {
        if ($params !== ['11111111-2222-4333-8444-555555555555']) {
            throw new RuntimeException('Invoice identity must be bound');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        if ($mode !== PDO::FETCH_ASSOC) throw new RuntimeException('Expected associative rows');
        return $this->db->rows;
    }
    public function errorCode(): ?string { return '00000'; }
}
$uuid = '11111111-2222-4333-8444-555555555555';
$db = new FiscalMailGateDb();
$db->rows = [[
    'INVOICE_STATUS' => 'ISSUED', 'INVOICE_AEAT' => 'ACCEPTED',
    'RECORD_ORDER' => 4, 'QUEUE_ORDER' => '4', 'RECORD_TYPE' => 'ALTA',
    'RECORD_AEAT' => 'ACCEPTED', 'QUEUE_STATUS' => 'SENT',
    'RECORD_SENT_AT' => '2026-11-10 10:00:00', 'QUEUE_SENT_AT' => '2026-11-10 10:00:00',
    'RECORD_RESPONSE' => '{"estado_registro":"Correcto","requires_review":false,"duplicate":false,"response_sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}',
]];
$gate = new AeatInvoiceDeliveryGate();
$assert = static function (bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo 'PASS ' . $label . "\n";
};
$assert($gate->inspect($db, $uuid) === ['ready' => true, 'reason' => 'AEAT_ACCEPTED'],
    'accepted matching ALTA');
$assert($db->reads === 1, 'read exactly one immutable invoice projection');
$db->rows = [];
$assert(($gate->inspect($db, $uuid)['reason'] ?? '') === 'INVOICE_MISSING',
    'missing invoice fail closed');
$db->rows = [$db->rows[0] ?? ['INVOICE_STATUS'=>'ISSUED']];
$assert($gate->inspect($db, $uuid)['ready'] === false, 'incomplete projection rejected');
$db->transaction = true;
try { $gate->inspect($db, $uuid); throw new RuntimeException('transaction admitted'); }
catch (\Prisma\Sif\Exception\SifException $e) {
    $assert($e->getCode() >= 400, 'transaction denied');
}
$db->transaction = false;
$db->mode = PDO::ERRMODE_SILENT;
try { $gate->inspect($db, $uuid); throw new RuntimeException('silent PDO admitted'); }
catch (\Prisma\Sif\Exception\SifException $e) {
    $assert($e->getCode() >= 400, 'silent PDO denied');
}
$db->mode = PDO::ERRMODE_EXCEPTION;
$db->fail = true;
try { $gate->inspect($db, $uuid); throw new RuntimeException('failed read admitted'); }
catch (\Prisma\Sif\Exception\SifException $e) {
    $assert($e->getCode() >= 400, 'failed query denied');
}
echo "UC-049 AEAT PDO read boundary: 7/7 assertions PASS (synthetic)\n";
