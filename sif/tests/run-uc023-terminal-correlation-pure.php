<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Service/Uc023TerminalCorrelationPolicy.php';

use Prisma\Sif\Service\Uc023TerminalCorrelationPolicy;

$policy = new Uc023TerminalCorrelationPolicy();
$cases = [
    ['single immutable reference', ['MANUAL|EVENT:one'], 'MANUAL|EVENT:one'],
    ['canonical UUID reference', ['11111111-1111-4111-8111-111111111111'], '11111111-1111-4111-8111-111111111111'],
    ['max 120 byte reference', [str_repeat('a', 120)], str_repeat('a', 120)],
    ['single numeric-looking string is not coerced', ['0'], '0'],
    ['unicode stable reference', ['correlació'], 'correlació'],
    ['no confirmed terminal', [], null],
    ['two different terminal correlations', ['receipt-A', 'receipt-B'], null],
    ['repeated same reference requires review', ['receipt-A', 'receipt-A'], null],
    ['case-distinct references require review', ['receipt-A', 'receipt-a'], null],
    ['missing terminal value', [null], null],
    ['boolean terminal value', [false], null],
    ['integer terminal value', [1], null],
    ['blank terminal reference', [''], null],
    ['whitespace-only terminal reference', [' '], null],
    ['leading whitespace is not silently normalized', [' reference'], null],
    ['trailing whitespace is not silently normalized', ['reference '], null],
    ['oversize terminal reference', [str_repeat('a', 121)], null],
    ['embedded newline is invalid', ["abc\ndef"], null],
    ['embedded NUL is invalid', ["a\0b"], null],
    ['embedded DEL is invalid', ["a\x7fb"], null],
];

$passed = 0;
$failed = 0;
foreach ($cases as [$label, $rows, $expected]) {
    try {
        $actual = $policy->one($rows);
        if ($actual !== $expected) {
            throw new RuntimeException('expected ' . var_export($expected, true)
                . ', received ' . var_export($actual, true));
        }
        ++$passed;
        echo "PASS {$label}\n";
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, "FAIL {$label}: {$error->getMessage()}\n");
    }
}

// Source-contract observation: MySQL collations may be case-insensitive.
// The query must DISTINCT on a binary identity rather than a VARCHAR collation.
$source = file_get_contents(__DIR__ . '/../scripts/verify-manual-installment-evidence.php');
$queryChecks = [
    'binary exact distinct selection' => is_string($source)
        && str_contains($source, 'SELECT DISTINCT CAST(CORRELATION_ID AS BINARY) AS CORRELATION_ID'),
    'two-correlation safety ceiling' => is_string($source)
        && preg_match('/SELECT DISTINCT CAST\(CORRELATION_ID AS BINARY\).*?LIMIT 2/s', $source) === 1,
    'real policy used by CLI' => is_string($source)
        && str_contains($source, '(new Uc023TerminalCorrelationPolicy())->one($correlations)'),
    'ambiguous history forces REVIEW_REQUIRED' => is_string($source)
        && str_contains($source, "'single_terminal_correlation' => " . '$singleTerminalCorrelation'),
];
foreach ($queryChecks as $label => $ok) {
    if ($ok) {
        ++$passed;
        echo "PASS {$label}\n";
    } else {
        ++$failed;
        fwrite(STDERR, "FAIL {$label}\n");
    }
}
echo "UC023 terminal correlation safety: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 && $passed === count($cases) + count($queryChecks) ? 0 : 1);
