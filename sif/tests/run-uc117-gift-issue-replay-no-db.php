<?php

declare(strict_types=1);
/**
 * UC-117/UC-017 — exercise the actual original ISSUE event validator and
 * CommercialEntitlementRepository with PDO protocol doubles. No MySQL,
 * network, new gift, migration, payment, email or fiscal mutation.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\CommercialEntitlementReplayEvidence;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;

final class Uc117IssuePdo extends PDO
{
    public bool $active = true;
    public array $rows = [];
    public int $writes = 0;
    public array $queries = [];

    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!str_starts_with(ltrim($query), 'SELECT * FROM commercial_entitlement_event')
            || !str_contains($query, "ACTION = 'ISSUE'")
            || !str_contains($query, 'LIMIT 2 FOR UPDATE')) {
            if (str_starts_with(ltrim($query), 'UPDATE')
                || str_starts_with(ltrim($query), 'INSERT')) {
                $this->writes++;
            }
            throw new LogicException('Unexpected ISSUE proof SQL');
        }
        return new Uc117IssueStmt($this);
    }
}
final class Uc117IssueStmt extends PDOStatement
{
    private array $params = [];
    public function __construct(private Uc117IssuePdo $db) {}
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        if (count($this->params) !== 1 || !is_string($this->params[0])) {
            throw new LogicException('ISSUE proof must bind only entitlement UUID');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return array_values(array_filter($this->db->rows, fn(array $event): bool =>
            ($event['UUID_ENTITLEMENT'] ?? null) === $this->params[0]
            && ($event['ACTION'] ?? null) === 'ISSUE'
        ));
    }
}

$uuid = '00000000-0000-4000-8000-000000000001';
$origin = '00000000-0000-4000-8000-000000000002';
$codeHash = hash('sha256', 'UC117-SYNTHETIC-ISSUED-GIFT');
$cause = 'GIFT|ENTITLEMENT|REGAL:500';
$issuedAt = '2026-10-17 10:00:00';
$entitlement = [
    'UUID_ENTITLEMENT'=>$uuid,
    'ENTITLEMENT_TYPE'=>'GIFT',
    'CODE_HASH'=>$codeHash,
    'ORIGIN_UUID_OPERATION'=>$origin,
    'IDEMPOTENCY_KEY'=>$cause,
    'ISSUED_AT'=>$issuedAt,
    'STATUS'=>'ACTIVE',
];
$event = [
    'UUID_ENTITLEMENT'=>$uuid,
    'ACTION'=>'ISSUE',
    'RESULT'=>'SUCCESS',
    'FROM_STATUS'=>null,
    'TO_STATUS'=>'ACTIVE',
    'UUID_OPERATION'=>$origin,
    'ACTOR_TYPE'=>'SYSTEM',
    'CAUSATION_ID'=>$cause,
    'REASON_CODE'=>'UC017_GIFT_PURCHASE',
    'OCCURRED_AT'=>$issuedAt,
    'CHANGESET_JSON'=>json_encode([
        'holder_state'=>'UNCLAIMED',
        'code_hash'=>$codeHash,
    ], JSON_THROW_ON_ERROR),
];
$passed = 0;
$assert = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    $passed++;
    echo "PASS $label\n";
};
$reject = static function (callable $run, string $label) use ($assert): void {
    try { $run(); }
    catch (SifException $error) {
        $assert($error->getCode() === 409, $label);
        return;
    }
    throw new RuntimeException('ISSUE proof accepted invalid evidence: '.$label);
};
$repository = new CommercialEntitlementRepository(new UuidGenerator());
$db = new Uc117IssuePdo();
$db->rows=[$event];

$repository->assertIssuedGiftEvent($db, $entitlement, $origin, $cause);
$assert(true, 'valid issued gift has unique committed ISSUE proof');
$assert(count($db->queries)===1 && $db->writes===0,
    'issue verification is one locking SELECT with no DML');
$repository->assertIssuedGiftEvent($db,array_replace($entitlement,['STATUS'=>'CONSUMED']),
    $origin,$cause);
$assert($db->writes===0, 'a consumed GIFT can still prove its original issuance');

$db->rows=[];
$reject(static fn()=> $repository->assertIssuedGiftEvent($db,$entitlement,$origin,$cause),
    'existing right with no ISSUE event cannot return replay success');
$db->rows=[$event,$event];
$reject(static fn()=> $repository->assertIssuedGiftEvent($db,$entitlement,$origin,$cause),
    'duplicate original ISSUE events are not an idempotent replay');
$db->rows=[$event];
$reject(static fn()=> $repository->assertIssuedGiftEvent($db,$entitlement,'wrong-origin',$cause),
    'GIFT cannot replay another purchase operation');
$reject(static fn()=> $repository->assertIssuedGiftEvent($db,$entitlement,$origin,'wrong-cause'),
    'GIFT ISSUE causation must be exactly the original');
$reject(static fn()=> $repository->assertIssuedGiftEvent($db,
    array_replace($entitlement,['CODE_HASH'=>hash('sha256','OTHER')]),$origin,$cause),
    'code hash of issued entitlement must match original event');
$reject(static fn()=> $repository->assertIssuedGiftEvent($db,
    array_replace($entitlement,['ENTITLEMENT_TYPE'=>'PROMO']),$origin,$cause),
    'only GIFT entitlements can use this replay contract');
$reject(static fn()=> $repository->assertIssuedGiftEvent($db,
    array_replace($entitlement,['ISSUED_AT'=>'2026-10-17 10:00:01']),$origin,$cause),
    'issued date cannot be silently altered');

foreach ([
    ['failed ISSUE',['RESULT'=>'FAILED']],
    ['changed destination status',['TO_STATUS'=>'CONSUMED']],
    ['invalid original source',['FROM_STATUS'=>'DRAFT']],
    ['different operation',['UUID_OPERATION'=>'other-operation']],
    ['wrong actor type',['ACTOR_TYPE'=>'USER']],
    ['wrong reason',['REASON_CODE'=>'OTHER']],
    ['changed original timestamp',['OCCURRED_AT'=>'2026-10-17 10:00:01']],
    ['missing cause',['CAUSATION_ID'=>null]],
    ['malformed JSON',['CHANGESET_JSON'=>'{broken']],
    ['changed gift hash',['CHANGESET_JSON'=>json_encode([
        'holder_state'=>'UNCLAIMED','code_hash'=>hash('sha256','other')
    ],JSON_THROW_ON_ERROR)]],
    ['wrong initial holder state',['CHANGESET_JSON'=>json_encode([
        'holder_state'=>'CLAIMED','code_hash'=>$codeHash
    ],JSON_THROW_ON_ERROR)]],
] as [$label,$changes]) {
    $db->rows=[array_replace($event,$changes)];
    $reject(static fn()=> $repository->assertIssuedGiftEvent($db,$entitlement,$origin,$cause),
        $label);
}
$db->rows=[$event];
$db->active=false;
try {
    $repository->assertIssuedGiftEvent($db,$entitlement,$origin,$cause);
    throw new RuntimeException('Allowed non-transactional ISSUE replay');
} catch (LogicException $error) {
    $assert($error->getMessage()==='GIFT_ENTITLEMENT_TRANSACTION_REQUIRED',
        'ISSUE event lookup requires active transaction');
}
$assert($db->writes === 0,
    'all accepted and rejected ISSUE proofs had zero side effects');
echo "UC117/UC017 original ISSUE replay: $passed PASS, actual PHP repository, no DB.\n";
