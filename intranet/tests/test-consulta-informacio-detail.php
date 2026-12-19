<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetEnrollmentAcademicReader.php';

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
};
$base = [
    'ID' => 741, 'ANY' => 2026, 'MES' => '11', 'CURS' => 'ABC', 'Grup' => 'A',
    'NOM' => 'Alumna', 'COGNOMS' => 'Sintètica', 'DNI' => 'TEST-1',
    'CORREU' => 'example@example.invalid', 'TELEFON' => 123456789,
    'ADRECA' => 'Carrer de prova', 'Codi_Postal' => '08001', 'Poblacio' => 'Població',
    'PERFIL' => 'Docent', 'Titulacio' => 'Grau', 'DATA_INSC' => '2026-10-12 09:00:00',
    'TIPUS_INSC' => 'I', 'INSCRIT' => '1', 'PERENNE' => '1', 'INSC_MAILING' => '0',
    'CERTIFICAT' => 'no aprovat', 'OBS_CERT' => '12/12/2026 D',
    'GENERAT' => 0, 'OBSERVACIONS' => 'Primera/nSegona/r<script>prova</script>',
    'COMENTARIS' => 'Comentaris de la matrícula', 'DATA_BAIXA' => null,
];
$course = [
    'SOURCE' => 'CURS', 'TITOL' => 'Curs de prova', 'HORES' => 30,
    'DATAI' => '2026-11-01', 'DATAF' => '2026-12-01',
    'GTAF' => 'GT-1', 'CURS_ESCOLAR' => '2026/27', 'ESTAT' => 'T', 'AULA_MATCH' => 'A',
    'TUTORS' => [['TUTOR_NOM' => 'Tutor', 'TUTOR_COG' => 'U'], ['TUTOR_NOM' => 'Tutora', 'TUTOR_COG' => 'Dos']],
];
$render = static fn (array $changes = [], ?array $edition = null): string =>
    IntranetEnrollmentAcademicReader::render(array_replace($base, $changes), $edition ?? $course, [['NCURT'=>'Perfil']], 3);
$html = $render();
foreach (['741', '2026ABC11A', 'Alumna', 'Sintètica', 'TEST-1', 'example@example.invalid',
    '123456789','Carrer de prova','08001','Població','Docent','Grau',
    '12/10/2026 09:00:00','Inscrit (1)','Individual (I)','Alta a l’aula oberta registrada (1)',
    'No consta inscripció al mailing (0)','no aprovat','12/12/2026 D',
    'Sense marca de generació (0)','Primera' . "\n" . 'Segona' . "\n" . '&lt;script&gt;prova&lt;/script&gt;',
    'Comentaris de la matrícula','Tutor U / Tutora Dos','Tancat (T)','GT-1','2026/27','Perfil',
    '01/11/2026 - 01/12/2026','Seguiment acadèmic al Moodle'] as $value) {
    $check(str_contains($html, $value), 'Missing field: ' . $value);
}
$check(!str_contains($html, '<script>'), 'Observations are escaped after newline conversion');
$check(strpos($html, '>DATA INSC</p>') < strpos($html, '>ID INSCRIPCIÓ</p>'),
    'Shared tab boundary still precedes inscription fields');
foreach (['0'=>'No inscrit', '1'=>'Inscrit', 'X'=>'Baixa', 'C'=>'Canvi de curs','D'=>'Duplicat','M'=>'Morós',
    '?' => 'Valor original no interpretat'] as $code => $label) {
    $check(str_contains($render(['INSCRIT'=>(string) $code]), $label . ' (' . $code . ')'), 'Legacy enrollment status ' . $code);
}
foreach (['G'=>'Grup','P'=>'Pack','R'=>'Regal'] as $code=>$label) {
    $check(str_contains($render(['TIPUS_INSC'=>$code]), $label . ' (' . $code . ')'), 'Legacy inscription kind ' . $code);
}
foreach ([0=>'Sense marca de generació',1=>'Marca de certificat registrada; criteri original de curs realitzat',
    2=>'Marca històrica: restringeix canvi i baixa; significat exacte no acreditat',
    7=>'Valor original no interpretat'] as $code=>$label) {
    $check(str_contains($render(['GENERAT'=>$code]), $label . ' (' . $code . ')'), 'GEN code preserved: ' . $code);
}
$check(str_contains($render(['PERENNE'=>'0']), 'pendent de pujada si està inscrit (0)'), 'PERENNE 0');
$check(str_contains($render(['PERENNE'=>'X']), 'valor per defecte o baixa/canvi)'), 'PERENNE X');
$check(str_contains($render(['INSC_MAILING'=>'1']), 'Inscrit al mailing (1)'), 'Mailing 1');
$check(str_contains($render(['INSC_MAILING'=>'?']), 'Valor original no interpretat (?)'), 'Unknown mailing');
$check(str_contains($render(['CERTIFICAT'=>null,'OBS_CERT'=>null]), '>No consta</p>'), 'Missing certificate not approved by inference');

$closed = $render(['INSCRIT'=>'X','PERENNE'=>'X','DATA_BAIXA'=>'2026-12-15 17:20:00',
    'MOTIU_BAIXA'=>'Motiu conservat', 'QUI_BAIXA'=>'Secretaria']);
foreach (['Baixa (X)','15/12/2026 17:20:00','Motiu conservat','Secretaria','Baixa registrada a WEB',
    'no acredita la conciliació PAY/SIF'] as $value) $check(str_contains($closed, $value), 'Cancellation history: '.$value);
$changed = $render(['INSCRIT'=>'C','PERENNE'=>'X','DATA_BAIXA'=>'2026-12-14 08:00:00']);
$check(str_contains($changed, 'Canvi de curs (C)') && str_contains($changed, 'Matrícula d’origen del canvi')
    && str_contains($changed, '12/10/2026 09:00:00') && str_contains($changed, '14/12/2026 08:00:00'),
    'Origin preserves enrollment and transition dates');
$check(str_contains($render(['INSCRIT'=>'C','DATA_BAIXA'=>'0000-00-00 00:00:00']), 'No consta la data de baixa/canvi.'),
    'Missing transition date is explicit');
$check(str_contains($render([], ['LOOKUP_AMBIGUOUS'=>true]), 'Edició ambigua') &&
    str_contains($render([], ['LOOKUP_AMBIGUOUS'=>true]), 'TEST-1'), 'Ambiguous edition does not hide enrollment');
$noTutor = array_replace($course, ['TUTORS'=>[], 'AULA_MATCH'=>null]);
$check(str_contains($render([], $noTutor), 'Curs de prova') && str_contains($render([], $noTutor), 'No localitzada al registre del curs'),
    'Course without tutor or matching classroom remains identifiable');
$journal = ['SOURCE'=>'JORNADA','TITOL'=>'Jornada històrica','ESTAT'=>0];
$check(str_contains($render([], $journal), 'Jornada històrica') && str_contains($render([], $journal), 'Valor original no interpretat (0)'),
    'Jornada status not interpreted using CURS status table');
echo "CONSULTA_INFORMACIO_DETAIL: $checks PASS (synthetic render; no DB)\n";
