<?php

declare(strict_types=1);

// Driver-free regression for the formerly failing generic expiry boundary.
// Exit 1 means the expiry safety requirement remains unsatisfied.
// Uses the existing driver-free PDO double, never a live connection.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = $argv[1] ?? dirname(__DIR__, 2);
require $root . '/sif/src/autoload.php';
require $root . '/sif/tests/Support/Assert.php';
require $root . '/sif/tests/Unit/RedsysPaymentIntentRecoveryUnitTest.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Unit\Uc063RacePdo;

$failed = 0;
foreach ([true, false] as $firstRead) {
    $input = [
        'ds_order' => '0630Expiry01', 'source_type' => 'GRUP', 'source_id' => '42',
        'expected_amount' => '12.30', 'currency' => 'EUR', 'terminal' => '1',
        'snapshot' => ['reference' => 'expiry-probe'], 'created_by' => 'test',
        // A stale initial row and a stale race winner must both be rejected.
        // In the race, the candidate must still be fresh to reach INSERT.
        'expires_at' => $firstRead ? '2000-01-01 00:00:00' : '2099-01-01 00:00:00',
    ];
    $db = new Uc063RacePdo();
    $db->initialVisible = $firstRead;
    $db->winner = [
        'UUID_INTENT' => 'existing-uuid', 'DS_ORDER' => $input['ds_order'],
        'STATUS' => 'PENDING', 'IDPAG' => null, 'SOURCE_TYPE' => 'GRUP',
        'SOURCE_ID' => '42', 'EXPECTED_AMOUNT' => '12.30', 'CURRENCY' => 'EUR',
        'TERMINAL' => '1', 'SNAPSHOT_JSON' => json_encode($input['snapshot']),
        'CREATED_BY' => 'test', 'EXPIRES_AT' => '2000-01-01 00:00:00',
    ];
    $label = $firstRead ? 'initial-read' : 'duplicate-key-recovery';
    try {
        $result = (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(), new UuidGenerator()
        ))->create($db, $input);
        echo '[FAIL] ' . $label . ': expired PENDING returned; reused='
            . json_encode($result['idempotency_reused']) . PHP_EOL;
        $failed++;
    } catch (SifException $error) {
        if ($error->getCode() === 409
            && preg_match('/expir|venc|caduc/i', $error->getMessage()) === 1) {
            echo '[PASS] ' . $label . ': expired intent rejected' . PHP_EOL;
        } else {
            echo '[FAIL] ' . $label . ': unrelated rejection: ' . $error->getMessage() . PHP_EOL;
            $failed++;
        }
    } catch (Throwable $error) {
        echo '[FAIL] ' . $label . ': unexpected ' . get_class($error) . PHP_EOL;
        $failed++;
    }
}
echo (2 - $failed) . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
