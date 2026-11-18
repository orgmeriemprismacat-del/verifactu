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
    'inscription' => ['ID' => 10, 'CURS' => 'CODI_ORIGINAL_BD', 'MES' => '11',
        'NOM' => 'Anna', 'COGNOMS' => 'Prova', 'CORREU' => 'alumne@example.test'],
    'course' => ['NOM_CURS' => 'Aprenentatge cooperatiu'],
];
$order = '123456789012';
$person = Mail::denied(
    'CURS', $course, $order, '100.00', '0190',
    'COMPRADOR', '16/11/2026 00:23:01'
);
$check($person['subject'] === 'Pagament denegat - CODI_ORIGINAL_BD - ' . $order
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
$check(str_contains($person['html'], 'Opció 1. Pagament amb targeta')
    && str_contains($person['html'], 'Opció 2. Transferència o ingrés bancari')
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
$check(str_contains($person['html'], 'ES30 2100 4279 21 2200080678')
    && str_contains($person['html'], 'ES04 0182 5117 00 0201534816')
    && str_contains($person['html'], 'ASSOC. PEL DESENVOLUPAMENT INFANTIL FAMILIAR PRISMA')
    && str_contains($person['html'], 'ASSOCIACIO PER AL DESENVOLOPAMENT INFANTIL I FAMILIAR PRISMA')
    && str_contains($person['html'], 'CODI_ORIGINAL_BD-11')
    && !str_contains($person['html'], 'factura.pdf'),
    'original PAY transfer instructions, IBANs, beneficiaries and concept retained');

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
    'payment' => ['idpag' => 123],
    'pack' => ['ID_PACK' => 4, 'TITOL' => 'Pack de prova'],
    'items' => [['inscription' => [
        'NOM' => 'Eva', 'COGNOMS' => 'Test', 'CURS' => 'P201',
    ]]],
];
$packMail = Mail::denied('PACK', $pack, $order, '45.00', '0190', 'COMPRADOR');
$check($packMail['subject'] === 'Pagament denegat - ' . $order
    && str_contains($packMail['html'], 'Pack de prova')
    && str_contains($packMail['html'], 'Benvolgut/da Eva Test')
    && str_contains($packMail['html'], 'Departament de Formació'),
    'PACK restores original buyer mail and same corporate signature');
$group = [
    'payment' => ['idpag' => 123],
    'responsible' => ['NOM' => 'Marc', 'COGNOMS' => 'Responsable'],
    'items' => [[
        'inscription' => ['CURS' => 'CODI_GRUP_ORIGINAL', 'MES' => '12'],
        'course' => ['NOM_CURS' => 'Curs de grup'],
    ]],
];
$groupMail = Mail::denied('GRUP', $group, $order, '75.00', '0190', 'RESPONSABLE_GRUP');
$check($groupMail['subject'] === 'Pagament denegat - CODI_GRUP_ORIGINAL - ' . $order
    && str_contains($groupMail['html'], 'Benvolgut/da Marc Responsable')
    && !str_contains($groupMail['subject'], 'RESPONSABLE'),
    'GRUP notifies the frozen group responsible without internal subject roles');
$actualUrl = 'https://pay-dev.prisma.cat/pagament/#'
    . rawurlencode(base64_encode(str_repeat('x', 56)));
$linked = Mail::denied(
    'CURS', $course, $order, '100.00', '0190',
    'COMPRADOR', null, $actualUrl
);
$check(str_contains($linked['html'], htmlspecialchars($actualUrl, ENT_QUOTES, 'UTF-8'))
    && str_contains($linked['html'], '>Pagar amb targeta</a>')
    && !str_contains($linked['html'], '>' . $actualUrl . '</a>')
    && !str_contains($linked['html'], '[URL_PAGAMENT]')
    && str_contains($linked['text'], 'Enllaç de pagament: ' . $actualUrl)
    && str_contains($linked['html'], 'ES30 2100 4279 21 2200080678'),
    'denied course worker hides visible token, keeps it in href and plain text');
$groupUrl = 'https://pay-dev.prisma.cat/pagaments/#gp2.'
    . rtrim(strtr(base64_encode(str_repeat('Y', 55)), '+/', '-_'), '=');
$groupLinked = Mail::denied('GRUP', $group, $order, '75.00', '0190',
    'RESPONSABLE_GRUP', null, $groupUrl);
$check(str_contains($groupLinked['html'], $groupUrl)
    && str_contains($groupLinked['html'], '>Pagar amb targeta</a>')
    && !str_contains($groupLinked['html'], '>' . $groupUrl . '</a>')
    && str_contains($groupLinked['text'], $groupUrl)
    && str_contains($groupLinked['html'], 'CODI_GRUP_ORIGINAL-12')
    && str_contains($groupLinked['html'], 'ES04 0182 5117 00 0201534816'),
    'group denied notice has visible CTA and complete plain PAY link');

$packUrl = 'https://pay-dev.prisma.cat/pagaments/#pk2.'
    . rtrim(strtr(base64_encode(str_repeat('P', 55)), '+/', '-_'), '=');
$packLinked = Mail::denied('PACK', $pack, $order, '45.00', '0190', 'COMPRADOR', null, $packUrl);
$check(str_contains($packLinked['html'], 'href=\'' . $packUrl . '\'')
    && str_contains($packLinked['html'], '>Pagar amb targeta</a>')
    && !str_contains($packLinked['html'], '>' . $packUrl . '</a>')
    && str_contains($packLinked['text'], 'Enllaç de pagament: ' . $packUrl)
    && str_contains($packLinked['html'], '123+ el número'),
    'pack denied notice preserves IDPAG transfer concept and full URL only in text/plain');
// While GP2 cutover is OFF, the actual grouped checkout still accepts
// legacy V1 AES/HMAC bearer fragments. Email template must keep the complete
// percent-encoded V1 URL, not require gp2 or drop the transfer instructions.
$v1Url = 'https://pay-dev.prisma.cat/pagaments/#'
    . rawurlencode(base64_encode(str_repeat('b', 64)));
$v1Pack = Mail::denied('PACK', $pack, $order, '45.00', '0190',
    'COMPRADOR', null, $v1Url);
$check(str_contains($v1Pack['html'], 'href=\'' . htmlspecialchars($v1Url, ENT_QUOTES, 'UTF-8') . '\'')
    && str_contains($v1Pack['html'], '>Pagar amb targeta</a>')
    && str_contains($v1Pack['text'], 'Enllaç de pagament: ' . $v1Url),
    'PACK original denial template accepts a valid legacy V1 payment fragment');
$v1Group = Mail::denied('GRUP', $group, $order, '75.00', '0190',
    'RESPONSABLE_GRUP', null, $v1Url);
$check(str_contains($v1Group['html'], $v1Url)
    && str_contains($v1Group['text'], $v1Url)
    && str_contains($v1Group['html'], 'Opció 2. Transferència o ingrés bancari'),
    'GRUP legacy V1 retry URL keeps the original complete payment alternatives');

$check(!str_contains($person['html'], "href='[URL_PAGAMENT]'")
    && !str_contains($person['html'], 'href=\'Enllaç no disponible'),
    'preview without a verified URL cannot create a clickable payment link');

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
echo "UC058 original denied mail: {$passed} assertions PASS (no DB/SMTP)\n";
