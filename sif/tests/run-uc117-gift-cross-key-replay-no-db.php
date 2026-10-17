<?php

declare(strict_types=1);

/**
 * UC-117/UC-018 — real GIFT repository, synthetic PDO protocol.
 * A new request key for an already consumed SAME destination must reuse the
 * original COMMITTED CONSUME/RESERVE chain; never trust status alone.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;

final class Uc117CrossKeyPDO extends PDO
{
    public bool $active = true;
    public array $consume = [];
    public array $reserve = [];
    public array $extraConsume = [];
    public array $extraReserve = [];
    public array $queries = [];
    public int $writes = 0;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!str_starts_with(ltrim($query), 'SELECT * FROM commercial_entitlement_event')
            || !str_contains($query, 'LIMIT 2 FOR UPDATE')) {
            if (str_starts_with(ltrim($query), 'UPDATE') || str_starts_with(ltrim($query), 'INSERT')) {
                $this->writes++;
            }
            throw new LogicException('Unexpected GIFT replay SQL');
        }
        return new Uc117CrossKeyStmt($this, $query);
    }
}
final class Uc117CrossKeyStmt extends PDOStatement
{
    private array $params = [];
    public function __construct(private Uc117CrossKeyPDO $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        if (str_contains($this->sql, "ACTION = 'CONSUME'")) {
            if (count($this->params) !== 2) throw new LogicException('Consumption lookup parameters changed');
        } elseif (count($this->params) !== 3) {
            throw new LogicException('Reservation lookup parameters changed');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, "ACTION = 'CONSUME'")) {
            $rows = array_merge($this->db->consume, $this->db->extraConsume);
            return array_values(array_filter($rows, fn(array $r): bool =>
                ($r['UUID_ENTITLEMENT'] ?? '') === $this->params[0]
                && ($r['ACTION'] ?? '') === 'CONSUME'
                && ($r['UUID_OPERATION'] ?? '') === $this->params[1]
            ));
        }
        $rows = array_merge($this->db->reserve, $this->db->extraReserve);
        return array_values(array_filter($rows, fn(array $r): bool =>
            ($r['UUID_ENTITLEMENT'] ?? '') === $this->params[0]
            && ($r['ACTION'] ?? '') === $this->params[1]
            && ($r['CAUSATION_ID'] ?? '') === $this->params[2]
        ));
    }
}
$id = '00000000-0000-4000-8000-000000000001';
$dest = '00000000-0000-4000-8000-000000000002';
$cause = 'UC018|ORIGINAL-REDEEM-KEY';
$entitlement = [
    'UUID_ENTITLEMENT' => $id,
    'ENTITLEMENT_TYPE' => 'GIFT',
    'STATUS' => 'CONSUMED',
    'RESERVED_AT' => '2026-10-17 11:00:00',
    'CONSUMED_AT' => '2026-10-17 11:00:01',
    'CONSUMED_UUID_OPERATION' => $dest,
];
$consumed = [
    'UUID_ENTITLEMENT' => $id,
    'ACTION' => 'CONSUME', 'RESULT' => 'SUCCESS',
    'FROM_STATUS' => 'RESERVED', 'TO_STATUS' => 'CONSUMED',
    'UUID_OPERATION' => $dest, 'CAUSATION_ID' => $cause,
];
$reserved = [
    'UUID_ENTITLEMENT' => $id,
    'ACTION' => 'RESERVE', 'RESULT' => 'SUCCESS',
    'FROM_STATUS' => 'ACTIVE', 'TO_STATUS' => 'RESERVED',
    'UUID_OPERATION' => null, 'CAUSATION_ID' => $cause,
];
$db = new Uc117CrossKeyPDO();
$repo = new CommercialEntitlementRepository(new UuidGenerator());
$checks = 0;
$test = static function (bool $passed, string $label) use (&$checks): void {
    if (!$passed) throw new RuntimeException('FAIL '.$label);
    $checks++; echo "PASS $label\n";
};
$reject = static function (callable $fn, string $label) use ($test): void {
    try { $fn(); }
    catch (SifException $e) {
        $test($e->getCode() === 409, $label);
        return;
    }
    throw new RuntimeException('Expected GIFT conflict: '.$label);
};
$db->consume = [$consumed]; $db->reserve = [$reserved];
$repo->assertCommittedConsumption($db, $entitlement, $dest);
$test(true, 'same consumed destination uses original COMMIT, independent of a new caller key');
$test(count($db->queries) === 2 && $db->writes === 0,
    'exactly two read-only locking proofs, no writes');
$test(str_contains($db->queries[0], "ACTION = 'CONSUME'")
    && str_contains($db->queries[1], 'CAUSATION_ID = ?'),
    'CONSUME proof precedes same-causation RESERVE proof');

$reject(static fn()=> $repo->assertCommittedConsumption($db, $entitlement, 'another-operation'),
    'different destination cannot reuse consumed gift');
$reject(static fn()=> $repo->assertCommittedConsumption($db,
    array_replace($entitlement, ['ENTITLEMENT_TYPE'=>'PROMO']), $dest),
    'wrong entitlement type is rejected');
$reject(static fn()=> $repo->assertCommittedConsumption($db,
    array_replace($entitlement, ['STATUS'=>'ACTIVE']), $dest),
    'ACTIVE gift does not masquerade as consumed');
$reject(static fn()=> $repo->assertCommittedConsumption($db,
    array_replace($entitlement, ['CONSUMED_AT'=>null]), $dest),
    'no persisted consumption time is rejected');
$reject(static fn()=> $repo->assertCommittedConsumption($db,
    array_replace($entitlement, ['RESERVED_AT'=>null]), $dest),
    'no original reservation time is rejected');

$db->consume = [];
$reject(static fn()=> $repo->assertCommittedConsumption($db, $entitlement, $dest),
    'missing CONSUME event is rejected');
$db->consume = [$consumed];
$db->extraConsume = [$consumed];
$reject(static fn()=> $repo->assertCommittedConsumption($db, $entitlement, $dest),
    'duplicate CONSUME events cannot be selected arbitrarily');
$db->extraConsume = [];
$db->consume = [array_replace($consumed, ['RESULT'=>'FAILED'])];
$reject(static fn()=> $repo->assertCommittedConsumption($db, $entitlement, $dest),
    'non-successful CONSUME event cannot prove redemption');
$db->consume = [array_replace($consumed, ['CAUSATION_ID'=>''])];
$reject(static fn()=> $repo->assertCommittedConsumption($db, $entitlement, $dest),
    'CONSUME without original cause is rejected');
$db->consume = [$consumed];

$db->reserve = [];
$reject(static fn()=> $repo->assertCommittedConsumption($db, $entitlement, $dest),
    'original RESERVE proof must exist');
$db->reserve = [$reserved];
$db->extraReserve = [$reserved];
$reject(static fn()=> $repo->assertCommittedConsumption($db, $entitlement, $dest),
    'duplicate original RESERVE events are rejected');
$db->extraReserve = [];
$db->reserve = [array_replace($reserved, ['CAUSATION_ID'=>'other-original-key'])];
$reject(static fn()=> $repo->assertCommittedConsumption($db, $entitlement, $dest),
    'RESERVE from another cause is rejected');
$db->reserve = [array_replace($reserved, ['FROM_STATUS'=>'CONSUMED'])];
$reject(static fn()=> $repo->assertCommittedConsumption($db, $entitlement, $dest),
    'impossible original reservation source state is rejected');
$db->reserve = [$reserved];

$db->active = false;
try { $repo->assertCommittedConsumption($db, $entitlement, $dest);
    throw new RuntimeException('Untransactional replay was accepted'); }
catch (LogicException $error) {
    $test($error->getMessage() === 'GIFT_ENTITLEMENT_TRANSACTION_REQUIRED',
        'GIFT replay requires active transaction');
}
$db->active = true;
$repo->assertCommittedConsumption($db, $entitlement, $dest);
$test($db->writes === 0, 'successful equivalent replay never mutates financial or GIFT records');
echo 'UC117 GIFT same-destination alternate-key immutable replay: '.$checks." PASS (no DB).\n";
