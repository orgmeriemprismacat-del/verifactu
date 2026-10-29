<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/Uc002LegacyNoteHeldIntentPolicy.php';

final class Uc002HeldStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private Uc002HeldPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $id = $params[0] ?? null;
        $sha = $params[1] ?? null;
        if (str_starts_with($this->sql, 'UPDATE uc002_payment_note_outbox')) {
            foreach ($this->db->outbox as &$row) {
                if ($row['ID_INSC'] === $id && $row['STATUS'] === 'HOLD_POLICY'
                    && $row['NOTES_SHA256'] !== $sha) {
                    $row['STATUS'] = 'CANCELLED';
                    ++$this->db->cancelled;
                }
            }
            unset($row);
            ++$this->db->updateQueries;
        } elseif (str_starts_with($this->sql, 'SELECT COMMAND_UUID FROM uc002_payment_note_outbox')) {
            $this->rows = [];
            foreach ($this->db->outbox as $command => $row) {
                if ($row['ID_INSC'] === $id && $row['STATUS'] === 'HOLD_POLICY'
                    && $row['NOTES_SHA256'] === $sha) {
                    $this->rows[] = $command;
                }
            }
            sort($this->rows, SORT_STRING);
            $this->rows = array_slice($this->rows, 0, 2);
            ++$this->db->selectQueries;
        } else {
            throw new LogicException('UC002 outbox guard introduced unexpected SQL');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode !== PDO::FETCH_COLUMN) throw new LogicException('Only UUID column allowed');
        return $this->rows;
    }
}
final class Uc002HeldPdo extends PDO
{
    public array $outbox = [];
    public int $cancelled = 0;
    public int $updateQueries = 0;
    public int $selectQueries = 0;
    public function __construct(public bool $tx = true) {}
    public function inTransaction(): bool { return $this->tx; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc002HeldStatement($this, $query);
    }
}
function hold(string $command, string $sha, string $status = 'HOLD_POLICY', int $id = 42): array
{
    return ['COMMAND_UUID' => $command, 'ID_INSC' => $id,
        'NOTES_SHA256' => $sha, 'STATUS' => $status];
}
const FIRST_UUID = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const SECOND_UUID = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
const THIRD_UUID = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
$first = hash('sha256', 'first');
$second = hash('sha256', 'second');
$service = new Uc002LegacyNoteHeldIntentPolicy();
$tests = [
    'first SEND creates one eligible held intent' => static function () use ($service,$first): bool {
        $db = new Uc002HeldPdo();
        return $service->afterNoteWrite($db, 42, $first, true) === 'HOLD_POLICY'
            && $db->updateQueries === 1 && $db->selectQueries === 1;
    },
    'SAVE never asks for a new notification' => static function () use ($service,$first): bool {
        $db = new Uc002HeldPdo();
        return $service->afterNoteWrite($db,42,$first,false) === null
            && $db->selectQueries === 0;
    },
    'later note change cancels old held content' => static function () use ($service,$first,$second): bool {
        $db = new Uc002HeldPdo();
        $db->outbox[FIRST_UUID] = hold(FIRST_UUID,$first);
        return $service->afterNoteWrite($db,42,$second,false) === null
            && $db->outbox[FIRST_UUID]['STATUS'] === 'CANCELLED'
            && $db->cancelled === 1;
    },
    'second SEND of unchanged version becomes cancelled, never duplicate hold' => static function () use ($service,$first): bool {
        $db = new Uc002HeldPdo();
        $db->outbox[FIRST_UUID] = hold(FIRST_UUID,$first);
        return $service->afterNoteWrite($db,42,$first,true) === 'CANCELLED'
            && $db->cancelled === 0;
    },
    'held state from another enrollment is never touched' => static function () use ($service,$first,$second): bool {
        $db = new Uc002HeldPdo();
        $db->outbox[FIRST_UUID] = hold(FIRST_UUID,$first,'HOLD_POLICY',99);
        return $service->afterNoteWrite($db,42,$second,true) === 'HOLD_POLICY'
            && $db->outbox[FIRST_UUID]['STATUS'] === 'HOLD_POLICY';
    },
    'cancelled intent is not reactivated' => static function () use ($service,$first): bool {
        $db = new Uc002HeldPdo();
        $db->outbox[FIRST_UUID] = hold(FIRST_UUID,$first,'CANCELLED');
        return $service->afterNoteWrite($db,42,$first,true) === 'HOLD_POLICY'
            && $db->outbox[FIRST_UUID]['STATUS'] === 'CANCELLED';
    },
    'historical duplicate held intents fail closed' => static function () use ($service,$first): bool {
        $db = new Uc002HeldPdo();
        $db->outbox[FIRST_UUID] = hold(FIRST_UUID,$first);
        $db->outbox[SECOND_UUID] = hold(SECOND_UUID,$first);
        try { $service->afterNoteWrite($db,42,$first,true); }
        catch (RuntimeException $e) { return $e->getCode() === 409; }
        return false;
    },
    'closed WEB transaction cannot mutate holds' => static function () use ($service,$first): bool {
        $db = new Uc002HeldPdo(false);
        try { $service->afterNoteWrite($db,42,$first,true); }
        catch (LogicException $e) { return $db->updateQueries === 0; }
        return false;
    },
    'untrusted or corrupt note fingerprints fail before SQL' => static function () use ($service): bool {
        $db = new Uc002HeldPdo();
        try { $service->afterNoteWrite($db,42,'UNTRUSTED',true); }
        catch (InvalidArgumentException $e) { return $e->getCode() === 422 && $db->updateQueries === 0; }
        return false;
    },
    'numeric ID cannot escape its declared column range' => static function () use ($service,$first): bool {
        $db = new Uc002HeldPdo();
        try { $service->afterNoteWrite($db,2147483648,$first,true); }
        catch (InvalidArgumentException $e) { return $db->updateQueries === 0; }
        return false;
    },
    'new version can have one fresh HOLD after cancelling stale one' => static function () use ($service,$first,$second): bool {
        $db = new Uc002HeldPdo();
        $db->outbox[FIRST_UUID] = hold(FIRST_UUID,$first);
        return $service->afterNoteWrite($db,42,$second,true) === 'HOLD_POLICY'
            && $db->outbox[FIRST_UUID]['STATUS'] === 'CANCELLED';
    },
    'two histories from separate enrollments remain independent' => static function () use ($service,$first,$second): bool {
        $db = new Uc002HeldPdo();
        $db->outbox[FIRST_UUID] = hold(FIRST_UUID,$first,'HOLD_POLICY',99);
        $db->outbox[SECOND_UUID] = hold(SECOND_UUID,$second,'HOLD_POLICY',42);
        return $service->afterNoteWrite($db,42,$first,false) === null
            && $db->outbox[FIRST_UUID]['STATUS'] === 'HOLD_POLICY'
            && $db->outbox[SECOND_UUID]['STATUS'] === 'CANCELLED';
    },
];
$pass = 0;
foreach ($tests as $label => $test) {
    try { if (!$test()) throw new RuntimeException('Assertion failed'); ++$pass; echo "[PASS] {$label}\n"; }
    catch (Throwable $e) { echo "[FAIL] {$label}: {$e->getMessage()}\n"; }
}
echo 'UC002 held note intents: ', $pass, '/', count($tests), PHP_EOL;
exit($pass === count($tests) ? 0 : 1);
