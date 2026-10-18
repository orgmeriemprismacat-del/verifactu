<?php

declare(strict_types=1);

/** Execute the unmodified tableExists function body from the canonical script. */
$source = file_get_contents(__DIR__ . '/../scripts/preflight-redsys-course.php');
if (!is_string($source) || !str_contains($source, 'function tableExists(')) {
    fwrite(STDERR, "[FAIL] Missing canonical preflight table inspector\n");
    exit(1);
}
$offset = strpos($source, 'function tableExists(');
$functions = substr($source, $offset);
if (str_contains($functions, 'SHOW TABLES LIKE') || !str_contains($functions, 'BINARY TABLE_NAME = BINARY ?')) {
    fwrite(STDERR, "[FAIL] Preflight table names are not checked exactly\n");
    exit(1);
}
eval($functions); // Read-only, explicitly selected local code; does not load config.

final class Uc063TableStmt extends PDOStatement
{
    public array $params = [];
    public mixed $value = false;
    public function __construct() {}
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->value; }
}
final class Uc063TableDb extends PDO
{
    public string $sql = '';
    public Uc063TableStmt $stmt;
    public function __construct() { $this->stmt = new Uc063TableStmt(); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql = $query;
        return $this->stmt;
    }
}
$pdo = new Uc063TableDb();
$passed = $failed = 0;
$check = static function (string $name, bool $okay) use (&$passed, &$failed): void {
    echo ($okay ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $okay ? ++$passed : ++$failed;
};
$pdo->stmt->value = 1;
$check('exact known table accepted', tableExists($pdo, 'redsys_signed_callback_evidence') === true);
$check('full unmodified name is bound', $pdo->stmt->params === ['redsys_signed_callback_evidence']);
$check('scoped to current database', str_contains($pdo->sql, 'TABLE_SCHEMA = DATABASE()'));
$check('exact binary table identity', str_contains($pdo->sql, 'BINARY TABLE_NAME = BINARY ?'));
$check('requires real table instead of a view', str_contains($pdo->sql, "TABLE_TYPE = 'BASE TABLE'"));
$check('does not use LIKE wildcard', !str_contains($pdo->sql, ' LIKE '));
$pdo->stmt->value = false;
$check('missing table rejected', tableExists($pdo, 'redsys_verified_intent_retirement') === false);
$check('second name bound literally', $pdo->stmt->params === ['redsys_verified_intent_retirement']);
$pdo->stmt->value = 1;
$check('quoted/percent adversarial name bound literally', tableExists($pdo, "redsys_%' OR 1=1 --") === true
    && $pdo->stmt->params === ["redsys_%' OR 1=1 --"]
    && !str_contains($pdo->sql, "OR 1=1"));
echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 && $passed === 9 ? 0 : 1);
