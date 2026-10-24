<?php

declare(strict_types=1);

// Load the complete canonical classes, not extracted method bodies or fixtures.
require_once dirname(__DIR__) . '/Intranet.php';

set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});
$passed = 0;
$failed = 0;
$methods = [
    'generarFacturaElectronica_Alumnes' => [
        ['empresa', 'concepte', '', '100.00', '[]', '[]', '[]', ''],
        [null, [], false, -1, null, null, null, null],
    ],
    'guardarDadesFactura_Factures' => [
        [123, 456, 'rao', 'cif', '08001', 'Barcelona', 'adreca', 'concepte', '', ''],
        [null, [], false, null, null, null, null, null, null, null],
    ],
    'anularFactura' => [[123, '100.00', '2026-10-16', ''], [null, [], false, null]],
    'generaFactura' => [[123, false], [123, true], [null, false], [[], true]],
];
// These settings belong only to this CLI subprocess. Neither state may reopen
// retired code; the query guard is not a replacement for permanent retirement.
foreach (['0', '1'] as $flag) {
    putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=' . $flag);
    putenv('SIF_UC007_QUERY_ENABLED=' . $flag);
    foreach (['Intranet', 'IntranetProva'] as $class) {
      foreach (['uninitialised', 'constructed'] as $mode) {
        // Authentication/construction is outside this direct-call regression.
        // Uninitialised state exposes any access before the retirement check.
        $instance = $mode === 'constructed'
            ? new $class(serialize(new stdClass()))
            : (new ReflectionClass($class))->newInstanceWithoutConstructor();
        foreach ($methods as $method => $cases) {
            foreach ($cases as $index => $arguments) {
                $expected = $method === 'generaFactura'
                    ? 'LEGACY_INVOICE_RENDERER_RETIRED' : 'LEGACY_INVOICE_MUTATION_RETIRED';
                ob_start();
                try {
                    $instance->$method(...$arguments);
                    $error = null;
                } catch (Throwable $caught) {
                    $error = $caught;
                }
                $output = ob_get_clean();
                $label = "$class::$method case=$index flags=$flag state=$mode";
                if ($error instanceof RuntimeException && $error->getCode() === 410
                    && $error->getMessage() === $expected && $output === '') {
                    $passed++;
                    echo "PASS $label: retired before dependencies/output\n";
                } else {
                    $failed++;
                    fwrite(STDERR, "FAIL $label: " . ($error ? get_class($error) : 'returned') . "\n");
                }
            }
        }
      }
    }
}
restore_error_handler();
echo "UC-001 retired class methods: $passed PASS / $failed FAIL (complete classes; no DB or SIF)\n";
exit($failed === 0 ? 0 : 1);
