<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/inc/PublicCourseRelatedPack.php';

function check(bool $condition, string $case): void
{
    if (!$condition) {
        throw new RuntimeException('Failed: ' . $case);
    }
}

$active = new stdClass();
check(PublicCourseRelatedPack::load(fn() => $active) === $active, 'active pack remains visible');
check(PublicCourseRelatedPack::load(fn() => throw new Exception('', 2624)) === null,
    'closed optional pack is omitted');

foreach ([2615, 2616, 2617, 2702, 404, 0, 1212] as $code) {
    $cause = new Exception('underlying failure', $code);
    try {
        PublicCourseRelatedPack::load(fn() => throw $cause);
        throw new RuntimeException('Unexpectedly ignored code ' . $code);
    } catch (Exception $error) {
        check($error === $cause, 'non-2624 exception ' . $code . ' is preserved');
    }
}

$infrastructure = new RuntimeException('infrastructure failure', 2624);
try {
    PublicCourseRelatedPack::load(fn() => throw $infrastructure);
    throw new RuntimeException('Unexpectedly ignored infrastructure error');
} catch (RuntimeException $error) {
    check($error === $infrastructure, '2624 infrastructure failure not suppressed');
}

$typeError = new TypeError('underlying type error');
try {
    PublicCourseRelatedPack::load(fn() => throw $typeError);
    throw new RuntimeException('Unexpectedly ignored TypeError');
} catch (TypeError $error) {
    check($error === $typeError, 'type errors are preserved');
}

$info = file_get_contents(__DIR__ . '/../app/Info.php');
check(is_string($info), 'Info.php source readable');
check(substr_count($info, 'PublicCourseRelatedPack::load(') === 2,
    'both related-pack sources are isolated');
check(str_contains($info, '$cursosRel = [];') && str_contains($info, '$packsRel = [];'),
    'related lists initialized for zero visible elements');

echo "PublicCourseRelatedPack: OK\n";
