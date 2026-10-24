<?php

declare(strict_types=1);

require dirname(__DIR__) . '/Uc023FirstFractionIssueGuard.php';

$allowed = [
    [[], ['allocation_type' => 'INVOICE_PAYMENT', 'invoice_payload' => []]],
    [['is_installment' => false], ['allocation_type' => 'INVOICE_PAYMENT', 'invoice_payload' => []]],
    [['amount' => '40.00'], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => ['totals' => ['total' => '40.00']]]],
    [['amount' => '40,0', 'is_installment' => false], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => ['totals' => ['total' => 40]]]],
    [['amount' => '0.10'], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => ['totals' => ['total' => '0.1']]]],
];
$blocked = [
    [['is_installment' => true], ['invoice_payload' => []]],
    [['is_installment' => 'false'], ['invoice_payload' => []]],
    [[], ['is_installment' => true, 'invoice_payload' => []]],
    [[], ['allocation_type' => 'INSTALLMENT_PAYMENT', 'invoice_payload' => []]],
    [[], ['invoice_payload' => ['payment' => ['allocation_type' => 'INSTALLMENT_PAYMENT']]]],
    [[], ['invoice_payload' => ['course_receipt_existing_allocations' => []]]],
    [['amount' => '40.00', 'is_installment' => false], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => ['totals' => ['total' => '100.00']]]],
    [['amount' => '110.00'], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => ['totals' => ['total' => '100.00']]]],
    [['amount' => '40.001'], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => ['totals' => ['total' => '40.00']]]],
    [['amount' => 40.0], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => ['totals' => ['total' => '40.00']]]],
    [[], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => ['totals' => ['total' => '40.00']]]],
    [['amount' => '40.00'], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => ['totals' => ['total' => 'abc']]]],
    [['amount' => '40.00'], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => []]],
    [['amount' => '-40.00'], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => ['totals' => ['total' => '40.00']]]],
    [['amount' => '0.00'], ['no_sif_invoice_confirmed' => true, 'invoice_payload' => ['totals' => ['total' => '0.00']]]],
];
$passed = 0;
foreach ($allowed as [$input, $draft]) {
    Uc023FirstFractionIssueGuard::assertGenericIssueAllowed($input, $draft);
    ++$passed;
}
foreach ($blocked as [$input, $draft]) {
    try {
        Uc023FirstFractionIssueGuard::assertGenericIssueAllowed($input, $draft);
        throw new \RuntimeException('Unsafe ISSUE_AND_PAY was accepted');
    } catch (\LogicException $error) {
        if ($error->getCode() !== 409) {
            throw $error;
        }
        ++$passed;
    }
}
$expected = count($allowed) + count($blocked);
printf("UC-023 first uncovered fraction generic route: %d PASS / 0 FAIL\n", $passed);
exit($passed === $expected ? 0 : 1);
