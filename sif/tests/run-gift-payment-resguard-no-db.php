<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
use Prisma\Sif\Service\GiftPaymentResguardService as Resguard;
use Prisma\Sif\Service\PrivatePaymentNotificationWorker as Worker;

function expectResguard(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
$payment = '22222222-2222-4222-8222-222222222222';
$buyer = '33333333-3333-4333-8333-333333333333';
$m = Resguard::message('770000000001', 77, $payment, $buyer);
expectResguard($m === Resguard::message('770000000001', 77, $payment, $buyer), 'stable archive identity');
expectResguard($m['recipient_hash'] === hash('sha256', 'resguard.gestio@formacio.prisma.cat'), 'authorized mailbox hash');
expectResguard($m['uuid_factura'] === null && $m['uuid_payment'] === $payment, 'payment only');
expectResguard(array_keys($m['payload']) === ['source_type','ds_order','gift_id','buyer_notification_uuid'], 'minimal payload');
expectResguard(in_array(Resguard::CODE, Worker::GIFT_RECEIPT_CODES, true), 'REGAL worker scope');
expectResguard(!in_array(Resguard::CODE, Worker::PAYMENT_RECEIPT_CODES, true), 'not PACK/GRUP scope');
$mail = Resguard::render('770000000001', 77, 'Curs <prova>', '80.00', '2026-11-28 11:00:00');
expectResguard($mail['to'] === 'resguard.gestio@formacio.prisma.cat', 'fixed recipient');
expectResguard($mail['attachments'] === [] && $mail['archive_payment_copy'] === false, 'no attachment or BCC');
expectResguard(str_contains($mail['html'], 'Curs &lt;prova&gt;'), 'HTML escape');
expectResguard(str_contains($mail['text'], '80.00 EUR') && str_contains($mail['text'], '770000000001'), 'operational data');
try {
    Resguard::message('BAD', 77, $payment, $buyer);
    throw new LogicException('invalid order unexpectedly accepted');
} catch (RuntimeException) {}
