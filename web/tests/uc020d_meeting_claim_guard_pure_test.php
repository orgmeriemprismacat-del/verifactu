<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRegistrationPromotionGuard.php';

$checks = 0;
$assert = static function (bool $ok, string $name) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    $checks++;
};
$proof = static fn(array $row): string =>
    CourseRegistrationPromotionGuard::meetingRowFingerprint($row);
$window = static function (string $code, mixed $starts, DateTimeImmutable $when): void {
    CourseRegistrationPromotionGuard::assertMeetingWindow($code, $starts, $when);
};
$tz = new DateTimeZone('Europe/Madrid');
$row = [
    'ID' => 7, 'CODI_DESCOMPTE' => 'TROB|7',
    'CURS_DESCOMPTE' => 'CURS|20|10',
    'DATA_INICI' => '2026-10-16 10:00:00', 'ESTAT' => 1,
];
$valid = $proof($row);
$assert((bool) preg_match('/^[a-f0-9]{64}$/D', $valid), 'opaque digest');
$rowSql = $row;
$rowSql['ID'] = '7';
$rowSql['ESTAT'] = '1';
$assert(hash_equals($valid, $proof($rowSql)), 'DB integer fetch canonical');
foreach ([
    'row id' => ['ID', 8],
    'code' => ['CODI_DESCOMPTE', 'TROB|8'],
    'scope percent' => ['CURS_DESCOMPTE', 'CURS|25|10'],
    'edition' => ['CURS_DESCOMPTE', 'CURS|20|11'],
    'start' => ['DATA_INICI', '2026-10-17 10:00:00'],
] as $name => [$field, $altered]) {
    $changed = $row;
    $changed[$field] = $altered;
    $assert(!hash_equals($valid, $proof($changed)), $name . ' changed');
}
foreach ([
    'inactive status' => ['ESTAT', 0],
    'missing id' => ['ID', null],
    'invalid scalar' => ['DATA_INICI', []],
] as $name => [$field, $invalid]) {
    $changed = $row;
    if ($name === 'missing id') unset($changed[$field]);
    else $changed[$field] = $invalid;
    try {
        $proof($changed);
        throw new LogicException('Unsafe meeting evidence accepted: ' . $name);
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) throw $e;
        $assert(in_array($e->getMessage(), [
            'COURSE_MEETING_PROMOTION_EVIDENCE_INVALID',
            'COURSE_MEETING_PROMOTION_EVIDENCE_INCOMPLETE',
        ], true), $name . ' rejected');
    }
}
$now = static fn(string $text): DateTimeImmutable => new DateTimeImmutable($text, $tz);
foreach ([
    'start inclusive' => '2026-10-16 10:00:00',
    'active same day' => '2026-10-16 11:00:00',
    'last day inclusive' => '2026-10-23 23:59:59',
] as $name => $instant) {
    $window('TROB|7', '2026-10-16 10:00:00', $now($instant));
    $assert(true, $name);
}
foreach ([
    'before start' => ['TROB|7','2026-10-16 10:00:00','2026-10-16 09:59:59',
        'COURSE_MEETING_PROMOTION_EXPIRED'],
    'after deadline' => ['TROB|7','2026-10-16 10:00:00','2026-10-24 00:00:00',
        'COURSE_MEETING_PROMOTION_EXPIRED'],
    'missing valid period' => ['TROB|0','2026-10-16 10:00:00','2026-10-16 12:00:00',
        'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'unsafe code' => ['TROB#7','2026-10-16 10:00:00','2026-10-16 12:00:00',
        'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'date overflow' => ['TROB|7','2026-02-30 10:00:00','2026-10-16 12:00:00',
        'COURSE_MEETING_PROMOTION_DATE_INVALID'],
    'missing date' => ['TROB|7',null,'2026-10-16 12:00:00',
        'COURSE_MEETING_PROMOTION_DATE_INVALID'],
] as $name => [$code,$starts,$instant,$message]) {
    try {
        $window($code, $starts, $now($instant));
        throw new LogicException('Invalid meeting window accepted: ' . $name);
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) throw $e;
        $assert($e->getMessage() === $message, $name);
    }
}
echo "UC020dMeetingClaimGuard: {$checks} PASS\n";
