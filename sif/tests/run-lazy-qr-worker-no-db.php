<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Service\LazyQrCodePngEncoder;
use Prisma\Sif\Service\QrCodePngEncoderFactory;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$calls = 0;
$encoder = new LazyQrCodePngEncoder(static function () use (&$calls): QrCodePngEncoderInterface {
    $calls++;
    if ($calls === 1) {
        throw new RuntimeException('simulated unavailable encoder');
    }
    return new class implements QrCodePngEncoderInterface {
        public function encode(string $payload, string $errorCorrection = 'M'): string
        {
            return $payload . ':' . $errorCorrection;
        }
    };
});

check($calls === 0, 'Construction must not resolve the encoder');
try {
    $encoder->encode('first');
    throw new LogicException('Expected initialization failure');
} catch (RuntimeException $error) {
    check($error->getMessage() === 'simulated unavailable encoder', 'Initialization error must propagate');
}
check($calls === 1, 'First QR job attempts initialization');
check($encoder->encode('second', 'Q') === 'second:Q', 'A later QR job retries initialization');
check($encoder->encode('third') === 'third:M', 'Subsequent jobs delegate their own payload');
check($calls === 2, 'Successful initialization is reused');

foreach ([
    ['qr_encoder' => 'php', 'qr_php_library' => '/nonexistent-sif-qr/library.php'],
    ['qr_encoder' => 'cli', 'qrencode_binary' => '/nonexistent-sif-qr/qrencode'],
] as $config) {
    $lazy = QrCodePngEncoderFactory::lazyFromConfig($config);
    try {
        $lazy->encode('https://example.invalid');
        throw new LogicException('Expected missing dependency failure');
    } catch (RuntimeException $error) {
        check(str_contains($error->getMessage(), 'not available'), 'Missing dependency must fail only when used');
    }
}

foreach (['run-document-worker.php', 'run-document-worker-batch.php', 'comvive-uc004-fiscal-pdf-preview.php'] as $script) {
    $source = file_get_contents(dirname(__DIR__) . '/scripts/' . $script);
    check(is_string($source) && str_contains($source, 'QrCodePngEncoderFactory::lazyFromConfig(')
        && !str_contains($source, 'QrCodePngEncoderFactory::fromConfig('), 'Worker must use lazy factory: ' . $script);
}
echo "PASS: lazy QR initialization, failure, retry, reuse and worker wiring\n";
