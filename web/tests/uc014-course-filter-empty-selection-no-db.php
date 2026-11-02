<?php
declare(strict_types=1);

/**
 * Execute the two real course filtering includes with fake, read-only results.
 * Empty selections and empty result sets must produce arrays, not count(null).
 * No database, user identities, HTTP, payment or writes are used.
 */
$root = dirname(__DIR__);
final class Uc014FilterFakeStatement
{
    public int $num_rows = 0;
    private array $rows = [];
    private array $outputs = [];
    private int $position = 0;
    private bool $closed = false;
    public function __construct(private string $sql) {}
    public function bind_param(string $types, mixed &...$values): bool {return true;}
    public function execute(): bool {
        if (str_contains($this->sql, 'SELECT VALOR FROM params')) {
            $this->rows = [['2000-01-01']];
        } elseif (str_contains($this->sql, 'SELECT MES, ANY FROM curs')) {
            $this->rows = [['01', '2026']];
        } elseif (str_contains($this->sql, 'SELECT CODI_CURS FROM informacio')) {
            $this->rows = ($GLOBALS['uc014FakeCourseResult'] ?? false) ? [['AUDOC']] : [];
        } elseif (str_contains($this->sql, 'SELECT i.ID_PACK FROM info_pack')) {
            $this->rows = [];
        } else {
            throw new RuntimeException('Unexpected SQL in filter fixture');
        }
        $this->num_rows = count($this->rows);
        $this->position = 0;
        return true;
    }
    public function store_result(): bool {return true;}
    public function bind_result(&...$values): bool {
        $this->outputs = [];
        foreach ($values as $i => &$value) $this->outputs[$i] =& $value;
        return true;
    }
    public function fetch(): bool {
        if ($this->position >= count($this->rows)) return false;
        $row = $this->rows[$this->position++];
        foreach ($row as $i => $v) $this->outputs[$i] = $v;
        return true;
    }
    public function close(): void {
        if ($this->closed) throw new Error('mysqli_stmt object is already closed');
        $this->closed = true;
    }
}

final class ConnexioBBDDSTMT
{
    private Uc014FilterFakeStatement $stmt;
    public function connectarBD(): void {}
    public function prepare(string $sql): Uc014FilterFakeStatement {
        $this->stmt = new Uc014FilterFakeStatement($sql);
        return $this->stmt;
    }
    public function closeStmt(): void {$this->stmt->close();}
    public function desconectarBD(): void {}
}

final class Curs
{
    public function __construct(string $code, mixed $device) {}
    public function obtenirEstat(): int {return 1;}
    public function inscripcionsObertes(mixed $year, mixed $month): bool {return true;}
    public function obtenirNivells(): array {return [];}
    public function obtenirTemes(): array {return [];}
    public function __esCursPerNomesEstiu(): bool {return false;}
    public function __esCursNou(): bool {return false;}
    public function etiquetaCursAmbDescompte(): string {return '';}
    public function esCDD(): bool {return false;}
    public function cursEsMixt(): bool {return false;}
    public function esCursSubvencionat(): bool {return false;}
}

final class Pack {}

/** @return array{0:array,1:array} */
function uc014FilterInclude(string $file, bool $hasCourse): array
{
    $GLOBALS['uc014FakeCourseResult'] = $hasCourse;
    $filtres = [['x|11|2026'], [], [], [], 'order|TITOL|ASC|0', []];
    $dispositiu = null;
    $packs = 0;
    $cdd = 0;
    $mixtos = 0;
    $subvencio = 0;
    $nousCursos = 0;
    $llistatCursos = null;
    $llistatCursosPacks = null;
    ob_start();
    try {
        include $file;
    } finally {
        ob_end_clean();
    }
    return [$llistatCursos, $llistatCursosPacks];
}

$checks = [];
$lastError = null;
$previous = set_error_handler(static function (int $level, string $msg): never {
    throw new ErrorException($msg, 0, $level);
});
try {
    foreach (['buscantCursosDisponibles.php', 'buscantCursosDisponiblesSenseEdicionsEstiu.php'] as $filename) {
        foreach ([false, true] as $hasCourse) {
            $name = $filename . '::' . ($hasCourse ? 'one-course' : 'no-results');
            try {
                [$courses, $packs] = uc014FilterInclude($root . '/app/inc/' . $filename, $hasCourse);
                $checks[$name] = is_array($courses) && is_array($packs)
                    && count($courses) === ($hasCourse ? 1 : 0)
                    && count($packs) === 0;
            } catch (Throwable $e) {
                $checks[$name] = false;
                $lastError = $name . ': ' . get_class($e) . ' (' . $e->getMessage() . ')';
            }
        }
    }
} finally {
    restore_error_handler();
}
$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
if ($lastError !== null) fwrite(STDERR, $lastError . PHP_EOL);
echo json_encode(['scope' => 'UC014_COURSE_FILTERS_NO_DB',
    'checks' => $checks, 'passed' => count($checks) - count($failed),
    'total' => count($checks), 'failed' => $failed,
    'usesRealMysql' => false], JSON_PRETTY_PRINT) . PHP_EOL;
exit($failed === [] ? 0 : 1);
