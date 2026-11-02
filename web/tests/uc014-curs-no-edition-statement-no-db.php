<?php
declare(strict_types=1);

/**
 * Execute actual Curs::__construct() with an isolated fake statement engine.
 * No live DB, FTP, payments, SMTP, or HTTP. In particular, a course with
 * metadata but without an available edition must not close a statement twice.
 */
$root = dirname(__DIR__);
$source = $root . '/app/Curs.php';
$base = sys_get_temp_dir() . '/uc014-curs-inactive-' . bin2hex(random_bytes(8));
$app = $base . '/app';
$inc = $app . '/inc';
mkdir($inc, 0700, true);
copy($source, $app . '/Curs.php');

file_put_contents($app . '/PrismaWebLayout.php', <<<'PHP'
<?php
final class PrismaWebLayout {
    public static function path(string $path): string {return __DIR__ . '/' . $path;}
}
PHP
);
file_put_contents($inc . '/PrismaPayUrls.php', "<?php\nfinal class PrismaPayUrls {}\n");
foreach (['Text', 'Url', 'Video', 'Imatge'] as $name) {
    file_put_contents($app . '/' . $name . '.php',
        '<?php class ' . $name . ' {public function __construct(mixed $v) {}}');
}
file_put_contents($app . '/ConnexioBBDD_PreparedStatment.php', <<<'PHP'
<?php
final class Uc014CourseFakeStatement {
    public int $num_rows = 0;
    private array $rows;
    private array $bound = [];
    private int $position = 0;
    private bool $closed = false;
    public function __construct(string $sql) {
        $hasInfo = $GLOBALS['uc014FakeHasInfo'] ?? false;
        if (str_contains($sql, 'FROM informacio WHERE CODI_CURS=')) {
            $this->rows = $hasInfo
                ? [['Test course', null, null, null, null, null, null, 'N', 0]] : [];
        } elseif (str_contains($sql, 'SELECT HORES FROM curs WHERE CURS LIKE')) {
            $this->rows = [[30]];
        } elseif (str_contains($sql, 'FROM params WHERE')) {
            $this->rows = [];
        } elseif (str_contains($sql, 'SELECT HORES, CURS_ESCOLAR, GTAF, ID_PREU, CDD FROM curs')) {
            $this->rows = [];
        } else {
            throw new RuntimeException('Unexpected SQL in inactive course fixture');
        }
        $this->num_rows = count($this->rows);
    }
    public function bind_param(string $types, mixed &...$params): bool {return true;}
    public function execute(): bool {return true;}
    public function store_result(): bool {return true;}
    public function bind_result(&...$outputs): bool {
        $this->bound = [];
        foreach ($outputs as $i => &$output) $this->bound[$i] =& $output;
        return true;
    }
    public function fetch(): bool {
        if ($this->position >= count($this->rows)) return false;
        $row = $this->rows[$this->position++];
        foreach ($row as $i => $value) $this->bound[$i] = $value;
        return true;
    }
    public function close(): void {
        if ($this->closed) throw new Error('mysqli_stmt object is already closed');
        $this->closed = true;
    }
}
final class ConnexioBBDDSTMT {
    private Uc014CourseFakeStatement $stmt;
    public function connectarBD(): void {}
    public function prepare(string $sql): Uc014CourseFakeStatement {
        $this->stmt = new Uc014CourseFakeStatement($sql);
        return $this->stmt;
    }
    public function closeStmt(): void {$this->stmt->close();}
    public function desconectarBD(): void {}
}
PHP
);
$cleanup = static function (string $path) use (&$cleanup): void {
    if (!file_exists($path)) return;
    if (is_file($path)) {unlink($path); return;}
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $item)
        $cleanup($item->getPathname());
    rmdir($path);
};
$results = [];
try {
    error_reporting(E_ALL & ~E_DEPRECATED);
    require $app . '/Curs.php';
    foreach ([['no-edition', true], ['no-metadata', false]] as [$name, $hasInfo]) {
        $GLOBALS['uc014FakeHasInfo'] = $hasInfo;
        try {
            $course = new Curs('AUDOC', null);
            $results[$name] = $course->obtenirEstat() === 0;
        } catch (Throwable $e) {
            $results[$name] = false;
            fwrite(STDERR, $name . ': ' . get_class($e) . ': ' . $e->getMessage() . PHP_EOL);
        }
    }
} finally {
    $cleanup($base);
}
$failed = array_keys(array_filter($results, static fn(bool $v): bool => !$v));
echo json_encode(['scope' => 'UC014_REAL_CURS_CONSTRUCTOR_NO_DB',
    'checks' => $results, 'passed' => count($results) - count($failed),
    'total' => count($results), 'failed' => $failed,
    'usesRealMysql' => false], JSON_PRETTY_PRINT) . PHP_EOL;
exit($failed === [] ? 0 : 1);
