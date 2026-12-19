<?php

declare(strict_types=1);

/**
 * UC014/058 original PrisMa mail: presentational balance and verified payer
 * concept only. Pure/no DB, no SMTP, no Redsys, no invoice generation.
 */
if (PHP_SAPI !== 'cli'
    || in_array(strtolower((string) getenv('SIF_ENV')),
        ['production', 'preproduction'], true)) {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\OriginalPaymentMailTemplate;
use Prisma\Sif\Service\CoursePaymentBillingRecipient;

$checks = 0;
$ok = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) throw new RuntimeException('UC058 MAIL UX FAIL: ' . $message);
    ++$checks;
};
$payload = [
    'source_type' => 'CURS',
    'course_title' => 'La Neuroeducació: Aprendre i Ensenyar des del Cervell',
    'ds_order' => '202611150001',
    'mail_payer_document' => '00000000T',
    'mail_contact_email' => 'qa@example.test',
    'payment_amount' => '5.00',
    'payment_status' => 'PARTIALLY_PAID',
    'projected_payment' => '36.00',
    'contract_total' => '80.00',
    'remaining_after' => '44.00',
    'payment_datetime' => '2026-11-15 10:52:00',
    'num_visible' => 'A2026/2935',
];
$mail = OriginalPaymentMailTemplate::course($payload, 'Persona de proves');
$html = $mail['html'];
$text = $mail['text'];
$blue = strpos($html, 'background:#e8ecf5');
$state = strpos($html, 'Estat del pagament de la matrícula');
$boxEnd = strpos($html, '</div>', $blue);
$ok($blue !== false && $state !== false
    && $boxEnd !== false && $state > $blue && $state < $boxEnd,
    'balance is inside the original blue box');
$ok(!str_contains(substr($html, 0, $blue), 'A data d’aquest cobrament')
    && str_contains($html, 'A data d’aquest cobrament estan pagats'),
    'balance narrative moved out of the opening paragraph');
$ok(str_contains($html, '<strong>Concepte:</strong> 00000000T | La Neuroeducació:')
    && str_contains($text, 'Concepte: 00000000T |'),
    'original concept uses verified declared payer document');
$ok(str_contains($html, 'Import d’aquest cobrament:</strong> 5,00 €')
    && str_contains($html, '36,00 €')
    && str_contains($html, '80,00 €')
    && str_contains($html, '44,00 €')
    && str_contains($html, '45 % del curs pagat'),
    'distinct charge, paid, total, remaining and exact progress');
$ok(str_contains($html, 'Preu total')
    && str_contains($html, 'Ja pagat')
    && str_contains($html, 'Pendent de pagar')
    && str_contains($html, 'role="presentation"'),
    'three-column email-compatible payment summary');
$ok(str_contains($text, 'Preu total: 80,00 EUR')
    && str_contains($text, 'Ja pagat: 36,00 EUR')
    && str_contains($text, 'Pendent de pagar: 44,00 EUR'),
    'accessible text alternative carries balance and not HTML');
$ok(str_contains($html, 'atencio.usuari@formacio.prisma.cat')
    && !str_contains($html, 'atencio.usuari@prisma.cat'),
    'corporate legal mailbox corrected');
$ok(str_contains($html, 'A2026/2935')
    && str_contains($html, '15/11/2026 10:52:00')
    && str_contains($html, '202611150001'),
    'historical invoice, bank time and order remain immutable');
// Worker-generated continuation URL is not visible as a long HTML label,
// but remains complete in both the CTA href and the existing plain alternative.
$continuationUrl = 'https://pay-dev.prisma.cat/pagament/#' . str_repeat('Q', 72);
$continuationPayload = $payload;
$continuationPayload['payment_continue_url'] = $continuationUrl;
$continuationMail = OriginalPaymentMailTemplate::course($continuationPayload, 'Persona de proves');
$ok(str_contains($continuationMail['html'], 'href="' . $continuationUrl . '"')
    && str_contains($continuationMail['html'], '>Continuar el pagament amb targeta</a>')
    && !str_contains($continuationMail['html'], '>' . $continuationUrl . '</a>')
    && str_contains($continuationMail['text'], $continuationUrl),
    'postpayment course worker displays a CTA and full URL in text/plain');
$rotated='https://pay-dev.prisma.cat/pagament/#cp2.123.'.str_repeat('a',64);
$rotatedPayload=['payment_continue_url'=>$rotated]+$payload;
$rotatedMail=OriginalPaymentMailTemplate::course($rotatedPayload,'Persona de proves');
$ok(str_contains($rotatedMail['html'],'href="'.$rotated.'"') && str_contains($rotatedMail['text'],$rotated),
    'versioned DEV invitation renders in both MIME alternatives');
foreach ([str_replace('pay-dev','pay-pre',$rotated),str_replace('pay-dev','pay',$rotated),$rotated.'x',
    str_replace('cp2.123.','cp2.0.',$rotated)] as $badUrl) {
    $rejected=false;
    try { OriginalPaymentMailTemplate::course(['payment_continue_url'=>$badUrl]+$payload,'Proves'); }
    catch (InvalidArgumentException $expected) { $rejected=true; }
    $ok($rejected,'reject malformed or non-DEV versioned invitation');
}
$ok(!str_contains($mail['html'], 'Continuar el pagament amb targeta'),
    'no payment CTA is fabricated when continuation was not authorized');

$withoutPayer = $payload;
unset($withoutPayer['mail_payer_document']);
$oldMail = OriginalPaymentMailTemplate::course($withoutPayer, 'Persona de proves');
$ok(str_contains($oldMail['html'], '<strong>Concepte:</strong> Matrícula del curs ')
    && !str_contains($oldMail['html'], '00000000T |'),
    'historic missing payer falls back instead of inventing a NIF');
$invalidPayer = $payload;
$invalidPayer['mail_payer_document'] = '<img src=x>';
$rejected = false;
try {
    OriginalPaymentMailTemplate::course($invalidPayer, 'Persona de proves');
} catch (InvalidArgumentException) {
    $rejected = true;
}
$ok($rejected, 'untrusted payer document cannot reach HTML');
$legacyPartial = $payload;
unset($legacyPartial['projected_payment']);
$legacyPartialMail = OriginalPaymentMailTemplate::course(
    $legacyPartial, 'Persona de proves'
);
$ok(str_contains($legacyPartialMail['html'],
        '<strong>Pendent de pagar:</strong> 44,00 €')
    && !str_contains($legacyPartialMail['html'], '45 % del curs pagat'),
    'historic partial without cumulative remains informative without invented progress');
$paid = $payload;
$paid['payment_status'] = 'PAID';
$paid['payment_amount'] = '44.00';
$paid['projected_payment'] = '80.00';
$paid['remaining_after'] = '0.00';
$complete = OriginalPaymentMailTemplate::course($paid, 'Persona de proves');
$ok(str_contains($complete['html'], '100 % del curs pagat')
    && str_contains($complete['html'], '0,00 €')
    && !str_contains($complete['html'], '45 % del curs pagat'),
    'last installment displays fully settled state without altering actual charge');
$usoc = $payload;
$usoc['source_type'] = 'USOC_ALUMNE';
$usoc['recipient_resolution'] = CoursePaymentBillingRecipient::RESOLUTION;
$usoc['payment_amount'] = '10.00';
$usoc['confirmed_amount'] = '10.00';
$usoc['projected_payment'] = '10.00';
$usoc['contract_total'] = '10.00';
$usoc['remaining_after'] = '0.00';
$usoc['payment_status'] = 'PAID';
$special = OriginalPaymentMailTemplate::course($usoc, 'Persona de proves');
$ok(str_contains($special['html'], 'Aquest rebut no acredita el pagament')
    && !str_contains($special['html'], '100 % del curs pagat'),
    'USOC student-share message never claims whole course is paid');

echo "UC058_COURSE_MAIL_BALANCE_PAYER_PASS: {$checks} (NO DB/SMTP)\n";
