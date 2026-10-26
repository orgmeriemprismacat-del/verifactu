<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocCourseChangePricingReader;
use Prisma\Sif\Service\UsocCourseChangeExecutionPreparationService;
use Prisma\Sif\Service\UsocCourseChangeFundPlanService;
use Prisma\Sif\Service\UsocCourseChangeTargetResolver;

$passed = 0;
$check = static function (bool $ok, string $message) use (&$passed): void {
    if (!$ok) throw new RuntimeException($message);
    ++$passed;
};
$reject = static function (callable $call) use ($check): void {
    try { $call(); throw new LogicException('Expected rejection'); }
    catch (SifException $error) { $check($error->getCode() === 422, 'Invalid target status'); }
};
$target = ['target_standard_course_amount' => '90.00', 'target_student_course_amount' => '10.00', 'management_fee' => '0.00'];
$service = (new ReflectionClass(UsocCourseChangeExecutionPreparationService::class))->newInstanceWithoutConstructor();
$normalize = new ReflectionMethod($service, 'normalizeTarget');
foreach (['target_standard_course_amount', 'target_student_course_amount', 'management_fee'] as $field) {
    foreach ([1.5, true, [], '-0.01', '0.001', '1e2'] as $invalid) {
        $input = array_replace($target, [$field => $invalid]);
        $reject(fn() => $normalize->invoke($service, $input));
        $reject(fn() => (new UsocCourseChangeTargetResolver())->resolve($input));
    }
}
foreach (['9223372036854775808', 1.0, [], '1e2'] as $invalid) {
    $reject(fn() => $normalize->invoke($service, $target + ['price_id' => $invalid]));
}
$selector = ['year' => '2027', 'month' => '01', 'course' => 'CURS-B', 'change_number' => 4];
$check(UsocCourseChangePricingReader::targetRequest($selector) === $selector, 'Edition selector');
foreach (['management_fee', 'target_student_course_amount', 'target_standard_course_amount', 'contract_quote', 'price_id'] as $forged) {
    $reject(fn() => UsocCourseChangePricingReader::targetRequest($selector + [$forged => '1.00']));
}
foreach ([true, 4.0, '1e0', '5', []] as $invalid) {
    $reject(fn() => UsocCourseChangePricingReader::targetRequest(array_replace($selector, ['change_number' => $invalid])));
}
$pricing = ['year' => '2027', 'contract_quote' => ['student_amount' => '10.00', 'entity_amount' => '80.00']];
$reordered = ['contract_quote' => ['entity_amount' => '80.00', 'student_amount' => '10.00'], 'year' => '2027'];
$check(UsocCourseChangePricingReader::fingerprint($pricing) === UsocCourseChangePricingReader::fingerprint($reordered), 'Fingerprint survives MySQL JSON object reordering');
$reordered['contract_quote']['entity_amount'] = '80.01';
$check(UsocCourseChangePricingReader::fingerprint($pricing) !== UsocCourseChangePricingReader::fingerprint($reordered), 'Fingerprint binds exact money');
$plan = ['operation' => 'course_change', 'requires_usoc_orchestration' => true, 'actions' => [
    ['payer_role' => 'student', 'net_paid' => '10.00', 'invoice_uuid' => 'student'],
    ['payer_role' => 'entity', 'net_paid' => '15.00', 'invoice_uuid' => 'entity']]];
foreach (['-0.01', '0.001', 1.0, []] as $invalid) {
    $bad = $plan; $bad['actions'][0]['net_paid'] = $invalid;
    $reject(fn() => (new UsocCourseChangeFundPlanService())->plan($bad, ['target_student_total' => '10.00', 'target_entity_total' => '80.00']));
}
foreach (['UsocCourseChangeTargetResolverTest', 'UsocCourseChangeFundPlanServiceTest', 'UsocCourseChangeIdempotencyTest'] as $name) {
    require_once __DIR__ . '/Integration/' . $name . '.php';
    $class = 'Prisma\\Sif\\Tests\\Integration\\' . $name;
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->name, 'test')) continue;
        $method->invoke($test);
        ++$passed;
    }
}
echo "UC-013 course-change exact input: {$passed} passed, 0 failed\n";
