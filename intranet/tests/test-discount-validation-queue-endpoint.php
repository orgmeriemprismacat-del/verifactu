<?php
declare(strict_types=1);

/** Isolated controller requests; no actual credential, DB or SIF transport. */
$source = dirname(__DIR__);
$sandbox = sys_get_temp_dir() . '/discount-queue-endpoint-' . bin2hex(random_bytes(8));
$checks = 0;
$check = static function (bool $okay, string $label) use (&$checks): void {
    if (!$okay) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
};
$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path)) {
        foreach (array_diff(scandir($path), ['.','..']) as $name) $remove($path . '/' . $name);
        rmdir($path);
    } elseif (is_file($path)) unlink($path);
};
try {
    mkdir($sandbox . '/app/ajax/alumnes', 0700, true);
    mkdir($sandbox . '/app/inc', 0700, true);
    mkdir($sandbox . '/sessions', 0700, true);
    foreach (['DiscountValidationQueueReader.php','DiscountValidationAvailability.php',
        'NoviceSecretaryRuntimeGate.php','UC116SecretaryAccess.php',
        'UC019SecretaryAccess.php','UC020bSecretaryEvidenceGate.php'] as $name) {
        if (!copy($source . '/app/' . $name, $sandbox . '/app/' . $name)) {
            throw new RuntimeException('Cannot stage production reader/gate');
        }
    }
    copy($source . '/app/ajax/alumnes/discountValidationQueue.php',
        $sandbox . '/app/ajax/alumnes/discountValidationQueue.php');
    file_put_contents($sandbox . '/app/IntranetRuntimeEnvironment.php', <<<'PHP'
<?php
final class IntranetRuntimeEnvironment { public static function load(): void {} }
PHP);
    file_put_contents($sandbox . '/app/inc/comprovarSessio.php', <<<'PHP'
<?php
ini_set('session.save_path', dirname(__DIR__, 2) . '/sessions');
session_start();
$_SESSION['csrf_validacio_pendents'] = str_repeat('c', 64);
$configOk = $GLOBALS['fixture']['authenticated'] ?? true;
$GLOBALS['trace'][] = 'session';
PHP);
    file_put_contents($sandbox . '/app/IntranetDiscountSectionAccess.php', <<<'PHP'
<?php
final class IntranetDiscountSectionAccess {
    public static function actor(bool $configOk, string $permission = 'READ'): array {
        $GLOBALS['trace'][] = $permission;
        if (!$configOk) throw new RuntimeException('Expired session', 401);
        $allowed = $GLOBALS['fixture'][strtolower($permission)] ?? true;
        if (!$allowed) throw new RuntimeException('Apartats denies access', 403);
        return ['fixture-secretary', ['FIXTURE']];
    }
}
PHP);
    file_put_contents($sandbox . '/app/ConnexioWeb.php', <<<'PHP'
<?php
final class ConnexioWeb {
    public function connectarBD(): void {
        $GLOBALS['trace'][] = 'connect';
        if (!empty($GLOBALS['fixture']['db_error'])) throw new RuntimeException('Synthetic DB unavailable', 503);
    }
    public function desconectarBD(): void { $GLOBALS['trace'][] = 'disconnect'; }
    public function prepare(string $sql): QueueEndpointStatement {
        if (!str_starts_with($sql, 'SELECT ') || preg_match('/\b(INSERT|UPDATE|DELETE|OUTFILE)\b/i',$sql)) {
            throw new RuntimeException('Fixture forbids mutations');
        }
        $GLOBALS['trace'][] = 'query';
        return new QueueEndpointStatement($GLOBALS['fixture']['rows'] ?? []);
    }
}
final class QueueEndpointStatement {
    public int $num_rows;
    public int $errno = 0;
    private int $position = 0;
    private array $bindings = [];
    public function __construct(private array $rows) { $this->num_rows = count($rows); }
    public function bind_param(string $types, mixed &...$values): bool { return true; }
    public function execute(): bool { return true; }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &...$values): bool { $this->bindings =& $values; return true; }
    public function fetch(): ?bool {
        if ($this->position >= count($this->rows)) return null;
        foreach ($this->rows[$this->position++] as $index => $value) $this->bindings[$index] = $value;
        return true;
    }
}
PHP);
    file_put_contents($sandbox . '/request.php', <<<'PHP'
<?php
declare(strict_types=1);
$GLOBALS['fixture'] = json_decode(file_get_contents('php://stdin'), true, 16, JSON_THROW_ON_ERROR);
$GLOBALS['trace'] = [];
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/diagnostics.log');
foreach (['SIF_ENV'=>'development','SIF_UC019_SECRETARIA_DEV_ENABLED'=>'1',
    'SIF_UC116_SECRETARY_DEV_ENABLED'=>'1','SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED'=>'1',
    'SIF_UC020B_SECRETARIA_DEV_ENABLED'=>'1','SIF_NOVICE_SECRETARY_DECISION_ENABLED'=>'1',
    'SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED'=>'1'] as $key=>$default) {
    putenv($key . '=' . ($GLOBALS['fixture']['env'][$key] ?? $default));
}
$_SERVER = $GLOBALS['fixture']['server'] ?? [];
$_POST = $GLOBALS['fixture']['post'] ?? [];
ob_start();
require __DIR__ . '/app/ajax/alumnes/discountValidationQueue.php';
$body = ob_get_clean();
if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
echo json_encode(['status'=>http_response_code() ?: 200,
    'body'=>json_decode($body,true,16,JSON_THROW_ON_ERROR),'trace'=>$GLOBALS['trace']], JSON_THROW_ON_ERROR);
PHP);

    $row = [17,'Maria','Soler','TEST-DNI','student@example.test',5,2026,'11','COURSE','1',0,0,1,1];
    $base = ['server'=>['REQUEST_METHOD'=>'POST','HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest'],
        'post'=>['action'=>'pending','kind'=>'discounts','csrfToken'=>str_repeat('c',64)],'rows'=>[$row]];
    $run = static function (array $fixture) use ($sandbox): array {
        $environment = [];
        foreach (['LD_LIBRARY_PATH','PHPRC','PHP_INI_SCAN_DIR'] as $key) {
            if (getenv($key) !== false) $environment[$key] = getenv($key);
        }
        @unlink($sandbox . '/diagnostics.log');
        $process = proc_open([PHP_BINARY, $sandbox . '/request.php'],
            [['pipe','r'],['pipe','w'],['pipe','w']], $pipes, $sandbox, $environment);
        if (!is_resource($process)) throw new RuntimeException('Cannot run isolated request');
        fwrite($pipes[0],json_encode($fixture,JSON_THROW_ON_ERROR)); fclose($pipes[0]);
        $stdout=stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr=stream_get_contents($pipes[2]); fclose($pipes[2]);
        $status=proc_close($process);
        if ($status !== 0 || $stderr !== '') throw new RuntimeException('Request failed: ' . $stderr);
        $result = json_decode($stdout,true,16,JSON_THROW_ON_ERROR);
        $result['diagnostics'] = is_file($sandbox . '/diagnostics.log')
            ? file_get_contents($sandbox . '/diagnostics.log') : '';
        return $result;
    };
    $reject = static function (array $fixture, int $status, string $label) use ($run,$check): void {
        $result=$run($fixture);
        $check($result['status']===$status && $result['body']['ok']===false
            && !in_array('query',$result['trace'],true), $label);
    };
    $fixture=$base; $fixture['server']['REQUEST_METHOD']='GET';
    $reject($fixture,405,'GET never reaches data');
    $fixture=$base; unset($fixture['server']['HTTP_X_REQUESTED_WITH']);
    $reject($fixture,403,'missing XHR rejected');
    $fixture=$base; $fixture['server']['CONTENT_LENGTH']='8193';
    $reject($fixture,403,'oversized body rejected');
    $fixture=$base; $fixture['authenticated']=false;
    $reject($fixture,401,'expired credentials cannot query');
    $fixture=$base; $fixture['read']=false;
    $reject($fixture,403,'READ apartats denial cannot query');
    $fixture=$base; $fixture['post']['csrfToken']=str_repeat('d',64);
    $reject($fixture,403,'wrong dedicated CSRF cannot query');
    foreach (['action'=>[], 'kind'=>'history', 'cursor'=>[], 'idInsc'=>'17', 'actor'=>'forged'] as $key=>$value) {
        $fixture=$base; $fixture['post'][$key]=$value;
        $reject($fixture,422,'invalid or extra request field ' . $key);
    }
    $fixture=$base; $fixture['post']['cursor']='forged';
    $reject($fixture,422,'unsigned cursor cannot query');

    $fixture=$base; $fixture['write']=false;
    $result=$run($fixture); $entry=$result['body']['result']['entries'][0];
    $check($result['status']===200 && $result['body']['ok']===true
        && $entry['name']==='Maria' && $entry['dni']==='TEST-DNI' && $entry['email']==='student@example.test',
        'authorized READ retains original staff columns');
    $check(!$entry['can_start_decision'] && !$result['body']['can_decide_usoc']
        && !$result['body']['can_decide_novice'] && !$result['body']['can_decide_documentary'],
        'READ-only has no decision capabilities');
    $check($result['body']['can_write']===false && $result['body']['documentary_read']===true
        && $result['body']['novice_read']===true && $result['body']['documentary_write']===false
        && $entry['decision_unavailable_reason']==='READ_ONLY',
        'READ-only keeps permitted proof lookup and reports the current WRITE denial');
    $check($result['trace']===['session','READ','WRITE','connect','query','disconnect'],
        'session, READ, CSRF and capability checks precede queue data; connection closes');

    $result=$run($base); $entry=$result['body']['result']['entries'][0];
    $check($entry['decision_channel']==='DOCUMENTARY' && $entry['can_start_decision']
        && $result['body']['can_decide_documentary'], 'WRITE and documentary gate advertise only candidate');
    $fixture=$base; $fixture['rows'][0][5]=4;
    $check($run($fixture)['body']['result']['entries'][0]['decision_channel']==='USOC','USOC channel preserved');
    $fixture=$base; $fixture['post']['kind']='novices';$fixture['rows'][0][8]='JASOM';
    $check($run($fixture)['body']['result']['entries'][0]['can_start_decision']===true,'novice JASOM candidate');
    $fixture['rows'][0][8]='OTHER';
    $entry=$run($fixture)['body']['result']['entries'][0];
    $check($entry['can_start_decision'] && $entry['decision_channel']==='NOVICE' && $entry['decision_unavailable_reason']===null,
        'non-JASOM course exposes supported administrative validation');
    $fixture=$base; $fixture['env']=['SIF_UC019_SECRETARIA_DEV_ENABLED'=>'0',
        'SIF_UC020B_SECRETARIA_DEV_ENABLED'=>'0','SIF_NOVICE_SECRETARY_DECISION_ENABLED'=>'0'];
    $result=$run($fixture);
    $check($result['status']===200 && count($result['body']['result']['entries'])===1
        && !$result['body']['can_decide_novice'] && !$result['body']['can_decide_usoc']
        && !$result['body']['can_decide_documentary'], 'disabled write circuits never hide original pending queue');

    // These mixed configurations reproduce the stale-page contradiction:
    // UC020b alone must not advertise a decision, and projection OFF must not
    // prevent an authorized READ from opening an already granted document.
    foreach (['pending','detail'] as $action) {
        foreach ([false,true] as $write) {
            foreach ([false,true] as $lookup) {
                foreach ([false,true] as $review) {
                    foreach ([false,true] as $projection) {
                        $fixture=$base;$fixture['write']=$write;
                        $fixture['post']['action']=$action;
                        if ($action==='detail') $fixture['post']['idInsc']='17';
                        $fixture['env']=[
                            'SIF_UC116_SECRETARY_DEV_ENABLED'=>$lookup?'1':'0',
                            'SIF_UC020B_SECRETARIA_DEV_ENABLED'=>$review?'1':'0',
                            'SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED'=>$projection?'1':'0',
                        ];
                        $result=$run($fixture);$body=$result['body'];
                        $entry=$action==='detail'?$body['result']['entry']:$body['result']['entries'][0];
                        $expected=$write&&$lookup&&$review&&$projection;
                        $reason=!$write?'READ_ONLY':(!$lookup?'DOCUMENTARY_LOOKUP_DISABLED'
                            :(!$review?'DOCUMENTARY_REVIEW_DISABLED':(!$projection?'DOCUMENTARY_PROJECTION_DISABLED':null)));
                        $label=$action.' WRITE/lookup/review/projection '.implode('/',array_map('intval',[$write,$lookup,$review,$projection]));
                        $check($result['status']===200 && $entry['id_insc']==='17'
                            && $body['can_write']===$write && $body['documentary_read']===($lookup&&$review)
                            && $body['documentary_write']===$expected && $body['can_decide_documentary']===$expected
                            && $entry['can_start_decision']===$expected,$label.' has one coherent availability snapshot');
                        $check($body['decision_unavailable_reasons']['DOCUMENTARY']===$reason
                            && $entry['decision_unavailable_reason']===$reason,
                            $label.' tells why the action is unavailable');
                    }
                }
            }
        }
    }

    $fixture=$base;$fixture['write']=false;
    $revoked=$run($fixture)['body'];
    $restored=$run($base)['body'];
    $check($revoked['can_write']===false && $restored['can_write']===true
        && $restored['documentary_read']===true && $restored['documentary_write']===true
        && $restored['result']['entries'][0]['decision_unavailable_reason']===null,
        'next authorized queue request recovers fresh capabilities without reloading HTML');

    $fixture=$base; $fixture['post']['action']='detail';$fixture['post']['idInsc']='17';
    $fixture['rows'][0][10]=1;$fixture['rows'][0][11]=1;$fixture['rows'][0][13]=0;
    $result=$run($fixture);$entry=$result['body']['result']['entry'];
    $check($result['status']===200 && $entry['state']==='VALIDATED' && !$entry['can_start_decision'],
        'finalized detail stays available for uncertain write recovery');
    $fixture['rows']=[];
    $result=$run($fixture);
    $reference = $result['body']['ref'] ?? null;
    $check($result['status']===409 && $result['body']['ok']===false
        && $result['body']['code']==='DISCOUNT_QUEUE_ENTRY_UNAVAILABLE'
        && is_string($reference) && preg_match('/^[a-f0-9]{16}$/D', $reference)===1,
        'missing detail returns a safe reference without partial data');
    $check(str_contains($result['diagnostics'], 'INTRA_DISCOUNT_QUEUE_FAILURE ref=' . $reference)
        && str_contains($result['diagnostics'], 'stage=WEB_QUERY')
        && str_contains($result['diagnostics'], 'reason=DISCOUNT_QUEUE_ENTRY_MISSING')
        && !str_contains($result['diagnostics'], 'TEST-DNI')
        && !str_contains($result['diagnostics'], 'student@example.test'),
        'recovery error log is correlatable and excludes personal data');
    $fixture['rows']=[$row,$row];
    $result=$run($fixture);
    $check($result['status']===409 && $result['body']['code']==='DISCOUNT_QUEUE_ENTRY_UNAVAILABLE'
        && str_contains($result['diagnostics'], 'stage=WEB_QUERY')
        && str_contains($result['diagnostics'], 'reason=DISCOUNT_QUEUE_ENTRY_AMBIGUOUS'),
        'duplicate detail is separately diagnosed without returning an entry');
    $fixture=$base; $fixture['db_error']=true;
    $result=$run($fixture);
    $reference=$result['body']['ref'] ?? null;
    $check($result['status']===503 && $result['body']['code']==='DISCOUNT_QUEUE_UNAVAILABLE'
        && is_string($reference) && preg_match('/^[a-f0-9]{16}$/D', $reference)===1
        && str_contains($result['diagnostics'], 'ref=' . $reference)
        && str_contains($result['diagnostics'], 'status=503')
        && str_contains($result['diagnostics'], 'stage=WEB_CONNECT')
        && !in_array('query', $result['trace'], true),
        'database failure is logged with an opaque correlation ID but no partial data');
    $fixture=$base;$fixture['post']['action']='detail';$fixture['post']['idInsc']='1 OR 1=1';
    $reject($fixture,422,'detail identity is canonical before query');
    echo "Discount validation queue endpoint: {$checks} checks PASS; isolated synthetic requests only\n";
} finally { if (is_dir($sandbox)) $remove($sandbox); }
