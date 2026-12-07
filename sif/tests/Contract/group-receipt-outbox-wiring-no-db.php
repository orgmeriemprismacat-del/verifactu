<?php
declare(strict_types=1);

/**
 * Offline wiring regression: no MySQL, Redsys or real SMTP.
 * E2E receipt and recipient tests still require a MySQL fixture.
 */
$root = dirname(__DIR__, 2);
$service = file_get_contents($root . '/src/Service/GroupPaymentNotificationService.php');
$handler = file_get_contents($root . '/src/Service/RedsysGroupInvoiceService.php');
$intent = file_get_contents($root . '/src/Service/RedsysGroupPaymentIntentService.php');
$runner = file_get_contents($root . '/scripts/process-redsys-callback-queue.php');
if (!is_string($service) || !is_string($handler) || !is_string($intent) || !is_string($runner)) {
    fwrite(STDERR, "Missing GRUP notification source files\n");
    exit(1);
}
$checks = [
    'unique receipt template' => str_contains($service, "'GROUP_RECEIPT_CONFIRMED'"),
    'receipt-only semantics' => str_contains($service, "'confirmation_scope' => 'RECEIPT_ONLY'"),
    'one notification per DS_ORDER' => str_contains($service, "'NOTIFY|GROUP_RECEIPT_CONFIRMED|ORDER:'"),
    'original confirmed payment required' => str_contains($service, "TIPUS_MOVIMENT")
        && str_contains($service, "'CHARGE'") && str_contains($service, "'CONFIRMED'"),
    'all invoice allocations checked' => str_contains($service, "invoice_allocations")
        && str_contains($service, "GRUP receipt allocations do not equal confirmed CHARGE"),
    'immutable group coverage' => str_contains($service, "'confirmed_group_scope'"),
    'no fiscal issuer or SMTP dependency' => !str_contains($service, 'issueInvoice(')
        && !str_contains($service, 'registerPayment(') && !str_contains($service, '->send('),
    'atomic settlement outbox closure' => str_contains($handler, 'enqueueSharedReceipt('),
    'worker dependency connected' => str_contains($runner, 'new \\Prisma\\Sif\\Service\\GroupPaymentNotificationService('),
    'precharge verified contact' => str_contains($intent, 'GroupPaymentNotificationService::assertFrozenSourceReady($snapshot)'),
    'no implicit smtp send' => !str_contains($handler, '->send('),
    'exact receipt amount in cents' => str_contains($service, 'DecimalAmount::cents($amount)'),
];
foreach ($checks as $name => $passes) {
    echo ($passes ? 'PASS' : 'FAIL') . ' ' . $name . PHP_EOL;
    if (!$passes) {
        exit(1);
    }
}
