<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Service\InvoiceOperationDate;

$cases = [
    ['2026-12-20', '2026-10-20 12:30:00', false],
    ['2026-12-20', '2026-11-15 09:30:00', false],
    ['2026-12-20', '2026-12-20 09:30:00', true],
    ['2026-12-20', '2027-01-10 12:30:00', true],
];

$passed = 0;
foreach ($cases as [$end, $paid, $completed]) {
    if ($completed) {
        $result = InvoiceOperationDate::fromCompletedCourse($end, $paid);
        if ($result !== $end) {
            throw new RuntimeException('Completed service must keep completion date');
        }
    } else {
        try {
            InvoiceOperationDate::fromCompletedCourse($end, $paid);
            throw new RuntimeException('Premature service date was incorrectly accepted');
        } catch (\Prisma\Sif\Exception\SifException $expected) {
            // Advance must use the verified payment day, not the completion day.
            if (InvoiceOperationDate::fromConfirmedAdvance($paid) !== substr($paid, 0, 10)) {
                throw new RuntimeException('Wrong advance receipt day');
            }
        }
    }
    ++$passed;
}

foreach (['2026-02-30', '2026-13-01', 'not-a-date'] as $bad) {
    try {
        InvoiceOperationDate::fromCompletedCourse($bad, '2027-01-10 12:30:00');
        throw new RuntimeException('Invalid completion date accepted: ' . $bad);
    } catch (\Prisma\Sif\Exception\SifException $expected) {
        ++$passed;
    }
}
echo 'UC014 course operation dates: ' . $passed . ' assertions PASS' . PHP_EOL;
