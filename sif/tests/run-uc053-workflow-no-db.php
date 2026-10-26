<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Repository\LegacyDivergenceStore;
use Prisma\Sif\Service\LegacyDivergenceSource;
use Prisma\Sif\Service\LegacyDivergenceContract as C;
use Prisma\Sif\Service\LegacyDivergenceSnapshotInspector;
use Prisma\Sif\Service\SifLegacyReconciliationService;

final class Uc053MemoryStore implements LegacyDivergenceStore
{
    public array $items = [], $events = [], $intents = [], $locks = [];
    public string $fail = '';
    public function locked(string $id, callable $f): mixed {
        if (isset($this->locks[$id])) throw new RuntimeException('busy', 409);
        $this->locks[$id] = true; try { return $f(); } finally { unset($this->locks[$id]); }
    }
    public function atomic(callable $f): mixed {
        $before = [$this->items, $this->events, $this->intents];
        try { return $f(); } catch (Throwable $e) { [$this->items, $this->events, $this->intents] = $before; throw $e; }
    }
    public function item(string $uuid): ?array { return $this->items[$uuid] ?? null; }
    public function receipt(string $uuid): ?array { return $this->events[$uuid] ?? null; }
    public function requested(array $e): void {
        if ($this->fail === 'requested') throw new RuntimeException('intent down');
        if (isset($this->intents[$e['uuid_event']]) && $this->intents[$e['uuid_event']]['fingerprint'] !== $e['fingerprint']) throw new RuntimeException('changed', 409);
        $this->intents[$e['uuid_event']] = $e;
    }
    public function finish(array $item, array $e): void {
        if ($this->fail === 'finish') throw new RuntimeException('commit down');
        if ($this->items[$item['uuid_item']]['version'] !== $e['expected_version']) throw new RuntimeException('changed', 409);
        $this->items[$item['uuid_item']] = $item; $this->events[$e['uuid_event']] = $e;
    }
}

final class Uc053FakeSource implements LegacyDivergenceSource
{
    public int $reads = 0;
    public ?Closure $hook = null;
    public bool $fail = false, $corruptHash = false;
    public function __construct(public array $snapshot) {}
    public function read(array $scope): array {
        $this->reads++;
        if ($this->fail) throw new RuntimeException('source down');
        if ($this->hook) ($this->hook)($this);
        $s = $this->snapshot; $s['requested_scope'] = $scope;
        return ['snapshot' => $s, 'state_hash' => $this->corruptHash ? str_repeat('0', 64) : C::hash($s),
            'read_started_at' => '2026-10-16T12:00:00Z', 'read_finished_at' => '2026-10-16T12:00:01Z'];
    }
}

$pass = 0;
$assert = static function (bool $ok, string $name) use (&$pass): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    $pass++; echo "PASS {$name}\n";
};
$throws = static function (callable $f, int $code, string $name) use ($assert): void {
    try { $f(); } catch (Throwable $e) { $assert($code === 0 || $e->getCode() === $code, $name); return; }
    throw new RuntimeException('FAIL expected rejection: ' . $name);
};
$uuid = '00000000-0000-4000-8000-000000000001';
$scope = C::scope(['invoice_uuids' => [$uuid], 'enrollment_ids' => [5]]);
$actor = ['actor_id' => 'operator', 'roles' => ['TECH'], 'request_id' => 'request-1', 'correlation_id' => 'case-1'];
$base = ['inventory_mode' => 'FULL', 'detail_version' => 1, 'scope_complete' => true,
    'sif_invoices' => [['uuid_factura' => $uuid, 'num_visible' => 'F26-1', 'tipus_factura' => 'F1',
        'estat_factura' => 'ISSUED', 'estat_cobrament' => 'PAID', 'estat_aeat' => 'PENDING',
        'total' => '100.00', 'paid_amount' => '100.00', 'calculated_payment_state' => 'PAID',
        'enrollment_count' => 1, 'economic_scope_simple' => true]],
    'sif_relations' => [['uuid_factura' => $uuid, 'source_type' => 'INSCRIPCIO', 'source_id' => 5,
        'line_id' => 1, 'relation_type' => 'ORIGIN', 'factura_relacionada' => 8, 'idpag' => 20]],
    'legacy_inscriptions' => [['id' => 5, 'idpag' => 20, 'factura_relacionada' => 8,
        'paid_amount' => '100.00', 'due_amount' => '100.00', 'payment_date' => '2026-10-16',
        'summary_markers' => [['uuid_factura' => $uuid, 'num_visible' => 'F26-1', 'estat_cobrament' => 'PAID']]]],
    'web_relations' => [['uuid_factura' => $uuid, 'factura_relacionada' => 8,
        'document_type' => 'INVOICE', 'sync_state' => 'VERIFIED']]];
$factory = static function (?array $snapshot = null, ?Closure $repair = null) use ($base): array {
    $source = new Uc053FakeSource($snapshot ?? $base); $store = new Uc053MemoryStore();
    return [new SifLegacyReconciliationService($source, $store, ['TECH'], ['TECH'], $repair), $source, $store];
};
$seed = static function (Uc053MemoryStore $store, Uc053FakeSource $source, array $scope) use ($uuid): array {
    $d = (new LegacyDivergenceSnapshotInspector())->inspect($source->snapshot)['items'][0];
    $item = ['contract' => C::VERSION, 'uuid_item' => C::stableUuid('fixture-item'), 'uuid_run' => C::stableUuid('fixture-run'),
        'base_evidence_hash' => C::hash(['uc082_original' => $d]), 'scope' => $scope,
        'target' => array_intersect_key($d, array_flip(['source_type', 'source_id', 'uuid_factura', 'relation_type', 'line_id', 'factura_relacionada'])),
        'diagnostic' => $d, 'sequence' => 0, 'result' => 'NOT_VERIFIED', 'resolution_status' => 'PENDING'];
    $item['version'] = C::hash($item);
    $store->items[$item['uuid_item']] = $item;
    return $item;
};
[$svc, $src, $db] = $factory();
$preview = $svc->preview($scope, $actor);
$assert($preview['read_only'] && $db->items === [], 'preview never creates a competing UC-082 run or item');
$throws(fn() => $svc->preview($scope, array_replace($actor, ['roles' => ['GUEST']])), 403, 'unauthorized preview rejected');
$assert($src->reads === 1, 'denied preview never reads source');
$item = $seed($db, $src, $scope);
$assert($svc->inspect($item['uuid_item'], $actor)['resolution_status'] === 'PENDING', 'existing batch item remains pending before recheck');
$throws(fn() => $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'CHECK', array_replace($actor, ['roles' => ['GUEST']])), 403, 'unauthorized resolution rejected before intent');
$assert($db->intents === [], 'denied resolution cannot create durable intent');
$result = $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'VERIFIED', $actor);
$assert($result['resolution_status'] === 'RESOLVED' && $result['stable_reads'], 'two-source stable recheck resolves supported dimensions');
$assert(count($db->events) === 1 && count($db->intents) === 1 && $src->reads === 3, 'intent and terminal evidence recorded');
$replay = $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'VERIFIED', $actor);
$assert($replay['idempotency_reused'] && $src->reads === 3, 'resolve replay never repeats action');
$receiptId = C::stableUuid('RESOLVE|' . $item['uuid_item'] . '|' . $actor['request_id']);
$validReceipt = $db->events[$receiptId];
foreach (['changed hash', 'foreign item', 'different terminal status', 'foreign correlation', 'forged item-state version', 'missing item state', 'forged frozen scope', 'forged original run'] as $mutation) {
    $badReceipt = $validReceipt;
    if ($mutation === 'changed hash') $badReceipt['after_hash'] = str_repeat('0', 64);
    if ($mutation === 'foreign item') $badReceipt['uuid_item'] = C::stableUuid('other-item');
    if ($mutation === 'different terminal status') $badReceipt['result'] = 'PENDING';
    if ($mutation === 'foreign correlation') $badReceipt['actor']['correlation_id'] = 'other-case';
    if ($mutation === 'forged item-state version') {
        $badReceipt['item_state']['version'] = str_repeat('a', 64);
        $badReceipt['response']['version'] = str_repeat('a', 64);
        $badReceipt['after_hash'] = str_repeat('a', 64);
    }
    if ($mutation === 'missing item state') unset($badReceipt['item_state']);
    if ($mutation === 'forged frozen scope') {
        $badReceipt['item_state']['scope']['enrollment_ids'] = ['6'];
    }
    if ($mutation === 'forged original run') {
        $badReceipt['item_state']['uuid_run'] = C::stableUuid('foreign-run');
    }
    if (in_array($mutation, ['forged frozen scope', 'forged original run'], true)) {
        unset($badReceipt['item_state']['version']);
        $badReceipt['item_state']['version'] = C::hash($badReceipt['item_state']);
        $badReceipt['response']['version'] = $badReceipt['item_state']['version'];
        $badReceipt['after_hash'] = $badReceipt['item_state']['version'];
    }
    $db->events[$receiptId] = $badReceipt;
    $throws(fn() => $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'VERIFIED', $actor),
        409, 'tampered terminal receipt rejected: ' . $mutation);
}
$db->events[$receiptId] = $validReceipt;
$assert($src->reads === 3, 'replay refusal never triggers new source read');
$throws(fn() => $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'DIFFERENT', $actor), 409, 'same request incompatible decision rejected');
$throws(fn() => $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'VERIFIED',
    array_replace($actor, ['correlation_id' => 'other-case'])), 409,
    'same request and decision with changed correlation ID rejected');
$freshActor = array_replace($actor, ['request_id' => 'request-2']);
$throws(fn() => $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'CHECK', $freshActor), 409, 'stale item version rejected');
$assert($svc->inspect($item['uuid_item'], $actor)['resolution_status'] === 'RESOLVED', 'item inspection preserves recorded resolution');
$src->snapshot['legacy_inscriptions'][0]['paid_amount'] = '99.99';
$current = $svc->inspect($item['uuid_item'], $actor);
$result = $svc->resolve($item['uuid_item'], $current['version'], 'RECHECK', 'STATE_CHANGED', $freshActor);
$assert($result['resolution_status'] === 'PENDING' && count($db->events) === 2, 'new disagreement reopens with new append-only evidence');
// UC053-REPLAY-IMMUTABLE-ANCHOR-02 must not incorrectly invalidate an older
// terminal receipt just because a NEW recheck has since observed a difference.
$readsBeforeHistoricReplay = $src->reads;
$historic = $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'VERIFIED', $actor);
$assert($historic['idempotency_reused'] === true
    && $historic['resolution_status'] === 'RESOLVED'
    && $src->reads === $readsBeforeHistoricReplay,
    'original terminal receipt remains historical after a newer PENDING recheck');

[$svc, $src, $db] = $factory(); $item = $seed($db, $src, $scope);
$src->hook = static function (Uc053FakeSource $s): void { if ($s->reads === 2) $s->snapshot['legacy_inscriptions'][0]['paid_amount'] = '99.99'; };
$result = $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'CHECK', $actor);
$assert(!$result['stable_reads'] && $result['resolution_status'] === 'PENDING', 'state change between reads blocks resolution');

[$svc, $src, $db] = $factory(); $item = $seed($db, $src, $scope);
$src->fail = true;
$throws(fn() => $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'CHECK', $actor), 0, 'source outage not called resolved');
$assert(count($db->intents) === 1 && $db->events === [] && $db->item($item['uuid_item'])['version'] === $item['version'], 'interrupted intent remains recoverable');
$src->fail = false;
$assert($svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'CHECK', $actor)['resolution_status'] === 'RESOLVED', 'same request recovers interrupted read');

$missingSummary = $base; $missingSummary['legacy_inscriptions'][0]['summary_markers'] = [];
[$svc, $src, $db] = $factory($missingSummary); $calls = 0;
$repair = static function (array $d, array $a) use (&$calls, $src, $base): array {
    $calls++; $src->snapshot = $base; return ['status' => 'VERIFIED'];
};
$svc = new SifLegacyReconciliationService($src, $db, ['TECH'], ['TECH'], $repair);
$item = $seed($db, $src, $scope);
$db->fail = 'requested';
$throws(fn() => $svc->resolve($item['uuid_item'], $item['version'], 'RECOVER_SUMMARY', 'RECOVER', $actor), 0, 'intent failure blocks external repair');
$assert($calls === 0, 'no WEB mutation before durable intent');
$db->fail = 'finish';
$throws(fn() => $svc->resolve($item['uuid_item'], $item['version'], 'RECOVER_SUMMARY', 'RECOVER', $actor), 0, 'journal failure after WEB commit remains visible');
$assert($calls === 1 && $db->events === [], 'repair performed once, no false terminal');
$db->fail = '';
$result = $svc->resolve($item['uuid_item'], $item['version'], 'RECOVER_SUMMARY', 'RECOVER', $actor);
$assert($result['resolution_status'] === 'RESOLVED' && $calls === 1, 'postcommit retry rechecks rather than repeating repair');
$assert($svc->resolve($item['uuid_item'], $item['version'], 'RECOVER_SUMMARY', 'RECOVER', $actor)['idempotency_reused'], 'repair receipt idempotent');

foreach ([
    'amount conflict' => static function(array $s): array { $s['legacy_inscriptions'][0]['paid_amount'] = '9.00'; return $s; },
    'group conflict' => static function(array $s): array { $s['legacy_inscriptions'][0]['factura_relacionada'] = 99; return $s; },
    'stale summary state' => static function(array $s): array { $s['legacy_inscriptions'][0]['summary_markers'][0]['estat_cobrament'] = 'UNPAID'; return $s; },
    'shared funds' => static function(array $s): array { $s['sif_invoices'][0]['enrollment_count'] = 2; return $s; },
    'lifecycle history' => static function(array $s): array { $s['sif_invoices'][0]['economic_scope_simple'] = false; return $s; },
    'unverified bridge' => static function(array $s): array { $s['web_relations'][0]['sync_state'] = 'PENDING'; return $s; },
    'SIF state conflicts with balance' => static function(array $s): array { $s['sif_invoices'][0]['calculated_payment_state'] = 'PARTIAL'; return $s; },
    'overpaid amount without classification' => static function(array $s): array { $s['sif_invoices'][0]['paid_amount'] = '120.00'; $s['legacy_inscriptions'][0]['paid_amount'] = '120.00'; return $s; },
] as $name => $change) {
    $calls = 0;
    [$svc, $src, $db] = $factory($change($base), static function() use (&$calls): array { $calls++; return ['status' => 'VERIFIED']; });
    $item = $seed($db, $src, $scope);
    $r = $svc->resolve($item['uuid_item'], $item['version'], 'RECOVER_SUMMARY', 'REVIEW', $actor);
    $assert($r['resolution_status'] === 'PENDING' && $calls === 0, $name . ' cannot use summary repair');
}
[$svc, $src, $db] = $factory($missingSummary); $item = $seed($db, $src, $scope);
$assert($svc->resolve($item['uuid_item'], $item['version'], 'RECOVER_SUMMARY', 'REVIEW', $actor)['resolution_status'] === 'PENDING', 'absent #946 dependency stays pending');

[$svc, $src, $db] = $factory(); $src->corruptHash = true;
$throws(fn() => $svc->preview($scope, $actor), 409, 'source hash mismatch rejected');
$assert($db->items === [], 'invalid source never persisted');
$inspector = new LegacyDivergenceSnapshotInspector();
$unlinked = $base; $unlinked['sif_relations'] = [];
$assert(count($inspector->inspect($unlinked)['items']) === 2, 'coverage reports invoice and enrollment without bridges');
$absent = $base; $absent['sif_invoices'] = $absent['sif_relations'] = $absent['legacy_inscriptions'] = [];
$absent['requested_scope'] = $scope;
$absentItems = $inspector->inspect($absent)['items'];
$assert(count(array_filter($absentItems, static fn(array $i): bool => in_array($i['diagnostic_code'],
    ['SIF_INVOICE_NOT_IN_SNAPSHOT', 'LEGACY_INSCRIPTION_NOT_IN_SNAPSHOT'], true))) === 2, 'explicit missing identities are retained');
$assert(in_array('WEB_DOCUMENT_NOT_IN_SIF_SNAPSHOT', array_column($absentItems, 'diagnostic_code'), true), 'WEB-only bridge is visible without inventing its invoice');
$duplicate = $base; $duplicate['sif_relations'][] = $duplicate['sif_relations'][0];
$duplicates = $inspector->inspect($duplicate)['items'];
$assert(in_array('DUPLICATE_SNAPSHOT_RELATION', array_column($duplicates, 'diagnostic_code'), true), 'duplicate snapshot relation visible for per-item review');
$large = $base; $large['sif_invoices'][0]['paid_amount'] = '9999999999.99'; $large['legacy_inscriptions'][0]['paid_amount'] = '9999999999.98';
$assert(in_array('PAYMENT_AMOUNT_CONFLICT', $inspector->inspect($large)['items'][0]['comparison_codes'], true), 'cent difference exact at large values');
$invalid = $base; $invalid['legacy_inscriptions'][0]['paid_amount'] = 1.25;
$throws(fn() => $inspector->inspect($invalid), 0, 'floating monetary input rejected');
$throws(fn() => C::scope(['enrollment_ids' => ['05']]), 422, 'ambiguous enrollment ID rejected');
$throws(fn() => C::scope([]), 422, 'unbounded scan rejected');
$throws(fn() => C::scope(['invoice_uuids' => [$uuid], 'extra' => 1]), 422, 'unknown scope rejected');

// UC053-IDENTITY-DRIFT-01: a clean numeric/payment snapshot is not sufficient
// when the UC-082 frozen relation identity changed under the same UUID/ID.
[$svc, $src, $db] = $factory(); $item = $seed($db, $src, $scope);
$src->snapshot['sif_relations'][0]['relation_type'] = 'OTHER';
$wrongRelation = $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'IDENTITY_DRIFT', $actor);
$assert($wrongRelation['resolution_status'] === 'PENDING'
    && $wrongRelation['comparison'] !== [],
    'relation type drift cannot turn frozen UC-082 item into RESOLVED');

// Two legitimate-looking relation types with the same source pair are not a
// unique item identity, even if each individually passes monetary checks.
[$svc, $src, $db] = $factory(); $item = $seed($db, $src, $scope);
$extraRelation = $src->snapshot['sif_relations'][0];
$extraRelation['relation_type'] = 'SECONDARY';
$src->snapshot['sif_relations'][] = $extraRelation;
$ambiguous = $svc->resolve($item['uuid_item'], $item['version'], 'RECHECK', 'AMBIGUOUS_PAIR', $actor);
$assert($ambiguous['resolution_status'] === 'PENDING'
    && count($ambiguous['comparison']) === 2,
    'two distinct relation types for the same SIF/WEB pair require review');

// No summary-recovery callback may run for a drifted relation, even when the
// only diagnostic code from the current source is a missing summary marker.
$driftedMissing = $missingSummary;
$driftedMissing['sif_relations'][0]['relation_type'] = 'OTHER';
[$svc, $src, $db] = $factory($driftedMissing); $calls = 0;
$repair = static function () use (&$calls): array { $calls++; return ['status' => 'VERIFIED']; };
$svc = new SifLegacyReconciliationService($src, $db, ['TECH'], ['TECH'], $repair);
$src->snapshot = $base;
$item = $seed($db, $src, $scope);
$src->snapshot = $driftedMissing;
$driftedRepair = $svc->resolve($item['uuid_item'], $item['version'], 'RECOVER_SUMMARY', 'DRIFT', $actor);
$assert($driftedRepair['resolution_status'] === 'PENDING' && $calls === 0,
    'changed relation identity cannot trigger UC-047 summary projection');

echo "UC-053 workflow: {$pass} PASS / 0 FAIL (in-memory store, synthetic two-source adapter).\n";
