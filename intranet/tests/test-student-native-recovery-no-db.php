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
$p=['NOM'=>'<img src=x onerror=x>','DNI'=>'TEST-1','PROVINCIA'=>'Barcelona'];
$e=[['ID'=>'42','CURS'=>'C1','ANY'=>'2026','MES'=>'12','Grup'=>'A','INSCRIT'=>'1'],['ID'=>'42" onclick="x']];
$h=IntranetStudentProfileRecovery::render($p,$e,'<script> B');
$check(str_contains($h,'Fitxa parcial')&&str_contains($h,'&lt;img')&&!str_contains($h,'<img'));
$check(str_contains($h,'v12-retry-profile')&&str_contains($h,'Torna a consultar la fitxa'));

$check(str_contains($h,'id="info-academic-42"')&&substr_count($h,'class="material-icons btn p-0 border-0 cns-academic-enrollment"')===1);
$check(!str_contains($h,'editar-apartat')&&!str_contains($h,'save-result')&&!str_contains($h,'prisma-edit-general'));
$check(str_contains(IntranetStudentProfileRecovery::render($p,null,'Test'),'No s’ha pogut recuperar'));
$check(str_contains(IntranetStudentProfileRecovery::PROFILE_SQL,'BINARY DNI=BINARY ?'));
$check(str_contains(IntranetStudentProfileRecovery::ENROLLMENTS_SQL,'BINARY DNI=BINARY ?'));
$check(str_contains(IntranetStudentProfileRecovery::ENROLLMENTS_SQL,'LIMIT 2001'));
$notes=IntranetStudentNotesReader::render([['ID'=>1,'qui'=>'Test','data'=>'2026-12-26','observacio'=>'<unsafe>']],false);
$recovered=IntranetStudentProfileRecovery::render($p+['TIPUS_DOCUMENT'=>'NIE','PAIS_EMISSOR_DOCUMENT'=>'ES','PAIS_DOMICILI'=>'FR'],$e,'Test',$notes);
$check(str_contains($recovered,'NIE')&&str_contains($recovered,'País emissor')&&str_contains($recovered,'Inscrit [1]'));
$check(str_contains($recovered,'&lt;unsafe&gt;')&&!str_contains($recovered,'<unsafe>'));
$check(!str_contains($recovered,'amagar-observacio')&&!str_contains($recovered,'afegir-observacio'));
$check(str_contains(IntranetStudentProfileRecovery::render($p,null,'Test',$notes),'&lt;unsafe&gt;'));
echo "STUDENT_NATIVE_RECOVERY: $n PASS (no database)\n";
