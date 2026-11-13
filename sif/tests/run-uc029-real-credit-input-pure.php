<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc029AtomicCourseCreditInvoiceCommand;
use Prisma\Sif\Exception\SifException;

$credit = '123e4567-e89b-42d3-a456-426614174000';
$command = 'bc2c3dc4-7468-4c77-9b8b-1bb240c00acd';
$base = [
    'uuid_credit' => $credit,
    'amount' => '20.00',
    'movement_date' => '2026-11-09',
    'target_enrollment_id' => 200001,
    'idpag' => 610018,
    'command_id' => $command,
    'review_confirmed' => false,
];
$pass = 0;
$check = static function (bool $valid, string $label) use (&$pass): void {
    if (!$valid) throw new RuntimeException('FAIL ' . $label);
    ++$pass;
};
$bad = static function (array $input, array $ids, string $label) use ($check): void {
    try {
        Uc029AtomicCourseCreditInvoiceCommand::normalizeRequest($input, $ids);
    } catch (SifException) {
        $check(true, $label);
        return;
    }
    throw new RuntimeException('FAIL expected validation ' . $label);
};
$normal = Uc029AtomicCourseCreditInvoiceCommand::normalizeRequest($base, [200001]);
$check($normal['amount'] === '20.00', 'exact amount');
$check($normal['target_enrollment_id'] === 200001, 'expected enrollment');
$check($normal['idpag'] === 610018, 'frozen IDPAG');
$check($normal['credit_uuid'] === $credit, 'credit identity');
$check($normal['command_id'] === $command, 'stable command');
$check($normal['idempotency_key'] === "UC029|COURSE|INSC:200001|COMMAND:$command", 'order idempotency');
$check($normal['review_confirmed'] === false, 'no automatic reviewed status');
$check(
    Uc029AtomicCourseCreditInvoiceCommand::normalizeRequest(array_replace($base, ['amount'=>'3.5']), [200001])['amount'] === '3.50',
    'integer cents decimal normalization'
);
$check(
    Uc029AtomicCourseCreditInvoiceCommand::normalizeRequest(array_replace($base, ['amount'=>'0.01']), [200001])['amount'] === '0.01',
    'one cent'
);

$bad(array_replace($base, ['amount'=>'0']), [200001], 'zero');
$bad(array_replace($base, ['amount'=>-1]), [200001], 'negative');
$bad(array_replace($base, ['amount'=>'1e3']), [200001], 'scientific');
$bad(array_replace($base, ['amount'=>'20.001']), [200001], 'too many decimals');
$bad(array_replace($base, ['amount'=>20.0]), [200001], 'float browser amount');
$bad(array_replace($base, ['amount'=>'10000000000.00']), [200001], 'DB decimal overflow');
$bad(array_replace($base, ['target_enrollment_id'=>200002]), [200001], 'other enrollment');
$bad(array_replace($base, ['idpag'=>0]), [200001], 'zero IDPAG');
$bad(array_replace($base, ['idpag'=>'0610018']), [200001], 'noncanonical IDPAG');
$bad(array_replace($base, ['idpag'=>'610018x']), [200001], 'malformed IDPAG');
$bad($base, [200001,200002], 'multiple enrolments');
$bad(array_replace($base, ['review_confirmed'=>'1']), [200001], 'review text cannot authorize');
$bad(array_replace($base, ['uuid_credit'=>'invalid']), [200001], 'invalid wallet UUID');
$bad(array_replace($base, ['command_id'=>'invalid']), [200001], 'invalid command UUID');
$bad(array_replace($base, ['movement_date'=>'2026-13-09']), [200001], 'invalid calendar date');
$bad(array_replace($base, ['movement_date'=>'2026-02-30']), [200001], 'impossible calendar date');
$bad(array_replace($base, ['target_enrollment_id'=>'0200001']), [200001], 'noncanonical id');

echo 'UC029 real-credit input: ' . $pass . '/' . $pass . " PASS\n";
