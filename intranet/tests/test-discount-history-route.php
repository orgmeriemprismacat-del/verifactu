<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

// Run the production route authorizers, endpoint and page in an isolated tree.
// Only IO/bootstrap/shell are synthetic; no live session, MySQL or service call.
$root = dirname(__DIR__);
$temp = sys_get_temp_dir() . '/discount-history-' . bin2hex(random_bytes(8));
foreach (['app/inc','app/ajax/alumnes','app/pages','public','sessions'] as $directory) {
    mkdir($temp . '/' . $directory, 0700, true);
}
$files = [
    'app/Text.php','app/Usuari.php','app/SifAuthenticatedActor.php',
    'app/IntranetDiscountSectionAccess.php','app/IntranetDiscountHistoryAccess.php',
    'app/IntranetErrorPage.php',
    'app/UC116DiscountSummaryAccess.php','app/UC116DiscountSummary.php',
    'app/LegacyInvoiceReadAuthorization.php','app/IntranetPublicBoundary.php',
    'app/ajax/alumnes/uc116ResumDescompte.php',
    'app/pages/dades-historic-validacio-descomptes.php',
    'app/pages/alumnes-descomptes-historics.php',
    'public/dades-historic-validacio-descomptes.php',
    'public/alumnes-descomptes-historics.php',
];
foreach ($files as $file) {
    if (!copy($root . '/' . $file, $temp . '/' . $file)) throw new RuntimeException('Missing source ' . $file);
}
$oldMode = getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED');
putenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED');
$oldSessionPath = session_save_path();
$oldErrorLog = ini_get('error_log');
ini_set('error_log', $temp . '/expected-denials.log');
$passed = 0;
function historyCheck(bool $condition, string $label): void
{
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$GLOBALS['passed'];
}
function historyRejects(callable $operation, int $status, string $label): void
{
    try { $operation(); } catch (Throwable $error) {
        historyCheck($error->getCode() === $status, $label);
        return;
    }
    throw new RuntimeException('FAIL: unexpectedly granted ' . $label);
}

try {
    file_put_contents($temp . '/app/ConnexioIntranet.php', <<<'STUB'
<?php
final class HistoryFixtureMysqli extends mysqli { public function __construct() {} }
final class HistoryFixtureStatement {
    public int $num_rows = 0;
    private array $params = [], $outputs = [], $rows = [];
    public function __construct(private PDOStatement $statement) {}
    public function bind_param(string $types, mixed &...$params): bool {
        $this->params = &$params; return true;
    }
    public function execute(): bool {
        $GLOBALS['history_bound'][] = $this->params;
        $this->statement->execute($this->params);
        $this->rows = $this->statement->fetchAll(PDO::FETCH_NUM);
        $this->num_rows = count($this->rows); return true;
    }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &...$outputs): bool { $this->outputs = &$outputs; return true; }
    public function fetch(): bool {
        $row = array_shift($this->rows);
        if (!is_array($row)) return false;
        foreach ($row as $index => $value) $this->outputs[$index] = $value;
        return true;
    }
}
final class ConnexioIntranet {
    public ?mysqli $connexio = null;
    public function connectarBD(): void { $this->connexio = new HistoryFixtureMysqli(); ++$GLOBALS['history_acl_opens']; }
    public function prepare(string $sql): HistoryFixtureStatement {
        if (!str_starts_with($sql,'SELECT ')) throw new LogicException('Unexpected ACL mutation');
        $GLOBALS['history_sql'][] = $sql;
        // SQLite compares these text columns exactly by default. Drop only the
        // MySQL unary BINARY keyword while preserving the actual query/params.
        return new HistoryFixtureStatement($GLOBALS['history_db']->prepare(str_replace('BINARY ', '', $sql)));
    }
    public function closeStmt(): void {}
    public function desconectarBD(): void { ++$GLOBALS['history_acl_closes']; }
}
STUB);
    file_put_contents($temp . '/app/ConnexioWeb.php', <<<'STUB'
<?php
final class ConnexioWeb {
    public function connectarBD(): void { ++$GLOBALS['history_web_opens']; }
    public function desconectarBD(): void { ++$GLOBALS['history_web_closes']; }
}
STUB);
    file_put_contents($temp . '/app/UC116DiscountSummaryReader.php', <<<'STUB'
<?php
final class UC116DiscountSummaryReader {
    public function historicPage(ConnexioWeb $web, int $before): array {
        $GLOBALS['history_reads'][] = ['history',$before];
        return ['entries'=>[['id_insc'=>41,'course'=>'SYNTHETIC','discount_label'=>'Família nombrosa',
            'validation_label'=>'Validat al WEB','edition'=>'2025/11']], 'has_more'=>false, 'next_before'=>'41'];
    }
    public function detail(ConnexioWeb $web, int $id): array {
        $GLOBALS['history_reads'][] = ['detail',$id]; return ['id_insc'=>$id];
    }
    public static function documentQuery(mixed $value): string {
        if (!is_string($value)) throw new RuntimeException('Bad document',422); return $value;
    }
    public function searchDocument(ConnexioWeb $web, string $document): array {
        $GLOBALS['history_reads'][] = ['search']; return ['entries'=>[],'has_more'=>false];
    }
}
STUB);
    file_put_contents($temp . '/app/inc/comprovarSessio.php', <<<'STUB'
<?php
$configOk = $GLOBALS['history_session_rechecked'];
require_once dirname(__DIR__) . '/ConnexioWeb.php';
STUB);
    file_put_contents($temp . '/app/IntranetDevHome.php', <<<'STUB'
<?php
final class IntranetDevHome {
    public static function render(ConnexioIntranet $db, object $user, string $roles, string $csrf, mixed $manager, array $page): string {
        $GLOBALS['history_shell_route']=$page['route'];
        return '<main data-fixture-shell="1">'.$page['content'].'</main>';
    }
}
STUB);
    file_put_contents($temp . '/app/IntranetDevAccess.php', <<<'STUB'
<?php
final class IntranetDevAccess {
    public static function renderDiscountPortal(string $body, array $options): void {
        $GLOBALS['history_assets']=$options; echo $body;
    }
}
STUB);

    $history_db = new PDO('sqlite::memory:');
    $history_db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $history_db->exec('CREATE TABLE apartats (URL TEXT COLLATE BINARY, ROLS_VISUALITZAR TEXT, ROLS_EDITAR TEXT)');
    $policyInsert=$history_db->prepare('INSERT INTO apartats VALUES (?,?,?)');
    $validation='/alumnes/validar-descomptes/';
    $history='/dades/historic/validacio-descomptes/';
    $student='/alumnes/mostrar-alumne/';
    foreach ([[$validation,'2','2'],[$history,'3',''],[$student,'5','5'],
        ['/dades/','4',''],['/dades/historic/','4','']] as $policy) $policyInsert->execute($policy);
    $history_acl_opens=$history_acl_closes=$history_web_opens=$history_web_closes=0;
    $history_reads=$history_sql=$history_bound=[];
    $history_session_rechecked=true;
    require $temp . '/app/Text.php';
    require $temp . '/app/Usuari.php';
    require $temp . '/app/IntranetDiscountHistoryAccess.php';
    require $temp . '/app/UC116DiscountSummaryAccess.php';
    $rolesProperty=new ReflectionProperty(Usuari::class,'rols');
    $user=static function(array $roles) use($rolesProperty): Usuari {
        $user=new Usuari();$user->setUsuari('history-fixture');$rolesProperty->setValue($user,$roles);return $user;
    };
    historyRejects(fn()=>IntranetDiscountHistoryAccess::actor(true),401,'inactive session denied');
    session_save_path($temp.'/sessions');session_start();
    $setUser=static function(array $roles) use($user): void { $_SESSION['usuari']=serialize($user($roles)); };
    $setUser(['3']);
    historyRejects(fn()=>IntranetDiscountHistoryAccess::actor(false),401,'bootstrap recheck required');
    [$actor,$roles]=IntranetDiscountHistoryAccess::actor(true);
    historyCheck($actor==='history-fixture'&&$roles===['3'],'history returns current roles without validation SIF assertion');
    historyCheck(end($history_bound)===[$history],'history binds its own exact apartats URL');
    historyRejects(fn()=>IntranetDiscountSectionAccess::actor(true),403,'history READ cannot authorize validation');
    $setUser(['2']);
    historyCheck(IntranetDiscountSectionAccess::actor(true)[0]==='history-fixture','validation permission remains functional');
    historyRejects(fn()=>IntranetDiscountHistoryAccess::actor(true),403,'validation READ cannot authorize history');
    $setUser(['4']);
    historyRejects(fn()=>IntranetDiscountHistoryAccess::actor(true),403,'parent group permissions do not grant history');
    $setUser(['3']);
    historyRejects(fn()=>IntranetDiscountSectionAccess::authorizeRoute($user(['3']),'WRITE',$history),403,'history never offers WRITE');
    historyRejects(fn()=>IntranetDiscountSectionAccess::authorizeRoute($user(['3']),'READ','/unrelated/'),403,'route allowlist cannot be widened by caller');
    historyRejects(fn()=>UC116DiscountSummaryAccess::actor(true,$validation),403,'old summary route no longer grants history access');
    historyCheck(UC116DiscountSummaryAccess::actor(true,$history)[1]===['3'],'summary accepts new independent history route');
    $history_db->exec("UPDATE apartats SET ROLS_VISUALITZAR='72' WHERE URL='".$history."'");
    $setUser(['72']);
    historyCheck(IntranetDiscountHistoryAccess::actor(true)[1]===['72'],'legacy menu-excluded role follows actual history ACL');
    $history_db->exec("UPDATE apartats SET ROLS_VISUALITZAR='3' WHERE URL='".$history."'");
    historyRejects(fn()=>IntranetDiscountHistoryAccess::actor(true),403,'history ACL revocation is effective immediately');
    $setUser(['3']);
    $policyInsert->execute([$history,'3','']);
    historyRejects(fn()=>IntranetDiscountHistoryAccess::actor(true),403,'duplicate history route policy fails closed');
    $history_db->exec('DELETE FROM apartats WHERE rowid=(SELECT MAX(rowid) FROM apartats)');
    $csrf=UC116DiscountSummaryAccess::csrfToken();
    historyCheck(strlen($csrf)===64,'history uses canonical summary CSRF');
    $_SESSION['dev_csrf']=str_repeat('b',64);
    $runEndpoint=static function(array $post,array $server=[]) use($temp): array {
        $_POST=$post;$_SERVER=array_replace(['REQUEST_METHOD'=>'POST','HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest'],$server);
        http_response_code(200);ob_start();include $temp.'/app/ajax/alumnes/uc116ResumDescompte.php';
        return [http_response_code(),json_decode((string)ob_get_clean(),true)];
    };
    [$code,$payload]=$runEndpoint(['action'=>'history','csrf'=>$csrf]);
    historyCheck($code===200&&$payload['result']['entries'][0]['id_insc']===41,'history READ can execute paginated endpoint');
    historyCheck(end($history_reads)===['history',2147483647],'existing bounded reader receives the initial cursor');
    $before=$history_web_opens;
    $setUser(['2']);
    [$code]=$runEndpoint(['action'=>'history','csrf'=>$csrf]);
    historyCheck($code===403&&$history_web_opens===$before,'validation-only actor is denied before WEB read');
    [$code]=$runEndpoint(['action'=>'detail','id_insc'=>'41','csrf'=>$csrf]);
    historyCheck($code===403&&$history_web_opens===$before,'detail fallback cannot use old validation permission');
    $setUser(['5']);
    [$code]=$runEndpoint(['action'=>'detail','id_insc'=>'41','csrf'=>$csrf]);
    historyCheck($code===200,'Consulta alumne keeps independent detail access');
    [$code]=$runEndpoint(['action'=>'search_document','document'=>'FIXTURE','csrf'=>$csrf]);
    historyCheck($code===200,'Consulta alumne keeps its scoped document search');
    $before=$history_web_opens;
    [$code]=$runEndpoint(['action'=>'history','csrf'=>$csrf]);
    historyCheck($code===403&&$history_web_opens===$before,'student consultation does not grant historical enumeration');
    $setUser(['3']);
    [$code]=$runEndpoint(['action'=>'search_document','document'=>'FIXTURE','csrf'=>$csrf]);
    historyCheck($code===403&&$history_web_opens===$before,'history cannot search students by identity document');
    [$code]=$runEndpoint(['action'=>'history','csrf'=>str_repeat('f',64)]);
    historyCheck($code===403&&$history_web_opens===$before,'bad CSRF rejected before WEB read');
    $history_session_rechecked=false;
    [$code]=$runEndpoint(['action'=>'history','csrf'=>$csrf]);
    historyCheck($code===401&&$history_web_opens===$before,'failed credential recheck rejected before WEB read');
    $history_session_rechecked=true;
    [$code]=$runEndpoint(['action'=>'history','csrf'=>$csrf],['REQUEST_METHOD'=>'GET']);
    historyCheck($code===405&&$history_web_opens===$before,'history endpoint rejects GET');
    [$code]=$runEndpoint(['action'=>'history','csrf'=>$csrf],['HTTP_X_REQUESTED_WITH'=>'']);
    historyCheck($code===403&&$history_web_opens===$before,'XHR marker required');
    [$code]=$runEndpoint(['action'=>'resolve','csrf'=>$csrf]);
    historyCheck($code===422&&$history_web_opens===$before,'history endpoint offers no resolution action');
    historyCheck($history_web_opens===$history_web_closes,'all WEB connections close');

    $_SERVER=['REQUEST_METHOD'=>'GET'];http_response_code(200);
    ob_start();include $temp.'/app/pages/dades-historic-validacio-descomptes.php';$html=(string)ob_get_clean();
    historyCheck(http_response_code()===200&&$history_shell_route===$history,'history page supplies exact route to shared DEV shell');
    historyCheck($history_assets['summary']===true&&$history_assets['csrf_summary']===$csrf
        &&!$history_assets['usoc']&&!$history_assets['novice'],'history loads read-only assets and CSRF');
    historyCheck(str_contains($html,'id="uc116-historic-list"')&&!str_contains($html,'uc111-secretaria')
        &&!str_contains($html,'uc019-decisio'),'history page contains only the relocated consultation');
    $setUser(['2']);http_response_code(200);
    ob_start();include $temp.'/app/pages/dades-historic-validacio-descomptes.php';$html=(string)ob_get_clean();
    historyCheck(http_response_code()===403&&!str_contains($html,'uc116-historic-list'),'page also denies validation-only actor');
    http_response_code(200);$_SERVER=['REQUEST_METHOD'=>'GET'];$_GET=['next'=>'https://untrusted.invalid/'];
    ob_start();include $temp.'/app/pages/alumnes-descomptes-historics.php';$html=(string)ob_get_clean();
    historyCheck(http_response_code()===302&&$html==='','old history entry only redirects without rendering data');
    $_SERVER=['REQUEST_METHOD'=>'POST'];http_response_code(200);
    ob_start();include $temp.'/app/pages/alumnes-descomptes-historics.php';ob_end_clean();
    historyCheck(http_response_code()===405,'old alias does not redirect a POST operation');

    require $temp.'/app/IntranetPublicBoundary.php';
    $gateway=$temp.'/public/dades-historic-validacio-descomptes.php';
    $request=['SCRIPT_FILENAME'=>$gateway,'DOCUMENT_ROOT'=>$temp.'/public',
        'HTTP_HOST'=>'intranet-dev.prisma.cat','REQUEST_URI'=>$history,'HTTPS'=>'on'];
    historyCheck(IntranetPublicBoundary::inspect($request,$gateway)===null,'canonical history route passes public boundary');
    $request['REQUEST_URI']=rtrim($history,'/');
    historyCheck(IntranetPublicBoundary::inspect($request,$gateway)===null,'trailing slash variant passes public boundary');
    $request['REQUEST_URI']=$validation;
    historyCheck(IntranetPublicBoundary::inspect($request,$gateway)==='PATH_ONLY','history gateway cannot impersonate validation route');
    $request['REQUEST_URI']=$history;$request['HTTP_HOST']='intranet.prisma.cat';
    historyCheck(IntranetPublicBoundary::inspect($request,$gateway)==='HOST_ONLY','history route remains DEV host bound');
    historyCheck($history_acl_opens===$history_acl_closes,'all ACL connections close');
} finally {
    if (session_status()===PHP_SESSION_ACTIVE) { session_destroy(); session_write_close(); }
    session_save_path($oldSessionPath);
    ini_set('error_log', (string) $oldErrorLog);
    $oldMode===false?putenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED'):
        putenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED='.$oldMode);
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $entry) $entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($temp);
}
echo 'PASS '.$passed." history route/ACL/CSRF/page assertions (synthetic SQLite and IO; no MySQL or live services)\n";
