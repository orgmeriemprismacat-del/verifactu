<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CoursePromotionMailDescription.php';

$count = 0;
$assert = static function (bool $ok, string $label) use (&$count): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$count;
};
foreach ([
    'personal percent' => ['CODE_2026|10|0', "<p><strong>Codi promocional d'un 10%:</strong> CODE_2026</p>"],
    'personal percent 100' => ['CODE_2026|100|0', "<p><strong>Codi promocional d'un 100%:</strong> CODE_2026</p>"],
    'amount in euros' => ['CODE_2026|20.00|1', '<p><strong>Codi promocional de 20.00€:</strong> CODE_2026</p>'],
    'amount one cent' => ['CODE_2026|0.01|1', '<p><strong>Codi promocional de 0.01€:</strong> CODE_2026</p>'],
    'fixed final price' => ['CODE_2026|30.00|2', '<p><strong>Codi promocional amb preu final de 30.00€:</strong> CODE_2026</p>'],
    'fixed free price' => ['CODE_2026|0.00|2', '<p><strong>Codi promocional amb preu final de 0.00€:</strong> CODE_2026</p>'],
    'hyphen in code' => ['PROMO-2026|20.00|1', '<p><strong>Codi promocional de 20.00€:</strong> PROMO-2026</p>'],
] as $label => [$canonical, $expected]) {
    $assert(CoursePromotionMailDescription::unique($canonical) === $expected, $label);
}
foreach ([
    'meeting normal' => ['MEET|20|10', '<p><strong>Codi descompte del 20% per una trobada:</strong> MEET</p>'],
    'meeting 100' => ['MEET|100|10', '<p><strong>Codi descompte del 100% per una trobada:</strong> MEET</p>'],
    'meeting underscore edition' => ['MEET_2|5|ED-10', '<p><strong>Codi descompte del 5% per una trobada:</strong> MEET_2</p>'],
] as $label => [$canonical, $expected]) {
    $assert(CoursePromotionMailDescription::meeting($canonical) === $expected, $label);
}
foreach ([
    'missing code' => '|10|0',
    'HTML injection' => '<img>|10|0',
    'bad mode' => 'CODE|20.00|3',
    'zero percent' => 'CODE|0|0',
    'overlong percent' => 'CODE|101|0',
    'leading zero percent' => 'CODE|01|0',
    'zero amount' => 'CODE|0.00|1',
    'invalid decimal places' => 'CODE|20.0|1',
    'negative amount' => 'CODE|-20.00|1',
    'overlong fixed money' => 'CODE|9999999999.00|2',
    'too many components' => 'CODE|20.00|1|extra',
    'legacy hash code not approved' => 'CODE#H|10|0',
] as $label => $canonical) {
    try {
        CoursePromotionMailDescription::unique($canonical);
        throw new LogicException('Invalid mail unique accepted: ' . $label);
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) throw $e;
        $assert($e->getMessage() === 'COURSE_PROMOTION_EMAIL_INVALID', $label);
    }
}
foreach ([
    'meeting html' => '<svg>|20|10',
    'meeting zero percent' => 'MEET|0|10',
    'meeting over percent' => 'MEET|101|10',
    'meeting invalid edition' => 'MEET|20|ED#10',
    'meeting pipe injected' => 'MEET|20|10|X',
    'meeting unsafe hash code' => 'MEET#A|20|10',
] as $label => $canonical) {
    try {
        CoursePromotionMailDescription::meeting($canonical);
        throw new LogicException('Invalid mail meeting accepted: ' . $label);
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) throw $e;
        $assert($e->getMessage() === 'COURSE_MEETING_PROMOTION_EMAIL_INVALID', $label);
    }
}
echo "UC020dPromotionMailDescription: {$count} PASS\n";
