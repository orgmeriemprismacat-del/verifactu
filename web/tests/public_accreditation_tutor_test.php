<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicAccreditationDetailPage.php';
require_once dirname(__DIR__) . '/app/inc/PublicTutorDetailPage.php';
function check(bool $ok, string $msg): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $msg\n"); exit(1); }
}
function rejected(callable $fn): void {
    try { $fn(); } catch (RuntimeException $e) { return; }
    fwrite(STDERR, "FAIL: invalid row accepted\n"); exit(1);
}
$cdd=[['Curs & Digital', '/cursos/educacio-digital', '2026/2027',
    'Formació <CDD>', 2026, '10', '']];
$html=PublicAccreditationDetailPage::renderContent('cdd', $cdd);
check(str_contains($html,'Curs &amp; Digital'), 'title escaping');
check(str_contains($html,'Formació &lt;CDD&gt;'), 'edition escaping');
check(str_contains($html,'/cursos/educacio-digital'), 'local link');
check(!str_contains($html,'<script') && !str_contains($html,'<form'), 'no active content');
$profiles=[['Curs', '/cursos/curs-prova', '2026/2027',
    'Curs professional', 2027, '03', 'Infantil & Primària']];
$html=PublicAccreditationDetailPage::renderContent('profile', $profiles);
check(str_contains($html,'Infantil &amp; Primària'), 'profile escaping');
rejected(static fn()=>PublicAccreditationDetailPage::renderContent('cdd',[]));
rejected(static fn()=>PublicAccreditationDetailPage::renderContent('cdd',
    [['Test', 'https://example.com/course', '2026/2027','Curs',2027,'03','']]));
rejected(static fn()=>PublicAccreditationDetailPage::renderContent('profile',
    [['Test','/cursos/curs-test','2026/2027','Curs',2027,'03','']]));
rejected(static fn()=>PublicAccreditationDetailPage::renderContent('cdd',[$cdd[0],$cdd[0]]));
$tutor=PublicTutorDetailPage::renderContent(['Laia <script>', 'Gómez & Costa']);
check(str_contains($tutor,'Laia &lt;script&gt; Gómez &amp; Costa'), 'tutor escaped');
check(!str_contains($tutor,'<script') && !str_contains($tutor,'mailto:'), 'no tutor JS/email');
rejected(static fn()=>PublicTutorDetailPage::renderContent(['','Gómez']));
rejected(static fn()=>PublicTutorDetailPage::renderContent(['Name','']));
rejected(static fn()=>PublicTutorDetailPage::renderContent(['Name','Surname','extra']));
$full = PublicTutorDetailPage::renderContent(['Laia', 'Gómez', 'Mestra & autora', '<p>Currículum <strong>públic</strong></p><script>window.bad=1</script>', '/img/docents/laia-large.webp', '2']);
check(str_contains($full, 'Mestra &amp; autora') && str_contains($full, '/img/docents/laia-large.webp?ver=2') && str_contains($full, '<strong>públic</strong>'), 'original public curriculum');
check(!str_contains($full, '<script>'), 'curriculum sanitized');
$cards = [
    ['title'=>'Curs & aula', 'description'=>'<b>Descripció</b> & prova', 'path'=>'/cursos/curs-prova',
     'image'=>'/img_cursos/test.jpg?ver=2', 'hours'=>'30', 'levels'=>['Infantil & Primària']],
    ['title'=>'No es mostra', 'path'=>'https://example.com/curs', 'image'=>'javascript:bad'],
    ['title'=>'Curs sense foto', 'path'=>'/cursos/curs-segur', 'image'=>'javascript:alert(1)', 'hours'=>'20']
];
$withCourses = PublicTutorDetailPage::renderContent(['Laia', 'Gómez'], $cards);
check(str_contains($withCourses, 'Cursos que tutoritza'), 'course section');
check(str_contains($withCourses, 'Curs &amp; aula') && str_contains($withCourses,'/cursos/curs-prova') && str_contains($withCourses, '30 h'), 'public card');
check(str_contains($withCourses, 'Infantil &amp; Primària') && str_contains($withCourses, '/img_cursos/test.jpg?ver=2'), 'course public metadata');
check(!str_contains($withCourses, 'javascript:') && !str_contains($withCourses, 'example.com'), 'unsafe links rejected');
check(!str_contains($tutor, 'Cursos que tutoritza'), 'author/no courses');
check(str_contains(PublicTutorDetailPage::renderContent(['Laia','Gómez'],null),'no estan disponibles'), 'diagnostic on courses query failure');
check(str_contains(PublicTutorCourses::RELATION_SQL, "PERFIL='tutor'") && str_contains(PublicTutorCourses::RELATION_SQL, 'ACTIU=1'), 'original tutor relation');
echo "Accreditation/tutor/course pure HTML PASS (no DB/network)\n";
