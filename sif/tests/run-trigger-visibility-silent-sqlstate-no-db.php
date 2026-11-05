<?php

declare(strict_types=1);

// Synthetic prepared reads against the actual DirectTriggerMetadataVisibility.
// Never opens a DB, changes grants or creates any fiscal record.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\DirectTriggerMetadataVisibility;

final class TriggerVisibilitySqlstateStatement extends \PDOStatement
{
    private bool $fetched = false;
    public function __construct(
        private mixed $value,
        private ?string $state = '00000',
        private bool $executeOkay = true,
        private bool $throwState = false
    ) {}
    public function execute(?array $params = null): bool { return $this->executeOkay; }
    public function fetchColumn(int $column = 0): mixed
    { $this->fetched = true; return $this->value; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    { $this->fetched = true; return $this->value; }
    public function errorCode(): ?string
    {
        if (!$this->fetched) throw new \LogicException('SQLSTATE checked before fetch');
        if ($this->throwState) throw new \RuntimeException('Synthetic SQLSTATE failure');
        return $this->state;
    }
}

final class TriggerVisibilitySqlstatePdo extends \PDO
{
    public int $writes = 0;
    public function __construct(private string $fault) {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): \PDOStatement|false
    {
        if ($this->fault === 'query_false') return false;
        if (!in_array($query, ['SELECT CURRENT_USER()', 'SELECT @@partial_revokes'], true)) {
            throw new \LogicException('Unexpected scalar SQL');
        }
        $stage = $query === 'SELECT CURRENT_USER()' ? 'user' : 'revokes';
        return new TriggerVisibilitySqlstateStatement(
            $stage === 'user' ? 'guard@localhost' : 0,
            $this->fault === $stage.'_sqlstate' ? 'HY000' :
                ($this->fault === $stage.'_no_data' ? '02000' : '00000'),
            true,
            $this->fault === $stage.'_throws_state'
        );
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if ($this->fault === 'prepare_false') return false;
        if (!str_contains($query, 'information_schema.USER_PRIVILEGES')) {
            throw new \LogicException('Unexpected grants SQL');
        }
        return new TriggerVisibilitySqlstateStatement(
            [['GRANT_SCOPE' => 'GLOBAL', 'TABLE_NAME' => null]],
            $this->fault === 'grants_sqlstate' ? 'HY000' :
                ($this->fault === 'grants_no_data' ? '02000' : '00000'),
            $this->fault !== 'execute_false',
            $this->fault === 'grants_throws_state'
        );
    }
    public function exec(string $statement): int|false
    { ++$this->writes; throw new \LogicException('Guard attempted a SQL write'); }
}

$cases = [
    'clean' => true,
    'user_sqlstate' => false,
    'revokes_sqlstate' => false,
    'grants_sqlstate' => false,
    'user_no_data' => false,
    'revokes_no_data' => false,
    'grants_no_data' => false,
    'user_throws_state' => false,
    'revokes_throws_state' => false,
    'grants_throws_state' => false,
    'query_false' => false,
    'prepare_false' => false,
    'execute_false' => false,
];
$passed = 0; $failed = [];
foreach ($cases as $name => $expectedAccept) {
    $db = new TriggerVisibilitySqlstatePdo($name);
    $accepted = false;
    try {
        (new DirectTriggerMetadataVisibility())->assertForTables($db, ['factura','fact_rels'], true);
        $accepted = true;
    } catch (\RuntimeException $error) {
        // Status/metadata failures must fail closed; never interpret as no grants.
    }
    $valid = $accepted === $expectedAccept && $db->writes === 0;
    echo ($valid ? '[PASS] ' : '[FAIL] ') . $name . "\n";
    if ($valid) ++$passed; else $failed[] = $name;
}
echo json_encode(['suite' => 'trigger-visibility-silent-sqlstate-no-db',
    'passed'=>$passed, 'failed'=>count($failed), 'failures'=>$failed,
    'mysql_executed'=>false,'writes_to_database'=>false], JSON_THROW_ON_ERROR), "\n";
exit($failed === [] && $passed === count($cases) ? 0 : 1);
