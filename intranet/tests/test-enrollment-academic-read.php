<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetEnrollmentAcademicReader.php';
$checks = 0;
$check = static function (bool $ok, string $why) use (&$checks): void {
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
};
foreach (['0' => 'No generat', '1' => 'Generat', '2' => 'Estat especial'] as $raw => $label) {
    $text = IntranetEnrollmentAcademicReader::generatedLabel((string) $raw);
    $check(str_contains($text, $label), 'GENERAT textual label ' . $raw);
}
$check(IntranetEnrollmentAcademicReader::generatedLabel('') === 'Sense valor', 'Missing GENERAT is explicit');
$check(str_contains(IntranetEnrollmentAcademicReader::generatedLabel('9'), 'Valor desconegut'), 'Unknown GENERAT is not guessed');
$eGenerated = ['GENERAT' => 2];
$check(str_contains(IntranetEnrollmentAcademicReader::generatedLabel($eGenerated['GENERAT']), '2 · Estat especial'), 'GENERAT 2 retains its source code');
$sql = IntranetEnrollmentAcademicReader::ENROLLMENT_SQL;
$check(str_contains($sql, 'WHERE ID = ? AND BINARY DNI = BINARY ? LIMIT 2'), 'Bound student and enrollment');
$check(str_contains(IntranetEnrollmentAcademicReader::MOODLE_COURSE_SQL,'BINARY shortname = BINARY ?'), 'Exact Moodle course');
$check(str_contains(IntranetEnrollmentAcademicReader::MOODLE_USER_SQL,'BINARY username = BINARY ?'), 'Exact Moodle username');
$check(str_contains(IntranetEnrollmentAcademicReader::MOODLE_MEMBERSHIP_SQL,'ue.userid=u.id AND e.courseid=?')
    && str_contains(IntranetEnrollmentAcademicReader::MOODLE_MEMBERSHIP_SQL,'gg.userid=u.id AND gi.courseid=?'),
    'Personal navigation requires relation to the exact course, including historic grade');
$check(!preg_match('/\b(A_PAGAR|PAGAMENT|IDPAG|FACTURA_RELACIONADA|forma_pagament)\b/i', $sql), 'No economic fields');
$e = ['ANY' => 2026, 'CURS' => 'C01', 'MES' => '11', 'Grup' => 'A', 'NOM' => '<img src=x onerror=alert(1)>',
    'COGNOMS' => 'Àlvarez', 'DNI' => 'TEST-1', 'DATA_INSC' => '2026-11-01 10:00:00',
    'OBSERVACIONS' => "Primera línia\nSegona línia", 'DATA_BAIXA' => '0000-00-00 00:00:00',
    'MOTIU_BAIXA' => 'Text <script>test</script>'];
$course = ['TITOL' => 'Curs <prova>', 'HORES' => 30, 'DATAI' => '2026-11-03', 'DATAF' => '2026-12-03',
    'GTAF' => 'G1', 'CURS_ESCOLAR' => '2026/27', 'TUTOR_NOM' => 'Prova', 'TUTOR_COG' => 'Tutor'];
$html = IntranetEnrollmentAcademicReader::render($e, $course, [['NCURT' => 'Perfil & prova']], 12);
foreach (['2026C0111A', 'Curs &lt;prova&gt;', '&lt;img src=x onerror=alert(1)&gt;', 'Àlvarez',
    '01/11/2026 10:00:00', '03/11/2026 - 03/12/2026', "Primera línia\nSegona línia",
    'Text &lt;script&gt;test&lt;/script&gt;', 'Perfil &amp; prova', 'Prova Tutor',
    'Dades personals', 'Dades pagament', 'pendent d’adaptació'] as $value) {
    $check(str_contains($html, $value), 'Expected escaped/rendered field');
}
foreach (['<script>', '<img', '<input', '<a ', '0000-00-00', 'modalConsultaInformacio', 'id-insc',
    'editar-apartat', 'save-result', 'recordatoriPagament-insc'] as $value) {
    $check(!str_contains($html, $value), 'No active legacy control or invalid date');
}
$empty = IntranetEnrollmentAcademicReader::render($e, [], [], null);
$check(str_contains($empty, 'Informació del curs no disponible'), 'Historical course fallback');
$check(str_contains($empty, 'TEST-1'), 'Enrollment remains visible without course');
// Separate labels: names must remain distinct when editing is added.
$check(str_contains($html, '>NOM</p>') && str_contains($html, '>COGNOMS</p>')
    && str_contains($html, 'id="prisma-academic-field-nom"') && str_contains($html, 'id="prisma-academic-field-cognoms"'),
    'Distinct name and surname labels and edit targets');
$check(substr_count($html, ' disabled aria-disabled="true"') === 5, 'All original links disabled when campus context absent');
$available = IntranetEnrollmentAcademicReader::render($e, $course, [], 12,
    ['status' => 'ready', 'course_id' => '42', 'user_id' => '77']);
$check(substr_count($available, '<a class="btn btn-outline-primary"') === 4, 'Four current-campus navigation links');
$check(str_contains($available, 'mode=grade&amp;id=42&amp;user=77'), 'Grade link HTML escaped');
$check(str_contains($available, 'outline/user.php?id=77&amp;course=42&amp;mode=complete'), 'Participation link');
$check(!str_contains($available, 'intranet.prisma.cat'), 'No production intranet link');
$check(substr_count($available, ' disabled aria-disabled="true"') === 1, 'No course link without verified context');
$courseOnly = IntranetEnrollmentAcademicReader::render($e, $course, [], 12,
    ['status' => 'course', 'course_id' => '42']);
$check(substr_count($courseOnly, '<a class="btn btn-outline-primary"') === 2, 'Course links do not depend on student Moodle lookup');
$check(!str_contains($courseOnly, 'mode=grade'), 'No grade link without resolved user');
$unavailable = IntranetEnrollmentAcademicReader::render($e, $course, [], 12, ['status' => 'unavailable']);
$check(str_contains($unavailable, 'No s’ha pogut consultar el Moodle') && str_contains($unavailable, 'Dades personals'), 'Campus error does not hide enrollment');
$five = IntranetEnrollmentAcademicReader::render($e,$course,[],12,
    ['status'=>'ready','course_id'=>'42','user_id'=>'77','intranet_code'=>'2026C0111A']);
$check(substr_count($five,'<a class="btn btn-outline-primary"')===5 &&
    str_contains($five,'href="/curs/mostrar-curs/#/2026C0111A"'),'Five links only with authorized course code');
$e['OBSERVACIONS_HUMANES']='Nota humana <prova>';
$e['OBSERVACIONS']='CURS REGAL PACK|21';
$notes=IntranetEnrollmentAcademicReader::render($e,$course,[],12);
$check(str_contains($notes,'CURS REGAL PACK|21')&&str_contains($notes,'Nota humana &lt;prova&gt;')
    &&str_contains($notes,'prisma-academic-field-observacions_humanes'),'Human and technical notes displayed separately');
echo 'ENROLLMENT_ACADEMIC_READ: ' . $checks . ' PASS (rendering and SQL contract; no DB)' . PHP_EOL;
