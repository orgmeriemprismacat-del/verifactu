<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocEntityPaymentService;

final class Uc013PaymentNoDatabase extends PDO
{
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new LogicException('Invalid input reached repository');
    }
}
$service = (new ReflectionClass(UsocEntityPaymentService::class))->newInstanceWithoutConstructor();
$passed = 0;
foreach (['0', '-1', '10.001', '10.000', '1e2', '1,20', '10000000000', 10.0, true, [], null] as $amount) {
    try {
        $service->registerByEntityInvoiceUuid(new Uc013PaymentNoDatabase(), 'entity-invoice', ['amount' => $amount]);
        throw new LogicException('Invalid payment amount accepted');
    } catch (SifException $exception) {
        if ($exception->getCode() !== 422) throw $exception;
        ++$passed;
    }
}
$root = dirname(__DIR__, 2);
$run = static function (array $args) use ($root): void {
    $process = proc_open(array_merge([PHP_BINARY], $args), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) throw new RuntimeException('Could not run CLI fixture');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit === 0 || !str_contains($output, 'Invalid USOC')) {
        throw new RuntimeException('CLI did not reject input before database access: ' . implode(' ', $args) . ': ' . $output);
    }
};
foreach (['0.001', '1e2', '10000000000.00'] as $amount) {
    foreach (['process', 'preview'] as $mode) {
        $run(['sif/scripts/' . $mode . '-redsys-usoc.php', 'ORDER-TEST', '--usoc-amount=' . $amount, '--id-insc=1']);
        ++$passed;
    }
    $run(['sif/scripts/process-usoc-entity-payment.php', '--uuid-factura=entity-invoice', '--amount=' . $amount, '--movement-date=2026-10-26']);
    ++$passed;
}
$file = tempnam(sys_get_temp_dir(), 'uc013-entity-');
try {
    foreach (['0.001', '1e2', 90.25] as $amount) {
        file_put_contents($file, json_encode(['idpag' => 1, 'id_insc' => 2, 'student_amount' => '10.00', 'amount' => $amount,
            'student_invoice_uuid' => 'student', 'billing' => ['name' => 'USOC', 'nif' => 'G00000000']], JSON_PRESERVE_ZERO_FRACTION));
        $run(['sif/scripts/preview-usoc-entity.php', '--payload-file=' . $file]);
        ++$passed;
    }
} finally {
    unlink($file);
}
echo "UC-013 payment/CLI input: {$passed} passed, 0 failed\n";
