<?php

declare(strict_types=1);

/** PREPARED ONLY: native PHP execution remains deferred for UC087. No DB/DDL. */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard as Guard;
use Prisma\Sif\Exception\SifException;

$passed = 0;
$check = static function (string $label, callable $run) use (&$passed): void {
    $run();
    ++$passed;
    echo '[PASS] ' . $label . PHP_EOL;
};
$reject = static function (int $expectedCode, callable $run): void {
    try {
        $run();
    } catch (SifException $error) {
        if ($error->getCode() === $expectedCode) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException('Expected storage boundary rejection');
};
$column = static fn (int $length): array => [
    ['DATA_TYPE' => 'varchar', 'CHARACTER_MAXIMUM_LENGTH' => (string) $length,
        'IS_NULLABLE' => 'YES', 'EXTRA' => ''],
];
$document = 'ABCDEFGHIJKLMNOPQRSTUVWXY12345';

$check('academic30 fits physical30 without changing the value', static function () use ($column, $document): void {
    Guard::assertRoleValue('PARTICIPANT', $document);
    Guard::assertCapacity($column(30), [$document]);
    if ($document !== 'ABCDEFGHIJKLMNOPQRSTUVWXY12345') {
        throw new RuntimeException('Storage guard transformed the document');
    }
});
$check('physical20 rejects academic30 before storage', static fn () =>
    $reject(409, static fn () => Guard::assertCapacity($column(20), [$document])));
$check('existing physical20 still accepts a short document', static fn () =>
    Guard::assertCapacity($column(20), ['12345678Z']));
$check('actual short-document capacity is checked too', static fn () =>
    $reject(409, static fn () => Guard::assertCapacity($column(8), ['12345678Z'])));
$check('academic31 is not accepted by a wider physical column', static fn () =>
    $reject(422, static fn () => Guard::assertCapacity($column(60), [str_repeat('A', 31)])));
$check('all participants are checked before a group INSERT', static fn () =>
    $reject(409, static fn () => Guard::assertCapacity($column(20), ['12345678Z', $document])));

foreach (['PAYER', 'BILLING_RECIPIENT'] as $role) {
    $check($role . ' retains its20-character physical contract', static function () use ($role, $reject): void {
        Guard::assertRoleValue($role, str_repeat('A', 20));
        $reject(422, static fn () => Guard::assertRoleValue($role, str_repeat('A', 21)));
    });
    $check($role . ' counts Unicode characters rather than UTF8 bytes', static fn () =>
        Guard::assertRoleValue($role, str_repeat('é', 20)));
}
$check('Unicode participant count matches VARCHAR characters', static fn () =>
    Guard::assertCapacity($column(30), [str_repeat('é', 30)]));
$check('existing privacy-restricted null stays allowed', static function (): void {
    Guard::assertRoleValue('PARTICIPANT', null);
    Guard::assertRoleValue('PAYER', null);
});
$check('invalid UTF8 is rejected rather than miscounted', static fn () =>
    $reject(422, static fn () => Guard::assertRoleValue('PARTICIPANT', "\xC3")));
foreach ([[], $column(0), [['DATA_TYPE' => 'text', 'CHARACTER_MAXIMUM_LENGTH' => 30,
        'IS_NULLABLE' => 'YES', 'EXTRA' => '']],
    [['DATA_TYPE' => 'varchar', 'CHARACTER_MAXIMUM_LENGTH' => 30, 'IS_NULLABLE' => 'NO', 'EXTRA' => '']],
    [['DATA_TYPE' => 'varchar', 'CHARACTER_MAXIMUM_LENGTH' => 30, 'IS_NULLABLE' => 'YES', 'EXTRA' => 'STORED GENERATED']],
    array_merge($column(30), $column(30))] as $columns) {
    $check('missing or unsupported metadata fails closed', static fn () =>
        $reject(409, static fn () => Guard::assertCapacity($columns, ['12345678Z'])));
}

echo $passed . ' prepared pure storage checks passed; no DB/DDL' . PHP_EOL;
