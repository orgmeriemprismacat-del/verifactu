<?php

declare(strict_types=1);

/** UC058 original denied-mail HTML, signature, subjects and QA banner; no IO. */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\OriginalPaymentMailTemplate as Mail;
use Prisma\Sif\Service\NotificationPhpMailerTransport as Smtp;
use Prisma\Sif\Service\RedsysDeniedPaymentNoticePolicy as Policy;

$passed = 0;
$check = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
    echo 'PASS ' . $label . PHP_EOL;
};

$course = [
    'payment' => ['idpag' => 123, 'amount' => '100.00'],
    'inscription' => ['ID' => 10, 'CURS' => 'C101', 'MES' => '11',
        'NOM' => 'Anna', 'COGNOMS' => 'Prova', 'CORREU' => 'alumne@example.test'],
    'course' => ['NOM_CURS' => 'Aprenentatge cooperatiu'],
];
$order = '123456789012';
$person = Mail::denied(
    'CURS', $course, $order, '100.00', '0190',
    'COMPRADOR', '16/11/2026 00:23:01'
);
$check($person['subject'] === 'Pagament denegat - C101 - ' . $order
    && !str_contains($person['subject'], 'COMPRADOR')
    && !str_contains($person['subject'], '·'),
    'buyer subject follows the original format without recipient role');
$check(str_starts_with($person['html'], '<!doctype html><html lang="ca"><body>')
    && str_contains($person['html'], 'Benvolgut/da Anna Prova')
    && str_contains($person['html'], 'pagament amb la')
    && str_contains($person['html'], '<strong>denegat</strong>')
    && str_contains($person['html'], 'background:#e8ecf5')
    && str_contains($person['html'], 'N. de comanda')
    && str_contains($person['html'], 'Data i hora')
    && str_contains($person['html'], '16/11/2026 00:23:01')
    && str_contains($person['html'], 'Denegat 0190'),
    'same greeting and transaction panel as original WEB');
$check(str_contains($person['html'], 'TARGETA:')
    && str_contains($person['html'], 'TRANSFERÈNCIA o INGRÉS BANCARI:')
    && str_contains($person['html'], 'pagament segur')
    && str_contains($person['html'], 'justificant')
    && str_contains($person['text'], 'Salutacions ben cordials,'),
    'original payment alternatives, secure card and farewell restored');
$check(str_contains($person['html'], 'Departament de Formació')
    && str_contains($person['html'], 'Associació per al Desenvolupament Infantil i Familiar PrisMa')
    && str_contains($person['html'], '972 21 75 65')
    && str_contains($person['html'], '/img/social/firma/instagram.png')
    && str_contains($person['html'], '/img/social/firma/youtube.png')
    && str_contains($person['html'], '/img/social/firma/facebook.png')
    && str_contains($person['html'], '/img/social/firma/x.png')
    && str_contains($person['html'], '/img/social/firma/tiktok.png')
    && str_contains($person['html'], 'RGPD')
    && str_contains($person['html'], 'Avís legal'),
    'original complete PrisMa signature, five social icons and legal footer');
$check(!str_contains($person['html'], 'ES30 2100')
    && !str_contains($person['html'], 'ES04 0182')
    && !str_contains($person['html'], 'www.prisma.cat/pagaments/')
    && !str_contains($person['html'], 'factura.pdf'),
    'no stale bank account, old bearer checkout URL or fiscal attachment');

$redirect = Smtp::withDevBanner(
    $person['html'], 'alumne@example.test', true
);
$header = 'Prova DEV · destinatari original previst: alumne@example.test';
$check(str_contains($redirect, '<body><p ')
    && strpos($redirect, $header) > strpos($redirect, '<body>')
    && strpos($redirect, $header) < strpos($redirect, 'Benvolgut/da')
    && substr_count($redirect, 'Departament de Formació') === 1
    && substr_count($redirect, 'instagram.png') === 1,
    'DEV redirect puts exact original-recipient header FIRST inside HTML body');
$other = Smtp::withDevBanner($person['html'], 'alumne@example.test');
$check(str_contains($other, 'Simulació DEV. Destinatari previst: ')
    && !str_contains($other, $header),
    'unrelated positive mail retains its existing legacy QA banner');

$pack = [
    'pack' => ['ID_PACK' => 4, 'TITOL' => 'Pack de prova'],
    'items' => [['inscription' => [
        'NOM' => 'Eva', 'COGNOMS' => 'Test', 'CURS' => 'P201',
    ]]],
];
$packMail = Mail::denied('PACK', $pack, $order, '45.00', '0190', 'COMPRADOR');
$check($packMail['subject'] === 'Pagament denegat - P201 - ' . $order
    && str_contains($packMail['html'], 'Pack de prova')
    && str_contains($packMail['html'], 'Benvolgut/da Eva Test')
    && str_contains($packMail['html'], 'Departament de Formació'),
    'PACK restores original buyer mail and same corporate signature');
$group = [
    'responsible' => ['NOM' => 'Marc', 'COGNOMS' => 'Responsable'],
    'items' => [[
        'inscription' => ['CURS' => 'G301'],
        'course' => ['NOM_CURS' => 'Curs de grup'],
    ]],
];
$groupMail = Mail::denied('GRUP', $group, $order, '75.00', '0190', 'RESPONSABLE_GRUP');
$check($groupMail['subject'] === 'Pagament denegat - G301 - ' . $order
    && str_contains($groupMail['html'], 'Benvolgut/da Marc Responsable')
    && !str_contains($groupMail['subject'], 'RESPONSABLE'),
    'GRUP notifies the frozen group responsible without internal subject roles');
$gestio = Mail::denied('CURS', $course, $order, '100.00', '0190', 'GESTIO');
$check(str_starts_with($gestio['subject'], 'Pagament TPV Denegat:')
    && !str_contains($gestio['subject'], 'GESTIO')
    && str_contains($gestio['html'], 'firma/instagram.png'),
    'internal Gestio notice has an original-style subject and signature');

$merchant = base64_encode(json_encode([
    'Ds_Order' => $order, 'Ds_Response' => '0190',
    'Ds_Date' => '16/11/2026', 'Ds_Hour' => '00:23',
], JSON_THROW_ON_ERROR));
$evidence = [
    'DS_ORDER' => $order, 'RESPONSE_CODE' => '0190',
    'PAYLOAD_HASH' => hash('sha256', $merchant),
    'SIGNED_CALLBACK_JSON' => json_encode([
        'redsys' => ['merchant_parameters' => $merchant]
    ], JSON_THROW_ON_ERROR),
];
$check(Policy::bankDateTime($evidence) === '16/11/2026 00:23:00',
    'bank attempt date is derived exclusively from MAC-bound Redsys parameters');
$evidence['PAYLOAD_HASH'] = str_repeat('a', 64);
$check(Policy::bankDateTime($evidence) === null,
    'tampered bank date evidence is not shown in the email');
try {
    Mail::denied('CURS', $course, $order, '100.00', '9998', 'COMPRADOR');
    throw new RuntimeException('Intermediate 3DS response sent mail');
} catch (\InvalidArgumentException) {
    $check(true, '3DS intermediate result never renders payment-denied message');
}
echo "UC058 original denied mail: {$passed}/13 assertions PASS (no DB/SMTP)\n";
