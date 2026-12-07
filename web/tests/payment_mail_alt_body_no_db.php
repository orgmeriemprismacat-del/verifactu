<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/PaymentMailAltBody.php';

$passes = 0;
function mailCheck(bool $ok, string $description): void {
    global $passes;
    if (!$ok) throw new RuntimeException($description);
    ++$passes;
}

$url = 'https://pay-dev.prisma.cat/pagament/usoc2.' . str_repeat('A1_b2-', 55) . '?source=mail&amp;mode=student';
$realUrl = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$templates = [
    ['app/templates/dades/pagaments/missatgeTextManeresPagar.php', '[CODI_CURS]-[MES]'],
    ['app/templates/dades/pagaments/missatgeTextManeresPagar2.php', '[CODI]'],
];

foreach ($templates as [$file, $concept]) {
    $missatge = '';
    require dirname(__DIR__) . '/' . $file;
    mailCheck(substr_count($missatge, '[URL_PAGAMENT]') === 1, 'Exactly one original payment URL placeholder');
    mailCheck(str_contains($missatge, $concept), 'Transfer concept placeholder preserved');
    mailCheck(str_contains($missatge, 'ES30 2100 4279 21 2200080678'), 'CaixaBank unchanged');
    mailCheck(str_contains($missatge, 'ES04 0182 5117 00 0201534816'), 'BBVA unchanged');
    mailCheck(str_contains($missatge, 'Pagar amb targeta</a>'), 'Button has readable label');
    $html = str_replace('[URL_PAGAMENT]', $url, $missatge);
    mailCheck(str_contains($html, "href='" . $url . "'"), 'Exact full URL remains in HTML href');
    mailCheck(!str_contains($html, '>' . $url . '</a>'), 'Long token is not shown as link text');

    $source = "Opció 1. Pagament amb targeta\nPagar amb targeta\nOpció 2. Transferència o ingrés bancari";
    $plain = PaymentMailAltBody::withCardLink($source, $html);
    mailCheck(str_contains($plain, 'Enllaç de pagament: ' . $realUrl), 'Text fallback retains full decoded URL');
    mailCheck(str_contains($plain, 'Opció 2. Transferència'), 'Text fallback keeps bank option');
    mailCheck(substr_count($plain, $realUrl) === 1, 'Token appears exactly once in plain text');
    mailCheck(PaymentMailAltBody::withCardLink('Alt text', $html) ===
        "Alt text\n\nPagar amb targeta\nEnllaç de pagament: " . $realUrl, 'Fallback inserts card URL even if PHPMailer changes its generated text');
}

mailCheck(PaymentMailAltBody::withCardLink('Original', '<a href="javascript:bad()">Pagar amb targeta</a>') === 'Original',
    'Non-HTTPS links are never added');
mailCheck(PaymentMailAltBody::withCardLink('Original', '<a href="https://example.test/">Other action</a>') === 'Original',
    'Other links are ignored');
$malicious = '<a href="https://example.test/redirect">Pagar amb targeta</a>';
mailCheck(PaymentMailAltBody::withCardLink('Original', $malicious) === 'Original',
    'A non-PAY HTTPS host cannot be promoted to a payment fallback');
$already = "Pagar amb targeta\nEnllaç: " . $realUrl;
mailCheck(PaymentMailAltBody::withCardLink($already, str_replace('[URL_PAGAMENT]', $url,
    (static function (): string {
        $missatge = ''; require dirname(__DIR__) . '/app/templates/dades/pagaments/missatgeTextManeresPagar.php';
        return $missatge;
    })()
)) === $already, 'No duplicate bearer link if the text converter already included it');

foreach (['MailSMTP.php', 'MailSMTPComvive.php'] as $transport) {
    $source = file_get_contents(dirname(__DIR__) . '/app/' . $transport);
    mailCheck(is_string($source) && str_contains($source, 'PaymentMailAltBody::withCardLink'),
        $transport . ' uses the shared plain-text alternative');
}
echo "WEB payment mail CTA + plaintext: {$passes} PASS / 0 FAIL (no SMTP).\n";
