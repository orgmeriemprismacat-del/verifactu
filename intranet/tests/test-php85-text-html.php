<?php
declare(strict_types=1);
// Exercise the actual Text class bytes with a synthetic connection; no database or network.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$source = dirname(__DIR__) . '/app/Text.php';
$tmp = sys_get_temp_dir() . '/prisma-text-qa-' . bin2hex(random_bytes(12));
if (!mkdir($tmp, 0700)) throw new RuntimeException('Cannot create isolated fixture');
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
};
try {
    if (!copy($source, $tmp . '/Text.php')) throw new RuntimeException('Cannot copy Text');
    $check(hash_file('sha256', $source) === hash_file('sha256', $tmp . '/Text.php'), 'identical class bytes');
    $fixture = <<<'PHP'
<?php
final class ConnexioWeb {
    public static array $rows = [];
    public static string $failure = '';
    public static int $closed = 0;
    public function connectarBD(): void {}
    public function prepare(string $sql): FakeCursiveStatement|false {
        if ($sql !== 'SELECT PARAULA FROM cursives') throw new LogicException('Unexpected query');
        return self::$failure === 'prepare' ? false : new FakeCursiveStatement();
    }
    public function desconectarBD(): void {
        ++self::$closed;
        if (self::$failure === 'disconnect') throw new RuntimeException('Synthetic cleanup failure');
    }
}
final class FakeCursiveStatement {
    public int $num_rows;
    private mixed $target;
    private int $index = 0;
    public function __construct() { $this->num_rows = count(ConnexioWeb::$rows); }
    public function execute(): bool { return ConnexioWeb::$failure !== 'execute'; }
    public function store_result(): bool { return ConnexioWeb::$failure !== 'store'; }
    public function bind_result(&$target): bool {
        $this->target =& $target;
        return ConnexioWeb::$failure !== 'bind';
    }
    public function fetch(): ?bool {
        if (ConnexioWeb::$failure === 'fetch' && $this->index === 1) return false;
        if (ConnexioWeb::$failure === 'truncated' && $this->index === 1) return null;
        if ($this->index >= $this->num_rows) return null;
        $this->target = ConnexioWeb::$rows[$this->index++];
        return true;
    }
}
PHP;
    if (file_put_contents($tmp . '/ConnexioWeb.php', $fixture) === false) throw new RuntimeException('Cannot write fixture');
    require $tmp . '/Text.php';
    require $tmp . '/ConnexioWeb.php';
    foreach ([
        [[], 'Curs amb àudio'],
        [['Curs'], '<em>Curs</em> amb àudio'],
        [['Curs', 'àudio'], '<em>Curs</em> amb <em>àudio</em>'],
        [['absent'], 'Curs amb àudio'],
    ] as [$rows, $expected]) {
        ConnexioWeb::$rows = $rows;
        ConnexioWeb::$closed = 0;
        $text = new Text('Curs amb àudio');
        $check($text->getHTML() === $expected && $text->get() === $expected, 'valid dictionary');
        $check(ConnexioWeb::$closed === 1, 'connection closed');
    }
    foreach (['prepare', 'execute', 'store', 'bind', 'fetch', 'truncated', 'null', 'empty', 'disconnect'] as $failure) {
        ConnexioWeb::$rows = ['Curs', match ($failure) { 'null' => null, 'empty' => '', default => 'àudio' }];
        ConnexioWeb::$failure = $failure;
        ConnexioWeb::$closed = 0;
        $text = new Text('Curs amb àudio');
        try {
            $text->getHTML();
            throw new LogicException('Invalid result accepted');
        } catch (Exception $error) {
            $check($failure === 'disconnect'
                ? get_class($error) === RuntimeException::class && $error->getMessage() === 'Synthetic cleanup failure'
                : get_class($error) === Exception::class && $error->getCode() === 5001, 'controlled failure ' . $failure);
        }
        $check($text->get() === 'Curs amb àudio', 'no partial mutation');
        $check(ConnexioWeb::$closed === 1, 'connection closed after failure');
    }
} finally {
    foreach (['Text.php', 'ConnexioWeb.php'] as $name) {
        if (is_file($tmp . '/' . $name)) unlink($tmp . '/' . $name);
    }
    rmdir($tmp);
    restore_error_handler();
}
echo "PHP85 Text HTML: $passed PASS / 0 FAIL (synthetic DB / no network)\n";
