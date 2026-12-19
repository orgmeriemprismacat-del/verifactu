<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetEnrollmentCourseNavigation.php';
$checks = 0;
$check = static function (bool $ok, string $why) use (&$checks): void {
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
};
$today = new DateTimeImmutable('2026-11-27', new DateTimeZone('Europe/Madrid'));
foreach ([
    ['2026-11-27', '2026-12-01', 'El curs comença avui.'],
    ['2026-11-01', '2026-11-27', 'El curs acaba avui.'],
    ['2026-11-28', '2026-12-01', 'Falta 1 dia per començar el curs.'],
    ['2026-11-30', '2026-12-01', 'Falten 3 dies per començar el curs.'],
    ['2026-11-26', '2026-12-01', 'Ha passat 1 dia des que ha començat el curs.'],
    ['2026-11-23', '2026-12-01', 'Han passat 4 dies des que ha començat el curs.'],
    ['2026-11-01', '2026-11-26', 'Ha passat 1 dia des que ha acabat el curs.'],
    ['2026-09-01', '2026-10-27', 'Ha passat 1 mes des que ha acabat el curs.'],
    ['2024-01-01', '2025-10-25', 'Han passat 1 any, 1 mes i 2 dies des que ha acabat el curs.'],
    ['2026-11-27 14:30:00', '2026-11-27 16:00:00', 'El curs comença avui.'],
    ['2026-02-30', '2026-12-01', 'Dates del curs no disponibles.'],
    ['2026-12-02', '2026-12-01', 'Dates del curs no disponibles.'],
    [null, '2026-12-01', 'Dates del curs no disponibles.'],
    ['0000-00-00', '2026-12-01', 'Dates del curs no disponibles.'],
] as [$start, $end, $expected]) {
    $check(IntranetEnrollmentCourseNavigation::timing($start, $end, $today) === $expected, 'Course timing: ' . $expected);
}
$urls = static fn (array $context): array => array_column(IntranetEnrollmentCourseNavigation::links($context), 'url');
$check($urls(['status' => 'ready', 'course_id' => 42, 'user_id' => 77]) === [
    'https://campus.prisma.cat/user/index.php?id=42',
    'https://campus.prisma.cat/course/user.php?mode=grade&id=42&user=77',
    'https://campus.prisma.cat/report/outline/user.php?id=77&course=42&mode=complete',
    'https://campus.prisma.cat/course/view.php?id=42', null,
], 'Original four Moodle URLs and pending course details');
$check($urls(['status' => 'course', 'course_id' => '42', 'user_id' => '77']) === [
    'https://campus.prisma.cat/user/index.php?id=42', null, null,
    'https://campus.prisma.cat/course/view.php?id=42', null,
], 'No student links without resolved user');
foreach (['0', '-1', '01', '1&user=77', '1"', true, null, [], '12345678901234567890'] as $bad) {
    $check(IntranetEnrollmentCourseNavigation::positiveId($bad) === null, 'Reject invalid identifier');
    $check($urls(['status' => 'ready', 'course_id' => $bad, 'user_id' => '77']) === array_fill(0, 5, null), 'No links with invalid course ID');
}
$check($urls(['status' => 'unavailable', 'course_id' => '42', 'user_id' => '77']) === array_fill(0, 5, null), 'Unavailable campus ignores stale identifiers');
$check($urls(['status' => 'absent']) === array_fill(0, 5, null), 'Absent campus');
$check(IntranetEnrollmentCourseNavigation::positiveId('1234567890123456789') === '1234567890123456789', 'Bigint preserved as string');
$check($urls(['status'=>'absent','intranet_code'=>'2026C0111A'])[4] === '/curs/mostrar-curs/#/2026C0111A',
    'Server-authorized course link is independent of Moodle');
foreach (['2026C0111A/evil','https://intranet.prisma.cat','2026C0111A?x','2026C0111A#',null,[]] as $bad) {
    $check($urls(['status'=>'absent','intranet_code'=>$bad])[4] === null, 'Reject invalid course code');
}
echo 'ENROLLMENT_COURSE_NAVIGATION: ' . $checks . ' PASS (calendar and links; no DB)' . PHP_EOL;
