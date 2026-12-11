<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceOperationDate;

$check = static function (string $name, bool $ok) use (&$passed): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $name); }
    ++$passed;
};
$reject = static function (string $name, callable $callback) use ($check): void {
    try {
        $callback();
    } catch (SifException $expected) {
        $check($name, in_array($expected->getCode(), [409, 422], true));
        return;
    }
    throw new RuntimeException('Expected a fiscal validation: ' . $name);
};

$passed = 0;
$cases = [
    ['before start', '2026-11-01', '2026-12-20', '2026-10-20 12:30:00', 'ADVANCE', '2026-10-20'],
    ['during teaching', '2026-11-01', '2026-12-20', '2026-11-15 09:30:00', 'ADVANCE', '2026-11-15'],
    ['on completion day', '2026-11-01', '2026-12-20', '2026-12-20 09:30:00', 'POST_SERVICE', '2026-12-20'],
    ['after completion, next fiscal year', '2026-11-01', '2026-12-20', '2027-01-10 12:30:00', 'POST_SERVICE', '2026-12-20'],
    ['MySQL datetime edition dates', '2026-11-01 00:00:00', '2026-12-20 00:00:00', '2027-01-10 12:30:00', 'POST_SERVICE', '2026-12-20'],
];

foreach ($cases as [$name, $start, $end, $paid, $classification, $expectedDate]) {
    $actual = InvoiceOperationDate::classifyCourseReceipt($start, $end, $paid);
    $check($name . ' classification', $actual === $classification);
    $date = $actual === 'ADVANCE'
        ? InvoiceOperationDate::fromConfirmedAdvance($paid)
        : InvoiceOperationDate::fromCompletedCourse($end, $paid);
    $check($name . ' operation date', $date === $expectedDate);
}

$reject('missing DATAI', static fn () =>
    InvoiceOperationDate::classifyCourseReceipt(null, '2026-12-20', '2026-11-15 09:30:00')
);
$reject('missing DATAF', static fn () =>
    InvoiceOperationDate::classifyCourseReceipt('2026-11-01', null, '2026-11-15 09:30:00')
);
$reject('completion before start', static fn () =>
    InvoiceOperationDate::classifyCourseReceipt('2026-12-21', '2026-12-20', '2026-11-15 09:30:00')
);
$reject('invalid completion date', static fn () =>
    InvoiceOperationDate::classifyCourseReceipt('2026-11-01', '2026-02-30', '2026-11-15 09:30:00')
);
$reject('untrusted completion suffix', static fn () =>
    InvoiceOperationDate::fromCompletedCourse('2026-12-20 fabricated', '2027-01-10 12:30:00')
);
$reject('invalid provider timestamp', static fn () =>
    InvoiceOperationDate::classifyCourseReceipt('2026-11-01', '2026-12-20', '2026-11-15 30:30:00')
);
$reject('cannot date completed service in advance', static fn () =>
    InvoiceOperationDate::fromCompletedCourse('2026-12-20', '2026-11-15 09:30:00')
);

echo 'UC014 course operation date pure checks: ' . $passed . ' PASS' . PHP_EOL;
