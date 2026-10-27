<?php
declare(strict_types=1);

/** Shared in-memory SQL model for UC075 service/UI contract tests. No connection. */
require_once __DIR__ . '/Uc075ExecutionPdo.php';

use Prisma\Sif\Tests\Support\Uc075ExecutionPdo;

final class Uc075RecoveryStatusPdo extends Uc075ExecutionPdo
{
    public int $selects = 0;
    public bool $hideExecutionAudit = false;
    public function execute(string $sql, array $params): array
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql));
        if (str_starts_with($sql, 'SELECT ')) ++$this->selects;
        if ($sql === 'SELECT GET_LOCK(?, 5)' || $sql === 'SELECT RELEASE_LOCK(?)') return [['result' => 1]];
        if ($sql === 'SELECT * FROM fiscal_chain_state WHERE ID = 1') return [$this->chain];
        if ($sql === "SELECT * FROM factura_registres WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE IN ('ALTA', 'SUBSANACIO') AND FISCAL_ORDER < ? ORDER BY FISCAL_ORDER DESC LIMIT 1 FOR UPDATE") {
            foreach (array_reverse($this->records) as $row) {
                if ($row['UUID_FACTURA'] === $params[0] && $row['FISCAL_ORDER'] < $params[1]
                    && in_array($row['TIPUS_REGISTRE'], ['ALTA', 'SUBSANACIO'], true)) return [$row];
            }
            return [];
        }
        if ($sql === 'SELECT * FROM factura WHERE UUID_FACTURA = ?') {
            return $params[0] === $this->invoice['UUID_FACTURA'] ? [$this->invoice] : [];
        }
        if (str_starts_with($sql, 'SELECT UUID_EVENT, ACTOR_ID, ACTOR_ROLE, RESULT, RESOURCE_TYPE,')) {
            return array_values(array_filter($this->eventRows(), static fn ($r) =>
                $r['REQUEST_ID'] === $params[0] && $r['ACTION'] === 'FISCAL_CORRECTION_CLASSIFIED'));
        }
        if ($sql === 'SELECT * FROM sif_audit_event WHERE UUID_EVENT = ? LIMIT 1'
            || str_starts_with($sql, 'SELECT UUID_EVENT, ACTION, RESULT, RESOURCE_TYPE,')) {
            return array_values(array_filter($this->eventRows(), static fn ($r) => $r['UUID_EVENT'] === $params[0]));
        }
        if ($sql === 'SELECT STATUS, ATTEMPTS FROM fiscal_queue WHERE IDEMPOTENCY_KEY = ? AND UUID_FACTURA = ?') {
            foreach ($this->queues as $r) if ($r['IDEMPOTENCY_KEY'] === $params[0] && $r['UUID_FACTURA'] === $params[1]) {
                return [array_intersect_key($r, array_flip(['STATUS', 'ATTEMPTS']))];
            }
            return [];
        }
        if ($sql === 'SELECT ESTAT_AEAT, DATE_SENT FROM factura_registres WHERE UUID_FACTURA = ? AND FISCAL_ORDER = ?') {
            foreach ($this->records as $r) if ($r['UUID_FACTURA'] === $params[0] && $r['FISCAL_ORDER'] === $params[1]) {
                return [['ESTAT_AEAT' => $r['ESTAT_AEAT'], 'DATE_SENT' => $r['DATE_SENT'] ?? null]];
            }
            return [];
        }
        if (str_starts_with($sql, "SELECT * FROM sif_audit_event WHERE ACTION = 'FISCAL_RECORD_EXECUTED'")) {
            if ($this->hideExecutionAudit) return [];
            return array_values(array_filter($this->eventRows(), static fn ($r) =>
                $r['ACTION'] === 'FISCAL_RECORD_EXECUTED' && $r['RESULT'] === 'SUCCEEDED'
                && $r['CAUSATION_ID'] === $params[0] && $r['RESOURCE_TYPE'] === 'FACTURA_REGISTRE'
                && $r['RESOURCE_ID'] === $params[1]));
        }
        return parent::execute($sql, $params);
    }
    public function eventRows(): array
    {
        $fields = ['UUID_EVENT', 'REQUEST_ID', 'CORRELATION_ID', 'CAUSATION_ID',
            'ACTION', 'RESULT', 'RESOURCE_TYPE', 'RESOURCE_ID', 'SOURCE_ENVIRONMENT',
            'SOURCE_CHANNEL', 'ACTOR_TYPE', 'ACTOR_ID', 'ACTOR_ROLE', 'REASON_CODE',
            'BEFORE_HASH', 'AFTER_HASH', 'CHANGESET_JSON', 'ERROR_CODE', 'OCCURRED_AT'];
        return array_map(static fn ($row) => array_combine($fields, $row), $this->audits);
    }
    public function state(): array { return [$this->invoice, $this->records, $this->queues, $this->audits, $this->chain]; }
}

