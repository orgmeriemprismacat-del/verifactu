<?php
declare(strict_types=1);

// Pure fixtures and isolated disabled entry points. No live database or HTTP.
foreach (['run-uc002-receipt-unit.php', 'Contract/uc012-payment-replay-invariant-no-db.php',
          'Contract/uc012-payment-replay-no-db.php'] as $suite) {
    $process = proc_open([PHP_BINARY, __DIR__ . '/' . $suite],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start pure suite');
    $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    echo $output;
    if ($exit !== 0 || $errors !== '') throw new RuntimeException('Pure suite failed: ' . $suite);
}
$root = dirname(__DIR__, 2);
$boundaries = ['intranet/alumnes-pagaments.php', 'intranet/app/ajax/alumnes/efectuarPagament.php',
    'sif/public/api/claim-payments/register.php', 'sif/public/api/debt-claims/manage.php'];
$count = 0;
foreach ($boundaries as $path) {
    foreach (['GET', 'POST', 'PUT'] as $method) {
        $code = '$_SERVER["REQUEST_METHOD"]=' . var_export($method, true) . ';'
            . 'include ' . var_export($root . '/' . $path, true) . ';'
            . 'if(http_response_code()!==503 || session_status()!==PHP_SESSION_NONE'
            . ' || class_exists("SifPaymentWorkspace",false)'
            . ' || class_exists("Prisma\\Sif\\Service\\DebtClaimLifecycleService",false)) exit(1);';
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start boundary probe');
        $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process); $json = json_decode($output, true);
        if ($exit !== 0 || $errors !== '' || ($json['status'] ?? '') !== 'UNAVAILABLE'
            || ($json['ok'] ?? null) !== false) throw new RuntimeException('Disabled boundary failed');
        echo '[PASS] ', $path, ' ', $method, ' blocked before dependencies/session', PHP_EOL;
        $count++;
    }
}
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Unit/PaymentActionGatewayTransactionTest.php';
$test = new Prisma\Sif\Tests\Unit\PaymentActionGatewayTransactionTest();
$gateway = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    $method->invoke($test); $gateway++;
    echo '[PASS] gateway ', $method->getName(), PHP_EOL;
}
if ($count !== 12 || $gateway !== 5) throw new RuntimeException('Unexpected pure coverage');
$allocation = new Prisma\Sif\Service\PaymentEnrollmentFundAllocationService(
    new Prisma\Sif\Repository\EnrollmentFundMovementRepository(new Prisma\Sif\Domain\UuidGenerator())
);
$guard = new ReflectionMethod($allocation, 'assertExistingPlanMatches');
$existing = [
    ['UUID_FACTURA'=>'invoice-A','ID_INSC_DESTI'=>2,'IMPORT'=>'2.00','ID_FACTURA_LINIA'=>12],
    ['UUID_FACTURA'=>'invoice-A','ID_INSC_DESTI'=>1,'IMPORT'=>'1.00','ID_FACTURA_LINIA'=>11],
];
$plan = [
    ['uuid_factura'=>'invoice-A','id_insc'=>1,'amount_cents'=>100,'invoice_line_id'=>11],
    ['uuid_factura'=>'invoice-A','id_insc'=>2,'amount_cents'=>200,'invoice_line_id'=>12],
];
$guard->invoke($allocation, $existing, $plan);
echo "[PASS] attribution replay matches independent row order", PHP_EOL;
foreach (['amount_cents'=>201, 'invoice_line_id'=>99] as $key=>$changed) {
    $different=$plan; $different[1][$key]=$changed;
    try {
        $guard->invoke($allocation, $existing, $different);
        throw new RuntimeException('Attribution mismatch was accepted');
    } catch (Prisma\Sif\Exception\SifException $error) {
        if ($error->getCode()!==409) throw $error;
    }
    echo "[PASS] attribution replay rejects ", $key, " drift", PHP_EOL;
}
echo "Consolidation boundaries: 12; gateway: 5; existing suites: 3 PASS. No MySQL/HTTP/SMTP.", PHP_EOL;
