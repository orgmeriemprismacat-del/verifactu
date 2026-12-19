<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__).'/app/IntranetCourseDetailReader.php';
$check=static function(bool $ok):void { if (!$ok) throw new RuntimeException('Assertion failed'); };
$check(IntranetCourseDetailReader::parts('2026C0111A')===['2026C0111','A']);
foreach (['',null,[], '2026A <script>', '2026C0111A/1','2026C0111A?x'] as $bad) {
    try { IntranetCourseDetailReader::parts($bad); } catch (RuntimeException $e) { $check($e->getCode()===422); continue; }
    throw new RuntimeException('Invalid code accepted');
}
$check(str_starts_with(IntranetCourseDetailReader::SQL,'SELECT '));
$check(str_contains(IntranetCourseDetailReader::SQL,'WHERE BINARY c.ID_CURS=BINARY ? AND BINARY a.AULA=BINARY ? LIMIT 2'));
$html=IntranetCourseDetailReader::render(['NOM_CURS'=>'<script>','ID_CURS'=>'2026C0111','AULA'=>'A','TOTAL'=>2],'2026C0111A');
$check(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'));
$check(str_contains($html,'method="get"')&&!str_contains($html,'intranet.prisma.cat'));
echo "COURSE_DETAIL_READER PASS (pure code, SQL, escaping; no DB)\n";
