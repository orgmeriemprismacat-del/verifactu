<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

/**
 * Execute the real queue controller, credential-rechecking session bootstrap,
 * apartats guards, runtime loader and reader. Only database IO is synthetic.
 * This reproduces PHP include-scope collisions that a session stub conceals.
 */
$fixtureSource = getenv('INTRA_QUEUE_SOURCE_ROOT') ?: dirname(__DIR__);
$fixtureRoot = sys_get_temp_dir() . '/queue-bootstrap-' . bin2hex(random_bytes(8));
$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path)) {
        foreach (array_diff(scandir($path), ['.','..']) as $name) $remove($path . '/' . $name);
        rmdir($path);
    } elseif (is_file($path)) unlink($path);
};

try {
    foreach (['app/ajax/alumnes','app/inc','private/config','public','sessions'] as $directory) {
        mkdir($fixtureRoot . '/' . $directory, 0700, true);
    }
    foreach (['app/ajax/alumnes/discountValidationQueue.php','app/inc/comprovarSessio.php',
        'app/DiscountValidationQueueReader.php','app/DiscountValidationAvailability.php','app/IntranetDiscountSectionAccess.php',
        'app/SifAuthenticatedActor.php','app/NoviceSecretaryRuntimeGate.php','app/UC019SecretaryAccess.php',
        'app/UC020bSecretaryEvidenceGate.php','app/UC116SecretaryAccess.php',
        'app/IntranetRuntimeEnvironment.php','app/Text.php','app/Usuari.php'] as $file) {
        if (!copy($fixtureSource . '/' . $file, $fixtureRoot . '/' . $file)) {
            throw new RuntimeException('Missing production source: ' . $file);
        }
    }
    file_put_contents($fixtureRoot . '/app/FixtureDatabase.php', <<<'PHP'
<?php
require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
final class FixtureMysqli extends mysqli { public function __construct() {} }
final class FixtureStatement {
    public int $num_rows;
    public int $errno = 0;
    private array $bound = [];
    private int $position = 0;
    public function __construct(private array $rows, private string $kind) { $this->num_rows = count($rows); }
    public function bind_param(string $types, mixed &...$values): bool {
        $GLOBALS['fixtureBindings'][] = [$this->kind, $types, $values];
        if ($this->kind === 'apartats' && $values !== ['/alumnes/validar-descomptes/']) {
            throw new RuntimeException('Unexpected authorization route');
        }
        return true;
    }
    public function execute(): bool { return true; }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &...$values): bool { $this->bound =& $values; return true; }
    public function fetch(): ?bool {
        if ($this->position === count($this->rows)) return null;
        foreach ($this->rows[$this->position++] as $index => $value) $this->bound[$index] = $value;
        return true;
    }
}
abstract class FixtureDatabase {
    public ?mysqli $connexio = null;
    public function connectarBD(): void {
        IntranetRuntimeEnvironment::load();
        $this->connexio = new FixtureMysqli();
        ++$GLOBALS['fixtureConnections'];
    }
    public function closeStmt(): void {}
    public function desconectarBD(): void {
        if ($this->connexio !== null) ++$GLOBALS['fixtureClosed'];
        $this->connexio = null;
    }
    public function prepare(string $sql): FixtureStatement {
        $fixture = $GLOBALS['fixture'];
        if (str_starts_with($sql, 'SELECT VALOR FROM params WHERE TIPUS = ?')) {
            $GLOBALS['fixtureTrace'][] = 'credential-key';
            return new FixtureStatement([[$GLOBALS['fixtureKey']]], 'credential-key');
        }
        if ($sql === 'SELECT PASSWORD, ROLS, MENU_EXT FROM usuaris WHERE USUARI = ?') {
            $GLOBALS['fixtureTrace'][] = 'credential-current-user';
            return new FixtureStatement([[$GLOBALS['fixtureStoredCredential'], $fixture['current_roles'], '0']], 'credential-current-user');
        }
        if ($sql === 'SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2') {
            $GLOBALS['fixtureTrace'][] = 'apartats';
            return new FixtureStatement([[$fixture['read_acl'], $fixture['write_acl']]], 'apartats');
        }
        if (str_starts_with($sql, 'SELECT i.ID,i.NOM,i.COGNOMS,')
            && (str_contains($sql, 'FROM inscripcions i ') || str_contains($sql, 'FROM recent_titulat r '))) {
            $queryKind = str_contains($sql, 'FROM recent_titulat r ') ? 'novices' : 'discounts';
            if ($queryKind !== $fixture['kind']) throw new RuntimeException('Wrong queue source');
            $GLOBALS['fixtureTrace'][] = 'queue-data';
            return new FixtureStatement($fixture['rows'], 'queue-data');
        }
        throw new RuntimeException('Unexpected synthetic query');
    }
}
PHP);
    foreach (['ConnexioIntranet','ConnexioWeb'] as $class) {
        file_put_contents($fixtureRoot . '/app/' . $class . '.php',
            '<?php require_once __DIR__."/FixtureDatabase.php"; final class ' . $class . ' extends FixtureDatabase {}');
    }
    file_put_contents($fixtureRoot . '/request.php', <<<'PHP'
<?php
declare(strict_types=1);
$fixture = json_decode(file_get_contents('php://stdin'), true, 32, JSON_THROW_ON_ERROR);
$fixtureTrace = []; $fixtureBindings = []; $fixtureConnections = 0; $fixtureClosed = 0;
$fixtureKey = 'synthetic-credential-key';
$encode = static function (string $password) use ($fixtureKey): string {
    $iv = str_repeat('a', 16);
    $cipher = openssl_encrypt($password, 'AES-128-CBC', $fixtureKey, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . hash_hmac('sha256', $cipher, $fixtureKey, true) . $cipher);
};
$fixtureSessionCredential = $encode('synthetic-password');
$fixtureStoredCredential = $encode($fixture['credential_revoked'] ? 'rotated-password' : 'synthetic-password');
foreach (['INTRA_RUNTIME_SECRETS_FILE','INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED','SIF_ENV',
    'SIF_UC019_SECRETARIA_DEV_ENABLED','SIF_UC020B_SECRETARIA_DEV_ENABLED',
    'SIF_UC116_SECRETARY_DEV_ENABLED','SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED',
    'SIF_NOVICE_SECRETARY_DECISION_ENABLED','SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED',
    'SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED'] as $key) putenv($key);
// The REAL loader imports gates from a private file during credential DB IO.
$runtime = "SIF_ENV=development\n";
foreach (['SIF_UC019_SECRETARIA_DEV_ENABLED','SIF_UC020B_SECRETARIA_DEV_ENABLED',
    'SIF_UC116_SECRETARY_DEV_ENABLED','SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED',
    'SIF_NOVICE_SECRETARY_DECISION_ENABLED','SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED'] as $key) {
    $runtime .= $key . '=' . ($fixture['gates_on'] ? '1' : '0') . "\n";
}
file_put_contents(__DIR__ . '/private/config/runtime-secrets.ini', $runtime);
ini_set('display_errors', '0'); ini_set('log_errors', '1');
$fixtureErrorLog = __DIR__ . '/expected-errors.log';
if (is_file($fixtureErrorLog)) unlink($fixtureErrorLog);
ini_set('error_log', $fixtureErrorLog);
session_save_path(__DIR__ . '/sessions'); session_start();
require __DIR__ . '/app/Text.php'; require __DIR__ . '/app/Usuari.php';
$fixtureUser = new Usuari();
$fixtureUser->setUsuari('synthetic-secretary'); $fixtureUser->setHashPass($fixtureSessionCredential);
$fixtureUser->replaceRols('1'); // Deliberately stale: current roles must replace it.
$_SESSION = ['usuari'=>serialize($fixtureUser), 'csrf_validacio_pendents'=>str_repeat('c', 64)];
$_SERVER = ['REQUEST_METHOD'=>'POST', 'HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest',
    'HTTP_HOST'=>'intranet-dev.prisma.cat', 'DOCUMENT_ROOT'=>__DIR__ . '/public'];
$_POST = ['action'=>$fixture['action'], 'kind'=>$fixture['kind'], 'csrfToken'=>$fixture['csrf']];
if ($fixture['action'] === 'detail') $_POST['idInsc'] = (string) $fixture['id'];
ob_start(); require __DIR__ . '/app/ajax/alumnes/discountValidationQueue.php';
$fixtureOutput = (string) ob_get_clean();
$fixtureCurrent = unserialize($_SESSION['usuari'], ['allowed_classes'=>[Usuari::class,Text::class]]);
echo json_encode(['status'=>http_response_code() ?: 200, 'body'=>json_decode($fixtureOutput, true, 32, JSON_THROW_ON_ERROR),
    'trace'=>$fixtureTrace, 'bindings'=>$fixtureBindings, 'session_rechecked'=>(bool) ($configOk ?? false),
    'current_roles'=>$fixtureCurrent->getRols(), 'connections'=>$fixtureConnections, 'closed'=>$fixtureClosed,
    'warnings'=>is_file($fixtureErrorLog) ? file_get_contents($fixtureErrorLog) : ''], JSON_THROW_ON_ERROR);
session_destroy();
PHP);

    $run = static function (array $overrides = []) use ($fixtureRoot): array {
        $fixture = array_replace(['kind'=>'discounts','action'=>'pending','id'=>201,'state'=>0,
            'current_roles'=>'72','read_acl'=>'72','write_acl'=>'','credential_revoked'=>false,
            'gates_on'=>false,'csrf'=>str_repeat('c',64)], $overrides);
        if (!array_key_exists('rows', $fixture)) {
            $fixture['rows'] = [[$fixture['id'],'Persona','Fixture','DOC-FIXTURE','fixture@example.test',
                $fixture['kind']==='novices' ? 0 : 4,2026,'11','JASOM','1',
                $fixture['state'],$fixture['state'],1,$fixture['state']===0 ? 1 : 0]];
        }
        $process = proc_open([PHP_BINARY, $fixtureRoot . '/request.php'],
            [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start real-bootstrap request');
        fwrite($pipes[0], json_encode($fixture, JSON_THROW_ON_ERROR)); fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $status = proc_close($process);
        if ($status !== 0 || $stderr !== '') throw new RuntimeException('Fixture process failed: ' . $stderr);
        return json_decode($stdout, true, 32, JSON_THROW_ON_ERROR);
    };

    foreach (['novices'=>101, 'discounts'=>201] as $kind=>$id) {
        foreach ([[false,false],[false,true],[true,false],[true,true]] as [$write,$gates]) {
            $result = $run(['kind'=>$kind,'id'=>$id,'write_acl'=>$write ? '72' : '', 'gates_on'=>$gates]);
            $label = $kind . ' ' . ($write ? 'WRITE' : 'READ') . ' gates ' . ($gates ? 'ON' : 'OFF');
            $entry = $result['body']['result']['entries'][0] ?? null;
            $check($result['status']===200 && $result['body']['ok']===true
                && $entry['id_insc']===(string)$id && $entry['state']==='PENDING', $label . ': pending remains visible');
            $check($result['session_rechecked']===true && $result['current_roles']===['72']
                && $result['trace']===['credential-key','credential-current-user','apartats','apartats','queue-data'],
                $label . ': actual credential refresh and current apartats precede queue');
            $expected = $write && $gates;
            $check($entry['can_start_decision']===$expected
                && $result['body']['can_decide_novice']===$expected
                && $result['body']['can_decide_usoc']===$expected
                && $result['body']['can_decide_documentary']===$expected,
                $label . ': READ and runtime gate independently control decisions');
            $check($result['body']['can_write']===$write
                && $result['body']['novice_read']===$gates
                && $result['body']['documentary_read']===$gates
                && $result['body']['documentary_write']===$expected,
                $label . ': HTML-independent READ/WRITE capabilities reflect actual private-file loading');
            $check($result['warnings']==='' && $result['connections']===$result['closed'],
                $label . ': no include warnings and all connections close');
        }
        $detail = $run(['kind'=>$kind,'id'=>$id,'action'=>'detail','state'=>1]);
        $check($detail['status']===200 && $detail['body']['result']['entry']['id_insc']===(string)$id
            && $detail['body']['result']['entry']['state']==='VALIDATED'
            && $detail['body']['result']['entry']['can_start_decision']===false,
            $kind . ': finalized detail stays readable for same-request recovery');
        $check(in_array(['queue-data','i',[$id]],$detail['bindings'],true), $kind . ': detail binds exact enrollment');
        $empty = $run(['kind'=>$kind,'rows'=>[]]);
        $check($empty['status']===200 && $empty['body']['result']['entries']===[]
            && $empty['body']['result']['has_more']===false && $empty['body']['result']['next_cursor']===null,
            $kind . ': genuinely empty queue is a successful response');
    }

    foreach ([
        ['fixture'=>['credential_revoked'=>true],'status'=>401,'rechecked'=>false,'acl'=>0,'label'=>'rotated credential'],
        ['fixture'=>['current_roles'=>'3'],'status'=>403,'rechecked'=>true,'acl'=>1,'label'=>'revoked current role'],
        ['fixture'=>['read_acl'=>'3','write_acl'=>'72'],'status'=>403,'rechecked'=>true,'acl'=>1,'label'=>'WRITE without READ'],
        ['fixture'=>['csrf'=>str_repeat('d',64)],'status'=>403,'rechecked'=>true,'acl'=>1,'label'=>'wrong scoped CSRF'],
    ] as $denial) {
        $result = $run($denial['fixture']);
        $check($result['status']===$denial['status'] && $result['body']['ok']===false
            && $result['session_rechecked']===$denial['rechecked'], $denial['label'] . ': expected denial');
        $check(!in_array('queue-data',$result['trace'],true)
            && count(array_filter($result['trace'],static fn(string $item):bool=>$item==='apartats'))===$denial['acl'],
            $denial['label'] . ': no queue data before authority');
        $check($result['warnings']==='' && $result['connections']===$result['closed'],
            $denial['label'] . ': clean failure and connection cleanup');
    }
    $missing = $run(['action'=>'detail','rows'=>[]]);
    $check($missing['status']===409 && $missing['body']['ok']===false,
        'missing recovery detail is a conflict, never an empty success');
    echo 'Discount queue real-bootstrap regression: ' . $checks . " checks PASS; synthetic DB IO only\n";
} finally {
    if (is_dir($fixtureRoot)) $remove($fixtureRoot);
}
