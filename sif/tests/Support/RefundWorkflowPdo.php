<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Support;

/** SQL is deliberately whitelisted; an unexpected query fails this test. */
final class RefundWorkflowPdo extends \PDO
{
    public const INVOICE = '11111111-1111-4111-8111-111111111111';
    public const CHARGE = '22222222-2222-4222-8222-222222222222';
    public const SOURCE_ONE = '33333333-3333-4333-8333-333333333333';
    public const SOURCE_TWO = '44444444-4444-4444-8444-444444444444';
    public const INVOICE_TWO = '55555555-5555-4555-8555-555555555555';
    public const CHARGE_TWO = '66666666-6666-4666-8666-666666666666';
    public const SOURCE_THREE = '77777777-7777-4777-8777-777777777777';
    public const CREDIT = '88888888-8888-4888-8888-888888888888';
    public array $state;
    public array $savepoints = [];
    public array $transactionCalls = ['begin' => 0, 'commit' => 0, 'rollback' => 0];
    public ?string $failure = null;
    public bool $refuseBegin = false;
    public bool $refuseCommit = false;
    public bool $endTransactionOnRefusedCommit = false;
    public int $provenanceInsertAttempts = 0;
    public int $paymentInsertAttempts = 0;
    public int $fundInsertAttempts = 0;
    public ?string $failSql = null;
    public string $failMode = 'execute';
    public string $statementState = '00000';
    public int $affectedRows = 0;
    public bool $loseCommitAck = false;
    public bool $refuseRelease = false;
    public array $lockCalls = [];
    private bool $active = false;
    private array $transactionStart = [];

    public function __construct()
    {
        $this->state = [
            'invoice' => ['UUID_FACTURA' => self::INVOICE, 'NUM_VISIBLE' => 'A2026/28',
                'TOTAL' => '100.00', 'ESTAT_COBRAMENT' => 'PAID'],
            'payments' => [self::CHARGE => ['UUID_PAYMENT' => self::CHARGE,
                'IDEMPOTENCY_KEY' => 'SYNTHETIC-CHARGE', 'TIPUS_MOVIMENT' => 'CHARGE',
                'IMPORT' => '100.00', 'ESTAT' => 'CONFIRMED']],
            'allocations' => [['UUID_PAYMENT' => self::CHARGE, 'UUID_FACTURA' => self::INVOICE,
                'IMPORT_ASSIGNAT' => '100.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT']],
            'claims' => [], 'funds' => [], 'provenance' => [], 'unrelated' => [], 'audit_events' => [],
        ];
        foreach ([self::SOURCE_ONE => '20.00', self::SOURCE_TWO => '80.00'] as $uuid => $amount) {
            $this->state['funds'][$uuid] = [
                'ID' => count($this->state['funds']) + 1, 'UUID_MOVEMENT' => $uuid,
                'IDEMPOTENCY_KEY' => 'SYNTHETIC-SOURCE-' . $uuid, 'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION',
                'ORDRE' => 1, 'UUID_PAYMENT' => self::CHARGE, 'UUID_CREDIT' => null,
                'UUID_FACTURA' => self::INVOICE, 'ID_FACTURA_LINIA' => 28,
                'ID_INSC_ORIGEN' => null, 'ID_INSC_DESTI' => 28, 'IMPORT' => $amount,
                'CURRENCY' => 'EUR', 'UUID_OPERATION' => null, 'CORRELATION_ID' => 'SOURCE',
                'REVERSES_UUID_MOVEMENT' => null, 'NOTES' => null,
                'SOURCE_UUID_FACTURA' => null, 'DESTINATION_UUID_FACTURA' => null,
            ];
        }
        $this->state['invoice'] += ['ESTAT_FACTURA' => 'ISSUED', 'DATA_EMISSIO' => '2026-09-01 12:00:00'];
        $this->state['invoices'] = [self::INVOICE => $this->state['invoice'], self::INVOICE_TWO => [
            'UUID_FACTURA' => self::INVOICE_TWO, 'NUM_VISIBLE' => 'A2026/29', 'TOTAL' => '60.00',
            'ESTAT_COBRAMENT' => 'PAID', 'ESTAT_FACTURA' => 'ISSUED', 'DATA_EMISSIO' => '2026-09-02 12:00:00']];
        $this->state['payments'][self::CHARGE_TWO] = ['UUID_PAYMENT' => self::CHARGE_TWO, 'IDEMPOTENCY_KEY' => 'SYNTHETIC-CHARGE-2',
            'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT' => '60.00', 'ESTAT' => 'CONFIRMED'];
        $this->state['allocations'][0]['ID'] = 1;
        $this->state['allocations'][] = ['ID' => 2, 'UUID_PAYMENT' => self::CHARGE_TWO, 'UUID_FACTURA' => self::INVOICE_TWO,
            'IMPORT_ASSIGNAT' => '60.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT'];
        $this->state['funds'][self::SOURCE_THREE] = array_replace($this->state['funds'][self::SOURCE_ONE], [
            'ID' => 3, 'UUID_MOVEMENT' => self::SOURCE_THREE, 'IDEMPOTENCY_KEY' => 'SOURCE-3',
            'UUID_PAYMENT' => self::CHARGE_TWO, 'UUID_FACTURA' => self::INVOICE_TWO, 'ID_FACTURA_LINIA' => 29,
            'ID_INSC_DESTI' => 29, 'IMPORT' => '60.00']);
        $this->state += ['sif_audit' => [], 'operational' => [], 'credits' => [], 'notices' => []];
    }

    public function beginTransaction(): bool
    {
        ++$this->transactionCalls['begin'];
        if ($this->active) throw new \RuntimeException('nested BEGIN on caller transaction');
        if ($this->refuseBegin) return false;
        $this->transactionStart = $this->state;
        return $this->active = true;
    }

    public function commit(): bool
    {
        ++$this->transactionCalls['commit'];
        if (!$this->active) throw new \RuntimeException('COMMIT outside transaction');
        if ($this->refuseCommit && !$this->endTransactionOnRefusedCommit) return false;
        $this->active = false;
        $this->savepoints = [];
        if ($this->loseCommitAck) { $this->loseCommitAck = false; throw new \RuntimeException('lost commit acknowledgement'); }
        return !$this->refuseCommit;
    }

    public function rollBack(): bool
    {
        ++$this->transactionCalls['rollback'];
        if (!$this->active) throw new \RuntimeException('ROLLBACK outside transaction');
        $this->state = $this->transactionStart;
        $this->savepoints = [];
        $this->active = false;
        return true;
    }

    public function inTransaction(): bool { return $this->active; }

    public function exec(string $statement): int|false
    {
        if (!$this->active) throw new \RuntimeException('savepoint outside transaction');
        if (preg_match('/^SAVEPOINT ([a-zA-Z0-9_]+)$/D', $statement, $m)) {
            $this->savepoints[$m[1]] = $this->state;
        } elseif (preg_match('/^ROLLBACK TO SAVEPOINT ([a-zA-Z0-9_]+)$/D', $statement, $m)) {
            if (!isset($this->savepoints[$m[1]])) throw new \RuntimeException('missing rollback savepoint');
            $this->state = $this->savepoints[$m[1]];
        } elseif (preg_match('/^RELEASE SAVEPOINT ([a-zA-Z0-9_]+)$/D', $statement, $m)) {
            if (!isset($this->savepoints[$m[1]])) throw new \RuntimeException('missing release savepoint');
            unset($this->savepoints[$m[1]]);
        } else {
            throw new \RuntimeException('Unexpected SQL exec: ' . $statement);
        }
        return 0;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if ($this->failSql !== null && str_contains($query, $this->failSql) && $this->failMode === 'prepare') return false;
        return new RefundWorkflowStatement($this, trim((string) preg_replace('/\s+/', ' ', $query)));
    }

    public function errorCode(): ?string { return '00000'; }

    public function summary(): array
    {
        return [count($this->state['payments']), count($this->state['allocations']),
            count($this->state['claims']), count($this->state['funds']),
            count($this->state['provenance']), $this->state['invoice']['ESTAT_COBRAMENT']];
    }

    public function transactionSummary(): array
    {
        return [$this->transactionCalls['begin'], $this->transactionCalls['commit'],
            $this->transactionCalls['rollback'], $this->active];
    }

    public function executeSql(string $sql, array $p): array
    {
        $sql = preg_replace('/\s+/', ' ', preg_replace('/(?<![<>!])=/', ' = ', $sql));
        $this->affectedRows = 0;
        if (str_starts_with($sql, 'SELECT GET_LOCK(')) { $this->lockCalls[] = ['acquire', $p[0]]; return [['locked' => 1]]; }
        if (str_starts_with($sql, 'SELECT RELEASE_LOCK(')) { $this->lockCalls[] = ['release', $p[0]]; return [['released' => $this->refuseRelease ? 0 : 1]]; }
        if (str_starts_with($sql, 'INSERT INTO payment_action_event (')) {
            if ($this->failure === 'terminal' && $p[7] === 'SUCCEEDED' && $p[6] === 'LINK_REFUND') throw new \RuntimeException('injected refund terminal failure');
            $this->state['audit_events'][] = array_combine(['UUID_EVENT', 'UUID_PAYMENT', 'PAYMENT_IDEMPOTENCY_KEY', 'REQUEST_ID',
                'CORRELATION_ID', 'CAUSATION_ID', 'ACTION', 'RESULT', 'IS_TERMINAL', 'SOURCE_ENVIRONMENT', 'SOURCE_CHANNEL',
                'ACTOR_TYPE', 'ACTOR_ID', 'ACTOR_ROLE', 'REASON_CODE', 'BEFORE_HASH', 'AFTER_HASH', 'CHANGESET_JSON', 'ERROR_CODE', 'OCCURRED_AT'], $p);
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO sif_audit_event (')) {
            if ($this->failure === 'completed-journal' && $p[4] === 'REFUND_REGISTRATION_COMPLETED') throw new \RuntimeException('injected case journal failure');
            $this->state['sif_audit'][] = array_combine(['UUID_EVENT', 'REQUEST_ID', 'CORRELATION_ID', 'CAUSATION_ID', 'ACTION', 'RESULT',
                'RESOURCE_TYPE', 'RESOURCE_ID', 'SOURCE_ENVIRONMENT', 'SOURCE_CHANNEL', 'ACTOR_TYPE', 'ACTOR_ID', 'ACTOR_ROLE',
                'REASON_CODE', 'BEFORE_HASH', 'AFTER_HASH', 'CHANGESET_JSON', 'ERROR_CODE', 'OCCURRED_AT'], $p);
            return [];
        }
        if (str_starts_with($sql, 'SELECT CHANGESET_JSON FROM sif_audit_event')) {
            if (str_contains($sql, 'JSON_EXTRACT')) {
                $rows = $this->filter('sif_audit', static function ($r) use ($sql, $p) {
                    if ($r['RESOURCE_TYPE'] !== 'REFUND_CREDIT_CONSUMPTION') return false;
                    $record = json_decode($r['CHANGESET_JSON'], true)['consumption'];
                    return str_contains($sql, '$.consumption.uuid_credit') ? $record['uuid_credit'] === $p[0]
                        : ($record['uuid_payment'] === $p[0] && $record['uuid_factura'] === $p[1]);
                });
                return array_map(static fn ($r) => ['CHANGESET_JSON' => $r['CHANGESET_JSON']], $rows);
            }
            $type = str_contains($sql, "RESOURCE_TYPE = 'REFUND_CREDIT_CONSUMPTION'") ? 'REFUND_CREDIT_CONSUMPTION' : 'REFUND_REGISTRATION_CASE';
            $rows = $this->filter('sif_audit', static fn ($r) => $r['RESOURCE_TYPE'] === $type && $r['RESOURCE_ID'] === $p[0]);
            if (str_contains($sql, 'ORDER BY ID DESC')) $rows = array_slice(array_reverse($rows), 0, 1);
            return array_map(static fn ($r) => ['CHANGESET_JSON' => $r['CHANGESET_JSON']], $rows);
        }
        if (str_starts_with($sql, 'INSERT INTO operational_event (')) {
            if ($this->failure === 'operational') throw new \RuntimeException('injected operational event failure');
            $this->state['operational'][] = $p;
            return [];
        }
        if (str_contains($sql, 'FROM factura WHERE UUID_FACTURA = ')) {
            $row = $this->state['invoices'][$p[0]] ?? null;
            if (str_starts_with($sql, 'SELECT TOTAL FROM')) return $row ? [['TOTAL' => $row['TOTAL']]] : [];
            return $row ? [$row] : [];
        }
        if (str_starts_with($sql, 'UPDATE factura SET ESTAT_COBRAMENT')) {
            $this->state['invoices'][$p[1]]['ESTAT_COBRAMENT'] = $p[0]; return [];
        }
        if (str_starts_with($sql, 'SELECT * FROM payment_transaction WHERE UUID_PAYMENT =')) {
            return isset($this->state['payments'][$p[0]]) ? [$this->state['payments'][$p[0]]] : [];
        }
        if (str_starts_with($sql, "SELECT * FROM payment_transaction WHERE TIPUS_MOVIMENT = 'COMPENSATION'")) {
            return $this->filter('payments', static fn ($r) => $r['TIPUS_MOVIMENT'] === 'COMPENSATION' && $r['ESTAT'] === 'CONFIRMED'
                && (($r['PROVIDER_REF'] ?? null) === $p[0] || ($r['PROVIDER_REF'] ?? null) === 'COMP|' . hash('sha256', $p[1] . '|' . $r['IDEMPOTENCY_KEY'])));
        }
        if (str_starts_with($sql, 'SELECT pt.UUID_PAYMENT, pa.IMPORT_ASSIGNAT FROM payment_transaction pt JOIN payment_allocation')) {
            return $this->filter('allocations', function ($r) use ($p) {
                $payment = $this->state['payments'][$r['UUID_PAYMENT']];
                return $r['UUID_FACTURA'] === $p[0] && $payment['TIPUS_MOVIMENT'] === 'REFUND' && $payment['ESTAT'] === 'CONFIRMED';
            });
        }
        if (str_starts_with($sql, 'SELECT * FROM payment_allocation WHERE UUID_PAYMENT =')) {
            $rows = $this->filter('allocations', static fn ($r) => $r['UUID_PAYMENT'] === $p[0]);
            usort($rows, static fn ($a, $b) => [$a['UUID_FACTURA'], $a['ID']] <=> [$b['UUID_FACTURA'], $b['ID']]);
            return $rows;
        }
        if (str_starts_with($sql, 'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT =')) {
            $type = $p[1] ?? (str_contains($sql, "MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'") ? 'EXTERNAL_ALLOCATION' : 'REFUND_EXIT');
            return $this->filter('funds', static fn ($r) => $r['UUID_PAYMENT'] === $p[0] && $r['MOVEMENT_TYPE'] === $type);
        }
        if (str_starts_with($sql, 'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT =')) {
            return isset($this->state['funds'][$p[0]]) ? [$this->state['funds'][$p[0]]] : [];
        }
        if (str_starts_with($sql, 'SELECT * FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT =')) {
            return $this->filter('provenance', static fn ($r) => $r['UUID_MOVEMENT'] === $p[0]);
        }
        if (str_starts_with($sql, 'SELECT * FROM enrollment_fund_movement WHERE UUID_CREDIT =')) {
            return $this->filter('funds', static fn ($r) => $r['UUID_CREDIT'] === $p[0] && $r['MOVEMENT_TYPE'] === 'CREDIT_CREATE');
        }
        if (str_starts_with($sql, 'SELECT m.* FROM enrollment_fund_movement m')) {
            if (str_contains($sql, 'WHERE m.ID_INSC_DESTI =')) {
                return $this->filter('funds', static fn ($r) => $r['ID_INSC_DESTI'] === $p[0]
                    && ((in_array($r['MOVEMENT_TYPE'], ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION'], true) && $r['UUID_FACTURA'] === $p[1])
                        || ($r['MOVEMENT_TYPE'] === 'INTERNAL_TRANSFER' && $r['DESTINATION_UUID_FACTURA'] === $p[2])));
            }
            return $this->filter('funds', static fn ($r) => $r['ID_INSC_ORIGEN'] === $p[0] || $r['ID_INSC_DESTI'] === $p[1]);
        }
        if (str_starts_with($sql, 'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE MOVEMENT_TYPE')) {
            return $this->filter('funds', static fn ($r) => $r['MOVEMENT_TYPE'] === 'REVERSAL' && $r['REVERSES_UUID_MOVEMENT'] === $p[0]);
        }
        if (str_starts_with($sql, 'SELECT p.IMPORT FROM enrollment_fund_movement_provenance p')) {
            return $this->filter('provenance', static fn ($r) => $r['UUID_SOURCE_MOVEMENT'] === $p[0]);
        }
        if (str_starts_with($sql, 'SELECT p.*, s.ID AS SOURCE_LEDGER_ID')) {
            return array_map(function ($r) {
                $s = $this->state['funds'][$r['UUID_SOURCE_MOVEMENT']];
                return $r + ['SOURCE_LEDGER_ID' => $s['ID'], 'SOURCE_MOVEMENT_TYPE' => $s['MOVEMENT_TYPE'],
                    'SOURCE_ID_INSC_DESTI' => $s['ID_INSC_DESTI'], 'SOURCE_CURRENCY' => $s['CURRENCY'],
                    'SOURCE_UUID_PAYMENT' => $s['UUID_PAYMENT'], 'SOURCE_UUID_FACTURA' => $s['UUID_FACTURA'],
                    'SOURCE_IMPORT' => $s['IMPORT'], 'SOURCE_REVERSED' => 0];
            }, $this->filter('provenance', static fn ($r) => $r['UUID_MOVEMENT'] === $p[0]));
        }
        if (str_contains($sql, 'FROM credit_balance WHERE UUID_CREDIT =')) {
            $row = $this->state['credits'][$p[0]] ?? null;
            return $row ? [$row] : [];
        }
        if (str_starts_with($sql, 'UPDATE credit_balance SET')) {
            $credit = $this->state['credits'][$p[2]] ?? null;
            if ($this->failure === 'credit-update') return [];
            if ($credit && $credit['IMPORT_DISPONIBLE'] === $p[3] && $credit['ESTAT'] === 'ACTIVE') {
                $this->state['credits'][$p[2]]['IMPORT_DISPONIBLE'] = $p[0]; $this->state['credits'][$p[2]]['ESTAT'] = $p[1];
                $this->affectedRows = 1;
            }
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO enrollment_fund_movement (')) {
            ++$this->fundInsertAttempts;
            if ($this->failure === 'second-fund' && $this->fundInsertAttempts === 2) throw new \RuntimeException('injected second fund failure');
            if ($p[2] === 'CREDIT_CREATE') {
                $this->state['funds'][$p[0]] = array_combine(['UUID_MOVEMENT', 'IDEMPOTENCY_KEY', 'MOVEMENT_TYPE', 'ORDRE',
                    'UUID_CREDIT', 'UUID_FACTURA', 'ID_INSC_ORIGEN', 'IMPORT', 'CURRENCY', 'UUID_OPERATION', 'CORRELATION_ID', 'NOTES'], $p)
                    + ['ID' => max(array_column($this->state['funds'], 'ID')) + 1, 'UUID_PAYMENT' => null, 'ID_FACTURA_LINIA' => null,
                        'ID_INSC_DESTI' => null, 'REVERSES_UUID_MOVEMENT' => null, 'SOURCE_UUID_FACTURA' => null, 'DESTINATION_UUID_FACTURA' => null];
                return [];
            }
        }
        if (preg_match('/^(?:INSERT|UPDATE|DELETE) /D', $sql) && !$this->active && !str_starts_with($sql, 'INSERT INTO payment_action_event ')) {
            throw new \RuntimeException('write outside transaction in UC028 PDO double');
        }
        if (str_starts_with($sql, 'SELECT * FROM factura WHERE ')) {
            $column = str_contains($sql, 'NUM_VISIBLE =') ? 'NUM_VISIBLE' : 'UUID_FACTURA';
            return $this->state['invoice'][$column] === $p[0] ? [$this->state['invoice']] : [];
        }
        if (str_starts_with($sql, 'SELECT * FROM payment_transaction WHERE IDEMPOTENCY_KEY')) {
            return $this->filter('payments', static fn (array $r): bool => $r['IDEMPOTENCY_KEY'] === $p[0]);
        }
        if (str_starts_with($sql, 'SELECT DISTINCT pt.* FROM payment_external_receipt_claim')) {
            $rows = [];
            foreach ($p as $key) {
                if (isset($this->state['claims'][$key])) {
                    $uuid = $this->state['claims'][$key]['UUID_PAYMENT'];
                    $rows[$uuid] = $this->state['payments'][$uuid];
                }
            }
            return array_values($rows);
        }
        if (preg_match('/^SELECT \* FROM payment_transaction WHERE (REFERENCIA_BANCARIA|PROVIDER_REF|DS_ORDER) =/', $sql, $m)) {
            return $this->filter('payments', static fn (array $r): bool => ($r[$m[1]] ?? null) === $p[0]);
        }
        if (str_starts_with($sql, 'SELECT UUID_PAYMENT FROM payment_external_receipt_claim')) {
            return array_map(static fn (array $r): array => ['UUID_PAYMENT' => $r['UUID_PAYMENT']],
                $this->filter('claims', static fn (array $r): bool => in_array($r['RECEIPT_KEY'], $p, true)));
        }
        if (str_starts_with($sql, 'INSERT INTO payment_transaction ')) {
            ++$this->paymentInsertAttempts;
            $keys = ['UUID_PAYMENT', 'IDEMPOTENCY_KEY', 'TIPUS_MOVIMENT', 'METODE', 'SOURCE_CHANNEL',
                'IMPORT', 'DATA_MOVIMENT', 'PROVIDER_REF', 'DS_ORDER', 'IDPAG', 'REFERENCIA_BANCARIA',
                'BANK_NAME', 'PAYLOAD_HASH', 'NOTES'];
            $this->state['payments'][$p[0]] = array_combine($keys, $p)
                + ['PAYLOAD_HASH_VERSION' => 2, 'ESTAT' => 'CONFIRMED'];
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO payment_external_receipt_claim ')) {
            $this->state['claims'][$p[0]] = array_combine(
                ['RECEIPT_KEY', 'RECEIPT_TYPE', 'RECEIPT_VALUE', 'UUID_PAYMENT'], $p);
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO payment_allocation ')) {
            $this->state['allocations'][] = ['ID' => count($this->state['allocations']) + 1] + array_combine(
                ['UUID_PAYMENT', 'UUID_FACTURA', 'IMPORT_ASSIGNAT', 'TIPUS_ASSIGNACIO'], $p);
            return [];
        }
        if (str_starts_with($sql, 'SELECT TOTAL FROM factura WHERE UUID_FACTURA')) {
            return $p[0] === self::INVOICE ? [['TOTAL' => $this->state['invoice']['TOTAL']]] : [];
        }
        if (str_starts_with($sql, 'SELECT COALESCE(SUM(pa.IMPORT_ASSIGNAT), 0)')) {
            $sum = 0;
            foreach ($this->state['allocations'] as $row) {
                $payment = $this->state['payments'][$row['UUID_PAYMENT']];
                if ($row['UUID_FACTURA'] === $p[0]
                    && in_array($payment['TIPUS_MOVIMENT'], array_slice($p, 1), true)) {
                    $sum += self::cents($row['IMPORT_ASSIGNAT']);
                }
            }
            return [['sum' => self::amount($sum)]];
        }
        if (str_starts_with($sql, 'UPDATE factura SET ESTAT_COBRAMENT')) {
            $this->state['invoice']['ESTAT_COBRAMENT'] = $p[0];
            return [];
        }
        if (str_starts_with($sql, 'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO FROM payment_allocation')) {
            return $this->filter('allocations', static fn (array $r): bool => $r['UUID_PAYMENT'] === $p[0]);
        }
        if (str_starts_with($sql, 'SELECT UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT')) {
            return isset($this->state['payments'][$p[0]]) ? [$this->state['payments'][$p[0]]] : [];
        }
        if (str_starts_with($sql, 'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, IMPORT, ESTAT, PROVIDER_REF FROM payment_transaction')) {
            $row = $this->state['payments'][$p[0]] ?? null;
            return $row === null ? [] : [array_intersect_key($row, array_flip(['UUID_PAYMENT', 'TIPUS_MOVIMENT', 'IMPORT', 'ESTAT', 'PROVIDER_REF']))];
        }
        if (str_contains($sql, 'FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY =')) {
            if ($this->failure === 'fund-read') throw new \RuntimeException('injected fund read failure');
            return $this->filter('funds', static fn (array $r): bool => $r['IDEMPOTENCY_KEY'] === $p[0]);
        }
        if (str_contains($sql, "FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'REFUND_EXIT'")) {
            return $this->filter('funds', static fn (array $r): bool =>
                $r['MOVEMENT_TYPE'] === 'REFUND_EXIT' && $r['UUID_PAYMENT'] === $p[0]
                && $r['UUID_FACTURA'] === $p[1] && $r['ID_INSC_ORIGEN'] === $p[2]
                && $r['IMPORT'] === $p[3] && $r['CURRENCY'] === $p[4]);
        }
        if (str_starts_with($sql, 'SELECT m.ID, m.IMPORT FROM enrollment_fund_movement m')) {
            return $this->filter('funds', static fn (array $r): bool =>
                $r['UUID_PAYMENT'] === $p[0] && $r['MOVEMENT_TYPE'] === 'REFUND_EXIT');
        }
        if (str_starts_with($sql, 'SELECT m.ID, m.UUID_MOVEMENT, m.MOVEMENT_TYPE, m.ID_INSC_ORIGEN')) {
            return $this->filter('funds', static fn (array $r): bool =>
                $r['ID_INSC_ORIGEN'] === $p[0] || $r['ID_INSC_DESTI'] === $p[1]);
        }
        if (str_starts_with($sql, 'INSERT INTO enrollment_fund_movement (')) {
            if ($this->failure === 'fund-write') throw new \RuntimeException('injected fund insert failure');
            $this->state['funds'][$p[0]] = array_combine(
                ['UUID_MOVEMENT', 'IDEMPOTENCY_KEY', 'MOVEMENT_TYPE', 'ORDRE',
                    'UUID_PAYMENT', 'UUID_FACTURA', 'ID_INSC_ORIGEN', 'IMPORT',
                    'CURRENCY', 'UUID_OPERATION', 'CORRELATION_ID', 'NOTES'], $p
            ) + ['ID' => max(array_column($this->state['funds'], 'ID')) + 1, 'UUID_CREDIT' => null,
                'ID_FACTURA_LINIA' => null, 'ID_INSC_DESTI' => null,
                'REVERSES_UUID_MOVEMENT' => null, 'SOURCE_UUID_FACTURA' => null,
                'DESTINATION_UUID_FACTURA' => null];
            return [];
        }
        if (str_starts_with($sql, 'SELECT ID FROM enrollment_fund_movement WHERE UUID_MOVEMENT')) {
            return isset($this->state['funds'][$p[0]]) ? [['ID' => $this->state['funds'][$p[0]]['ID']]] : [];
        }
        if (str_contains($sql, 'FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN = ? AND ID <= ?')) {
            return $this->filter('funds', static fn (array $r): bool =>
                $r['ID_INSC_ORIGEN'] === $p[0] && $r['ID'] <= $p[1]);
        }
        if (str_starts_with($sql, 'SELECT p.ID, p.UUID_MOVEMENT, p.UUID_SOURCE_MOVEMENT,')) {
            return array_map(function (array $r): array {
                $s = $this->state['funds'][$r['UUID_SOURCE_MOVEMENT']];
                return $r + ['SOURCE_LEDGER_ID' => $s['ID'],
                    'SOURCE_MOVEMENT_TYPE' => $s['MOVEMENT_TYPE'],
                    'SOURCE_ID_INSC_DESTI' => $s['ID_INSC_DESTI'],
                    'SOURCE_CURRENCY' => $s['CURRENCY'], 'SOURCE_UUID_PAYMENT' => $s['UUID_PAYMENT'],
                    'SOURCE_UUID_CREDIT' => $s['UUID_CREDIT'], 'SOURCE_UUID_FACTURA' => $s['UUID_FACTURA'],
                    'SOURCE_DESTINATION_UUID_FACTURA' => $s['DESTINATION_UUID_FACTURA'], 'SOURCE_REVERSED' => 0];
            }, $this->filter('provenance', static fn (array $r): bool => $r['UUID_MOVEMENT'] === $p[0]));
        }
        if (str_contains($sql, 'FROM enrollment_fund_movement WHERE ID < ? AND CURRENCY = ?')) {
            return $this->filter('funds', static fn (array $r): bool =>
                $r['ID'] < $p[0] && $r['CURRENCY'] === $p[1] && $r['ID_INSC_DESTI'] === $p[2]);
        }
        if (str_starts_with($sql, 'SELECT COALESCE(SUM(p.IMPORT), 0)')) {
            $sum = 0;
            foreach ($this->state['provenance'] as $r) {
                if ($r['UUID_SOURCE_MOVEMENT'] === $p[0]) $sum += self::cents($r['IMPORT']);
            }
            return [['sum' => self::amount($sum)]];
        }
        if (str_starts_with($sql, 'INSERT INTO enrollment_fund_movement_provenance ')) {
            ++$this->provenanceInsertAttempts;
            if ($this->failure === 'second-provenance' && $this->provenanceInsertAttempts === 2) {
                throw new \RuntimeException('injected second provenance failure');
            }
            $this->state['provenance'][] = array_combine(
                ['UUID_MOVEMENT', 'UUID_SOURCE_MOVEMENT', 'RELATION_TYPE', 'ORDRE', 'IMPORT'], $p
            ) + ['ID' => count($this->state['provenance']) + 1];
            return [];
        }
        throw new \RuntimeException('Unexpected SQL in UC028 PDO double: ' . $sql);
    }

    private function filter(string $table, callable $predicate): array
    {
        return array_values(array_filter($this->state[$table], $predicate));
    }

    private static function cents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private static function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

final class RefundWorkflowStatement extends \PDOStatement
{
    private array $rows = [];
    private int $cursor = 0;
    private string $state = '00000';
    private int $affected = 0;

    public function __construct(private RefundWorkflowPdo $db, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        if ($this->db->failSql !== null && str_contains($this->sql, $this->db->failSql)) {
            if ($this->db->failMode === 'execute') return false;
            if ($this->db->failMode === 'state') { $this->state = 'HY000'; return true; }
        }
        $this->cursor = 0;
        $this->rows = $this->db->executeSql($this->sql, $params ?? []);
        $this->affected = $this->db->affectedRows;
        return true;
    }

    public function errorCode(): ?string { return $this->state; }
    public function rowCount(): int { return $this->affected; }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[$this->cursor++] ?? false;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = array_slice($this->rows, $this->cursor);
        $this->cursor = count($this->rows);
        return $mode === \PDO::FETCH_COLUMN
            ? array_map(static fn (array $row): mixed => array_values($row)[0], $rows) : $rows;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        $row = $this->rows[$this->cursor++] ?? null;
        return $row === null ? false : (array_values($row)[$column] ?? false);
    }
}

