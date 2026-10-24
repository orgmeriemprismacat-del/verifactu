<?php

declare(strict_types=1);

// Synthetic PDO state. Runs the real inspector and identity class, never WEB.
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/Uc002LegacyNoteSaveInspector.php';

const NOTE_SAVE_UUID = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

final class NoteSaveStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private NoteSavePdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if ($this->db->failSelect) return false;
        $p = $params ?? [];
        if (str_contains($this->sql, 'FROM inscripcions')) {
            $this->db->queries[] = 'enrollment';
            $row = $this->db->enrollment;
            $this->rows = $row !== null && (int) $row['ID'] === (int) $p[0] ? [$row] : [];
        } elseif (str_contains($this->sql, 'FROM uc002_payment_note_command')) {
            $this->db->queries[] = 'command';
            $row = $this->db->command;
            $this->rows = $row !== null && $p[0] === NOTE_SAVE_UUID ? [$row] : [];
            if ($row !== null && $this->db->duplicate) $this->rows[] = $row;
        } else {
            throw new LogicException('Unexpected SELECT: ' . $this->sql);
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode !== PDO::FETCH_ASSOC) throw new LogicException('Unexpected fetch mode');
        return $this->rows;
    }
}
final class NoteSavePdo extends PDO
{
    public bool $tx = false;
    public bool $failCommit = false;
    public bool $failSelect = false;
    public bool $duplicate = false;
    public int $commits = 0;
    public int $rollbacks = 0;
    public array $queries = [];
    public ?array $enrollment;
    public ?array $command;
    public function __construct()
    {
        $this->enrollment = ['ID' => 42, 'pag_observacions' => 'Nova nota',
            'forma_pagament' => 'Banc', 'PAGAMENT' => '99.00'];
        $fingerprint = hash('sha256', json_encode([
            'pagobs' => 'Nova nota', 'comfraccio' => 'Banc'
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->command = ['ID_INSC' => 42, 'ACTION' => 'SAVE',
            'ACTOR_SHA256' => hash('sha256', 'editor.42'),
            'INTENT_SHA256' => hash('sha256', 'intent'),
            'BEFORE_SHA256' => hash('sha256', 'before'),
            'AFTER_SHA256' => $fingerprint];
    }
    public function inTransaction(): bool { return $this->tx; }
    public function beginTransaction(): bool { $this->tx = true; return true; }
    public function commit(): bool
    {
        if ($this->failCommit) return false;
        ++$this->commits; $this->tx = false; return true;
    }
    public function rollBack(): bool
    {
        ++$this->rollbacks; $this->tx = false; return true;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (preg_match('/^\\s*(UPDATE|INSERT|DELETE|REPLACE|CALL)\\b/i', $query)) {
            throw new LogicException('SAVE recovery must never write');
        }
        return new NoteSaveStatement($this, $query);
    }
}
function inspectSave(NoteSavePdo $db, string $actor = 'editor.42',
                     string $uuid = NOTE_SAVE_UUID, int $id = 42): array
{
    return (new Uc002LegacyNoteSaveInspector())->inspect($db, $id, $uuid, $actor);
}
function rejects(callable $fn, int $code): bool
{
    try { $fn(); } catch (Throwable $e) { return $e->getCode() === $code; }
    return false;
}
$cases = [
    'confirmed SAVE current and no retry or economic fields' => static function (): bool {
        $db = new NoteSavePdo(); $a = inspectSave($db);
        return $a['status'] === 'PERSISTED_CURRENT' && $a['persisted'] === true
            && $a['retry_allowed'] === false && $a['mail_sent'] === false
            && $a['mutation_performed'] === false && $a['economic_mutation_performed'] === false
            && $db->queries === ['enrollment', 'command'] && $db->commits === 1;
    },
    'later authorized note revision is superseded not missing' => static function (): bool {
        $db = new NoteSavePdo(); $db->enrollment['pag_observacions'] = 'Darrera revisió';
        $a = inspectSave($db);
        return $a['status'] === 'PERSISTED_SUPERSEDED' && $a['persisted'] === true
            && $a['retry_allowed'] === false;
    },
    'not found is uncertain and never permission to retry' => static function (): bool {
        $db = new NoteSavePdo(); $db->command = null;
        $a = inspectSave($db);
        return $a['status'] === 'UNCONFIRMED' && $a['persisted'] === false
            && $a['retry_allowed'] === false && $db->commits === 1;
    },
    'another actor cannot inspect SAVE' => static function (): bool {
        $db = new NoteSavePdo();
        return rejects(static fn() => inspectSave($db, 'other.10'), 409)
            && $db->rollbacks === 1;
    },
    'foreign enrollment cannot inherit command' => static function (): bool {
        $db = new NoteSavePdo(); $db->command['ID_INSC'] = 99;
        return rejects(static fn() => inspectSave($db), 409);
    },
    'SAVE_SEND is not inspectable via SAVE recovery' => static function (): bool {
        $db = new NoteSavePdo(); $db->command['ACTION'] = 'SAVE_SEND';
        return rejects(static fn() => inspectSave($db), 409);
    },
    'invalid command hash fails closed' => static function (): bool {
        $db = new NoteSavePdo(); $db->command['AFTER_SHA256'] = 'invalid';
        return rejects(static fn() => inspectSave($db), 409);
    },
    'invalid actor fails before any SQL' => static function (): bool {
        $db = new NoteSavePdo();
        return rejects(static fn() => inspectSave($db, 'bad actor'), 403)
            && $db->queries === [];
    },
    'non UUIDv4 fails before SQL' => static function (): bool {
        $db = new NoteSavePdo();
        return rejects(static fn() => inspectSave($db, 'editor.42', 'aaaa'), 422)
            && $db->queries === [];
    },
    'foreign connection transaction is not reused' => static function (): bool {
        $db = new NoteSavePdo(); $db->tx = true;
        return rejects(static fn() => inspectSave($db), 0)
            && $db->queries === [] && $db->inTransaction();
    },
    'missing enrollment refuses command lookup' => static function (): bool {
        $db = new NoteSavePdo(); $db->enrollment = null;
        return rejects(static fn() => inspectSave($db), 409)
            && $db->queries === ['enrollment'] && $db->rollbacks === 1;
    },
    'duplicate command read fails closed' => static function (): bool {
        $db = new NoteSavePdo(); $db->duplicate = true;
        return rejects(static fn() => inspectSave($db), 409);
    },
    'failed SELECT never becomes unconfirmed' => static function (): bool {
        $db = new NoteSavePdo(); $db->failSelect = true;
        return rejects(static fn() => inspectSave($db), 503)
            && $db->rollbacks === 1;
    },
    'unconfirmed COMMIT cannot claim success' => static function (): bool {
        $db = new NoteSavePdo(); $db->failCommit = true;
        return rejects(static fn() => inspectSave($db), 503)
            && $db->rollbacks === 1 && $db->commits === 0;
    },
    'current invalid WEB notes type cannot claim matching state' => static function (): bool {
        $db = new NoteSavePdo(); $db->enrollment['forma_pagament'] = 17;
        return rejects(static fn() => inspectSave($db), 409);
    },
];
$passed = 0;
foreach ($cases as $name => $test) {
    try { $ok = $test(); } catch (Throwable $e) { $ok = false; echo 'DETAIL ', $e->getMessage(), PHP_EOL; }
    echo $ok ? '[PASS] ' : '[FAIL] ', $name, PHP_EOL;
    $passed += (int) $ok;
}
echo 'UC002 SAVE inspector: ', $passed, '/', count($cases), PHP_EOL;
exit($passed === count($cases) ? 0 : 1);
