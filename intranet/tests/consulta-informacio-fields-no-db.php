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
foreach (['>Canvi</p>','Pendent de revisar','20/12/2026 11:00:00','NIE','FR','2026TEST12B','any=2026&amp;mes=12&amp;curs=TEST'] as $needle)
    $check(str_contains($html,$needle),'Rendered '.$needle);
$check(!str_contains($html,'mode=grade') && !str_contains($html,'outline/user.php'),'No unproven personal Moodle navigation');
$bad=IntranetEnrollmentAcademicReader::render(array_replace($low,['GENERAT'=>'<script>']),$c,[],2,[],null,true);
$check(str_contains($bad,'>Baixa</p>') && str_contains($bad,'&lt;script&gt;') && !str_contains($bad,'<script>'),'Historical and escaped');
$check(substr_count($html,'>DATA D’INSCRIPCIÓ</p>')===1 && str_contains($html,'id="prisma-academic-field-nom"'),'Shared tabs/editor contract intact');
$check(substr_count($html,'data-tab="1"')===4 && substr_count($html,'data-tab="2"')===4,'Explicit native personal and enrollment groups');
$check(substr_count($html,'class="v12-field-label"')===36,'Eight course and 28 available enrollment fields rendered once');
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
$giftHtml=IntranetEnrollmentAcademicReader::render(array_replace($e,
    ['OBSERVACIONS'=>'REGAL SIF PENDENT','INSCRIT'=>null,'TIPUS_INSC'=>'R']),$c,[],2,
    ['status'=>'pending','fingerprint'=>'pending-test']);
$check(str_contains($giftHtml,'alta provisional') && !str_contains($giftHtml,'REGAL SIF PENDENT')
    && !str_contains($giftHtml,'data-gift-right-candidate') && !str_contains($giftHtml,'data-campus-fingerprint'),'pending gift is not a consumed right');
$packHtml=IntranetEnrollmentAcademicReader::render(array_replace($e,['OBSERVACIONS'=>$pack]),$c,[],2);
$check(str_contains($packHtml,'Mostra el registre tècnic original') && str_contains($packHtml,$pack),'raw technical bytes remain visible on demand');
$campusError=IntranetEnrollmentAcademicReader::render($e,$c,[],2,['status'=>'unavailable','stage'=>'CONNECTION','reference'=>'0123456789abcdef'],null,true);
$check(str_contains($campusError,'No s’ha pogut connectar al campus.') && str_contains($campusError,'0123456789abcdef'),'safe campus stage and correlation');
echo "CONSULTA_INFORMACIO_FIELDS: optional metadata tests PASS (no DB)
";

$edition=['SOURCE'=>'curs','ID_CURS'=>'202612AB','ROOM'=>'A'];
$check(Fields::canUseSelectedEditionFollowup($edition,'202612AB','A'),'exact modern edition proof');
$check(!Fields::canUseSelectedEditionFollowup($edition,'202612AB','B'),'other group denied');
$check(!Fields::canUseSelectedEditionFollowup($edition,'202612AC','A'),'other course denied');
$check(!Fields::canUseSelectedEditionFollowup(array_replace($edition,['SOURCE'=>'cursos']),'202612AB','A'),'unverified catalog denied');
$check(str_contains(Fields::CAMPUS_IDENTITY_CONFLICT_SQL,'NOT (BINARY DNI <=> BINARY ?)'),'identity conflict guard retained');

$dates=['DATAI'=>'2099-01-01','DATAF'=>'2099-02-01'];
$ordinary=IntranetEnrollmentAcademicReader::render($e,$c+$dates,[],2,['status'=>'absent']);
$technical=IntranetEnrollmentAcademicReader::render($e,$c+$dates,[],2,['status'=>'absent'],null,true);
foreach (['Curs no localitzat al Moodle actual.','Dades de l’edició i aules.','DNI, correu i document: referències'] as $message) {
    $check(!str_contains($ordinary,$message),'Operator-only message not in response to other users');
    $check(str_contains($technical,$message),'Operator-only message returned to verified owner');
}
$check(str_contains($technical,'info-technical-notice'),'Technical notices share scoped CSS class');
$check(str_contains($ordinary,'ESTAT DEL CURS')&&str_contains($ordinary,'Pendent de començar')&&
    !str_contains($ordinary,'ESTAT TEMPORAL DEL CURS')&&!str_contains($ordinary,'ESTAT DE L’EDICIÓ (WEB)'),'Requested status label and state only');
$courseOnly=substr($ordinary,0,strpos($ordinary,'id="prisma-academic-enrollment"'));
$check(!str_contains($courseOnly,'>AULA</p>')&&substr_count($ordinary,'>AULA</p>')===1,'Classroom solely in registration; compound course code preserved');
$check(str_contains($courseOnly,'2026TEST12B')&&substr_count($courseOnly,'info-course-arrow')===5,'Five arrows, including unavailable links');
$check(IntranetEnrollmentCourseNavigation::status('2026-03-01','2026-03-07',new DateTimeImmutable('2026-02-28',new DateTimeZone('Europe/Madrid')))==='Pendent de començar','Future');
$check(IntranetEnrollmentCourseNavigation::status('2026-03-01','2026-03-07',new DateTimeImmutable('2026-03-01',new DateTimeZone('Europe/Madrid')))==='En curs','Start inclusive');
$check(IntranetEnrollmentCourseNavigation::status('2026-03-01','2026-03-07',new DateTimeImmutable('2026-03-07',new DateTimeZone('Europe/Madrid')))==='En curs','End inclusive');
$check(IntranetEnrollmentCourseNavigation::status('2026-03-01','2026-03-07',new DateTimeImmutable('2026-03-08',new DateTimeZone('Europe/Madrid')))==='Acabat','Past');
$check(IntranetEnrollmentCourseNavigation::status('2026-02-29','2026-03-07')==='No disponible','Invalid dates not normalized');
$cancelled=IntranetEnrollmentAcademicReader::render($e,array_replace($c+$dates,['ESTAT'=>'0']),[],2);
$check(str_contains($cancelled,'>Anul·lat</p>'),'Explicit cancelled edition cannot appear upcoming');
$ordinaryErr=IntranetEnrollmentAcademicReader::render($e,$c,[],2,['status'=>'unavailable','stage'=>'CONNECTION','reference'=>'0123456789abcdef']);
$check(str_contains($ordinaryErr,'data-campus-retry="1"')&&!str_contains($ordinaryErr,'0123456789abcdef'),'Retry for all, private stage/reference for owner only');
require_once __DIR__.'/../app/IntranetStudentConsultationAccess.php';
putenv('SIF_ENV=development');
$check(IntranetStudentConsultationAccess::technicalNotices('meriem_developer'),'Exact authenticated DEV operator');
$check(!IntranetStudentConsultationAccess::technicalNotices('another_developer')&&!IntranetStudentConsultationAccess::technicalNotices('MERIEM_DEVELOPER'),'No broad developer or guessed actor access');
putenv('SIF_ENV=production');
$check(!IntranetStudentConsultationAccess::technicalNotices('meriem_developer'),'No DEV diagnostic rule abroad');
echo "CONSULTA_INFORMACIO_FIELDS: $count PASS (no DB)\n";

$compact=IntranetEnrollmentAcademicReader::class;
$check($compact::compactFieldValue('INSCRIPCIÓ',Fields::label('INSCRIT','0'))==='No inscrit','compact status');
$check($compact::compactFieldValue('AULA OBERTA',Fields::label('PERENNE','X'))==='Pendent de revisar','unknown X remains distinct');
$check($compact::compactFieldValue('AULA OBERTA',Fields::label('PERENNE','0'))==='No','unopened classroom');
$check($compact::compactFieldValue('CERTIFICAT',Fields::label('CERTIFICAT',null))==='—','no certificate evidence');
$check($compact::compactFieldValue('GENERAT',Fields::label('GENERAT',0))==='No generat','generation zero distinct');
$check($compact::compactFieldValue('GENERAT',Fields::label('GENERAT',1))==='Generat (registre WEB)','generation one not PDF proof');
$check($compact::compactFieldValue('GENERAT',Fields::label('GENERAT',2))==='Estat 2 · canvi de curs i baixa bloquejats','state two shows only verified restrictions');
$check($compact::compactFieldValue('DATA DE BAIXA',Fields::dateLabel('0000-00-00'))==='—','zero date presentation');
$check(!str_contains($ordinary,'No disponible en l’esquema actual'),'no missing optional schema message in form');
echo "CONSULTA_INFORMACIO_COMPACT_FIELDS PASS (no DB)\n";

$check(Fields::followup([['seguiment'=>null],['seguiment'=>'  ']])==='No consta seguiment acreditat per a aquest curs i usuari.','blank followup is absence');
$check(Fields::followup([['seguiment'=>'Nota A'],['seguiment'=>null],['seguiment'=>'Nota B']])==="Nota A\nNota B",'only actual notes in original order');
$check(Fields::followup([['wrong'=>'Nota A']])==='Seguiment acadèmic no disponible.','malformed followup is not absence');
$check(Fields::dateRangeLabel(null,'0000-00-00')==='—','missing full date range');
$check(Fields::dateRangeLabel('2026-12-01',null)==='01/12/2026 – —','partial course date range');

$marker='[SIF_CUR010_NATIVE:'.str_repeat('a',64).']';
$nativeRow=array_replace($e,['INSCRIT'=>'X','PERENNE'=>'X','MOTIU_BAIXA'=>'CURS ANUL·LAT','OBSERVACIONS'=>'Nota humana '.$marker]);
$check(Fields::nativeCancellationObservation($nativeRow['OBSERVACIONS'],'X','X','CURS ANUL·LAT')===['human'=>'Nota humana','marker'=>$marker],'owner exact terminal native marker');
$check(Fields::nativeCancellationObservation('Nota '.$marker.' text','X','X','CURS ANUL·LAT')===null,'marker not terminal: preserve all text');
$check(Fields::nativeCancellationObservation('Nota '.$marker,'0','X','CURS ANUL·LAT')===null,'other registration state remains unchanged');
$check(Fields::nativeCancellationObservation('Nota '.$marker,'X','0','CURS ANUL·LAT')===null,'other classroom state remains unchanged');
$check(Fields::nativeCancellationObservation('Nota '.$marker,'X','X','Altre motiu')===null,'other withdrawal reason remains unchanged');
$check(Fields::nativeCancellationObservation('Nota [SIF_CUR010_NATIVE:abc]','X','X','CURS ANUL·LAT')===null,'unknown format remains unchanged');
$nativeOrdinary=IntranetEnrollmentAcademicReader::render($nativeRow,$c,[],2);
$check(str_contains($nativeOrdinary,'Nota humana')&&!str_contains($nativeOrdinary,$marker),'human note only to ordinary modal');
$nativeOperator=IntranetEnrollmentAcademicReader::render($nativeRow,$c,[],2,[],null,true);
$check(str_contains($nativeOperator,'Mostra el marcador tècnic de la baixa')&&substr_count($nativeOperator,$marker)===1,'operator raw marker only on demand');
$nativePack=IntranetEnrollmentAcademicReader::render(array_replace($nativeRow,['OBSERVACIONS'=>$pack.' '.$marker]),$c,[],2,[],null,true);
$check(str_contains($nativePack,'Registre tècnic PACK')&&str_contains($nativePack,$pack)&&str_contains($nativePack,$marker),'PACK and native marker separated');

require_once dirname(__DIR__).'/app/IntranetEnrollmentKindReader.php';
use IntranetEnrollmentKindReader as Kind;
foreach (['I','R'] as $type) {
    $root=['TIPUS_INSC'=>$type];
    $gift=['ORIGEN'=>'SenderTest','DESTI'=>'TargetTest','CODE_SUFFIX'=>'1234','CODE_SNAPSHOT'=>'NotForDisplay'];
    $pending=Kind::render($root+['MARKERS'=>'REGAL SIF PENDENT'],[],[],$gift,'CONSUMED_VERIFIED');
    $check(str_contains($pending,'alta provisional') && !str_contains($pending,'SenderTest') && !str_contains($pending,'1234'),'pending gift privacy');
    $check(!str_contains(Kind::render($root,[],[],$gift,'UNAVAILABLE'),'SenderTest'),'unverified gift privacy');
    $verified=Kind::render($root,[],[],$gift,'CONSUMED_VERIFIED');
    $check(str_contains($verified,'••••1234') && !str_contains($verified,'NotForDisplay'),'masked gift');
    $historical=Kind::render($root,[],[],$gift,'HISTORICAL_WEB_ONLY');
    $check(str_contains($historical,'possible històric') && str_contains($historical,'••••1234')
        && !str_contains($historical,'dret consumit al SIF'),'legacy gift is not confirmed SIF entitlement');
    $moved=Kind::render($root,[],[],$gift,'RIGHT_TRANSFERRED');
    $check(str_contains($moved,'No és un nou bescanvi ni un saldo') && !str_contains($moved,'NotForDisplay'),'transferred gift is not a new gift or balance');
    foreach (['REVIEW','SIF_WITHOUT_WEB','RIGHT_MOVED','CHANGE_REVIEW','CHANGE_UNVERIFIED'] as $uncertain)
        $check(!str_contains(Kind::render($root,[],[],$gift,$uncertain),'SenderTest')
            && !str_contains(Kind::render($root,[],[],$gift,$uncertain),'1234'),'uncertain gift data remains private');
}
foreach (['P','G'] as $type) {
    $root=['TIPUS_INSC'=>$type,'ID'=>11,'IDPAG'=>123,'DNI'=>'TEST-X','ANY'=>2026,'MES'=>'12','CURS'=>'TEST'];
    $member=array_replace($root,['ID'=>12]);
    Kind::validateMembers($root,[$root,$member]);
    foreach ([['IDPAG'=>999],['ID'=>11],$type==='G'?['MES'=>'11']:['DNI'=>'TEST-Y']] as $invalid) {
        try {
            Kind::validateMembers($root,[$root,array_replace($member,$invalid)]);
            $check(false,'ambiguous family accepted');
        } catch(RuntimeException $error) { $check($error->getCode()===409,'ambiguous family blocked'); }
    }
}
echo "CONSULTA_INFORMACIO_GIFT_PACK_GROUP PASS (no DB)\n";

// #2031: a contradiction cannot disappear through punctuation or casing.
$packRoot=['TIPUS_INSC'=>'P','ID'=>11,'IDPAG'=>123,'DNI'=>'TEST-X','ANY'=>2026,'MES'=>'12',
    'CURS'=>'TEST','Grup'=>'B','ESTAT'=>'1','MARKERS'=>'PACK|10'];
$packMember=array_replace($packRoot,['ID'=>12,'MARKERS'=>'Notes;pack|10, PACK_ORDINAL|2']);
foreach (['Notes;PACK|99,','(pack|99)','PACK|10;PACK|99','PACK|2147483648','PACK|0'] as $markers) {
    $members=[$packRoot,array_replace($packMember,['MARKERS'=>$markers])];
    $evidence=['state'=>'VERIFIED','fingerprint'=>Kind::familyFingerprint($members),
        'origins'=>[['id'=>11,'origin'=>11],['id'=>12,'origin'=>12]]];
    foreach ([fn()=>Kind::validateMembers($packRoot,$members),fn()=>Kind::verifiedOrigins($packRoot,$members,$evidence)] as $validate) {
        try { $validate();$check(false,'contradictory PACK marker accepted'); }
        catch(RuntimeException $error) { $check($error->getCode()===409,'contradictory PACK marker blocked'); }
    }
}
foreach ([$packMember,array_replace($packMember,['MARKERS'=>'BACKPACK|99 PACK_ORDINAL|99;PACK|10.'])] as $valid) {
    $members=[$packRoot,$valid];
    Kind::validateMembers($packRoot,$members);
    $check(Kind::verifiedOrigins($packRoot,$members,['state'=>'VERIFIED','fingerprint'=>Kind::familyFingerprint($members),
        'origins'=>[['id'=>11,'origin'=>11],['id'=>12,'origin'=>12]]])===[11=>11,12=>12],'consistent PACK markers');
}
echo "CONSULTA_INFORMACIO_PACK_MARKERS PASS (no DB)\n";

// #2023: the modal's correction planner must preserve the historic scope.
require_once dirname(__DIR__).'/app/IntranetAcademicIdentityProjection.php';
$current=['dni'=>'TEST-A','correu'=>'old@example.invalid','document_type'=>null,'issuer_country'=>null];
$proposed=array_replace($current,['dni'=>' test-b ','correu'=>'New@example.invalid','document_type'=>'doc_id_estranger','issuer_country'=>'fr']);
$corrected=IntranetAcademicIdentityProjection::validate($current,$current,$proposed);
$check($corrected===['dni'=>'TEST-B','correu'=>'New@example.invalid','document_type'=>'DOC_ID_ESTRANGER','issuer_country'=>'FR'],'identity normalization');
$emailOnly=IntranetAcademicIdentityProjection::validate($current,$current,array_replace($current,['correu'=>'New@example.invalid']));
$check($emailOnly['dni']===$current['dni'] && $emailOnly['document_type']===null,'email-only does not invent document classification');
foreach ([[array_replace($current,['dni'=>'TEST-STALE']),$proposed,409],
          [$current,array_replace($proposed,['correu'=>'bad@']),422],
          [$current,array_replace($current,['dni'=>'TEST-B']),422],
          [$current,$current,422]] as [$expected,$candidate,$status]) {
    try { IntranetAcademicIdentityProjection::validate($current,$expected,$candidate);$check(false,'invalid identity accepted'); }
    catch(RuntimeException $error) { $check($error->getCode()===$status,'identity validation status'); }
}
$command=['enrollment',11,'TEST-A','test-anchor',0,'test-actor',$current,$corrected,'QA fixture'];
$ticket=IntranetAcademicIdentityProjection::ticket($command,1700000300,'test-key');
$check(IntranetAcademicIdentityProjection::matches($ticket,$command,1700000000,'test-key'),'exact reviewed identity');
$check(!IntranetAcademicIdentityProjection::matches($ticket,array_replace($command,[1=>12]),1700000000,'test-key'),'cannot replay another enrollment');
$check(!IntranetAcademicIdentityProjection::matches($ticket,$command,1700000301,'test-key'),'expired identity review');
echo "CONSULTA_INFORMACIO_IDENTITY_PLAN PASS (no DB)\n";

// The private preparation probes must never bypass the existing gates.
$savedEnv=[];
foreach (['SIF_ENV','INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED','INTRA_ACADEMIC_IDENTITY_PROJECTION_WRITE_ENABLED'] as $setting)
    $savedEnv[$setting]=getenv($setting);
try {
    putenv('SIF_ENV=production');
    putenv('INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED=1');
    putenv('INTRA_ACADEMIC_IDENTITY_PROJECTION_WRITE_ENABLED=1');
    foreach ([fn()=>IntranetAcademicIdentityProjection::preflightRead(),fn()=>IntranetAcademicIdentityProjection::preflightWrite()] as $probe) {
        try { $probe();$check(false,'non-DEV projection preflight accepted'); }
        catch(RuntimeException $error) { $check($error->getCode()===503,'projection preflight is DEV only'); }
    }
    putenv('SIF_ENV=development');
    putenv('INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED=0');
    try { IntranetAcademicIdentityProjection::preflightWrite();$check(false,'writer probe bypassed read gate'); }
    catch(RuntimeException $error) { $check($error->getCode()===503,'writer probe respects read gate'); }
} finally {
    foreach ($savedEnv as $key=>$value) putenv($value===false?$key:$key.'='.$value);
}
echo "CONSULTA_INFORMACIO_IDENTITY_PREFLIGHT_GATES PASS (no DB)\n";
