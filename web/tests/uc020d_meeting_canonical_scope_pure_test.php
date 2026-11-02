<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/CourseRegistrationPromotionGuard.php';
require dirname(__DIR__) . '/app/inc/CoursePromotionMailDescription.php';

$checks = 0;
$assert = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
};

// Every meeting scope admitted by the checkout must be representable in the
// already-versioned preview and mail formatter before any IDPAG or SMTP.
foreach ([
    'ordinary edition' => ['CURS|20|10', 'CURS', '10', 20],
    '100 percent' => ['CURS|100|ED-10', 'CURS', 'ED-10', 100],
    'underscored edition' => ['C_01|1|ED_11', 'C_01', 'ED_11', 1],
    'hyphen course' => ['C-02|5|2026', 'C-02', '2026', 5],
    'numeric edition' => ['CURS|25|0', 'CURS', '0', 25],
    'simple named edition' => ['CURS|7|ED', 'CURS', 'ED', 7],
] as $label => [$stored, $course, $edition, $pct]) {
    $actual = CourseRegistrationPromotionGuard::assertMeetingCanonicalScope(
        $stored, $course, $edition
    );
    $assert($actual === $pct, $label . ': percent');
    $email = CoursePromotionMailDescription::meeting('CODE|' . $actual . '|' . $edition);
    $assert(str_contains($email, 'CODE'), $label . ': mail compatibility');
}

foreach ([
    'legacy hash edition' => ['CURS|20|ED#10', 'CURS', 'ED#10', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'HTML edition' => ['CURS|20|ED<script>', 'CURS', 'ED<script>', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'whitespace edition' => ['CURS|20|ED 10', 'CURS', 'ED 10', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'empty edition' => ['CURS|20|', 'CURS', '', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'overlong edition' => ['CURS|20|' . str_repeat('X', 26), 'CURS', str_repeat('X', 26), 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'unsafe course' => ['CUR#S|20|ED', 'CUR#S', 'ED', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'HTML course' => ['CUR<script>|20|ED', 'CUR<script>', 'ED', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'wrong course' => ['OTHER|20|ED', 'CURS', 'ED', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'wrong edition' => ['CURS|20|11', 'CURS', '10', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'zero percent' => ['CURS|0|10', 'CURS', '10', 'COURSE_MEETING_PROMOTION_PERCENT_INVALID'],
    'over 100 percent' => ['CURS|101|10', 'CURS', '10', 'COURSE_MEETING_PROMOTION_PERCENT_INVALID'],
    'nonnumeric percent' => ['CURS|twenty|10', 'CURS', '10', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'leading zero percent' => ['CURS|020|10', 'CURS', '10', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'injected delimiter' => ['CURS|20|10|EXTRA', 'CURS', '10', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'missing percent' => ['CURS||10', 'CURS', '10', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'case alias course' => ['CURS|20|10', 'curs', '10', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'newline edition' => ["CURS|20|ED\n10", 'CURS', "ED\n10", 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
    'signed percent' => ['CURS|+20|10', 'CURS', '10', 'COURSE_MEETING_PROMOTION_SCOPE_INVALID'],
] as $label => [$stored, $course, $edition, $expected]) {
    try {
        CourseRegistrationPromotionGuard::assertMeetingCanonicalScope(
            $stored, $course, $edition
        );
        throw new LogicException('Accepted invalid meeting scope: ' . $label);
    } catch (RuntimeException $error) {
        if ($error instanceof LogicException) throw $error;
        $assert($error->getMessage() === $expected, $label);
    }
}

echo "UC020dMeetingCanonicalScope: {$checks} PASS\n";
