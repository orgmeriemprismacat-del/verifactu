<?php

declare(strict_types=1);

namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function validation(string $message): self { return new self($message, 422); }
    }
}
namespace {
    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Service\RedsysCoursePaymentStatusService;
    // Loads the actual canonical status service, not a replacement parser.
    // Its unused constructor dependencies are never instantiated.
    require __DIR__ . '/../src/Service/RedsysCoursePaymentStatusService.php';
    $endpoint = file_get_contents(__DIR__ . '/../public/api/redsys/course-intent.php');
    $passed = $failed = 0;
    $check = static function (string $label, bool $ok) use (&$passed, &$failed): void {
        echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
        $ok ? ++$passed : ++$failed;
    };
    $valid = [42, '42', PHP_INT_MAX, (string) PHP_INT_MAX];
    foreach ($valid as $value) {
        $check('canonical IDPAG accepted: ' . get_debug_type($value),
            RedsysCoursePaymentStatusService::requireCanonicalIdpag($value) === (int) $value);
    }
    $invalid = [true, false, 42.0, 42.5, '042', ' 42', '42 ', '+42', '-42',
        0, '0', null, [], '1e2', (string) PHP_INT_MAX . '0', '9223372036854775808', '', '4.2'];
    foreach ($invalid as $value) {
        $rejected = false;
        try { RedsysCoursePaymentStatusService::requireCanonicalIdpag($value); }
        catch (SifException $error) { $rejected = $error->getCode() === 422; }
        $check('noncanonical IDPAG rejected: ' . get_debug_type($value), $rejected);
    }
    $check('intent endpoint reuses canonical status parser', is_string($endpoint)
        && str_contains($endpoint, 'RedsysCoursePaymentStatusService::requireCanonicalIdpag($payload[\'idpag\'] ?? null)')
        && str_contains($endpoint, "'idpag' => \$idpag,"));
    $check('identity validated before legacy DB connection', is_string($endpoint)
        && strpos($endpoint, 'RedsysCoursePaymentStatusService::requireCanonicalIdpag')
            < strpos($endpoint, 'ConnectionFactory::makeLegacy($config)'));
    echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
    exit($failed === 0 && $passed === 24 ? 0 : 1);
}
