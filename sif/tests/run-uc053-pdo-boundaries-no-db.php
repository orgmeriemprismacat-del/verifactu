<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Service\PdoLegacyDivergenceSource;
use Prisma\Sif\Service\LegacyDivergenceSnapshotInspector;
use Prisma\Sif\Service\LegacyDivergenceContract as C;
use Prisma\Sif\Repository\PdoLegacyDivergenceStore;

final class Uc053Statement extends PDOStatement
{
    private array $rows = [];
    private int $offset = 0;
    public function __construct(private Uc053Pdo $db, private string $sql) {}
    public function execute(?array $params = null): bool {
        $this->db->log[] = [$this->sql, $params];
        $r = ($this->db->handler)($this->sql, $params ?? []);
        if ($r === false) return false;
        $this->rows = $r; return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed {
        return $this->rows[$this->offset++] ?? false;
    }
    public function fetchColumn(int $column = 0): mixed { return isset($this->rows[0]) ? array_values($this->rows[0])[$column] : false; }
    public function rowCount(): int { return $this->db->affected; }
}
final class Uc053Pdo extends PDO
{
    public bool $active = false, $beginOk = true, $commitOk = true;
    public int $commits = 0, $rollbacks = 0, $affected = 1;
    public array $log = [];
    public function __construct(public Closure $handler) {}
    public function prepare(string $query, array $options = []): PDOStatement|false { return new Uc053Statement($this, $query); }
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool { if (!$this->beginOk) return false; $this->active = true; return true; }
    public function commit(): bool { if (!$this->commitOk) return false; $this->active = false; $this->commits++; return true; }
    public function rollBack(): bool { $this->active = false; $this->rollbacks++; return true; }
    public function exec(string $statement): int|false { $this->log[] = [$statement, []]; return 0; }
}
$pass = 0;
$check = static function(bool $ok, string $name) use (&$pass): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name); $pass++; echo "PASS {$name}\n";
};
$reject = static function(callable $f, string $name) use ($check): void {
    try { $f(); } catch (Throwable) { $check(true, $name); return; }
    throw new RuntimeException('FAIL expected rejection: ' . $name);
};
$u = '00000000-0000-4000-8000-000000000001';
$sifTables = ['factura', 'fact_rels', 'payment_transaction', 'payment_allocation', 'factura_rectificacio', 'enrollment_fund_movement'];
$meta = static fn(array $tables): array => array_map(static fn(string $t): array => ['TABLE_NAME' => $t, 'ENGINE' => 'InnoDB'], $tables);
$sifHandler = static function(string $sql, array $args) use ($u, $sifTables, $meta): array {
    if (str_contains($sql, 'information_schema')) return $meta(array_values(array_intersect($args, $sifTables)));
    if (str_contains($sql, 'FROM fact_rels')) return [['UUID_FACTURA' => $u, 'SOURCE_TYPE' => 'INSCRIPCIO',
        'SOURCE_ID' => '5', 'RELATION_TYPE' => 'ORIGIN', 'ID_FACTURA_LINIA' => '1', 'FACTURA_RELACIONADA' => '8', 'IDPAG' => '20', 'DS_ORDER' => 'test123']];
    if (str_contains($sql, 'FROM factura WHERE')) return [['UUID_FACTURA' => $u, 'NUM_VISIBLE' => 'F26-1',
        'TIPUS_FACTURA' => 'F1', 'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_COBRAMENT' => 'PENDING', 'ESTAT_AEAT' => 'PENDING', 'TOTAL' => '100.00']];
    if (str_contains($sql, 'FROM enrollment_fund_movement') || str_contains($sql, 'FROM factura_rectificacio')
        || str_contains($sql, 'FROM payment_allocation') || str_contains($sql, 'FROM payment_transaction')) return [];
    throw new RuntimeException('Unexpected SIF SQL');
};
$webHandler = static function(string $sql, array $args) use ($u, $meta): array {
    if (str_contains($sql, 'information_schema')) return $meta(array_values(array_intersect($args, ['inscripcions', 'fact_rels'])));
    if (str_contains($sql, 'FROM inscripcions')) return [['ID' => '5', 'IDPAG' => '20', 'FACTURA_RELACIONADA' => '8',
        'A_PAGAR' => '100.00', 'PAGAMENT' => '0.00', 'DATA PAG' => null,
        'OBSERVACIONS' => "Private name and sensitive free text\nSIF F26-1 PENDING {$u}"]];
    if (str_contains($sql, 'FROM fact_rels')) return [['FACTURA_RELACIONADA' => '8', 'SIF_UUID_FACTURA' => $u,
        'TIPUS_DOCUMENT' => 'INVOICE', 'SYNC_STATE' => 'VERIFIED']];
    throw new RuntimeException('Unexpected WEB SQL');
};
$sif = new Uc053Pdo($sifHandler); $web = new Uc053Pdo($webHandler);
$reader = new PdoLegacyDivergenceSource($sif, $web);
$scope = C::scope(['enrollment_ids' => [5]]);
$read = $reader->read($scope);
$check($sif->commits === 1 && $web->commits === 1 && !$sif->active && !$web->active, 'separate source read transactions finish');
$check($read['snapshot']['scope_complete'] === true && count($read['snapshot']['sif_invoices']) === 1, 'enrollment scope expands to linked invoice');
$check(!str_contains(json_encode($read), 'Private name') && !str_contains(json_encode($read), 'sensitive free text'), 'free-text notes never escape source adapter');
$diagnostic = (new LegacyDivergenceSnapshotInspector())->inspect($read['snapshot'])['items'][0];
$check($diagnostic['checks_complete'] === true, 'unpaid issued invoice and zero legacy payment are coherent');
$check(hash_equals($read['state_hash'], C::hash($read['snapshot'])), 'source state hash covers exact minimized snapshot');
$writes = array_filter(array_merge($sif->log, $web->log), static fn(array $q): bool => preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP)/i', $q[0]) === 1);
$check($writes === [], 'reader performs no data mutations');
$sif->active = true;
$reject(fn() => $reader->read($scope), 'source cannot join fiscal transaction'); $sif->active = false;
$reject(fn() => new PdoLegacyDivergenceSource($sif, $sif), 'source rejects same SIF/WEB session');
$bad = new Uc053Pdo(static fn(string $q, array $a): array => array_map(static fn(string $t): array => ['TABLE_NAME' => $t, 'ENGINE' => 'MyISAM'], $a));
$reject(fn() => (new PdoLegacyDivergenceSource($bad, $web))->read($scope), 'nontransactional source rejected');
$missing = new Uc053Pdo(static fn(): array => []);
$reject(fn() => (new PdoLegacyDivergenceSource($missing, $web))->read($scope), 'missing source tables rejected');
$broken = new Uc053Pdo(static function(string $q, array $a) use ($sifHandler): array {
    if (str_contains($q, 'FROM factura WHERE')) throw new RuntimeException('outage'); return $sifHandler($q, $a);
});
$web2 = new Uc053Pdo($webHandler);
$reject(fn() => (new PdoLegacyDivergenceSource($broken, $web2))->read($scope), 'read outage surfaces');
$check($broken->rollbacks === 1 && $web2->rollbacks === 1, 'both reads roll back on source outage');
$oversized = new Uc053Pdo(static function(string $q, array $a) use ($sifHandler): array {
    if (str_contains($q, 'FROM fact_rels')) return array_fill(0, 5001, []); return $sifHandler($q, $a);
});
$reject(fn() => (new PdoLegacyDivergenceSource($oversized, new Uc053Pdo($webHandler)))->read($scope), 'truncated relation export never complete');

$frozen = ['reference' => str_repeat('c', 64), 'code' => 'REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED',
    'evidence' => ['source_type' => 'INSCRIPCIO', 'source_id' => '5', 'uuid_factura' => $u,
        'relation_type' => 'ORIGIN', 'diagnostic_code' => 'REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED', 'resolution_status' => 'NOT_VERIFIED']];
$frozen['hash'] = hash('sha256', json_encode($frozen, JSON_THROW_ON_ERROR));
$frozenBytes = json_encode($frozen, JSON_THROW_ON_ERROR);
$state = ['RESOLUTION_STATUS' => 'PENDING', 'RESOLUTION_ACTION' => 'UC053_REVIEW', 'RESOLVED_BY' => null];
$events = [];
$handler = static function(string $q, array $a) use ($meta, $u, $frozenBytes, &$state, &$events): array {
    if (str_contains($q, 'information_schema')) return $meta(['reconciliation_run', 'reconciliation_item', 'sif_audit_event']);
    if (str_contains($q, 'GET_LOCK') || str_contains($q, 'RELEASE_LOCK')) return [[1]];
    if (str_contains($q, 'FROM reconciliation_item i')) return [['UUID_ITEM' => $u, 'UUID_RUN' => C::stableUuid('batch'),
        'ITEM_TYPE' => 'LEGACY_IDENTITY', 'SOURCE_REFERENCE' => str_repeat('c', 64),
        'DIFFERENCE_CODE' => 'REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED',
        'DIFFERENCE_JSON' => $frozenBytes, 'RESOLUTION_STATUS' => $state['RESOLUTION_STATUS'],
        'STATUS' => 'COMPLETED', 'RECONCILIATION_TYPE' => 'SIF_LEGACY_IDENTITY', 'SOURCE_SYSTEM' => 'SIF_WEB',
        'SUMMARY_JSON' => '{"environment":"test"}']];
    if (str_contains($q, 'SELECT CHANGESET_JSON')) {
        if (str_contains($q, 'ORDER BY ID DESC')) {
            foreach (array_reverse($events) as $e) if (in_array($e['result'], ['RESOLVED', 'PENDING'], true)) return [[
                'CHANGESET_JSON'=>C::json($e),'UUID_EVENT'=>$e['uuid_event'],'RESOURCE_ID'=>$e['uuid_item'],
                'RESULT'=>$e['result'],'AFTER_HASH'=>$e['after_hash']??null]];
            return [];
        }
        foreach ($events as $e) if ($e['uuid_event'] === $a[0]) return [['CHANGESET_JSON' => C::json($e)]];
        return [];
    }
    if (str_contains($q, 'UPDATE reconciliation_item')) {
        $state = ['RESOLUTION_STATUS' => $a[0], 'RESOLUTION_ACTION' => $a[1], 'RESOLVED_BY' => $a[2]]; return [];
    }
    if (str_contains($q, 'SELECT RESOLUTION_STATUS')) return [$state];
    if (str_contains($q, 'INSERT INTO sif_audit_event')) { $events[] = json_decode($a[12], true, 64, JSON_THROW_ON_ERROR); return []; }
    throw new RuntimeException('Unexpected journal SQL');
};
$sql = new Uc053Pdo($handler); $store = new PdoLegacyDivergenceStore($sql, 'test');
$current = $store->item($u);
$check($current['diagnostic'] === $frozen['evidence'], 'existing UC-082 identity item is consumed unchanged');
// An internally valid JSON blob cannot override UC-082's immutable columns.
foreach ([
    'SOURCE_REFERENCE' => str_repeat('a', 64),
    'DIFFERENCE_CODE' => 'FOREIGN_DIFFERENCE',
] as $column => $different) {
    $mismatched = new Uc053Pdo(static function(string $q, array $a) use ($handler, $column, $different): array {
        $rows = $handler($q, $a);
        if (str_contains($q, 'FROM reconciliation_item i') && $rows !== []) {
            $rows[0][$column] = $different;
        }
        return $rows;
    });
    $reject(fn() => (new PdoLegacyDivergenceStore($mismatched, 'test'))->item($u),
        'UC-082 frozen item rejects inconsistent ' . $column);
}
$wrongCode = new Uc053Pdo(static function(string $q, array $a) use ($handler): array {
    $rows = $handler($q, $a);
    if (str_contains($q, 'FROM reconciliation_item i') && $rows !== []) {
        $item = json_decode($rows[0]['DIFFERENCE_JSON'], true, 64, JSON_THROW_ON_ERROR);
        $item['code'] = 'FOREIGN_DIFFERENCE';
        $item['hash'] = hash('sha256', json_encode([
            'reference' => $item['reference'], 'code' => $item['code'], 'evidence' => $item['evidence']
        ], JSON_THROW_ON_ERROR));
        $rows[0]['DIFFERENCE_JSON'] = json_encode($item, JSON_THROW_ON_ERROR);
        $rows[0]['DIFFERENCE_CODE'] = 'FOREIGN_DIFFERENCE';
    }
    return $rows;
});
$reject(fn() => (new PdoLegacyDivergenceStore($wrongCode, 'test'))->item($u),
    'UC-082 changed code conflicts with frozen diagnostic_code');
$check(($current['target']['relation_type'] ?? null) === 'ORIGIN',
    'UC-082 frozen relation type is retained as the identity to verify');
$check($current['scope'] === C::scope(['invoice_uuids' => [$u], 'enrollment_ids' => ['5']]), 'item provides explicit source scope');
$reorderedHandler = static function(string $q, array $a) use ($handler): array {
    $rows = $handler($q, $a);
    if (str_contains($q, 'FROM reconciliation_item i')) {
        $item = json_decode($rows[0]['DIFFERENCE_JSON'], true, 64, JSON_THROW_ON_ERROR);
        $item['evidence'] = array_reverse($item['evidence'], true);
        $rows[0]['DIFFERENCE_JSON'] = json_encode(array_reverse($item, true), JSON_THROW_ON_ERROR);
    }
    return $rows;
};
$reorderedStore = new PdoLegacyDivergenceStore(new Uc053Pdo($reorderedHandler), 'test');
$check($reorderedStore->item($u)['version'] === $current['version'], 'JSON member order does not invalidate UC-053 source evidence');
$reject(fn() => $store->requested([]), 'journal writes require owned transaction');
$sql->active = true;
$reject(fn() => $store->locked('busy', fn() => null), 'journal lock cannot join fiscal transaction'); $sql->active = false;
$store->locked('test', fn() => $store->atomic(fn() => null));
$check($sql->commits === 1, 'journal named-lock lifecycle and commit execute');
$reject(fn() => $store->atomic(static function(): void { throw new RuntimeException('failure'); }), 'journal callback failure surfaces');
$check($sql->rollbacks === 1, 'journal callback failure rolls back');
$noLock = new Uc053Pdo(static function(string $q, array $a) use ($handler): array { return str_contains($q, 'GET_LOCK') ? [[0]] : $handler($q, $a); });
$reject(fn() => (new PdoLegacyDivergenceStore($noLock, 'test'))->locked('occupied', fn() => null), 'occupied named lock fails closed');
$noCommit = new Uc053Pdo($handler); $noCommit->commitOk = false; $store2 = new PdoLegacyDivergenceStore($noCommit, 'test');
$reject(fn() => $store2->atomic(fn() => null), 'journal commit failure surfaces');
$check($noCommit->rollbacks === 1, 'failed commit rolls back operational transaction');
$actor = ['actor_id' => 'operator', 'roles' => ['TECH'], 'request_id' => 'req1', 'correlation_id' => 'corr1'];
$next = $current; $next['sequence']++; $next['result'] = 'MATCHED'; $next['resolution_status'] = 'RESOLVED';
unset($next['version']); $next['version'] = C::hash($next);
$event = ['uuid_event' => C::stableUuid('event'), 'uuid_item' => $u, 'expected_version' => $current['version'],
    'action' => 'RECHECK', 'result' => 'RESOLVED', 'reason' => 'CHECK', 'actor' => $actor,
    'fingerprint' => str_repeat('d', 64), 'after_hash' => $next['version'],
    'response' => ['uuid_item' => $u, 'resolution_status' => 'RESOLVED', 'version' => $next['version']], 'item_state' => $next];
$store->atomic(fn() => $store->requested($event));
$store->atomic(fn() => $store->finish($next, $event));
$check(count($events) === 2 && $events[0]['result'] === 'REQUESTED' && $events[1]['result'] === 'RESOLVED', 'actual repository writes intent and terminal audit');
$check($store->item($u)['version'] === $next['version'], 'resolution state reloads from immutable audit event');
foreach ([
    'event_result' => static function (array &$e): void { $e['result']='PENDING'; },
    'event_item' => static function (array &$e): void { $e['uuid_item']=C::stableUuid('foreign'); },
    'response_status' => static function (array &$e): void { $e['response']['resolution_status']='PENDING'; },
] as $mode => $tamper) {
    $badEventHandler=static function (string $q,array $args) use ($handler,$tamper): array {
        $rows=$handler($q,$args);
        if (str_contains($q,'SELECT CHANGESET_JSON') && str_contains($q,'ORDER BY ID DESC') && $rows!==[]) {
            $decoded=json_decode($rows[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
            $tamper($decoded);
            $rows[0]['CHANGESET_JSON']=C::json($decoded);
        }
        return $rows;
    };
    $reject(fn() => (new PdoLegacyDivergenceStore(new Uc053Pdo($badEventHandler),'test'))->item($u),
        'inconsistent terminal evidence rejected: '.$mode);
}
$eventlessHandler=static function (string $q,array $args) use ($handler): array {
    if(str_contains($q,'SELECT CHANGESET_JSON') && str_contains($q,'ORDER BY ID DESC')) return [];
    return $handler($q,$args);
};
$reject(fn() => (new PdoLegacyDivergenceStore(new Uc053Pdo($eventlessHandler),'test'))->item($u),
    'RESOLVED row without immutable terminal event cannot be accepted');
// UC053-AUDIT-ANCHOR-01: a forged event may have an internally valid hash
// but must never change the immutable UC-082 target on terminal replay.
$forgedSource = static function(string $mode) use ($handler): Uc053Pdo {
    return new Uc053Pdo(static function(string $q, array $a) use ($handler, $mode): array {
        $rows = $handler($q, $a);
        if (str_contains($q, 'SELECT CHANGESET_JSON') && str_contains($q, 'ORDER BY ID DESC') && $rows !== []) {
            $e = json_decode($rows[0]['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
            if ($mode === 'relation') {
                $e['item_state']['target']['relation_type'] = 'OTHER';
            } elseif ($mode === 'scope') {
                $e['item_state']['scope']['enrollment_ids'] = ['6'];
            }
            if ($mode !== 'after_hash') {
                unset($e['item_state']['version']);
                $e['item_state']['version'] = C::hash($e['item_state']);
                $e['after_hash'] = $e['item_state']['version'];
            } else {
                $e['after_hash'] = str_repeat('0', 64);
            }
            $rows[0]['CHANGESET_JSON'] = C::json($e);
        }
        return $rows;
    });
};
foreach (['relation', 'scope', 'after_hash'] as $forgery) {
    $badStore = new PdoLegacyDivergenceStore($forgedSource($forgery), 'test');
    $reject(fn() => $badStore->item($u), 'replay rejects forged ' . $forgery . ' despite coherent state hash');
}

$mutations = array_values(array_filter($sql->log, static fn(array $q): bool => preg_match('/^\s*(INSERT INTO|UPDATE)\s+([a-z_]+)/i', $q[0]) === 1));
foreach ($mutations as [$query]) {
    preg_match('/^\s*(INSERT INTO|UPDATE)\s+([a-z_]+)/i', $query, $m);
    $check(in_array($m[2], ['reconciliation_item', 'sif_audit_event'], true), 'mutation restricted to per-item state/audit: ' . $m[2]);
    $check(!str_contains($query, 'DIFFERENCE_JSON=') && !str_contains($query, 'SOURCE_REFERENCE='), 'UC-082 frozen evidence is never updated');
}
$badEnvironment = new PdoLegacyDivergenceStore($sql, 'development');
$reject(fn() => $badEnvironment->item($u), 'foreign environment item rejected');
$check(json_encode($frozen, JSON_THROW_ON_ERROR) === $frozenBytes, 'batch plan evidence hash unchanged after UC-053 resolution');
echo "UC-053 PDO boundaries: {$pass} PASS / 0 FAIL (PDO doubles, no MySQL).\n";

