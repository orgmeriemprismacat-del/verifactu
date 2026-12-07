<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;

$passes = 0;
$eq = static function (mixed $expected, mixed $actual, string $label) use (&$passes): void {
    if ($expected !== $actual) throw new RuntimeException($label . ': unexpected value ' . var_export($actual, true));
    ++$passes;
};
$reject = static function (callable $action, string $label) use (&$passes): void {
    try {
        $action();
    } catch (SifException $exception) {
        if (!in_array($exception->getCode(), [409, 422], true)) {
            throw new RuntimeException($label . ': unexpected status ' . $exception->getCode());
        }
        ++$passes;
        return;
    }
    throw new RuntimeException($label . ': accepted malformed amount');
};
$snapshot = [
    'inscription' => [
        'ID' => 101, 'IDPAG' => 201, 'ANY' => 2026,
        'MES' => '10', 'CURS' => 'EX', 'NOM' => 'Alumne', 'COGNOMS' => 'Prova',
        'DNI' => '00000000T', 'CORREU' => 'alumne@example.test',
        'TIPUS_DESC' => 4, 'VALID_DESC' => 1, 'A_PAGAR' => '10.00',
    ],
    'course' => ['ID_PREU' => 42, 'NOM_CURS' => 'Curs prova'],
    'payment' => ['idpag' => 201, 'amount' => '10.00'],
    'usoc' => [
        'student_amount' => '10.00', 'entity_amount' => '70.00',
        'base_amount' => '100.00', 'discount_amount' => '20.00',
        'contract_amount' => '80.00',
    ],
];
$builder = new LegacyUsocInvoicePayloadBuilder();
$student = $builder->buildStudentPayload($snapshot);
$eq('10.00', $student['totals']['total'], 'student obligation');
$eq('10.00', $student['lines'][0]['import_base'], 'student invoice cannot repeat commercial base');
$eq('0.00', $student['lines'][0]['discount_amount'], 'commercial discount cannot duplicate on student leg');
$input = [
    'amount' => '70.00', 'student_invoice_uuid' => '00000000-0000-4000-8000-000000000000',
    'billing' => ['name' => 'USOC', 'nif' => 'G12345678'],
];
$entity = $builder->buildEntityPayload($snapshot, $input);
$eq('70.00', $entity['totals']['total'], 'entity obligation');
$eq('0.00', $entity['totals']['discount'], 'no double commercial discount');

foreach (['10.004', '10e0', 10.0, '9.995', '1,00', '0.00'] as $bad) {
    $changed = $snapshot;
    $changed['usoc']['student_amount'] = $bad;
    $reject(static fn () => $builder->buildStudentPayload($changed), 'invalid student amount');
}
foreach (['70.004', '70e0', 70.0, '69.995', '0.00'] as $bad) {
    $changed = $snapshot;
    $changed['usoc']['entity_amount'] = $bad;
    $reject(static fn () => $builder->buildStudentPayload($changed), 'invalid USOC share');
}
foreach (['100.004', '1e2', 100.0, '0.00'] as $bad) {
    $changed = $snapshot;
    $changed['usoc']['base_amount'] = $bad;
    $reject(static fn () => $builder->buildStudentPayload($changed), 'invalid gross course price');
}
foreach (['20.004', '2e1', 20.0, '-20.00'] as $bad) {
    $changed = $snapshot;
    $changed['usoc']['discount_amount'] = $bad;
    $reject(static fn () => $builder->buildStudentPayload($changed), 'invalid commercial discount');
}
foreach (['70.004', '70e0', 70.0, '69.995', '0.00'] as $bad) {
    $changed = $input;
    $changed['amount'] = $bad;
    $reject(static fn () => $builder->buildEntityPayload($snapshot, $changed), 'invalid entity invoice amount');
}

$ordinary = $snapshot;
$ordinary['inscription']['A_PAGAR'] = '80.00';
$ordinary['inscription']['IMPORT_BASE'] = '100.00';
$ordinary['inscription']['DESC_IMPORT'] = '20.00';
$ordinary['payment']['amount'] = '80.00';
$ordinary['usoc'] = ['student_amount' => '80.00'];
$ordinaryPayload = $builder->buildStudentPayload($ordinary);
$eq('100.00', $ordinaryPayload['totals']['import_base'], 'affiliate gross amount');
$eq('20.00', $ordinaryPayload['totals']['discount'], 'affiliate discount amount');
$eq('80.00', $ordinaryPayload['totals']['total'], 'affiliate net amount');
unset($ordinary['inscription']['DESC_IMPORT']);
$derived = $builder->buildStudentPayload($ordinary);
$eq('20.00', $derived['totals']['discount'], 'legacy subtraction must use exact cents');
$ordinary['inscription']['IMPORT_BASE'] = '79.99';
$reject(static fn () => $builder->buildStudentPayload($ordinary), 'negative derived discount');

echo "UC019 invoice builder exact amounts: {$passes} PASS / 0 FAIL\n";
