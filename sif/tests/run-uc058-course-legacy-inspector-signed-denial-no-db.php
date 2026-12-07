<?php

declare(strict_types=1);

/**
 * Read-only postpayment inspector denial evidence tests. No DB, SMTP or IO.
 * The inspected bank outcome is NOT sufficient if frozen amount/source drifts.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\PostPaymentPipelineInspector;

$check = new ReflectionMethod(PostPaymentPipelineInspector::class, 'signedDenialMatchesFrozenIntent');
$intent = [
    'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => 456, 'IDPAG' => 123,
    'EXPECTED_AMOUNT' => '100.00',
    'SNAPSHOT_JSON' => json_encode([
        'inscription' => ['ID' => 456],
        'payment' => ['idpag' => 123, 'amount' => '100.00'],
    ], JSON_THROW_ON_ERROR),
];
$bank = [
    'STATUS' => 'ERROR', 'SIGNATURE_VALID' => 1,
    'RESPONSE_CODE' => '0190', 'BANK_AMOUNT' => '100.00',
];
$passed = 0;
$assert = static function (bool $expected, array $changedIntent, array $changedBank, string $label)
    use ($check, $intent, $bank, &$passed): void {
    $result = $check->invoke(null, array_replace($intent, $changedIntent), array_replace($bank, $changedBank));
    if ($result !== $expected) throw new RuntimeException('FAIL: ' . $label);
    ++$passed;
    echo 'PASS ', $label, PHP_EOL;
};
$assert(true, [], [], 'signed declined bank amount and frozen intent agree');
$assert(false, [], ['SIGNATURE_VALID' => 0], 'unsigned denial is rejected');
$assert(false, [], ['STATUS' => 'VALIDATED'], 'accepted bank outcome is not a denial');
$assert(false, [], ['RESPONSE_CODE' => '0099'], 'successful bank response not a denial');
$assert(false, [], ['RESPONSE_CODE' => 'not-a-code'], 'malformed bank response is rejected');
$assert(false, [], ['BANK_AMOUNT' => '101.00'], 'bank amount mismatches expected');
$assert(false, ['EXPECTED_AMOUNT' => '101.00'], [], 'frozen expected amount mismatches bank');
$assert(false, ['SOURCE_ID' => 999], [], 'source enrollment must match snapshot');
$assert(false, ['IDPAG' => 999], [], 'source IDPAG must match snapshot');
$assert(false, ['SNAPSHOT_JSON' => '{"not_a_snapshot":true}'], [], 'unknown snapshot has no payment provenance');
$assert(false, ['SNAPSHOT_JSON' => 'invalid_json'], [], 'invalid JSON fails closed');
$assert(false, ['SOURCE_TYPE' => 'PACK'], [], 'only CURS payment intents apply');
$assert(false, ['EXPECTED_AMOUNT' => '0.00'], ['BANK_AMOUNT' => '0.00'], 'zero euro denial cannot be classified');
$assert(false, [], ['BANK_AMOUNT' => '100.001'], 'excess money precision is rejected');
echo "UC058 signed-denial read-only inspector: {$passed}/14 checks PASS (pure, no DB)\n";
