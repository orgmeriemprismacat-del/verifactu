<?php

declare(strict_types=1);

require dirname(__DIR__) . '/Uc023FirstFractionIssueGuard.php';

$allowed = [
    [[], ['allocation_type' => 'INVOICE_PAYMENT', 'invoice_payload' => []]],
    [['is_installment' => false], ['allocation_type' => 'INVOICE_PAYMENT', 'invoice_payload' => []]],
];
$blocked = [
    [['is_installment' => true], ['invoice_payload' => []]],
    [['is_installment' => 'false'], ['invoice_payload' => []]],
    [[], ['is_installment' => true, 'invoice_payload' => []]],
    [[], ['allocation_type' => 'INSTALLMENT_PAYMENT', 'invoice_payload' => []]],
    [[], ['invoice_payload' => ['payment' => ['allocation_type' => 'INSTALLMENT_PAYMENT']]]],
    [[], ['invoice_payload' => ['course_receipt_existing_allocations' => []]]],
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
printf("UC-023 first uncovered fraction generic route: %d PASS / 0 FAIL\n", $passed);
exit($passed === 8 ? 0 : 1);
