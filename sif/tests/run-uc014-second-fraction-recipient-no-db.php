<?php

declare(strict_types=1);

// Synthetic PDO only: no connection to a bank, MySQL, WEB, AEAT or fiscal ledger.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseReceiptFiscalRecipientGuard;
use Prisma\Sif\Service\FiscalRecipientIdentificationBoundary;

final class SubsequentFractionPdo extends PDO
{
    public function __construct(
        public array $headers = [],
        public array $snapshots = [],
        public bool $executeOk = true,
        public bool $prepareOk = true
    ) {}
    public function inTransaction(): bool { return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return $this->prepareOk ? new SubsequentFractionStmt($this, $query) : false;
    }
}
final class SubsequentFractionStmt extends PDOStatement
{
    private string $uuid = '';
    public function __construct(private SubsequentFractionPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->uuid = (string) ($params[0] ?? '');
        return $this->db->executeOk;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->db->headers[$this->uuid] ?? false;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        return $this->db->snapshots[$this->uuid] ?? false;
    }
}

$prior = ['country' => 'ES', 'nif' => '12345678Z'];
$current = ['country' => 'ES', 'nif' => '87654321X'];
$uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$db = new SubsequentFractionPdo(
    [$uuid => ['BILLING_NIF_CIF' => '12345678Z']],
    [$uuid => json_encode(['billing' => $prior], JSON_THROW_ON_ERROR)]
);
$guard = new CourseReceiptFiscalRecipientGuard();
$ok = 0;

$pass = static function (bool $value, string $label) use (&$ok): void {
    if (!$value) throw new RuntimeException($label);
    echo "PASS {$label}\n";
    ++$ok;
};
$reject = static function (callable $callback, string $label, int $code = 409) use (&$ok): void {
    try {
        $callback();
    } catch (SifException $error) {
        if ($error->getCode() !== $code) throw $error;
        echo "PASS {$label}\n";
        ++$ok;
        return;
    }
    throw new RuntimeException('Expected fiscal conflict: ' . $label);
};

$first = [['uuid_factura' => $uuid, 'amount' => '3.00']];
$guard->assertAllocationsMatch($db, [], $current);
$pass(true, 'fully settled old invoice does not constrain next independent receipt');
$guard->assertAllocationsMatch($db, $first, $prior);
$pass(true, 'current charge may collect existing invoice for the same recipient');
$reject(fn () => $guard->assertAllocationsMatch($db, $first, $current),
    'current charge cannot collect invoice of a different recipient');
$reject(fn () => $guard->assertAllocationsMatch(
    new SubsequentFractionPdo([$uuid => ['BILLING_NIF_CIF' => '00000000T']], $db->snapshots),
    $first, $prior
), 'header must match immutable fiscal ALTA');
$reject(fn () => $guard->assertAllocationsMatch(
    new SubsequentFractionPdo([$uuid => ['BILLING_NIF_CIF' => '12345678Z']], []),
    $first, $prior
), 'missing fiscal record fails closed');
$reject(fn () => $guard->assertAllocationsMatch($db, [$first[0], $first[0]], $prior),
    'duplicate allocation fails closed');
$reject(fn () => $guard->assertAllocationsMatch($db, [['uuid_factura'=>'wrong']], $prior),
    'invalid invoice UUID fails closed');
$reject(fn () => $guard->assertAllocationsMatch(
    new SubsequentFractionPdo($db->headers, $db->snapshots, true, false), $first, $prior
), 'silent prepare failure is retryable, never accepted', 503);
$reject(fn () => $guard->assertAllocationsMatch(
    new SubsequentFractionPdo($db->headers, $db->snapshots, false), $first, $prior
), 'silent execute failure is retryable, never accepted', 503);

// IDOtro is matched by documented country, type and exact original identifier.
$foreign = ['country'=>'FR', 'nif'=>'a-1234/7', 'id_type'=>'03', 'id_country'=>'FR'];
$matching = FiscalRecipientIdentificationBoundary::toAeatIdentifier($foreign);
CourseReceiptFiscalRecipientGuard::assertSameInvoiceRecipient($foreign, 'a-1234/7', $matching);
$pass(true, 'foreign fiscal identifier retains complete original classification');
$otherCountry = FiscalRecipientIdentificationBoundary::toAeatIdentifier([
    'country'=>'FR', 'nif'=>'a-1234/7', 'id_type'=>'03', 'id_country'=>'DE',
]);
$reject(fn () => CourseReceiptFiscalRecipientGuard::assertSameInvoiceRecipient(
    $foreign, 'a-1234/7', $otherCountry
), 'different foreign identifier country is not same recipient');

echo "PASS {$ok} subsequent-fraction fiscal recipient tests (no DB)\n";
