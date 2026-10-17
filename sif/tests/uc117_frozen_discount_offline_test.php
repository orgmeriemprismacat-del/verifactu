<?php
declare(strict_types=1);
/** Tests the actual private reader, NOT flags, MySQL or a fiscal issuance. */
require dirname(__DIR__) . '/src/autoload.php';
final class Uc117FrozenPdo extends PDO
{
    public array $queries = [];
    public array $parameters = [];
    public function __construct(public array|false $row) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        return new Uc117FrozenStatement($this);
    }
}
final class Uc117FrozenStatement extends PDOStatement
{
    public function __construct(private Uc117FrozenPdo $db) {}
    public function execute(?array $params = null): bool { $this->db->parameters[] = $params; return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed { return $this->db->row; }
}
$base = ['IDPAG'=>12,'BASE_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
    'DISCOUNT_KIND'=>'UNIQUE','DISCOUNT_CODE'=>'SYNTHETIC_CODE','DISCOUNT_MODE'=>'PERCENT',
    'DISCOUNT_PCT'=>20,'PROMOTION_REF_ID'=>1];
$repository = new Prisma\Sif\Repository\LegacyCourseSnapshotRepository();
$method = (new ReflectionClass($repository))->getMethod('loadFrozenPromotionalDiscount');
$n = 0;
$assert = static function (bool $ok) use (&$n): void {
    if (!$ok) { throw new RuntimeException('Frozen snapshot contract failed'); }
    $n++;
};
foreach (['UNIQUE'=>'CODI_PROMO','MEETING'=>'TROBADES'] as $kind=>$origin) {
    $db = new Uc117FrozenPdo(array_replace($base,['DISCOUNT_KIND'=>$kind]));
    $result = $method->invoke($repository,$db,['ID'=>1,'A_PAGAR'=>'80.00'],12);
    $assert($result['base'] === '100.00' && $result['amount'] === '20.00'
        && $result['origin'] === $origin && $result['pct'] === 20);
    $assert(count($db->queries) === 1 && $db->parameters === [[1]]
        && str_contains($db->queries[0],'FROM course_enrollment_pricing_snapshot')
        && !str_contains($db->queries[0],'FROM promocions'));
}
foreach ([['IDPAG'=>13],['BASE_AMOUNT'=>'101.00'],['DISCOUNT_AMOUNT'=>'19.99'],
    ['NET_AMOUNT'=>'79.99'],['DISCOUNT_KIND'=>'UNKNOWN'],['DISCOUNT_MODE'=>'UNKNOWN'],
    ['DISCOUNT_CODE'=>'PRIVATE#CODE'],['DISCOUNT_PCT'=>101],['NET_AMOUNT'=>'8e1']]
    as $delta) {
    $db = new Uc117FrozenPdo(array_replace($base,$delta));
    try {
        $method->invoke($repository,$db,['ID'=>1,'A_PAGAR'=>'80.00'],12);
    } catch (Prisma\Sif\Exception\SifException $e) { $assert($e->getCode() === 409); continue; }
    throw new RuntimeException('Accepted inconsistent frozen field: '.array_key_first($delta));
}
$db = new Uc117FrozenPdo($base);
try {
    $method->invoke($repository,$db,['ID'=>1,'A_PAGAR'=>'79.99'],12);
    throw new LogicException('Accepted changed enrollment amount');
} catch (Prisma\Sif\Exception\SifException $e) { $assert($e->getCode() === 409); }
$db = new Uc117FrozenPdo(false);
$assert($method->invoke($repository,$db,['ID'=>1,'A_PAGAR'=>'80.00'],12) === null);
echo "UC117 frozen reader: $n checks PASS (PDO double; no MySQL/fiscal/flags)\n";
