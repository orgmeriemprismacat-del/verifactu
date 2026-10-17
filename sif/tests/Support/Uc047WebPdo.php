<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

use PDO;
use PDOStatement;
use Closure;
use RuntimeException;
use PDOException;

// PDO fixture only: no real database or MySQL lock semantics.
class Uc047WebPdo extends PDO {
    public array $inscriptions;
    public ?string $updatedPayment = null;
    public array $gifts;
    public array $locks = [];
    public array $states = [];
    public array $history = [];
    public ?Closure $afterCommit = null;
    public ?int $dropStructuredId = null;
    public ?int $dropUpdateId = null;
    public ?int $failReadId = null;
    public bool $failCommit = false;
    public array $engines = ['inscripcions'=>'InnoDB', 'regal'=>'InnoDB', 'sif_legacy_summary_state'=>'InnoDB', 'sif_legacy_summary_history'=>'InnoDB'];
    private bool $active = false;
    private array $before = [];
    public function __construct(array $inscriptions, array $gifts = []) {
        $this->inscriptions = $inscriptions;
        $this->gifts = $gifts;
    }
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool {
        if ($this->active) return false;
        $this->before = [$this->inscriptions, $this->gifts, $this->states, $this->history];
        $this->active = true;
        return true;
    }
    public function commit(): bool { if (!$this->active || $this->failCommit) return false; $this->active=false; $this->before=[]; if ($this->afterCommit !== null) { $hook=$this->afterCommit; $this->afterCommit=null; $hook(); } return true; }
    public function rollBack(): bool {
        if (!$this->active) return false;
        [$this->inscriptions,$this->gifts,$this->states,$this->history] = $this->before;
        $this->active = false;
        return true;
    }
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        return new Uc047WebStatement($this, $query);
    }
}
final class Uc047WebStatement extends PDOStatement {
    private array|string|false $selected = false;
    private int $affected = 0;
    public function __construct(private Uc047WebPdo $db, private string $sql) {}
    public function execute(?array $params=null): bool {
        $params ??= [];
        if (str_starts_with($this->sql, 'SELECT A_PAGAR')) {
            $this->selected = $this->db->inscriptions[(int) $params[0]] ?? false;
            return true;
        }
        if (str_contains($this->sql, 'SET PAGAMENT = ?')) {
            $id = (int) $params[8];
            if (isset($this->db->inscriptions[$id])) {
                $this->db->updatedPayment = (string) $params[0];
                $this->db->inscriptions[$id]['PAGAMENT'] = (string) $params[0];
                $this->affected = 1;
            }
            return true;
        }
        if (str_contains($this->sql,'information_schema.TABLES')) {
            $this->selected = $this->db->engines[(string)$params[0]] ?? false;
            return true;
        }
        if (str_contains($this->sql, 'FROM sif_legacy_summary_state')) {
            $this->selected = $this->db->states[$params[0].':'.$params[1].':'.$params[2]] ?? false;
            return true;
        }
        if (str_contains($this->sql, 'FROM sif_legacy_summary_history')) {
            if (count($params) === 3) {
                // Historical existence probe for a source whose state row is absent.
                $this->selected = false;
                $prefix = $params[0].':'.$params[1].':'.$params[2].':';
                foreach ($this->db->history as $key => $row) {
                    if (str_starts_with((string) $key, $prefix)) {
                        $this->selected = (string) $row['VERSION_NO'];
                        break;
                    }
                }
            } else {
                $this->selected = $this->db->history[$params[0].':'.$params[1].':'.$params[2].':'.$params[3]] ?? false;
            }
            return true;
        }
        if (str_starts_with($this->sql, 'INSERT INTO sif_legacy_summary_')) {
            $row = array_combine(['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','VERSION_NO','NUM_VISIBLE','ESTAT_COBRAMENT','SNAPSHOT_HASH','PROJECTION_KEY'], $params);
            $key = $params[0].':'.$params[1].':'.$params[2];
            if (str_contains($this->sql, 'INSERT INTO sif_legacy_summary_history')) {
                $key .= ':'.$params[3];
                if (isset($this->db->history[$key])) throw new PDOException('duplicate history',23000);
                $this->db->history[$key] = $row;
            } elseif ($this->db->dropStructuredId !== (int) $params[2]) {
                $this->db->states[$key] = $row;
            }
            return true;
        }
        if (str_starts_with($this->sql, 'UPDATE sif_legacy_summary_state')) {
            $key = $params[5].':'.$params[6].':'.$params[7];
            if ($this->db->dropStructuredId !== (int) $params[7]
                && isset($this->db->states[$key]) && $this->db->states[$key]['VERSION_NO'] < $params[8]) {
                $this->db->states[$key] = ['UUID_FACTURA'=>$params[5], 'SOURCE_TYPE'=>$params[6], 'SOURCE_ID'=>$params[7],
                    'VERSION_NO'=>$params[0], 'NUM_VISIBLE'=>$params[1], 'ESTAT_COBRAMENT'=>$params[2],
                    'SNAPSHOT_HASH'=>$params[3], 'PROJECTION_KEY'=>$params[4]];
            }
            return true;
        }
        if (str_starts_with($this->sql,'SELECT ')) {
            $id=(int)$params[0];
            if ($this->db->failReadId === $id) return false;
            $this->db->locks[] = $id;
            $this->selected = str_contains($this->sql,'FROM regal')
                ? ($this->db->gifts[$id]??false)
                : ($this->db->inscriptions[$id]??false);
            return true;
        }
        if (str_starts_with($this->sql,'UPDATE inscripcions')) {
            $id=(int)$params[3];
            if ($this->db->dropUpdateId === $id || !isset($this->db->inscriptions[$id])) return true;
            $row = $this->db->inscriptions[$id];
            if (in_array($row['FACTURA_RELACIONADA'], [null, '', 0, '0', '00'], true)
                && $params[0] !== null) {
                $row['FACTURA_RELACIONADA'] = $params[0];
            }
            if (!str_contains((string)$row['OBSERVACIONS'],(string)$params[1])) {
                $row['OBSERVACIONS'] .= $params[2];
            }
            $this->db->inscriptions[$id]=$row;
            return true;
        }
        if (str_starts_with($this->sql,'UPDATE regal')) {
            $id=(int)$params[2];
            if (!isset($this->db->gifts[$id])) return true;
            $row=$this->db->gifts[$id];
            if (!str_contains((string)$row['OBSERVACIONS'],(string)$params[0])) {
                $row['OBSERVACIONS'] .= $params[1];
            }
            $this->db->gifts[$id]=$row;
            return true;
        }
        throw new RuntimeException('Unexpected query: '.$this->sql);
    }
    public function rowCount(): int { return $this->affected; }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed { return $this->selected; }
    public function fetchColumn(int $column=0): mixed { return $this->selected; }
}
