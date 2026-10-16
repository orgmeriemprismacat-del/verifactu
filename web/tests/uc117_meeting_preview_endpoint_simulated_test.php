<?php
declare(strict_types=1);
/**
 * UC-117: execute the real meeting-promotion endpoint from #953 with a fake
 * mysqli protocol, no DB/HTTP/SMTP/TPV. Assert exact SQL binding, filtering,
 * comma serialization and failure behavior. Does not approve a checkout.
 *
 * php -n web/tests/uc117_meeting_preview_endpoint_simulated_test.php
 * (Run only after the endpoint/helper from #953 are present in the checkout.)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$root = $argv[1] ?? dirname(__DIR__, 2);
$web = rtrim($root, '/\\') . '/web';
$dir = sys_get_temp_dir() . '/uc117-meeting-' . bin2hex(random_bytes(8));
if (!mkdir($dir . '/ajax', 0700, true) || !mkdir($dir . '/inc', 0700)) {
    throw new RuntimeException('Cannot create meeting preview fixture');
}
try {
    if (!copy($web . '/ajax/obtenirCodisPromo.php', $dir . '/ajax/endpoint.php')
        || !copy($web . '/inc/MeetingPromotionPreview.php', $dir . '/inc/MeetingPromotionPreview.php')) {
        throw new RuntimeException('Cannot copy exact #953 endpoint/helper');
    }
    file_put_contents($dir . '/inc/buscarPaginaStmt.php', '<?php');
    file_put_contents($dir . '/inc/missatgesError.php', '<?php function missatgeError($code) { return "ERROR"; } function mostrarPagina404() { return "404"; }');
    file_put_contents($dir . '/ConnexioBBDD_PreparedStatment.php', <<<'PHP_DOUBLE'
<?php
final class ConnexioBBDDSTMT {
    public function connectarBD(): void {}
    public function desconectarBD(): void {}
    public function prepare(string $sql): Uc117MeetingStatement {
        if (($GLOBALS['failPrepare'] ?? false) === true) {
            throw new RuntimeException('SIMULATED_READ_FAILURE');
        }
        if (!str_contains($sql, "SUBSTRING_INDEX(CURS_DESCOMPTE, '|', 1) = ?")
            || !str_contains($sql, 'DATA_INICI <= CURRENT_TIMESTAMP')
            || !str_contains($sql, 'ESTAT = 1')
            || str_contains(strtoupper($sql), ' LIKE ')
            || !str_contains($sql, 'FROM trobades')) {
            throw new RuntimeException('UC117_INEXACT_OR_UNSCOPED_SQL');
        }
        return new Uc117MeetingStatement();
    }
}
final class Uc117MeetingStatement {
    private string $course = '';
    private array $rows = [];
    private array $refs = [];
    public function bind_param(string $types, mixed &...$values): void {
        if ($types !== 's' || count($values) !== 1 || !is_string($values[0])) {
            throw new RuntimeException('UC117_INVALID_BIND');
        }
        $this->course = $values[0];
    }
    public function execute(): bool {
        $now = (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s');
        foreach ($GLOBALS['fixtureRows'] as $row) {
            [$code,$scope,$start,$active] = $row;
            if ($active === 1 && explode('|', $scope)[0] === $this->course && $start <= $now) {
                $this->rows[] = [$code,$scope,$start];
            }
        }
        return true;
    }
    public function bind_result(mixed &...$values): void {
        if (count($values) !== 3) { throw new RuntimeException('UC117_INVALID_COLUMNS'); }
        $this->refs = &$values;
    }
    public function fetch(): bool {
        if (!$this->rows) { return false; }
        $row = array_shift($this->rows);
        foreach ($this->refs as $i => &$ref) { $ref = $row[$i]; }
        return true;
    }
    public function close(): void {}
}
PHP_DOUBLE);
    $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
    $start = static fn(string $modifier): string => $now->modify($modifier)->format('Y-m-d H:i:s');
    $valid1 = ['VALID1|7','CURS|20|10',$start('-1 day'),1];
    $valid2 = ['VALID2|7','CURS|15|10',$start('-2 days'),1];
    $expired = ['OLD|1','CURS|20|10',$start('-10 days'),1];
    $future = ['FUTURE|7','CURS|20|10',$start('+1 day'),1];
    $wrong = ['OTHER|7','CURS2|20|10',$start('-1 day'),1];
    $badPercent = ['BADPCT|7','CURS|101|10',$start('-1 day'),1];
    $badCode = ['BAD,CODE|7','CURS|20|10',$start('-1 day'),1];
    $inactive = ['INACTIVE|7','CURS|20|10',$start('-1 day'),0];
    $cases = [
        ['mixed valid and invalid', ['codi'=>'CURS'],
            [$expired,$wrong,$future,$valid1,$badPercent,$badCode,$inactive,$valid2],
            false,200,'VALID1|20|10,VALID2|15|10'],
        ['expired first does not prepend comma', ['codi'=>'CURS'],
            [$expired,$valid1],false,200,'VALID1|20|10'],
        ['all expired or invalid', ['codi'=>'CURS'],
            [$expired,$badPercent,$badCode,$inactive],false,200,''],
        ['exact course not prefix', ['codi'=>'CURS'],
            [$wrong],false,200,''],
        ['underscore literal is permitted', ['codi'=>'CURS_A'],
            [['CODE_A|7','CURS_A|30|11',$start('-1 day'),1],$wrong],false,200,'CODE_A|30|11'],
        ['empty result', ['codi'=>'CURS'],[],false,200,''],
        ['wildcard rejected', ['codi'=>'CUR%'],[$valid1],false,400,''],
        ['missing course rejected', [],[$valid1],false,400,''],
        ['array input rejected', ['codi'=>['CURS']],[$valid1],false,400,''],
        ['read failure returns empty 500', ['codi'=>'CURS'],[$valid1],true,500,''],
    ];
    $passed = 0;
    foreach ($cases as [$name,$get,$rows,$fail,$expectedStatus,$expectedBody]) {
        $script = '<?php $_GET=' . var_export($get,true)
            . '; $GLOBALS["fixtureRows"]=' . var_export($rows,true)
            . '; $GLOBALS["failPrepare"]=' . var_export($fail,true)
            . '; http_response_code(200); ob_start(); include __DIR__."/ajax/endpoint.php";'
            . ' $body=ob_get_clean(); echo json_encode([http_response_code(),$body],JSON_THROW_ON_ERROR);';
        file_put_contents($dir . '/invoke.php',$script);
        $pipes = [];
        $process = proc_open([PHP_BINARY,'-n',$dir . '/invoke.php'],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$dir . '/ajax');
        if (!is_resource($process)) { throw new RuntimeException('Cannot launch isolated PHP'); }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($process);
        $actual = json_decode($output,true);
        $expected = [$expectedStatus,$expectedBody];
        $expectedError = $fail ? 'UC117 MEETING_PROMOTION_PREVIEW_FAILED RuntimeException' : '';
        if ($exit !== 0 || $actual !== $expected
            || ($fail && !str_contains($stderr,$expectedError))
            || (!$fail && $stderr !== '')) {
            throw new RuntimeException("FAIL $name: exit=$exit actual=".json_encode($actual)
                ." expected=".json_encode($expected)." stderr=".$stderr);
        }
        echo "PASS $name\n";
        ++$passed;
    }
    echo "UC117 meeting real endpoint: $passed/" . count($cases)
        . " PASS (mysqli protocol double; no MySQL/HTTP)\n";
} finally {
    foreach (glob($dir . '/ajax/*') ?: [] as $file) { unlink($file); }
    foreach (glob($dir . '/inc/*') ?: [] as $file) { unlink($file); }
    foreach (glob($dir . '/*') ?: [] as $file) { if (is_file($file)) { unlink($file); } }
    rmdir($dir . '/ajax'); rmdir($dir . '/inc'); rmdir($dir);
}
