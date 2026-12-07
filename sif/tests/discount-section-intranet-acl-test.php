<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountSectionIntranetAcl as Acl;
use Prisma\Sif\Service\DiscountEvidenceCaseAccess;

/** No network, credentials or real DB. Exercise the same PDO/ACL boundary. */
final class DiscountAclStatement extends PDOStatement
{
    public function __construct(private DiscountAclPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->db->calls[] = [$this->sql, $params];
        if ($this->db->executeFails) return false;
        if (str_contains($this->sql, 'BINARY USUARI') && $params !== ['operator-test']) throw new RuntimeException('Unbound actor');
        if (str_contains($this->sql, 'BINARY URL') && $params !== [Acl::ROUTE]) throw new RuntimeException('Unbound section');
        if (str_contains($this->sql, 'FROM discount_validation v')) $this->db->staffCaseMatches = ($params === ['case','operation','subject']);
        return true;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        return $this->sql === 'SELECT DATABASE()' ? $this->db->database : $this->db->caseGrant;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM discount_validation v')) return ($this->db->caseMatch && $this->db->staffCaseMatches) ? ['case'] : [];
        return str_contains($this->sql, 'FROM usuaris') ? $this->db->users : $this->db->routes;
    }
}
final class DiscountAclPdo extends PDO
{
    public string $database = 'intra_dev';
    public array $users = [['ROLS' => '78|2|', 'LOGIN_ENABLED' => 1]];
    public array $routes = [['ROLS_VISUALITZAR' => '2|78|', 'ROLS_EDITAR' => '78|']];
    public array $calls = [];
    public bool $executeFails = false;
    public bool $prepareFails = false;
    public bool $throwPdo = false;
    public string|false $caseGrant = false;
    public bool $caseMatch = true;
    public bool $staffCaseMatches = true;
    public function __construct() {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($this->throwPdo) throw new PDOException('Synthetic connection error');
        return new DiscountAclStatement($this, $query);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return $this->prepareFails ? false : new DiscountAclStatement($this, $query);
    }
}

$passed = 0;
$check = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$passed;
};
$deny = static function (callable $call, int $status, string $label) use ($check): void {
    try { $call(); } catch (SifException $error) { $check($error->getCode() === $status, $label); return; }
    throw new RuntimeException('FAIL: unexpectedly allowed ' . $label);
};
$readActor = ['actor_id' => 'operator-test', 'roles' => ['78', Acl::READ_ASSERTION], 'source_channel' => 'INTERNAL_API'];
$writeActor = $readActor;
$writeActor['roles'][] = Acl::WRITE_ASSERTION;
$db = new DiscountAclPdo();
$read = Acl::fromDatabase($db, $readActor, 'uc019', 'secretary_validation_list', 'development');
$check($read->currentRoles() === ['78', '2'], 'current DB roles replace stale transport role list');
$check(count($db->calls) === 2, 'actor and exact route independently queried');
$write = Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'development');
$check($write->intakeRoles() === [Acl::WRITE_ASSERTION], 'verified edit authority');
$deny(fn() => Acl::fromDatabase($db, $readActor, 'uc019', 'secretary_validation_apply', 'development'), 403, 'READ cannot decide');
$deny(fn() => Acl::fromDatabase($db, $readActor, 'uc019', 'secretary_payment_access', 'development'), 403, 'READ cannot generate payment access');
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'register_entity_payment', 'development'), 403, 'section does not grant fiscal/entity payment');
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'execute_cancellation', 'development'), 403, 'section does not grant cancellation');
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc116', 'purge', 'development'), 403, 'section does not grant document purge');
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc020b-projection', 'acknowledge', 'development'), 403, 'retired reacceptance remains closed');
$actor = $writeActor; $actor['source_channel'] = 'BROWSER';
$deny(fn() => Acl::fromDatabase($db, $actor, 'uc111', 'begin_decision', 'development'), 403, 'unverified actor source rejected');
$actor = $writeActor; $actor['roles'] = ['78'];
$deny(fn() => Acl::fromDatabase($db, $actor, 'uc111', 'begin_decision', 'development'), 403, 'numeric role header alone grants nothing');
$actor = $writeActor; $actor['roles'] = [Acl::WRITE_ASSERTION];
$deny(fn() => Acl::fromDatabase($db, $actor, 'uc111', 'begin_decision', 'development'), 403, 'write assertion requires accompanying read assertion');
$actor = $writeActor; $actor['actor_id'] = ' operator-test';
$deny(fn() => Acl::fromDatabase($db, $actor, 'uc111', 'begin_decision', 'development'), 403, 'actor canonical identity required');

// A forged/stale assertion cannot substitute for the current database ACL.
$db->users[0]['ROLS'] = '2';
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'development'), 403, 'role removed after INTRA check is denied by SIF');
$check(Acl::fromDatabase($db, $readActor, 'uc019', 'secretary_validation_preview', 'development')->currentRoles() === ['2'], 'remaining read role stays usable');
$db->users[0]['ROLS'] = '78';
$check(Acl::fromDatabase($db, $writeActor, 'uc111', 'project_decision', 'development')->currentRoles() === ['78'], 'new current edit role is honored');
$db->routes[0]['ROLS_EDITAR'] = '2';
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc111', 'project_decision', 'development'), 403, 'route edit ACL revoked after previous success');
$db->routes[0]['ROLS_EDITAR'] = null;
$check(Acl::fromDatabase($db, $readActor, 'uc116', 'preview', 'development') instanceof Acl, 'READ does not require an edit ACL');
$db->routes[0]['ROLS_VISUALITZAR'] = '178';
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc116', 'preview', 'development'), 403, 'role 78 does not match 178');
$db = new DiscountAclPdo(); $db->users[0]['LOGIN_ENABLED'] = 0;
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'development'), 403, 'disabled login cannot be impersonated by HMAC');
$db = new DiscountAclPdo(); $db->users = [];
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'development'), 403, 'absent actor denied');
$db = new DiscountAclPdo(); $db->users[] = $db->users[0];
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'development'), 403, 'duplicate actor denied');
$db = new DiscountAclPdo(); $db->routes = [];
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'development'), 403, 'signed marker without apartats row denied');
$db = new DiscountAclPdo(); $db->routes[] = $db->routes[0];
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'development'), 403, 'ambiguous apartats row denied');
$db = new DiscountAclPdo(); $db->users[0]['ROLS'] = '78|ADMIN';
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'development'), 403, 'malformed role policy rejected');
$db = new DiscountAclPdo(); $db->database = 'intranet_prisma';
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'development'), 403, 'production database cannot satisfy DEV');
$db = new DiscountAclPdo();
$deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'production'), 403, 'production environment remains closed');
$db->database = 'sif_test_uc001_identity_intra';
$check(Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'test') instanceof Acl, 'isolated TEST identity supported');
foreach (['executeFails', 'prepareFails', 'throwPdo'] as $failure) {
    $db = new DiscountAclPdo(); $db->$failure = true;
    $deny(fn() => Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'development'), 503, $failure . ' cannot become authorization');
}
$db = new DiscountAclPdo(); $db->users[0]['ROLS'] = '0|'; $db->routes[0] = ['ROLS_VISUALITZAR' => '0|', 'ROLS_EDITAR' => '0|'];
$check(Acl::fromDatabase($db, $writeActor, 'uc019', 'secretary_validation_apply', 'development')->currentRoles() === ['0'], 'existing role zero preserved explicitly');

// Only a verified UC116/queue staff context can replace a per-case grant.
$caseDb = new DiscountAclPdo();
$legacy = new DiscountEvidenceCaseAccess($caseDb, $write->evidenceRolesByAction());
$check(!$legacy->allowed('operator-test','case','operation','subject','READ_EVIDENCE',$writeActor['roles']), 'non-staff contexts retain explicit case grants');
$caseDb->caseGrant = 'case';
$check($legacy->allowed('operator-test','case','operation','subject','READ_EVIDENCE',$writeActor['roles']), 'legacy grant still authorized in a nonstaff path');
$caseDb->caseGrant = false;
$staffRead = Acl::fromDatabase(new DiscountAclPdo(), $readActor, 'uc116', 'preview', 'development');
$staffWrite = Acl::fromDatabase(new DiscountAclPdo(), $writeActor, 'uc116', 'resolve', 'development');
$staff = new DiscountEvidenceCaseAccess($caseDb, $staffWrite->evidenceRolesByAction(), $staffWrite);
$check($staff->allowed('operator-test','case','operation','subject','READ_EVIDENCE',$writeActor['roles']), 'live apartats WRITE can read scoped case without grant');
$check($staff->allowed('operator-test','case','operation','subject','DECIDE_DISCOUNT',$writeActor['roles']), 'live apartats WRITE can decide scoped case without grant');
$check(!$staff->allowed('wrong-actor','case','operation','subject','READ_EVIDENCE',$writeActor['roles']), 'verified staff authority is bound to exact actor');
$check(!$staff->allowed('operator-test','other','operation','subject','READ_EVIDENCE',$writeActor['roles']), 'unmatched staff case is not exposed');
$caseDb->caseMatch=false;
$check(!$staff->allowed('operator-test','case','operation','subject','READ_EVIDENCE',$writeActor['roles']), 'invalid WEB documentary binding stays denied');
$caseDb->caseMatch=true;
$readOnlyAccess = new DiscountEvidenceCaseAccess($caseDb, $staffRead->evidenceRolesByAction(), $staffRead);
$check($readOnlyAccess->allowed('operator-test','case','operation','subject','READ_EVIDENCE',$readActor['roles']), 'verified READ can open matching case');
$check(!$readOnlyAccess->allowed('operator-test','case','operation','subject','DECIDE_DISCOUNT',$readActor['roles']), 'verified READ cannot decide even with case');
$queueAcl = Acl::fromDatabase(new DiscountAclPdo(), $readActor, 'uc116-queue', 'lookup', 'development');
$check((new DiscountEvidenceCaseAccess($caseDb,$queueAcl->evidenceRolesByAction(),$queueAcl))
    ->allowed('operator-test','case','operation','subject','READ_EVIDENCE',$readActor['roles']), 'queue lookup follows live READ without grant');
$check(!$write->permitsEvidenceAction('operator-test','READ_EVIDENCE'), 'other-scope ACL does not become evidence authority');
$check(!$staffRead->permitsProjectionAction('operator-test','complete'), 'READ cannot project commercial price');
$projectionRead = Acl::fromDatabase(new DiscountAclPdo(), $readActor, 'uc020b-projection', 'inspect', 'development');
$projectionWrite = Acl::fromDatabase(new DiscountAclPdo(), $writeActor, 'uc020b-projection', 'complete', 'development');
$check($projectionRead->permitsProjectionAction('operator-test','inspect'), 'projection inspect uses current apartats READ');
$check(!$projectionRead->permitsProjectionAction('operator-test','complete'), 'projection READ cannot complete');
$check($projectionWrite->permitsProjectionAction('operator-test','complete'), 'projection WRITE does not require a grant');
$check(!$projectionWrite->permitsProjectionAction('other-user','complete'), 'projection capability bound to actor');
$paymentAcl = Acl::fromDatabase(new DiscountAclPdo(), $writeActor, 'uc116', 'payment-access', 'development');
$check($paymentAcl->permitsProjectionAction('operator-test','reconcile-notification'), 'UC116 payment access can check notice journal under WRITE');
$check(!$paymentAcl->permitsProjectionAction('operator-test','complete'), 'UC116 payment access cannot act as a price writer');
$preparationAcl = Acl::fromDatabase(new DiscountAclPdo(), $writeActor, 'uc116', 'prepare-enrollment', 'development');
$check($preparationAcl->permitsPreparedProjection('operator-test','complete'), 'verified secretary preparation can report available price actions');
$check(!$paymentAcl->permitsPreparedProjection('operator-test','complete'), 'payment-access authority cannot be reused for preparation');
$check(!$staffRead->permitsPreparedProjection('operator-test','complete'), 'READ-only staff cannot prepare price');
$check(!isset($staffWrite->evidenceRolesByAction()['PURGE_EVIDENCE']), 'no purge role inherited');
$check($staffRead->evidenceRolesByAction()['DECIDE_DISCOUNT'] === [], 'READ object cannot map documentary decision');
$deny(fn() => $staffRead->intakeRoles(), 403, 'READ object cannot authorize intake');

// Obsolete role configuration cannot add a second staff allowlist. The
// verified object is private-constructed; ordinary WEB/CLI config stays strict.
$original = getenv('SIF_UC116_ROLES_BY_ACTION_JSON');
try {
    putenv('SIF_UC116_ROLES_BY_ACTION_JSON=not-json');
    $policy = (static function (Acl $intranetDiscountAuthorization): array {
        return require dirname(__DIR__) . '/config/discount-evidence.php';
    })($write);
    $check($policy['roles_by_action'] === $write->evidenceRolesByAction(), 'verified staff policy ignores obsolete UC116 roles JSON');
    try {
        (static function (): array { return require dirname(__DIR__) . '/config/discount-evidence.php'; })();
        throw new RuntimeException('FAIL: non-INTRA malformed policy accepted');
    } catch (JsonException) { ++$passed; }
} finally {
    $original === false ? putenv('SIF_UC116_ROLES_BY_ACTION_JSON') : putenv('SIF_UC116_ROLES_BY_ACTION_JSON=' . $original);
}
$configValues = [
    'SIF_ENV' => 'development',
    'SIF_UC020B_INTAKE_DEV_ENABLED' => '1',
    'SIF_UC020B_INTAKE_REQUEST_ROLES_JSON' => 'not-json',
    'SIF_UC020B_INTAKE_PENDING_STATES_JSON' => '["PENDING"]',
    'SIF_UC020B_INTAKE_BENEFICIARY_ROLES_JSON' => '["PARTICIPANT"]',
    'SIF_UC020B_INTAKE_RULES_JSON' => '{"5":{"rule_code":"DOC_TEST","rule_version":"1","product_codes":["TEST"]}}',
    'SIF_UC020B_PROJECTION_DEV_ENABLED' => '1',
    'SIF_UC020B_PROJECTION_WEB_WRITE_DSN' => 'mysql:host=127.0.0.1;dbname=web_dev;charset=utf8mb4',
    'SIF_UC020B_PROJECTION_WEB_WRITE_USER' => 'synthetic-only',
    'SIF_UC020B_PROJECTION_WEB_WRITE_PASSWORD' => '',
    'SIF_UC020B_PROJECTION_ROLES_JSON' => 'not-json',
    'SIF_UC020B_PROJECTION_GRANT_CODES_JSON' => '{"inspect":"UC020B_READ","complete":"UC020B_COMPLETE","acknowledge":"UC020B_ACK"}',
    'SIF_UC020B_PROJECTION_PENDING_STATUSES_JSON' => '["PENDING"]',
];
$saved = [];
foreach ($configValues as $key => $value) { $saved[$key] = getenv($key); putenv($key . '=' . $value); }
try {
    $intake = (static function (Acl $intranetDiscountAuthorization): array {
        return require dirname(__DIR__) . '/config/uc020b-intake.php';
    })($write);
    $check($intake['request_roles'] === [Acl::WRITE_ASSERTION], 'verified staff intake does not require obsolete role JSON');
    $check($intake['rules']['5']['rule_code'] === 'DOC_TEST', 'intake catalog stays required and unchanged');
    $projection = (static function (Acl $intranetDiscountAuthorization): array {
        return require dirname(__DIR__) . '/config/uc020b-projection.php';
    })($write);
    $check($projection['roles_by_action']['inspect'] === [Acl::READ_ASSERTION]
        && $projection['roles_by_action']['complete'] === [Acl::WRITE_ASSERTION], 'projection maps READ/WRITE from verified section');
    $check($projection['grant_codes_by_action']['complete'] === 'UC020B_COMPLETE', 'projection case grant codes stay unchanged');
    $deny(fn() => Acl::fromDatabase(new DiscountAclPdo(), $writeActor, 'uc020b-projection', 'acknowledge', 'development'), 403, 'historical grant config cannot reenable retired action');
    $rejected = false;
    try { (static function (): array { return require dirname(__DIR__) . '/config/uc020b-projection.php'; })(); }
    catch (RuntimeException $error) { $rejected = $error->getCode() === 503; }
    $check($rejected, 'non-INTRA projection cannot ignore malformed roles policy');
    putenv('SIF_UC020B_PROJECTION_DEV_ENABLED=0');
    $rejected = false;
    try { (static function (Acl $intranetDiscountAuthorization): array {
        return require dirname(__DIR__) . '/config/uc020b-projection.php';
    })($write); } catch (RuntimeException $error) { $rejected = $error->getCode() === 503; }
    $check($rejected, 'verified apartats authority never enables a disabled projection module');
} finally {
    foreach ($saved as $key => $value) { $value === false ? putenv($key) : putenv($key . '=' . $value); }
}
foreach(['prepare-enrollment','review-state','resolve-without-evidence','payment-access','grant-current-case'] as $action) {
    $check(Acl::permissionFor('uc116',$action)==='WRITE','New documentary action has explicit WRITE boundary: '.$action);
    $check(Acl::fromDatabase(new DiscountAclPdo(),$writeActor,'uc116',$action,'development') instanceof Acl,'Current apartats rechecked for '.$action);
    $deny(fn()=>Acl::fromDatabase(new DiscountAclPdo(),$readActor,'uc116',$action,'development'),403,'READ cannot invoke '.$action);
}
$check(Acl::fromDatabase(new DiscountAclPdo(),$readActor,'uc111','review_evidence','development') instanceof Acl,'Qualification reader uses READ without price rights');
$deny(fn()=>Acl::fromDatabase(new DiscountAclPdo(),$readActor,'uc111','payment_access','development'),403,'Qualification READ cannot renew payment access');
echo 'Discount section SIF independent ACL: ' . $passed . " PASS / 0 FAIL; synthetic PDO, no network or user data.\n";
