<?php

declare(strict_types=1);

/**
 * Pure regression contracts for original PACK/GRUP mail, scoped receipt
 * presentation and the role-specific outbox producer. Never opens MySQL,
 * Redis, HTTP, Redsys, SMTP or a real fiscal document.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\ConfirmedPaymentExtraMail;
use Prisma\Sif\Service\OriginalPaymentMailTemplate;
use Prisma\Sif\Service\PrivatePaymentNotificationWorker;

final class Uc058ExtraMailFakePdo extends PDO
{
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new RuntimeException('Unexpected database I/O in a pure test');
    }
}

$assert = static function (bool $valid, string $name): void {
    if (!$valid) throw new RuntimeException('UC058 original PACK/GRUP test failed: ' . $name);
    echo '[PASS] ' . $name . PHP_EOL;
};
$previous = getenv('SIF_POSTPAYMENT_POSITIVE_EXTRA_NOTICES_ENABLED');
$previousEnv = getenv('SIF_ENV');
try {
    putenv('SIF_ENV=development');
    putenv('SIF_POSTPAYMENT_POSITIVE_EXTRA_NOTICES_ENABLED');
    $service = new ConfirmedPaymentExtraMail();
    $db = new Uc058ExtraMailFakePdo();
    $assert($service->enqueueSafely($db, 'PACK', '982986993600', [], [
        'idempotency_reused' => false,
    ], true) === [], 'unapproved staff producer cannot access DB or stage notices');

    putenv('SIF_POSTPAYMENT_POSITIVE_EXTRA_NOTICES_ENABLED=1');
    $assert($service->enqueueSafely($db, 'PACK', '982986993600', [], [
        'idempotency_reused' => true,
    ], true) === [], 'historical settled receipt replay cannot stage new staff mail');

    $codes = ConfirmedPaymentExtraMail::codes();
    $assert(count($codes) === 3 && count(array_unique($codes)) === 3
        && count(array_intersect($codes, PrivatePaymentNotificationWorker::PAYMENT_RECEIPT_CODES)) === 3,
        'only the approved payment receipt cron can dispatch three original roles');

    try {
        $service->prepare($db, ['TEMPLATE_CODE' => 'OTHER', 'TEMPLATE_VERSION' => 'v1']);
        throw new RuntimeException('Unsupported original mail template accepted');
    } catch (RuntimeException $error) {
        $assert(str_contains($error->getMessage(), 'Unsupported original'),
            'unknown template rejected before database access');
    }

    $pack = OriginalPaymentMailTemplate::pack([
        'pack_title' => 'Pack Neuroeducació',
        'ds_order' => '982986993600',
        'payment_datetime' => '2026-11-16 16:05:00',
        'mail_payer_document' => '12345678Z',
        'mail_contact_email' => 'inscripcio@example.test',
        'contract_total' => '150.00', 'paid_after' => '50.00',
        'remaining_after' => '100.00', 'mail_invoice_attached' => true,
        'mail_details' => [
            'courses' => [
                ['title' => 'Llenguatge i aula', 'start_date' => '2027-05-01', 'end_date' => '2027-05-31'],
                ['title' => 'Educar per la pau', 'start_date' => '2027-06-01', 'end_date' => '2027-06-30'],
            ],
        ],
    ], 'Marta', '50.00', ['A2026/002938']);
    $assert(str_contains($pack['subject'], '| 982986993600 | 16/11/2026')
        && str_contains($pack['html'], '12345678Z | Pack Neuroeducació')
        && str_contains($pack['html'], '16/11/2026 16:05:00')
        && str_contains($pack['html'], 'Llenguatge i aula')
        && str_contains($pack['html'], 'Educar per la pau')
        && str_contains($pack['html'], 'estan pagats')
        && str_contains($pack['html'], 'Pendent de pagar')
        && str_contains($pack['html'], 'campus virtual')
        && str_contains($pack['html'], 'T’adjuntem les factures')
        && str_contains($pack['html'], 'instagram.png')
        && str_contains($pack['html'], 'avis-legal'),
        'PACK restores original bank date, price, academic details, campus, invoice and signature');

    $noPdf = OriginalPaymentMailTemplate::pack([
        'pack_title' => 'Pack Neuroeducació', 'ds_order' => '982986993601',
    ], 'Marta', '50.00', ['A2026/002938']);
    $assert(!str_contains($noPdf['html'], 'T’adjuntem les factures')
        && !str_contains($noPdf['html'], 'A data d’aquest cobrament estan pagats'),
        'unverified PDF and balance are not asserted');

    $group = OriginalPaymentMailTemplate::group([
        'ds_order' => '982986993602', 'receipt_amount' => '35.00',
        'payment_datetime' => '2026-11-16 14:11:00',
        'mail_payer_document' => 'X1234567L',
        'mail_contact_email' => 'responsable@example.test',
        'mail_details' => ['course_title' => 'Convivència', 'start_date' => '2027-05-01', 'end_date' => '2027-05-31'],
    ], 'Joana');
    $assert(str_contains($group['subject'], '| 982986993602 | 16/11/2026')
        && str_contains($group['html'], 'X1234567L | Convivència')
        && str_contains($group['html'], 'responsable@example.test')
        && str_contains($group['html'], '16/11/2026 14:11:00')
        && str_contains($group['html'], 'Benvolgut/da Joana'),
        'GRUP restores original responsible notice subject, date and concept');

    try {
        OriginalPaymentMailTemplate::pack([
            'pack_title' => 'Pack Neuroeducació', 'ds_order' => '982986993603',
            'mail_payer_document' => "1234\nBAD",
        ], 'Marta', '50.00', []);
        throw new RuntimeException('Invalid payer document was displayed');
    } catch (InvalidArgumentException) {
        $assert(true, 'untrusted payer document cannot inject a mail header or markup');
    }

    $composer = (string) file_get_contents(
        dirname(__DIR__) . '/src/Service/RecipientScopedReceiptMailComposer.php'
    );
    $cron = (string) file_get_contents(
        dirname(__DIR__) . '/scripts/comvive-postpayment-receipt-mail.php'
    );
    $worker = (string) file_get_contents(
        dirname(__DIR__) . '/src/Service/PrivatePaymentNotificationWorker.php'
    );
    $manifest = json_decode((string) file_get_contents(
        dirname(__DIR__) . '/config/pay-domain-deployment.json'
    ), true, 512, JSON_THROW_ON_ERROR);
    $assert(str_contains($composer, 'OriginalPaymentMailTemplate::pack')
        && str_contains($composer, 'OriginalPaymentMailTemplate::group')
        && str_contains($composer, 'RecipientScopedReceiptEvidence')
        && str_contains($composer, 'readVerified')
        && str_contains($composer, "'ORIGINAL_PAYMENT'")
        && !str_contains($composer, "'Confirmació del rebut'"),
        'scoped recipient preserves fiscal PDF guard and uses real original mail');
    $assert(str_contains($worker, "->modify('+1 minute')")
        && str_contains($cron, 'BATCH_DEFERRED')
        && str_contains($cron, "'pending' =>")
        && str_contains($cron, "'inflight' =>")
        && substr_count(json_encode($manifest['sifFiles']), 'src/Service/ConfirmedPaymentExtraMail.php') === 1,
        'new one-minute PDF recheck and safe deferred/review telemetry are deployed');
} finally {
    if ($previous === false) putenv('SIF_POSTPAYMENT_POSITIVE_EXTRA_NOTICES_ENABLED');
    else putenv('SIF_POSTPAYMENT_POSITIVE_EXTRA_NOTICES_ENABLED=' . $previous);
    if ($previousEnv === false) putenv('SIF_ENV');
    else putenv('SIF_ENV=' . $previousEnv);
}
echo "UC058 original PACK/GRUP: offline structural and pure checks completed\n";
