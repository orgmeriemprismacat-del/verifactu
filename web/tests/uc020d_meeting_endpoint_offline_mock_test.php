<?php
declare(strict_types=1);

/**
 * UC-020d/117: execute the exact preview endpoint in an isolated CLI fixture.
 * No real WEB includes, DB connection, network, HTTP server, mail, DDL or flags.
 * Temporary copies are verified byte-for-byte and removed in finally.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    fwrite(STDERR, "NO EXECUTAT: CLI and proc_open required.\n");
    exit(2);
}
$root = dirname(__DIR__);
$endpoint = $root . '/ajax/obtenirCodisPromo.php';
$helper = $root . '/inc/MeetingPromotionPreview.php';
if (!is_file($endpoint) || !is_file($helper)) {
    fwrite(STDERR, "NO EXECUTAT: source files unavailable.\n");
    exit(2);
}
$fixture = sys_get_temp_dir() . '/uc020d-preview-' . bin2hex(random_bytes(8));
$remove = static function (string $directory) use (&$remove): void {
    if (!is_dir($directory)) return;
    foreach (new DirectoryIterator($directory) as $item) {
        if ($item->isDot()) continue;
        $path = $item->getPathname();
        if ($item->isDir()) $remove($path);
        else unlink($path);
    }
    rmdir($directory);
};
$assertions = 0;
$check = static function (bool $ok, string $message) use (&$assertions): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $message);
    ++$assertions;
};
try {
    foreach (['web', 'web/ajax', 'web/inc'] as $dir) {
        if (!mkdir($fixture . '/' . $dir, 0700, true) && !is_dir($fixture . '/' . $dir)) {
            throw new RuntimeException('Fixture directory unavailable');
        }
    }
    foreach ([$endpoint => $fixture . '/web/ajax/obtenirCodisPromo.php',
              $helper => $fixture . '/web/inc/MeetingPromotionPreview.php'] as $src => $dst) {
        if (!copy($src, $dst) || hash_file('sha256', $src) !== hash_file('sha256', $dst)) {
            throw new RuntimeException('Fixture source mismatch');
        }
    }
    file_put_contents($fixture . '/web/inc/buscarPaginaStmt.php', "<?php\n");
    file_put_contents($fixture . '/web/inc/missatgesError.php', "<?php\n");

    $fakeDb = <<<'SOURCE'
<?php
// No mysqli or PDO: all reads are synthetic in this isolated copied tree.
final class ConnexioBBDDSTMT
{
    public function connectarBD(): void { $GLOBALS['db_connects']++; }
    public function desconectarBD(): void
    {
        ++$GLOBALS['db_disconnects'];
        if ($GLOBALS['scenario'] === 'disconnect_fail') {
            throw new RuntimeException('SIMULATED_DISCONNECT_FAILURE');
        }
    }
    public function prepare(string $sql): FakeMeetingStatement|false
    {
        if ($GLOBALS['scenario'] === 'prepare_fail') return false;
        if (!str_contains($sql, 'WHERE DATA_INICI <= ?')
            || str_contains($sql, 'CURRENT_TIMESTAMP')
            || !str_contains($sql, "SUBSTRING_INDEX(CURS_DESCOMPTE, '|', 1) = ?")) {
            throw new RuntimeException('Unexpected SQL in isolated fixture');
        }
        return new FakeMeetingStatement();
    }
}
final class FakeMeetingStatement
{
    private mixed $code = null;
    private mixed $scope = null;
    private mixed $starts = null;
    private int $index = 0;
    public function bind_param(string $types, mixed &$now, mixed &$course): bool
    {
        $GLOBALS['bound'] = [$types, $now, $course];
        return $GLOBALS['scenario'] !== 'bind_fail';
    }
    public function execute(): bool { return $GLOBALS['scenario'] !== 'execute_fail'; }
    public function bind_result(mixed &$code, mixed &$scope, mixed &$starts): bool
    {
        $this->code =& $code;
        $this->scope =& $scope;
        $this->starts =& $starts;
        return $GLOBALS['scenario'] !== 'result_fail';
    }
    public function fetch(): ?bool
    {
        if ($GLOBALS['scenario'] === 'fetch_fail' && $this->index === 1) return false;
        $rows = $GLOBALS['mock_rows'];
        if ($this->index >= count($rows)) return null;
        [$this->code, $this->scope, $this->starts] = $rows[$this->index++];
        return true;
    }
    public function close(): bool
    {
        ++$GLOBALS['db_stmt_closes'];
        if ($GLOBALS['scenario'] === 'close_fail') {
            throw new RuntimeException('SIMULATED_STATEMENT_CLOSE_FAILURE');
        }
        return true;
    }
}
SOURCE;
    file_put_contents($fixture . '/web/ConnexioBBDD_PreparedStatment.php', $fakeDb);

    $runner = <<<'SOURCE'
<?php
declare(strict_types=1);
$scenario = $argv[1] ?? 'valid';
$GLOBALS['scenario'] = $scenario;
$GLOBALS['db_connects'] = 0;
$GLOBALS['db_disconnects'] = 0;
$GLOBALS['db_stmt_closes'] = 0;
$GLOBALS['bound'] = null;
$now = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
$old = $now->modify('-1 day')->format('Y-m-d H:i:s');
$future = $now->modify('+1 day')->format('Y-m-d H:i:s');
$expired = $now->modify('-10 days')->format('Y-m-d H:i:s');
$valid = ['GOOD|7', 'CURS|15|10', $old];
$pending = ['LATER|7', 'CURS|15|10', $future];
$past = ['PAST|1', 'CURS|15|10', $expired];
$malformed = ['BAD,SEP|7', 'CURS|15|10', $old];
$GLOBALS['mock_rows'] = match ($scenario) {
    'empty', 'invalid_input' => [],
    'mixed' => [$valid, $pending, $past, $malformed],
    'future' => [$pending],
    'expired' => [$past],
    default => [$valid],
};
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET['codi'] = $scenario === 'invalid_input' ? 'CURS%' : 'CURS';
chdir(__DIR__ . '/web/ajax');
ob_start();
include __DIR__ . '/web/ajax/obtenirCodisPromo.php';
$output = ob_get_clean();
$status = http_response_code();
echo json_encode([
    'scenario' => $scenario,
    'output' => $output,
    'status' => $status === false ? 200 : $status,
    'bound' => $GLOBALS['bound'],
    'connects' => $GLOBALS['db_connects'],
    'disconnects' => $GLOBALS['db_disconnects'],
    'stmt_closes' => $GLOBALS['db_stmt_closes'],
    'db_included' => class_exists('ConnexioBBDDSTMT', false),
], JSON_THROW_ON_ERROR);
SOURCE;
    file_put_contents($fixture . '/run.php', $runner);

    $cases = [
        'valid' => [200, 'GOOD|15|10'],
        'mixed' => [200, 'GOOD|15|10'],
        'future' => [200, ''],
        'expired' => [200, ''],
        'empty' => [200, ''],
        'invalid_input' => [400, ''],
        'prepare_fail' => [500, ''],
        'bind_fail' => [500, ''],
        'execute_fail' => [500, ''],
        'result_fail' => [500, ''],
        'fetch_fail' => [500, ''],
        'close_fail' => [500, ''],
        'disconnect_fail' => [500, ''],
    ];
    foreach ($cases as $scenario => [$expectedStatus, $expectedOutput]) {
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, '-n', $fixture . '/run.php', $scenario],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes, $fixture, ['SIF_ENV' => 'test']
        );
        if (!is_resource($process)) throw new RuntimeException('Could not run isolated fixture');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== 0) throw new RuntimeException('CLI fixture failed: ' . $scenario . ' ' . substr((string) $stderr, 0, 250));
        $result = json_decode((string) $stdout, true, 512, JSON_THROW_ON_ERROR);
        $check($result['status'] === $expectedStatus, $scenario . ' status');
        $check($result['output'] === $expectedOutput, $scenario . ' output');
        $hasDb = $scenario !== 'invalid_input';
        $hasStmt = $hasDb && $scenario !== 'prepare_fail';
        // Errors still release the real statement/connection wrapper,
        // even after a partial fetch. Invalid input has no includes.
        $check($result['db_included'] === $hasDb, $scenario . ' lazy DB include');
        $check($result['disconnects'] === (int) $hasDb, $scenario . ' DB cleanup');
        $check($result['stmt_closes'] === (int) $hasStmt, $scenario . ' statement cleanup');
        if ($scenario === 'invalid_input') {
            $check($result['connects'] === 0, 'invalid course rejects before connection');
        } else {
            $check($result['connects'] === 1, $scenario . ' one mock connection');
            if ($scenario === 'prepare_fail') {
                $check($result['bound'] === null, 'prepare failure never binds data');
            } else {
                $check(($result['bound'][0] ?? null) === 'ss'
                    && ($result['bound'][2] ?? null) === 'CURS', $scenario . ' bound course');
                $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',
                    (string) ($result['bound'][1] ?? ''), new DateTimeZone('Europe/Madrid'));
                $check($date !== false
                    && abs(time() - $date->getTimestamp()) <= 15, $scenario . ' fresh Madrid bound');
            }
        }
    }
    echo "UC020dMeetingEndpointMock: {$assertions} PASS; HTTP/MySQL NOT EXECUTED\n";
} finally {
    $remove($fixture);
}
