<?php

declare(strict_types=1);

// Real comparator/workflow/investigation/gateway/incident repositories. Only PDO
// storage is simulated; no MySQL isolation, HTTP, hosting or external service.
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Uc053CanonicalPdo.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\IncidentPanelSession;
use Prisma\Sif\Http\LegacyDivergencePanel;
use Prisma\Sif\Repository\LegacyReconciliationCaseRepository;
use Prisma\Sif\Service\LegacyReconciliationComparisonService;
use Prisma\Sif\Service\LegacyReconciliationEvidence;
use Prisma\Sif\Service\LegacyReconciliationInvestigationService;
use Prisma\Sif\Service\LegacyReconciliationWorkflow;

final class Uc053InvestigationPdo extends PDO
{
    public Uc053CanonicalV3Pdo $storage;
    public array $incidents = [], $openings = [], $locks = [];
    public ?string $failAt = null;
    public bool $loseCommitReply = false;
    private array $checkpoint = [], $savepoints = [];
    private int $last = 0;
    public function __construct()
    {
        $this->storage = new Uc053CanonicalV3Pdo('sif');
        $this->storage->catalog += ['errors_verifactu' => 'InnoDB', 'sif_incident_action' => 'InnoDB'];
    }
    public function prepare(string $query, array $options = []): PDOStatement|false { return new Uc053InvestigationStatement($this, $query); }
    public function getAttribute(int $attribute): mixed { return $this->storage->getAttribute($attribute); }
    public function inTransaction(): bool { return $this->storage->inTransaction(); }
    public function beginTransaction(): bool { $this->checkpoint = [$this->incidents, $this->openings]; return $this->storage->beginTransaction(); }
    public function commit(): bool
    {
        $result = $this->storage->commit();
        if ($this->loseCommitReply) { $this->loseCommitReply = false; throw new RuntimeException('Synthetic lost commit reply'); }
        return $result;
    }
    public function rollBack(): bool { [$this->incidents, $this->openings] = $this->checkpoint; return $this->storage->rollBack(); }
    public function lastInsertId(?string $name = null): string|false { return (string) $this->last; }
    public function exec(string $statement): int|false
    {
        if (str_starts_with($statement, 'SAVEPOINT ')) $this->savepoints[substr($statement, 10)] = [$this->incidents, $this->openings];
        if (str_starts_with($statement, 'ROLLBACK TO SAVEPOINT ')) [$this->incidents, $this->openings] = $this->savepoints[substr($statement, 22)];
        return $this->storage->exec($statement);
    }
    public function sql(string $sql, array $params): array
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql));
        if (str_contains($sql, 'GET_LOCK(')) { $this->locks[] = $params[0]; return [['acquired' => $this->failAt === 'lock' ? 0 : 1]]; }
        if (str_contains($sql, 'RELEASE_LOCK(')) { array_pop($this->locks); return [['released' => 1]]; }
        if (str_contains($sql, 'information_schema.TABLES') && str_contains($sql, 'errors_verifactu')) {
            return array_map(fn($name): array => ['TABLE_NAME' => $name, 'ENGINE' => $this->storage->catalog[$name] ?? null],
                ['reconciliation_item', 'errors_verifactu', 'sif_incident_action', 'sif_audit_event', 'payment_action_event']);
        }
        if (str_starts_with($sql, 'INSERT INTO errors_verifactu')) {
            $this->last = count($this->incidents) + 1;
            $row = array_combine(['UUID_INCIDENT', 'UUID_FACTURA', 'UUID_PAYMENT', 'RESOURCE_TYPE', 'RESOURCE_ID',
                'SOURCE_TYPE', 'SOURCE_ID', 'TIPUS_INCIDENCIA', 'SEVERITY', 'CORRELATION_ID', 'IDEMPOTENCY_KEY',
                'IDEMPOTENCY_PAYLOAD_HASH', 'REASON_CODE', 'DETAILS'], $params);
            $this->incidents[$this->last] = $row + ['ID' => $this->last, 'ESTAT' => 'OPEN'];
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO sif_incident_action')) {
            if ($this->failAt === 'opening') throw new RuntimeException('Synthetic opening failure');
            $this->last = count($this->openings) + 1;
            $row = array_combine(['UUID_ACTION', 'IDEMPOTENCY_KEY', 'PAYLOAD_HASH', 'INCIDENT_ID', 'ACTION_TYPE',
                'PREVIOUS_STATUS', 'NEW_STATUS', 'SEVERITY', 'ASSIGNEE_ID', 'ACTOR_ID', 'ACTOR_ROLE', 'REASON_CODE',
                'DETAILS', 'EVIDENCE_JSON', 'CORRELATION_ID'], $params);
            $this->openings[$this->last] = $row + ['ID' => $this->last]; return [];
        }
        if (str_contains($sql, 'FROM errors_verifactu WHERE ID =')) return isset($this->incidents[$params[0]]) ? [$this->incidents[$params[0]]] : [];
        if (str_contains($sql, 'FROM errors_verifactu WHERE IDEMPOTENCY_KEY')) return array_values(array_filter($this->incidents, fn($r) => $r['IDEMPOTENCY_KEY'] === $params[0]));
        if (str_contains($sql, 'FROM sif_incident_action WHERE IDEMPOTENCY_KEY')) return array_values(array_filter($this->openings, fn($r) => $r['IDEMPOTENCY_KEY'] === $params[0]));
        if (str_starts_with($sql, 'INSERT INTO sif_audit_event') && $this->failAt === 'receipt') throw new RuntimeException('Synthetic receipt failure');
        if (str_contains($sql, 'FROM sif_audit_event WHERE ACTION=?')) {
            return array_values(array_filter($this->storage->audit, static function ($r) use ($params): bool {
                $body = json_decode($r['CHANGESET_JSON'] ?? 'null', true);
                return $r['ACTION'] === $params[0] && ($body['command_key'] ?? null) === $params[1];
            }));
        }
        if (str_contains($sql, 'FROM sif_audit_event') && str_contains($sql, 'ACTION IN')) {
            return array_slice(array_reverse(array_values(array_filter($this->storage->audit, fn($r) =>
                $r['RESOURCE_TYPE'] === 'RECONCILIATION_ITEM' && $r['RESOURCE_ID'] === $params[0]
                && in_array($r['ACTION'], ['REFER_LEGACY_RECONCILIATION', 'RESOLVE_LEGACY_RECONCILIATION'], true)))), 0, 51);
        }
        if (str_starts_with($sql, 'SELECT 1 FROM factura')) return $this->storage->invoice === [] ? [] : [['exists' => 1]];
        return $this->storage->executeSql($sql, $params);
    }
}

final class Uc053InvestigationStatement extends PDOStatement
{
    private array $rows = []; private int $position = 0;
    public function __construct(private Uc053InvestigationPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool { $this->rows = $this->db->sql($this->sql, $params ?? []); $this->position = 0; return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return $this->rows[$this->position++] ?? false; }
    public function fetchColumn(int $column = 0): mixed { $r = $this->fetch(); return $r === false ? false : array_values($r)[$column]; }
    public function rowCount(): int { return 1; }
}

$pass = $fail = 0;
$check = static function (bool $ok, string $label) use (&$pass, &$fail): void { $ok ? $pass++ : $fail++; echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL; };
$scenario = static function (string $label, callable $test) use ($check): void { try { $test(); } catch (Throwable $e) { $check(false, $label . ': ' . $e::class . ' ' . $e->getMessage()); } };
$reject = static function (callable $call, string $label, array $statuses = [403, 404, 409, 422, 503]) use ($check): void {
    try { $call(); $check(false, $label); } catch (SifException $e) { $check(in_array($e->getCode(), $statuses, true), $label); }
};
$actor = ['actor_id' => 'reviewer', 'roles' => ['READ', 'MANAGE', 'OPEN']];
$fixture = static function (bool $outage = false) use ($actor): array {
    $sif = new Uc053InvestigationPdo(); $web = new Uc053CanonicalV3Pdo('web');
    $web->state = $web->history = []; $sif->storage->projection = $sif->storage->projectionItems = [];
    $workflow = new LegacyReconciliationWorkflow($sif, $web, ['READ'], ['MANAGE'], 'test');
    $preview = $workflow->dispatch($actor, ['action' => 'preview', 'enrollment_ids' => [101], 'key' => 'case-preview', 'reason' => 'UC053_REVIEW']);
    $run = $workflow->dispatch($actor, ['action' => 'compare', 'enrollment_ids' => [101], 'expected_hash' => $preview['input_hash'], 'key' => 'case-test', 'reason' => 'UC053_REVIEW']);
    $item = $run['items'][0]['UUID_ITEM'];
    $live = static function () use ($workflow, $outage): LegacyReconciliationWorkflow {
        if ($outage) throw new RuntimeException('Synthetic WEB connection unavailable');
        return $workflow;
    };
    $service = new LegacyReconciliationInvestigationService($sif, $workflow, $live, ['READ'], ['MANAGE'], ['OPEN'], 'test');
    $inspection = $workflow->readItemForInvestigation($item);
    $payload = ['action' => 'refer', 'uuid_item' => $item, 'expected_item_evidence_hash' => $inspection['item']['item_evidence_hash'],
        'command_key' => 'case-command', 'destination' => 'UC-047', 'external_reference' => 'CASE-123', 'reason' => 'UC053_REVIEW'];
    return [$sif, $web, $workflow, $service, $payload];
};

$scenario('live investigation', function () use ($fixture, $actor, $check): void {
    [$sif, $web, $workflow, $service, $p] = $fixture();
    $r = $service->dispatch($actor, ['action' => 'investigate', 'uuid_item' => $p['uuid_item'], 'reason' => 'UC053_REVIEW']);
    $check($r['ok'] && $r['item']['item_evidence_hash'] === $p['expected_item_evidence_hash'] && $r['live']['available'], 'real V3 producer feeds frozen and live investigation');
    $check($r['guidance']['can_sync'] && $r['history']['events'] === [], 'only isolated missing projection offers UC047 sync');
    $group = $r['live']; $group['snapshot']['enrollments'][0]['differences'][] = 'ECONOMIC_HISTORY_REVIEW';
    $check(LegacyReconciliationInvestigationService::guidance('SYNC_PENDING', $group)['can_sync'], 'separate economic review does not block scoped summary action');
    $group['snapshot']['enrollments'][0]['differences'][] = 'SIF_RELATION_AMBIGUOUS';
    $check(!LegacyReconciliationInvestigationService::guidance('SYNC_PENDING', $group)['can_sync'], 'unverified source identity cannot enable summary action');
    $check(!str_contains(json_encode($r), 'Private note'), 'investigation never exposes historical free-text notes');
    $check(!$sif->inTransaction() && !$web->inTransaction(), 'investigation closes both source and audit transactions');
});
$scenario('outage referral and exact replay', function () use ($fixture, $actor, $check): void {
    [$sif, $web, $workflow, $service, $p] = $fixture(true);
    $inspection = $service->dispatch($actor, ['action' => 'investigate', 'uuid_item' => $p['uuid_item']]);
    $check(!$inspection['live']['available'] && !$inspection['guidance']['can_sync'], 'WEB outage preserves frozen investigation without apparent live success');
    $beforeItem = $sif->storage->items[$p['uuid_item']]; $webReads = count($web->queries);
    $r = $service->dispatch($actor, $p);
    $check($r['decision'] === 'REFERRED' && $r['status'] === 'PENDING' && $r['requires_verification'], 'referral creates pending corrective work, never a resolved divergence');
    $check($r['external_reference_status'] === 'OPERATOR_REPORTED', 'operator reference is explicitly unverified');
    $check(count($sif->incidents) === 1 && count($sif->openings) === 1 && $sif->storage->items[$p['uuid_item']] === $beforeItem, 'one UC081 incident and immutable OPEN; frozen item remains unchanged');
    $check($sif->openings[1]['ACTOR_ROLE'] === 'OPEN', 'incident journal uses an authorized opening role');
    $check(count($web->queries) === $webReads && $sif->locks === [], 'referral needs no WEB connection and releases advisory locks');
    $replay = $service->dispatch($actor, $p);
    $check($replay['idempotency_reused'] && $replay['uuid_incident'] === $r['uuid_incident'] && count($sif->incidents) === 1, 'lost reply repeats the exact receipt without another incident');
    $sif->incidents[1]['ESTAT'] = 'RESOLVED';
    $check($service->dispatch($actor, $p)['idempotency_reused'], 'legitimate UC081 lifecycle does not invalidate immutable referral receipt');
    $history = $service->dispatch($actor, ['action' => 'investigate', 'uuid_item' => $p['uuid_item']])['history'];
    $check(count($history['events']) === 1 && $history['events'][0]['destination'] === 'UC-047', 'investigation exposes bounded corrective history');
    $terminals = array_values(array_filter($sif->storage->paymentAudit, fn($e) => $e['ACTION'] === 'RESOLVE_RECONCILIATION' && $e['IS_TERMINAL'] === 1));
    $check(array_column($terminals, 'RESULT') === ['SUCCEEDED', 'REUSED', 'REUSED'], 'real UC086 terminal distinguishes creation and replay');
});
foreach (['opening', 'receipt', 'terminal'] as $boundary) $scenario('atomic failure ' . $boundary, function () use ($fixture, $actor, $boundary, $check): void {
    [$sif, $web, $workflow, $service, $p] = $fixture(); $auditBefore = count($sif->storage->audit);
    $sif->failAt = $boundary; $sif->storage->failTerminal = $boundary === 'terminal';
    try { $service->dispatch($actor, $p); $check(false, $boundary . ' failure surfaces'); }
    catch (RuntimeException $e) { $check(str_starts_with($e->getMessage(), 'Synthetic '), $boundary . ' failure surfaces'); }
    $check($sif->incidents === [] && $sif->openings === [] && count($sif->storage->audit) === $auditBefore,
        $boundary . ' failure rolls back incident, OPEN and case receipt together');
    $check($sif->storage->items[$p['uuid_item']]['RESOLUTION_STATUS'] === 'PENDING' && !$sif->inTransaction(), $boundary . ' failure cannot resolve item or leave transaction open');
    $sif->failAt = null; $sif->storage->failTerminal = false;
    $check($service->dispatch($actor, $p)['decision'] === 'REFERRED' && count($sif->incidents) === 1, $boundary . ' recovery creates one atomic referral');
});
$scenario('permissions and preconditions', function () use ($fixture, $actor, $check, $reject): void {
    [$sif, $web, $workflow, $service, $p] = $fixture();
    $reject(fn() => $service->dispatch(['actor_id' => 'reader', 'roles' => ['READ']], $p), 'read role cannot refer');
    $reject(fn() => $service->dispatch(['actor_id' => 'manager', 'roles' => ['MANAGE']], $p), 'manage role without incident opening cannot refer');
    $reject(fn() => $service->dispatch(['actor_id' => 'guest', 'roles' => ['NONE']], ['action' => 'investigate', 'uuid_item' => $p['uuid_item']]), 'read permission checked before investigation');
    $reject(fn() => $service->dispatch($actor, array_replace($p, ['destination' => 'UC-030'])), 'destination must match server diagnostic');
    $reject(fn() => $service->dispatch($actor, array_replace($p, ['expected_item_evidence_hash' => str_repeat('f', 64)])), 'stale frozen evidence cannot be referred');
    $reject(fn() => $service->dispatch($actor, array_replace($p, ['external_reference' => 'arbitrary personal free text'])), 'external reference is bounded token, not free text');
    $sif->storage->catalog['sif_incident_action'] = 'MyISAM';
    $reject(fn() => $service->dispatch($actor, $p), 'nontransactional incident journal fails closed');
    $check($sif->incidents === [] && $sif->openings === [], 'rejected preconditions create no incident');
});
$scenario('command identity', function () use ($fixture, $actor, $check, $reject): void {
    [$sif, $web, $workflow, $service, $p] = $fixture(); $service->dispatch($actor, $p);
    foreach (['destination' => 'UC-081', 'external_reference' => 'CASE-999', 'reason' => 'DIFFERENT_REASON'] as $field => $value) {
        $reject(fn() => $service->dispatch($actor, array_replace($p, [$field => $value])), 'same key cannot change ' . $field);
    }
    $reject(fn() => $service->dispatch(array_replace($actor, ['actor_id' => 'other-manager']), $p), 'same key cannot change authenticated actor');
    $check(count($sif->incidents) === 1, 'payload conflicts do not create competing incidents');
    $preview = $workflow->dispatch($actor, ['action' => 'preview', 'enrollment_ids' => [101], 'key' => 'second-preview']);
    $run = $workflow->dispatch($actor, ['action' => 'compare', 'enrollment_ids' => [101], 'key' => 'second-run', 'expected_hash' => $preview['input_hash']]);
    $other = $workflow->readItemForInvestigation($run['items'][0]['UUID_ITEM']);
    $reject(fn() => $service->dispatch($actor, array_replace($p, ['uuid_item' => $other['item']['uuid_item'],
        'expected_item_evidence_hash' => $other['item']['item_evidence_hash']])), 'global command key cannot move to another valid item');
});
$scenario('uncertain commit and resolved-item replay', function () use ($fixture, $actor, $check, $reject): void {
    [$sif, $web, $workflow, $service, $p] = $fixture(); $sif->loseCommitReply = true;
    try { $service->dispatch($actor, $p); $check(false, 'lost commit reply surfaces'); }
    catch (RuntimeException $e) { $check($e->getMessage() === 'Synthetic lost commit reply', 'lost commit reply surfaces'); }
    $check(count($sif->incidents) === 1 && count($sif->openings) === 1, 'uncertain reply does not undo a durable commit');
    $check($service->dispatch($actor, $p)['idempotency_reused'] && count($sif->incidents) === 1, 'same command recovers durable receipt after lost commit reply');
    $item =& $sif->storage->items[$p['uuid_item']];
    $item['RESOLUTION_STATUS'] = 'RESOLVED'; $item['RESOLUTION_ACTION'] = 'VERIFY'; $item['RESOLVED_BY'] = 'reviewer'; $item['RESOLVED_AT'] = '2026-10-28 16:00:00';
    $check($service->dispatch($actor, $p)['idempotency_reused'], 'later item resolution preserves original referral receipt');
    $reject(fn() => $service->dispatch($actor, array_replace($p, ['command_key' => 'new-after-resolution'])), 'resolved item cannot open a new referral');
});
foreach (['incident_missing', 'incident_uuid', 'incident_item', 'opening_missing', 'opening_payload', 'audit_hash', 'audit_semantics', 'duplicate_receipt'] as $damage) {
    $scenario('receipt integrity ' . $damage, function () use ($fixture, $actor, $damage, $reject): void {
        [$sif, $web, $workflow, $service, $p] = $fixture(); $service->dispatch($actor, $p);
        $last = array_key_last($sif->storage->audit);
        if ($damage === 'incident_missing') $sif->incidents = [];
        if ($damage === 'incident_uuid') $sif->incidents[1]['UUID_INCIDENT'] = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        if ($damage === 'incident_item') $sif->incidents[1]['RESOURCE_ID'] = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        if ($damage === 'opening_missing') $sif->openings = [];
        if ($damage === 'opening_payload') $sif->openings[1]['DETAILS'] = 'changed';
        if ($damage === 'audit_hash') $sif->storage->audit[$last]['AFTER_HASH'] = str_repeat('e', 64);
        if ($damage === 'audit_semantics') {
            $event =& $sif->storage->audit[$last]; $body = json_decode($event['CHANGESET_JSON'], true);
            $body['result']['requires_verification'] = false; $body['result']['external_reference_status'] = 'VERIFIED';
            $event['CHANGESET_JSON'] = json_encode($body); $event['AFTER_HASH'] = LegacyReconciliationEvidence::hash($body['result']);
        }
        if ($damage === 'duplicate_receipt') $sif->storage->audit[] = $sif->storage->audit[$last];
        $reject(fn() => $service->dispatch($actor, $p), $damage . ' cannot be accepted as a completed referral');
    });
}
$scenario('history fail closed and bounded', function () use ($fixture, $actor, $check, $reject): void {
    [$sif, $web, $workflow, $service, $p] = $fixture(); $service->dispatch($actor, $p);
    $row = end($sif->storage->audit); $sif->storage->audit = array_fill(0, 51, $row);
    $history = (new LegacyReconciliationCaseRepository())->history($sif, $p['uuid_item']);
    $check(count($history['events']) === 50 && $history['more'], 'history exposes at most fifty minimal events');
    $changed = json_decode($sif->storage->audit[50]['CHANGESET_JSON'], true); $changed['result']['destination'] = 'UC-030';
    $sif->storage->audit[50]['CHANGESET_JSON'] = json_encode($changed);
    $reject(fn() => (new LegacyReconciliationCaseRepository())->history($sif, $p['uuid_item']), 'changed history payload must agree with its terminal hash');
    $sif->storage->audit[50]['CHANGESET_JSON'] = 'false';
    $reject(fn() => (new LegacyReconciliationCaseRepository())->history($sif, $p['uuid_item']), 'malformed history is not silently presented as valid');
});
$scenario('guidance owner contract', function () use ($check): void {
    foreach (['SIF_RELATION_INVALID' => 'UC-044', 'SIF_RELATION_AMBIGUOUS' => 'UC-044', 'SIF_INVOICE_MISSING' => 'UC-044',
        'WEB_LINK_MISSING' => 'UC-044', 'SIF_PAYMENT_STATE_CONFLICT' => 'UC-074', 'PAYMENT_BALANCE_REVIEW' => 'UC-074',
        'ECONOMIC_HISTORY_REVIEW' => 'UC-074', 'PAYMENT_AMOUNT_CONFLICT' => 'UC-056'] as $code => $owner) {
        $check(in_array($owner, array_column(LegacyReconciliationInvestigationService::guidance($code)['destinations'], 'id'), true), $code . ' allows its detail reader owner ' . $owner);
    }
});
$scenario('panel capabilities', function () use ($actor, $check): void {
    $config = ['legacy_reconciliation' => ['read_roles' => ['READ'], 'manage_roles' => ['MANAGE']], 'incidents' => ['open_roles' => ['OPEN']]];
    $check(LegacyDivergencePanel::capabilities($config, $actor) === ['read' => true, 'manage' => true, 'refer' => true], 'panel exposes separate read/manage/incident capabilities');
    $check(LegacyDivergencePanel::capabilities([], $actor) === ['read' => false, 'manage' => false, 'refer' => false], 'empty configuration grants no role');
});

echo json_encode(['pass' => $pass, 'fail' => $fail, 'php' => PHP_VERSION,
    'scope' => 'real investigation, canonical workflow, gateway and incident repositories; PDO doubles only']) . PHP_EOL;
exit($fail === 0 ? 0 : 1);
