<?php

declare(strict_types=1);

/**
 * Original CURS/PACK/GRUP payment email copy and renderer contracts.
 * No MySQL, SMTP, PHPMailer, network, filesystem mutation or SOAP.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\{
    OriginalPaymentMailTemplate,
    PaymentResguardCopyPolicy,
    CourseLegacyNoticePolicy
};

$check = static function (bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException('Original payment mail test FAILED: ' . $name);
    echo '[PASS] ' . $name . PHP_EOL;
};
$previous = [];
foreach ([PaymentResguardCopyPolicy::NONPROD_ENABLE, 'SIF_ENV'] as $flag) {
    $previous[$flag] = getenv($flag);
}
try {
    putenv(PaymentResguardCopyPolicy::NONPROD_ENABLE);
    $archive = PaymentResguardCopyPolicy::RECIPIENT;
    $check(
        PaymentResguardCopyPolicy::address('production', true) === $archive
        && PaymentResguardCopyPolicy::address('production', false) === null,
        'production always archives confirmed payment, not unrelated mail'
    );
    foreach (['development', 'test', 'preproduction'] as $environment) {
        $check(
            PaymentResguardCopyPolicy::address($environment, true) === null,
            $environment . ' cannot leak real archive email by default'
        );
    }
    putenv(PaymentResguardCopyPolicy::NONPROD_ENABLE . '=1');
    foreach (['development', 'test', 'preproduction'] as $environment) {
        $check(
            PaymentResguardCopyPolicy::address($environment, true) === $archive,
            $environment . ' explicit internal archive approval'
        );
    }
    $check(
        PaymentResguardCopyPolicy::matchesRecipient('  RESGUARD.GESTIO@FORMACIO.PRISMA.CAT ')
        && !PaymentResguardCopyPolicy::matchesRecipient('other@example.test'),
        'same-mailbox recipient is not duplicated in one SMTP envelope'
    );

    $course = OriginalPaymentMailTemplate::course([
        'source_type' => 'CURS',
        'course_title' => 'Atenció a la diversitat',
        'ds_order' => '123456789',
        'payment_amount' => '25.00',
        'num_visible' => 'A2026/002930',
        'payment_status' => 'PARTIALLY_PAID',
        'remaining_after' => '35.00',
        'contract_total' => '60.00',
    ], 'Marta');
    $check(
        str_contains($course['subject'], 'Confirmació matrícula')
        && str_contains($course['subject'], '123456789')
        && str_contains($course['html'], 'Benvolgut/da Marta')
        && str_contains($course['html'], 'N. de comanda')
        && str_contains($course['html'], 'Després d’aquest cobrament')
        && str_contains($course['html'], 'campus')
        && str_contains($course['html'], 'factura')
        && str_contains($course['html'], 'Departament de Formació')
        && str_contains($course['text'], 'A2026/002930'),
        'CURS original wording, installment balance, invoice and corporate signature'
    );
    $pack = OriginalPaymentMailTemplate::pack([
        'pack_title' => 'Neuroeducació',
        'ds_order' => '123456789',
    ], '', '100.00', ['A2026/003000', 'A2026/003001']);
    $check(
        str_contains($pack['subject'], 'Confirmació matrícula Neuroeducació')
        && str_contains($pack['html'], '<em>pack</em>')
        && str_contains($pack['html'], 'Factures relacionades')
        && str_contains($pack['html'], 'A2026/003001')
        && str_contains($pack['html'], 'Benvolgut/da'),
        'PACK original enrollment confirmation and individual authorized invoice references'
    );
    $group = OriginalPaymentMailTemplate::group([
        'ds_order' => '123456789',
        'receipt_amount' => '75.00',
    ], '');
    $check(
        str_contains($group['subject'], 'Confirmació matrícula grup')
        && str_contains($group['html'], 'N. de comanda')
        && !str_contains($group['html'], 'A2026/')
        && !str_contains($group['html'], 'factura-'),
        'GRUP receipt keeps original confirmation tone without leaking participant PDFs'
    );
    $malicious = OriginalPaymentMailTemplate::course([
        'source_type' => 'CURS',
        'course_title' => '<script>alert(1)</script>',
        'ds_order' => '123456789',
        'payment_amount' => '10.00', 'num_visible' => 'A2026/1',
        'payment_status' => 'PAID',
    ], '<img src=x>');
    $check(
        str_contains($malicious['html'], '&lt;script&gt;')
        && !str_contains($malicious['html'], '<script>')
        && !str_contains($malicious['html'], '<img src=x>'),
        'email HTML escapes dynamic title and recipient'
    );

    // An accepted CURS receipt is now archived in its own SMTP handoff;
    // the historical staff notifier must not create a second archive send.
    putenv('SIF_ENV=production');
    $codes = CourseLegacyNoticePolicy::forAccepted([
        'inscription' => ['INSC CURS' => '0'],
    ], ['payment_status' => 'PAID', 'remaining_after' => '0.00']);
    $check(
        !in_array('COURSE_TPV_RESGUARD', $codes, true)
        && in_array('COURSE_TPV_GESTIO', $codes, true)
        && in_array('COURSE_TPV_SUPORT', $codes, true),
        'original staff notices preserved without duplicate accepted RESGUARD'
    );

    $root = dirname(__DIR__);
    $read = static function (string $path) use ($root): string {
        $text = file_get_contents($root . '/' . $path);
        if (!is_string($text)) throw new RuntimeException('Source not found ' . $path);
        if (str_ends_with($path, '.php')) token_get_all($text, TOKEN_PARSE);
        return $text;
    };
    $courseWorker = $read('scripts/process-course-notification-outbox.php');
    $transport = $read('src/Service/NotificationPhpMailerTransport.php');
    $composer = $read('src/Service/NotificationMailComposer.php');
    $scoped = $read('src/Service/RecipientScopedReceiptMailComposer.php');
    $delivery = $read('src/Service/PrivatePaymentNotificationWorker.php');
    $manifest = json_decode($read('config/pay-domain-deployment.json'),
        true, 512, JSON_THROW_ON_ERROR);
    $check(
        str_contains($courseWorker, 'OriginalPaymentMailTemplate::course')
        && str_contains($courseWorker, 'PaymentResguardCopyPolicy::address(')
        && str_contains($courseWorker, '$mail->addBCC(')
        && str_contains($courseWorker, '$mail->send()')
        && !str_contains($courseWorker, 'COURSE_RESGUARD_MAILER_SECOND_SEND'),
        'CURS uses one PHPMailer handoff for buyer and mandatory archive'
    );
    $check(
        str_contains($composer, 'OriginalPaymentMailTemplate::pack')
        && str_contains($composer, 'OriginalPaymentMailTemplate::group')
        && str_contains($composer, "'archive_payment_copy' => $archivePayment")
        && str_contains($scoped, "'archive_payment_copy' => true")
        && str_contains($transport, '$mail->addBCC(')
        && str_contains($delivery, "($latest['archive_payment_copy'] ?? false)"),
        'PACK/GRUP/recipient receipt archive intent verified before the same SMTP send'
    );
    $check(
        count(array_filter($manifest['sifFiles'] ?? [],
            static fn($p) => $p === 'src/Service/OriginalPaymentMailTemplate.php')) === 1
        && count(array_filter($manifest['sifFiles'] ?? [],
            static fn($p) => $p === 'src/Service/PaymentResguardCopyPolicy.php')) === 1,
        'release manifest includes the original templates and archive policy'
    );
    echo "Original payment and mandatory resguard: 12 PASS / 0 FAIL (NO DB/SMTP)\n";
} finally {
    foreach ($previous as $name => $value) {
        $value === false ? putenv($name) : putenv($name . '=' . $value);
    }
}
