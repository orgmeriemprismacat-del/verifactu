<?php
declare(strict_types=1);
/** Actual portal pages/loaders and ownership readers with local Moodle/DB doubles.
 * No database socket, HTTP request, upload, SMTP or PAY transport is performed.
 * Run with distro PHP CLI: php -n -d extension=ctype <this-file>.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$repository = dirname(__DIR__, 2);
$base = sys_get_temp_dir() . '/uc111-portal-layout-' . bin2hex(random_bytes(6));
mkdir($base, 0700, true);
$remove = static function (string $directory) use (&$remove): void {
    if (!is_dir($directory)) return;
    foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $item) {
        if ($item->isDir() && !$item->isLink()) $remove($item->getPathname());
        else unlink($item->getPathname());
    }
    rmdir($directory);
};
$copy = static function (string $source, string $destination) use (&$copy): void {
    if (!is_dir($destination)) mkdir($destination, 0700, true);
    foreach (new FilesystemIterator($source, FilesystemIterator::SKIP_DOTS) as $item) {
        $target = $destination . '/' . $item->getFilename();
        if ($item->isLink()) throw new RuntimeException('Unexpected source symlink');
        if ($item->isDir()) $copy($item->getPathname(), $target);
        else copy($item->getPathname(), $target);
    }
};
$results = [];
$check = static function (string $name, bool $ok) use (&$results): void {
    $results[$name] = $ok;
};
try {
    // Some PHP builds compile ctype into the binary; others load a module.
    // Probe the clean interpreter so a duplicate-module warning cannot mask
    // the actual loader assertions, while mysqli remains disabled for doubles.
    $childArguments=[PHP_BINARY,'-n'];
    $probe=proc_open([...$childArguments,'-r','exit(function_exists("ctype_digit") ? 0 : 7);'],
        [1=>['pipe','w'],2=>['pipe','w']],$probePipes,$base);
    if (!is_resource($probe)) throw new RuntimeException('PHP capability probe unavailable');
    $probeOut=stream_get_contents($probePipes[1]);$probeError=stream_get_contents($probePipes[2]);
    fclose($probePipes[1]);fclose($probePipes[2]);$probeStatus=proc_close($probe);
    if ($probeOut!=='' || $probeError!=='' || !in_array($probeStatus,[0,7],true)) {
        throw new RuntimeException('PHP capability probe failed');
    }
    if ($probeStatus===7) array_push($childArguments,'-d','extension=ctype');
    $canonical = $base . '/web';
    $flat = $base . '/flat-pay';
    $copy($repository . '/web/app', $canonical . '/app');
    $copy($repository . '/web/app', $flat);
    mkdir($canonical . '/public', 0700);
    mkdir($base . '/unrelated', 0700);
    $moodle = $base . '/moodle.php';
    file_put_contents($moodle, <<<'MOODLE'
<?php
file_put_contents((string) getenv('UC111_TEST_MOODLE_MARKER'), 'BOOTSTRAPPED');
$USER=(object)['id'=>741,'username'=>'82','deleted'=>false,'suspended'=>false];
$CFG=(object)['wwwroot'=>'https://campus-dev.example.test'];
function isloggedin(): bool { return true; }
function isguestuser(): bool { return false; }
function sesskey(): string { return 'synthetic-session-token'; }
function confirm_sesskey(string $value): bool { return hash_equals(sesskey(), $value); }
MOODLE);
    $runner = $base . '/request.php';
    file_put_contents($runner, <<<'REQUEST'
<?php
declare(strict_types=1);
if (extension_loaded('mysqli')) throw new RuntimeException('Requires PHP without mysqli');
set_error_handler(static function(int $severity,string $message): never {
    throw new ErrorException($message,0,$severity);
});
$GLOBALS['fake_connections']=0;
class mysqli {
    public int $connect_errno=0;
    public function __construct(...$arguments) { ++$GLOBALS['fake_connections']; }
    public function set_charset(string $charset): bool { return $charset==='utf8mb4'; }
    public function close(): void {}
    public function prepare(string $sql): mysqli_stmt {
        if (str_contains($sql,'ORDER BY i.ANY DESC')) return new mysqli_stmt('courses');
        if (str_contains($sql,'WHERE i.ID = ? AND i.USUARI = ?')) return new mysqli_stmt('owner');
        throw new RuntimeException('Unexpected query in local fake');
    }
}
class mysqli_stmt {
    public int $num_rows=1;
    private array $bound=[];
    private bool $fetched=false;
    public function __construct(private string $kind) {}
    public function bind_param(string $types,&...$values): bool { return true; }
    public function execute(): bool { return true; }
    public function store_result(): bool { return true; }
    public function bind_result(&...$values): bool {
        foreach ($values as &$value) $this->bound[]=&$value;
        return true;
    }
    public function fetch(): ?bool {
        if ($this->fetched) return null;
        $this->fetched=true;
        $row=$this->kind==='courses'
            ? [12,33,'82','JASOM','100.00','0.00','0','I',0,2,2026,'Octubre',1]
            : [12,33,'82','0','I'];
        foreach ($row as $index=>$value) $this->bound[$index]=$value;
        return true;
    }
    public function close(): void {}
}
[$script,$portal,$codeRoot,$moodle,$mode,$marker,$documentRoot]=$argv;
putenv('SIF_ENV=development');
putenv('UC111_PORTAL_EVIDENCE_ENABLED=1');
putenv('PRISMA_COURSE_ACCESS_CODE_ROOT='.$codeRoot);
putenv('PRISMA_CAMPUS_EXPECTED_ORIGIN=https://campus-dev.example.test');
putenv('PRISMA_CAMPUS_CONFIG_FILE='.$moodle);
putenv('UC111_TEST_MOODLE_MARKER='.$marker);
foreach (['WEB_DB_NAME'=>'web_dev','WEB_DB_HOST'=>'unused.fixture','WEB_DB_USER'=>'fixture',
          'WEB_DB_PASSWORD'=>'unused-fixture-password'] as $key=>$value) putenv($key.'='.$value);
$_SERVER=['HTTP_HOST'=>'campus-dev.example.test','HTTPS'=>'on','DOCUMENT_ROOT'=>$documentRoot,
    'HTTP_ORIGIN'=>'https://campus-dev.example.test','HTTP_SEC_FETCH_SITE'=>'same-origin',
    'REQUEST_METHOD'=>$mode==='page'?'GET':'POST'];
$_POST=$mode==='ajax-invalid-csrf' ? ['idInsc'=>'12','sesskey'=>'invalid']
    : ['idInsc'=>'12','sesskey'=>'synthetic-session-token'];
$_FILES=[];
http_response_code(200);
ob_start();
require $portal;
$body=(string)ob_get_clean();
echo json_encode(['status'=>http_response_code(),'body'=>$body,
    'moodleBootstrapped'=>is_file($marker),'connections'=>$GLOBALS['fake_connections'],
    'urlHelperLoaded'=>class_exists('PrismaPayUrls',false)],JSON_THROW_ON_ERROR);
REQUEST);
    $run = static function (string $codeRoot, string $mode, ?string $documentRoot=null) use ($base, $runner, $repository, $moodle, $childArguments): array {
        $marker = $base . '/marker-' . bin2hex(random_bytes(5));
        $portal = $mode==='page'
            ? $repository . '/intranet-alumne/titulacio-docent-novell.php'
            : $repository . '/intranet-alumne/ajax/cursos/enviarTitulacioNovell.php';
        $documentRoot ??= $repository . '/intranet-alumne';
        $command=[...$childArguments,$runner,$portal,$codeRoot,$moodle,$mode,$marker,$documentRoot];
        $process=proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes,$base);
        if (!is_resource($process)) throw new RuntimeException('Subprocess unavailable');
        $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        $json=json_decode($out,true);
        return ['exit'=>$exit,'stderr'=>$error,'result'=>$json];
    };
    foreach (['canonical'=>$canonical,'private-app'=>$canonical.'/app','private-flat-pay'=>$flat] as $kind=>$source) {
        $r=$run($source,'page');$data=$r['result'];
        $check($kind.'-real-page-renders-owned-JASOM-form', $r['exit']===0 && $r['stderr']===''
            && ($data['status']??null)===200 && ($data['moodleBootstrapped']??false)
            && ($data['connections']??null)===1
            && str_contains($data['body']??'','data-uc111-evidence-form="1"')
            && str_contains($data['body']??'','name="idInsc" value="12"'));
        $r=$run($source,'ajax-invalid-csrf');$data=$r['result'];
        $check($kind.'-fresh-AJAX-loads-helper-then-rejects-CSRF-before-DB', $r['exit']===0 && $r['stderr']===''
            && ($data['status']??null)===503 && ($data['moodleBootstrapped']??false)
            && ($data['urlHelperLoaded']??false) && ($data['connections']??null)===0);
        $r=$run($source,'ajax-missing-upload');$data=$r['result'];
        $check($kind.'-fresh-AJAX-checks-actual-owner-before-refusing-missing-upload', $r['exit']===0 && $r['stderr']===''
            && ($data['status']??null)===503 && ($data['moodleBootstrapped']??false)
            && ($data['connections']??null)===1 && json_decode($data['body']??'',true)['ok']===false);
    }
    foreach (['public-root'=>$canonical.'/public','unrelated-root'=>$base.'/unrelated',
              'portal-root'=>$repository.'/intranet-alumne'] as $kind=>$source) {
        foreach (['page','ajax-missing-upload'] as $mode) {
            $r=$run($source,$mode);$data=$r['result'];
            $check($kind.'-'.$mode.'-rejected-before-Moodle-and-DB', $r['exit']===0 && $r['stderr']===''
                && ($data['status']??null)===503 && !($data['moodleBootstrapped']??true)
                && ($data['connections']??null)===0);
        }
    }
    // A complete private source copy beneath an actual DocumentRoot is still
    // public. Presence of every helper cannot authorize this configuration.
    $exposed=$base.'/document-root';
    $copy($repository.'/web/app',$exposed.'/app');
    foreach (['full-layout'=>$exposed,'direct-app'=>$exposed.'/app'] as $kind=>$source) {
        foreach (['page','ajax-missing-upload'] as $mode) {
            $r=$run($source,$mode,$exposed);$data=$r['result'];
            $check('complete-source-under-document-root-'.$kind.'-'.$mode.'-rejected',
                $r['exit']===0 && $r['stderr']==='' && ($data['status']??null)===503
                && !($data['moodleBootstrapped']??true)
                && !($data['urlHelperLoaded']??true) && ($data['connections']??null)===0);
        }
    }
    foreach (['page','ajax-missing-upload'] as $mode) {
        $r=$run($canonical,$mode,$base.'/nonexistent-document-root');$data=$r['result'];
        $check('invalid-declared-document-root-'.$mode.'-rejected',
            $r['exit']===0 && $r['stderr']==='' && ($data['status']??null)===503
            && !($data['moodleBootstrapped']??true) && ($data['connections']??null)===0);
    }
    // A valid-looking private root must not import a dependency through an
    // out-of-root symlink. Both real handlers verify resolved containment.
    $escaped=$canonical.'/app/inc/Uc106VerifiedCampusAccess.php';
    unlink($escaped);
    symlink($repository.'/web/app/inc/Uc106VerifiedCampusAccess.php',$escaped);
    foreach (['page','ajax-missing-upload'] as $mode) {
        $r=$run($canonical,$mode);$data=$r['result'];
        $check('escaped-private-dependency-'.$mode.'-rejected', $r['exit']===0 && $r['stderr']===''
            && ($data['status']??null)===503 && !($data['moodleBootstrapped']??true)
            && ($data['connections']??null)===0);
    }
} finally { $remove($base); }
$failed=array_keys(array_filter($results,static fn(bool $ok):bool=>!$ok));
echo json_encode(['scope'=>'ACTUAL_UC111_PORTAL_SOURCE_LAYOUT_WITH_LOCAL_DOUBLES',
    'php'=>PHP_VERSION,'passed'=>count($results)-count($failed),'total'=>count($results),
    'failed'=>$failed,'realDatabaseOrHttpOrSmtp'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($failed===[] ? 0 : 1);
