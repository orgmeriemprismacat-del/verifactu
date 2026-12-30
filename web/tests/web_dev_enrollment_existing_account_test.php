<?php
declare(strict_types=1);
require_once __DIR__.'/../app/inc/TransitionalLegacyWriterGuard.php';
require_once __DIR__.'/../app/inc/WebDevEnrollmentWriter.php';
$diagnosticLog = tempnam(sys_get_temp_dir(), 'web-writer-test-');
if ($diagnosticLog === false) throw new RuntimeException('Cannot capture diagnostic log');
$originalLog = ini_get('error_log');
ini_set('error_log', $diagnosticLog);
$n=0;
function ck(bool $b,string $label): void {global $n; if (!$b) throw new RuntimeException($label); $n++;}
function no(callable $fn,string $label): void {try {$fn();} catch (RuntimeException) {ck(true,$label);return;} throw new RuntimeException('Unexpected acceptance: '.$label);}
$env=['SIF_ENV'=>'development','WEB_DB_NAME'=>'web_dev','WEB_DB_HOST'=>'localhost','WEB_DB_PORT'=>'3306','WEB_DB_USER'=>'fixture_web','WEB_DB_PASSWORD'=>'fixture_secret','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0'];
foreach($env as $key=>$value)putenv("$key=$value");
$_SERVER['HTTP_HOST']='web-dev.prisma.cat';
$profiles=['ENROLLMENT','ENROLLMENT_JOURNAL','WEB_ALLOCATOR','GIFT_RESERVATION','GIFT_REDEMPTION'];
$b=['host'=>'localhost','name'=>'web_dev','user'=>'fixture_web','password'=>'fixture_secret','port'=>3306,'charset'=>'utf8mb4'];
$_SERVER['HTTP_HOST']='web-dev.prisma.cat:443';ck(WebDevEnrollmentWriter::usesExisting('ENROLLMENT',$b),'canonical HTTPS port');$_SERVER['HTTP_HOST']='web-dev.prisma.cat';
foreach($profiles as $p){
    putenv("SIF_TRANSITIONAL_{$p}_DEV_USER");putenv("SIF_TRANSITIONAL_{$p}_DEV_PASSWORD");
    ck(WebDevEnrollmentWriter::usesExisting($p,$b),$p.' missing dedicated');
    ck(WebDevEnrollmentWriter::settings($p,$b)===$b,$p.' use canonical');
    ck(count(WebDevEnrollmentWriter::probes($p))>0,$p.' privilege probes');
    foreach(WebDevEnrollmentWriter::probes($p) as $probe) ck(str_starts_with($probe,'EXPLAIN ')&&str_contains($probe,'WHERE 1=0'),'no DML probe');
}
foreach(['SENSITIVE_ENROLLMENT','LEGACY_SHARED','COURSE_CHANGE_INTRA','COURSE_CHANGE_SIF','INTRA_ALLOCATOR','DISCOUNT_NOVICE'] as $p) ck(!WebDevEnrollmentWriter::usesExisting($p,$b),'excluded '.$p);
foreach(['pay-dev.prisma.cat','web-pre.prisma.cat','www.prisma.cat','web-dev.prisma.cat.attacker.example'] as $h){$_SERVER['HTTP_HOST']=$h;ck(!WebDevEnrollmentWriter::usesExisting('ENROLLMENT',$b),'wrong host');}
$_SERVER['HTTP_HOST']='web-dev.prisma.cat';
foreach(['SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED'] as $f){
    putenv($f.'='.($env[$f]==='1'?'0':'1'));no(fn()=>WebDevEnrollmentWriter::settings('ENROLLMENT',$b),'qualification '.$f);putenv($f.'='.$env[$f]);
}
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');ck(!WebDevEnrollmentWriter::usesExisting('ENROLLMENT',$b),'no reuse when fence off');ck(WebDevEnrollmentWriter::settings('ENROLLMENT',$b)===$b,'unchanged off path');putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
foreach(['preproduction','production','test'] as $e){putenv('SIF_ENV='.$e);ck(!WebDevEnrollmentWriter::usesExisting('ENROLLMENT',$b),'wrong env');}putenv('SIF_ENV=development');
foreach(['host'=>'p:localhost','name'=>'gestio','user'=>'other','password'=>'other','port'=>3307] as $k=>$v){$temp=$b;$temp[$k]=$v;ck(!WebDevEnrollmentWriter::usesExisting('ENROLLMENT',$temp),'canonical '.$k);}
putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_USER=fixture_web');putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_PASSWORD=fixture_secret');ck(WebDevEnrollmentWriter::settings('ENROLLMENT',$b)===$b,'exact duplicate accepted');
putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_PASSWORD');ck(WebDevEnrollmentWriter::settings('ENROLLMENT',$b)===$b,'partial credentials select complete WEB bundle');
putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_USER');putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_PASSWORD=fixture_secret');ck(WebDevEnrollmentWriter::settings('ENROLLMENT',$b)===$b,'partial password selects complete WEB bundle');
putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_USER=  ');putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_PASSWORD=fixture_other');ck(WebDevEnrollmentWriter::settings('ENROLLMENT',$b)===$b,'blank username selects complete WEB bundle');
putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_USER=FIXTURE_WEB');ck(WebDevEnrollmentWriter::settings('ENROLLMENT',$b)===$b,'overlapping username selects complete WEB bundle');
putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_USER=fixture_dedicated');putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_PASSWORD=fixture_distinct');ck(!WebDevEnrollmentWriter::usesExisting('ENROLLMENT',$b),'dedicated preferred');ck(WebDevEnrollmentWriter::settings('ENROLLMENT',$b)['user']==='fixture_dedicated','dedicated unchanged');
putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_PASSWORD=fixture_secret');ck(WebDevEnrollmentWriter::settings('ENROLLMENT',$b)===$b,'overlapping password selects complete WEB bundle');
$_SERVER['HTTP_HOST']='pay-dev.prisma.cat';no(fn()=>WebDevEnrollmentWriter::settings('ENROLLMENT',$b),'PAY cannot reuse partial or overlapping pair');$_SERVER['HTTP_HOST']='web-dev.prisma.cat';
putenv('SIF_AEAT_ENABLED=1');no(fn()=>WebDevEnrollmentWriter::settings('ENROLLMENT',$b),'overlap cannot bypass fiscal qualification');putenv('SIF_AEAT_ENABLED=0');
putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_USER');putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_PASSWORD');
$allow=[
['ENROLLMENT','SELECT DATABASE()',false],
['ENROLLMENT','SELECT @@SESSION.transaction_isolation',true],
['ENROLLMENT','SELECT GET_LOCK(?, ?)',true],
['ENROLLMENT','SELECT CURS FROM curs WHERE CURS=? FOR SHARE',true],
['ENROLLMENT',"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'",true],
['ENROLLMENT','INSERT INTO inscripcions (ANY, MES, CURS, DATA_INSC, NOM, COGNOMS, CORREU, DNI, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT, ADRECA, Codi_Postal, POBLACIO, PERFIL, TITULACIO, TELEFON, OBSERVACIONS, COMENTARIS, FRACCIONAT, INSC_MAILING, A_PAGAR, USUARI, IDPAG, PERENNE, CONEGUT, TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, PAIS_DOMICILI) VALUES (?,?,?,CURRENT_TIME,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',true],
['ENROLLMENT',"INSERT INTO uc107_enrollment_receipt (REQUEST_HASH,ACADEMIC_KEY,PAYLOAD_HASH,CHANNEL,STATUS) VALUES (?,?,?,?,'STARTED'),(?,?,?,?,'STARTED')",true],
['ENROLLMENT','INSERT INTO respGrups (NOM, COGNOMS, DNI, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT, TELEFON, CORREU, ADRECA, CODI_POSTAL, POBLACIO, IDPAG) VALUES (?,?,?,?,?,?,?,?,?,?,?)',true],
['ENROLLMENT','SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ',false],
['ENROLLMENT','INSERT INTO mailing (mail,nom,usuari) VALUES (?,?,?)',true],
['ENROLLMENT','INSERT INTO recent_titulat (ID_INSC, VALIDAT) VALUES (?, 0)',true],
['GIFT_RESERVATION','INSERT INTO regal (NOMC,NIFC,TIPUS_DOCUMENT_COMPRADOR,PAIS_EMISSOR_DOCUMENT_COMPRADOR,TELC,MAILC,CPC,ADRECAC,POBLEC,DATA,CCURS,NOM_CURS,IMPORT,DESTI,DEDICATORIA,ORIGEN,CODI,ESTIL,OBSERVACIONS,PAIS_DOMICILI,PROVINCIAC) VALUES (?,?,?,?,?,?,?,?,?,CURRENT_DATE,?,?,?,?,?,?,?,?,?,?,?)',true],
['GIFT_REDEMPTION','INSERT INTO inscripcions (DNI,IDPAG,FACTURA_RELACIONADA) VALUES (?,?,?)',true],
['ENROLLMENT_JOURNAL',"INSERT INTO course_enrollment_attempt_journal (ATTEMPT_ID, ACADEMIC_LOCK_KEY, STATE, CREATED_AT, UPDATED_AT) VALUES (?, ?, 'STARTED', UTC_TIMESTAMP(), UTC_TIMESTAMP())",true],
];
foreach($allow as [$p,$sql,$prepared]){WebDevEnrollmentWriter::assertSql($p,$sql,$prepared);ck(true,'allowed owner SQL');}
$ref=new ReflectionMethod(WebDevEnrollmentWriter::class,'updates');
foreach($profiles as $p)foreach($ref->invoke(null,$p) as $sql){WebDevEnrollmentWriter::assertSql($p,$sql,$p!=='WEB_ALLOCATOR');ck(true,'exact update');no(fn()=>WebDevEnrollmentWriter::assertSql($p,$sql.' OR 1=1',$p!=='WEB_ALLOCATOR'),'changed predicate');}
$deny=[
['ENROLLMENT','INSERT INTO factura (UUID) VALUES (?)',true],
['ENROLLMENT','INSERT INTO inscripcions (DNI,PAGAMENT) VALUES (?,?)',true],
['ENROLLMENT','INSERT INTO inscripcions (DNI,FACTURA_RELACIONADA) VALUES (?,?)',true],
['ENROLLMENT','INSERT INTO inscripcions (DNI,DNI) VALUES (?,?)',true],
['ENROLLMENT','INSERT INTO inscripcions (DNI) SELECT DNI FROM inscripcions',true],
['ENROLLMENT','INSERT INTO inscripcions (DNI) VALUES (?) ON DUPLICATE KEY UPDATE PAGAMENT=1',true],
['ENROLLMENT','INSERT INTO inscripcions (DNI) VALUES (?),(?,?)',true],
['ENROLLMENT','INSERT INTO inscripcions (DNI) VALUES (SLEEP(1))',true],
['ENROLLMENT','INSERT INTO inscripcions (DNI) VALUES (?)',false],
['ENROLLMENT','UPDATE inscripcions SET PAGAMENT=1 WHERE ID=?',true],
['ENROLLMENT','UPDATE promocions SET USED=1 WHERE 1=1',true],
['ENROLLMENT','DELETE FROM inscripcions WHERE ID=?',true],
['ENROLLMENT','SELECT 1; UPDATE inscripcions SET PAGAMENT=1',true],
['ENROLLMENT','SELECT 1 INTO OUTFILE "/tmp/test"',true],
['ENROLLMENT','SELECT * FROM sif_dev.factura',true],
['ENROLLMENT','SELECT * FROM inscripcions JOIN sif_dev.factura',true],
['ENROLLMENT','SELECT LOAD_FILE(?)',true],
['ENROLLMENT','SELECT custom_side_effect(?)',true],
['ENROLLMENT','SELECT LAST_INSERT_ID(123)',true],
['ENROLLMENT','SELECT @x:=1',true],
['ENROLLMENT','SET autocommit=0',false],
['ENROLLMENT','UPDATE idpag_sequence SET LAST_IDPAG=LAST_INSERT_ID(LAST_IDPAG + 1) WHERE ID = 1',true],
['WEB_ALLOCATOR','UPDATE idpag_sequence SET LAST_IDPAG=999 WHERE ID=1',false],
['GIFT_RESERVATION','UPDATE regal SET USAT=1 WHERE CODI=?',true],
['GIFT_REDEMPTION','INSERT INTO inscripcions (DNI,PAGAMENT) VALUES (?,?)',true],
['ENROLLMENT_JOURNAL','INSERT INTO inscripcions (DNI) VALUES (?)',true],
];
foreach($deny as [$p,$sql,$prepared])no(fn()=>WebDevEnrollmentWriter::assertSql($p,$sql,$prepared),'reject owner SQL');
// The local profile must not silently expand the original table/column grants.
$original=new ReflectionClass(TransitionalDedicatedWebWriter::class);$scoped=new ReflectionClass(WebDevEnrollmentWriter::class);
foreach($scoped->getConstant('PROFILES') as $p=>$v)ck($v===$original->getConstant('PROFILES')[$p],'same profile cols '.$p);
ck(is_subclass_of(WebDevEnrollmentScopedMysqli::class,mysqli::class),'native mysqli contract');
// Use the actual private WEB resolver with a whole missing runtime account.
require_once __DIR__.'/../app/inc/WebDatabaseConfig.php';
$root=sys_get_temp_dir().'/web-writer-private-'.bin2hex(random_bytes(6));
mkdir($root.'/public',0700,true);mkdir($root.'/private/config',0700,true);
$ini=$root.'/private/config/runtime-secrets.ini';
try {
    $_SERVER['HTTP_HOST']='web-dev.prisma.cat';
    foreach ($env as $key=>$value) putenv("$key=$value");
    foreach (['WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER','WEB_DB_PASSWORD','WEB_DB_PORT'] as $name) putenv($name.'=');
    foreach ($profiles as $p) {
        putenv("SIF_TRANSITIONAL_{$p}_DEV_USER");putenv("SIF_TRANSITIONAL_{$p}_DEV_PASSWORD");
    }
    file_put_contents($ini,"SIF_ENV=development\nWEB_DB_NAME=web_dev\nWEB_DB_HOST=localhost\nWEB_DB_PORT=3306\nWEB_DB_USER=fixture_web\nWEB_DB_PASSWORD=fixture_secret\n");
    ck(WebRuntimeSecrets::load($root),'complete private WEB bundle loaded');
    // Simulate FastCGI returning blanks even after the PHP process imports the values.
    foreach (['WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER','WEB_DB_PASSWORD','WEB_DB_PORT'] as $name) putenv($name.'=');
    ck(WebDatabaseConfig::read()===$b,'reader and constructor use the canonical private account');
    foreach ($profiles as $p) {
        ck(WebDevEnrollmentWriter::usesExisting($p,$b),'private bundle writer scope '.$p);
        ck(WebDevEnrollmentWriter::settings($p,$b)===$b,'private bundle owner settings '.$p);
    }
    ck(!WebDevEnrollmentWriter::usesExisting('SENSITIVE_ENROLLMENT',$b),'sensitive owner stays excluded');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
    ck(!WebDevEnrollmentWriter::usesExisting('ENROLLMENT',$b),'shadowing does not turn on the fence');
} finally {
    unlink($ini);rmdir($root.'/private/config');rmdir($root.'/private');rmdir($root.'/public');rmdir($root);
}
$diagnostics = file_get_contents($diagnosticLog);
ini_set('error_log', (string) $originalLog);
unlink($diagnosticLog);
ck(is_string($diagnostics) && str_contains($diagnostics,'selection=OVERLAPPING result=REFUSED')
    && str_contains($diagnostics,'result=EXISTING_SELECTED')
    && str_contains($diagnostics,WebDevEnrollmentWriter::BUILD),'safe diagnostics distinguish selection and gate');
ck(!str_contains($diagnostics,'fixture_secret') && !str_contains($diagnostics,'fixture_web'),'no credential values in diagnostic');
echo "PASS $n checks: WEB DEV scoped credentials, gates, SQL, exact CAS, probes and native type\n";
