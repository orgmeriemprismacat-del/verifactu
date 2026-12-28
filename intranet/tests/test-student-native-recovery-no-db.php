<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404); exit(2);}
require_once dirname(__DIR__).'/app/IntranetStudentListReader.php';
require_once dirname(__DIR__).'/app/IntranetStudentProfileRecovery.php';
$n=0;
$check=static function(bool $ok) use (&$n):void {if (!$ok) throw new RuntimeException('Native student view contract');++$n;};
$rows=[['TEST-2','Z','Z'],['TEST-1','<script>alert(1)</script>','A&"'],["BAD' onclick='x",'Name','B']];
$html=IntranetStudentListReader::render($rows,'cog',1);
$check(strpos($html,'TEST-1')<strpos($html,'TEST-2'));
$check(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'));
$check(str_contains($html,'BAD&#039; onclick=&#039;x')&&!str_contains($html,"id='BAD'"));
$check(str_contains($html,'id="th-cog" class="sorting asc"'));
$check(strpos(IntranetStudentListReader::render($rows,'cog',0),'TEST-2')<strpos(IntranetStudentListReader::render($rows,'cog',0),'TEST-1'));
$p=['ID'=>44,'NOM'=>'<img src=x onerror=x>','DNI'=>'TEST-1','PROVINCIA'=>'Barcelona'];
$raw=[
    ['ID'=>'44','DNI'=>'TEST-1','VISIBLE_ORIGINAL'=>0,'INSCRIT'=>'D'],
    ['ID'=>'43','DNI'=>'TEST-1','VISIBLE_ORIGINAL'=>'0','INSCRIT'=>null],
    ['ID'=>'42','DNI'=>'TEST-1','VISIBLE_ORIGINAL'=>'1','CURS'=>'C1','ANY'=>'2026','MES'=>'12','Grup'=>'A','INSCRIT'=>'1','TIPUS_INSC'=>'P'],
    ['ID'=>'41','DNI'=>'TEST-1','VISIBLE_ORIGINAL'=>1,'CURS'=>'C2','ANY'=>'2026','MES'=>'11','Grup'=>'B','INSCRIT'=>'0','TIPUS_INSC'=>'R'],
];
$e=IntranetStudentProfileRecovery::visibleEnrollments($raw,'TEST-1',44);
$check(array_column($e,'ID')===['42','41']);
$h=IntranetStudentProfileRecovery::render($p,$e,'<script> B');
$check(str_contains($h,'Fitxa parcial')&&str_contains($h,'&lt;img')&&!str_contains($h,'<img'));
$check(str_contains($h,'data-v12-anchor-id="44"')&&str_contains($h,'id="v12-recovered-dni">TEST-1'));
$check(str_contains($h,'id="observacions-generals"')&&str_contains($h,'data-v12-notes-readonly="1"')&&str_contains($h,'data-v12-notes-state="unavailable"')&&str_contains($h,'v12-retry-notes'));
$check(str_contains($h,'v12-retry-profile')&&str_contains($h,'Torna a consultar la fitxa'));

$check(str_contains($h,'id="scope-info-42"')&&substr_count($h,'class="material-icons btn p-0 border-0 v12-scoped-info"')===2);
$check(!str_contains($h,'cns-academic-enrollment')&&!str_contains($h,'v3-wallet')&&!str_contains($h,'scope-info-44')&&!str_contains($h,'scope-info-43'));
$check(str_contains($h,'lightPurple">PACK')&&str_contains($h,'lightGreen">REGAL')&&str_contains($h,'v3-green">INSCRIT')&&str_contains($h,'v3-amber">NO INSCRIT'));
$check(str_contains($h,'2 registres')&&str_contains($h,'v12-recovery-enrollment-table'));
$check(str_contains(IntranetStudentProfileRecovery::render($p,[],'Test'),'No hi ha inscripcions consultables'));
foreach ([
    [[$raw[0],array_replace($raw[2],['DNI'=>'test-1'])],44,503],
    [[$raw[0],$raw[0]],44,503],
    [[$raw[2]],44,409],
    [[],44,409],
    [array_fill(0,2001,$raw[0]),44,503],
    [[$raw[0],array_replace($raw[2],['VISIBLE_ORIGINAL'=>null])],44,503],
] as [$rows,$anchor,$code]) {
    try {IntranetStudentProfileRecovery::visibleEnrollments($rows,'TEST-1',$anchor); $check(false);}
    catch (RuntimeException $error) {$check($error->getCode()===$code);}
}
$check(!str_contains($h,'editar-apartat')&&!str_contains($h,'save-result')&&!str_contains($h,'prisma-edit-general'));
$check(str_contains(IntranetStudentProfileRecovery::render($p,null,'Test'),'No s’ha pogut recuperar'));
$check(str_contains(IntranetStudentProfileRecovery::PROFILE_SQL,'BINARY DNI=BINARY ?'));
$check(str_contains(IntranetStudentProfileRecovery::ENROLLMENTS_SQL,'BINARY DNI=BINARY ?'));
$check(str_contains(IntranetStudentProfileRecovery::ENROLLMENTS_SQL,'LIMIT 2001'));
$check(str_contains(IntranetStudentProfileRecovery::ENROLLMENTS_SQL,"CASE WHEN `INSC CURS`!='D'")&&!str_contains(IntranetStudentProfileRecovery::ENROLLMENTS_SQL,'ENTITAT'));
$notes=IntranetStudentNotesReader::render([['ID'=>1,'qui'=>'Test','data'=>'2026-12-26','observacio'=>'<unsafe>']],false);
$recovered=IntranetStudentProfileRecovery::render($p+['TIPUS_DOCUMENT'=>'NIE','PAIS_EMISSOR_DOCUMENT'=>'ES','PAIS_DOMICILI'=>'FR'],$e,'Test',$notes);
$check(str_contains($recovered,'NIE')&&str_contains($recovered,'País emissor')&&str_contains($recovered,'INSCRIT'));
$check(str_contains($recovered,'&lt;unsafe&gt;')&&!str_contains($recovered,'<unsafe>'));
$check(!str_contains($recovered,'amagar-observacio')&&!str_contains($recovered,'afegir-observacio'));
$check(str_contains(IntranetStudentProfileRecovery::render($p,null,'Test',$notes),'&lt;unsafe&gt;'));
echo "STUDENT_NATIVE_RECOVERY: $n PASS (no database)\n";
