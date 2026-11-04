<?php
declare(strict_types=1);

// Execute the *actual* private InfoPack::__mostrarDates method against fake
// mysqli_stmt objects. No network, credentials, real MySQL, forms or payments.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

$source = file_get_contents(dirname(__DIR__) . '/app/InfoPack.php');
if (!is_string($source)) throw new RuntimeException('InfoPack source missing');
$start = strpos($source, '   private function __mostrarDates( $vista ) {');
$end = strpos($source, '   private function __mostrarPreu( $vista ) {', $start ?: 0);
if ($start === false || $end === false || $end <= $start) {
    throw new RuntimeException('Cannot isolate pack dates method');
}
$method = substr($source, $start, $end - $start);

// The method requires this path; returning the current file makes require_once
// a no-op and prevents the actual DB adapter from being loaded.
class PrismaWebLayout {
    public static function path(string $logical): string {
        if ($logical !== 'ConnexioBBDD_PreparedStatment.php') {
            throw new RuntimeException('Unexpected dependency: ' . $logical);
        }
        return __FILE__;
    }
}
class FakePackStmt {
    public int $rows = 0;
    private bool $closed = false;
    private string $kind;
    private array $bound = [];
    private array $results = [];
    private array $boundResults = [];

    public function __construct(string $sql) {
        $this->kind = str_contains($sql, 'festius_dates') ? 'holiday'
            : (str_contains($sql, 'AND VALOR=?') ? 'recognition' : 'text');
        ConnexioBBDDSTMT::$prepared[$this->kind]++;
    }
    public function bind_param(string $types, &...$values): void {
        $this->assertOpen();
        $this->bound = [];
        foreach ($values as &$value) $this->bound[] =& $value;
    }
    public function execute(): void {
        $this->assertOpen();
        ConnexioBBDDSTMT::$executed[$this->kind]++;
        $this->rows = 0;
        $this->results = [];
        if ($this->kind === 'recognition') {
            $code = (string) ($this->bound[1] ?? '');
            ConnexioBBDDSTMT::$queriedCodes[] = $code;
            if (in_array($code, ConnexioBBDDSTMT::$unrecognized, true)) {
                $this->rows = 1;
                $this->results = [$code];
            }
        } elseif ($this->kind === 'text') {
            $this->rows = 1;
            $this->results = ['Informació sobre reconeixement'];
        }
    }
    public function store_result(): void { $this->assertOpen(); }
    public function num_rows(): int { $this->assertOpen(); return $this->rows; }
    public function free_result(): void { $this->assertOpen(); $this->results = []; }
    public function bind_result(&...$values): void {
        $this->assertOpen();
        $this->boundResults = [];
        foreach ($values as &$value) $this->boundResults[] =& $value;
    }
    public function fetch(): bool {
        $this->assertOpen();
        if ($this->rows === 0) return false;
        foreach (($this->boundResults ?? []) as $i => &$value) {
            $value = $this->results[$i] ?? null;
        }
        return true;
    }
    public function close(): void {
        $this->assertOpen();
        $this->closed = true;
        ConnexioBBDDSTMT::$closedStatements[$this->kind]++;
    }
    private function assertOpen(): void {
        if ($this->closed) throw new Error('mysqli_stmt object is already closed');
    }
}
class ConnexioBBDDSTMT {
    public static array $prepared = [];
    public static array $executed = [];
    public static array $closedStatements = [];
    public static array $queriedCodes = [];
    public static array $unrecognized = [];
    public static int $connections = 0;
    public static int $disconnections = 0;

    public static function reset(array $unrecognized): void {
        self::$unrecognized = $unrecognized;
        self::$prepared = ['recognition' => 0, 'holiday' => 0, 'text' => 0];
        self::$executed = self::$prepared;
        self::$closedStatements = self::$prepared;
        self::$queriedCodes = [];
        self::$connections = 0;
        self::$disconnections = 0;
    }
    public function connectarBD(): void { self::$connections++; }
    public function prepare(string $sql): FakePackStmt { return new FakePackStmt($sql); }
    public function desconectarBD(): void { self::$disconnections++; }
}
class FakePackValue {
    public function __construct(private string $value) {}
    public function obtenirText(): string { return $this->value; }
    public function obtenirNumero(): int { return (int) $this->value; }
}
class FakePackCourse {
    public function __construct(private string $code) {}
    public function obtenirCodi(): FakePackValue { return new FakePackValue($this->code); }
    public function cursEsMixt(): bool { return false; }
}
class FakePackEdition {
    public function __construct(private string $code, private string $month) {}
    public function obtenirCursEscolar(): FakePackValue { return new FakePackValue('2026/2027'); }
    public function obtenirMes(): FakePackValue { return new FakePackValue($this->month); }
    public function obtenirAny(): FakePackValue { return new FakePackValue('2026'); }
    public function obtenirHores(): FakePackValue { return new FakePackValue('30'); }
    public function obtenirDataRes(): FakePackValue { return new FakePackValue('2026-10-01'); }
    public function obtenirCurs(): FakePackCourse { return new FakePackCourse($this->code); }
    public function obtenirDataInici(): FakePackValue { return new FakePackValue('2026-' . $this->month . '-03'); }
    public function obtenirDataFi(): FakePackValue { return new FakePackValue('2026-' . $this->month . '-30'); }
    public function mostrarEdicioInfo(): string { return '<li data-course="' . $this->code . '"></li>'; }
}

// Test harness embeds the verbatim method from production, with only its
// inputs and DB connection substituted. This is not a copy of its SQL loop.
eval('class PackDatesUnderTest {
    private array $editions;
    public function __construct(array $editions) { $this->editions = $editions; }
    public function render(): string { return $this->__mostrarDates("1"); }
    private function __obtenirEdicions(): array { return $this->editions; }
    private function __mostrarApartatVista($vista, $tab, $html, $open, $id, $label, $mobile): string { return $html; }
' . $method . '
}');

function check(bool $ok, string $description): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $description);
}
function testCase(array $editions, array $unrecognized, int $expectedNotices, bool $recognizedText): void {
    ConnexioBBDDSTMT::reset($unrecognized);
    $html = (new PackDatesUnderTest($editions))->render();
    $count = count($editions);
    check(ConnexioBBDDSTMT::$connections === 1, 'one connection per pack');
    check(ConnexioBBDDSTMT::$disconnections === 1, 'connection disconnected');
    check(ConnexioBBDDSTMT::$prepared['recognition'] === 1, 'prepared once');
    check(ConnexioBBDDSTMT::$executed['recognition'] === $count, 'one execution per edition');
    check(ConnexioBBDDSTMT::$closedStatements['recognition'] === 1, 'closed once after loop');
    check(ConnexioBBDDSTMT::$prepared['text'] === $expectedNotices, 'text queried once at most');
    check(ConnexioBBDDSTMT::$closedStatements['text'] === $expectedNotices, 'text stmt closed');
    check(substr_count($html, 'id="modalTextNoReconegut"') === $expectedNotices,
        'no duplicate legacy modal');
    check(str_contains($html, 'Cursos reconeguts com a activitats') === $recognizedText,
        'recognition notice matches editions');
    check(count(ConnexioBBDDSTMT::$queriedCodes) === $count,
        'all course codes checked');
}

$ia = new FakePackEdition('IA', '01');
$mc = new FakePackEdition('MC', '02');
testCase([$ia, $mc], [], 0, true);
testCase([$ia, $mc], ['IA'], 1, true);
testCase([$ia, $mc], ['IA', 'MC'], 1, false);
testCase([new FakePackEdition('IA', '03'), $mc], [], 0, true);
check(ConnexioBBDDSTMT::$prepared['holiday'] === 1, 'March holiday statement prepared');
check(ConnexioBBDDSTMT::$closedStatements['holiday'] === 1, 'March holiday statement closed');

echo "Pack dates mysqli_stmt lifecycle: 4 scenarios PASS (no DB/network)" . PHP_EOL;
