<?php
declare(strict_types=1);
// No database connection, no business effects. Inspect the live source
// catalogue and native statement declaration; flag change is process-local.
require __DIR__.'/../app/Cur010LegacySqlCatalogue.php';
require __DIR__.'/../app/TransitionalLegacyWriterGuard.php';
require __DIR__.'/../app/Cur010ScopedLegacyStatement.php';
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$source=file_get_contents(__DIR__.'/../app/Intranet.php');
preg_match_all('/"([^"]+)"\s*=>\s*"([^"]+)"\s*,/s',$source,$matches,PREG_SET_ORDER);
$catalogue=[];
foreach($matches as $m) if(Cur010LegacySqlCatalogue::protectedMutation($m[2])) $catalogue[$m[1]]=$m[2];
check(count($catalogue)===48,'48 catalogue SQL fingerprints');
$catalogue['inlineCourseChangePaymentProjection']="UPDATE inscripcions SET PAGAMENT = ?, `DATA PAG` = ?, FRACCIONAT = ?, pag_observacions = ? WHERE ID = ? AND `INSC CURS` = '0'";
$previousEnv=getenv('SIF_ENV');$previousFence=getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV');
try {
    putenv('SIF_ENV=development');putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
    $counts=['OWNER'=>0,'OWNER_EXACT_EDITION'=>0,'NEW_EDITION'=>0,'COURSE_ID'=>0,'ENROLLMENT_ID'=>0];
    foreach($catalogue as $key=>$sql) {
        $p=Cur010LegacySqlCatalogue::policy($sql);
        check(is_array($p)&&$p[0]===$key&&$p[2]===substr_count($sql,'?'),'catalogue '.$key);
        $counts[$p[1]]++;
        try {TransitionalLegacyWriterGuard::assertSql($sql);$old=true;}catch(RuntimeException $e){$old=false;}
        if ($p[1]==='OWNER') check(!$old||$key==='updEstatCurs','existing owner gate '.$key);
        else check($old,'original shared writer policy preserved '.$key);
    }
    check(array_sum($counts)===49&&$counts===['OWNER'=>30,'OWNER_EXACT_EDITION'=>4,'NEW_EDITION'=>1,'COURSE_ID'=>1,'ENROLLMENT_ID'=>13],'49 exact classifications, state owner tightened');
    foreach(['updDataBloqueig','updDataQualificacio','updDataValoracio','updDataValoracioFISS'] as $name)
        check(Cur010LegacySqlCatalogue::policy(str_replace('LIKE ?', '= ?', $catalogue[$name]))[1]==='COURSE_ID','exact edition variant '.$name);
    check(Cur010LegacySqlCatalogue::policy($catalogue['updCertInscr']." AND (CERTIFICAT IS NULL OR CERTIFICAT = '')")[1]==='ENROLLMENT_ID','certificate variant exact');
    check(Cur010LegacySqlCatalogue::policy('UPDATE curs SET ESTAT=? WHERE ID_CURS=?')===null,'unreviewed edition mutation denied');
    check(Cur010LegacySqlCatalogue::policy('UPDATE inscripcions SET DNI=? WHERE ID=? OR 1=1')===null,'unreviewed enrollment predicate denied');
    check(Cur010WebEditionAdmission::leaseName('2027:01:ACO')==='cur010:'.substr(hash('sha256','edition:2027:01:ACO'),0,56),'same lease namespace');
    check((new ReflectionClass(Cur010ScopedLegacyStatement::class))->isSubclassOf(mysqli_stmt::class),'native statement compatible');
    $connector=file_get_contents(__DIR__.'/../app/LegacyConnexioWeb.php');
    check(substr_count($connector,'$this->prepareCur010($sentenciaSQL)')===2,'both legacy preparation entrypoints covered');
    check(!preg_match('/mysqli_stmt_execute\s*\(|->connexio->(?:query|prepare)\s*\(/',$source),'no procedural or raw connection bypass in Intranet.php');
    $statement=file_get_contents(__DIR__.'/../app/Cur010ScopedLegacyStatement.php');
    check(strpos($statement,'Cur010LegacyAdmissionSession::assertWrite(')<strpos($statement,'return parent::execute($params)'),'execution guard before mutation');
    check(substr_count($source,'$conWeb->assertCur010CourseAvailable($id2)')===3&&substr_count($source,'$conWeb->updateCur010CoursePair(')===2,'legacy course metadata workflows hold lease before paired writes');
    // PHP's references capture the value at execute, not bind.
    $capture=static function(mixed &...$vars):array{return $vars;};
    $actor='';$id=null;$bound=$capture($actor,$id);$actor='secretaria';$id=123;
    check(array_map(static fn($v)=>$v,$bound)===['secretaria',123],'late-bound values available');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
    check(!Cur010LegacyAdmissionSession::requested(),'OFF preserves legacy path');
} finally {
    putenv($previousEnv===false?'SIF_ENV':'SIF_ENV='.$previousEnv);
    putenv($previousFence===false?'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV':'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV='.$previousFence);
}
echo "CUR010 legacy catalogue contract PASS\n";
