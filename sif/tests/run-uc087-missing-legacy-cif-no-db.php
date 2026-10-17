<?php

declare(strict_types=1);

// UC-087: source repository is real. Only PDO/statement return synthetic rows.
// No database connection, migrations, secrets, HTTP or invoice issuance.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentBillingPartyRepository;

final class Uc087BillingStatement extends PDOStatement
{
    public function __construct(private array|false $item) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->item;
    }
}
final class Uc087BillingNoDb extends PDO
{
    public function __construct(private array|false $entity) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'FROM entitats')) {
            throw new RuntimeException('Unexpected query in UC087 repository no-DB test');
        }
        return new Uc087BillingStatement($this->entity);
    }
}
$passed = 0;
$ok = static function (string $label, callable $call) use (&$passed): void {
    $call();
    ++$passed;
    echo "PASS UC087 legacy fiscal document: {$label}\n";
};
$reject = static function (int $status, callable $call): void {
    try {
        $call();
    } catch (SifException $error) {
        if ($error->getCode() === $status) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException('Repository admitted invalid fiscal source');
};
$repository = new InvoiceBeforePaymentBillingPartyRepository();
$entity = ['ID' => 7, 'CIF' => 'B12345678', 'RAO' => 'Entitat sintètica',
    'ADRECA' => 'Carrer 1', 'CP' => '08001', 'POBLACIO' => 'Barcelona',
    'ID_RESP' => null];

$ok('normal entity preserves legacy CIF', static function () use ($repository, $entity): void {
    $row = $repository->loadByEntityId(new Uc087BillingNoDb($entity), 7);
    if ($row['nif'] !== 'B12345678') throw new RuntimeException('Legacy CIF changed');
});
$missing = $entity;
$missing['CIF'] = '';
$ok('missing CIF fails with unchanged default policy', static function () use ($repository, $missing, $reject): void {
    $reject(409, static fn() => $repository->loadByEntityId(new Uc087BillingNoDb($missing), 7));
});
$ok('explicit replacement allows reading missing CIF only', static function () use ($repository, $missing): void {
    $row = $repository->loadByEntityId(new Uc087BillingNoDb($missing), 7, true);
    if ($row['nif'] !== '' || $row['name'] !== 'Entitat sintètica') {
        throw new RuntimeException('Unexpected legacy entity mutation');
    }
});
$ok('declared mode preserves an existing CIF', static function () use ($repository, $entity): void {
    $row = $repository->loadByEntityId(new Uc087BillingNoDb($entity), 7, true);
    if ($row['nif'] !== 'B12345678') throw new RuntimeException('Existing CIF lost');
});
$noName = $missing;
$noName['RAO'] = '';
$ok('missing legal name remains fatal in declared mode', static function () use ($repository, $noName, $reject): void {
    $reject(409, static fn() => $repository->loadByEntityId(new Uc087BillingNoDb($noName), 7, true));
});
$ok('missing entity remains fatal', static function () use ($repository, $reject): void {
    $reject(409, static fn() => $repository->loadByEntityId(new Uc087BillingNoDb(false), 7, true));
});
$ok('invalid entity ID rejected before SQL', static function () use ($repository, $entity, $reject): void {
    $reject(422, static fn() => $repository->loadByEntityId(new Uc087BillingNoDb($entity), 0, true));
});
$badResponsible = $entity;
$badResponsible['ID_RESP'] = -3;
$ok('invalid responsible still blocks issuance', static function () use ($repository, $badResponsible, $reject): void {
    $reject(409, static fn() => $repository->loadByEntityId(
        new Uc087BillingNoDb($badResponsible), 7, true
    ));
});
if ($passed !== 8) throw new RuntimeException('UC087 repository coverage count changed');
echo "UC087 real billing repository with PDO doubles: {$passed}/8 PASS\n";
