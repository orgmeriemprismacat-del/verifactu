<?php

declare(strict_types=1);

require dirname(__DIR__,2) . '/src/autoload.php';

use Prisma\Sif\Service\LateDiscountFamilyReservedLotFence as Fence;

final class ReservationFenceStmt extends PDOStatement
{
    public function __construct(private array $rows, private bool $ok) {}
    public function execute(?array $params = null): bool { return $this->ok; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}
final class ReservationFencePdo extends PDO
{
    public bool $active = true;
    public bool $executeOk = true;
    public bool $prepared = false;
    public array $rows = [];
    public bool $tableExists = false;
    public bool $metadataWorks = true;
    public int $reservationReads = 0;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->prepared = true;
        if (str_contains($query, 'information_schema.TABLES')) {
            return new ReservationFenceStmt($this->tableExists
                ? [['TABLE_NAME'=>'uc090_family_payer_lot_reservation']] : [], $this->metadataWorks);
        }
        if (!str_contains($query, 'FOR UPDATE') || !str_contains($query, 'uc090_family_payer_lot_reservation')) {
            throw new RuntimeException('Wrong reservation lock SQL');
        }
        ++$this->reservationReads;
        return new ReservationFenceStmt($this->rows, $this->executeOk);
    }
}
$n = 0;
$ok = static function (bool $assertion, string $label) use (&$n): void {
    if (!$assertion) throw new RuntimeException('UC090 reservation fence: '.$label);
    ++$n;
};
$deny = static function (Closure $run, string $label) use ($ok): void {
    try { $run(); } catch (DomainException|LogicException|RuntimeException) { $ok(true, $label); return; }
    throw new RuntimeException('Expected deny: '.$label);
};
$id = '11111111-1111-4111-8111-111111111111';
$request = '22222222-2222-4222-8222-222222222222';
$db = new ReservationFencePdo();
putenv('SIF_ENV=development');
putenv('SIF_UC090_FAMILY_OWNER_ALLOCATION_DEV_ENABLED=0');
$ok(Fence::isReserved($db, $id) === false, 'flag OFF keeps old source');
$ok($db->reservationReads === 0, 'no DDL avoids table reads');
putenv('SIF_UC090_FAMILY_OWNER_ALLOCATION_DEV_ENABLED=1');
$deny(fn() => Fence::isReserved($db, $id), 'enabled flag requires migration');
$db->tableExists = true;
$ok(Fence::isReserved($db, $id) === false, 'unreserved source allowed');
$ok($db->prepared, 'flag ON checks locked table');
$db->rows = [['UUID_MOVEMENT'=>$id, 'REQUEST_ID'=>$request]];
$ok(Fence::isReserved($db, $id) === true, 'reserved original unavailable to FIFO');
$db->rows = [['UUID_MOVEMENT'=>$id, 'REQUEST_ID'=>'invalid']];
$deny(fn() => Fence::isReserved($db, $id), 'invalid reserved case denied');
$db->rows = [['UUID_MOVEMENT'=>'33333333-3333-4333-8333-333333333333', 'REQUEST_ID'=>$request]];
$deny(fn() => Fence::isReserved($db, $id), 'mismatched UUID denied');
$db->rows = [['UUID_MOVEMENT'=>$id, 'REQUEST_ID'=>$request], ['UUID_MOVEMENT'=>$id, 'REQUEST_ID'=>$request]];
$deny(fn() => Fence::isReserved($db, $id), 'duplicate reservation denied');
$db->rows=[]; $db->executeOk=false;
$deny(fn() => Fence::isReserved($db, $id), 'query failure denied');
$db->executeOk=true;
$deny(fn() => Fence::isReserved($db, 'invalid'), 'malformed fund UUID denied');
$db->active=false;
$deny(fn() => Fence::isReserved($db, $id), 'no transaction denied');
$db->active=true;
putenv('SIF_ENV=production');
$db->prepared=false;
$ok(Fence::isReserved($db, $id) === false, 'production feature OFF');
$ok($db->reservationReads > 0, 'production rechecks existing reservation table');
putenv('SIF_ENV=development');
putenv('SIF_UC090_FAMILY_OWNER_ALLOCATION_DEV_ENABLED=0');
$db->rows=[['UUID_MOVEMENT'=>$id,'REQUEST_ID'=>$request]];
$ok(Fence::isReserved($db,$id)===true,'flag OFF still protects captured reservations');
$db->metadataWorks=false;
$deny(fn()=>Fence::isReserved($db,$id),'metadata failure blocks spending even with flag OFF');
echo "$n PASS / 0 FAIL\n";
