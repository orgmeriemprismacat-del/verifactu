<?php

declare(strict_types=1);

// Execute the existing processor recovery boundary without its constructor.
// No PDO, SQL, HTTP, SMTP, filesystem writes or fiscal mutations.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;

$processor = (new ReflectionClass(FiscalDocumentJobProcessor::class))
    ->newInstanceWithoutConstructor();
$method = new ReflectionMethod(FiscalDocumentJobProcessor::class, 'verifiedRecoveredBytes');
$passed = 0;
$failed = 0;
$case = static function (string $label, callable $assertion) use (&$passed, &$failed): void {
    try {
        $assertion();
        echo 'PASS ', $label, PHP_EOL;
        ++$passed;
    } catch (Throwable $error) {
        fwrite(STDERR, 'FAIL ' . $label . ': ' . $error->getMessage() . PHP_EOL);
        ++$failed;
    }
};
$accept = static function (string $bytes) use ($processor, $method): void {
    $result = $method->invoke($processor,
        ['contents' => $bytes, 'hash' => hash('sha256', $bytes)], 'pdf');
    if ($result !== $bytes) throw new RuntimeException('Published bytes changed on recovery');
};
$reject = static function (string $bytes, string $hash) use ($processor, $method): void {
    try {
        $method->invoke($processor, ['contents' => $bytes, 'hash' => $hash], 'pdf');
    } catch (SifException $error) {
        if ($error->getCode() === 409) return;
        throw new RuntimeException('Expected fail-closed 409, received ' . $error->getCode());
    }
    throw new RuntimeException('Invalid PDF was accepted');
};
$case('complete PDF accepted', static fn () => $accept("%PDF-1.4\ncontents\n%%EOF\n"));
$case('trailing PDF whitespace accepted', static fn () => $accept("%PDF-1.7\n%%EOF  \r\n"));
$case('missing header rejected', static fn () => $reject(
    "contents\n%%EOF\n", hash('sha256', "contents\n%%EOF\n")));
$case('missing trailer rejected', static fn () => $reject(
    "%PDF-1.7\ncontents", hash('sha256', "%PDF-1.7\ncontents")));
$case('data appended after earlier EOF rejected', static fn () => $reject(
    "%PDF-1.7\n%%EOF\nincomplete incremental update",
    hash('sha256', "%PDF-1.7\n%%EOF\nincomplete incremental update")));
$case('hash mismatch rejected', static fn () => $reject(
    "%PDF-1.7\n%%EOF\n", str_repeat('0', 64)));
echo "UC-078 PDF recovery envelope: {$passed} PASS, {$failed} FAIL\n";
exit($passed === 6 && $failed === 0 ? 0 : 1);
