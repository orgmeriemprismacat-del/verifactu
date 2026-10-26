<?php
declare(strict_types=1);

/** Pure fake-PDO regression of the actual SIF/PAY overlap policy. No MySQL,
 * HTTP, payment, DDL or environment credentials. */
require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc130CourseCheckoutContext;

final class Uc130ReviewFakeStatement extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, ...$args): array { return $this->rows; }
}
final class Uc130ReviewFakePDO extends PDO
{
    public string $lastSql = '';
    public function __construct(private array $rows = [], private bool $active = true) {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'SELECT group_id,commercial_version,payload_hash,snapshot_json')
            || !str_contains($query, "state='REVIEW'")
            || (!str_contains($query, ' FOR SHARE') && !str_contains($query, ' FOR UPDATE'))) {
            throw new LogicException('Unexpected query in UC130 REVIEW policy test');
        }
        $this->lastSql = $query;
        return new Uc130ReviewFakeStatement($this->rows);
    }
}

$group = '00000000-0000-4000-a000-000000000011';
$make = static function (array $ids, ?string $scope = null) use ($group): array {
    $scope ??= $group;
    $snapshot = ['contract_version'=>'UC130-PAYMENT-SNAPSHOT-V1',
        'group_id'=>$scope, 'commercial_version'=>1, 'enrollment_ids'=>$ids, 'lines'=>[], 'total_cents'=>100];
    return ['group_id'=>$scope, 'commercial_version'=>1, 'payload_hash'=>Uc130CourseCheckoutContext::hash($snapshot),
        'snapshot_json'=>json_encode($snapshot, JSON_THROW_ON_ERROR)];
};
$checks = 0;
$allows = static function (array $rows, array $selected, string $label, bool $shared=false) use ($group, &$checks): void {
    $db = new Uc130ReviewFakePDO($rows);
    Uc130CourseCheckoutContext::assertNoReviewedOverlap($db, $group, $selected, $shared);
    if (!str_contains($db->lastSql, $shared ? ' FOR SHARE' : ' FOR UPDATE')) throw new RuntimeException('Wrong lock: '.$label);
    ++$checks;
};
$denies = static function (array $rows, array $selected, string $label) use ($group, &$checks): void {
    try { Uc130CourseCheckoutContext::assertNoReviewedOverlap(new Uc130ReviewFakePDO($rows), $group, $selected); }
    catch (SifException $e) {
        if ($e->getCode() !== 409) throw new RuntimeException('Wrong rejection for '.$label, 0, $e);
        ++$checks; return;
    }
    throw new RuntimeException('Unsafe REVIEW accepted: '.$label);
};
$allows([], [1], 'no incident');
$denies([$make([1,2])], [1,2], 'exact overlap');
$denies([$make([1,2])], [1], 'subset overlap');
$denies([$make([1,2])], [2], 'last member overlap');
$allows([$make([1,2])], [3], 'disjoint');
$allows([$make([1,2])], [3], 'disjoint shared lock', true);
$denies([$make([1,2]),$make([4])], [4], 'second reviewed outbox');
$brokenJson = $make([1]); $brokenJson['snapshot_json'] = '{invalid';
$denies([$brokenJson], [3], 'unreadable evidence');
$brokenHash = $make([1]); $brokenHash['payload_hash'] = str_repeat('a', 64);
$denies([$brokenHash], [3], 'hash mismatch');
$denies([$make(['1'])], [3], 'non-integer ID');
$denies([$make([0])], [3], 'zero ID');
$denies([$make([1], 'different-group')], [3], 'wrong group');
$wrongVersion=$make([1]);$wrongVersion['commercial_version']=2;
$denies([$wrongVersion], [3], 'wrong commercial version');
$denies([$make([2,1])], [3], 'unsorted REVIEW member IDs');
$denies([$make([1,1])], [3], 'duplicate REVIEW member IDs');
$denies([$make(range(1,201))], [300], 'oversized snapshot');
try {
    Uc130CourseCheckoutContext::assertNoReviewedOverlap(new Uc130ReviewFakePDO([], false), $group, [1]);
    throw new RuntimeException('Missing transaction accepted');
} catch (LogicException $e) { ++$checks; }
echo "UC130 REVIEW SIF/PAY pure production policy: {$checks} PASS (fake PDO, no MySQL)\n";
