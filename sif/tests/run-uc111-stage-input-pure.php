<?php

declare(strict_types=1);

/**
 * Real stage.php early gates and argument functions, no DB/HMAC/HTTP.
 * php sif/tests/run-uc111-stage-input-pure.php
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;

putenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=0');
$_SERVER['REQUEST_METHOD'] = 'POST';
http_response_code(200);
ob_start();
include dirname(__DIR__) . '/public/api/novice-promotion/stage.php';
$result = json_decode((string) ob_get_clean(), true);
if (http_response_code() !== 503 || ($result['error'] ?? null) !== 'UC111_STAGE_DISABLED') {
    throw new RuntimeException('Default-off staging endpoint performed work.');
}
$passed = 1;
echo "[PASS] POST OFF before DB/HMAC\n";
foreach ([1, 4, PHP_INT_MAX, '1', '4', (string) PHP_INT_MAX] as $v) {
    if (uc111StageId($v) !== (int) $v) throw new RuntimeException('Valid ID rejected.');
    ++$passed;
}
foreach ([null, false, true, 0, -1, 1.1, '0', '01', '1e3', '1.0', '1bogus',
    ' ', (string) PHP_INT_MAX . '0', [], ['1']] as $v) {
    try { uc111StageId($v); throw new RuntimeException('Invalid ID accepted'); }
    catch (SifException $e) { if ($e->getCode() !== 422) throw $e; ++$passed; }
}
foreach (['student:stable:123', 'person:10', 'ABC-4_5'] as $v) {
    if (uc111StagePartyKey($v) !== $v) throw new RuntimeException('Valid party key rejected.');
    ++$passed;
}
foreach ([null, false, ' 123', "person:\n2", 'a/b', '', str_repeat('a', 101)] as $v) {
    try { uc111StagePartyKey($v); throw new RuntimeException('Invalid party key accepted'); }
    catch (SifException $e) { ++$passed; }
}
$price = [
    'gross_amount' => '100.00',
    'discount_amount' => '10.00',
    'net_amount' => '90.00',
    'price_rule_version' => 'web-test-v1',
    'tax_snapshot' => ['source' => 'server-side-synthetic', 'regime' => 'EXEMPT'],
];
if (uc111StagePriceSnapshot($price) !== $price) throw new RuntimeException('Valid price rejected.');
++$passed;
foreach ([null, [], ['90.00'], array_replace($price, ['net_amount' => 90.0]),
    array_replace($price, ['net_amount' => '9e1']),
    array_replace($price, ['price_rule_version' => '']),
    array_replace($price, ['tax_snapshot' => []])] as $bad) {
    try { uc111StagePriceSnapshot($bad); throw new RuntimeException('Invalid price accepted'); }
    catch (SifException $e) { ++$passed; }
}
echo "UC111 enrollment stage input (offline): {$passed} PASS / 0 FAIL; no DB/HMAC/network.\n";
