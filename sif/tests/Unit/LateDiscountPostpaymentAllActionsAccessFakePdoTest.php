<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Service\LateDiscountPostpaymentCaseAccess;

/** Production authorizer; PDO simulates exact filtered, locked SELECT results. */
final class Uc090AllActionsAccessPdo extends PDO
{
    public bool $active = true;
    public bool $queryOk = true;
    public bool $ignoreGrantFilters = false;
    public int $reads = 0;
    public int $writes = 0;
    public array $case = [];
    public array $grants = [];
    public array $queries = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with($query, 'SELECT ') || !str_contains($query, 'FOR UPDATE')) {
            ++$this->writes;
            throw new LogicException('Authorizer must use locked SELECT only.');
        }
        ++$this->reads;
        $this->queries[] = $query;
        return new Uc090AllActionsAccessStatement($this, $query);
    }
    public function exec(string $statement): int|false
    { ++$this->writes; throw new LogicException('Authorizer must not write.'); }
}
final class Uc090AllActionsAccessStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private Uc090AllActionsAccessPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (!$this->db->queryOk) return false;
        if (str_contains($this->sql, 'FROM uc090_postpayment_request ')) {
            $this->rows = ($this->db->case['REQUEST_ID'] ?? null) === $params[0]
                ? [$this->db->case] : [];
        } elseif (str_contains($this->sql, 'FROM uc090_postpayment_reviewer_grant ')) {
            if (!str_contains($this->sql, 'REVOKED_AT IS NULL AND EXPIRES_AT>UTC_TIMESTAMP()')) {
                throw new LogicException('Live UTC expiration and revocation filters required.');
            }
            $this->rows = array_values(array_filter($this->db->grants, fn(array $grant): bool =>
                $this->db->ignoreGrantFilters || (
                    ($grant['REQUEST_ID'] ?? null) === $params[0]
                    && ($grant['ACTOR_ID'] ?? null) === $params[1]
                    && ($grant['ACTION_CODE'] ?? null) === $params[2]
                    && ($grant['REVOKED_AT'] ?? null) === null
                    && ($grant['EXPIRES_AT'] ?? '') > gmdate('Y-m-d H:i:s')
                )));
        } else throw new LogicException('Unknown authorizer query.');
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}

$actions = [
    'UC090_APPROVE_POSTPAY', 'UC090_AUTHORIZE_PRICE', 'UC090_ATTACH_PROOF',
    'UC090_REVIEW_PROOF', 'UC090_AUTHORIZE_PAYER', 'UC090_SETTLE_CREDIT',
    'UC090_SETTLE_REFUND', 'UC090_RECONCILE_NOTIFICATION',
    'UC090_AUTHORIZE_FAMILY_FISCAL', 'UC090_EXECUTE_FAMILY_FISCAL',
    'UC090_SETTLE_FAMILY_PAYER', 'UC090_SETTLE_FAMILY_CREDIT',
    'UC090_SETTLE_FAMILY_REFUND', 'UC090_NOTIFY_FAMILY_PAYER',
    'UC090_RECONCILE_FAMILY_NOTIFICATION',
];
$claim = [
    'request_id' => '44444444-4444-4444-8444-444444444444',
    'source_ref' => 'UC090.REQUEST.' . str_repeat('b', 64),
    'source_fingerprint' => str_repeat('a', 64), 'id_insc' => 42,
    'uuid_payment' => '11111111-1111-4111-8111-111111111111',
    'requested_discount_type' => 5, 'status' => 'PENDING_COMMERCIAL_REVIEW',
];
$fixture = static function (string $action) use ($claim): Uc090AllActionsAccessPdo {
    $db = new Uc090AllActionsAccessPdo();
    $db->case = [
        'REQUEST_ID' => $claim['request_id'], 'SOURCE_REF' => $claim['source_ref'],
        'SOURCE_HASH' => $claim['source_fingerprint'], 'ID_INSC' => '42',
        'UUID_PAYMENT' => $claim['uuid_payment'], 'REQUESTED_DISCOUNT_TYPE' => '5',
        'STATUS' => 'PENDING_COMMERCIAL_REVIEW',
    ];
    $db->grants = [[
        'REQUEST_ID' => $claim['request_id'], 'ACTOR_ID' => 'reviewer-A',
        'ACTION_CODE' => $action, 'GRANTED_BY' => 'independent-direction',
        'EXPIRES_AT' => '2099-12-31 23:59:59', 'REVOKED_AT' => null,
    ]];
    return $db;
};
$passed = 0;
$ok = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('UC090 all-actions access: ' . $label);
    ++$passed;
};
$denied = static function (Closure $call, string $label) use ($ok): void {
    try { $call(); }
    catch (DomainException|LogicException|RuntimeException $error) { $ok(true, $label); return; }
    throw new RuntimeException('Expected denial: ' . $label);
};
foreach ($actions as $action) {
    $db = $fixture($action);
    $access = new LateDiscountPostpaymentCaseAccess(['UC090_REVIEWER'], $action);
    $ok($access->allowed($db, 'reviewer-A', ['UC090_REVIEWER'], $claim), 'exact action ' . $action);
    $ok($db->reads === 2 && $db->writes === 0, 'case and live grant SELECT only ' . $action);
}
foreach (['UC090_UNKNOWN', 'uc090_settle_family_credit', 'UC090_SETTLE_FAMILY_CREDIT ', '*', ''] as $action) {
    $denied(fn() => new LateDiscountPostpaymentCaseAccess(['UC090_REVIEWER'], $action), 'unknown action rejected');
}
foreach ([[], ['named' => 'UC090_REVIEWER'], [''], ['lowercase'], [12], ['UC090 REVIEWER']] as $roles) {
    $denied(fn() => new LateDiscountPostpaymentCaseAccess($roles), 'malformed role configuration rejected');
}
foreach (array_slice($actions, -4) as $action) {
    $access = new LateDiscountPostpaymentCaseAccess(['UC090_REVIEWER'], $action);
    $call = static fn(Uc090AllActionsAccessPdo $db, array $input = []) =>
        $access->allowed($db, 'reviewer-A', ['UC090_REVIEWER'], $input === [] ? $claim : $input);
    foreach (['absent', 'revoked', 'expired', 'actor', 'request', 'action', 'grantor', 'ambiguous'] as $fault) {
        $db = $fixture($action);
        switch ($fault) {
            case 'absent': $db->grants = []; break;
            case 'revoked': $db->grants[0]['REVOKED_AT'] = '2026-01-01 00:00:00'; break;
            case 'expired': $db->grants[0]['EXPIRES_AT'] = '2000-01-01 00:00:00'; break;
            case 'actor': $db->grants[0]['ACTOR_ID'] = 'reviewer-B'; break;
            case 'request': $db->grants[0]['REQUEST_ID'] = '55555555-5555-4555-8555-555555555555'; break;
            case 'action': $db->grants[0]['ACTION_CODE'] = 'UC090_APPROVE_POSTPAY'; break;
            case 'grantor': $db->grants[0]['GRANTED_BY'] = ' '; break;
            case 'ambiguous': $db->grants[] = $db->grants[0]; break;
        }
        $denied(fn() => $call($db), $action . ' denies ' . $fault);
        $ok($db->writes === 0, 'failed grant never writes');
    }
    $db = $fixture($action); $db->active = false;
    $denied(fn() => $call($db), 'transaction required');
    $ok($db->reads === 0, 'transaction refusal before reads');
    $db = $fixture($action);
    $denied(fn() => $access->allowed($db, 'reviewer-A', ['UC116_READ'], $claim), 'foreign role denied');
    $ok($db->reads === 0, 'role refusal before reads');
    $db = $fixture($action); $db->case['SOURCE_HASH'] = str_repeat('c', 64);
    $denied(fn() => $call($db), 'locked frozen source hash rechecked');
    $ok($db->reads === 1, 'changed source refused before grant');
    // Even a PDO/source that returns a row outside SQL's exact actor filter is refused.
    $db = $fixture($action); $db->ignoreGrantFilters = true; $db->grants[0]['ACTOR_ID'] = 'reviewer-B';
    $denied(fn() => $call($db), 'returned foreign actor refused independently of SQL filter');
    $db = $fixture($action); $db->queryOk = false;
    $denied(fn() => $call($db), 'query failure is closed');
}
echo $passed . " PASS / 0 FAIL; production authorizer, simulated PDO, no database connection\n";
