<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/LegacyPaymentToken.php';

// Run the real selector script in an isolated filesystem with fake DB/renderers.
// There is no mysqli connection, HTTP server, SMTP, Redsys or fiscal operation.
putenv('SIF_ENV=development');putenv('SIF_UC019_SECRETARIA_DEV_ENABLED=1');
putenv('SIF_UC019_PAYMENT_HANDOFF_SECRET=' . str_repeat('test-only-', 8));
$root = sys_get_temp_dir() . '/uc019-selector-' . bin2hex(random_bytes(8));
mkdir($root . '/ajax', 0700, true);mkdir($root . '/inc', 0700);
copy(dirname(__DIR__) . '/public/ajax/mostrar_pagina_pagament_automatic.php', $root . '/ajax/selector.php');
copy(dirname(__DIR__) . '/app/inc/LegacyPaymentToken.php', $root . '/inc/LegacyPaymentToken.php');
file_put_contents($root . '/inc/PayBrowserAccess.php', '<?php final class PayBrowserAccess { public static function token(string $endpoint): string { return getenv("UC019_TEST_TOKEN"); }}');
file_put_contents($root . '/inc/buscarPaginaStmt.php', '<?php function mostrarPagina404(){ return "ERROR404"; }');
file_put_contents($root . '/inc/missatgesError.php', '<?php function missatgeError($code){ return "ERROR".$code; }');
foreach (['Text.php','Numero.php'] as $file) file_put_contents($root . '/' . $file, '<?php');
file_put_contents($root . '/PagamentTallerAutomatic.php', '<?php class PagamentTallerAutomatic { function __construct($id){throw new RuntimeException("Unexpected TALLER");}}');
file_put_contents($root . '/PagamentCursAutomatic.php', '<?php class PagamentCursAutomatic { function __construct(private int $id){} function mostrar(){return "RENDERED:".$this->id;} }');
file_put_contents($root . '/ConnexioBBDD_PreparedStatment.php', <<<'PHP'
<?php
class ConnexioBBDDSTMT {
 function connectarBD(){} function desconectarBD(){} function closeStmt(){}
 function prepare($sql){ return new StatementFixture($sql); }
}
class StatementFixture {
 public int $num_rows = 1;private array $refs=[];private array $values=[];
 function __construct(string $sql){
  $row=json_decode(getenv('UC019_TEST_ROW'),true);
  if(str_contains($sql,'SELECT VALOR'))$this->values=['key'];
  elseif(str_contains($sql,'SELECT TIPUS_INSC'))$this->values=[null];
  elseif(str_contains($sql,'SELECT ID, IDPAG')){
   $this->num_rows=getenv('UC019_TEST_DUPLICATE')==='1'?2:1;
   foreach(['ID','IDPAG','CORREU','TIPUS_DESC','VALID_DESC','USOC_PAYMENT_MODEL','ENTITAT','INSC CURS','TIPUS_INSC'] as $key)$this->values[]=$row[$key]??null;
  }else throw new RuntimeException('Unexpected SQL fixture');
 }
 function bind_param($types,&...$args){} function execute(){} function store_result(){}
 function bind_result(&...$refs){$this->refs=&$refs;}
 function fetch(){foreach($this->values as $i=>$v)$this->refs[$i]=$v;return true;}
}
PHP);
$pass = 0;
try {
    $row = ['ID' => 101, 'IDPAG' => 201, 'CORREU' => 'student@example.test',
        'TIPUS_DESC' => 4, 'VALID_DESC' => 1, 'USOC_PAYMENT_MODEL' => 'AFFILIATE_DISCOUNT',
        'ENTITAT' => '', 'INSC CURS' => '0', 'TIPUS_INSC' => null];
    $token = UsocPaymentHandoffToken::issue(101, 201, 'AFFILIATE_DISCOUNT',
        hash('sha256', $row['CORREU']), '123e4567-e89b-42d3-a456-426614174000');
    $iv = random_bytes(openssl_cipher_iv_length('AES-128-CBC'));
    $cipher = openssl_encrypt('201', 'AES-128-CBC', 'key', OPENSSL_RAW_DATA, $iv);
    $legacyToken = base64_encode($iv . hash_hmac('sha256', $cipher, 'key', true) . $cipher);
    $cases = [[$token,$row,false,true], [$token,$row,true,false],
        [$token,array_replace($row,['VALID_DESC'=>2]),false,false],
        [$token,array_replace($row,['CORREU'=>'other@example.test']),false,false],
        [$token . 'A',$row,false,false], [$legacyToken,$row,false,true]];
    $funded = array_replace($row,['USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING','ENTITAT'=>'USOC']);
    $fundedToken = UsocPaymentHandoffToken::issue(101,201,'ENTITY_FINANCING',
        hash('sha256',$row['CORREU']),'123e4567-e89b-42d3-a456-426614174000');
    $cases[] = [$fundedToken,$funded,false,true];
    foreach (['DENIED_USOC_ORDINARY' => 0, 'DENIED_USOC_PRISMA' => 1] as $denialModel => $type) {
        $deniedRow = array_replace($row, ['TIPUS_DESC'=>$type,'VALID_DESC'=>2,'USOC_PAYMENT_MODEL'=>null,'ENTITAT'=>null]);
        $deniedToken = UsocPaymentHandoffToken::issue(101,201,$denialModel,hash('sha256',$row['CORREU']),'123e4567-e89b-42d3-a456-426614174000');
        $cases[] = [$deniedToken,$deniedRow,false,true];
        $cases[] = [$deniedToken,$row,false,false];
        $cases[] = [$deniedToken,array_replace($deniedRow,['ENTITAT'=>'USOC']),false,false];
        $cases[] = [$deniedToken,array_replace($deniedRow,['TIPUS_DESC'=>$type===0?1:0]),false,false];
    }
    foreach ($cases as [$access,$source,$duplicate,$expected]) {
        $env = array_merge(getenv(), ['UC019_TEST_TOKEN'=>$access,'UC019_TEST_ROW'=>json_encode($source),
            'UC019_TEST_DUPLICATE'=>$duplicate?'1':'0']);
        $process=proc_open([PHP_BINARY,'selector.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,$root.'/ajax',$env);
        $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        if($exit!==0||$stderr!==''||$stdout!==($expected?'RENDERED:201':'ERROR1501')){
            throw new RuntimeException('Selector fixture failed: '.($expected?'accept':'reject').' / '.$stdout.' / '.$stderr);
        }
        ++$pass;
    }
} finally {
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $entry){$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}
    rmdir($root);
}
echo "UC019 actual PAY selector: {$pass} PASS / 0 FAIL (isolated adapters, no real DB)\n";
