<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\CommercialEntitlementLifecycleAudit;

final class Uc117AuditPDO extends PDO
{
    public bool $active = true;
    public string $engine = 'InnoDB';
    public array $counts = [];
    public array $queries = [];
    public ?string $broken = null;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!str_starts_with(ltrim($query), 'SELECT ')) {
            throw new LogicException('Only SELECT statements allowed in UC117 audit');
        }
        return new Uc117AuditPDOStatement($this, 'engines');
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!str_starts_with(ltrim($query), 'SELECT ')) {
            throw new LogicException('Only SELECT statements allowed in UC117 audit');
        }
        if ($this->broken === $query) { return false; }
        foreach (CommercialEntitlementLifecycleAudit::queryPlan() as $name => $sql) {
            if ($query === $sql) { return new Uc117AuditPDOStatement($this, $name); }
        }
        throw new LogicException('Unrecognized UC117 read-only SQL');
    }
}
final class Uc117AuditPDOStatement extends PDOStatement
{
    public function __construct(private Uc117AuditPDO $db, private string $name) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($this->name !== 'engines') { throw new LogicException('Unexpected fetchAll'); }
        return [
            ['TABLE_NAME'=>'commercial_entitlement','ENGINE'=>$this->db->engine],
            ['TABLE_NAME'=>'commercial_entitlement_event','ENGINE'=>$this->db->engine],
        ];
    }
    public function fetchColumn(int $column = 0): mixed
    {
        return $this->db->counts[$this->name] ?? '0';
    }
}
$passed = 0;
$check = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $name); }
    $passed++;
    echo 'PASS ' . $name . "\n";
};
$reject = static function (callable $call, string $message) use ($check): void {
    try { $call(); } catch (Throwable $e) {
        $check($e->getMessage() === $message, 'reject ' . $message);
        return;
    }
    throw new RuntimeException('Accepted forbidden UC117 audit case: ' . $message);
};
$service = new CommercialEntitlementLifecycleAudit();
$plan = CommercialEntitlementLifecycleAudit::queryPlan();
$check(count($plan) === 14, 'fourteen integrity queries present');
$check(array_reduce($plan, static fn($carry,$sql) => $carry
    && preg_match('/^SELECT\b/i', trim($sql)) === 1
    && preg_match('/\b(UPDATE|INSERT|DELETE|ALTER|DROP|TRUNCATE)\b/i', $sql) === 0, true),
    'query plan read-only');
$db = new Uc117AuditPDO();
$db->counts = ['entitlements'=>'3','events'=>'8'];
$good = $service->inspect($db);
$check($good['structural_checks_passed'] === true && $good['finding_counts'] === [],
    'non-empty clean ledger is structurally consistent');
$check($good['lifecycle_complete'] === false && $good['environment_verified'] === false
    && $good['production_authorized'] === false, 'no implicit UC or production GO');
$check($good['totals'] === ['entitlements'=>3,'events'=>8], 'only aggregated totals');
$check(count($db->queries) === 15 && $db->active, 'all reads, caller transaction left intact');
$check(!str_contains(json_encode($good, JSON_THROW_ON_ERROR), 'holder'),
    'no holder identity in result');
$bad = new Uc117AuditPDO();
$bad->counts = ['entitlements'=>'3','events'=>'8',
    'consumed_missing_proof'=>'2', 'duplicate_action_causation'=>'1'];
$findings = $service->inspect($bad);
$check($findings['structural_checks_passed'] === false
    && $findings['finding_counts'] === [
        'consumed_missing_proof'=>2,'duplicate_action_causation'=>1,
    ], 'multiple consistency failures reported as counts');
$orphan = new Uc117AuditPDO();
$orphan->counts = ['entitlements'=>'3','events'=>'5','entitlements_without_event'=>'1'];
$check($service->inspect($orphan)['finding_counts'] === ['entitlements_without_event'=>1],
    'existing entitlements must have an event trail');
$claimedHistorical = new Uc117AuditPDO();
$claimedHistorical->counts = ['entitlements'=>'3', 'events'=>'5', 'gift_claimed_without_claim_event'=>'2'];
$check($service->inspect($claimedHistorical)['finding_counts'] === ['gift_claimed_without_claim_event'=>2],
    'claimed historical GIFT requires review if CLAIM event absent');
$noIssue = new Uc117AuditPDO();
$noIssue->counts = ['entitlements'=>'3','events'=>'8','gift_missing_matching_issue_event'=>'2'];
$check($service->inspect($noIssue)['finding_counts']
    === ['gift_missing_matching_issue_event'=>2],
    'GIFT without original ISSUE/SUCCESS with matching origin and cause is counted');
$duplicateIssue = new Uc117AuditPDO();
$duplicateIssue->counts = ['entitlements'=>'3','events'=>'8','gift_duplicate_issue_events'=>'1'];
$check($service->inspect($duplicateIssue)['finding_counts']
    === ['gift_duplicate_issue_events'=>1],
    'GIFT with more than one ISSUE event is counted for manual review');
$reservedNoEvent = new Uc117AuditPDO();
$reservedNoEvent->counts = ['entitlements'=>'3','events'=>'8',
    'gift_reserved_without_matching_event'=>'1'];
$check($service->inspect($reservedNoEvent)['finding_counts']
    === ['gift_reserved_without_matching_event'=>1],
    'GIFT reserved without valid RESERVE event is counted');
$consumedOrphan = new Uc117AuditPDO();
$consumedOrphan->counts = ['entitlements'=>'3','events'=>'8',
    'gift_consumed_without_matching_reserve_event'=>'2'];
$check($service->inspect($consumedOrphan)['finding_counts']
    === ['gift_consumed_without_matching_reserve_event'=>2],
    'GIFT consume with no same-causation original RESERVE event is counted');
$noEvents = new Uc117AuditPDO(); $noEvents->counts = ['entitlements'=>'2','events'=>'0'];
$check($service->inspect($noEvents)['structural_checks_passed'] === false,
    'non-empty entitlement ledger with no events is not consistent');
$empty = new Uc117AuditPDO();
$check($service->inspect($empty)['structural_checks_passed'] === false,
    'empty schema is not a successful lifecycle verification');
$noTxn = new Uc117AuditPDO(); $noTxn->active = false;
$reject(static fn()=>$service->inspect($noTxn),
    'UC117 audit requires an active read-only transaction');
$wrongEngine = new Uc117AuditPDO(); $wrongEngine->engine = 'MyISAM';
$reject(static fn()=>$service->inspect($wrongEngine), 'UC117_INNODB_REQUIRED');
$invalid = new Uc117AuditPDO(); $invalid->counts['entitlements'] = 'oops';
$reject(static fn()=>$service->inspect($invalid), 'UC117_AUDIT_COUNT_INVALID');
$overflow = new Uc117AuditPDO(); $overflow->counts['entitlements'] = '999999999999999999999999';
$reject(static fn()=>$service->inspect($overflow), 'UC117_AUDIT_COUNT_INVALID');
$broken = new Uc117AuditPDO(); $broken->broken = $plan['events'];
$reject(static fn()=>$service->inspect($broken), 'UC117_AUDIT_QUERY_FAILED');
echo "UC117 entitlement structural audit: $passed PASS, PDO double, no DB.\n";
