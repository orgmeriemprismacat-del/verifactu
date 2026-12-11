<?php
declare(strict_types=1);
// No database/network; exercise canonical legacy wrappers without constructors.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
foreach (['ConnexioMoodle', 'ConnexioMoodleAntic', 'LegacyConnexioWeb'] as $name) {
    require_once $root . '/app/' . $name . '.php';
}
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
final class Php85CloseProbe {
    public int $calls = 0;
    public function __construct(private bool $fail = false) {}
    public function close(): void {
        ++$this->calls;
        if ($this->fail) throw new RuntimeException('fixture close failed');
    }
}
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
};
try {
    foreach ([ConnexioMoodle::class, ConnexioMoodleAntic::class, LegacyConnexioWeb::class] as $class) {
        $w = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $w->closeStmt(); $check($w->sentencia === null, 'never prepared');
        $w->desconectarBD(); $check($w->connexio === null, 'never connected');
        $w->sentencia = false; $w->closeStmt(); $check($w->sentencia === null, 'prepare false');
        $w->connexio = false; $w->desconectarBD(); $check($w->connexio === null, 'connection false');
        $s = new Php85CloseProbe(); $w->sentencia = $s;
        $w->closeStmt(); $w->closeStmt();
        $check($s->calls === 1 && $w->sentencia === null, 'statement closed once');
        $c = new Php85CloseProbe(); $s = new Php85CloseProbe();
        $w->connexio = $c; $w->sentencia = $s;
        $w->desconectarBD(); $w->desconectarBD(); $w->closeStmt();
        $check($c->calls === 1 && $w->connexio === null && $w->sentencia === null
            && $s->calls === 0, 'disconnect preserves connection close ownership');
        $c = new Php85CloseProbe(); $w->connexio = $c;
        $w->desconectarBD(); $check($c->calls === 1, 'fresh connection can close');
        $s = new Php85CloseProbe(true); $w->sentencia = $s;
        try { $w->closeStmt(); throw new LogicException('not propagated'); }
        catch (RuntimeException $error) {
            $check($error->getMessage() === 'fixture close failed' && $w->sentencia === null,
                'statement error propagated');
        }
        $w->closeStmt(); $check($s->calls === 1, 'no repeat of failing statement close');
        $c = new Php85CloseProbe(true); $w->connexio = $c;
        try { $w->desconectarBD(); throw new LogicException('not propagated'); }
        catch (RuntimeException $error) {
            $check($error->getMessage() === 'fixture close failed' && $w->connexio === null,
                'connection error propagated');
        }
        $w->desconectarBD(); $check($c->calls === 1, 'no repeat of failing connection close');
    }
} finally { restore_error_handler(); }
echo "PHP85 legacy DB close boundaries: $passed PASS / 0 FAIL (no DB / no network)\n";
