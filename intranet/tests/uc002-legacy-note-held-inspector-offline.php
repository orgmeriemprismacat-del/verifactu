<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/Uc002LegacyNoteHeldOutboxInspector.php';

final class Uc002InspectStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private Uc002InspectPdo $db, private string $query) {}
    public function execute(?array $params = null): bool
    {
        $db = $this->db;
        $sql = $this->query;
        $db->queryCount++;
        if (str_contains($sql, 'FROM uc002_payment_note_outbox WHERE COMMAND_UUID = ? LIMIT 2')) {
            $record = $db->outbox[$params[0]] ?? null;
            $this->rows = $record === null ? [] : [['ID_INSC' => $record['ID_INSC']]];
        } elseif (str_contains($sql, 'FROM inscripcions WHERE ID = ? FOR UPDATE')) {
            $record = $db->enrollment;
            $this->rows = $record !== null && (int) $record['ID'] === (int) $params[0]
                ? [$record] : [];
        } elseif (str_contains($sql, 'FROM uc002_payment_note_command WHERE COMMAND_UUID = ? FOR UPDATE')) {
            $record = $db->commands[$params[0]] ?? null;
            $this->rows = $record === null ? [] : [$record];
        } elseif (str_contains($sql, 'FROM uc002_payment_note_outbox WHERE COMMAND_UUID = ? FOR UPDATE')) {
            $record = $db->outbox[$params[0]] ?? null;
            $this->rows = $record === null ? [] : [$record];
        } elseif (str_contains($sql, "STATUS = 'HOLD_POLICY'")) {
            $this->rows = [];
            foreach ($db->outbox as $uuid => $row) {
                if ($row['ID_INSC'] === $params[0] && $row['STATUS'] === 'HOLD_POLICY'
                    && $row['NOTES_SHA256'] === $params[1]) {
                    $this->rows[] = $uuid;
                }
            }
            sort($this->rows, SORT_STRING);
            $this->rows = array_slice($this->rows, 0, 2);
        } else {
            throw new LogicException('UC002 inspector issued unexpected SQL: ' . $sql);
        }
        if ($db->duplicateRead && str_contains($sql, 'FROM uc002_payment_note_command')) {
            $this->rows[] = $this->rows[0] ?? [];
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode !== PDO::FETCH_ASSOC && $mode !== PDO::FETCH_COLUMN) {
            throw new LogicException('Unknown PDO mode');
        }
        return $this->rows;
    }
}
final class Uc002InspectPdo extends PDO
{
    public bool $tx = false;
    public bool $failCommit = false;
    public bool $duplicateRead = false;
    public int $queryCount = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    public ?array $enrollment;
    public array $outbox = [];
    public array $commands = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->tx; }
    public function beginTransaction(): bool { $this->tx = true; return true; }
    public function commit(): bool
    {
        if ($this->failCommit) return false;
        $this->tx = false; $this->commits++; return true;
    }
    public function rollBack(): bool { $this->tx = false; $this->rollbacks++; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (preg_match('/^\\s*(?:UPDATE|INSERT|DELETE|REPLACE|CALL)\\b/i', $query)) {
            throw new LogicException('Inspector cannot modify WEB state');
        }
        return new Uc002InspectStatement($this, $query);
    }
}
const UC002_INSPECT_UUID = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const UC002_INSPECT_UUID_2 = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
function fixture(): Uc002InspectPdo
{
    $db = new Uc002InspectPdo();
    $db->enrollment = ['ID' => 42, 'pag_observacions' => 'Recordatori',
        'forma_pagament' => 'Transferència'];
    $sha = hash('sha256', json_encode([
        'pagobs' => 'Recordatori', 'comfraccio' => 'Transferència'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $db->commands[UC002_INSPECT_UUID] = [
        'ID_INSC' => 42, 'ACTOR_SHA256' => hash('sha256','operator'),
        'INTENT_SHA256' => hash('sha256','payload'),
        'BEFORE_SHA256' => hash('sha256','before'),
        'AFTER_SHA256' => $sha, 'ACTION' => 'SAVE_SEND'
    ];
    $db->outbox[UC002_INSPECT_UUID] = [
        'ID_INSC' => 42, 'NOTES_SHA256' => $sha, 'STATUS' => 'HOLD_POLICY'
    ];
    return $db;
}
function rejected(callable $fn, int $expectedCode): bool
{
    try { $fn(); } catch (Throwable $e) { return $e->getCode() === $expectedCode; }
    return false;
}
$inspector = new Uc002LegacyNoteHeldOutboxInspector();
$cases = [
    'valid policy HOLD remains undeliverable and exposes no note content' => static function () use ($inspector): bool {
        $db = fixture();
        $r = $inspector->inspect($db, UC002_INSPECT_UUID);
        return $r['status'] === 'HOLD_POLICY' && $r['delivery_allowed'] === false
            && $r['recipient_approved'] === false && $r['mail_sent'] === false
            && $r['economic_mutation_performed'] === false
            && !str_contains(json_encode($r), 'Recordatori')
            && $db->commits === 1 && !$db->inTransaction();
    },
    'cancelled historical intent is terminal' => static function () use ($inspector): bool {
        $db = fixture(); $db->outbox[UC002_INSPECT_UUID]['STATUS'] = 'CANCELLED';
        $r = $inspector->inspect($db, UC002_INSPECT_UUID);
        return $r['status'] === 'CANCELLED' && $r['delivery_allowed'] === false;
    },
    'note changed by independent writer requires review' => static function () use ($inspector): bool {
        $db = fixture(); $db->enrollment['pag_observacions'] = 'Changed without UC002 notes writer';
        return $inspector->inspect($db, UC002_INSPECT_UUID)['status'] === 'REVIEW_STALE_NOTES';
    },
    'duplicate active HOLD is not arbitrarily selected' => static function () use ($inspector): bool {
        $db = fixture();
        $db->outbox[UC002_INSPECT_UUID_2] = $db->outbox[UC002_INSPECT_UUID];
        return $inspector->inspect($db, UC002_INSPECT_UUID)['status'] === 'REVIEW_DUPLICATE_HOLD';
    },
    'missing linked note command fails closed' => static function () use ($inspector): bool {
        $db = fixture(); $db->commands = [];
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 409)
            && $db->rollbacks === 1;
    },
    'foreign enrollment in command never inherits another role or notes' => static function () use ($inspector): bool {
        $db = fixture(); $db->commands[UC002_INSPECT_UUID]['ID_INSC'] = 99;
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 409);
    },
    'outbox hash must match immutable recorded post-write hash' => static function () use ($inspector): bool {
        $db = fixture(); $db->commands[UC002_INSPECT_UUID]['AFTER_SHA256'] = hash('sha256', 'other');
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 409);
    },
    'outbox with other status is not deliverable' => static function () use ($inspector): bool {
        $db = fixture(); $db->outbox[UC002_INSPECT_UUID]['STATUS'] = 'PENDING';
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 409);
    },
    'no enrollment source never means empty safe content' => static function () use ($inspector): bool {
        $db = fixture(); $db->enrollment = null;
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 409);
    },
    'no outbox row means no sending' => static function () use ($inspector): bool {
        $db = fixture(); $db->outbox = [];
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 409)
            && $db->commits === 0;
    },
    'noncanonical command UUID rejected before SQL' => static function () use ($inspector): bool {
        $db = fixture();
        return rejected(static fn() => $inspector->inspect($db, 'not-a-command'), 422)
            && $db->queryCount === 0;
    },
    'caller transaction cannot silently become outbox inspector transaction' => static function () use ($inspector): bool {
        $db = fixture(); $db->tx = true;
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 0)
            && $db->queryCount === 0 && $db->inTransaction();
    },
    'inconsistent outbox enrollment cannot be inspected under wrong lock' => static function () use ($inspector): bool {
        $db = fixture(); $db->outbox[UC002_INSPECT_UUID]['ID_INSC'] = 99;
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 409);
    },
    'command must be SEND and never SAVE' => static function () use ($inspector): bool {
        $db = fixture(); $db->commands[UC002_INSPECT_UUID]['ACTION'] = 'SAVE';
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 409);
    },
    'ambiguous command SQL read fails closed' => static function () use ($inspector): bool {
        $db = fixture(); $db->duplicateRead = true;
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 409);
    },
    'corrupt actor identity hash refuses even valid held notes' => static function () use ($inspector): bool {
        $db = fixture(); $db->commands[UC002_INSPECT_UUID]['ACTOR_SHA256'] = 'broken';
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 409);
    },
    'unconfirmed inspection commit rolls back, never claims deliverable' => static function () use ($inspector): bool {
        $db = fixture(); $db->failCommit = true;
        return rejected(static fn() => $inspector->inspect($db, UC002_INSPECT_UUID), 503)
            && $db->rollbacks === 1 && $db->commits === 0;
    }
];
$passed = 0;
foreach ($cases as $title => $test) {
    try { if (!$test()) throw new RuntimeException('Assertion failed'); ++$passed; echo "[PASS] {$title}\n"; }
    catch (Throwable $e) { echo "[FAIL] {$title}: {$e->getMessage()}\n"; }
}
echo "UC002 held note inspector: {$passed}/", count($cases), "\n";
exit($passed === count($cases) ? 0 : 1);
