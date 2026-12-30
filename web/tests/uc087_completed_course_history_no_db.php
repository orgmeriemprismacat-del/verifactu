<?php
declare(strict_types=1);
// Real endpoint body and SELECT guard; synthetic statement results, never a DB.
// Bootstrap includes are removed only in this test to inject the connection.
require dirname(__DIR__).'/app/inc/WebReadOnlySession.php';
$source = file_get_contents(dirname(__DIR__).'/public/ajax/buscarSiHaRealitzatElCurs.php');
$body = substr($source, strpos($source, '$requestMethod ='));
$textSource = file_get_contents(dirname(__DIR__).'/app/Text.php');
eval(substr($textSource, strpos($textSource, '/**')));
function checkHistory(bool $ok, string $label): void {
    if (!$ok) throw new LogicException($label);
}
final class HistoryFixtureStatement {
    public int $num_rows;
    public int $errno = 0;
    public string $sqlstate = '00000';
    private array $refs = [];
    private int $position = 0;
    public function __construct(private array $rows, private string $failure = '') { $this->num_rows = count($rows); }
    public function bind_param(string $types, mixed &...$args): bool {
        ConnexioBBDDSTMT::$binds[] = [$types, $args];
        return $this->failure !== 'bind';
    }
    public function execute(): bool {
        if ($this->failure === 'execute') {
            $this->errno = 1267; $this->sqlstate = 'HY000'; return false;
        }
        return true;
    }
    public function store_result(): bool { return $this->failure !== 'buffer'; }
    public function bind_result(mixed &...$args): bool { $this->refs = $args; return true; }
    public function fetch(): ?bool {
        if ($this->failure === 'fetch') return false;
        if ($this->position >= count($this->rows)) return null;
        $row = $this->rows[$this->position++];
        foreach ($this->refs as $i => &$ref) $ref = $row[$i]; unset($ref);
        return true;
    }
}
final class ConnexioBBDDSTMT {
    public static array $plan = [], $queries = [], $binds = [];
    public static int $closed = 0, $disconnected = 0;
    private ?HistoryFixtureStatement $stmt = null;
    public function __construct(string $profile) { checkHistory($profile === 'READ_ONLY','reader only'); }
    public function connectarBD(): void {}
    public function prepare(string $sql): HistoryFixtureStatement|false {
        WebReadOnlySession::assertSelect($sql);
        self::$queries[] = $sql;
        checkHistory(self::$plan !== [], 'unexpected SQL');
        [$rows, $failure] = array_shift(self::$plan);
        if ($failure === 'prepare') return false;
        return $this->stmt = new HistoryFixtureStatement($rows, $failure);
    }
    public function closeStmt(): void { self::$closed++; $this->stmt = null; }
    public function desconectarBD(): void { self::$disconnected++; }
}
function runHistoryFixture(string $body, array $plan): array {
    ConnexioBBDDSTMT::$plan = $plan; ConnexioBBDDSTMT::$queries = []; ConnexioBBDDSTMT::$binds = [];
    ConnexioBBDDSTMT::$closed = 0; ConnexioBBDDSTMT::$disconnected = 0;
    $_SERVER['REQUEST_METHOD'] = 'GET'; $_GET = ['doc'=>'00000000T','curs'=>'SYNTH'];
    http_response_code(200);
    ob_start();
    eval($body);
    $out = ob_get_clean();
    checkHistory(ConnexioBBDDSTMT::$plan === [], 'unexpected pending SQL');
    checkHistory(ConnexioBBDDSTMT::$disconnected === 1, 'reader disconnected');
    return [http_response_code(), $out, ConnexioBBDDSTMT::$queries, ConnexioBBDDSTMT::$binds];
}
$log = tempnam(sys_get_temp_dir(), 'history-test-');
ini_set('error_log', $log);
try {
    [$status,$out,$queries,$binds] = runHistoryFixture($body, [[[], '']]);
    checkHistory($status===200 && $out==='' && count($queries)===1, 'no verified history');
    checkHistory(!str_contains($queries[0], 'FROM regal'), 'normal candidate query independent of gift ledger');
    checkHistory(str_contains($queries[0], 'i.GENERAT=1') && str_contains($queries[0], 'BINARY uc087_other.TIPUS_DOCUMENT <=> BINARY ?'), 'completion and identity scope preserved');
    checkHistory($binds[0]===['ssssss',['SYNTH','00000000T',null,null,null,null]], 'typed legacy params');
    [$status,$out,$queries] = runHistoryFixture($body, [[[[2026,'01',1],[2025,'03',0]],''], [[['Títol de prova']],'']]);
    // Above fixture has a newer provisional gift and an ordinary completed course.
    checkHistory($status===200 && $out==='Títol de prova|2025|març' && count($queries)===2, 'ordinary verified course takes precedence');
    [$status,$out] = runHistoryFixture($body, [[[[2025,'01',0]],''],[[],'']]);
    checkHistory($status===200 && $out==='SYNTH|2025|gener', 'archived catalogue does not erase verified history');
    [$status,$out,$queries] = runHistoryFixture($body, [[[[2026,'01',1]],''],[[[2026,'01']],''],[[['Regal de prova']],'']]);
    checkHistory($status===200 && $out==='Regal de prova|2026|gener', 'reconciled gift completed warning');
    checkHistory(str_contains($queries[1], 'COUNT(*) FROM regal') && str_contains($queries[1], 'g.USAT = i.ID') && str_contains($queries[1], 'g.FACT_REL <=> i.FACTURA_RELACIONADA') && str_contains($queries[1],'i.A_PAGAR=0'), 'gift exactly-one / owner / invoice / zero unchanged');
    [$status,$out] = runHistoryFixture($body, [[[[2026,'01',1]],''],[[],'']]);
    checkHistory($status===200 && $out==='', 'unreconciled gift not a verified completion');
    foreach (['prepare','bind','execute','buffer','fetch'] as $phase) {
        [$status,$out] = runHistoryFixture($body, [[[], $phase]]);
        checkHistory($status===503 && str_contains($out, 'Referència: ') && !str_contains($out, '00000000T'), 'technical failure closed: '.$phase);
    }
    [$status,$out] = runHistoryFixture($body, [[[[2026,'01',1]],''],[[],'execute']]);
    checkHistory($status===503, 'gift lookup failure never a miss');
    [$status,$out] = runHistoryFixture($body, [[[[2025,'01',0]],''],[[],'execute']]);
    checkHistory($status===503, 'title SQL error distinct from absent edition');
    $logs = file_get_contents($log);
    checkHistory(str_contains($logs,'stage=REGAL_EXECUTE mysql_errno=1267 sqlstate=HY000') && str_contains($logs,'stage=HISTORY_PREPARE') && str_contains($logs,'stage=TITLE_EXECUTE'), 'safe diagnostics with phase and mysql error');
    checkHistory(!str_contains($logs,'00000000T') && !str_contains($logs,'SYNTH'), 'no personal values in diagnostics');
} finally { unlink($log); }
echo "UC087 completed course history PASS (synthetic statements, real reader SQL guard)\n";
