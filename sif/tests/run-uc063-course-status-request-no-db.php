<?php

declare(strict_types=1);

/**
 * UC-063: literal DS_ORDER at the signed CURS/USOC status request boundary.
 * Pure PHP contract tests; no database, network, worker, invoice or bank call.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysCoursePaymentStatusService;

$passed = 0;
$failed = 0;
$check = static function (string $label, bool $ok) use (&$passed, &$failed): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? ++$passed : ++$failed;
};

$accepted = [
    'four-digit order' => '1234',
    'twelve-digit order' => '123456789012',
    'mixed-case order' => '0000AbCd',
    'historical alphanumeric order' => 'ABCD',
    'historical forty-byte maximum' => str_repeat('A', 40),
];

foreach ($accepted as $label => $value) {
    try {
        $result = RedsysCoursePaymentStatusService::assertLiteralOrder($value);
        $check('literal accepted: ' . $label, $result === $value);
    } catch (Throwable $error) {
        $check('literal accepted: ' . $label, false);
    }
}

$rejected = [
    'empty' => '',
    'three characters' => '123',
    'forty-one characters' => str_repeat('A', 41),
    'leading space' => ' 1234',
    'trailing space' => '1234 ',
    'leading tab' => "\t1234",
    'trailing newline' => "1234\n",
    'embedded hyphen' => '1234-5',
    'embedded underscore' => '1234_5',
    'embedded dot' => '1234.5',
    'unicode' => '1234é',
    'null' => null,
    'integer' => 1234,
    'float' => 1234.0,
    'array' => ['1234'],
    'boolean' => true,
];

foreach ($rejected as $label => $value) {
    $rejectedAsValidation = false;
    try {
        RedsysCoursePaymentStatusService::assertLiteralOrder($value);
    } catch (SifException $error) {
        $rejectedAsValidation = $error->getCode() === 422;
    } catch (Throwable $error) {
        $rejectedAsValidation = false;
    }
    $check('422 for: ' . $label, $rejectedAsValidation);
}

// The signed internal API must reject coercion, overflow and ambiguous
// numeric identity before the first intent SELECT. The canonical PAY client
// emits integers; historical internal callers may send decimal strings.
foreach ([
    'integer one' => 1,
    'integer idpag' => 701,
    'string idpag' => '701',
    'maximum integer' => PHP_INT_MAX,
    'maximum decimal string' => (string) PHP_INT_MAX,
] as $label => $input) {
    try {
        $result = RedsysCoursePaymentStatusService::requireCanonicalIdpag($input);
        $check('canonical IDPAG accepted: ' . $label, $result === (int) $input);
    } catch (Throwable $error) {
        $check('canonical IDPAG accepted: ' . $label, false);
    }
}
foreach ([
    'zero int' => 0,
    'negative int' => -1,
    'empty string' => '',
    'zero string' => '0',
    'zero prefixed string' => '0701',
    'space prefix' => ' 701',
    'space suffix' => '701 ',
    'decimal string' => '701.0',
    'float integral' => 701.0,
    'float fractional' => 701.9,
    'null idpag' => null,
    'true idpag' => true,
    'false idpag' => false,
    'array idpag' => [701],
    'int overflow string' => (string) PHP_INT_MAX . '0',
    'negative string' => '-701',
] as $label => $input) {
    $rejectedAsValidation = false;
    try {
        RedsysCoursePaymentStatusService::requireCanonicalIdpag($input);
    } catch (SifException $error) {
        $rejectedAsValidation = $error->getCode() === 422;
    } catch (Throwable $error) {
        $rejectedAsValidation = false;
    }
    $check('422 for signed IDPAG: ' . $label, $rejectedAsValidation);
}

$endpoint = file_get_contents(__DIR__ . '/../public/api/redsys/course-status.php');
$service = file_get_contents(__DIR__ . '/../src/Service/RedsysCoursePaymentStatusService.php');

$check('endpoint source available', is_string($endpoint) && $endpoint !== '');
$check('status service source available', is_string($service) && $service !== '');
if (is_string($endpoint) && is_string($service)) {
    $call = "RedsysCoursePaymentStatusService::assertLiteralOrder(\$payload['ds_order'] ?? null)";
    $pos = strpos($endpoint, $call);
    $check('signed DS_ORDER parsed without coercion', $pos !== false);
    $check('no legacy DS_ORDER trim', !str_contains($endpoint, "trim((string) (\$payload['ds_order']"));
    $authPos = strpos($endpoint, '->authenticate(');
    $rolePos = strpos($endpoint, 'PAYMENT_CHANNEL role is required');
    $check('HMAC and role gate precede identity parse',
        $pos !== false && $authPos !== false && $rolePos !== false
        && $authPos < $rolePos && $rolePos < $pos);
    $check('service also enforces literal validation',
        str_contains($service, 'self::assertLiteralOrder($dsOrder);'));
    $idPos = strpos($endpoint, "RedsysCoursePaymentStatusService::requireCanonicalIdpag(\$payload['idpag'] ?? null)");
    $check('signed IDPAG canonical at API before database lookup',
        $idPos !== false && $rolePos < $idPos);
    $check('no lossy status IDPAG HTTP cast',
        !str_contains($endpoint, "trim((string) (\$payload['idpag']")
        && !str_contains($endpoint, '(int) $idpagRaw'));
    $check('status call receives validated integer IDPAG',
        str_contains($endpoint, '$service->status($db, $dsOrder, $idpag)'));
}

$check('original normalization would have aliased another order',
    trim(' 1234') === '1234'
    && !in_array(' 1234', $accepted, true));

echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
