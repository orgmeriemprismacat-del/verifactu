<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Domain/DecimalAmount.php';
require_once __DIR__ . '/../src/Service/PaymentResguardCopyPolicy.php';
require_once __DIR__ . '/../src/Service/GiftPaymentResguard.php';

use Prisma\Sif\Service\GiftPaymentResguard as Receipt;
use Prisma\Sif\Service\PaymentResguardCopyPolicy as Policy;

function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
function rejects(callable $fn): void {
    try { $fn(); } catch (RuntimeException $e) { return; }
    throw new RuntimeException('Invalid input accepted');
}

$invoice = '00000000-0000-4000-8000-000000000001';
$payment = '00000000-0000-4000-8000-000000000002';
$command = Receipt::command('1234REGAL001', 42, $invoice, $payment);
check($command === Receipt::command('1234REGAL001', 42, $invoice, $payment), 'Stable command');
check($command['recipient_hash'] === hash('sha256', Policy::RECIPIENT), 'Fixed mailbox hash');
check(array_keys($command['payload']) === ['source_type', 'gift_id', 'ds_order'], 'Strict payload allowlist');
check($command['idempotency_key'] !== 'NOTIFY|GIFT_PAYMENT_CONFIRMED|ORDER:1234REGAL001', 'Independent role');
check($command['recipient_type'] === 'RESGUARD', 'Internal role');
$m = Receipt::render('1234REGAL001', 42, '99.00');
check($m['to'] === Policy::RECIPIENT, 'Fixed destination');
check($m['attachments'] === [] && $m['archive_payment_copy'] === false, 'No PDF or BCC');
foreach (['html', 'text'] as $field) {
    check(str_contains($m[$field], '99.00 EUR') && str_contains($m[$field], '1234REGAL001'), 'Payment identity');
    check(!str_contains($m[$field], 'https://') && !str_contains($m[$field], 'targeta-regal.pdf'), 'No redeemable link or PDF');
}
rejects(fn() => Receipt::render('https://x', 42, '99.00'));
rejects(fn() => Receipt::render('1234REGAL001', 42, '99.00 token'));
rejects(fn() => Receipt::render('1234REGAL001', 42, '0.00'));
rejects(fn() => Receipt::command('1234REGAL001', 42, 'invalid', $payment));
rejects(fn() => Receipt::command('1234REGAL001', 0, $invoice, $payment));
putenv('SIF_ENV=development');
putenv(Policy::NONPROD_ENABLE . '=0');
check(Receipt::smtpAllowed(), 'DEV QA only');
putenv('SIF_ENV=preproduction');
check(!Receipt::smtpAllowed(), 'PRE requires opt-in');
putenv(Policy::NONPROD_ENABLE . '=1');
check(Receipt::smtpAllowed(), 'PRE explicit opt-in');
putenv('SIF_ENV=production');
check(!Receipt::smtpAllowed(), 'No PROD activation');
check(!Receipt::settlementReady(['status'=>'PROCESSING'], $invoice, $payment), 'Await processing');
$settled = ['status'=>'CONFIRMED', 'queue_status'=>'PROCESSED', 'uuid_factura'=>$invoice, 'uuid_payment'=>$payment];
check(Receipt::settlementReady($settled, $invoice, $payment), 'Processed settlement');
foreach (['queue_status'=>'RETRY', 'uuid_factura'=>$payment, 'uuid_payment'=>$invoice, 'status'=>'REVIEW'] as $field=>$bad) {
    rejects(fn() => Receipt::settlementReady(array_replace($settled, [$field=>$bad]), $invoice, $payment));
}
rejects(fn() => Receipt::settlementReady(['status'=>'PENDING'], $invoice, $payment));
check(Receipt::confirmedAmount('99.00', ['99', '99.0', '99.00', 99]) === '99.00', 'Exact evidence amounts');
rejects(fn() => Receipt::confirmedAmount('99.00', ['98.99']));
rejects(fn() => Receipt::confirmedAmount('99.00', [99.0]));
rejects(fn() => Receipt::confirmedAmount('0.00', ['0.00']));
echo "OK gift payment resguard pure checks\n";
