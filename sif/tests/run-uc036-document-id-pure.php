<?php

declare(strict_types=1);

// UC-036 signed-download boundary regression. Pure PHP: no DB, network,
// secrets, fiscal mutations or storage. Safe in any environment.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/DocumentDownloadId.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DocumentDownloadId;

$passed = 0;
$failed = 0;

$assert = static function (bool $ok, string $name) use (&$passed, &$failed): void {
    if ($ok) {
        echo "[PASS] {$name}\n";
        ++$passed;
    } else {
        fwrite(STDERR, "[FAIL] {$name}\n");
        ++$failed;
    }
};

$valid = [
    'JSON integer 1' => 1,
    'JSON integer max' => 2147483647,
    'decimal string 1' => '1',
    'decimal string max' => '2147483647',
];
foreach ($valid as $name => $value) {
    $assert(
        DocumentDownloadId::fromJson($value) === (int) $value,
        $name
    );
}

$invalid = [
    'missing' => null,
    'zero integer' => 0,
    'negative integer' => -1,
    'overflow integer' => 2147483648,
    'zero string' => '0',
    'negative string' => '-1',
    'overflow string' => '2147483648',
    'leading zeros' => '01',
    'trailing garbage' => '1abc',
    'leading space' => ' 1',
    'trailing space' => '1 ',
    'scientific notation' => '1e2',
    'decimal notation' => '1.0',
    'empty string' => '',
    'JSON float' => 1.5,
    'JSON boolean' => true,
    'JSON false' => false,
    'JSON array' => [1],
    'JSON object' => (object) ['id' => 1],
    'unicode digits' => '١',
];
foreach ($invalid as $name => $value) {
    try {
        DocumentDownloadId::fromJson($value);
        $assert(false, $name);
    } catch (SifException $error) {
        $assert($error->getCode() === 422, $name);
    } catch (Throwable $error) {
        $assert(false, $name . ' unexpected exception');
    }
}

// Verify the JSON decoding boundary really preserves the expected types.
foreach (['{"document_id":1.5}', '{"document_id":true}', '{"document_id":"1abc"}'] as $body) {
    $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    try {
        DocumentDownloadId::fromJson($payload['document_id']);
        $assert(false, 'JSON decoded invalid identifier');
    } catch (SifException $error) {
        $assert($error->getCode() === 422, 'JSON decoded invalid identifier');
    }
}

echo "{$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed > 0 ? 0 : 1);
