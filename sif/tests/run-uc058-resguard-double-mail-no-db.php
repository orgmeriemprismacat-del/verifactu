<?php

declare(strict_types=1);

/** UC-058 two independent payment notices, no DB/SMTP/HTTP/Redsys. */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\PaymentResguardReceiptNotice as Resguard;

$checks = 0;
$ok = static function (bool $value, string $label) use (&$checks): void {
    if (!$value) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
};
$rejected = static function (callable $call, string $label) use ($ok): void {
    try { $call(); }
    catch (InvalidArgumentException $error) { $ok(true, $label); return; }
    throw new RuntimeException('FAIL ' . $label);
};
$order = '123456789012';
$payment = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
$notice = 'ffffffff-ffff-4aaa-8bbb-cccccccccccc';
$pack = [
    'idempotency_key' => 'NOTIFY|PACK_RECEIPT_CONFIRMED|ORDER:' . $order,
    'template_code' => 'PACK_RECEIPT_CONFIRMED', 'template_version' => 'v1',
    'recipient_type' => 'ALUMNE', 'recipient_hash' => hash('sha256', 'student@example.test'),
    'uuid_factura' => null, 'uuid_payment' => $payment,
    'correlation_id' => 'REDSYS|' . $order,
    'payload' => ['source_type' => 'PACK', 'ds_order' => $order, 'pack_title' => 'Prova',
        'receipt_amount' => '45.50', 'invoice_allocations' => [
            ['uuid_factura' => '11111111-2222-4333-8444-555555555555',
             'num_visible' => 'A2026/111', 'amount' => '45.50']]],
];
$sourceResult = ['uuid_notification' => $notice, 'idempotency_reused' => false];
$resguard = Resguard::message($pack, $sourceResult);
$ok($resguard['template_code'] === Resguard::CODE
    && $resguard['recipient_type'] === 'RESGUARD'
    && $resguard['recipient_hash'] === hash('sha256', Resguard::EMAIL),
    'independent immutable internal address and role');
$ok(Resguard::EMAIL === 'resguard.gestio@formacio.prisma.cat'
    && \Prisma\Sif\Service\CourseLegacyNoticePolicy::recipient('COURSE_TPV_RESGUARD', [])['email'] === Resguard::EMAIL,
    'same mandatory fixed Resguard address for CURS, PACK and GRUP');
$ok($resguard['uuid_factura'] === null
    && $resguard['uuid_payment'] === $payment
    && $resguard['correlation_id'] === 'REDSYS|' . $order,
    'no third-party PDF, confirmed receipt provenance retained');
$ok($resguard['idempotency_key'] !== $pack['idempotency_key']
    && str_contains($resguard['idempotency_key'], 'PACK_RECEIPT_CONFIRMED')
    && Resguard::message($pack, $sourceResult) === $resguard,
    'same DS_ORDER always produces one deterministic staff key');
$ok($resguard['payload']['source_notification_uuid'] === $notice
    && $resguard['payload']['source_payload_sha256'] === Resguard::payloadFingerprint($pack['payload']),
    'staff payload tied to exact original notice');

$reordered = ['invoice_allocations' => $pack['payload']['invoice_allocations'],
    'pack_title' => 'Prova', 'ds_order' => $order, 'receipt_amount' => '45.50',
    'source_type' => 'PACK'];
$ok(Resguard::payloadFingerprint($reordered)
    === Resguard::payloadFingerprint($pack['payload']),
    'JSON object order does not modify fiscal source fingerprint');
$reordered['receipt_amount'] = '45.51';
$ok(Resguard::payloadFingerprint($reordered)
    !== Resguard::payloadFingerprint($pack['payload']),
    'changing amount invalidates source fingerprint');

$group = $pack;
$group['template_code'] = 'GROUP_RECEIPT_CONFIRMED';
$group['idempotency_key'] = 'NOTIFY|GROUP_RECEIPT_CONFIRMED|ORDER:' . $order;
$group['recipient_type'] = 'RESPONSABLE_GRUP';
$group['payload']['source_type'] = 'GRUP';
$groupStaff = Resguard::message($group, $sourceResult);
$ok($groupStaff['idempotency_key'] !== $resguard['idempotency_key'],
    'group and pack payment notices remain isolated');

$scoped = $pack;
$scoped['template_code'] = 'RECIPIENT_SCOPED_RECEIPT_CONFIRMED';
$scoped['idempotency_key'] = 'NOTIFY|RECIPIENT_SCOPED_RECEIPT_CONFIRMED|ORDER:' . $order;
$scoped['recipient_type'] = 'FISCAL_RECIPIENT';
$scoped['payload']['confirmation_scope'] = 'RECIPIENT_RECEIPT_ONLY';
$scopedStaff = Resguard::message($scoped, $sourceResult);
$ok($scopedStaff['recipient_type'] === 'RESGUARD'
    && $scopedStaff['idempotency_key'] !== $resguard['idempotency_key'],
    'recipient-scoped fiscal receipt also receives one independent management copy');
$scopedSource = (string) file_get_contents(dirname(__DIR__) . '/src/Service/RecipientScopedReceiptNotificationService.php');
$ok(str_contains($scopedSource, 'new PaymentResguardReceiptNotice'),
    'recipient-scoped settlement producer also enqueues the resguard receipt');
$scopedComposer = (string) file_get_contents(dirname(__DIR__) . '/src/Service/PaymentResguardReceiptComposer.php');
$ok(str_contains($scopedComposer, 'RECIPIENT_RECEIPT_ONLY')
    && str_contains($scopedComposer, 'Resguard legacy PACK invoice not linked to its CHARGE'),
    'resguard composer recognizes scoped receipt and verifies legacy invoice ownership');

$singlePack = $pack;
$singlePack['template_code'] = 'PACK_PAYMENT_CONFIRMED';
$singlePack['idempotency_key'] = 'NOTIFY|PACK_PAYMENT_CONFIRMED|ORDER:' . $order;
$ok(Resguard::message($singlePack, $sourceResult)['template_code'] === Resguard::CODE,
    'legacy single-invoice PACK path also stages management copy');

$wrong = $pack;
$wrong['template_code'] = 'COURSE_PAYMENT_CONFIRMED';
$rejected(static fn() => Resguard::message($wrong, $sourceResult),
    'COURSE cannot be claimed by PACK/GRUP staff worker');
$wrong = $pack;
$wrong['recipient_type'] = 'FISCAL_RECIPIENT';
$rejected(static fn() => Resguard::message($wrong, $sourceResult),
    'staff cannot inherit a fiscal recipient receipt');
$wrong = $pack;
$wrong['correlation_id'] = 'REDSYS|' . $order . 'x';
$rejected(static fn() => Resguard::message($wrong, $sourceResult),
    'payment source order mismatch blocked');

$root = dirname(__DIR__);
$source = (string) file_get_contents($root . '/src/Service/PackPaymentNotificationService.php');
$groupSource = (string) file_get_contents($root . '/src/Service/GroupPaymentNotificationService.php');
$mailer = (string) file_get_contents($root . '/src/Service/NotificationMailComposer.php');
$worker = (string) file_get_contents($root . '/src/Service/PrivatePaymentNotificationWorker.php');
$composer = (string) file_get_contents($root . '/src/Service/PaymentResguardReceiptComposer.php');
$manifest = json_decode(
    (string) file_get_contents($root . '/config/pay-domain-deployment.json'),
    true, 512, JSON_THROW_ON_ERROR
);
$packCheckout = (string) file_get_contents($root . '/src/Service/RedsysPackInvoiceService.php');
$ok(str_contains($packCheckout, '&$notificationResult')
    && str_contains($packCheckout, '$notificationResult = $this->packNotifications->enqueue(')
    && !str_contains($packCheckout, '$this->packNotifications->enqueue(' . PHP_EOL . '                $sifDb'),
    'legacy PACK buyer and Resguard outbox are enqueued inside invoice beforeCommit');
$groupCheckout = (string) file_get_contents($root . '/src/Service/RedsysGroupInvoiceService.php');
$ok(str_contains($groupCheckout, 'atomicGroupNotification(')
    && str_contains($groupCheckout, 'registerFollowUpPayment('),
    'shared GRUP has transactional outbox; legacy group branches require separate operational QA');
$ok(substr_count($source, 'new PaymentResguardReceiptNotice') === 2
    && substr_count($groupSource, 'new PaymentResguardReceiptNotice') === 1,
    'all three PACK/GRUP producer paths stage the second recipient');
$ok(str_contains($mailer, '(new PaymentResguardReceiptComposer())->prepare(')
    && substr_count($worker, 'PaymentResguardReceiptNotice::CODE') === 2,
    'existing no-argument receipt worker owns both independent notices');
$ok(str_contains($composer, "'attachments' => []")
    && str_contains($composer, "GroupReceiptMailPolicy")
    && str_contains($composer, 'Resguard has no confirmed bank CHARGE'),
    'internal mail is no-PDF and rechecks the confirmed bank charge');
$ok(in_array('src/Service/PaymentResguardReceiptComposer.php', $manifest['sifFiles'] ?? [], true)
    && in_array('src/Service/PaymentResguardReceiptNotice.php', $manifest['sifFiles'] ?? [], true),
    'FTP manifest includes new sender and composer dependencies');

echo "UC058 independent management receipt: {$checks} PASS; no DB/SMTP\n";
