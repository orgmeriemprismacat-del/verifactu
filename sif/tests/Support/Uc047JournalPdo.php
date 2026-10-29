<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

/** In-memory PDO test double. Does not model MySQL locks, isolation, or durability. */
class Uc047JournalPdo extends \PDO
{
    public bool $active = false;
    public bool $busy = false;
    public ?string $failQuery = null;
    public ?int $failCommitAt = null;
    public bool $dropItemCheckpointUpdate = false;
    public bool $dropItemInsert = false;
    public bool $dropHeaderCheckpointUpdate = false;
    public bool $dropAttemptUpdate = false;
    public bool $dropReopenUpdate = false;
    public bool $dropSupersedeUpdate = false;
    public bool $dropRevisionUpdate = false;
    public int $commits = 0;
    public array $projections = [];
    public array $revisions = [];
    public array $items = [];
    public array $events = [];
    public array $invoiceByUuid = [];
    public array $sourcesByUuid = [];
    public array $invoice = ['NUM_VISIBLE' => 'A2026/7', 'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_COBRAMENT' => 'PAID'];
    public array $allocatedInvoices = ['11111111-1111-4111-8111-111111111111'];
    public string|false $confirmedPayment = '22222222-2222-4222-8222-222222222222';
    public array $sources = [
        ['SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '11', 'FACTURA_RELACIONADA' => '100'],
        ['SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '12', 'FACTURA_RELACIONADA' => '100'],
        ['SOURCE_TYPE' => 'REGAL', 'SOURCE_ID' => '77', 'FACTURA_RELACIONADA' => null],
    ];
    private array $snapshot = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool {
        if ($this->active) return false;
        $this->snapshot = [$this->projections, $this->items, $this->events, $this->revisions];
        $this->active = true;
        return true;
    }
    public function commit(): bool {
        $this->commits++;
        if (!$this->active || $this->failCommitAt === $this->commits) return false;
        $this->active = false;
        return true;
    }
    public function rollBack(): bool {
        if (!$this->active) return false;
        [$this->projections, $this->items, $this->events, $this->revisions] = $this->snapshot;
        $this->active = false;
        return true;
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false {
        return new Uc047JournalStatement($this, preg_replace('/\s+/', ' ', trim($query)));
    }
}

final class Uc047JournalStatement extends \PDOStatement
{
    private mixed $result = false;
    public function __construct(private Uc047JournalPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool {
        $p = $params ?? [];
        $s = $this->sql;
        if ($this->db->failQuery !== null && str_contains($s, $this->db->failQuery)) return false;
        if (str_starts_with($s, 'INSERT INTO sif_legacy_summary_revision ')) {
            $this->db->revisions[$p[0]] ??= ['VERSION_NO'=>0, 'SNAPSHOT_HASH'=>'']; return true;
        }
        if (str_starts_with($s, 'SELECT VERSION_NO, SNAPSHOT_HASH FROM sif_legacy_summary_revision')) {
            $this->result = $this->db->revisions[$p[0]] ?? false; return true;
        }
        if (str_starts_with($s, 'UPDATE sif_legacy_summary_revision SET VERSION_NO')) {
            if (!$this->db->dropRevisionUpdate) {
                $this->db->revisions[$p[2]] = ['VERSION_NO'=>$p[0], 'SNAPSHOT_HASH'=>$p[1]];
            }
            return true;
        }
        if (str_starts_with($s, 'SELECT PROJECTION_KEY FROM sif_legacy_summary_projection')) {
            $this->result = $p[0]; return true;
        }
        if (str_starts_with($s, 'SELECT GET_LOCK')) { $this->result = $this->db->busy ? 0 : 1; return true; }
        if (str_starts_with($s, 'SELECT RELEASE_LOCK')) { $this->result = 1; return true; }
        if (str_starts_with($s, 'SELECT DISTINCT pa.UUID_FACTURA')) { $this->result = $this->db->allocatedInvoices; return true; }
        if (str_starts_with($s, 'SELECT pa.UUID_PAYMENT')) { $this->result = $this->db->confirmedPayment; return true; }
        if (str_starts_with($s, 'SELECT NUM_VISIBLE')) { $this->result = $this->db->invoiceByUuid[$p[0]] ?? $this->db->invoice; return true; }
        if (str_starts_with($s, 'SELECT RESULT, LAST_ERROR_CODE FROM sif_legacy_summary_projection_item')) {
            $this->result = $this->db->items[$p[0] . ':' . $p[1] . ':' . $p[2]] ?? false;
            return true;
        }
        if (str_starts_with($s, 'SELECT STATUS, LAST_ERROR_CODE FROM sif_legacy_summary_projection')) {
            $this->result = $this->db->projections[$p[0]] ?? false;
            return true;
        }
        if (str_contains($s, 'FROM sif_legacy_summary_projection_item')) {
            $this->result = [];
            foreach ($this->db->items as $key => $item) {
                if (!str_starts_with($key, $p[0] . ':')) continue;
                [, $type, $id] = explode(':', $key);
                $this->result[] = ['SOURCE_TYPE' => $type, 'SOURCE_ID' => (int) $id] + $item;
            }
            return true;
        }
        if (str_contains($s, 'FROM sif_legacy_summary_projection_event')) {
            $this->result = array_slice(array_reverse(array_values(array_filter($this->db->events,
                static fn (array $event): bool => $event['key'] === $p[0]))), 0, 100);
            return true;
        }
        if (str_starts_with($s, 'SELECT SOURCE_TYPE')) { $this->result = $this->db->sourcesByUuid[$p[0]] ?? $this->db->sources; return true; }
        if (str_starts_with($s, 'SELECT * FROM sif_legacy_summary_projection ')) {
            $this->result = $this->db->projections[$p[0]] ?? false;
            return true;
        }
        if (str_starts_with($s, 'INSERT INTO sif_legacy_summary_projection (')) {
            $this->db->projections[$p[0]] ??= ['PROJECTION_KEY' => $p[0], 'UUID_FACTURA' => $p[1],
                'UUID_PAYMENT' => $p[2], 'PAYLOAD_JSON' => $p[3], 'STATUS' => 'PENDING', 'ATTEMPTS' => 0, 'LAST_ERROR_CODE' => null];
            return true;
        }
        if (str_starts_with($s, 'INSERT INTO sif_legacy_summary_projection_item ')) {
            if (!$this->db->dropItemInsert) {
                $this->db->items[$p[0] . ':' . $p[1] . ':' . $p[2]] ??= ['RESULT' => 'PENDING', 'LAST_ERROR_CODE' => null];
            }
            return true;
        }
        if (str_starts_with($s, 'INSERT INTO sif_legacy_summary_projection_event ')) {
            $this->db->events[] = ['key' => $p[0], 'action' => $p[1], 'actor' => $p[2], 'reason' => $p[3], 'outcomes' => $p[4]];
            return true;
        }
        if (str_starts_with($s, 'UPDATE sif_legacy_summary_projection_item ')) {
            if (!$this->db->dropItemCheckpointUpdate) {
                $this->db->items[$p[2] . ':' . $p[3] . ':' . $p[4]] = ['RESULT' => $p[0], 'LAST_ERROR_CODE' => $p[1]];
            }
            return true;
        }
        if (str_starts_with($s, 'UPDATE sif_legacy_summary_projection ')) {
            $key = $p[count($p) - 1];
            if (str_contains($s, "STATUS = 'PENDING'")) {
                if (!$this->db->dropAttemptUpdate) {
                    $this->db->projections[$key]['STATUS'] = 'PENDING';
                    $this->db->projections[$key]['ATTEMPTS']++;
                }
            } elseif (str_contains($s, "STATUS = 'SUPERSEDED'")) {
                if (!$this->db->dropSupersedeUpdate) {
                    $this->db->projections[$key]['STATUS'] = 'SUPERSEDED';
                    $this->db->projections[$key]['SUPERSEDED_BY'] = $p[0];
                }
            } elseif (str_contains($s, "STATUS = 'RETRY'")) {
                if (!$this->db->dropReopenUpdate) {
                    $this->db->projections[$key]['STATUS'] = 'RETRY';
                    $this->db->projections[$key]['LAST_ERROR_CODE'] = null;
                }
            } elseif (!$this->db->dropHeaderCheckpointUpdate) {
                $this->db->projections[$key]['STATUS'] = $p[0];
                $this->db->projections[$key]['LAST_ERROR_CODE'] = $p[1];
            }
            return true;
        }
        throw new \RuntimeException('Unexpected UC-047 test SQL: ' . $s);
    }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return $this->result; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->result; }
    public function fetchColumn(int $column = 0): mixed { return $this->result; }
}
