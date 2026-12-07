<?php
declare(strict_types=1);
/** Destructive fixtures ONLY: isolated Docker host and three fixed test schemas.
 * Production code is copied unchanged; only the legacy login bootstrap is
 * replaced with a clearly synthetic session/role source in the temporary tree.
 */
if (PHP_SAPI !== 'cli' || getenv('UC130_FULLSTACK_TEST') !== '1'
    || getenv('UC130_MYSQL_HOST') !== 'uc130-test-mysql') {
    fwrite(STDERR, "Explicit isolated UC130 full-stack fixture required.\n"); exit(2);
}
$repo = dirname(__DIR__, 2);
$temporary = $argv[1] ?? '';
if (!str_starts_with($temporary, '/fixture') || str_contains($temporary, '..')) throw new RuntimeException('Fixture directory required');
$operation = $argv[2] ?? 'setup';
$password = getenv('UC130_MYSQL_PASSWORD');
$root = new PDO('mysql:host=uc130-test-mysql;charset=utf8mb4', 'root', $password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if (!str_starts_with($root->getAttribute(PDO::ATTR_SERVER_VERSION), '8.')) throw new RuntimeException('MySQL8 fixture required');
$connect = static fn(string $name): PDO => new PDO('mysql:host=uc130-test-mysql;dbname='.$name.';charset=utf8mb4','root',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$seed = static function(PDO $db,string $table,array $values): void {
    foreach ($db->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        if (array_key_exists($column['Field'],$values) || $column['Null']==='YES' || $column['Default']!==null || str_contains($column['Extra'],'auto_increment')) continue;
        $type=$column['Type'];
        $values[$column['Field']]=preg_match('/int|decimal|float|double/',$type)?0:(preg_match('/timestamp|datetime/',$type)?'2026-01-01 00:00:00':(preg_match('/date/',$type)?'2026-01-01':'x'));
    }
    $fields=array_keys($values);
    $db->prepare('INSERT INTO `'.$table.'` (`'.implode('`,`',$fields).'`) VALUES ('.implode(',',array_fill(0,count($fields),'?')).')')->execute(array_values($values));
};
if ($operation === 'cleanup') {
    foreach (['uc130_test','uc130_web_test','uc130_sif_test'] as $name) $root->exec('DROP DATABASE IF EXISTS '.$name);
    exit;
}
if ($operation === 'receipt') {
    $s=$connect('uc130_sif_test'); $s->beginTransaction();
    $seed($s,'factura',['UUID_FACTURA'=>'00000000-0000-4000-a000-000000000101','IDEMPOTENCY_KEY'=>'fullstack-invoice','TIPUS_SERIE'=>'A','ANY_FACT'=>2026,'NUM_SEQ'=>1,'NUM_VISIBLE'=>'FULLSTACK-1','BILLING_NOM_RAO'=>'Synthetic company','BILLING_NIF_CIF'=>'B00000001','TOTAL'=>'100.00']);
    $seed($s,'fact_rels',['UUID_FACTURA'=>'00000000-0000-4000-a000-000000000101','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>1]);
    $seed($s,'payment_transaction',['UUID_PAYMENT'=>'00000000-0000-4000-a000-000000000102','IDEMPOTENCY_KEY'=>'fullstack-receipt','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'MANUAL','SOURCE_CHANNEL'=>'FIXTURE','IMPORT'=>'0.01','DATA_MOVIMENT'=>'2026-10-24 00:00:00','PAYLOAD_HASH'=>str_repeat('a',64),'ESTAT'=>'CONFIRMED','IDPAG'=>10]);
    $seed($s,'payment_allocation',['UUID_PAYMENT'=>'00000000-0000-4000-a000-000000000102','UUID_FACTURA'=>'00000000-0000-4000-a000-000000000101','IMPORT_ASSIGNAT'=>'0.01']);
    $s->commit(); echo "synthetic first receipt inserted\n"; exit;
}
if ($operation === 'revoke' || $operation === 'restore') {
    $connect('uc130_test')->prepare('UPDATE rols SET ROL=? WHERE ID=73')->execute([$operation==='revoke'?'Facturació':'Secretaria']); exit;
}
if($operation==='revoke_assignment'||$operation==='restore_assignment') {
    $connect('uc130_test')->prepare('UPDATE usuaris SET ROLS=? WHERE USUARI=?')->execute([
        $operation==='revoke_assignment'?'':'73','fullstack-staff']);exit;
}
if ($operation === 'report') {
    $i=$connect('uc130_test'); $s=$connect('uc130_sif_test'); $id=$argv[3]??'';
    $group=$i->prepare('SELECT * FROM uc130_commercial_group WHERE group_id=?');$group->execute([$id]);
    $lines=$i->prepare('SELECT enrollment_id,commercial_version,commercial_cents FROM uc130_commercial_line WHERE group_id=? ORDER BY commercial_version,enrollment_id');$lines->execute([$id]);
    echo json_encode(['group'=>$group->fetch(PDO::FETCH_ASSOC),'lines'=>$lines->fetchAll(PDO::FETCH_ASSOC),
        'groups'=>(int)$i->query('SELECT COUNT(*) FROM uc130_commercial_group')->fetchColumn(),
        'active_members'=>(int)$i->query('SELECT COUNT(*) FROM uc130_membership WHERE ended_at IS NULL')->fetchColumn(),
        'invoices'=>(int)$s->query('SELECT COUNT(*) FROM factura')->fetchColumn(),
        'payments'=>(int)$s->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn(),
        'php'=>PHP_VERSION,'mysql'=>$i->getAttribute(PDO::ATTR_SERVER_VERSION)],JSON_THROW_ON_ERROR); exit;
}
if ($operation !== 'setup') throw new RuntimeException('Unknown fixture operation');
foreach (['uc130_test','uc130_web_test','uc130_sif_test'] as $name) {
    $root->exec('DROP DATABASE IF EXISTS '.$name);
    $root->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}
$i=$connect('uc130_test');$w=$connect('uc130_web_test');$s=$connect('uc130_sif_test');
$load = static function(PDO $db,string $file,array $tables):void {
    $sql=file_get_contents($file);
    foreach($tables as $table) {
        if(!preg_match('/CREATE TABLE(?: IF NOT EXISTS)? `?'.preg_quote($table,'/').'`?\s*\([\s\S]*?\) ENGINE=[^;]+;/',$sql,$match))throw new RuntimeException('Missing source DDL '.$table);
        $db->exec($match[0]);
    }
};
$load($i,$repo.'/intranet/database/schema-next/intra_dev_greenfield_2026-10-10.sql',['entitats','rols','usuaris']);
$load($i,$repo.'/intranet/database/schema-candidates/uc130_commercial_groups_mysql8.sql',['uc130_commercial_group','uc130_membership','uc130_commercial_line','uc130_commercial_draft','uc130_confirmation_journal','uc130_audit_event']);
$load($i,$repo.'/intranet/database/schema-candidates/uc130_uc107_association_mysql8.sql',['uc130_uc107_association']);
$load($i,$repo.'/intranet/database/schema-candidates/uc130_payment_handoff_mysql8.sql',['uc130_payment_handoff','uc130_payment_handoff_request']);
$load($w,$repo.'/web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql',['inscripcions','curs','aula','preu','descomptes_grup']);
$load($s,$repo.'/sif/database/migrations/2026_06_02_000001_create_sif_core.sql',['factura','factura_linia','payment_transaction','payment_allocation','fact_rels','redsys_notifications']);
$load($s,$repo.'/sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql',['redsys_payment_intent']);
$load($s,$repo.'/sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql',['redsys_callback_queue']);
$load($s,$repo.'/sif/database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql',['redsys_verified_intent_retirement']);
// The real SIF receipt fence is installed only in this disposable schema.
// Interpret mysql-client DELIMITER directives without splitting trigger bodies.
$delimiter=';';$buffer='';
foreach (file($repo.'/sif/database/schema-candidates/uc130_receipt_fence_mysql8.sql') as $line) {
    if (preg_match('/^DELIMITER\s+(\S+)\s*$/',$line,$directive)) {$delimiter=$directive[1];continue;}
    $buffer.=$line;
    if (preg_match('/'.preg_quote($delimiter,'/').'\s*$/D',$buffer)) {
        $statement=preg_replace('/'.preg_quote($delimiter,'/').'\s*$/D','',$buffer);$buffer='';
        if(trim($statement)!=='')$s->exec($statement);
    }
}
if(trim($buffer)!=='')throw new RuntimeException('Unterminated fence fixture DDL');
$seed($i,'entitats',['ID'=>1,'CIF'=>'B00000001','RAO'=>'Empresa Exemple','ID_RESP'=>1]);
$seed($i,'rols',['ID'=>73,'ROL'=>'Secretaria']);
$seed($i,'usuaris',['ID'=>1,'USUARI'=>'fullstack-staff','ROLS'=>'73','NOM'=>'Synthetic staff']);
foreach ([1=>['B00000001','C1',10],2=>[null,'C1',11],3=>['B00000001','C2',12],4=>[null,'C1',13]] as $id=>[$company,$course,$idpag]) {
    $seed($w,'inscripcions',['ID'=>$id,'NOM'=>'Alumne '.$id,'COGNOMS'=>'Exemple','ANY'=>2026,'MES'=>'10','CURS'=>$course,'Grup'=>'A','IDPAG'=>$idpag,'ENTITAT'=>$company,'A_PAGAR'=>'20.00','INSC CURS'=>'1']);
}
$seed($w,'aula',['ID_AULA'=>1,'AULA'=>'A']);
foreach ([1=>100,2=>120] as $price=>$amount)$seed($w,'preu',['ID'=>$price,'IMPORT'=>$amount]);
foreach ([1,2] as $id)$seed($w,'curs',['ID_CURS'=>'202610C'.$id,'ANY'=>2026,'MES'=>'10','CURS'=>'C'.$id,'ID_AULA'=>1,'NOM_CURS'=>'Curs '.$id,'HORES'=>30,'ID_PREU'=>$id,'ESTAT'=>'1']);
$seed($w,'descomptes_grup',['ID'=>1,'ID_PREU'=>1,'NUM_ALUMN_MIN'=>2,'NUM_ALUMN_MAX'=>0,'MES'=>'TOTS','CURS'=>'TOTS','PREU'=>'80.00']);

$public=$temporary.'/public';
$copy=static function(string $relative)use($repo,$public):void {
    $from=$repo.'/intranet/'.(preg_match('~^(?:js|css)/~', $relative) === 1 ? 'public/' : '').$relative;$to=$public.'/'.$relative;
    if(is_dir($from)){
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from,FilesystemIterator::SKIP_DOTS));
        foreach($iterator as $file){$target=$to.'/'.substr($file->getPathname(),strlen($from)+1);if(!is_dir(dirname($target)))mkdir(dirname($target),0700,true);copy($file->getPathname(),$target);}
    }else{if(!is_dir(dirname($to)))mkdir(dirname($to),0700,true);copy($from,$to);}
};
foreach(['uc130','ajax/uc130','uc130-groups.php','uc130-enrollment.php','IntranetMutationCsrf.php','js/uc130-groups.js','css/uc130-groups.css'] as $file)$copy($file);
foreach(glob($repo.'/intranet/Uc130*.php') as $file)$copy(basename($file));
mkdir($public.'/inc',0700,true);
file_put_contents($public.'/fixture-identity.php', <<<'PHP'
<?php
// TEST ONLY: synthetic identity, not the real legacy credential verifier.
final class Text { public function __construct(private string $value) {} public function get():string{return $this->value;} }
final class Usuari {
    public function __construct(private array $roles){}
    public function getUsuari():Text{return new Text('fullstack-staff');}
    public function getRols():array{return $this->roles;}
}
final class ConnexioIntranet {
    private ?mysqli $db=null;
    public function connectarBD():void{$this->db=new mysqli('uc130-test-mysql','root',getenv('UC130_MYSQL_PASSWORD'),'uc130_test');$this->db->set_charset('utf8mb4');}
    public function prepare(string $sql):mysqli_stmt{return $this->db->prepare($sql);}
    public function desconectarBD():void{$this->db?->close();}
}
PHP);
file_put_contents($public.'/inc/comprovarSessio.php', <<<'PHP'
<?php
// TEST ONLY: session login is synthetic; role lookup below and in the actual
// HttpBootstrap both use the real MySQL fixture tables on every HTTP request.
require_once dirname(__DIR__).'/fixture-identity.php';
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
$configOk=($_SESSION['fixture_authenticated']??false)===true;
if($configOk){
    $db=new PDO('mysql:host=uc130-test-mysql;dbname=uc130_test;charset=utf8mb4','root',getenv('UC130_MYSQL_PASSWORD'));
    $roles=$db->query("SELECT ROLS FROM usuaris WHERE USUARI='fullstack-staff'")->fetchColumn();
    if(!is_string($roles))$configOk=false;
    else $_SESSION['usuari']=serialize(new Usuari(explode('|',$roles)));
}
PHP);
file_put_contents($public.'/fixture-login.php', <<<'PHP'
<?php
// TEST ONLY: this file exists solely in the disposable fixture DocumentRoot.
session_start();session_regenerate_id(true);$_SESSION['fixture_authenticated']=true;
header('Location: /uc130-groups.php',true,303);
PHP);
file_put_contents($temporary.'/runtime.php', <<<'PHP'
<?php
// TEST ONLY credentials/configuration. Production fence implementation and
// candidate triggers are real; the legacy credential verifier is synthetic.
if(getenv('UC130_FULLSTACK_TEST')!=='1')throw new RuntimeException('Fixture only');
$pdo=static fn($name)=>new PDO('mysql:host=uc130-test-mysql;dbname='.$name.';charset=utf8mb4','root',getenv('UC130_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
return ['intranet'=>$pdo('uc130_test'),'web'=>$pdo('uc130_web_test'),'sif'=>$pdo('uc130_sif_test'),
    'receipt_fence_code'=>'/repo/sif/src/Service/Uc130ReceiptFence.php'];
PHP);
echo json_encode(['fixture_ready'=>true,'php'=>PHP_VERSION,'mysql'=>$i->getAttribute(PDO::ATTR_SERVER_VERSION),'auth'=>'synthetic bootstrap + actual DB role rows','confirmation_fence'=>'production Uc130ReceiptFence +27 actual MySQL triggers in synthetic schema'],JSON_THROW_ON_ERROR)."\n";
