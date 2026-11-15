<?php
declare(strict_types=1);

/**
 * Exercise the actual course metadata include against a strict no-DB mysqli fake.
 * Detects closing the same statement twice (PHP 8.4 throws a fatal Error).
 * No HTTP, MySQL connection, writes to user data, payment, or SMTP.
 */
$root = dirname(__DIR__);
$sourceNames = ['buscarMetaTagsStmtCursos.php', 'buscarMetaTagsStmt.php'];
foreach ($sourceNames as $sourceName) {
    if (!is_file($root . '/app/inc/' . $sourceName)) {
        fwrite(STDERR, "Missing actual metadata source: " . $sourceName . "\n");
        exit(1);
    }
}
$base = sys_get_temp_dir() . '/prisma-course-metadata-' . bin2hex(random_bytes(8));
$app = $base . '/app';
$inc = $app . '/inc';
mkdir($inc, 0700, true);
foreach ($sourceNames as $sourceName) {
    copy($root . '/app/inc/' . $sourceName, $inc . '/' . $sourceName);
}
file_put_contents($app . '/PrismaWebLayout.php', <<<'LAYOUT'
<?php
final class PrismaWebLayout {
    public static function path(string $logical): string {
        return __DIR__ . '/' . $logical;
    }
}
LAYOUT
);
file_put_contents($inc . '/PrismaPayUrls.php', <<<'URLS'
<?php
final class PrismaPayUrls {
    public static function webBase(): string {return 'https://web-dev.prisma.cat';}
}
URLS
);
file_put_contents($app . '/ConnexioBBDD_PreparedStatment.php', <<<'ADAPTER'
<?php
if (!class_exists('ConnexioBBDDSTMT', false)) {
    final class FakeMetaStatement {
        private array $rows = [];
        private bool $closed = false;
        public function __construct(string $sql) {
            if (str_contains($sql, 'SELECT ID FROM amigable WHERE URL=')) {
                $this->rows = [[1]];
            } elseif (str_contains($sql, 'FROM head WHERE')) {
                $this->rows = !empty($GLOBALS['fakeHeadPresent']) ? [[2, 3, 4, 5]] : [];
            } elseif (str_contains($sql, 'FROM meta WHERE')) {
                $this->rows = [['Test title', 'Test author', 'Test description']];
            } elseif (str_contains($sql, 'FROM og WHERE')) {
                $this->rows = [['OG Title', 'PrisMa', 'OG description', 'ca_ES', 'website', 1, 1, '']];
            } elseif (str_contains($sql, 'FROM twitter WHERE')) {
                $this->rows = [['Twitter title', '@prisma', 'Twitter description', 'summary', 1, '']];
            } elseif (str_contains($sql, 'FROM canonica WHERE')) {
                $this->rows = !empty($GLOBALS['fakeCanonicalPresent']) ? [['/cursos']] : [];
            } elseif (str_contains($sql, 'SELECT URL FROM amigable WHERE')) {
                $this->rows = [['/cursos']];
            } elseif (str_contains($sql, 'SELECT ALT, URL FROM imatges')) {
                $this->rows = [['Image description', '/img/test.jpg']];
            } elseif (str_contains($sql, 'SELECT URL FROM imatges')) {
                $this->rows = [['/img/test.jpg']];
            } else {
                throw new RuntimeException('Unexpected fake SELECT in course metadata');
            }
        }
        public function bind_param(string $types, mixed ...$values): bool {return true;}
        public function execute(): bool {return true;}
        public function store_result(): bool {return true;}
        public function num_rows(): int {return count($this->rows);}
        public function bind_result(&...$columns): bool {
            foreach ($columns as $index => &$column) {
                $column = $this->rows[0][$index] ?? null;
            }
            return true;
        }
        public function fetch(): bool {return count($this->rows) > 0;}
        public function close(): void {
            if ($this->closed) throw new Error('mysqli_stmt object is already closed');
            $this->closed = true;
        }
    }
    final class ConnexioBBDDSTMT {
        public FakeMetaStatement $sentencia;
        public function __construct() {}
        public function connectarBD(): void {}
        public function prepare(string $sql): FakeMetaStatement {
            $this->sentencia = new FakeMetaStatement($sql);
            return $this->sentencia;
        }
        public function closeStmt(): void {$this->sentencia->close();}
        public function desconectarBD(): void {}
    }
}
ADAPTER
);
function evaluateMetaPage(string $include, bool $headPresent, bool $canonicalPresent): array {
    $GLOBALS['fakeHeadPresent'] = $headPresent;
    $GLOBALS['fakeCanonicalPresent'] = $canonicalPresent;
    $_SERVER['REQUEST_URI'] = '/cursos';
    ob_start();
    try {
        include $include;
        $html = ob_get_clean();
        return ['ok' => true, 'html' => $html];
    } catch (Throwable $e) {
        ob_end_clean();
        return ['ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage()];
    }
}
$clean = static function (string $path) use (&$clean): void {
    if (!file_exists($path)) return;
    if (!is_dir($path)) { unlink($path); return; }
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $child) {
        $clean($child->getPathname());
    }
    rmdir($path);
};
try {
    $cases = [
        ['canonical-present', true, true, true],
        ['canonical-absent', true, false, false],
        ['head-absent', false, false, false],
    ];
    $results = [];
    foreach ($sourceNames as $sourceName) {
        foreach ($cases as [$name, $head, $canonical, $expectCanonical]) {
            $result = evaluateMetaPage($inc . '/' . $sourceName, $head, $canonical);
            $foundCanonical = str_contains((string) ($result['html'] ?? ''), "rel='canonical'");
            $titlePresent = str_contains((string) ($result['html'] ?? ''), '<title>Test title</title>');
            $ok = $result['ok'] && $foundCanonical === $expectCanonical
                && $titlePresent === $head;
            $key = $sourceName . '::' . $name;
            $results[$key] = $ok;
            if (!$ok) fwrite(STDERR, $key . ': ' . ($result['error'] ?? 'unexpected metadata') . "\n");
        }
    }
    $passed = count(array_filter($results));
    echo json_encode(['scope' => 'UC014_COURSE_META_NO_DB', 'passed' => $passed,
        'total' => count($results), 'failed' => array_keys(array_filter($results, static fn($ok) => !$ok))],
        JSON_PRETTY_PRINT) . PHP_EOL;
    $exitCode = $passed === count($results) ? 0 : 1;
} finally {
    $clean($base);
}
exit($exitCode);
