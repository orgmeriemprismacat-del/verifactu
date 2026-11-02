<?php
declare(strict_types=1);

/** Synthetic offline doubles: no database extension, network or mail transport. */
final class ConnexioBBDDSTMT
{
    private ?NewsletterConfirmationTestStatement $statement = null;
    public function __construct() { $GLOBALS['trace'][] = 'db-constructed'; }
    public function connectarBD(): void { $GLOBALS['trace'][] = 'db-connected'; }
    public function prepare(string $sql): NewsletterConfirmationTestStatement|false
    {
        if (!in_array($sql, ['SELECT mail FROM mailing WHERE mail=?', 'INSERT INTO mailing (mail) VALUES (?)'], true)) {
            throw new LogicException('UNEXPECTED_TEST_SQL');
        }
        $GLOBALS['sql'][] = $sql;
        if (str_starts_with($sql, 'INSERT') && empty($GLOBALS['insertPrepareOk'])) {
            $GLOBALS['trace'][] = 'insert-prepare-rejected';
            return false;
        }
        return $this->statement = new NewsletterConfirmationTestStatement($sql);
    }
    public function closeStmt(): void { $GLOBALS['trace'][] = 'statement-closed'; $this->statement = null; }
    public function desconectarBD(): void { $GLOBALS['trace'][] = 'db-disconnected'; }
}

final class NewsletterConfirmationTestStatement
{
    public int $num_rows;
    public int $affected_rows;
    private string $sql;
    public function __construct(string $sql)
    {
        $this->sql = $sql;
        $this->num_rows = !empty($GLOBALS['existing']) ? 1 : 0;
        $this->affected_rows = $GLOBALS['affectedRows'] ?? 1;
    }
    public function bind_param(string $type, string &$email): bool
    {
        $GLOBALS['bindings'][] = [$type, $email];
        if (str_starts_with($this->sql, 'INSERT') && empty($GLOBALS['insertBindOk'])) {
            $GLOBALS['trace'][] = 'insert-bind-rejected';
            return false;
        }
        return true;
    }
    public function execute(): bool
    {
        $insert = str_starts_with($this->sql, 'INSERT');
        $GLOBALS['trace'][] = $insert ? 'insert-attempt' : 'select-attempt';
        if ($insert && !empty($GLOBALS['insertThrows'])) throw new RuntimeException('SYNTHETIC_UNKNOWN_WRITE');
        if ($insert && empty($GLOBALS['insertOk'])) {
            if (!empty($GLOBALS['commitBeforeFalse'])) { $GLOBALS['successfulInserts']++; $GLOBALS['existing'] = true; }
            return false;
        }
        if (!$insert && empty($GLOBALS['selectOk'])) return false;
        if ($insert) { $GLOBALS['successfulInserts']++; $GLOBALS['existing'] = true; }
        return true;
    }
    public function store_result(): bool { return true; }
}

final class Mail
{
    private array $message = [];
    public function addSubject(string $value): void { $this->message['subject'] = $value; }
    public function addHeaders(string ...$values): void { $this->message['headers'] = $values; }
    public function addTo(string $value): void { $this->message['to'] = $value; }
    public function addMissatge(string $value): void { $this->message['html'] = $value; }
    public function sendMessage(): void
    {
        $pending = false;
        try { $GLOBALS['capability']->inspect($GLOBALS['token']); $pending = true; }
        catch (Throwable $ignored) {}
        $this->message['tokenStillPending'] = $pending;
        $this->message['successfulInserts'] = $GLOBALS['successfulInserts'];
        $GLOBALS['trace'][] = 'mail-attempt';
        $GLOBALS['mailAttempts'][] = $this->message;
        if (!empty($GLOBALS['mailThrows'])) throw new RuntimeException('SYNTHETIC_TRANSPORT_FAILURE');
    }
}
