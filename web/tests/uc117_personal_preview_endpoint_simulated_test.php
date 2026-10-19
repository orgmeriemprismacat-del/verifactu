<?php
declare(strict_types=1);
/**
 * Execute the exact endpoint in isolated subprocesses with a fake connector.
 * CLI only; never includes the repository's real connector or opens a socket.
 * This exercises PHP request/status/output and SQL binding, not HTTP/MySQL.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$web = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/uc117-preview-' . bin2hex(random_bytes(8));
mkdir($dir . '/ajax', 0700, true);
mkdir($dir . '/inc', 0700);
try {
    if (!copy($web . '/ajax/obtenirDadesPromo.php', $dir . '/ajax/endpoint.php')
        || !copy($web . '/inc/PersonalPromotionPreview.php', $dir . '/inc/PersonalPromotionPreview.php')) {
        throw new RuntimeException('Cannot copy exact endpoint/helper fixture');
    }
    file_put_contents($dir . '/ConnexioBBDD_PreparedStatment.php', <<<'PHP'
<?php
final class ConnexioBBDDSTMT {
    public function connectarBD(): void {}
    public function desconectarBD(): void {}
    public function prepare(string $sql): Uc117PreviewStatement {
        if (!str_contains($sql, 'CASE WHEN DATAI <= CURRENT_TIMESTAMP AND DATAF >= CURRENT_TIMESTAMP')
            || !str_contains($sql, 'END AS VALID_NOW')) {
            throw new RuntimeException('Missing authoritative DB time verdict');
        }
        return new Uc117PreviewStatement();
    }
}
final class Uc117PreviewStatement {
    public int $num_rows = 1;
    private array $refs = [];
    public function bind_param(string $types, mixed &...$values): void {
        if ($types !== 's' || count($values) !== 1) { throw new RuntimeException('Bad query binding'); }
    }
    public function execute(): void { $this->num_rows = $GLOBALS['fixtureRows']; }
    public function store_result(): void {}
    public function bind_result(mixed &...$values): void {
        if (count($values) !== 12) { throw new RuntimeException('Bad result binding'); }
        $this->refs = &$values;
    }
    public function fetch(): bool {
        $row = $GLOBALS['fixtureRow'];
        foreach ($this->refs as $i => &$value) { $value = $row[$i]; }
        return true;
    }
    public function close(): void {}
}
PHP);
    $post = ['promo'=>'SYNTHETIC_CODE','codi'=>'CURS','hores'=>'30','edicio'=>'10','document'=>'SYNTHETIC-A'];
    // UTC-session timestamp strings intentionally differ from PHP wall time.
    $row = ['SYNTHETIC-A','10','CURS',20,0,'2099-01-01 00:00:00','2099-02-01 00:00:00',0,'0.00','0.00',0,1];
    $cases = [
        ['POST valid', 'POST', $post, $row, 1, 200, '1|1|0||10|CURS|20|0|0.00|0.00|0'],
        ['ACUM 1 percentage preview','POST',$post,array_replace($row,[10=>1]),1,200,'1|1|0||10|CURS|20|0|0.00|0.00|1'],
        ['ACUM 1 amount preview','POST',$post,array_replace($row,[7=>1,8=>'5.25',10=>1]),1,200,'1|1|0||10|CURS|0|1|5.25|0.00|1'],
        ['ACUM 1 final price preview','POST',$post,array_replace($row,[7=>2,9=>'50.00',10=>1]),1,200,'1|1|0||10|CURS|0|2|0.00|50.00|1'],
        ['invalid ACUM 2 denied','POST',$post,array_replace($row,[10=>2]),1,200,'0'],
        ['used ACUM 1 denied','POST',$post,array_replace($row,[4=>1,10=>1]),1,200,'0'],
        ['GET refused','GET', [], $row, 1, 400, '0'],
        ['wrong holder','POST',array_replace($post,['document'=>'SYNTHETIC-B']),$row,1,200,'0'],
        ['missing field','POST',array_diff_key($post,['hores'=>true]),$row,1,400,'0'],
        ['missing code','POST',$post,$row,0,200,'0'],
        ['duplicate code','POST',$post,$row,2,200,'0'],
        ['DB invalid time','POST',$post,array_replace($row,[11=>0]),1,200,'0'],
        ['DB corrupt verdict','POST',$post,array_replace($row,[11=>'1bad']),1,200,'0'],
    ];
    $passed = 0;
    foreach ($cases as [$name,$method,$input,$fixture,$count,$status,$body]) {
        $script = '<?php $_SERVER["REQUEST_METHOD"]=' . var_export($method,true)
            . '; $_POST=' . var_export($input,true) . '; $GLOBALS["fixtureRow"]='
            . var_export($fixture,true) . '; $GLOBALS["fixtureRows"]=' . $count
            . '; http_response_code(200); ob_start(); include __DIR__."/ajax/endpoint.php";'
            . ' $body=ob_get_clean(); echo json_encode([http_response_code(),$body],JSON_THROW_ON_ERROR);';
        file_put_contents($dir . '/invoke.php',$script);
        $pipes = [];
        $process = proc_open([PHP_BINARY,'-n',$dir . '/invoke.php'],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$dir . '/ajax');
        if (!is_resource($process)) { throw new RuntimeException('Cannot start isolated PHP'); }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($process);
        $actual = json_decode($output,true);
        if ($exit !== 0 || $error !== '' || $actual !== [$status,$body]
            || str_contains($output,'SYNTHETIC-A')) {
            throw new RuntimeException('Failed endpoint case: '.$name.' (exit '.$exit.')');
        }
        $passed++;
    }
    echo "UC117 exact endpoint: $passed cases PASS (connector double; no HTTP/MySQL)\n";
} finally {
    foreach (glob($dir . '/ajax/*') ?: [] as $file) { unlink($file); }
    foreach (glob($dir . '/inc/*') ?: [] as $file) { unlink($file); }
    foreach (glob($dir . '/*') ?: [] as $file) { if (is_file($file)) { unlink($file); } }
    rmdir($dir . '/ajax'); rmdir($dir . '/inc'); rmdir($dir);
}
