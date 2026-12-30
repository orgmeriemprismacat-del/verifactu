<?php
declare(strict_types=1);

/** Real MySQL/MyISAM + legacy renderer + Dompdf; isolated CI fixtures only. */
if (PHP_SAPI !== 'cli' || count($argv) !== 2 || ($argv[1]??'') !== '--disposable-ci'
    || getenv('GITHUB_ACTIONS') !== 'true' || getenv('SIF_ENV') !== 'test') {
    exit(2);
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$port = (int)getenv('CERTIFICATE_TEST_MYSQL_PORT');
if ($port < 1 || $port > 65535) throw new RuntimeException('Invalid fixture port');
$root = dirname(__DIR__);
$admin = new mysqli('127.0.0.1', 'root', 'certificate-ci-root', '', $port);
$admin->set_charset('utf8mb4');
$writeSchema = 'sif_legacy_test_certificate';
$readSchema = 'sif_test_uc001_identity_web';
// Fresh service only. No DROP, no real data, never connect to a configured host.
$admin->query("CREATE DATABASE `$writeSchema`");
$admin->query("CREATE DATABASE `$readSchema`");
$admin->select_db($writeSchema);
$schema = file_get_contents(dirname($root).'/web/database/bootstrap/web_dev_2026-10-10.sql');
foreach (['inscripcions','curs','jornades','regal','aula','informacio'] as $table) {
    $pattern = '/CREATE TABLE `'.preg_quote($table,'/').'` \([\s\S]*?\) ENGINE=MyISAM[^;]+;/';
    if (!preg_match($pattern,$schema,$match)) throw new RuntimeException('Missing actual WEB schema: '.$table);
    $admin->query($match[0]);
    // Test connector schema names differ; the read-only views expose the very
    // same physical fixture rows, not a separately seeded copy.
    $admin->query("CREATE SQL SECURITY DEFINER VIEW `$readSchema`.`$table` AS SELECT * FROM `$writeSchema`.`$table`");
}
$admin->query("CREATE USER 'cert_ci_reader'@'%' IDENTIFIED BY 'certificate-ci-reader'");
$admin->query("CREATE USER 'cert_ci_writer'@'%' IDENTIFIED BY 'certificate-ci-writer'");
$admin->query("GRANT SELECT ON `$readSchema`.* TO 'cert_ci_reader'@'%'");
$admin->query("GRANT SELECT ON `$writeSchema`.* TO 'cert_ci_writer'@'%'");
$admin->query("GRANT UPDATE (`OBS CERT`) ON `$writeSchema`.inscripcions TO 'cert_ci_writer'@'%'");
foreach ([
    'SIF_LEGACY_DB_DSN'=>"mysql:host=127.0.0.1;port=$port;dbname=$readSchema;charset=utf8mb4",
    'SIF_LEGACY_DB_USER'=>'cert_ci_reader','SIF_LEGACY_DB_PASSWORD'=>'certificate-ci-reader',
    'INTRA_LEGACY_WEB_DB_HOST'=>'127.0.0.1','INTRA_LEGACY_WEB_DB_PORT'=>(string)$port,
    'INTRA_LEGACY_WEB_DB_NAME'=>$writeSchema,'INTRA_LEGACY_WEB_DB_USER'=>'cert_ci_writer',
    'INTRA_LEGACY_WEB_DB_PASSWORD'=>'certificate-ci-writer',
] as $key=>$value) putenv($key.'='.$value);

$admin->query("INSERT INTO curs (ID_CURS,ANY,MES,CURS,NOM_CURS,DATAI,DATAF,HORES,ID_PREU,ESTAT) VALUES
 ('c1',2026,'01','COURSE','Curs de prova',CURRENT_DATE-INTERVAL 30 DAY,CURRENT_DATE-INTERVAL 5 DAY,30,1,'T'),
 ('c2',2026,'01','ACTIVE','Curs actiu',CURRENT_DATE-INTERVAL 1 DAY,CURRENT_DATE+INTERVAL 5 DAY,30,1,'1'),
 ('c3',2026,'01','COLLISION','Curs ambigu',CURRENT_DATE-INTERVAL 5 DAY,CURRENT_DATE-INTERVAL 1 DAY,30,1,'T')");
$admin->query("INSERT INTO jornades
 (ID,CODI_CURS,ANY,MES,TITOL,HORES,ID_PREU,DATAI,DATAF,CIUTAT,PRESENTACIO,DESTINATARIS,OBJECTIUS,PROGRAMA,PONENTS,LLOC,ID_IMG_LARGE,ID_IMG_SMALL,ID_AMIGABLE,ESTAT,CURS_ESCOLAR,GTAF,FISS,DATA_RESOL) VALUES
 (11,'JFINAL',2026,'01','Jornada de prova',8,1,CURRENT_DATE-INTERVAL 4 DAY,CURRENT_DATE-INTERVAL 3 DAY,'','', '', '', '', '', '',1,1,1,1,'2026/2027',NULL,'F01',NULL),
 (12,'JUPCOMING',2026,'01','Jornada futura',6,1,CURRENT_DATE+INTERVAL 4 DAY,CURRENT_DATE+INTERVAL 5 DAY,'','', '', '', '', '', '',1,1,1,1,'2026/2027',NULL,NULL,NULL),
 (13,'COLLISION',2026,'01','Jornada ambigua',6,1,CURRENT_DATE-INTERVAL 4 DAY,CURRENT_DATE-INTERVAL 3 DAY,'','', '', '', '', '', '',1,1,1,1,'2026/2027',NULL,NULL,NULL),
 (14,'JGTAF',2026,'01','Jornada reconeguda',8,1,CURRENT_DATE-INTERVAL 4 DAY,CURRENT_DATE-INTERVAL 3 DAY,'','', '', '', '', '', '',1,1,1,1,'2026/2027','GTAF-TEST',NULL,'2026-01-01')");
$admin->query("INSERT INTO inscripcions
 (ID,ANY,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,TELEFON,A_PAGAR,PAGAMENT,`INSC CURS`,CERTIFICAT,`OBS CERT`,TIPUS_INSC,usuari) VALUES
 (1,2026,'01','COURSE',NOW(),'Prova','Certificat','test@example.invalid','00000000T','Carrer de prova','00000','Prova',0,50,50,'1','APTE',NULL,'I',1),
 (2,2026,'01','ACTIVE',NOW(),'Prova','Certificat','test@example.invalid','00000000T','Carrer de prova','00000','Prova',0,50,10,'1',NULL,NULL,'I',1),
 (3,2026,'01','JFINAL',NOW(),'Prova','Certificat','test@example.invalid','00000000T','Carrer de prova','00000','Prova',0,50,50,'1','APTE','Nota: prova','I',1),
 (4,2026,'01','JUPCOMING',NOW(),'Prova','Certificat','test@example.invalid','00000000T','Carrer de prova','00000','Prova',0,50,50,'0',NULL,NULL,'I',1),
 (5,2026,'01','COLLISION',NOW(),'Prova','Certificat','test@example.invalid','00000000T','Carrer de prova','00000','Prova',0,50,50,'1','APTE',NULL,'I',1),
 (6,2026,'01','JGTAF',NOW(),'Prova','Certificat','test@example.invalid','00000000T','Carrer de prova','00000','Prova',0,50,50,'1','APTE',NULL,'I',1),
 (7,2026,'01','COURSE',NOW(),'Prova','Certificat','test@example.invalid','00000000T','Carrer de prova','00000','Prova',0,0,0,'1','APTE',NULL,'R',1),
 (8,2026,'01','COURSE',NOW(),'Prova','Certificat','test@example.invalid','00000000T','Carrer de prova','00000','Prova',0,50,50,'1','no aprovat',NULL,'I',1)");

require_once $root.'/app/IntranetAcademicCertificateService.php';
require_once $root.'/app/Intranet.php';
require_once $root.'/app/Date.php';
require_once $root.'/app/Text.php';
$intranet = new Intranet(serialize(null), true);
$service = IntranetAcademicCertificateService::class;
$dni = '00000000T';
$n = 0;
$check = static function (bool $ok,string $label) use (&$n):void {
    if (!$ok) throw new RuntimeException($label);
    ++$n;
};
$reject = static function(callable $fn,int $code,string $label) use ($check):void {
    try { $fn(); } catch (RuntimeException $error) { $check($error->getCode()===$code,$label); return; }
    throw new RuntimeException('Unexpected acceptance: '.$label);
};
$journal = static function(int $id) use ($admin):?string {
    return $admin->query("SELECT `OBS CERT` FROM inscripcions WHERE ID=".(int)$id)->fetch_row()[0];
};
$modes = $service::availableModes($dni);
$check($modes[1]==='FINAL' && $modes[2]==='INSCRIT' && $modes[3]==='FINAL' && $modes[4]==='INSCRIT' && $modes[6]==='FINAL','course and jornada modes');
$check(!array_key_exists(5,$modes) && !array_key_exists(7,$modes) && $modes[8]===null,'ambiguity, gift and rejected result fail closed');
$reject(fn()=>$service::assertEligible(5,'DIGITAL',$dni),404,'ambiguous edition');
$reject(fn()=>$service::assertEligible(7,'DIGITAL',$dni),404,'unauthorized gift');
$reject(fn()=>$service::assertEligible(1,'DIGITAL','00000000X'),404,'foreign DNI');
$reject(fn()=>$service::assertEligible(2,'DIGITAL',$dni),403,'unfinished course');

$render = static function(int $id,string $type,string $needle,string $suffix) use ($service,$intranet,$dni,$journal,$check):void {
    $before = $journal($id);
    $expected = $service::assertEligible($id,$type,$dni);
    $html = $service::preview($intranet,$id,$type,$dni);
    $check(str_contains($html,$needle),'original preview content '.$type);
    $check(preg_match('/data-academic-context="([a-f0-9]{64})"/',$html,$match)===1,'preview fingerprint');
    $check(trim((string)$before)==='' ?
        str_contains($html,'class="prisma-certificate-journal" hidden') && !str_contains($html,'Observacions de certificació') :
        str_contains($html,'Observacions de certificació') && str_contains($html,htmlspecialchars($before,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),
        'only actual OBS CERT displayed; hidden context retained');
    $check($journal($id)===$before,'preview is read-only');
    $pdf = $service::pdf($intranet,$id,$type,$dni,$expected,0,$match[1]);
    $check(str_starts_with($pdf,'%PDF-') && strlen($pdf)>1000,'Dompdf real output');
    $check($journal($id)===$before,'PDF render before journal');
    $service::recordDownload($id,$type,$dni,$expected);
    $after = $journal($id);
    $check($suffix==='' ? $after===$before : is_string($after) && str_ends_with($after,$suffix)
        && ($before===null || str_starts_with($after,$before.' - ')),'real MyISAM journal');
};
$render(1,'DIGITAL','Curs de prova','(D)');
$render(2,'INSCRIT','Curs actiu','(I)');
$render(3,'DIGITAL','Jornada de prova','(D)');
$render(3,'PAPER','F01','(P)');
$render(3,'SOBRE','CARRER DE PROVA','');
$render(4,'INSCRIT','Jornada futura','(I)');
$render(6,'DIGITAL','GTAF-TEST','(D)');
$admin->query("UPDATE jornades SET DATA_RESOL=NULL WHERE ID=14");
$reject(fn()=>$service::preview($intranet,6,'DIGITAL',$dni),503,'incomplete GTAF rejected');
$render(6,'APROFITAMENT','Jornada reconeguda','(A)');
$expected=$service::assertEligible(3,'DIGITAL',$dni);
$before=$journal(3);
$admin->query("UPDATE jornades SET TITOL='Canvi documental' WHERE ID=11");
$reject(fn()=>$service::recordDownload(3,'DIGITAL',$dni,$expected),409,'changed edition prevents stale journal');
$check($journal(3)===$before,'no stale mutation');

// Re-run the exact certificate owner using the existing canonical WEB
// account in disposable MySQL (not the deployed DEV environment). The
// earlier test-mode path still uses the original non-DEV connector.
$admin->query("CREATE DATABASE web_dev");
foreach (['inscripcions','curs','jornades','regal','aula','informacio'] as $table) {
    $admin->query("CREATE TABLE web_dev.\x60$table\x60 LIKE \x60$writeSchema\x60.\x60$table\x60");
    $admin->query("INSERT INTO web_dev.\x60$table\x60 SELECT * FROM \x60$writeSchema\x60.\x60$table\x60");
}
$admin->select_db('web_dev');
$admin->query("CREATE USER 'cert_dev_ci_reader'@'%' IDENTIFIED BY 'cert-dev-ci-reader'");
$admin->query("CREATE USER 'cert_dev_ci_shared'@'%' IDENTIFIED BY 'cert-dev-ci-shared'");
$admin->query("CREATE USER 'cert_dev_ci_dedicated'@'%' IDENTIFIED BY 'cert-dev-ci-dedicated'");
foreach (['reader','shared','dedicated'] as $account) {
    $admin->query("GRANT SELECT ON \x60web\\_dev\x60.* TO 'cert_dev_ci_$account'@'%'");
}
$admin->query("GRANT UPDATE (\x60OBS CERT\x60) ON web_dev.inscripcions TO 'cert_dev_ci_dedicated'@'%'");
// Real hosting can have broader legacy grants. They must not widen the
// application scope of the CERTIFICATE owner.
$admin->query("GRANT UPDATE (\x60OBS CERT\x60,PAGAMENT,NOM), INSERT, DELETE ON web_dev.inscripcions TO 'cert_dev_ci_shared'@'%'");
foreach ([
    'SIF_ENV'=>'development',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1',
    'SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_LEGACY_DB_DSN'=>"mysql:host=127.0.0.1;port=$port;dbname=web_dev;charset=utf8mb4",
    'SIF_LEGACY_DB_USER'=>'cert_dev_ci_reader','SIF_LEGACY_DB_PASSWORD'=>'cert-dev-ci-reader',
    'INTRA_LEGACY_WEB_DB_NAME'=>'web_dev','INTRA_LEGACY_WEB_DB_USER'=>'cert_dev_ci_shared',
    'INTRA_LEGACY_WEB_DB_PASSWORD'=>'cert-dev-ci-shared',
    'SIF_TRANSITIONAL_CERTIFICATE_DEV_USER'=>'cert_dev_ci_dedicated',
    'SIF_TRANSITIONAL_CERTIFICATE_DEV_PASSWORD'=>'cert-dev-ci-dedicated',
] as $key=>$value) putenv($key.'='.$value);
$check(TransitionalDedicatedWebWriter::requested(),'qualified fence remains requested in isolated DEV');
putenv('SIF_TRANSITIONAL_CERTIFICATE_DEV_USER');
putenv('SIF_TRANSITIONAL_CERTIFICATE_DEV_PASSWORD');
$admin->query("UPDATE inscripcions SET \x60OBS CERT\x60='   ' WHERE ID=2");
$expected=$service::assertEligible(2,'INSCRIT',$dni);
$html=$service::preview($intranet,2,'INSCRIT',$dni);
$check(str_contains($html,'class="prisma-certificate-journal" hidden') && !str_contains($html,'No consten anotacions.'),'whitespace-only notes hidden');
$check(preg_match('/data-academic-context="([a-f0-9]{64})"/',$html,$match)===1,'DEV reviewed context retained');
$bytes=$service::pdf($intranet,2,'INSCRIT',$dni,$expected,0,$match[1]);
$check(str_starts_with($bytes,'%PDF-'),'DEV actual PDF rendering');
$service::recordDownload(2,'INSCRIT',$dni,$expected);
$check(str_ends_with((string)$journal(2),'(I)'),'canonical existing WEB writer records original journal without dedicated credentials');
$before=$journal(2);
$writerFailure = static function(string $code,string $label) use ($service,$dni,$expected,$check,$journal,$before):void {
    try {
        $service::recordDownload(2,'INSCRIT',$dni,$expected);
    } catch (RuntimeException $error) {
        $check($error->getCode()===503 && $error->getMessage()===$code,$label);
        $check($journal(2)===$before,'rejected writer leaves journal intact');
        return;
    }
    throw new RuntimeException('Unexpected acceptance: '.$label);
};
// A broad canonical account cannot prepare any statement outside the
// exact two original CAS variants and the minimal read/probe.
$writer=$service::openJournalWriter();
try {
    $check($writer instanceof IntranetCertificateDevWebWriter && get_object_vars($writer)===[],
        'private DEV connection with no public raw mysqli handle');
    $writer->probe();
    $check(!(new ReflectionMethod($writer,'prepare'))->isPublic(),'no public arbitrary prepare or mutable statement');
    $prepare=new ReflectionMethod($writer,'prepare');
    foreach ([
        'UPDATE inscripcions SET PAGAMENT=? WHERE ID=?',
        'UPDATE inscripcions SET NOM=? WHERE ID=?',
        'UPDATE inscripcions SET `OBS CERT`=? WHERE ID=?',
        'INSERT INTO inscripcions (ID) VALUES (?)',
        'DELETE FROM inscripcions WHERE ID=?',
        'SELECT * FROM inscripcions',
        'SELECT 1; UPDATE inscripcions SET PAGAMENT=0',
        $service::journalUpdateSql('INSCRIT').' /* altered */',
    ] as $forbidden) {
        $reject(fn()=>$prepare->invoke($writer,$forbidden),503,'reject SQL outside certificate native scope');
    }
} finally { $writer->desconectarBD(); }
$check($journal(2)===$before,'preflight and rejected SQL leave the original journal unchanged');

putenv('INTRA_LEGACY_WEB_DB_PASSWORD');
$writerFailure('CERTIFICATE_WEB_WRITER_CONFIG','missing canonical bundle fails closed');
putenv('INTRA_LEGACY_WEB_DB_PASSWORD=certificate-ci-invalid-password');
$writerFailure('CERTIFICATE_WEB_WRITER_CONNECT','wrong canonical secret distinguished from grants');
putenv('INTRA_LEGACY_WEB_DB_PASSWORD=cert-dev-ci-shared');
putenv('SIF_TRANSITIONAL_CERTIFICATE_DEV_USER=cert_dev_ci_dedicated');
putenv('SIF_TRANSITIONAL_CERTIFICATE_DEV_PASSWORD=cert-dev-ci-dedicated');
$admin->query("REVOKE UPDATE (\x60OBS CERT\x60) ON web_dev.inscripcions FROM 'cert_dev_ci_shared'@'%'");
$writerFailure('CERTIFICATE_WEB_WRITER_VERIFY','missing required canonical column grant; no fallback to working dedicated account');
$admin->query("GRANT UPDATE (\x60OBS CERT\x60) ON web_dev.inscripcions TO 'cert_dev_ci_shared'@'%'");
$service::recordDownload(2,'INSCRIT',$dni,$expected);
$check(str_starts_with((string)$journal(2),(string)$before.' - ') && str_ends_with((string)$journal(2),'(I)'),
    'restoring canonical OBS CERT grant recovers the real writer');

$before=$journal(2);
$writer=$service::openJournalWriter();
$writer->desconectarBD();
$check($journal(2)===$before,'qualified open and close do not write');
$reject(fn()=>$writer->probe(),503,'closed session cannot read');

// Disposable service only: emulate a hosting default with strict mode
// missing. The owner hardens only its private session, retaining other modes.
$originalMode=$admin->query('SELECT @@GLOBAL.sql_mode')->fetch_row()[0];
try {
    $admin->query("SET GLOBAL sql_mode='NO_ENGINE_SUBSTITUTION'");
    $writer=$service::openJournalWriter();
    try {
        $writer->probe();
        $connection=(new ReflectionProperty($writer,'db'))->getValue($writer);
        $mode=explode(',',(string)$connection->query('SELECT @@SESSION.sql_mode')->fetch_row()[0]);
        $check(in_array('STRICT_TRANS_TABLES',$mode,true)&&in_array('NO_ENGINE_SUBSTITUTION',$mode,true),
            'non-strict hosting default hardened only in private session');
        $check($admin->query('SELECT @@GLOBAL.sql_mode')->fetch_row()[0]==='NO_ENGINE_SUBSTITUTION',
            'runtime did not alter global mode');
    } finally { $writer->desconectarBD(); }
} finally {
    $admin->query("SET GLOBAL sql_mode='".$admin->real_escape_string($originalMode)."'");
}
$check($journal(2)===$before,'session qualification does not modify enrollment');

putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
$writer=$service::openJournalWriter();
try {
    $check($writer instanceof IntranetCertificateDevWebWriter,'no new gate required, scope also enforced with fence off');
    $reject(fn()=>(new ReflectionMethod($writer,'prepare'))->invoke($writer,'UPDATE inscripcions SET PAGAMENT=0'),503,'fence off does not open arbitrary SQL in DEV certificate owner');
} finally { $writer->desconectarBD(); }
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0');
$reject(fn()=>$service::openJournalWriter(),503,'incoherent requested fence cannot qualify');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_DB_USER=cert_dev_ci_shared');
$reject(fn()=>$service::openJournalWriter(),503,'fiscal credential collision not allowed');
putenv('SIF_DB_USER');

// The same physical DEV account can also be the existing canonical reader
// when the DSN is explicitly the same. The reader remains query-only.
putenv('SIF_LEGACY_DB_USER=cert_dev_ci_shared');
putenv('SIF_LEGACY_DB_PASSWORD=cert-dev-ci-shared');
$expected=$service::assertEligible(4,'INSCRIT',$dni);
$service::recordDownload(4,'INSCRIT',$dni,$expected);
$check(str_ends_with((string)$journal(4),'(I)'),'canonical WEB read/write identity on distinct scoped sessions');

// Projection flag remains independently honored. Use the actual columns
// required by the existing journal query, no correction is fabricated.
$admin->query("CREATE TABLE academic_identity_projection_history (
 ENROLLMENT_ID INT NOT NULL, REVISION INT NOT NULL, HISTORICAL_DNI VARCHAR(32),
 HISTORICAL_EMAIL VARCHAR(255), HISTORICAL_IDPAG INT, ANCHOR_SHA256 CHAR(64),
 ACADEMIC_DNI VARCHAR(32), ACADEMIC_EMAIL VARCHAR(255), DOCUMENT_TYPE VARCHAR(32),
 ISSUER_COUNTRY VARCHAR(2), PRIMARY KEY (ENROLLMENT_ID,REVISION)) ENGINE=InnoDB");
putenv('INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED=1');
$expected=$service::assertEligible(1,'DIGITAL',$dni);
$check(isset($expected['projection_revision'])&&$expected['projection_revision']===0,'projected context revision preserved');
$writer=$service::openJournalWriter();
try {
    $reject(fn()=>(new ReflectionMethod($writer,'prepare'))->invoke($writer,$service::journalUpdateSql('DIGITAL')),503,'unprojected CAS forbidden when projection is on');
    $writer->acquireProjectionLock();
    $projected=$service::journalUpdateSql('DIGITAL',$writer->projectionAnchor());
    $stmt=(new ReflectionMethod($writer,'prepare'))->invoke($writer,$projected);
    $stmt->close();
} finally { $writer->desconectarBD(); }
$before=$journal(1);
$service::recordDownload(1,'DIGITAL',$dni,$expected);
$check(str_starts_with((string)$journal(1),(string)$before.' - '),'projected real CAS records certificate with lock');
$check((int)$admin->query("SELECT IS_FREE_LOCK('prisma:academic-identity-projection')")->fetch_row()[0]===1,'projection lock released');
putenv('INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED=0');

// DEV reuse does not change PRE/PROD credential selection or exact physical
// grant policies. No connection to those environments is made.
foreach (['preproduction'=>'PRE','production'=>'PROD'] as $mode=>$suffix) {
    putenv('SIF_ENV='.$mode);
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED=1');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED=1');
    $config=['host'=>'127.0.0.1','port'=>$port,'name'=>$suffix==='PRE'?'web_pre':'gestio','user'=>'legacy-other','password'=>'legacy-other-secret'];
    $reject(fn()=>TransitionalDedicatedWebWriter::certificateDevSettings(),503,'DEV reuse denied outside DEV');
    putenv('SIF_TRANSITIONAL_CERTIFICATE_'.$suffix.'_USER');
    putenv('SIF_TRANSITIONAL_CERTIFICATE_'.$suffix.'_PASSWORD');
    $reject(fn()=>TransitionalDedicatedWebWriter::settings('CERTIFICATE',$config),503,'dedicated credentials still required outside DEV');
    putenv('SIF_TRANSITIONAL_CERTIFICATE_'.$suffix.'_USER=certificate-'.$suffix);
    putenv('SIF_TRANSITIONAL_CERTIFICATE_'.$suffix.'_PASSWORD=certificate-secret-'.$suffix);
    $settings=TransitionalDedicatedWebWriter::settings('CERTIFICATE',$config);
    $check($settings['user']==='certificate-'.$suffix && $settings['password']==='certificate-secret-'.$suffix,
        'dedicated PRE/PROD account selection unchanged');
}
echo 'ACADEMIC CERTIFICATE MYSQL: '.$n.' PASS / 0 FAIL (real isolated MySQL, legacy templates, PDF; no DEV HTTP)'.PHP_EOL;
