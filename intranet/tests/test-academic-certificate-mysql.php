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

// Re-run the exact real writer under the qualified DEV boundary in this
// disposable MySQL service (not the deployed environment). The earlier
// test-mode connection deliberately bypasses the dedicated profile gate.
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
$check(TransitionalDedicatedWebWriter::requested(),'qualified dedicated writer required in isolated DEV');
$admin->query("UPDATE inscripcions SET \x60OBS CERT\x60='   ' WHERE ID=2");
$expected=$service::assertEligible(2,'INSCRIT',$dni);
$html=$service::preview($intranet,2,'INSCRIT',$dni);
$check(str_contains($html,'class="prisma-certificate-journal" hidden') && !str_contains($html,'No consten anotacions.'),'whitespace-only notes hidden');
$check(preg_match('/data-academic-context="([a-f0-9]{64})"/',$html,$match)===1,'DEV reviewed context retained');
$bytes=$service::pdf($intranet,2,'INSCRIT',$dni,$expected,0,$match[1]);
$check(str_starts_with($bytes,'%PDF-'),'DEV actual PDF rendering');
$service::recordDownload(2,'INSCRIT',$dni,$expected);
$check(str_ends_with((string)$journal(2),'(I)'),'qualified dedicated writer records original journal');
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
putenv('SIF_TRANSITIONAL_CERTIFICATE_DEV_PASSWORD');
$writerFailure('CERTIFICATE_WEB_WRITER_CONFIG','missing dedicated credentials fail closed, no shared writer fallback');
putenv('SIF_TRANSITIONAL_CERTIFICATE_DEV_PASSWORD=certificate-ci-invalid-password');
$writerFailure('CERTIFICATE_WEB_WRITER_CONNECT','wrong dedicated secret distinguished from grants');
putenv('SIF_TRANSITIONAL_CERTIFICATE_DEV_PASSWORD=cert-dev-ci-dedicated');
$admin->query("REVOKE UPDATE (\x60OBS CERT\x60) ON web_dev.inscripcions FROM 'cert_dev_ci_dedicated'@'%'");
$writerFailure('CERTIFICATE_WEB_WRITER_VERIFY','missing required column grant distinguished from connection');
$admin->query("GRANT UPDATE (\x60OBS CERT\x60) ON web_dev.inscripcions TO 'cert_dev_ci_dedicated'@'%'");
$service::recordDownload(2,'INSCRIT',$dni,$expected);
$check(str_starts_with((string)$journal(2),(string)$before.' - ') && str_ends_with((string)$journal(2),'(I)'),
    'restoring exact grant recovers the real dedicated writer');
echo 'ACADEMIC CERTIFICATE MYSQL: '.$n.' PASS / 0 FAIL (real isolated MySQL, legacy templates, PDF; no DEV HTTP)'.PHP_EOL;
