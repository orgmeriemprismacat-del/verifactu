<?php
declare(strict_types=1);
// Executes the actual AJAX and page with a synthetic campus/bootstrap and DB.
$root = dirname(__DIR__, 2);
$temp = sys_get_temp_dir() . '/uc106-campus-' . bin2hex(random_bytes(8));
mkdir($temp,0700);
$config = <<<'PHP'
<?php
$CFG=(object)['wwwroot'=>'https://campus-dev.example.test'];
$USER=(object)['id'=>(int)(getenv('FIXTURE_MOODLE_ID')?:'19'),'username'=>getenv('FIXTURE_USERNAME')?:'student.one'];
function isloggedin(){return getenv('FIXTURE_LOGGED_IN')==='1';}
function isguestuser(){return getenv('FIXTURE_GUEST')==='1';}
function sesskey(){return 'fixture-sesskey';}
PHP;
file_put_contents($temp.'/config.php',$config);
$child = <<<'PHP'
<?php
require getenv('FIXTURE_ROOT').'/intranet-alumne/tests/Support/PortalDatabaseFixture.php';
mysqli::$data=json_decode(getenv('FIXTURE_ROWS'),true,16,JSON_THROW_ON_ERROR);
mysqli::$bindings=json_decode(getenv('FIXTURE_BINDINGS'),true,16,JSON_THROW_ON_ERROR);
mysqli::$bindingTablePresent=getenv('FIXTURE_NO_BINDING_TABLE')!=='1';
$_SERVER=['REQUEST_METHOD'=>getenv('FIXTURE_METHOD'),'HTTP_HOST'=>'campus-dev.example.test',
 'HTTP_SEC_FETCH_SITE'=>getenv('FIXTURE_FETCH_SITE')];
$_GET=['idPag'=>getenv('FIXTURE_IDPAG'),'tipusInsc'=>'G','username'=>'other'];
ob_start();
require getenv('FIXTURE_ROOT').'/intranet-alumne/ajax/cursos/'.getenv('FIXTURE_ENDPOINT');
$response=ob_get_clean();
echo json_encode(['status'=>http_response_code()?:200,'body'=>json_decode($response,true,16,JSON_THROW_ON_ERROR),'queries'=>count(mysqli::$queries)],JSON_THROW_ON_ERROR);
PHP;
file_put_contents($temp.'/run.php',$child);
// WEB stores document-derived USUARI as INT; Moodle username is NOT that owner.
// A VERIFIED enrollment-specific binding, not a numeric/username coincidence,
// authorizes this request for the stable Moodle account ID 19.
$row = ['ID'=>'101','IDPAG'=>'201','USUARI'=>12345678,'CURS'=>'COURSE',
 'A_PAGAR'=>'90.00','PAGAMENT'=>'10.00','INSC CURS'=>'0','TIPUS_INSC'=>'I','TIPUS_DESC'=>'0','VALID_DESC'=>'1','ANY'=>'2026','MES'=>'10'];
$binding=['enrollment_id'=>'101','idpag_snapshot'=>'201',
 'web_owner_snapshot'=>'12345678','moodle_origin'=>'https://campus-dev.example.test',
 'moodle_user_id'=>'19','status'=>'VERIFIED','verified_at'=>'2026-10-17 00:00:00','revoked_at'=>null,
 'verified_by'=>'staff-fixture','verification_ref_sha256'=>str_repeat('a',64)];
$env=array_merge(getenv(),['FIXTURE_ROOT'=>$root,'FIXTURE_LOGGED_IN'=>'1','FIXTURE_GUEST'=>'0','FIXTURE_ENDPOINT'=>'obtenirUrlPagament.php',
 'PRISMA_COURSE_ACCESS_CODE_ROOT'=>$root.'/web','FIXTURE_USERNAME'=>'student.one','FIXTURE_MOODLE_ID'=>'19',
 'FIXTURE_ROWS'=>json_encode([$row]),'FIXTURE_BINDINGS'=>json_encode([$binding]),'FIXTURE_METHOD'=>'GET',
 'FIXTURE_FETCH_SITE'=>'same-origin','FIXTURE_IDPAG'=>'201','SIF_ENV'=>'development',
 'UC107_CONFIRMATION_RECOVERY_ENABLED'=>'0',
 'PRISMA_CAMPUS_CONFIG_FILE'=>$temp.'/config.php','PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus-dev.example.test',
 'WEB_DB_HOST'=>'127.0.0.1','WEB_DB_USER'=>'fixture','WEB_DB_PASSWORD'=>'fixture-only','WEB_DB_NAME'=>'web_dev',
 'UC014_COURSE_CHECKOUT_HMAC_SECRET'=>str_repeat('fixture-only-',4)]);
$pass=0;
try {
 foreach([
  [[],200,true,1],
  [['FIXTURE_LOGGED_IN'=>'0'],401,false,0],
  [['FIXTURE_GUEST'=>'1'],401,false,0],
  [['FIXTURE_USERNAME'=>'other'],200,true,1],
  [['FIXTURE_MOODLE_ID'=>'20'],409,false,1],
  [['FIXTURE_BINDINGS'=>'[]'],409,false,1],
  [['FIXTURE_BINDINGS'=>json_encode([array_replace($binding,['status'=>'PENDING'])])],409,false,1],
  [['FIXTURE_BINDINGS'=>json_encode([array_replace($binding,['idpag_snapshot'=>'202'])])],409,false,1],
  [['FIXTURE_BINDINGS'=>json_encode([array_replace($binding,['web_owner_snapshot'=>'87654321'])])],409,false,1],
  [['FIXTURE_ROWS'=>json_encode([array_replace($row,['USUARI'=>87654321])])],409,false,1],
  [['FIXTURE_NO_BINDING_TABLE'=>'1'],503,false,1],
  [['FIXTURE_METHOD'=>'POST'],405,false,0],
  [['FIXTURE_FETCH_SITE'=>'cross-site'],403,false,0],
  [['FIXTURE_IDPAG'=>'0'],409,false,0],
  [['PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://other.example.test'],503,false,0],
  [['PRISMA_CAMPUS_CONFIG_FILE'=>$temp.'/absent.php'],503,false,0],
  [['PRISMA_COURSE_ACCESS_CODE_ROOT'=>$temp.'/absent'],503,false,0],
  [['WEB_DB_NAME'=>'gestio'],503,false,0],
  [['UC014_COURSE_CHECKOUT_HMAC_SECRET'=>''],503,false,1],
  [['FIXTURE_ROWS'=>json_encode([array_replace($row,['INSC CURS'=>'D'])])],409,false,1],
  [['FIXTURE_ROWS'=>json_encode([array_replace($row,['TIPUS_INSC'=>'G'])])],409,false,1],
  [['FIXTURE_ROWS'=>json_encode([$row,array_replace($row,['ID'=>'102','USUARI'=>'other','INSC CURS'=>'D'])])],409,false,1]
 ] as [$delta,$status,$ok,$queries]) {
  $process=proc_open([PHP_BINARY,'-n','-d','extension=ctype',$temp.'/run.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,array_merge($env,$delta));
  $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);
  fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
  if($exit!==0||$stderr!=='') throw new RuntimeException('Fixture failed '.$stdout.' '.$stderr);
  $actual=json_decode($stdout,true,16,JSON_THROW_ON_ERROR);
  if($actual['status']!==$status||$actual['body']['ok']!==$ok||$actual['queries']!==$queries) {
   throw new RuntimeException('Unexpected actual AJAX response '.$stdout.' '.json_encode($delta));
  }
  if($ok&&!str_starts_with($actual['body']['url'],'https://pay-dev.prisma.cat/pagament/#v1.201.101.')) throw new RuntimeException('Wrong original identity');
  if(!$ok&&(isset($actual['body']['url'])||str_contains($stdout,'student.one')||str_contains($stdout,'fixture-only'))) throw new RuntimeException('Failure disclosure');
  ++$pass;
 }
 foreach ([ [[],200,true], [['FIXTURE_LOGGED_IN'=>'0'],401,false],
  [['FIXTURE_GUEST'=>'1'],401,false], [['FIXTURE_METHOD'=>'POST'],405,false],
  [['FIXTURE_FETCH_SITE'=>'cross-site'],403,false],
  [['PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://other.example.test'],503,false]
 ] as [$delta,$status,$ok]) {
  $process=proc_open([PHP_BINARY,'-n','-d','extension=ctype',$temp.'/run.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,array_merge($env,$delta,['FIXTURE_ENDPOINT'=>'contextPagament.php']));
  $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
  $actual=json_decode($out,true,16,JSON_THROW_ON_ERROR);
  if($exit!==0||$err!==''||$actual['status']!==$status||$actual['body']['ok']!==$ok||$actual['queries']!==0
   ||($ok&&($actual['body']['payOrigin']??null)!=='https://pay-dev.prisma.cat')||isset($actual['body']['url']))throw new RuntimeException('Context response failed '.$out.' '.$err);
  ++$pass;
 }
 // Render the actual page, verifying a second account is excluded and text is escaped.
 $pageChild=$child;
 $pageChild=str_replace("require getenv('FIXTURE_ROOT').'/intranet-alumne/ajax/cursos/'.getenv('FIXTURE_ENDPOINT');", "require getenv('FIXTURE_ROOT').'/intranet-alumne/pagaments-cursos.php';",$pageChild);
 $pageChild=substr($pageChild,0,strpos($pageChild,'$response=ob_get_clean();')).'echo ob_get_clean();';
 file_put_contents($temp.'/page.php',$pageChild);
 $pageEnv=array_merge($env,['FIXTURE_ROWS'=>json_encode([array_replace($row,['CURS'=>'<script>bad</script>']),array_replace($row,['ID'=>'102','IDPAG'=>'202','USUARI'=>'other','CURS'=>'OTHER_ACCOUNT'])])]);
 $process=proc_open([PHP_BINARY,'-n','-d','extension=ctype',$temp.'/page.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$pageEnv);
 $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
 if($exit!==0||$stderr!==''||!str_contains($stdout,'&lt;script&gt;bad&lt;/script&gt;')||str_contains($stdout,'OTHER_ACCOUNT')||!str_contains($stdout,'data-idpag="201"')||str_contains($stdout,'js/course-confirmation.js'))throw new RuntimeException('Page render failed '.$stderr);
 ++$pass;
 if(!str_contains($stdout,'10/2026'))throw new RuntimeException('Edition not shown');
 ++$pass;
 $pageEnv['FIXTURE_ROWS']=json_encode([array_replace($row,['PAGAMENT'=>'90.00'])]);
 $process=proc_open([PHP_BINARY,'-n','-d','extension=ctype',$temp.'/page.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$pageEnv);
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
 if($exit!==0||$err!==''||!str_contains($out,'Sense import pendent.')||str_contains($out,'data-idpag='))throw new RuntimeException('Paid course rendering failed');
 ++$pass;
 // A shared IDPAG or malformed ID is not payable even when a debt exists.
 // Keep the academic course visible and show the Secretary recovery message.
 foreach ([
   'shared-idpag' => [$row, array_replace($row, ['ID'=>'102','USUARI'=>'other','INSC CURS'=>'D'])],
   'invalid-enrollment-id' => [array_replace($row, ['ID'=>'0'])],
 ] as $case => $rows) {
   $pageEnv['FIXTURE_ROWS'] = json_encode($rows);
   $process=proc_open([PHP_BINARY,'-n','-d','extension=ctype',$temp.'/page.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$pageEnv);
   $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
   $reviewText = $case === 'shared-idpag'
       ? 'Consulta el pagament amb secretaria.'
       : 'No hi ha matrícules vinculades de manera verificada a aquest compte.';
   if($exit!==0||$err!==''||!str_contains($out,$reviewText)
      ||str_contains($out,'data-idpag=')||($case === 'shared-idpag' && !str_contains($out,'10/2026'))) {
     throw new RuntimeException('Unpayable course rendering failed: '.$case.' '.$err);
   }
   ++$pass;
 }

 // UC107 #1053 authenticates the stable Moodle account, not WEB.USUARI as username.
 // With an explicit verified INT WEB owner and a different Moodle username,
 // the actual payment page must expose V2 recovery only when its flag is on.
 $pageEnv['FIXTURE_ROWS']=json_encode([$row]);
 $pageEnv['UC107_CONFIRMATION_RECOVERY_ENABLED']='1';
 $process=proc_open([PHP_BINARY,'-n','-d','extension=ctype',$temp.'/page.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$pageEnv);
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
 if($exit!==0||$err!==''||!str_contains($out,'js/course-confirmation.js')||!str_contains($out,'data-uc107-confirmation="1"')
   ||!str_contains($out,'data-id-insc="101"')||!str_contains($out,'data-uc107-sesskey="fixture-sesskey"')) {
   throw new RuntimeException('Verified numeric WEB owner must see UC107 recovery after #1053 '.$err);
 }
 ++$pass;
 $pageEnv['FIXTURE_ROWS']=json_encode([array_replace($row,['PAGAMENT'=>'90.00'])]);
 $process=proc_open([PHP_BINARY,'-n','-d','extension=ctype',$temp.'/page.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$pageEnv);
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
 if($exit!==0||$err!==''||!str_contains($out,'Sense import pendent.')
    ||!str_contains($out,'data-uc107-confirmation="1"')||str_contains($out,'data-idpag="')) {
    throw new RuntimeException('Paid original enrollment must retain V2 recovery without a new payment '.$err);
 }
 ++$pass;
 $pageEnv['FIXTURE_MOODLE_ID']='20';
 $process=proc_open([PHP_BINARY,'-n','-d','extension=ctype',$temp.'/page.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$pageEnv);
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
 if($exit!==0||$err!==''||str_contains($out,'data-uc107-confirmation="1"')
    ||!str_contains($out,'No hi ha matrícules vinculades de manera verificada')) {
   throw new RuntimeException('Different Moodle ID must not see UC107 recovery '.$err);
 }
 ++$pass;
} finally {
 foreach(glob($temp.'/*') as $file)unlink($file);
 rmdir($temp);
}
echo "UC106 actual portal AJAX/page: $pass PASS / 0 FAIL (isolated campus/DB adapters; no HTTP)\n";
