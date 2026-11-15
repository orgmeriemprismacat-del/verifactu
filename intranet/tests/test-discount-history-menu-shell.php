<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

/**
 * Actual menu, shell, page and ACL implementations; isolated SQLite and
 * credential bootstrap. No MySQL, browser, private config or business writes.
 * Optional INTRA_DISCOUNT_TEST_SOURCE supports a focused external workcopy.
 */
$source = getenv('INTRA_DISCOUNT_TEST_SOURCE') ?: dirname(__DIR__);
$temp = sys_get_temp_dir() . '/discount-menu-shell-' . bin2hex(random_bytes(8));
$passed = 0;
$check = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
};
$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path)) {
        foreach (array_diff(scandir($path), ['.','..']) as $name) $remove($path . '/' . $name);
        rmdir($path);
    } elseif (is_file($path)) unlink($path);
};
try {
    foreach (['app/inc','app/ajax','app/pages','public/css','public/js','public/assets/css','sessions'] as $directory) {
        mkdir($temp . '/' . $directory, 0700, true);
    }
    foreach (['Text','Usuari','SifAuthenticatedActor','LegacyMenuRoleVisibility',
        'LegacyInvoiceReadAuthorization','IntranetHomeTopic','IntranetProfileImages',
        'IntranetAccessManagerPolicy','IntranetAccessManagerRoute','IntranetDevHome',
        'IntranetDevAccess','IntranetDevAllowedAccount','IntranetRuntimeEnvironment',
        'IntranetErrorPage',
        'IntranetDiscountSectionAccess','IntranetDiscountHistoryAccess','UC116DiscountSummaryAccess',
        'DiscountValidationQueueReader','UC116SecretaryAccess','UC020bSecretaryEvidenceGate',
        'DiscountValidationAvailability','NoviceSecretaryRuntimeGate','UC019SecretaryAccess',
        'IntranetDiscountValidationView','IntranetDiscountValidationAlternativeView'] as $class) {
        if (!copy($source . '/app/' . $class . '.php', $temp . '/app/' . $class . '.php')) {
            throw new RuntimeException('Missing production dependency ' . $class);
        }
    }
    foreach (['app/ajax/menu.php','app/pages/alumnes-validar-descomptes.php',
        'app/pages/alumnes-validar-descomptes-alternatiu.php',
        'app/pages/dades-historic-validacio-descomptes.php',
        'public/css/table.css','public/css/table-responsive.css','public/css/alumnes-validar-descomptes.css',
        'public/css/validar-descomptes-taules.css','public/css/validar-descomptes.css',
        'public/css/validar-descomptes-alternatiu.css',
        'public/js/validar-descomptes-taules.js','public/js/uc116-descompte-consulta.js'] as $file) {
        if (!copy($source . '/' . $file, $temp . '/' . $file)) throw new RuntimeException('Missing source ' . $file);
    }
    // These unchanged chrome assets are IO fixtures. The focused workcopy may
    // omit them; the test checks their selection, not their CSS implementation.
    foreach (['public/css/intra-dev-access.css','public/assets/css/general.min.css',
        'public/assets/css/home-topics.css','public/css/perfil-info.css'] as $file) {
        file_put_contents($temp . '/' . $file, '/* isolated shell asset fixture */');
    }
    file_put_contents($temp . '/app/inc/comprovarSessio.php', <<<'PHP'
<?php
$configOk = $GLOBALS['fixture']['authenticated'] ?? true;
PHP);
    file_put_contents($temp . '/app/ConnexioIntranet.php', <<<'PHP'
<?php
final class MenuFixtureMysqli extends mysqli { public function __construct() {} }
final class MenuFixtureMetadata {
    public function __construct(private array $names) {}
    public function fetch_fields(): array { return array_map(static fn(string $name): object => (object)['name'=>$name],$this->names); }
    public function free(): void {}
}
final class MenuFixtureStatement {
    public int $num_rows = 0;
    private array $params = [], $outputs = [], $rows = [], $names = [];
    public function __construct(private PDOStatement $statement, private string $sql) {}
    public function bind_param(string $types, mixed &...$params): bool { $this->params =& $params; return true; }
    public function execute(): bool {
        $GLOBALS['query_trace'][]=['sql'=>$this->sql,'params'=>$this->params];
        $this->statement->execute($this->params);
        for ($i=0;$i<$this->statement->columnCount();++$i) $this->names[]=$this->statement->getColumnMeta($i)['name'];
        $this->rows=$this->statement->fetchAll(PDO::FETCH_NUM);$this->num_rows=count($this->rows);return true;
    }
    public function store_result(): bool { return true; }
    public function result_metadata(): MenuFixtureMetadata { return new MenuFixtureMetadata($this->names); }
    public function bind_result(mixed &...$outputs): bool { $this->outputs =& $outputs; return true; }
    public function fetch(): ?bool {
        $row=array_shift($this->rows);if (!is_array($row)) return null;
        foreach($row as $index=>$value) $this->outputs[$index]=$value;return true;
    }
}
final class ConnexioIntranet {
    public ?mysqli $connexio = null;
    public function connectarBD(): void { $this->connexio=new MenuFixtureMysqli(); }
    public function prepare(string $sql): MenuFixtureStatement {
        if (!str_starts_with($sql,'SELECT ') || preg_match('/\b(UPDATE|INSERT|DELETE|OUTFILE)\b/i',$sql)) {
            throw new LogicException('Fixture forbids mutations');
        }
        return new MenuFixtureStatement($GLOBALS['fixture_db']->prepare(str_replace('BINARY ','',$sql)),$sql);
    }
    public function closeStmt(): void {}
    public function desconectarBD(): void { $this->connexio=null; }
}
PHP);
    file_put_contents($temp . '/request.php', <<<'PHP'
<?php
declare(strict_types=1);
$fixture=json_decode(file_get_contents('php://stdin'),true,32,JSON_THROW_ON_ERROR);
$query_trace=[];
ini_set('error_log',__DIR__.'/expected-denials.log');
ini_set('session.save_path',__DIR__.'/sessions');
session_start();
ob_start();
register_shutdown_function(static function():void {
    $body=(string)ob_get_clean();
    if(session_status()===PHP_SESSION_ACTIVE) session_destroy();
    echo json_encode(['status'=>http_response_code()?:200,'body'=>$body,'queries'=>$GLOBALS['query_trace']],
        JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
});
putenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED');
foreach(['SIF_ENV'=>'development','SIF_UC116_SECRETARY_DEV_ENABLED'=>'1',
    'SIF_UC020B_SECRETARIA_DEV_ENABLED'=>'1','SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED'=>'1'] as $key=>$value) putenv($key.'='.$value);
$fixture_db=new PDO('sqlite::memory:');
$fixture_db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$fixture_db->sqliteCreateFunction('CONCAT',static fn(...$parts):string=>implode('',$parts));
$fixture_db->sqliteCreateFunction('LOCATE',static function(string $needle,string $haystack):int {
    $position=strpos($haystack,$needle);return $position===false?0:$position+1;
});
$fixture_db->exec('CREATE TABLE apartats (ID INTEGER PRIMARY KEY, ICONA TEXT, NOM TEXT, NIVELL INTEGER, URL TEXT COLLATE BINARY, ID_NIVELL_PARE INTEGER, ROLS_VISUALITZAR TEXT, ROLS_EDITAR TEXT, ORDRE INTEGER)');
$fixture_db->exec('CREATE TABLE rols (ID INTEGER PRIMARY KEY, ROL TEXT)');
$fixture_db->exec('CREATE TABLE usuaris (USUARI TEXT, NOM TEXT, COGNOMS TEXT, DEPARTAMENT TEXT, IMG_PERFIL TEXT)');
$fixture_db->exec("INSERT INTO usuaris VALUES ('menu-fixture','Persona','Sintètica','Fixture',NULL)");
$insert=$fixture_db->prepare('INSERT INTO apartats VALUES (?,?,?,?,?,?,?,?,?)');
foreach($fixture['sections'] as $row) $insert->execute($row);
foreach([2,3,4,72] as $role) $fixture_db->exec("INSERT INTO rols VALUES (".$role.",'FIXTURE_".$role."')");
require __DIR__.'/app/Text.php';require __DIR__.'/app/Usuari.php';require __DIR__.'/app/ConnexioIntranet.php';
$user=new Usuari();$user->setUsuari('menu-fixture');$user->setMenuExt(1);
(new ReflectionProperty(Usuari::class,'rols'))->setValue($user,$fixture['roles']??['72']);
$_SESSION['usuari']=serialize($user);$_SESSION['dev_csrf']=str_repeat('a',64);
$_GET=$fixture['get']??[];$_POST=[];
$_SERVER=array_replace(['REQUEST_METHOD'=>'GET','HTTP_HOST'=>'intranet-dev.prisma.cat',
    'REQUEST_URI'=>'/ajax/menu.php','HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest'], $fixture['server']??[]);
try {
    if($fixture['mode']==='menu') require __DIR__.'/app/ajax/menu.php';
    elseif($fixture['mode']==='page') {
        require __DIR__.'/app/pages/'.($fixture['history']?'dades-historic-validacio-descomptes.php':
            (!empty($fixture['alternative'])?'alumnes-validar-descomptes-alternatiu.php':'alumnes-validar-descomptes.php'));
    } elseif($fixture['mode']==='acl') {
        require __DIR__.'/app/LegacyInvoiceReadAuthorization.php';
        LegacyInvoiceReadAuthorization::assertCanView($user,$fixture['route']);echo 'GRANTED';
    } else {
        require __DIR__.'/app/IntranetDevHome.php';$db=new ConnexioIntranet();$db->connectarBD();
        echo IntranetDevHome::render($db,$user,'','',null,$fixture['page']??null);$db->desconectarBD();
    }
} catch(Throwable $error) {
    http_response_code(in_array((int)$error->getCode(),[400,401,403,404,405,503],true)?(int)$error->getCode():503);
    echo 'FIXTURE_EXCEPTION:'.$error->getMessage();
}
PHP);
    $history='/dades/historic/validacio-descomptes/';$validation='/alumnes/validar-descomptes/';
    $alternative='/alumnes/validar-descomptes-alternatiu/';
    $sections=[
        [10,'<i class="material-icons">folder</i>','Dades',1,'/dades/',0,'4','4',1],
        [11,'<i class="material-icons">history</i>','Històric',2,'/dades/historic/',10,'4','4',1],
        [12,'<i class="material-icons">history</i>','Validació de descomptes',3,$history,11,'72','72',1],
        [20,'<i class="material-icons">school</i>','Alumnes',1,'/alumnes/',0,'4','4',2],
        [21,'<i class="material-icons">folder</i>','Validar descomptes',2,$validation,20,'2','2',1],
        [30,'<i class="material-icons">folder</i>','Secció aliena',1,'/unrelated/',0,'72','72',3],
    ];
    $base=['mode'=>'home','sections'=>$sections,'roles'=>['72'],
        'page'=>['route'=>$history,'content'=>'<section id="history-fixture">History content</section>']];
    $run=static function(array $fixture)use($temp):array {
        $environment=[];
        foreach(['LD_LIBRARY_PATH','PHPRC','PHP_INI_SCAN_DIR'] as $key) if(getenv($key)!==false) $environment[$key]=getenv($key);
        $process=proc_open([PHP_BINARY,$temp.'/request.php'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,$temp,$environment);
        if(!is_resource($process)) throw new RuntimeException('Cannot start fixture');
        fwrite($pipes[0],json_encode($fixture,JSON_THROW_ON_ERROR));fclose($pipes[0]);
        $stdout=stream_get_contents($pipes[1]);fclose($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);
        $exit=proc_close($process);
        if($exit!==0 || $stderr!=='') throw new RuntimeException('Fixture process failed: '.$stderr.' '.$stdout);
        return json_decode($stdout,true,32,JSON_THROW_ON_ERROR);
    };
    $document=static function(string $html):DOMXPath {
        $dom=new DOMDocument();$previous=libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($previous);
        return new DOMXPath($dom);
    };

    $result=$run($base);$xpath=$document($result['body']);
    $check($result['status']===200,'history role 72 can render its own authorized page without parent READ');
    $check($xpath->query('//details[summary/span[text()="Dades"]]/ul/li/details[summary/span[text()="Històric"]]//a[@href="'.$history.'"]')->length===1,
        'shared shell keeps history leaf under Dades then Històric');
    $check($xpath->query('//a[@href="/dades/" or @href="/dades/historic/" or @href="/?apartat=10" or @href="/?apartat=11"]')->length===0,
        'structural ancestor labels do not expose parent navigation');
    $check(!str_contains($result['body'],'Secció aliena')&&!str_contains($result['body'],'href="'.$validation.'"')
        &&!str_contains($result['body'],'href="'.$alternative.'"'),
        'role 72 exception stays scoped to explicitly allowed history and validation leaves');
    $check($xpath->query('//header/h1[text()="Històric de validació de descomptes"]')->length===1,
        'history shell has its separate page title');
    foreach([10,11] as $parent) {
        $fixture=$base;unset($fixture['page']);$fixture['get']=['apartat'=>(string)$parent];
        $check($run($fixture)['status']===403,'structural parent ID '.$parent.' does not grant a screen');
    }
    foreach(['/dades/','/dades/historic/'] as $route) {
        $fixture=$base;$fixture['mode']='acl';$fixture['route']=$route;
        $check($run($fixture)['status']===403,'canonical direct parent ACL still denies '.$route);
    }
    $fixture=$base;$fixture['roles']=['4'];
    $check($run($fixture)['status']===403,'parent READ does not grant the history leaf');
    $fixture=$base;$fixture['roles']=['2'];
    $check($run($fixture)['status']===403,'validation READ does not grant the history leaf');
    $fixture=$base;$fixture['sections'][2][6]='3';
    $check($run($fixture)['status']===403,'revoked history READ immediately removes shell access');

    $fixture=$base;$fixture['mode']='menu';$fixture['get']=['action'=>'nav','url'=>$history];
    $result=$run($fixture);$xpath=$document($result['body']);
    $check($result['status']===200&&$xpath->query('//a[@href="#item10"]/p[text()="Dades"]')->length===1
        &&$xpath->query('//div[@id="item10"]//a[@href="#item11"]/p[text()="Històric"]')->length===1
        &&$xpath->query('//div[@id="item11"]//a[@href="'.$history.'"]')->length===1,
        'AJAX legacy menu preserves the same Dades/Històric hierarchy for role 72');
    $check(!str_contains($result['body'],'href="/dades/"')&&!str_contains($result['body'],'href="/dades/historic/"')
        &&!str_contains($result['body'],'Secció aliena'),'AJAX structural groups expose no parent href or unrelated role exception');
    foreach(['/dades/','/dades/historic/'] as $route) {
        $fixture['get']=['action'=>'roles_edit','url'=>$route];
        $check($run($fixture)['status']===403,'AJAX structural group cannot obtain edit hints '.$route);
    }
    $fixture['get']=['action'=>'roles_edit','url'=>$history];$result=$run($fixture);
    $check($result['status']===200&&$result['body']==='','history exposes no WRITE hint even with legacy WRITE ACL');
    $fixture['get']=['action'=>'roles_user','url'=>$history];
    $check($run($fixture)['body']==='72','role 72 retained for history role hint');
    $fixture['get']=['action'=>'roles_user','url'=>'/unrelated/'];
    $check($run($fixture)['body']==='','role 72 exception does not spread to unrelated role hints');

    $fixture=$base;$fixture['sections'][4][6]='72';$fixture['sections'][4][7]='72';
    $fixture['page']=['route'=>$validation,'content'=>'<section id="validation-fixture">Pending content</section>'];
    $result=$run($fixture);$xpath=$document($result['body']);
    $check($result['status']===200&&$xpath->query('//a[@href="'.$validation.'"]')->length===1,
        'role 72 can reach validation when its own READ is assigned and Alumnes lacks READ');
    $check($xpath->query('//a[@href="'.$alternative.'"]')->length===1,
        'alternative shell navigation derives from the same canonical visible validation apartat');
    $check($xpath->query('//a[@href="'.$validation.'"]/i[text()="fact_check"]')->length===1
        &&$xpath->query('//a[@href="'.$history.'"]/i[text()="history"]')->length===1,'validation and history keep distinct navigation icons');
    $fixture['mode']='menu';$fixture['get']=['action'=>'nav','url'=>$validation];
    $result=$run($fixture);$xpath=$document($result['body']);
    $check($result['status']===200&&$xpath->query('//a[@href="'.$validation.'"]/i[text()="fact_check"]')->length===1,
        'AJAX menu also retains explicitly assigned validation role 72 without parent READ');
    $check($xpath->query('//a[@href="'.$alternative.'"]')->length===1,
        'AJAX menu adds one functional alternative beside the canonical validation entry');
    $fixture['get']=['action'=>'roles_edit','url'=>$validation];
    $result=$run($fixture);
    $check($result['status']===200&&$result['body']==='72','validation WRITE role 72 hint follows its exact current ACL');
    $fixture['get']=['action'=>'roles_edit','url'=>$alternative];$result=$run($fixture);
    $check($result['status']===200&&$result['body']==='72',
        'alternative WRITE hint reuses canonical READ and WRITE permission');
    $check(count(array_filter($result['queries'], static fn(array $q):bool=>in_array($alternative,$q['params'],true)))===0,
        'alternative hint never queries an independent alternate ACL');

    $fixture=$base;$fixture['mode']='page';$fixture['history']=true;
    $result=$run($fixture);$xpath=$document($result['body']);
    $check($result['status']===200&&$xpath->query('//title[text()="Històric de validació de descomptes | Intranet DEV"]')->length===1,
        'actual history controller and full shared shell render successfully');
    $check($xpath->query('//*[@id="uc116-historic-list"]')->length===1
        &&$xpath->query('//*[@id="inscripcions" or @id="inscripcions_recent_titulat"]')->length===0,
        'history page contains consultation and no pending validation tables');
    $check($xpath->query('//script[starts-with(@src,"/js/uc116-descompte-consulta.js?")]')->length===1
        &&$xpath->query('//script[contains(@src,"validar-descomptes-taules") or contains(@src,"uc019-secretaria") or contains(@src,"uc111-secretaria")]')->length===0,
        'history has only its own read controller beyond common shell');
    $check($xpath->query('//link[starts-with(@href,"/css/validar-descomptes.css?")]')->length===1
        &&$xpath->query('//link[contains(@href,"validar-descomptes-taules") or contains(@href,"/css/forms.min.css")]')->length===0,
        'history CSS excludes validation tables and global form overrides');
    $check($xpath->query('//body[@data-uc019-can-write="0"]')->length===1
        &&$xpath->query('//meta[@name="csrf-token-uc116-discount-summary" and string-length(@content)=64]')->length===1,
        'history remains read-only with its own populated summary token');

    $fixture=$base;$fixture['mode']='page';$fixture['history']=false;$fixture['roles']=['2'];
    $result=$run($fixture);$xpath=$document($result['body']);
    $check($result['status']===200&&$xpath->query('//title[contains(text(),"descomptes | Intranet DEV")]')->length===1,
        'actual validation controller and full shell render successfully');
    $heading=$xpath->query('//header/h1')->item(0)?->textContent;
    $check(is_string($heading)&&$xpath->query('//title')->item(0)?->textContent===$heading.' | Intranet DEV',
        'validation browser title and shell heading are consistent');
    $check($xpath->query('//*[@id="inscripcions_recent_titulat"]')->length===1
        &&$xpath->query('//*[@id="inscripcions"]')->length===1&&$xpath->query('//*[@id="uc116-historic-list"]')->length===0,
        'validation page contains the original two queues and no history content');
    $check($xpath->query('//script[starts-with(@src,"/js/validar-descomptes-taules.js?")]')->length===1
        &&$xpath->query('//script[contains(@src,"uc116-descompte-consulta") or contains(@src,"uc019-secretaria") or contains(@src,"uc111-secretaria")]')->length===0,
        'validation has the table controller without historical or retired console controllers');
    foreach(['table.css','table-responsive.css','alumnes-validar-descomptes.css','validar-descomptes-taules.css'] as $file) {
        $check($xpath->query('//link[starts-with(@href,"/css/'.$file.'?")]')->length===1,'validation loads scoped asset '.$file);
    }
    $check($xpath->query('//link[contains(@href,"/css/forms.min.css") or contains(@href,"/css/modals.min.css") or starts-with(@href,"/css/validar-descomptes.css?")]')->length===0,
        'validation avoids unrelated form/modal/console styles');
    $check($xpath->query('//meta[@name="csrf-token-validation-pending" and string-length(@content)=64]')->length===1
        &&$xpath->query('//meta[@name="csrf-token-uc116-discount-summary" and @content=""]')->length===1,
        'validation gets pending CSRF and no historical consultation token');
    $readonly=$fixture;$readonly['sections'][4][7]='';
    $result=$run($readonly);$xpath=$document($result['body']);
    $check($result['status']===200&&$xpath->query('//body[@data-uc019-can-write="0"]')->length===1
        &&$xpath->query('//*[@id="validar-descomptes" and @data-can-write="0"]')->length===1,
        'validation READ-only still renders original tables without advertising WRITE');
    $check($xpath->query('//link[contains(@href,"validar-descomptes-alternatiu.css")]')->length===0,
        'original presentation does not load alternative CSS');
    $queryLayout=$fixture;$queryLayout['get']=['layout'=>'alternative'];
    $result=$run($queryLayout);$xpath=$document($result['body']);
    $check($result['status']===200&&$xpath->query('//*[@id="validar-descomptes" and @data-layout="original"]')->length===1,
        'URL parameters cannot turn original controller into a different presentation');

    $alt=$fixture;$alt['alternative']=true;
    $result=$run($alt);$xpath=$document($result['body']);
    $check($result['status']===200&&$xpath->query('//*[@id="validar-descomptes" and @data-layout="alternative"]')->length===1,
        'actual alternative controller shares canonical auth and renders alternative markup');
    $check($xpath->query('//title[text()="Validar descomptes · alternativa | Intranet DEV"]')->length===1
        &&$xpath->query('//header/h1[text()="Validar descomptes · alternativa"]')->length===1,
        'alternative title is consistent in browser and shared shell');
    $check($xpath->query('//aside//a[@href="'.$alternative.'" and @aria-current="page"]')->length===1
        &&$xpath->query('//aside//a[@href="'.$validation.'" and @aria-current="page"]')->length===0,
        'alternative is independently selected in shared navigation');
    $check($xpath->query('//*[@data-validation-kind="novices"]')->length===1
        &&$xpath->query('//*[@data-validation-kind="discounts"]')->length===1
        &&$xpath->query('//*[@id="uc116-historic-list"]')->length===0,
        'alternative contains the same two live queues and keeps history separate');
    $headers=array_map(static fn(DOMNode $node):string=>$node->textContent,
        iterator_to_array($xpath->query('//*[@data-validation-kind="novices"]//th')));
    $check($headers===['ID','Alumne/a','Curs','Descompte','Justificant','Validar','Acció'],
        'alternative exposes the agreed seven columns without changing original columns');
    $check($xpath->query('//script[starts-with(@src,"/js/validar-descomptes-taules.js?")]')->length===1
        &&$xpath->query('//script[contains(@src,"alternatiu")]')->length===0,
        'both presentations share exactly one operational controller');
    $check($xpath->query('//link[starts-with(@href,"/css/validar-descomptes-alternatiu.css?")]')->length===1,
        'alternative styles are selected and cache-versioned only in alternative');
    foreach(['pending','lookup','evidence'] as $purpose) {
        $check($xpath->query('//meta[@name="csrf-token-validation-'.$purpose.'" and string-length(@content)=64]')->length===1,
            'alternative has shared session CSRF for '.$purpose);
    }
    $readonly['alternative']=true;$result=$run($readonly);$xpath=$document($result['body']);
    $check($result['status']===200&&$xpath->query('//*[@id="validar-descomptes" and @data-layout="alternative" and @data-can-write="0"]')->length===1,
        'alternative respects canonical READ-only mode');
    $alt['roles']=['72'];
    $check($run($alt)['status']===403,'alternative denies history-only roles');
    $alt['roles']=['2'];$alt['sections'][4][6]='3';
    $check($run($alt)['status']===403,'revoking canonical READ immediately denies alternative page');
    $alt['sections'][]=[31,'<i class="material-icons">view_agenda</i>','Forged alternate ACL',1,$alternative,0,'2','2',4];
    $check($run($alt)['status']===403,'independent alternate ACL cannot bypass canonical READ revocation');
    $alt['mode']='menu';$alt['get']=['action'=>'nav','url'=>$alternative];$result=$run($alt);
    $check(!str_contains($result['body'],'href="'.$alternative.'"'),
        'menu also refuses alternate navigation from an independent alternate ACL');
    $alt=$fixture;$alt['alternative']=true;$alt['authenticated']=false;
    $check($run($alt)['status']===401,'alternative controller rejects an unverified session');
    $alt['authenticated']=true;$alt['server']=['REQUEST_METHOD'=>'POST'];
    $check($run($alt)['status']===405,'alternative remains GET-only and never becomes a mutation endpoint');
    $fixture['roles']=['72'];
    $check($run($fixture)['status']===403,'history-only role cannot render actual validation page');
    $fixture['history']=true;$fixture['roles']=['2'];
    $check($run($fixture)['status']===403,'validation-only role cannot render actual history page');
    echo "PASS {$passed} history/menu/shell/page assertions (synthetic SQLite and bootstrap; no live services)\n";
} finally { if (is_dir($temp)) $remove($temp); }
