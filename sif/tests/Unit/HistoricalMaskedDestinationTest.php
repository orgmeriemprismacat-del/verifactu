<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Http\HistoricalPaymentAccessController as Controller;
use Prisma\Sif\Service\PaymentAccessEmailMask as Mask;

$select = new ReflectionMethod(Controller::class, 'requestResponse');
$neutral = ['ok' => true, 'already_verified' => false];
$accepted = $neutral + ['masked_destination' => Mask::forDisplay('evi.person@example.test')];
$count = 0;
function checkMask(bool $condition): void {
    global $count;
    if (!$condition) throw new RuntimeException('Mask assertion failed #' . ($count + 1));
    ++$count;
}
foreach (['CURS','PACK','GRUP','REGAL'] as $source) {
    $scope = ['source' => $source, 'authenticated_locator' => true];
    checkMask($select->invoke(null, $scope, $accepted) === $accepted);
    // An authenticated historical handle alone is not proof of an authentic locator.
    checkMask($select->invoke(null, ['source' => $source], $accepted) === $neutral);
    checkMask($select->invoke(null, ['source' => $source, 'authenticated_locator' => false], $accepted) === $neutral);
    checkMask($select->invoke(null, ['source' => $source, 'authenticated_locator' => '1'], $accepted) === $neutral);
    foreach ([
        [], $neutral, ['ok' => false, 'already_verified' => false, 'masked_destination' => $accepted['masked_destination']],
        ['ok' => true, 'already_verified' => true, 'masked_destination' => $accepted['masked_destination']],
        array_replace($accepted, ['masked_destination' => 'person@example.test']),
        array_replace($accepted, ['masked_destination' => "evi****@example.test\n"]),
        array_replace($accepted, ['masked_destination' => ['evi****@example.test']]),
    ] as $invalid) {
        checkMask($select->invoke(null, $scope, $invalid) === $neutral);
    }
    checkMask($select->invoke(null, $scope, $accepted + ['idpag' => 999, 'email' => 'person@example.test', 'token' => 'private']) === $accepted);
}
foreach (['a@example.test' => '****@example.test', 'ana@example.test' => 'an****@example.test',
    'qa.inbox@example.test' => 'qa.****@example.test',
    '"a@private"@example.test' => '****@example.test'] as $input => $output) {
    checkMask(Mask::forDisplay($input) === $output);
    checkMask(Mask::isDisplayMask($output));
}
echo "PASS historical masked destination: $count assertions\n";
