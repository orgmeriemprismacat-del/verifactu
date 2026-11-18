<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__).'/app/inc/Uc020bDocumentReadyNotifier.php';
require dirname(__DIR__).'/app/inc/Uc020bPendingConfirmationSession.php';

$checks = 0;
$check = static function(bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('UC020b notification regression: '.$label);
    ++$checks;
};
$row = [
    'ID'=>125316, 'CURS'=>'NEURO', 'MES'=>'12',
    'NOM_CURS'=>'Neuroeducació i aprenentatge',
    'DATAI'=>'2026-11-11', 'DATAF'=>'2026-12-17',
    'NOM'=>'Fictici','COGNOMS'=>'Prova',
    'CORREU'=>'no-real@example.test','TIPUS_DESC'=>8,
];
$student = Uc020bDocumentReadyNotifier::message($row, 'STUDENT');
$secretaria = Uc020bDocumentReadyNotifier::message($row, 'SECRETARIA');
$inscripcions = Uc020bDocumentReadyNotifier::message($row, 'INSCRIPCIONS');

$check(Uc020bDocumentReadyNotifier::subject($row, 'INSCRIPCIONS') === 'Inscripció NEURO 12 + O',
    'short subject preserves + O with no documentary label');
$check(Uc020bDocumentReadyNotifier::subject($row, 'STUDENT') ===
    'Inscripció al curs Neuroeducació i aprenentatge',
    'student subject retains original wording');

$check(str_contains($student, 'Benvolgut/da Fictici,'), 'original personalized greeting');
$check(str_contains($student, 'Neuroeducació i aprenentatge'), 'canonical course title');
$check(str_contains($student, 'de l\'11 de novembre al 17 de desembre del 2026'), 'correct edition dates');
$check(str_contains($student, 'background-color:#e8ecf5'), 'original details box');
$check(str_contains($student, 'Un cop confirmat, acabarem el procés de reserva'), 'original pending-discount template');
$check(str_contains($student, 'Per a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres'), 'original mail closing');
$check(str_contains($student, 'Hem rebut la teva sol·licitud amb les dades següents'), 'original student mail opening');
$check(str_contains($student, 'per la situació de víctima de violència de gènere'), 'original discount reason for category 8');
$check(str_contains($secretaria, 'per la situació de víctima de violència de gènere'), 'authorized Secretaria receives explanatory reason');
$check(!str_contains($student, 'Secretaria revisarà la documentació abans de confirmar la plaça.'), 'no added mail copy');
$check(!str_contains($student, 'No hi ha plaça reservada ni factura'), 'no extra mail disclaimer');
$check(!str_contains($student, '125316'), 'student no internal ID');
$check(str_contains($secretaria, '125316'), 'secretaria private reference');
$check(str_contains($inscripcions, '125316'), 'inscripcions private reference');
$check(!str_contains($inscripcions, 'Fictici'), 'no learner name in admin notification');

foreach ([5=>'carnet de discapacitat',
          6=>'carnet de família nombrosa',
          7=>'carnet de família monoparental',
          8=>'situació de víctima de violència de gènere'] as $type=>$description) {
    $testRow=$row;
    $testRow['TIPUS_DESC']=$type;
    foreach (['STUDENT','SECRETARIA'] as $kind) {
        $body=Uc020bDocumentReadyNotifier::message($testRow,$kind);
        $check(str_contains($body,$description), $kind.' original explanation for '.$type);
        $check(str_contains($body,'validarem els documents'),$kind.' documentary review for '.$type);
        $check(!str_contains($body,'[TEXT_INTRO_CAS_DESCOMPTE]'),$kind.' template bound for '.$type);
    }
    $admin=Uc020bDocumentReadyNotifier::message($testRow,'INSCRIPCIONS');
    $check(!str_contains($admin,$description),'generic internal registration copy for '.$type);
}
foreach ([$student,$secretaria,$inscripcions] as $body) {
    foreach ([
        'PASSAPORT','DNI','content_base64','https://pay-dev.prisma.cat/',
        'efectPagAuto','no-real@example.test', '[NOM_ALUMNE]',
        '[TEXT_INTRO_CAS_DESCOMPTE]', '[TEXT_DADES_ALUMNECURS]'
    ] as $secret) {
        $check(!str_contains($body,$secret), 'no document, address or payment detail '.$secret);
    }
}
foreach (['discapacitat','família nombrosa','monoparental','violència de gènere'] as $category) {
    $check(!str_contains($inscripcions,$category),'no documentary category in generic internal copy '.$category);
}
try {
    $bad=$row;
    $bad['TIPUS_DESC']=9;
    Uc020bDocumentReadyNotifier::message($bad,'STUDENT');
    throw new RuntimeException('Unsupported discount category accepted');
} catch (InvalidArgumentException) {
    ++$checks;
}
$check(Uc020bPendingConfirmationSession::PATH==='/inscripcions/confirmacio-pendent/',
    'WEB-only pending path');
$withoutName = $row;
$withoutName['NOM'] = '';
$check(str_contains(Uc020bDocumentReadyNotifier::message($withoutName,'STUDENT'),
    'Benvolgut/da,'), 'original greeting still grammatical without a name');
$malicious = $row;
$malicious['NOM'] = '<script>alert(1)</script>';
$malicious['NOM_CURS'] = '<img src=x onerror=alert(1)>Curs';
$escaped = Uc020bDocumentReadyNotifier::message($malicious, 'STUDENT');
$check(!str_contains($escaped, '<script>') && !str_contains($escaped, '<img'),
    'untrusted course and name cannot inject HTML');
try {
    Uc020bDocumentReadyNotifier::message($row, 'INVALID');
    throw new RuntimeException('Invalid notice role was accepted');
} catch (InvalidArgumentException) {
    ++$checks;
}
// Full original WEB registration data is available only on new receipts.
// Verify both legacy placeholders and the strict no-early-payment constraint.
$complete=$row+[
    'DNI'=>'12345678Z','ADRECA'=>'Carrer Major 3','Codi_Postal'=>'08001',
    'TELEFON'=>'600000000','PERFIL'=>'Docent',
    'TITULACIO'=>'Magisteri','CONEGUT'=>'Cercador',
    'INSC_MAILING'=>'X','GROSS_AMOUNT'=>'100.00','NET_AMOUNT'=>'80.00',
    'COMENTARIS'=>'Pregunta d’inscripció','POBLACIO'=>'Barcelona','DATA_INSC'=>'2026-11-11 09:10:11',
];
$originalStudent=Uc020bDocumentReadyNotifier::message($complete,'STUDENT');
$originalSecretaria=Uc020bDocumentReadyNotifier::message($complete,'SECRETARIA');
$originalAdmin=Uc020bDocumentReadyNotifier::message($complete,'INSCRIPCIONS');
// Course names can be stored as UTF-8 or as once/twice encoded entities.
$encodedCourse=$complete;
$encodedCourse['CURS']='ALBUM';
$encodedCourse['MES']='12';
$encodedCourse['NOM_CURS']='L&#039;Àlbum Il·lustrat i els Secrets de l&#039;Educació Literària';
$rawTitle="L'Àlbum Il·lustrat i els Secrets de l'Educació Literària";
$encodedAdmin=Uc020bDocumentReadyNotifier::message($encodedCourse,'INSCRIPCIONS');
$encodedStudent=Uc020bDocumentReadyNotifier::message($encodedCourse,'STUDENT');
$check(Uc020bDocumentReadyNotifier::subject($encodedCourse,'INSCRIPCIONS')
    === 'Inscripció ALBUM 12 + O', 'ALBUM internal subject is neutral');
$check(Uc020bDocumentReadyNotifier::subject($encodedCourse,'STUDENT')
    === 'Inscripció al curs '.$rawTitle, 'legacy entities decoded in subject');
$check(str_contains($encodedAdmin, 'Curs:</strong> L&#039;Àlbum')
    && !str_contains($encodedAdmin, '&amp;#039;'),
    'short email apostrophe is escaped only once');
$check(str_contains($encodedStudent, 'L&#039;Àlbum')
    && !str_contains($encodedStudent, '&amp;#039;'),
    'student email apostrophe is escaped only once');
$rawCourse=$encodedCourse;
$rawCourse['NOM_CURS']=$rawTitle;
$check(Uc020bDocumentReadyNotifier::message($rawCourse,'INSCRIPCIONS')===$encodedAdmin,
    'raw and entity-encoded titles render identically');
$doubleEncodedCourse=$encodedCourse;
$doubleEncodedCourse['NOM_CURS']='L&amp;#039;Àlbum Il·lustrat i els Secrets de l&amp;#039;Educació Literària';
$check(Uc020bDocumentReadyNotifier::message($doubleEncodedCourse,'INSCRIPCIONS')===$encodedAdmin,
    'double-encoded titles render identically');
$oldPending=$row;
$oldPending['NOM_CURS']='L&#039;Àlbum';
$check(str_contains(Uc020bDocumentReadyNotifier::message($oldPending,'INSCRIPCIONS'),
    'Curs:</strong> L&#039;Àlbum.')
    && !str_contains(Uc020bDocumentReadyNotifier::message($oldPending,'INSCRIPCIONS'),'&amp;#039;'),
    'historical fallback mail also escapes once');
$encodedAttack=$complete;
$encodedAttack['NOM_CURS']='&lt;img src=x onerror=alert(1)&gt;Curs';
$check(!str_contains(Uc020bDocumentReadyNotifier::message($encodedAttack,'INSCRIPCIONS'),'onerror')
    && !str_contains(Uc020bDocumentReadyNotifier::subject($encodedAttack,'STUDENT'),'onerror'),
    'decoded malicious tags cannot enter HTML or header');

$jasomPending=$complete;
$jasomPending['CURS']='JASOM';
$jasomAdmin=Uc020bDocumentReadyNotifier::message($jasomPending,'INSCRIPCIONS');
$check(str_contains($jasomAdmin,'Novell:</strong> no'),
    'original JASOM internal mail records the explicit no-novice selection');

$check(str_contains($originalStudent,'de l\'11 de novembre al 17 de desembre del 2026'),
    'original Catalan long date as in legacy WEB mail');
$check(str_contains($originalStudent,'NIF/NIE/passaport:')
    && str_contains($originalStudent,'12345678Z')
    && str_contains($originalStudent,'100.00 euros')
    && str_contains($originalStudent,'80.00 euros'), 'original student details and authoritative provisional quote');
$check(str_contains($originalSecretaria,'Referència interna:')
    && str_contains($originalSecretaria,'12345678Z'), 'secretaria receives original detailed template');
$check(str_contains($originalAdmin,'Comentaris:')
    && str_contains($originalAdmin,'Pregunta d’inscripció')
    && str_contains($originalAdmin,'Codi postal')===false, 'Inscripcions uses original summary');
foreach ([$originalStudent,$originalSecretaria,$originalAdmin] as $body) {
    $check(!str_contains($body,'[NOM_ALUMNE]')
        && !str_contains($body,'[TEXT_DADES_ALUMNECURS]')
        && !str_contains($body,'[URL_PAGAMENT]'), 'all original placeholders rendered');
    $check(!str_contains($body,'IDPAG:')
        && !str_contains($body,'URL pagament:')
        && !str_contains($body,'https://pay-dev.prisma.cat/'), 'no early payment link');
}
require_once dirname(__DIR__).'/app/Template.php';
$tpl=new Template();
$originalAdminTemplate=$tpl->getTemplate_Inscripcions_EnviamentInscripcioShort(
    'C','COURSE','','','Yes',5,'No'
);
$pendingAdminTemplate=$tpl->getTemplate_Inscripcions_EnviamentInscripcioShort(
    'C','COURSE','','','Yes',5,'No',false
);
$check(str_contains($originalAdminTemplate,'IDPAG:') && str_contains($originalAdminTemplate,'URL pagament:'),
    'existing ordinary enrollment template retains links');
$check(!str_contains($pendingAdminTemplate,'IDPAG:')
    && !str_contains($pendingAdminTemplate,'URL pagament:'),
    'pending mode omits URL and IDPAG');
$maliciousComplete=$complete;
$maliciousComplete['COMENTARIS']='<img src=x onerror=alert(1)>';
$maliciousComplete['ADRECA']='<script>alert(1)</script>';
$escapedAdmin=Uc020bDocumentReadyNotifier::message($maliciousComplete,'INSCRIPCIONS');
$check(!str_contains($escapedAdmin,'<img')
    && !str_contains($escapedAdmin,'<script>'), 'internal template escapes persisted HTML');

echo 'UC020b original mail privacy and template: '.$checks.' PASS / 0 FAIL (pure, no SMTP/DB)'.PHP_EOL;
