<?php

declare(strict_types=1);

// Unit renderer contract only: no SQL, SMTP, real PDF engine or QR decoder.
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/VerifactuFiscalPdfRendererTest.php';

$test = new Prisma\Sif\Tests\Unit\VerifactuFiscalPdfRendererTest();
$passed = 0;
$failed = 0;
foreach (get_class_methods($test) as $method) {
    if (!str_starts_with($method, 'test')) {
        continue;
    }
    try {
        $test->{$method}();
        ++$passed;
        echo 'PASS ' . $method . PHP_EOL;
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, 'FAIL ' . $method . ': ' . $error->getMessage() . PHP_EOL);
    }
}
echo 'UC-078 renderer: ' . $passed . ' PASS, ' . $failed . ' FAIL' . PHP_EOL;
exit($passed > 0 && $failed === 0 ? 0 : 1);
