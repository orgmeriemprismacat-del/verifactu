<?php

declare(strict_types=1);

// Strict trace-validation regression. Intended for php -n, with no DB,
// network, HMAC keys, mbstring or actual invoice emission.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoicePayloadValidator;

$validator = new InvoicePayloadValidator();
$trace = new ReflectionMethod($validator, 'assertTraceMetadata');
$passed = 0;

$allows = static function (string $name, array $payload) use ($trace, $validator, &$passed): void {
    $trace->invoke($validator, $payload);
    ++$passed;
    echo "PASS accepts {$name}\n";
};
$denies = static function (string $name, array $payload) use ($trace, $validator, &$passed): void {
    try {
        $trace->invoke($validator, $payload);
    } catch (SifException $e) {
        if ($e->getCode() === 422) {
            ++$passed;
            echo "PASS rejects {$name}\n";
            return;
        }
        throw $e;
    }
    throw new RuntimeException('Invalid trace metadata accepted: ' . $name);
};

$allows('valid canonical trace', [
    'request_id' => 'req-uc069-0001',
    'correlation_id' => 'UC004:signed-context',
    'actor_role' => 'FACTURACIO',
    'actor_type' => 'HUMAN',
]);
$allows('80 Unicode codepoints in actor role', ['actor_role' => str_repeat('À', 80)]);
$allows('120 Unicode codepoints in request id', ['request_id' => str_repeat('À', 120)]);
$allows('trace metadata absent', []);
$denies('81 Unicode codepoints in actor role', ['actor_role' => str_repeat('À', 81)]);
$denies('121 Unicode codepoints in request id', ['request_id' => str_repeat('À', 121)]);
$denies('invalid UTF-8', ['actor_role' => "\xFF"]);
$denies('leading spaces', ['request_id' => ' req-uc069']);
$denies('trailing spaces', ['actor_role' => 'FACTURACIO ']);
$denies('nonstring actor role', ['actor_role' => true]);
$denies('lowercase actor type', ['actor_type' => 'human']);

echo "{$passed}/11 PASS (InvoicePayloadValidator trace; no DB)\n";
exit($passed === 11 ? 0 : 1);
