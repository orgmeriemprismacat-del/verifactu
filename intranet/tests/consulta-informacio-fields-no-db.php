<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once dirname(__DIR__).'/app/IntranetEnrollmentAcademicReader.php';
use IntranetConsultaInformacioFields as Fields;
$count=0;
$check=static function(bool $ok,string $why) use (&$count):void {
    if (!$ok) throw new RuntimeException($why);++$count;
};
foreach (['0'=>'No inscrit','1'=>'Inscrit','X'=>'Baixa','C'=>'Canvi','D'=>'Duplicat','M'=>'Morós'] as $raw=>$expected)
    $check(Fields::label('INSCRIT',$raw)===$expected.' ['.$raw.']','Enrollment status '.$raw);
foreach ([0,1,2] as $n) $check(str_ends_with(Fields::label('GENERAT',$n),'['.$n.']'),'Raw generation code');
$check(str_contains(Fields::label('GENERAT',2),'significat exacte no acreditat'),'No invented meaning for 2');
$check(str_contains(Fields::label('GENERAT',1),'no acredita emissió PDF'),'Not PDF proof');
$check(Fields::label('CERTIFICAT',null)!==Fields::label('CERTIFICAT',''),'NULL distinct from empty, no proof of completion');
$check(Fields::label('CERTIFICAT','no aprovat')==='no aprovat','Literal certificate outcome preserved');
$check(Fields::label('GENERAT',null)==='—' && Fields::label('GENERAT','')==='—','Unknown cannot mean zero');
$check(Fields::label('PERENNE','X')!==Fields::label('PERENNE',0),'Default X not pending upload');
$check(Fields::label('INSC_MAILING','C')==='Valor original no interpretat [C]','Historical value preserved');
$check(Fields::label('TIPUS_INSC','G')==='Grup [G]','Group not individual');
$check(Fields::label('ESTAT','0')==='Anul·lat [0]','Administrative status distinct from calendar');
$sql=Fields::enrollmentSql(['TIPUS_DOCUMENT','PAIS_DOMICILI','untrusted']);
$check(str_contains($sql,'`TIPUS_DOCUMENT`') && str_contains($sql,'NULL AS `PAIS_EMISSOR_DOCUMENT`') &&
    str_contains($sql,'`PAIS_DOMICILI`') && !str_contains($sql,'untrusted'),'Optional schema only');
$check(str_contains($sql,'BINARY DNI = BINARY ?'),'Exact scope');
$e=['ID'=>11,'ANY'=>2026,'MES'=>'12','CURS'=>'TEST','Grup'=>'B','INSCRIT'=>'1','GENERAT'=>0,'NOM'=>'Exemple',
    'PERENNE'=>'0','INSC_MAILING'=>'1','DATA_INSC'=>'2026-12-01 09:00:00','TIPUS_INSC'=>'I','DNI'=>'TEST-X',
    'TIPUS_DOCUMENT'=>'NIE','PAIS_EMISSOR_DOCUMENT'=>'ES','PAIS_DOMICILI'=>'FR'];
$c=['SOURCE'=>'curs','ID_CURS'=>'2026TEST12','ROOM'=>'B','TITOL'=>'Prova','ESTAT'=>'1'];
$url='/curs/mostrar-curs/?any=2026&mes=12&curs=TEST';
$check(Fields::editionUrl($e,$c)===$url,'Existing route with exact edition');
$check(Fields::editionUrl($e,array_replace($c,['ROOM'=>'A']))===null,'Wrong classroom');
$check(Fields::editionUrl($e,array_replace($c,['SOURCE'=>'jornades']))===null,'Journal has no edition link');
$check(Fields::editionUrl(array_replace($e,['CURS'=>'../']),$c)===null,'Invalid course');
$check(Fields::tutorNames([['NOM'=>'A','COGNOMS'=>'B'],['NOM'=>'C','COGNOMS'=>'D']])==='A B | C D','All tutors');
$check(Fields::sameEnrollment($e,$e),'Stable snapshot');
$closed=array_replace($e,['INSCRIT'=>'C','PERENNE'=>'X','DATA_BAIXA'=>'2026-12-20 11:00:00','MOTIU_BAIXA'=>'Canvi','QUI_BAIXA'=>'Test']);
$check(!Fields::sameEnrollment($e,$closed),'Change detected');
$low=array_replace($closed,['INSCRIT'=>'X','MOTIU_BAIXA'=>'Baixa']);
$check(!Fields::sameEnrollment($closed,$low),'Cancellation detected');
$dest=array_replace($e,['ID'=>12,'CURS'=>'OTHER','MES'=>'01','ANY'=>2027,'INSCRIT'=>'0']);
$check(!Fields::sameEnrollment($e,$dest) && Fields::editionUrl($dest,$c)===null,'Destination never substitutes source');
$html=IntranetEnrollmentAcademicReader::render($closed,$c,[],2,['status'=>'course','course_id'=>'42']);
foreach (['Canvi [C]','Estat X','20/12/2026 11:00:00','NIE','FR','2026TEST12B','any=2026&amp;mes=12&amp;curs=TEST'] as $needle)
    $check(str_contains($html,$needle),'Rendered '.$needle);
$check(!str_contains($html,'mode=grade') && !str_contains($html,'outline/user.php'),'No unproven personal Moodle navigation');
$bad=IntranetEnrollmentAcademicReader::render(array_replace($low,['GENERAT'=>'<script>']),$c,[],2);
$check(str_contains($bad,'Baixa [X]') && str_contains($bad,'&lt;script&gt;') && !str_contains($bad,'<script>'),'Historical and escaped');
$check(substr_count($html,'>DATA INSC</p>')===1 && str_contains($html,'id="prisma-academic-field-nom"'),'Shared tabs/editor contract intact');
$check(substr_count($html,'data-tab="1"')===4 && substr_count($html,'data-tab="2"')===4,'Explicit native personal and enrollment groups');
$check(substr_count($html,'class="v12-field-label"')===38,'All ten course and 28 enrollment fields rendered once');
$check(substr_count($html,'id="prisma-academic-field-nom"')===1 && substr_count($html,'id="prisma-academic-field-obs_cert"')===1,'Stable bounded editor IDs');
$ready=['status'=>'ready','course_id'=>'42','user_id'=>'17'];
$restricted=Fields::restrictCampus($ready,false);
$check($restricted===['status'=>'course','course_id'=>'42'],'Ambiguous personal account preserves only course links');
$check(Fields::restrictCampus($ready,true)===$ready,'Verified personal account retains links');
$html=IntranetEnrollmentAcademicReader::render($e,$c,[],2,$restricted);
$check(!str_contains($html,'mode=grade') && !str_contains($html,'outline/user.php') && str_contains($html,'/course/view.php?id=42'),'Only course navigation remains');
$check(Fields::dateLabel('')==='No consta (buit)','Empty date');
$check(Fields::dateLabel(null)==='No consta (NULL)','Null date');
$check(Fields::dateLabel('0000-00-00')==='No consta (data zero)','Zero date');
$check(Fields::dateLabel('2026-02-29')==='Data original no vàlida [2026-02-29]','Impossible date not normalized');
$check(Fields::dateLabel('2026-12-01 25:00:00')==='Data original no vàlida [2026-12-01 25:00:00]','Invalid time');
$check(Fields::dateLabel('2024-02-29 12:01:02')==='29/02/2024 12:01:02','Valid leap date and time');
$zero=IntranetEnrollmentAcademicReader::render($e,$c,[],0);
$missing=IntranetEnrollmentAcademicReader::render($e,$c,[],null);
$check(str_contains($zero,'>0</p>') && !str_contains($zero,'Recompte no disponible'),'Real zero preserved');
$check(str_contains($missing,'Recompte no disponible'),'Unavailable count explicitly labelled');
echo "CONSULTA_INFORMACIO_FIELDS: $count PASS (no DB)\n";

$pack='PACK|10 PACK_ORDINAL|1 PACK_BASE|200.00 PACK_DISCOUNT|0.00 PACK_DISCOUNT_PCT|0.00 PACK_TOTAL|200.00 RID|test RH1|test';
$check(Fields::isTechnicalPackObservation($pack),'recognized complete technical record');
$check(!Fields::isTechnicalPackObservation($pack.' Nota humana'),'mixed historical text retained');
$check(!Fields::isTechnicalPackObservation('Nota PACK|10'),'human text preserved');
$packHtml=IntranetEnrollmentAcademicReader::render(array_replace($e,['OBSERVACIONS'=>$pack]),$c,[],2);
$check(str_contains($packHtml,'Mostra el registre tècnic original') && str_contains($packHtml,$pack),'raw technical bytes remain visible on demand');
$campusError=IntranetEnrollmentAcademicReader::render($e,$c,[],2,['status'=>'unavailable','stage'=>'CONNECTION','reference'=>'0123456789abcdef']);
$check(str_contains($campusError,'No s’ha pogut connectar al campus.') && str_contains($campusError,'0123456789abcdef'),'safe campus stage and correlation');
echo "CONSULTA_INFORMACIO_FIELDS: optional metadata tests PASS (no DB)
";

$edition=['SOURCE'=>'curs','ID_CURS'=>'202612AB','ROOM'=>'A'];
$check(Fields::canUseSelectedEditionFollowup($edition,'202612AB','A'),'exact modern edition proof');
$check(!Fields::canUseSelectedEditionFollowup($edition,'202612AB','B'),'other group denied');
$check(!Fields::canUseSelectedEditionFollowup($edition,'202612AC','A'),'other course denied');
$check(!Fields::canUseSelectedEditionFollowup(array_replace($edition,['SOURCE'=>'cursos']),'202612AB','A'),'unverified catalog denied');
$check(str_contains(Fields::FOLLOWUP_SELECTED_EDITION_SQL,'NOT (BINARY i.DNI <=> BINARY ?)'),'identity conflict guard retained');
