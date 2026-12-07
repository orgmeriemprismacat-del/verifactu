<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
// Execute the production reader SQL against synthetic SQLite fixtures. The
// adapter mirrors mysqli binding only; no live credentials or service calls.
$root = dirname(__DIR__);
$temp = sys_get_temp_dir() . '/uc111-queue-' . bin2hex(random_bytes(8));
mkdir($temp . '/app/ajax/alumnes', 0700, true);
mkdir($temp . '/app/inc', 0700, true);
foreach (['NoviceSecretaryQueueReader.php','LegacyNoviceValidationLookup.php'] as $file) {
    copy($root . '/app/' . $file, $temp . '/app/' . $file);
}
copy($root . '/app/ajax/alumnes/uc111NoviceQueue.php', $temp . '/app/ajax/alumnes/uc111NoviceQueue.php');
$connector = <<<'PHP'
<?php
final class QueueStatement {
    public int $num_rows = 0;
    public int $errno = 0;
    private array $rows = [];
    private array $bindings = [];
    private array $outputs = [];
    private int $index = 0;
    public function __construct(private PDOStatement $statement) {}
    public function bind_param(string $types, mixed &...$values): bool { $this->bindings = &$values; return true; }
    public function execute(): bool {
        $this->statement->execute($this->bindings);
        $this->rows = $this->statement->fetchAll(PDO::FETCH_NUM);
        $this->num_rows = count($this->rows) + ($GLOBALS['count_delta'] ?? 0);
        return true;
    }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &...$values): bool { $this->outputs = &$values; return true; }
    public function fetch(): ?bool {
        if (($GLOBALS['fail_fetch'] ?? -1) === $this->index) return false;
        if (!isset($this->rows[$this->index])) return null;
        foreach ($this->rows[$this->index++] as $i => $value) $this->outputs[$i] = $value;
        return true;
    }
}
final class ConnexioWeb {
    public function connectarBD(): void { ++$GLOBALS['connections']; }
    public function prepare(string $sql): QueueStatement {
        $GLOBALS['queries'][] = $sql;
        if (preg_match('/^SELECT /', $sql) !== 1) throw new RuntimeException('Write query attempted');
        return new QueueStatement($GLOBALS['db']->prepare($sql));
    }
    public function desconectarBD(): void { ++$GLOBALS['closed']; }
}
PHP;
file_put_contents($temp . '/app/ConnexioWeb.php', $connector);
file_put_contents($temp . '/app/inc/comprovarSessio.php', <<<'PHP'
<?php
++ $GLOBALS['bootstraps'];
$configOk = $GLOBALS['valid_session'];
PHP);
file_put_contents($temp . '/app/IntranetDiscountSectionAccess.php', <<<'PHP'
<?php
final class IntranetDiscountSectionAccess {
    public static function actor(bool $checked, string $permission = 'READ'): array {
        $GLOBALS['permissions'][] = $permission;
        if (!$checked) throw new RuntimeException('session required', 401);
        if ($permission === 'READ' && !$GLOBALS['can_read']) throw new RuntimeException('read denied', 403);
        if ($permission === 'WRITE' && !$GLOBALS['can_write']) throw new RuntimeException('write denied', 403);
        return ['synthetic-actor', ['72']];
    }
}
PHP);
file_put_contents($temp . '/app/NoviceSecretaryRuntimeGate.php', <<<'PHP'
<?php
final class NoviceSecretaryRuntimeGate {
    public static function fromEnvironment(): bool { return $GLOBALS['decision_enabled']; }
}
PHP);
require $temp . '/app/ConnexioWeb.php';
require $temp . '/app/NoviceSecretaryQueueReader.php';
require $temp . '/app/LegacyNoviceValidationLookup.php';
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE inscripcions (ID INTEGER PRIMARY KEY, `ANY` INTEGER, MES TEXT, CURS TEXT, NOM TEXT, COGNOMS TEXT, DNI TEXT, CORREU TEXT)');
$db->exec('CREATE TABLE recent_titulat (ID INTEGER PRIMARY KEY AUTOINCREMENT, ID_INSC INTEGER, VALIDAT INTEGER)');
$insert = $db->prepare('INSERT INTO inscripcions VALUES (?,2026,\'NOV\',?,?,?,\'SECRET-DNI\',\'private@example.test\')');
$recent = $db->prepare('INSERT INTO recent_titulat (ID_INSC,VALIDAT) VALUES (?,?)');
for ($i=1;$i<=55;++$i) { $insert->execute([$i,'JASOM','Persona '.$i,'Prova']); $recent->execute([$i,0]); }
foreach ([[100,'OTHER',0],[101,'JASOM',1],[102,'JASOM',2],[103,'JASOM',0],[104,'JASOM',3]] as [$id,$course,$status]) {
    $insert->execute([$id,$course,'Mostra','Sintètica']); $recent->execute([$id,$status]);
}
$recent->execute([103,1]);
$connections=$closed=$bootstraps=0;
$queries=$permissions=[];
$valid_session=$can_read=$can_write=$decision_enabled=true;
$passed=0;
function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    ++$GLOBALS['passed'];
}
function rejects(callable $fn, int $status, string $label): void {
    try { $fn(); } catch (Throwable $error) { check($error->getCode() === $status, $label); return; }
    throw new RuntimeException('FAIL: accepted ' . $label);
}
try {
    $reader = new NoviceSecretaryQueueReader();
    $web = new ConnexioWeb();
    $first = $reader->pending($web);
    check(count($first['entries']) === 50 && $first['has_more'] && $first['next_after'] === '50', 'bounded keyset page');
    check($first['entries'][0]['id_insc'] === '1' && $first['entries'][49]['id_insc'] === '50', 'ascending original enrollment order');
    $second = $reader->pending($web,50);
    check(count($second['entries']) === 7 && !$second['has_more'] && $second['next_after'] === null, 'last page without false continuation');
    check(array_column($second['entries'],'id_insc') === ['51','52','53','54','55','100','103'], 'include pending courses and exclude finalized records');
    $duplicate = end($second['entries']);
    check($duplicate['state'] === 'REVIEW_REQUIRED' && !$duplicate['can_start_decision'] && !$duplicate['record_unambiguous'], 'duplicate row cannot be approved');
    $approved = $reader->detail($web,101);
    check($approved['state'] === 'VALIDATED' && $approved['legacy_status'] === 1 && !$approved['can_start_decision'], 'finalized rows readable for recovery');
    $encoded = json_encode($first);
    check(!str_contains($encoded,'SECRET-DNI') && !str_contains($encoded,'private@example.test') && !str_contains($encoded,'resguards'), 'no identity document/email/public document paths');
    check($reader->detail($web,100)['course']==='OTHER' && $reader->detail($web,100)['can_start_decision'],
        'other course keeps its identity and can be reviewed');
    check($reader->detail($web,104)['state'] === 'REVIEW_REQUIRED','invalid stored status cannot become pending');
    foreach ([null,[],true,'01','1e2','-1','2147483648'] as $bad) rejects(fn()=>NoviceSecretaryQueueReader::id($bad),422,'reject noncanonical id');
    $fail_fetch=1;
    rejects(fn()=> $reader->pending($web),503,'fetch error is not partial success');
    unset($fail_fetch);
    $count_delta=1;
    rejects(fn()=> $reader->detail($web,101),503,'premature EOF is not success');
    unset($count_delta);
    $lookup=new LegacyNoviceValidationLookup();
    check($lookup->status(55)===0 && $lookup->status(101)===1 && $lookup->status(102)===2,'modern lookup preserves exact original states');
    rejects(fn()=> $lookup->status(103),409,'modern lookup rejects duplicate enrollment');
    check($lookup->status(100)===0,'modern lookup supports administrative review outside JASOM');
    rejects(fn()=> $lookup->status(104),409,'modern lookup rejects corrupt state');
    check($connections===$closed,'modern lookup closes every opened connection');
    $run = function(array $post, array $server = []) use ($temp): array {
        $_SERVER = array_replace(['REQUEST_METHOD'=>'POST','HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest'], $server);
        $_POST = $post;
        $_SESSION = ['csrf_validar_docent_novell'=>str_repeat('a',64),'csrf_validar_descomptes'=>str_repeat('b',64)];
        http_response_code(200);
        ob_start(); include $temp . '/app/ajax/alumnes/uc111NoviceQueue.php'; $body=ob_get_clean();
        return [http_response_code(), json_decode($body,true)];
    };
    $before=$connections;
    [$code]=$run([],['REQUEST_METHOD'=>'GET']);
    check($code===405 && $connections===$before,'GET rejected before connection');
    [$code]=$run(['csrfToken'=>str_repeat('b',64)]);
    check($code===403 && $connections===$before,'USOC CSRF cannot read novice queue');
    $valid_session=false;
    [$code]=$run(['csrfToken'=>str_repeat('a',64)]);
    check($code===401 && $connections===$before,'session failure closes data boundary');
    $valid_session=true; $can_read=false;
    [$code]=$run(['csrfToken'=>str_repeat('a',64)]);
    check($code===403 && $connections===$before,'apartats READ required');
    $can_read=true; $can_write=false;
    [$code,$body]=$run(['csrfToken'=>str_repeat('a',64)]);
    check($code===200 && $body['ok'] && !$body['can_decide'],'READ-only staff can inspect queue');
    $can_write=true; $decision_enabled=false;
    [$code,$body]=$run(['csrfToken'=>str_repeat('a',64)]);
    check($code===200 && !$body['can_decide'],'operational gate OFF does not hide metadata');
    $decision_enabled=true;
    [$code,$body]=$run(['csrfToken'=>str_repeat('a',64),'action'=>'detail','idInsc'=>'101']);
    check($code===200 && $body['can_decide'] && $body['result']['entry']['id_insc']==='101','authorized detail for finalized recovery');
    $before=$connections;
    [$code]=$run(['csrfToken'=>str_repeat('a',64),'action'=>'decide']);
    check($code===422 && $connections===$before,'queue cannot mutate');
    [$code]=$run(['csrfToken'=>str_repeat('a',64),'after'=>'0 OR 1=1']);
    check($code===422 && $connections===$before,'cursor injection rejected before connection');
    check($connections===$closed,'endpoint closes connections');
    echo 'PASS ' . $passed . " UC111 queue/read boundary assertions (synthetic SQLite; no MySQL or live services)\n";
} finally {
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $entry) { $entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname()); }
    rmdir($temp);
}
