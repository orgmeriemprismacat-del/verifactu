<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetEnrollmentAcademicReader.php';
$checks = 0;
$check = static function (bool $ok, string $why) use (&$checks): void {
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
};
$sql = IntranetEnrollmentAcademicReader::ENROLLMENT_SQL;
$check(str_contains($sql, 'WHERE ID = ? AND DNI = ? LIMIT 2'), 'Bound student and enrollment');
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
foreach (['<script>', '<img', '<input', '<button', '<a ', '0000-00-00', 'modalConsultaInformacio', 'id-insc',
    'editar-apartat', 'save-result', 'recordatoriPagament-insc'] as $value) {
    $check(!str_contains($html, $value), 'No active legacy control or invalid date');
}
$empty = IntranetEnrollmentAcademicReader::render($e, [], [], null);
$check(str_contains($empty, 'Informació del curs no disponible'), 'Historical course fallback');
$check(str_contains($empty, 'TEST-1'), 'Enrollment remains visible without course');
echo 'ENROLLMENT_ACADEMIC_READ: ' . $checks . ' PASS (rendering and SQL contract; no DB)' . PHP_EOL;
