<?php
declare(strict_types=1);

// Exercise the exact endpoint and UC087 validator in isolated PHP workers.
// Layout, country catalogue, Text and mysqli statements are synthetic doubles;
// SQL semantics and real HTTP/MySQL remain the integration suite's job.
final class Uc2139Statement
{
    public int $num_rows;
    private array $out = [];
    public function __construct(private int $index)
    {
        $this->num_rows = empty(ConnexioBBDDSTMT::$case['hit']) ? 0 : 1;
    }
    private function step(string $name): bool
    {
        $stage = $name . $this->index;
        if ((ConnexioBBDDSTMT::$case['failure'] ?? '') === 'throw-' . $stage) {
            throw new RuntimeException('SYNTHETIC_DB_FAILURE');
        }
        return (ConnexioBBDDSTMT::$case['failure'] ?? '') !== $stage;
    }
    public function bind_param(string $types, mixed &...$values): bool
    {
        ConnexioBBDDSTMT::$binds[] = [$types, ...$values];
        return $this->step('bind');
    }
    public function execute(): bool { return $this->step('execute'); }
    public function store_result(): bool { return $this->step('store'); }
    public function bind_result(mixed &...$values): bool
    {
        $this->out = $values;
        return $this->step('bind-result');
    }
    public function fetch(): bool|null
    {
        if (!$this->step('fetch')) return false;
        $values = $this->index === 1 ? [2025, '09'] : ['Curs de prova'];
        foreach ($values as $i => $value) $this->out[$i] = $value;
        return true;
    }
}
final class ConnexioBBDDSTMT
{
    public static array $case = [], $queries = [], $binds = [];
    public static int $opened = 0, $closed = 0, $disconnected = 0;
    public function connectarBD(): void
    {
        if ((self::$case['failure'] ?? '') === 'connect') throw new RuntimeException('SYNTHETIC_DB_FAILURE');
        ++self::$opened;
    }
    public function prepare(string $sql): Uc2139Statement|false
    {
        self::$queries[] = $sql;
        $index = count(self::$queries);
        if ((self::$case['failure'] ?? '') === 'prepare' . $index) return false;
        return new Uc2139Statement($index);
    }
    public function closeStmt(): void { ++self::$closed; }
    public function desconectarBD(): void { ++self::$disconnected; }
}
final class Text
{
    public function __construct(private string $month) {}
    public function obtenirMesLlarg(): string
    {
        if ($this->month !== '09') throw new RuntimeException('Unexpected month fixture');
        return 'setembre';
    }
}

if (($argv[1] ?? '') === '--child') {
    $root = $argv[2];
    $case = json_decode($argv[3], true, 512, JSON_THROW_ON_ERROR);
    ConnexioBBDDSTMT::$case = $case;
    $_SERVER['REQUEST_METHOD'] = $case['method'] ?? 'GET';
    $_GET = $_SERVER['REQUEST_METHOD'] === 'GET' ? $case['input'] : [];
    $_POST = $_SERVER['REQUEST_METHOD'] === 'POST' ? $case['input'] : [];
    http_response_code(200);
    ob_start();
    require $root . '/web/public/ajax/buscarSiHaRealitzatElCurs.php';
    $body = ob_get_clean();
    echo json_encode([
        'status' => http_response_code(), 'body' => $body,
        'binds' => ConnexioBBDDSTMT::$binds, 'queries' => ConnexioBBDDSTMT::$queries,
        'opened' => ConnexioBBDDSTMT::$opened, 'closed' => ConnexioBBDDSTMT::$closed,
        'disconnected' => ConnexioBBDDSTMT::$disconnected,
    ], JSON_THROW_ON_ERROR);
    exit(0);
}

$repo = dirname(__DIR__, 2);
$root = sys_get_temp_dir() . '/uc2139-' . bin2hex(random_bytes(12));
if (!mkdir($root, 0700)) throw new RuntimeException('Could not create fixture directory');
$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path) && !is_link($path)) {
        foreach (array_diff(scandir($path), ['.', '..']) as $entry) $remove($path . '/' . $entry);
        rmdir($path);
    } else unlink($path);
};
$fail = 0;
try {
    foreach (['web/public/ajax', 'web/app/inc/uc087'] as $directory) mkdir($root . '/' . $directory, 0700, true);
    foreach (['web/public/ajax/buscarSiHaRealitzatElCurs.php', 'web/app/inc/Uc087StudentDocument.php'] as $path) {
        if (!copy($repo . '/' . $path, $root . '/' . $path)) throw new RuntimeException('Missing source: ' . $path);
    }
    file_put_contents($root . '/web/app/PrismaWebLayout.php', '<?php final class PrismaWebLayout { public static function path(string $path): string { return __DIR__ . "/" . $path; } }');
    foreach (['Text.php', 'ConnexioBBDD_PreparedStatment.php'] as $path) file_put_contents($root . '/web/app/' . $path, '<?php // Worker provides the double.');
    file_put_contents($root . '/web/app/inc/uc087/AeatRecipientCountryCatalog.php', '<?php namespace Prisma\Sif\Aeat; final class AeatRecipientCountryCatalog { public static function codes(): array { return ["ES", "FR", "DE", "QU"]; } }');
    $base = ['doc' => ' ab/123 ', 'curs' => 'C1', 'tipus_document' => 'PASSAPORT', 'pais_emissor_document' => 'fr'];
    $typed = ['ssssss', 'C1', 'AB/123', 'PASSAPORT', 'FR', 'PASSAPORT', 'FR'];
    $legacy = ['ssssss', 'C1', 'AB/123', null, null, null, null];
    $cases = [
        'typed_get_miss' => [['input' => $base], 200, '', $typed, 1, 1, 1],
        'typed_post_hit' => [['input' => $base, 'method' => 'POST', 'hit' => true], 200, 'Curs de prova|2025|setembre', $typed, 1, 2, 1],
        'legacy_no_type' => [['input' => ['doc' => ' ab/123 ', 'curs' => 'C1']], 200, '', $legacy, 1, 1, 1],
        'partial_type' => [['input' => array_diff_key($base, ['pais_emissor_document' => true])], 400, null, null, 0, 0, 0],
        'invalid_issuer' => [['input' => array_replace($base, ['pais_emissor_document' => 'QU'])], 400, null, null, 0, 0, 0],
        'invalid_checksum' => [['input' => array_replace($base, ['doc' => '00000000A', 'tipus_document' => 'DNI', 'pais_emissor_document' => 'ES'])], 400, null, null, 0, 0, 0],
        'dni_normalized' => [['input' => array_replace($base, ['doc' => '0000.0000-t', 'tipus_document' => 'DNI', 'pais_emissor_document' => 'ES'])], 200, '', ['ssssss', 'C1', '00000000T', 'DNI', 'ES', 'DNI', 'ES'], 1, 1, 1],
        'array_document' => [['input' => array_replace($base, ['doc' => ['AB/123']])], 400, null, null, 0, 0, 0],
        'empty_course' => [['input' => array_replace($base, ['curs' => ''])], 400, null, null, 0, 0, 0],
        'connect_error' => [['input' => $base, 'failure' => 'connect'], 503, null, null, 0, 0, 0],
        'prepare_error' => [['input' => $base, 'failure' => 'prepare1'], 503, null, null, 1, 0, 1],
        'bind_error' => [['input' => $base, 'failure' => 'bind1'], 503, null, $typed, 1, 1, 1],
        'execute_exception' => [['input' => $base, 'failure' => 'throw-execute1'], 503, null, $typed, 1, 1, 1],
        'store_error' => [['input' => $base, 'failure' => 'store1'], 503, null, $typed, 1, 1, 1],
        'history_fetch_error' => [['input' => $base, 'failure' => 'fetch1', 'hit' => true], 503, null, $typed, 1, 1, 1],
        'title_fetch_error' => [['input' => $base, 'failure' => 'fetch2', 'hit' => true], 503, null, $typed, 1, 2, 1],
    ];
    foreach ($cases as $name => [$case, $status, $body, $bind, $opened, $closed, $disconnected]) {
        $proc = proc_open([PHP_BINARY, __FILE__, '--child', $root, json_encode($case, JSON_THROW_ON_ERROR)], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
        if (!is_resource($proc)) throw new RuntimeException('Could not launch test worker');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($proc);
        $actual = json_decode($output, true);
        $ok = $exit === 0 && $stderr === '' && is_array($actual)
            && $actual['status'] === $status
            && ($body === null ? str_starts_with($actual['body'], 'Error:') : $actual['body'] === $body)
            && ($actual['binds'][0] ?? null) === $bind
            && $actual['opened'] === $opened && $actual['closed'] === $closed && $actual['disconnected'] === $disconnected;
        if ($ok && $bind !== null) {
            $sql = $actual['queries'][0];
            $ok = substr_count($sql, '?') === 6 && str_contains($sql, 'i.GENERAT=1')
                && str_contains($sql, 'uc087_other.PAIS_EMISSOR_DOCUMENT') && str_contains($sql, 'g.USAT = i.ID');
        }
        if ($ok && $body === 'Curs de prova|2025|setembre') $ok = ($actual['binds'][1] ?? null) === ['sds', 'C1', 2025, '09'];
        echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
        if (!$ok) { ++$fail; echo $output . $stderr . PHP_EOL; }
    }
    echo (count($cases) - $fail) . ' PASS / ' . $fail . ' FAIL (actual endpoint and validator; synthetic DB)' . PHP_EOL;
} finally {
    $remove($root);
}
exit($fail === 0 ? 0 : 1);
