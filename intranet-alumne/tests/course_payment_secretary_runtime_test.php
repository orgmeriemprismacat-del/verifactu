<?php
declare(strict_types=1);
// Real secretary entry page, stubbed existing permission boundary and SELECT DB.
$root=dirname(__DIR__,2);
$temp=sys_get_temp_dir().'/uc106-secretary-'.bin2hex(random_bytes(8));
mkdir($temp.'/intranet',0700,true);mkdir($temp.'/web/inc',0700,true);
copy($root.'/intranet/enllac-pagament-curs.php',$temp.'/intranet/enllac-pagament-curs.php');
foreach(['ExistingCoursePaymentAccess.php','WebDatabaseConfig.php','PrismaPayUrls.php'] as $file)copy($root.'/web/inc/'.$file,$temp.'/web/inc/'.$file);
copy($root.'/web/CourseCheckoutToken.php',$temp.'/web/CourseCheckoutToken.php');
file_put_contents($temp.'/intranet/LegacyInvoiceReadContext.php', <<<'PHP'
<?php
final class LegacyInvoiceReadContext {
 public static function open(string $page): array {
  if($page!=='/alumnes/mostrar-alumne/')throw new RuntimeException('Wrong page',503);
  if(getenv('FIXTURE_PERMISSION')!=='1')throw new RuntimeException('Forbidden',403);
  return [];
 }
}
PHP);
file_put_contents($temp.'/run.php', <<<'PHP'
<?php
require getenv('FIXTURE_ROOT').'/intranet-alumne/tests/Support/PortalDatabaseFixture.php';
mysqli::$data=json_decode(getenv('FIXTURE_ROWS'),true);
$_SERVER['REQUEST_METHOD']=getenv('FIXTURE_METHOD');
$documentRoot=getenv('FIXTURE_DOCUMENT_ROOT');
if(is_string($documentRoot)&&$documentRoot!=='')$_SERVER['DOCUMENT_ROOT']=$documentRoot;
$_GET=['idInsc'=>'101'];
require __DIR__.'/intranet/enllac-pagament-curs.php';
PHP);
$base=['ID'=>'101','IDPAG'=>'201','USUARI'=>'0','CURS'=>'COURSE','A_PAGAR'=>'90.00','PAGAMENT'=>'10.00',
 'INSC CURS'=>'0','TIPUS_INSC'=>'I','TIPUS_DESC'=>'0','VALID_DESC'=>'1'];
$env=array_merge(getenv(),['FIXTURE_ROOT'=>$root,'FIXTURE_PERMISSION'=>'1','FIXTURE_METHOD'=>'GET',
 'PRISMA_COURSE_ACCESS_CODE_ROOT'=>$temp.'/web','SIF_ENV'=>'development','WEB_DB_HOST'=>'127.0.0.1','WEB_DB_USER'=>'fixture','WEB_DB_PASSWORD'=>'fixture-only',
 'WEB_DB_NAME'=>'web_dev','UC014_COURSE_CHECKOUT_HMAC_SECRET'=>str_repeat('fixture-only-',4)]);
$hostPublic=$temp.'/host-documentroot';
$otherPublic=$hostPublic.'/published-web';
mkdir($otherPublic.'/inc',0700,true);
foreach(['ExistingCoursePaymentAccess.php','WebDatabaseConfig.php','PrismaPayUrls.php'] as $file)
 copy($root.'/web/inc/'.$file,$otherPublic.'/inc/'.$file);
copy($root.'/web/CourseCheckoutToken.php',$otherPublic.'/CourseCheckoutToken.php');
$pass=0;
try {
 foreach([


  [[],[$base],true],
  [['FIXTURE_PERMISSION'=>'0'],[$base],false],
  [['FIXTURE_METHOD'=>'POST'],[$base],false],
  [['FIXTURE_DOCUMENT_ROOT'=>$hostPublic,'PRISMA_COURSE_ACCESS_CODE_ROOT'=>$otherPublic],[$base],false],
  [['FIXTURE_DOCUMENT_ROOT'=>$temp.'/absent-documentroot'],[$base],false],
  [[],[array_replace($base,['INSC CURS'=>'D'])],false],
  [[],[array_replace($base,['PAGAMENT'=>'90.00'])],false],
  [[],[array_replace($base,['TIPUS_INSC'=>'G'])],false]
 ] as [$delta,$rows,$expected]) {
  $process=proc_open([PHP_BINARY,'-n','-d','extension=ctype',$temp.'/run.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,array_merge($env,$delta,['FIXTURE_ROWS'=>json_encode($rows)]));
  $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
  if($exit!==0||$err!==''||str_contains($out,'https://pay-dev.prisma.cat/pagament/#v1.201.101.')!==$expected)throw new RuntimeException('Secretary entry fixture failed '.$out.' '.$err);
  ++$pass;
 }
 // A private PHP file can resolve into a sibling published under the same
 // HTTP DocumentRoot. It must never run the public sentinel.
 $privateHelper=$temp.'/web/inc/PrismaPayUrls.php';
 $publicTrap=$otherPublic.'/inc/public-target.php';
 $sentinel=$temp.'/secretary-public-code-executed';
 file_put_contents($publicTrap, '<?php file_put_contents('
     .var_export($sentinel,true).", 'EXECUTED');\\n");
 rename($privateHelper,$privateHelper.'.off');
 if(!symlink($publicTrap,$privateHelper))throw new RuntimeException('Symlink fixture');
 $process=proc_open([PHP_BINARY,'-n','-d','extension=ctype',$temp.'/run.php'],
     [1=>['pipe','w'],2=>['pipe','w']],$pipes,null,array_merge($env,
     ['FIXTURE_DOCUMENT_ROOT'=>$hostPublic,'FIXTURE_ROWS'=>json_encode([$base])]));
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
 fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
 if($exit!==0||$err!==''||str_contains($out,'https://pay-dev.prisma.cat/pagament/#')
     ||file_exists($sentinel))throw new RuntimeException('Public PHP executed '.$err);
 ++$pass;
 unlink($privateHelper);rename($privateHelper.'.off',$privateHelper);
} finally {
 $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($it as $entry)$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());
 rmdir($temp);
}
echo "UC106 actual secretary entry: $pass PASS / 0 FAIL (permission/DB adapters; no live authentication)\n";
