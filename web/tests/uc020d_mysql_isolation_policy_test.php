<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRegistrationPromotionGuard.php';

$count = 0;
$assert = static function (bool $ok, string $label) use (&$count): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    $count++;
};
$policy = static function (mixed $level): void {
    CourseRegistrationPromotionGuard::assertUniqueClaimIsolation($level);
};
foreach ([
    'REPEATABLE-READ', 'SERIALIZABLE', 'repeatable-read', 'serializable'
] as $value) {
    $policy($value);
    $assert(true, 'allowed MySQL8 transaction isolation: ' . $value);
}
foreach ([
    'READ-COMMITTED', 'READ-UNCOMMITTED', 'READ COMMITTED', '', 'AUTOCOMMIT',
    'SNAPSHOT', null, false, 0, ['REPEATABLE-READ']
] as $value) {
    try {
        $policy($value);
        throw new LogicException('Accepted unsafe isolation');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) throw $e;
        $assert($e->getMessage() === 'COURSE_PROMOTION_REQUIRES_REPEATABLE_READ',
            'unsafe isolation rejected');
    }
}
echo "UC020dMySQLIsolationPolicy: {$count} PASS\n";
