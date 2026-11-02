<?php
declare(strict_types=1);

/**
 * C-01 regression: malformed legacy error codes must remain catchable Exceptions.
 * No database or network: the constructor is intentionally bypassed.
 *
 * Run: php web/tests/pagament_grup_automatic_error_codes_test.php
 */
require_once dirname(__DIR__) . '/app/PagamentGrupAutomatic.php';

$subject = (new ReflectionClass(PagamentGrupAutomatic::class))->newInstanceWithoutConstructor();
$cases = [
    ['method' => 'obtenirMesEdicio', 'property' => 'mes', 'code' => 2412],
    ['method' => 'obtenirCorreu', 'property' => 'email', 'code' => 2413],
    ['method' => 'obtenirDni', 'property' => 'dni', 'code' => 2414],
];

foreach ($cases as $case) {
    $method = new ReflectionMethod($subject, $case['method']);
    $property = new ReflectionProperty($subject, $case['property']);

    // Negative branch: an absent field must throw Exception, never PHP Error.
    $property->setValue($subject, null);
    $caught = null;
    try {
        $method->invoke($subject);
    } catch (Throwable $error) {
        $caught = $error;
    }

    if (get_debug_type($caught) !== Exception::class
        || $caught->getCode() !== $case['code']
        || $caught->getMessage() !== ''
    ) {
        throw new RuntimeException(sprintf(
            '%s: expected Exception(code=%d); got %s (code=%s)',
            $case['method'],
            $case['code'],
            get_debug_type($caught),
            $caught instanceof Throwable ? (string) $caught->getCode() : 'n/a'
        ));
    }

    // Positive branch: the getter must still return the original value.
    $expected = new stdClass();
    $property->setValue($subject, $expected);
    if ($method->invoke($subject) !== $expected) {
        throw new RuntimeException($case['method'] . ': getter changed the present-value path');
    }
}

echo "PASS C-01: 3 missing-field exceptions and 3 present-field getters\n";
