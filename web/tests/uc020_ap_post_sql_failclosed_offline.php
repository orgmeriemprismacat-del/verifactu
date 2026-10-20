<?php
declare(strict_types=1);

/**
 * UC-020a: execute the exact AP price fallback segment of enviarInscripcio.php
 * with a fake WEB mysqli wrapper. No database, SMTP, IDPAG or enrollment.
 */
$source = file_get_contents(__DIR__ . '/../ajax/enviarInscripcio.php');
if (!is_string($source)) {
    throw new RuntimeException('Canonical enrollment POST source is missing');
}
$start = strpos($source, '$cnsApHistoric = "SELECT ID FROM inscripcions');
$ending = "echo 'Error: no es pot verificar ara el descompte Alumne PrisMa. Torna-ho a provar.';";
$finish = $start === false ? false : strpos($source, $ending, $start);
$end = $finish === false ? false : strpos($source, "\n\t\t\t}", $finish);
if ($start === false || $finish === false || $end === false) {
    throw new RuntimeException('UC-020 AP POST contract boundaries have changed');
}
$fragment = substr($source, $start, $end + strlen("\n\t\t\t}") - $start);
if (!str_contains($fragment, 'COURSE_AP_POST_SQL_UNAVAILABLE')
    || !str_contains($fragment, 'mysqli') && !str_contains($fragment, 'Throwable')) {
    throw new RuntimeException('The AP exception boundary is incomplete');
}

final class Uc020PostStmt
{
    public int $num_rows;
    private array $refs = [];

    public function __construct(public string $stage, private array $fixture)
    {
        $this->num_rows = (int) ($fixture['rowCounts'][$stage] ?? $fixture['rows'] ?? 1);
    }

    private function fails(string $action): bool
    {
        if (($this->fixture['failure'] ?? '') === $this->stage . ':' . $action . '_throw') {
            throw new RuntimeException('PRIVATE_SQL_' . $action);
        }
        return ($this->fixture['failure'] ?? '') === $this->stage . ':' . $action . '_false';
    }

    public function bind_param(string $types, mixed &...$parameters): bool
    {
        return !$this->fails('bind');
    }
    public function execute(): bool
    {
        return !$this->fails('execute');
    }
    public function store_result(): bool
    {
        return !$this->fails('store');
    }
    public function bind_result(mixed &...$values): bool
    {
        foreach ($values as &$value) {
            $this->refs[] = &$value;
        }
        return !$this->fails('result');
    }
    public function fetch(): bool
    {
        if ($this->fails('fetch')) {
            return false;
        }
        $number = $this->stage === 'base' ? '120.00' : '90.00';
        foreach ($this->refs as &$value) {
            $value = $number;
        }
        return true;
    }
}

final class Uc020PostConnection
{
    public ?Uc020PostStmt $stmt = null;
    public int $prepared = 0;
    public int $closed = 0;
    public int $disconnected = 0;

    public function __construct(public array $fixture) {}

    public function prepare(string $sql): Uc020PostStmt|false
    {
        $stage = str_contains($sql, 'FROM inscripcions') ? 'history'
            : (str_contains($sql, 'FROM preu') ? 'base'
            : (str_contains($sql, 'FROM descomptes') ? 'discount' : 'unknown'));
        if ($stage === 'unknown') {
            throw new LogicException('Unexpected SQL query');
        }
        $this->prepared++;
        $mode = $this->fixture['failure'] ?? '';
        if ($mode === $stage . ':prepare_throw') {
            throw new RuntimeException('PRIVATE_SQL_PREPARE');
        }
        if ($mode === $stage . ':prepare_false') {
            return false;
        }
        return $this->stmt = new Uc020PostStmt($stage, $this->fixture);
    }

    public function closeStmt(): void
    {
        $this->closed++;
        $this->stmt = null;
    }

    public function desconectarBD(): void
    {
        $this->disconnected++;
    }
}

final class Uc020PostScope
{
    public int $releases = 0;
    public function release(?Throwable $e = null): void
    {
        $this->releases++;
    }
}

function uc020ApPostRun(string $fragment, array $fixture): array
{
    $connexio = new Uc020PostConnection($fixture);
    $uc107Scope = new Uc020PostScope();
    $documentacio = 'DOC-SYNTHETIC';
    $idPreuServidor = 5;
    $codiCurs = 'CURS';
    $hores = '30';
    $edicio = '10';
    $preuCar = '120.00';
    $preuDescompte = '90.00';
    if (array_key_exists('posted_base', $fixture)) {
        $preuCar = $fixture['posted_base'];
    }
    http_response_code(200);
    ob_start();
    try {
        eval($fragment);
        $unhandled = null;
    } catch (Throwable $e) {
        $unhandled = get_class($e);
    }
    $text = (string) ob_get_clean();
    return [
        'status' => http_response_code(),
        'text' => $text,
        'releases' => $uc107Scope->releases,
        'disconnects' => $connexio->disconnected,
        'queries' => $connexio->prepared,
        'base' => $preuCar,
        'net' => $preuDescompte,
        'unhandled' => $unhandled,
    ];
}

// Preserve CLI response-code semantics while logging all assertions.
ob_start();
$pass = $fail = 0;
function uc020PostAssert(string $name, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n";
    if ($ok) { $pass++; } else { $fail++; }
}

$good = uc020ApPostRun($fragment, []);
uc020PostAssert('eligible-confirmed-price', $good['status'] === 200
    && $good['queries'] === 3 && $good['releases'] === 0
    && $good['base'] === 120.0 && $good['net'] === 90.0
    && $good['unhandled'] === null);

foreach (['history', 'base', 'discount'] as $stage) {
    $faults = ['prepare_false', 'prepare_throw', 'bind_false', 'bind_throw',
        'execute_false', 'execute_throw', 'store_false', 'store_throw'];
    if ($stage !== 'history') {
        $faults = array_merge($faults, ['result_false', 'result_throw',
            'fetch_false', 'fetch_throw']);
    }
    foreach ($faults as $fault) {
        $result = uc020ApPostRun($fragment, ['failure' => $stage . ':' . $fault]);
        uc020PostAssert($stage . '/' . $fault . '-503-before-idpag',
            $result['status'] === 503 && $result['releases'] === 1
            && $result['disconnects'] === 1 && $result['unhandled'] === null
            && str_contains($result['text'], 'no es pot verificar ara')
            && !str_contains($result['text'], 'PRIVATE_SQL'));
    }
}
foreach ([
    'ineligible-history' => ['rowCounts' => ['history' => 0]],
    'missing-base-price' => ['rowCounts' => ['base' => 0]],
    'ambiguous-base-price' => ['rowCounts' => ['base' => 2]],
    'missing-discount' => ['rowCounts' => ['discount' => 0]],
    'ambiguous-discount' => ['rowCounts' => ['discount' => 2]],
    'changed-price' => ['posted_base' => '130.00'],
] as $label => $fixture) {
    $result = uc020ApPostRun($fragment, $fixture);
    $code = 409;
    uc020PostAssert($label . '-still-business-conflict',
        $result['status'] === $code && $result['releases'] === 1
        && $result['unhandled'] === null);
}

printf("UC-020 AP POST fail-closed: %d PASS / %d FAIL\n", $pass, $fail);
$summary = (string) ob_get_clean();
echo $summary;
exit($fail === 0 ? 0 : 1);
