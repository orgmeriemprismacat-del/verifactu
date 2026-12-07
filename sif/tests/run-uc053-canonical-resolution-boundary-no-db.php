<?php

declare(strict_types=1);

// Actual canonical Workflow/exception; PDO, comparison, audit and transaction
// collaborators below are in-memory doubles. This runner never opens a DB.
namespace Prisma\Sif\Domain {
    final class UuidGenerator
    {
        public function generate(): string { return 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'; }
    }
}

namespace Prisma\Sif\Repository {
    final class SifAuditEventRepository
    {
        public function append(\PDO $db, array $event): void
        {
            $row = [];
            foreach (['action', 'result', 'resource_type', 'source_environment', 'source_channel', 'actor_type', 'reason_code'] as $field) {
                $row[strtoupper($field)] = strtoupper(trim($event[$field]));
            }
            foreach (['request_id', 'correlation_id', 'resource_id', 'actor_id', 'after_hash'] as $field) $row[strtoupper($field)] = trim($event[$field]);
            $row['CHANGESET_JSON'] = json_encode($event['changeset'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $row['ERROR_CODE'] = null;
            $db->events[] = $row;
        }
    }
}

namespace Prisma\Sif\Service {
    final class PaymentActionAttempt {}

    final class PaymentActionGateway
    {
        public function __construct(private \PDO $db) {}

        public function runStarted(PaymentActionAttempt $attempt, callable $operation): array
        {
            $checkpoint = [$this->db->item, $this->db->commands, $this->db->events, $this->db->updates];
            try {
                $result = $operation();
                if ($this->db->failTerminal) throw new \RuntimeException('Synthetic terminal failure');
                return $result;
            } catch (\Throwable $error) {
                [$this->db->item, $this->db->commands, $this->db->events, $this->db->updates] = $checkpoint;
                throw $error;
            }
        }
    }

    final class LegacyReconciliationComparisonService
    {
        public static array $snapshot = [];
        public static int $reads = 0;
        public function __construct(\PDO $sif, \PDO $legacy) {}
        public function compare(array $ids, string $key, array $context, bool $preview = false): array
        {
            self::$reads++;
            return ['input_hash' => hash('sha256', json_encode(self::$snapshot, JSON_THROW_ON_ERROR)),
                'snapshot' => self::$snapshot];
        }
        public function captureForVerification(array $ids): array { return self::$snapshot; }
    }
}

namespace {
    require dirname(__DIR__) . '/src/Exception/SifException.php';
    require dirname(__DIR__) . '/src/Service/LegacyReconciliationWorkflow.php';

    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Service\LegacyReconciliationComparisonService;
    use Prisma\Sif\Service\LegacyReconciliationWorkflow;
    use Prisma\Sif\Service\PaymentActionAttempt;
    use Prisma\Sif\Service\PaymentActionGateway;

    final class Uc053CanonicalStatement extends PDOStatement
    {
        private array $parameters = [];
        public function __construct(private Uc053CanonicalPdo $db, private string $sql) {}

        public function execute(?array $params = null): bool
        {
            $this->parameters = $params ?? [];
            if (str_starts_with($this->sql, 'INSERT INTO legacy_reconciliation_command')) {
                $columns = ['COMMAND_KEY', 'UUID_ITEM', 'ACTION', 'INPUT_HASH', 'EXPECTED_HASH',
                    'ACTOR_ID', 'REQUEST_ID', 'CORRELATION_ID', 'REASON_CODE'];
                if (str_contains($this->sql, 'RESULT_JSON')) $columns[] = 'RESULT_JSON';
                $row = array_combine($columns, $this->parameters);
                $row += ['STATUS' => 'PENDING', 'RESULT_JSON' => null];
                $this->db->commands[$row['COMMAND_KEY']] = $row;
            } elseif (str_starts_with($this->sql, 'UPDATE reconciliation_item SET')) {
                $this->db->updates++;
                $this->db->item['RESOLUTION_STATUS'] = 'RESOLVED';
                $this->db->item['RESOLUTION_ACTION'] = $params[0];
                $this->db->item['RESOLVED_BY'] = $params[1];
                $this->db->item['RESOLVED_AT'] = '2026-10-28 10:00:00.000000';
            } elseif (str_starts_with($this->sql, 'UPDATE legacy_reconciliation_command SET')) {
                $this->db->commands[$params[1]]['STATUS'] = 'COMPLETED';
                $this->db->commands[$params[1]]['RESULT_JSON'] = $params[0];
            }
            return true;
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            if (str_contains($this->sql, 'GET_LOCK')) return [['acquired' => 1]];
            if (str_contains($this->sql, 'RELEASE_LOCK')) return [['released' => 1]];
            if (str_contains($this->sql, 'information_schema')) return [['ENGINE' => 'InnoDB']];
            if (str_contains($this->sql, 'SELECT * FROM legacy_reconciliation_command')) {
                return isset($this->db->commands[$this->parameters[0]]) ? [$this->db->commands[$this->parameters[0]]] : [];
            }
            if (str_contains($this->sql, 'FROM sif_audit_event')) {
                return array_slice(array_values(array_filter($this->db->events, function (array $event): bool {
                    $changes = json_decode($event['CHANGESET_JSON'] ?? '', true);
                    return ($event['RESOURCE_TYPE'] ?? null) === 'RECONCILIATION_ITEM'
                        && ($event['RESOURCE_ID'] ?? null) === $this->parameters[0]
                        && ($event['ACTION'] ?? null) === 'RESOLVE_LEGACY_RECONCILIATION'
                        && ($changes['command_key'] ?? null) === $this->parameters[1];
                })), 0, 2);
            }
            if (str_contains($this->sql, 'FROM reconciliation_item i')) {
                if ($this->db->run['RECONCILIATION_TYPE'] !== 'SIF_LEGACY') return [];
                if (str_contains($this->sql, 'FOR UPDATE') && $this->db->onLockedRead !== null) {
                    ($this->db->onLockedRead)($this->db);
                }
                $row = $this->db->item;
                // Match the real query projection, including aliases only when selected.
                foreach (['RECONCILIATION_TYPE', 'SOURCE_SYSTEM', 'STATUS', 'INPUT_HASH', 'SUMMARY_JSON'] as $field) {
                    if (str_contains($this->sql, 'AS RUN_' . $field)) $row['RUN_' . $field] = $this->db->run[$field];
                }
                return [$row];
            }
            return [];
        }
    }

    final class Uc053CanonicalPdo extends PDO
    {
        public array $run = [];
        public array $item = [];
        public array $commands = [];
        public array $events = [];
        public int $updates = 0;
        public bool $failTerminal = false;
        public ?Closure $onLockedRead = null;
        public function __construct() {}
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new Uc053CanonicalStatement($this, $query);
        }
    }

    $pass = 0;
    $fail = 0;
    $check = static function (bool $condition, string $label) use (&$pass, &$fail): void {
        $condition ? $pass++ : $fail++;
        echo ($condition ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    };
    $reject = static function (callable $call, string $label) use ($check): void {
        try { $call(); $check(false, $label); }
        catch (SifException $error) { $check(in_array($error->getCode(), [404, 409], true), $label); }
        catch (Throwable $error) { $check(false, $label . ' (' . $error::class . ')'); }
    };
    $uuid = '11111111-1111-4111-8111-111111111111';
    $invoice = '33333333-3333-4333-8333-333333333333';
    $build = static function (int $id = 101, string $code = 'SYNC_PENDING') use ($uuid, $invoice): Uc053CanonicalPdo {
        // Exact shape and field order emitted by UC082-ENROLLMENT-2.
        $entry = ['id' => $id,
            'legacy' => [['ID' => (string) $id, 'IDPAG' => '10', 'FACTURA_RELACIONADA' => '20',
                'A_PAGAR' => '100.00', 'PAGAMENT' => '0.00', 'OBSERVACIONS' => [0]]],
            'invoices' => [['UUID_FACTURA' => $invoice, 'NUM_VISIBLE' => 'F1-1', 'ESTAT_COBRAMENT' => 'PENDING',
                'IDPAG' => '10', 'FACTURA_RELACIONADA' => '20']],
            'payments' => [], 'funds' => [], 'available_amount' => '0.00', 'differences' => [$code]];
        $snapshot = ['rule_version' => 'UC082-ENROLLMENT-2', 'scope' => [$id], 'enrollments' => [$entry]];
        $hash = hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
        $summary = ['rule_version' => 'UC082-ENROLLMENT-2', 'scope' => [$id], 'input_hash' => $hash,
            'capture_window_utc' => ['2026-10-27 10:00:00', '2026-10-27 10:00:01'],
            'snapshot' => $snapshot, 'enrollments' => 1, 'differences' => 1];
        $db = new Uc053CanonicalPdo();
        $db->run = ['UUID_RUN' => '22222222-2222-4222-8222-222222222222', 'RECONCILIATION_TYPE' => 'SIF_LEGACY',
            'SOURCE_SYSTEM' => 'WEB', 'STATUS' => 'COMPLETED', 'INPUT_HASH' => $hash,
            'SUMMARY_JSON' => json_encode($summary, JSON_THROW_ON_ERROR)];
        $db->item = ['UUID_ITEM' => $uuid, 'UUID_RUN' => $db->run['UUID_RUN'], 'ITEM_TYPE' => 'LEGACY_ENROLLMENT',
            'SOURCE_REFERENCE' => 'INSCRIPCIO:' . $id, 'UUID_FACTURA' => null, 'UUID_PAYMENT' => null,
            'RESULT' => 'PENDING', 'DIFFERENCE_CODE' => $code, 'DIFFERENCE_JSON' => json_encode([
                'source_id' => $id, 'rule_version' => 'UC082-ENROLLMENT-2',
                'snapshot_hash' => hash('sha256', json_encode($entry, JSON_THROW_ON_ERROR)), 'invoice_uuids' => [$invoice]], JSON_THROW_ON_ERROR),
            'RESOLUTION_STATUS' => 'PENDING', 'RESOLUTION_ACTION' => 'REVIEW_SOURCE', 'RESOLVED_BY' => null, 'RESOLVED_AT' => null];
        return $db;
    };
    $workflow = static fn(Uc053CanonicalPdo $db): LegacyReconciliationWorkflow =>
        new LegacyReconciliationWorkflow($db, new Uc053CanonicalPdo(), ['TECH'], ['TECH'], 'test');
    $copy = static function (Uc053CanonicalPdo $db): Uc053CanonicalPdo {
        $next = new Uc053CanonicalPdo();
        foreach (get_object_vars($db) as $field => $value) $next->$field = $value;
        return $next;
    };
    $itemMethod = new ReflectionMethod(LegacyReconciliationWorkflow::class, 'item');
    $read = static fn(Uc053CanonicalPdo $db): array => $itemMethod->invoke($workflow($db), $uuid);
    $encode = static function (array &$row, string $key, callable $mutate): void {
        $data = json_decode($row[$key], true, 512, JSON_THROW_ON_ERROR);
        $mutate($data);
        $row[$key] = json_encode($data, JSON_THROW_ON_ERROR);
    };
    $reorder = static function (mixed $value) use (&$reorder): mixed {
        if (!is_array($value)) return $value;
        $value = array_map($reorder, $value);
        return array_is_list($value) ? $value : array_reverse($value, true);
    };
    $reseal = static function (Uc053CanonicalPdo $db, array $snapshot): void {
        $summary = json_decode($db->run['SUMMARY_JSON'], true, 512, JSON_THROW_ON_ERROR);
        $summary['snapshot'] = $snapshot;
        $summary['scope'] = $snapshot['scope'];
        $summary['enrollments'] = count($snapshot['scope']);
        $summary['differences'] = array_sum(array_map(static fn($entry): int => count($entry['differences']), $snapshot['enrollments']));
        $summary['input_hash'] = hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
        $db->run['INPUT_HASH'] = $summary['input_hash'];
        $db->run['SUMMARY_JSON'] = json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $evidence = json_decode($db->item['DIFFERENCE_JSON'], true, 512, JSON_THROW_ON_ERROR);
        foreach ($snapshot['enrollments'] as $entry) {
            if ($entry['id'] !== $evidence['source_id']) continue;
            $evidence['snapshot_hash'] = hash('sha256', json_encode($entry, JSON_THROW_ON_ERROR));
            $evidence['invoice_uuids'] = array_column($entry['invoices'], 'UUID_FACTURA');
        }
        $db->item['DIFFERENCE_JSON'] = json_encode($evidence, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    };

    $valid = $build();
    try { $check($read($valid)['SOURCE_REFERENCE'] === 'INSCRIPCIO:101', 'current writer item accepted'); }
    catch (Throwable $error) { $check(false, 'current writer item accepted: ' . $error->getMessage()); }
    foreach (['RUNNING', 'FAILED'] as $status) {
        $db = $build(); $db->run['STATUS'] = $status;
        $reject(fn() => $read($db), 'run ' . $status . ' cannot resolve');
    }
    $mutations = [
        'foreign source' => static function ($db): void { $db->run['SOURCE_SYSTEM'] = 'OTHER'; },
        'foreign item type' => static function ($db): void { $db->item['ITEM_TYPE'] = 'FOREIGN_ITEM'; },
        'future diagnostic' => static function ($db): void { $db->item['DIFFERENCE_CODE'] = 'FUTURE_DIFFERENCE'; },
        'wrong frozen reference' => static function ($db): void { $db->item['SOURCE_REFERENCE'] = 'INSCRIPCIO:999'; },
        'missing frozen JSON' => static function ($db): void { $db->item['DIFFERENCE_JSON'] = null; },
        'invalid JSON' => static function ($db): void { $db->item['DIFFERENCE_JSON'] = '{'; },
        'wrong run hash' => static function ($db): void { $db->run['INPUT_HASH'] = str_repeat('0', 64); },
        'noncanonical physical result' => static function ($db): void { $db->item['RESULT'] = 'MATCHED'; },
        'unsupported resolution status' => static function ($db): void { $db->item['RESOLUTION_STATUS'] = 'IGNORED'; },
    ];
    foreach ($mutations as $label => $mutation) {
        $db = $build(); $mutation($db); $reject(fn() => $read($db), $label . ' denied');
    }
    foreach ([
        'future evidence rule' => static function (&$v): void { $v['rule_version'] = 'UC082-FUTURE'; },
        'wrong evidence source' => static function (&$v): void { $v['source_id'] = 999; },
        'wrong evidence hash' => static function (&$v): void { $v['snapshot_hash'] = str_repeat('f', 64); },
        'wrong invoice evidence' => static function (&$v): void { $v['invoice_uuids'] = []; },
    ] as $label => $mutate) {
        $db = $build(); $encode($db->item, 'DIFFERENCE_JSON', $mutate); $reject(fn() => $read($db), $label . ' denied');
    }
    foreach ([
        'future run rule' => static function (&$v): void { $v['rule_version'] = 'UC082-FUTURE'; },
        'wrong run scope' => static function (&$v): void { $v['scope'] = [999]; },
        'wrong run count' => static function (&$v): void { $v['differences'] = 2; },
        'snapshot body tamper' => static function (&$v): void { $v['snapshot']['enrollments'][0]['available_amount'] = '999.00'; },
    ] as $label => $mutate) {
        $db = $build(); $encode($db->run, 'SUMMARY_JSON', $mutate); $reject(fn() => $read($db), $label . ' denied');
    }
    $db = $build();
    $db->run['SUMMARY_JSON'] = json_encode($reorder(json_decode($db->run['SUMMARY_JSON'], true)), JSON_THROW_ON_ERROR);
    $db->item['DIFFERENCE_JSON'] = json_encode($reorder(json_decode($db->item['DIFFERENCE_JSON'], true)), JSON_THROW_ON_ERROR);
    try { $check($read($db)['SOURCE_REFERENCE'] === 'INSCRIPCIO:101', 'MySQL JSON key reordering preserves writer hashes'); }
    catch (Throwable $error) { $check(false, 'MySQL JSON key reordering preserves writer hashes: ' . $error->getMessage()); }
    $db = $build(); $rich = json_decode($db->run['SUMMARY_JSON'], true)['snapshot'];
    $rich['enrollments'][0]['invoices'][0]['NUM_VISIBLE'] = 'F1/26-é';
    $rich['enrollments'][0]['payments'][] = ['UUID_PAYMENT' => '44444444-4444-4444-8444-444444444444',
        'IDPAG' => 10, 'DS_ORDER' => null, 'IMPORT' => '100.00', 'ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE',
        'UUID_FACTURA' => $invoice, 'IMPORT_ASSIGNAT' => '100.00', 'TOTAL_ALLOCATED' => '100.00'];
    $rich['enrollments'][0]['funds'][] = ['UUID_MOVEMENT' => '55555555-5555-4555-8555-555555555555',
        'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'ID_INSC_ORIGEN' => null, 'ID_INSC_DESTI' => 101,
        'IMPORT' => '100.00', 'CURRENCY' => 'EUR', 'REVERSES_UUID_MOVEMENT' => null];
    $reseal($db, $rich);
    $db->run['SUMMARY_JSON'] = json_encode($reorder(json_decode($db->run['SUMMARY_JSON'], true)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    try { $check($read($db)['SOURCE_REFERENCE'] === 'INSCRIPCIO:101', 'Unicode slashes NULL and scalar types preserve existing hashes'); }
    catch (Throwable $error) { $check(false, 'rich hash compatibility: ' . $error->getMessage()); }
    $db = $build(); $duplicateInvoice = json_decode($db->run['SUMMARY_JSON'], true)['snapshot'];
    $duplicateInvoice['enrollments'][0]['invoices'][] = array_replace($duplicateInvoice['enrollments'][0]['invoices'][0], ['IDPAG' => '11']);
    $duplicateInvoice['enrollments'][0]['legacy'][0]['OBSERVACIONS'] = [0, 0];
    $duplicateInvoice['enrollments'][0]['differences'][] = 'SOURCE_CONFLICT';
    $reseal($db, $duplicateInvoice);
    try { $check($read($db)['SOURCE_REFERENCE'] === 'INSCRIPCIO:101', 'same invoice UUID with distinct source references remains diagnosable'); }
    catch (Throwable $error) { $check(false, 'multiple invoice references: ' . $error->getMessage()); }
    $db = $build(); $large = ['rule_version' => 'UC082-ENROLLMENT-2', 'scope' => range(1, 500), 'enrollments' => []];
    foreach ($large['scope'] as $sourceId) $large['enrollments'][] = json_decode($build($sourceId)->run['SUMMARY_JSON'], true)['snapshot']['enrollments'][0];
    $reseal($db, $large);
    try { $check($read($db)['SOURCE_REFERENCE'] === 'INSCRIPCIO:101', '500-enrollment frozen scope remains supported'); }
    catch (Throwable $error) { $check(false, '500-enrollment scope: ' . $error->getMessage()); }

    // Current sources have been corrected externally. Historical frozen cause remains immutable.
    $current = json_decode($build()->run['SUMMARY_JSON'], true)['snapshot'];
    $current['enrollments'][0]['differences'] = [];
    $current['enrollments'][0]['legacy'][0]['OBSERVACIONS'] = [1];
    LegacyReconciliationComparisonService::$snapshot = $current;
    $hash = hash('sha256', json_encode($current, JSON_THROW_ON_ERROR));
    $payload = ['uuid_item' => $uuid, 'resolution' => 'VERIFY', 'command_key' => 'verify-001', 'expected_hash' => $hash];
    $context = ['actor_id' => 'technician', 'reason' => 'VERIFY_CORRECTION', 'request_id' => 'request-001',
        'correlation_id' => 'correlation-001', 'channel' => 'SIF_PANEL'];
    $resolveMethod = new ReflectionMethod(LegacyReconciliationWorkflow::class, 'resolve');
    $resolve = static fn(Uc053CanonicalPdo $db): array => $resolveMethod->invoke($workflow($db), $payload, $context,
        new PaymentActionGateway($db), new PaymentActionAttempt());
    $db = $build();
    try {
        $result = $resolve($db);
        $check($result['status'] === 'RESOLVED' && $db->updates === 1, 'corrected current cause resolves once');
        $retry = $resolve($db);
        $check($retry['idempotency_reused'] === true && $db->updates === 1, 'completed retry reuses receipt without another update');
        $completed = $copy($db);
    } catch (Throwable $error) {
        $check(false, 'positive resolution/replay: ' . $error->getMessage()); $completed = null;
    }
    foreach ([
        'valid source changed under lock' => static function ($db) use ($build): void {
            $next = $build(999); $db->run = $next->run; $db->item = $next->item;
        },
        'valid cause changed under lock' => static function ($db) use ($build): void {
            $next = $build(101, 'PAYMENT_UNVERIFIED'); $db->run = $next->run; $db->item = $next->item;
        },
        'other command resolved under lock' => static function ($db): void {
            $db->item['RESOLUTION_STATUS'] = 'RESOLVED'; $db->item['RESOLUTION_ACTION'] = 'VERIFY';
            $db->item['RESOLVED_BY'] = 'other-actor'; $db->item['RESOLVED_AT'] = '2026-10-28 10:00:00';
        },
    ] as $label => $mutation) {
        $db = $build(); $db->onLockedRead = $mutation;
        $reject(fn() => $resolve($db), $label . ' denied');
        $check($db->updates === 0 && $db->commands['verify-001']['STATUS'] === 'PENDING', $label . ' leaves no terminal write');
    }
    $db = $build(); $db->onLockedRead = static function ($db) use ($reorder): void {
        $db->run['SUMMARY_JSON'] = json_encode($reorder(json_decode($db->run['SUMMARY_JSON'], true)), JSON_THROW_ON_ERROR);
        $db->item['DIFFERENCE_JSON'] = json_encode($reorder(json_decode($db->item['DIFFERENCE_JSON'], true)), JSON_THROW_ON_ERROR);
    };
    try { $check($resolve($db)['status'] === 'RESOLVED', 'key ordering change under lock is not identity drift'); }
    catch (Throwable $error) { $check(false, 'key ordering change under lock: ' . $error->getMessage()); }

    if ($completed !== null) {
        foreach ([
            'completed replay with corrupt frozen item' => static function ($db): void { $db->item['DIFFERENCE_JSON'] = null; },
            'completed command physical item mismatch' => static function ($db): void { $db->commands['verify-001']['UUID_ITEM'] = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'; },
            'completed command physical action mismatch' => static function ($db): void { $db->commands['verify-001']['ACTION'] = 'SYNC_SUMMARY'; },
            'completed command physical actor mismatch' => static function ($db): void { $db->commands['verify-001']['ACTOR_ID'] = 'other'; },
            'completed receipt item mismatch' => static function ($db) use ($encode): void {
                $encode($db->commands['verify-001'], 'RESULT_JSON', static function (&$v): void { $v['uuid_item'] = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'; });
            },
            'completed receipt anchor mismatch' => static function ($db) use ($encode): void {
                $encode($db->commands['verify-001'], 'RESULT_JSON', static function (&$v): void { $v['item_evidence_hash'] = str_repeat('0', 64); });
            },
            'completed receipt after_hash tamper' => static function ($db) use ($encode): void {
                $encode($db->commands['verify-001'], 'RESULT_JSON', static function (&$v): void { $v['after_hash'] = str_repeat('f', 64); });
            },
            'missing committed terminal audit' => static function ($db): void { $db->events = []; },
            'ambiguous committed terminal audits' => static function ($db): void { $db->events[] = $db->events[0]; },
            'terminal audit actor mismatch' => static function ($db): void { $db->events[0]['ACTOR_ID'] = 'other'; },
            'terminal audit reason mismatch' => static function ($db): void { $db->events[0]['REASON_CODE'] = 'OTHER_REASON'; },
            'terminal audit not successful' => static function ($db): void { $db->events[0]['RESULT'] = 'FAILED'; },
            'terminal audit anchor mismatch' => static function ($db) use ($encode): void {
                $encode($db->events[0], 'CHANGESET_JSON', static function (&$v): void { $v['item_evidence_hash'] = str_repeat('0', 64); });
            },
            'completed replay rebound to another valid frozen scope' => static function ($db) use ($build): void {
                $next = $build(999); $next->item['RESOLUTION_STATUS'] = $db->item['RESOLUTION_STATUS'];
                $next->item['RESOLUTION_ACTION'] = $db->item['RESOLUTION_ACTION'];
                $next->item['RESOLVED_BY'] = $db->item['RESOLVED_BY']; $next->item['RESOLVED_AT'] = $db->item['RESOLVED_AT'];
                $db->item = $next->item; $db->run = $next->run;
            },
        ] as $label => $mutation) {
            $db = $copy($completed); $mutation($db); $reject(fn() => $resolve($db), $label . ' denied');
        }
        $db = $copy($completed);
        $encode($db->commands['verify-001'], 'RESULT_JSON', static function (&$v): void { unset($v['item_evidence_hash']); });
        $encode($db->events[0], 'CHANGESET_JSON', static function (&$v): void { unset($v['item_evidence_hash']); });
        try { $check($resolve($db)['idempotency_reused'] === true, 'pre-hardening completed receipt retains strict compatibility'); }
        catch (Throwable $error) { $check(false, 'pre-hardening completed receipt compatibility: ' . $error->getMessage()); }
        $db = $copy($completed);
        $db->events[0]['CHANGESET_JSON'] = json_encode($reorder(json_decode($db->events[0]['CHANGESET_JSON'], true)), JSON_THROW_ON_ERROR);
        try { $check($resolve($db)['idempotency_reused'] === true, 'terminal audit JSON key order does not break replay'); }
        catch (Throwable $error) { $check(false, 'terminal audit key order: ' . $error->getMessage()); }
    }
    $db = $build(); $db->failTerminal = true;
    try { $resolve($db); $check(false, 'terminal failure is reported'); }
    catch (RuntimeException $error) { $check($error->getMessage() === 'Synthetic terminal failure', 'terminal failure is reported'); }
    $check($db->item['RESOLUTION_STATUS'] === 'PENDING' && $db->commands['verify-001']['STATUS'] === 'PENDING',
        'failed terminal preserves durable command and pending item');
    $pending = $copy($db); $pending->failTerminal = false;
    $check((json_decode($pending->commands['verify-001']['RESULT_JSON'] ?? 'null', true)['phase'] ?? null) === 'RESERVED',
        'durable reservation anchors the item before source work');
    foreach ([['different source', 999, 'SYNC_PENDING'], ['different cause', 101, 'PAYMENT_UNVERIFIED']] as [$label, $sourceId, $code]) {
        $drift = $copy($pending); $changed = $build($sourceId, $code);
        $drift->run = $changed->run; $drift->item = $changed->item;
        $changedSnapshot = json_decode($changed->run['SUMMARY_JSON'], true)['snapshot'];
        $changedSnapshot['enrollments'][0]['differences'] = [];
        $changedSnapshot['enrollments'][0]['legacy'][0]['OBSERVACIONS'] = [1];
        LegacyReconciliationComparisonService::$snapshot = $changedSnapshot;
        $reads = LegacyReconciliationComparisonService::$reads;
        $reject(fn() => $resolve($drift), 'pending retry bound to ' . $label . ' denied');
        $check($drift->updates === 0 && LegacyReconciliationComparisonService::$reads === $reads,
            'pending ' . $label . ' drift rejected before source I/O');
    }
    LegacyReconciliationComparisonService::$snapshot = $current;
    $legacyPending = $copy($pending); $legacyPending->commands['verify-001']['RESULT_JSON'] = null;
    $reads = LegacyReconciliationComparisonService::$reads;
    $reject(fn() => $resolve($legacyPending), 'legacy unanchored PENDING command denied');
    $check(LegacyReconciliationComparisonService::$reads === $reads && $legacyPending->commands['verify-001']['STATUS'] === 'PENDING',
        'legacy pending attempt preserved without unproved repair');
    try {
        $fresh = array_replace($payload, ['command_key' => 'reviewed-new-key', 'resolution' => 'SYNC_SUMMARY']);
        $outcome = $resolveMethod->invoke($workflow($legacyPending), $fresh, $context, new PaymentActionGateway($legacyPending), new PaymentActionAttempt());
        $check($outcome['status'] === 'RESOLVED' && $legacyPending->updates === 1,
            'fresh reviewed command closes already corrected source without a WEB writer');
    } catch (Throwable $error) { $check(false, 'fresh recovery command: ' . $error->getMessage()); }
    $db->failTerminal = false;
    try {
        $recoveryContext = array_replace($context, ['request_id' => 'recovery-request', 'correlation_id' => 'recovery-correlation']);
        $outcome = $resolveMethod->invoke($workflow($db), $payload, $recoveryContext, new PaymentActionGateway($db), new PaymentActionAttempt());
        $check($outcome['status'] === 'RESOLVED' && $db->updates === 1, 'durable pending command resumes after terminal failure');
        $check($db->events[0]['REQUEST_ID'] !== $db->commands['verify-001']['REQUEST_ID'] && $resolve($db)['idempotency_reused'],
            'completed recovery audit is linked by item and command despite a new request');
    }
    catch (Throwable $error) { $check(false, 'durable pending command resume: ' . $error->getMessage()); }
    echo json_encode(['pass' => $pass, 'fail' => $fail, 'php' => PHP_VERSION,
        'scope' => 'real Workflow; PDO/comparison/audit/gateway doubles; no database or environment']) . PHP_EOL;
    exit($fail === 0 ? 0 : 1);
}
