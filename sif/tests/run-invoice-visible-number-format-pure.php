<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\FiscalInvoiceNumber;

$cases = [
    ['A', 2026, 1, 'A2026/1'],
    ['A', 2026, 2934, 'A2026/2934'],
    ['A', 2026, 1000000, 'A2026/1000000'],
    ['R', 2026, 12, 'R2026/12'],
];

foreach ($cases as [$series, $year, $sequence, $expected]) {
    $actual = FiscalInvoiceNumber::format($series, $year, $sequence);
    if ($actual !== $expected) {
        throw new RuntimeException(sprintf('Format mismatch: %s != %s', $actual, $expected));
    }
    echo "PASS {$expected}\n";
}

echo "PASS invoice visible number: 4 cases, no left-padding\n";
