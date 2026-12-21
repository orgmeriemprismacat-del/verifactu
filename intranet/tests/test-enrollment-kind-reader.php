<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetEnrollmentKindReader.php';
$n = 0;
$check = static function (bool $ok, string $msg) use (&$n): void {
    if (!$ok) throw new RuntimeException($msg);
    ++$n;
};
$reject = static function (array $root, array $members) use ($check): void {
    try { IntranetEnrollmentKindReader::validateMembers($root, $members); }
    catch (RuntimeException $error) { $check($error->getCode() === 409, 'Ambiguous scope rejected'); return; }
    throw new RuntimeException('Ambiguous scope accepted');
};
$person = ['ID'=>11,'DNI'=>'TEST-A','NOM'=>'<Prova>','COGNOMS'=>'Àlvarez','ANY'=>2026,'MES'=>'11',
    'CURS'=>'C01','Grup'=>'A','TIPUS_INSC'=>'I','IDPAG'=>91,'ESTAT'=>'1'];
$html = IntranetEnrollmentKindReader::render($person);
$check(str_contains($html, 'Dades de l’alumne') && str_contains($html, '&lt;Prova&gt;'), 'Individual escaped');
$check(str_contains($html, '>Nom</th>') && str_contains($html, '>Cognoms</th>'), 'Separate name and surname');
$check(!str_contains($html,'TEST-A'), 'Individual does not expose unnecessary identity');
$check(str_contains($html, 'no acredita imports ni titularitat'), 'Economic boundary visible');
$gift = ['ORIGEN'=>'<Origen>','DESTI'=>'Destí','NOM_CURS'=>'Curs original','CODE_SUFFIX'=>'AB12','CODI'=>'FULL_SECRET_AB12'];
$html = IntranetEnrollmentKindReader::render($person, [], [], $gift, 'HISTORICAL_WEB_ONLY');
$check(str_contains($html, 'Dades del regal') && str_contains($html,'&lt;Origen&gt;'), 'Legacy gift marked I is shown as gift');
$check(str_contains($html, '••••AB12') && !str_contains($html,'FULL_SECRET_AB12'), 'Only masked code rendered');
$check(str_contains($html, 'Curs original'), 'Purchased course, not current edition');
$check(str_contains($html, 'No acredita') && str_contains($html, 'prisma-gift-web-only'), 'WEB link not claimed as SIF status');
$html = IntranetEnrollmentKindReader::render($person, [], [], $gift, 'CONSUMED_VERIFIED');
$check(str_contains($html, 'prisma-gift-consumed-verified') && str_contains($html, 'dret consumit al SIF'), 'SIF verified gift explicitly marked');
foreach (['REVIEW','UNAVAILABLE','unexpected'] as $state) {
    $html = IntranetEnrollmentKindReader::render($person, [], [], $gift, $state);
    $check(str_contains($html,'Pendent de conciliació') && !str_contains($html,'&lt;Origen&gt;')
        && !str_contains($html,'AB12') && !str_contains($html,'prisma-gift-consumed-verified'), 'Unverified gift details hidden');
}
$html = IntranetEnrollmentKindReader::render(array_replace($person,['TIPUS_INSC'=>'R']));
$check(str_contains($html,'Pendent de conciliació'), 'Missing gift link explicitly pending');
$html = IntranetEnrollmentKindReader::render(array_replace($person,['MARKERS'=>'CURS REGAL']));
$check(str_contains($html,'Pendent de conciliació'), 'Historical marker does not establish gift identity');
foreach (['SIF_WITHOUT_WEB','CHANGE_REVIEW','CHANGE_UNVERIFIED','REVIEW'] as $state) {
    $html = IntranetEnrollmentKindReader::render($person, [], [], null, $state);
    $check(str_contains($html, 'Pendent de conciliació') && !str_contains($html, 'prisma-gift-consumed-verified'), 'Missing or changed gift scope remains unverified');
}
$html = IntranetEnrollmentKindReader::render($person, [], [], null, 'NO_EVIDENCE');
$check(str_contains($html, 'Dades de l’alumne') && !str_contains($html, 'Dades del regal'), 'No evidence retains individual summary');
$pack = array_replace($person,['TIPUS_INSC'=>'P','MARKERS'=>'PACK|42','TITOL'=>'Primer curs']);
$second = array_replace($pack,['ID'=>12,'CURS'=>'C02','TITOL'=>'Segon curs','ESTAT'=>'X','MARKERS'=>'PACK|42 PACK_ORDINAL|2']);
$html = IntranetEnrollmentKindReader::render($pack,[$pack,$second]);
$check(str_contains($html,'Cursos relacionats amb el pack'), 'Pack course section');
$check(str_contains($html,'Primer curs') && str_contains($html,'Segon curs') && str_contains($html,'Baixa'), 'Actual historical enrollment courses');
$check(!str_contains($html,'PACK|42') && !str_contains($html,'PACK_ORDINAL'), 'Technical markers never rendered');
$reject($pack,[$pack,array_replace($second,['DNI'=>'OTHER'])]);
$reject($pack,[$pack,array_replace($second,['TIPUS_INSC'=>'I'])]);
$reject($pack,[$pack,array_replace($second,['IDPAG'=>92])]);
$reject($pack,[$pack,array_replace($second,['MARKERS'=>'PACK|43'])]);
$reject($pack,[$pack,$pack]);
$reject($pack,[array_replace($pack,['Grup'=>'B']),$second]);
$reject($pack,[array_replace($pack,['MARKERS'=>'PACK|42 NEW']),$second]);
$reject($pack,[$second]);
$reject(array_replace($pack,['IDPAG'=>0]),[$pack]);
$reject($pack, array_fill(0,501,$pack));
$group = array_replace($person,['TIPUS_INSC'=>'G','TITOL'=>'Curs del grup','HORES'=>30,'CORREU'=>'test-a@example.invalid']);
$participant = array_replace($group,['ID'=>12,'DNI'=>'TEST-B','NOM'=>'Participant','COGNOMS'=>'Segon','CORREU'=>'test-b@example.invalid']);
$inactive = array_replace($participant,['ID'=>13,'DNI'=>'TEST-C','NOM'=>'Participant inactiu','ESTAT'=>'X']);
$contact = ['NOM'=>'Responsable','COGNOMS'=>'Prova','DNI'=>'TEST-R','CORREU'=>'resp@example.invalid'];
$html = IntranetEnrollmentKindReader::render($group,[$group,$participant,$inactive],$contact);
$check(str_contains($html,'Dades de la persona responsable') && str_contains($html,'resp@example.invalid'), 'Group responsible');
$check(str_contains($html,'Alumnes del grup') && str_contains($html,'test-b@example.invalid'), 'Group members');
$check(str_contains($html,'Històric del grup (sense dades personals)') && str_contains($html,'Baixa'), 'Historical state aggregate without participant identity');
$check(!str_contains($html,'Participant inactiu') && !str_contains($html,'TEST-C'), 'Inactive person excluded');
$check(str_contains($html,'Curs del grup') && str_contains($html,'>30</td>'), 'Course details');
$reject($group,[$group,array_replace($participant,['CURS'=>'OTHER'])]);
$reject($group,[$group,array_replace($participant,['TIPUS_INSC'=>'P'])]);
$reject($group,[$group,array_replace($participant,['IDPAG'=>9])]);
$check(str_contains(IntranetEnrollmentKindReader::GIFT_SQL,'r.USAT = i.ID'), 'Correct gift foreign reference');
$check(!str_contains(IntranetEnrollmentKindReader::GIFT_SQL,'r.ID = i.ID'), 'No accidental equal-ID gift');
$check(str_contains(IntranetEnrollmentKindReader::ROOT_SQL,'WHERE ID = ? AND BINARY DNI = BINARY ? LIMIT 2'), 'Selected row authorization scope');
$check(str_contains(IntranetEnrollmentKindReader::MEMBERS_SQL,'m.IDPAG = i.IDPAG'), 'Derive scope on server');
$check(!str_contains(IntranetEnrollmentKindReader::MEMBERS_SQL,'FROM packs'), 'No catalog reconstruction');
echo 'ENROLLMENT_KIND_READER: ' . $n . ' PASS (scope, rendering and SQL contracts; no DB)' . PHP_EOL;
