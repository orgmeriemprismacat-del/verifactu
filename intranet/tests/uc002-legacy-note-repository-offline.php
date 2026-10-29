<?php

declare(strict_types=1);

// UC-002 note-only transactional isolation: pure fake PDO, no WEB/SIF/MySQL.
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require __DIR__ . '/../Uc002LegacyPaymentNoteRepository.php';

final class Uc002NoteFakeStatement extends PDOStatement
{
    private array $rows = [];

    public function __construct(private Uc002NoteFakePdo $db, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        $args = $params ?? [];
        $sql = $this->sql;
        if (str_contains($sql, 'FROM uc002_payment_note_command')) {
            $one = $this->db->commands[$args[0]] ?? null;
            $this->rows = $one === null ? [] : [$one];
        } elseif (str_starts_with($sql, 'SELECT COMMAND_UUID FROM uc002_payment_note_outbox')) {
            $this->rows = [];
            foreach ($this->db->outbox as $commandId => $notice) {
                if ((int) $notice['ID_INSC'] === (int) $args[0]
                    && $notice['STATUS'] === 'HOLD_POLICY'
                    && $notice['NOTES_SHA256'] === $args[1]) {
                    $this->rows[] = $commandId;
                }
            }
            sort($this->rows, SORT_STRING);
            $this->rows = array_slice($this->rows, 0, 2);
        } elseif (str_starts_with($sql, 'UPDATE uc002_payment_note_outbox')) {
            if ($this->db->failCancel) {
                throw new RuntimeException('Synthetic cancellation failed');
            }
            foreach ($this->db->outbox as &$notice) {
                if ((int) $notice['ID_INSC'] === (int) $args[0]
                    && $notice['STATUS'] === 'HOLD_POLICY'
                    && $notice['NOTES_SHA256'] !== $args[1]) {
                    $notice['STATUS'] = 'CANCELLED';
                }
            }
            unset($notice);
        } elseif (str_contains($sql, 'FROM uc002_payment_note_outbox')) {
            $one = $this->db->outbox[$args[0]] ?? null;
            $this->rows = $one === null ? [] : [$one];
        } elseif (str_contains($sql, 'FROM inscripcions')) {
            $this->rows = $this->db->enrollment !== null
                && (int) $this->db->enrollment['ID'] === (int) $args[0]
                ? [$this->db->enrollment] : [];
        } elseif (str_starts_with($sql, 'UPDATE inscripcions SET ')) {
            if ($this->db->failUpdate) return false;
            preg_match_all('/\b(pag_observacions|forma_pagament) = \?/', $sql, $m);
            if (count($m[1]) + 1 !== count($args) || $this->db->enrollment === null
                || (int) $args[count($args) - 1] !== (int) $this->db->enrollment['ID']) {
                throw new RuntimeException('Unexpected note-only UPDATE');
            }
            foreach ($m[1] as $i => $column) {
                $this->db->enrollment[$column] = $this->db->alterNoteOnWrite
                    && $column === 'pag_observacions' ? 'unexpected persisted value' : $args[$i];
            }
            ++$this->db->updates;
        } elseif (str_contains($sql, 'INSERT INTO uc002_payment_note_command')) {
            if (count($args) !== 7 || isset($this->db->commands[$args[0]])) {
                throw new RuntimeException('Unexpected duplicate command insert');
            }
            $this->db->commands[$args[0]] = [
                'ID_INSC' => $args[1], 'ACTOR_SHA256' => $args[2],
                'ACTION' => $args[3], 'INTENT_SHA256' => $args[4],
                'BEFORE_SHA256' => $args[5], 'AFTER_SHA256' => $args[6],
            ];
        } elseif (str_contains($sql, 'INSERT INTO uc002_payment_note_outbox')) {
            if ($this->db->failOutbox) {
                throw new RuntimeException('Synthetic failure before WEB COMMIT');
            }
            $this->db->outbox[$args[0]] = [
                'ID_INSC' => $args[1], 'NOTES_SHA256' => $args[2], 'STATUS' => $args[3],
            ];
        } else {
            throw new RuntimeException('Unknown/unsafe UC002 note SQL: ' . $sql);
        }
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

final class Uc002NoteFakePdo extends PDO
{
    public ?array $enrollment = [
        'ID' => 42, 'pag_observacions' => 'Anterior',
        'forma_pagament' => 'Transferència', 'PAGAMENT' => '17.00', 'A_PAGAR' => '90.00',
        'IDPAG' => 567,
    ];
    public array $commands = [];
    public array $outbox = [];
    public bool $failOutbox = false;
    public bool $failCancel = false;
    public bool $failUpdate = false;
    public bool $alterNoteOnWrite = false;
    public bool $failCommit = false;
    public bool $tx = false;
    public int $updates = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    private array $before = [];

    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc002NoteFakeStatement($this, $query);
    }
    public function inTransaction(): bool { return $this->tx; }
    public function beginTransaction(): bool
    {
        if ($this->tx) throw new LogicException('Already inside transaction');
        $this->tx = true;
        $this->before = [$this->enrollment, $this->commands, $this->outbox, $this->updates];
        return true;
    }
    public function commit(): bool
    {
        if ($this->failCommit) return false;
        $this->tx = false; ++$this->commits; return true;
    }
    public function rollBack(): bool
    {
        [$this->enrollment, $this->commands, $this->outbox, $this->updates] = $this->before;
        $this->tx = false;
        ++$this->rollbacks;
        return true;
    }
}

function uc002NoteRequest(Uc002LegacyPaymentNoteRepository $svc, Uc002NoteFakePdo $db,
                          string $action = 'SAVE', string $uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'): array
{
    return [
        'action' => $action,
        'id_insc' => 42,
        'command_id' => $uuid,
        'expected_notes_sha256' => $svc->preview($db, 42)['expected_notes_sha256'],
        'pagobs' => 'Nova observació',
    ];
}

function uc002MustReject(callable $operation, int $code): bool
{
    try { $operation(); }
    catch (Throwable $e) { return $e->getCode() === $code; }
    return false;
}

$tests = [
    'preview is read only, hashes both real WEB note columns' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $v = $svc->preview($db, 42);
        return $v['pagobs'] === 'Anterior' && $v['comfraccio'] === 'Transferència'
            && preg_match('/^[0-9a-f]{64}$/D', $v['expected_notes_sha256']) === 1
            && $db->updates === 0 && !$db->inTransaction();
    },
    'SAVE changes only pag_observacions and commits once' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $result = $svc->apply($db, uc002NoteRequest($svc, $db), 'editor.42');
        return $result['persisted'] && !$result['mail_sent'] && !$result['notification_queued']
            && $result['notification_status'] === null && $db->commits === 1
            && $db->enrollment['pag_observacions'] === 'Nova observació'
            && $db->enrollment['forma_pagament'] === 'Transferència'
            && $db->enrollment['PAGAMENT'] === '17.00'
            && $db->enrollment['A_PAGAR'] === '90.00' && $db->enrollment['IDPAG'] === 567
            && count($db->commands) === 1 && $db->outbox === [];
    },
    'same command replays without a second write' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $input = uc002NoteRequest($svc, $db); $svc->apply($db, $input, 'editor.42');
        $second = $svc->apply($db, $input, 'editor.42');
        return $second['idempotency_reused'] && $db->updates === 1
            && $db->commits === 2 && count($db->commands) === 1;
    },
    'changed idempotency payload is conflict, not another note edit' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db); $svc->apply($db, $req, 'editor.42');
        $req['pagobs'] = 'una altra dada';
        return uc002MustReject(fn() => $svc->apply($db, $req, 'editor.42'), 409)
            && $db->updates === 1 && $db->rollbacks === 1;
    },
    'same command from another actor is rejected' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db); $svc->apply($db, $req, 'editor.42');
        return uc002MustReject(fn() => $svc->apply($db, $req, 'other.55'), 409);
    },
    'stale notes version fails closed and rolls back' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db); $db->enrollment['pag_observacions'] = 'Altra edició';
        return uc002MustReject(fn() => $svc->apply($db, $req, 'editor.42'), 409)
            && $db->enrollment['pag_observacions'] === 'Altra edició'
            && $db->commands === [] && $db->rollbacks === 1;
    },
    'SAVE_SEND atomically holds notification with no SMTP send' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $reply = $svc->apply($db, uc002NoteRequest($svc, $db, 'SAVE_SEND'), 'editor.42');
        return $reply['persisted'] && $reply['notification_intent_saved']
            && $reply['notification_status'] === 'HOLD_POLICY'
            && $reply['notification_queued'] === false && $reply['mail_sent'] === false
            && $db->outbox['aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']['STATUS'] === 'HOLD_POLICY';
    },
    'SAVE_SEND replay does not append a second notification' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db, 'SAVE_SEND');
        $svc->apply($db, $req, 'editor.42'); $reply = $svc->apply($db, $req, 'editor.42');
        return $reply['idempotency_reused'] && count($db->outbox) === 1 && $db->updates === 1;
    },
    'outbox failure rolls back both note and command atomically' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db, 'SAVE_SEND');
        $db->failOutbox = true;
        return uc002MustReject(fn() => $svc->apply($db, $req, 'editor.42'), 0)
            && $db->enrollment['pag_observacions'] === 'Anterior'
            && $db->commands === [] && $db->outbox === []
            && $db->rollbacks === 1 && $db->commits === 0;
    },
    'cannot call writer inside a foreign transaction' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db); $db->beginTransaction();
        return uc002MustReject(fn() => $svc->apply($db, $req, 'editor.42'), 0)
            && $db->updates === 0 && $db->inTransaction();
    },
    'browser payment field is forbidden before opening a transaction' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db);
        $req['pagament'] = '120.00';
        return uc002MustReject(fn() => $svc->apply($db, $req, 'editor.42'), 422)
            && !$db->inTransaction() && $db->commands === [];
    },
    'missing expected version fails before any DB writes' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db); unset($req['expected_notes_sha256']);
        return uc002MustReject(fn() => $svc->apply($db, $req, 'editor.42'), 422)
            && $db->commands === [] && $db->updates === 0;
    },
    'unconfirmed COMMIT never claims notes have been saved' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db); $db->failCommit = true;
        return uc002MustReject(fn() => $svc->apply($db, $req, 'editor.42'), 503)
            && $db->enrollment['pag_observacions'] === 'Anterior'
            && $db->commands === [] && $db->rollbacks === 1 && $db->commits === 0;
    },
    'replay with deleted hold outbox fails closed' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db, 'SAVE_SEND');
        $svc->apply($db, $req, 'editor.42');
        $db->outbox = [];
        return uc002MustReject(fn() => $svc->apply($db, $req, 'editor.42'), 409)
            && $db->updates === 1 && $db->rollbacks === 1;
    },
    'comfraccio-only SAVE preserves existing pagobs' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db);
        unset($req['pagobs']); $req['comfraccio'] = 'Nou acord';
        $svc->apply($db, $req, 'editor.42');
        return $db->enrollment['pag_observacions'] === 'Anterior'
            && $db->enrollment['forma_pagament'] === 'Nou acord'
            && $db->updates === 1;
    },
    'same UUID for different enrollment is never reused' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $req = uc002NoteRequest($svc, $db);
        $svc->apply($db, $req, 'editor.42');
        $req['id_insc'] = 99;
        return uc002MustReject(fn() => $svc->apply($db, $req, 'editor.42'), 409)
            && $db->updates === 1;
    },
    'obsolete SAVE_SEND hold is cancelled after later SAVE edit' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $first = uc002NoteRequest($svc, $db, 'SAVE_SEND');
        $svc->apply($db, $first, 'editor.42');
        $second = uc002NoteRequest($svc, $db, 'SAVE', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb');
        $second['pagobs'] = 'Correcció de nota';
        $reply = $svc->apply($db, $second, 'editor.42');
        $replay = $svc->apply($db, $first, 'editor.42');
        return $reply['persisted'] && $reply['notification_intent_saved'] === false
            && $db->outbox[$first['command_id']]['STATUS'] === 'CANCELLED'
            && $replay['notification_status'] === 'CANCELLED'
            && $db->enrollment['pag_observacions'] === 'Correcció de nota'
            && $replay['mail_sent'] === false;
    },
    'another SEND with unchanged notes persists CANCELLED instead of duplicate HOLD' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $first = uc002NoteRequest($svc, $db, 'SAVE_SEND');
        $svc->apply($db, $first, 'editor.42');
        $second = uc002NoteRequest($svc, $db, 'SAVE_SEND', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb');
        $reply = $svc->apply($db, $second, 'editor.42');
        return $reply['notification_status'] === 'CANCELLED'
            && $reply['notification_intent_saved'] === true
            && $reply['notification_queued'] === false
            && $db->outbox[$first['command_id']]['STATUS'] === 'HOLD_POLICY'
            && $db->outbox[$second['command_id']]['STATUS'] === 'CANCELLED';
    },
    'historical duplicate holds block another SEND, not select arbitrary one' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $first = uc002NoteRequest($svc, $db, 'SAVE_SEND');
        $svc->apply($db, $first, 'editor.42');
        $second = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        $db->outbox[$second] = $db->outbox[$first['command_id']];
        $third = uc002NoteRequest($svc, $db, 'SAVE_SEND', 'cccccccc-cccc-4ccc-8ccc-cccccccccccc');
        return uc002MustReject(fn() => $svc->apply($db, $third, 'editor.42'), 409)
            && count($db->outbox) === 2 && $db->rollbacks === 1;
    },
    'failed stale cancellation rolls back the edited note and new command' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $first = uc002NoteRequest($svc, $db, 'SAVE_SEND');
        $svc->apply($db, $first, 'editor.42');
        $second = uc002NoteRequest($svc, $db, 'SAVE', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb');
        $second['pagobs'] = 'Intent de correcció';
        $db->failCancel = true;
        return uc002MustReject(fn() => $svc->apply($db, $second, 'editor.42'), 0)
            && $db->enrollment['pag_observacions'] === 'Nova observació'
            && $db->outbox[$first['command_id']]['STATUS'] === 'HOLD_POLICY'
            && count($db->commands) === 1 && $db->rollbacks === 1;
    },
    'replay with a different expected-note precondition is a conflict' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $first = uc002NoteRequest($svc, $db);
        $svc->apply($db, $first, 'editor.42');
        $first['expected_notes_sha256'] = hash('sha256', 'different source version');
        return uc002MustReject(fn() => $svc->apply($db, $first, 'editor.42'), 409)
            && $db->updates === 1 && $db->rollbacks === 1;
    },
    'silent WEB note normalization does not commit a false outbox snapshot' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $input = uc002NoteRequest($svc, $db, 'SAVE_SEND');
        $db->alterNoteOnWrite = true;
        return uc002MustReject(fn() => $svc->apply($db, $input, 'editor.42'), 409)
            && $db->enrollment['pag_observacions'] === 'Anterior'
            && $db->commands === [] && $db->outbox === []
            && $db->rollbacks === 1 && $db->commits === 0;
    },
    'unconfirmed WEB UPDATE rolls back without command or HOLD' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $input = uc002NoteRequest($svc, $db, 'SAVE_SEND');
        $db->failUpdate = true;
        return uc002MustReject(fn() => $svc->apply($db, $input, 'editor.42'), 503)
            && $db->enrollment['pag_observacions'] === 'Anterior'
            && $db->commands === [] && $db->outbox === []
            && $db->rollbacks === 1 && $db->commits === 0;
    },
    'corrupt recorded after-hash cannot replay an earlier successful command' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        $input = uc002NoteRequest($svc, $db);
        $svc->apply($db, $input, 'editor.42');
        $db->commands[$input['command_id']]['AFTER_SHA256'] = 'corrupt';
        return uc002MustReject(fn() => $svc->apply($db, $input, 'editor.42'), 409)
            && $db->updates === 1 && $db->rollbacks === 1;
    },
    'unknown enrollment ID is rejected without mutation' => function (): bool {
        $db = new Uc002NoteFakePdo(); $svc = new Uc002LegacyPaymentNoteRepository();
        return uc002MustReject(fn() => $svc->preview($db, 999), 409)
            && $db->updates === 0;
    },
];
$passed = 0;
foreach ($tests as $name => $test) {
    try {
        if (!$test()) throw new RuntimeException('Assertion returned false');
        ++$passed;
        echo '[PASS] ', $name, PHP_EOL;
    } catch (Throwable $error) {
        echo '[FAIL] ', $name, ': ', $error->getMessage(), PHP_EOL;
    }
}
echo "UC002 note repository offline: {$passed}/", count($tests), PHP_EOL;
exit($passed === count($tests) ? 0 : 1);
