<?php
declare(strict_types=1);

// Regression of Pack::__construct with strict statement doubles.
// No MySQL, credentials, HTTP or writes. The real constructor is extracted
// verbatim from web/app/Pack.php; a second close raises the original PHP Error.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$source = file_get_contents(dirname(__DIR__) . '/app/Pack.php');
if (!is_string($source)) {
    throw new RuntimeException('Pack.php unavailable');
}
$start = strpos($source, '   public function __construct($idPack, $dispositiu, $modeLlistat = false) {');
$end = strpos($source, '   /*********************** FUNCIONS CONSULTAR ATRIBUTS', $start === false ? 0 : $start);
if ($start === false || $end === false || $end <= $start) {
    throw new RuntimeException('Could not isolate actual Pack constructor');
}
$constructor = substr($source, $start, $end - $start);

// This is a self-contained CLI harness, not the real DB adapter.
class PrismaWebLayout {
    public static function path(string $logical): string {
        return __FILE__; // require_once is intentionally a no-op
    }
}
class Text {
    public function __construct(mixed $value) {}
}
class Numero {
    public function __construct(mixed $value) {}
}

final class StrictPackStmt {
    public int $closeCount = 0;
    private bool $closed = false;
    private int $position = 0;
    private array $boundResults = [];

    public function __construct(
        public readonly string $kind,
        private readonly array $rows
    ) {}

    public function bind_param(string $types, &...$params): bool {
        $this->ensureOpen();
        return true;
    }
    public function execute(): bool {
        $this->ensureOpen();
        return true;
    }
    public function store_result(): bool {
        $this->ensureOpen();
        return true;
    }
    public function num_rows(): int {
        $this->ensureOpen();
        return count($this->rows);
    }
    public function bind_result(&...$values): bool {
        $this->ensureOpen();
        $this->boundResults = [];
        foreach ($values as $i => &$value) {
            $this->boundResults[$i] =& $value;
        }
        return true;
    }
    public function fetch(): bool {
        $this->ensureOpen();
        if ($this->position >= count($this->rows)) {
            return false;
        }
        $row = $this->rows[$this->position++];
        foreach ($this->boundResults as $i => &$destination) {
            $destination = $row[$i] ?? null;
        }
        return true;
    }
    public function close(): bool {
        $this->ensureOpen();
        $this->closed = true;
        $this->closeCount++;
        return true;
    }
    private function ensureOpen(): void {
        if ($this->closed) {
            throw new Error('mysqli_stmt object is already closed');
        }
    }
}

class ConnexioBBDDSTMT {
    public static bool $detailExists = false;
    public static int $connections = 0;
    public static int $disconnections = 0;
    /** @var array<string, list<StrictPackStmt>> */
    public static array $statements = [];
    private ?StrictPackStmt $current = null;

    public static function reset(bool $detailExists): void {
        self::$detailExists = $detailExists;
        self::$connections = 0;
        self::$disconnections = 0;
        self::$statements = [];
    }
    public function connectarBD(): void {
        self::$connections++;
    }
    public function prepare(string $sql): StrictPackStmt {
        if (str_contains($sql, 'FROM info_pack WHERE ID_PACK=?')) {
            $kind = 'detail';
            $rows = self::$detailExists ? [[
                1, null, 'Pack sintètic', null, null, null, null, null, null,
                10, null, null, null, null, null, null, null, null, '2026-11-16'
            ]] : [];
        } elseif (str_contains($sql, 'FROM packs AS p')) {
            $kind = 'composition';
            $rows = []; // Pack with no eligible editions triggers the reported path
        } elseif (str_contains($sql, 'SELECT ID_TEMA FROM filtres')) {
            $kind = 'topics';
            $rows = [];
        } else {
            throw new RuntimeException('Unexpected SQL in constructor');
        }
        $this->current = new StrictPackStmt($kind, $rows);
        self::$statements[$kind][] = $this->current;
        return $this->current;
    }
    public function closeStmt(): void {
        if ($this->current === null) {
            throw new RuntimeException('No active statement');
        }
        $this->current->close();
    }
    public function desconectarBD(): void {
        self::$disconnections++;
    }
}

// Allow legacy dynamic properties only in this fixture, without changing the
// constructor's statements or control flow.
eval('#[\\AllowDynamicProperties] class PackConstructorUnderTest {'
    . $constructor
    . 'public function obtenirEstat(): int { return (int) $this->estat; }'
    . '}');

function checkPack(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
}
function closedCount(string $kind): int {
    return array_sum(array_map(
        static fn(StrictPackStmt $stmt): int => $stmt->closeCount,
        ConnexioBBDDSTMT::$statements[$kind] ?? []
    ));
}

// Case A: the pack exists, but no edition passes the catalogue filters.
// Previously this throws "mysqli_stmt object is already closed".
ConnexioBBDDSTMT::reset(true);
$pack = new PackConstructorUnderTest('10039', 'ordinador');
checkPack($pack->obtenirEstat() === 0, 'empty related pack becomes inactive');
checkPack(closedCount('detail') === 1, 'initial detail statement closed once');
checkPack(closedCount('composition') === 1, 'empty composition statement closed once');
checkPack(ConnexioBBDDSTMT::$connections === 2, 'two connections opened');
checkPack(ConnexioBBDDSTMT::$disconnections === 2, 'both connections released');

// Case B: the pack does not exist. The original outer zero-row path must
// still close exactly once; the fix must not disturb it.
ConnexioBBDDSTMT::reset(false);
$pack = new PackConstructorUnderTest('99999', 'ordinador');
checkPack($pack->obtenirEstat() === 0, 'missing pack remains inactive');
checkPack(closedCount('detail') === 1, 'missing detail statement closed once');
checkPack(!isset(ConnexioBBDDSTMT::$statements['composition']), 'no composition query');
checkPack(ConnexioBBDDSTMT::$connections === 1, 'one connection opened');
checkPack(ConnexioBBDDSTMT::$disconnections === 1, 'connection released');

echo "WEB Pack constructor double-close: 2 scenarios PASS (no DB/network)\n";
