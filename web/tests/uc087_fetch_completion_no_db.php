<?php
declare(strict_types=1);

/**
 * PREPARED ONLY; native PHP execution is expressly deferred.
 * Run later: php -n web/tests/uc087_fetch_completion_no_db.php
 * This fixture defines in-memory mysqli doubles and refuses an actual driver.
 * No connection, SQL execution, HTTP, SMTP, enrollment or DDL is possible.
 */
if (class_exists('mysqli', false) || class_exists('mysqli_stmt', false)) {
    throw new RuntimeException('Use php -n without the mysqli extension for this in-memory fixture');
} else {
    class mysqli_stmt
    {
        public int $errno = 0;
        public bool $closed = false;
        private array $bindings = [];
        private int $cursor = 0;
        public function __construct(private array $steps, int $errno = 0) { $this->errno = $errno; }
        public function execute(): bool { return true; }
        public function bind_param(string $types, mixed &...$values): bool { return true; }
        public function bind_result(mixed &...$values): bool { $this->bindings = $values; return true; }
        public function fetch(): ?bool
        {
            if ($this->cursor >= count($this->steps)) return null;
            $step = $this->steps[$this->cursor++];
            if ($step === false || $step === null) return $step;
            if (!is_array($step) || count($step) !== count($this->bindings)) {
                throw new LogicException('Malformed in-memory result row');
            }
            foreach (array_values($step) as $index => $value) $this->bindings[$index] = $value;
            return true;
        }
        public function close(): bool { $this->closed = true; return true; }
    }
    class mysqli
    {
        public function __construct(public mysqli_stmt $statement) {}
        public function prepare(string $query): mysqli_stmt
        {
            if (!str_starts_with($query, 'SELECT TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT FROM inscripcions')
                && !str_starts_with($query, 'SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA ')) {
                throw new LogicException('Unexpected query in the read-only fixture');
            }
            return $this->statement;
        }
    }
}

require_once dirname(__DIR__) . '/app/inc/Uc107MysqliEnrollmentMutexStore.php';
require_once dirname(__DIR__) . '/app/inc/Uc087EnrollmentSchemaGuard.php';
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
};
$declared = ['type'=>'PASSAPORT','country'=>'FR','number'=>'AA1234567'];
$identity = ['dni'=>'AA1234567','curs'=>'COURSE','any'=>2026,'mes'=>'10'];
$schemaRows = [
    ['DNI','varchar',30,'NO',''],
    ['TIPUS_DOCUMENT','varchar',24,'YES',''],
    ['PAIS_EMISSOR_DOCUMENT','char',2,'YES',''],
];
foreach ([
    [[], 0, false],
    [[['PASSAPORT','FR']], 0, true],
    [[[null,null]], 0, true],
    [[false], 0, 'UC087_COLLISION_LOOKUP_RESULT_FAILED'],
    [[['PASSAPORT','FR'], false], 0, 'UC087_COLLISION_LOOKUP_RESULT_FAILED'],
    [[['PASSAPORT','FR']], 1064, 'UC087_COLLISION_LOOKUP_RESULT_FAILED'],
    [[false], 1064, 'UC087_COLLISION_LOOKUP_RESULT_FAILED'],
    [[['PASSAPORT','DE']], 0, 'UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION'],
] as $index => [$steps,$errno,$expected]) {
    $statement = new mysqli_stmt($steps,$errno);
    $store = new Uc107MysqliEnrollmentMutexStore(new mysqli($statement),$declared);
    try { $actual = $store->hasMatchingEnrollment($identity); }
    catch (RuntimeException $failure) { $actual = $failure->getMessage(); }
    $check($actual === $expected, 'collision result ' . $index);
    $check($statement->closed, 'collision statement closed ' . $index);
}
foreach ([
    [$schemaRows, 0, null],
    [[...$schemaRows,false], 0, 'UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE'],
    [[false], 0, 'UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE'],
    [[ $schemaRows[0], false], 0, 'UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE'],
    [$schemaRows, 1064, 'UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE'],
    [array_slice($schemaRows,0,2), 0, 'UC087_WEB_SCHEMA_MIGRATION_REQUIRED'],
] as $index => [$steps,$errno,$expected]) {
    $statement = new mysqli_stmt($steps,$errno);
    $actual = null;
    try { Uc087EnrollmentSchemaGuard::assertReady(new mysqli($statement)); }
    catch (RuntimeException $failure) { $actual = $failure->getMessage(); }
    $check($actual === $expected, 'schema result ' . $index);
    $check($statement->closed, 'schema statement closed ' . $index);
}
echo 'UC087 complete fetch fixture: ' . $checks . " PASS; in-memory doubles only.\n";
