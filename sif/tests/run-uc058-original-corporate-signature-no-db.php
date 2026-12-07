<?php

declare(strict_types=1);

/**
 * UC-058: original Prisma mail signature is the SAME part of the
 * CURS/PACK/GRUP HTML, uses real logo icons and stays valid in DEV QA.
 * Pure renderer regression: no MySQL, PHPMailer, SMTP, HTTP or real mail.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['preproduction', 'production'], true)) {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\OriginalPaymentMailTemplate;
use Prisma\Sif\Service\NotificationPhpMailerTransport;

$checked = 0;
$assert = static function (bool $ok, string $name) use (&$checked): void {
    if (!$ok) throw new RuntimeException('UC-058 SIGNATURE FAIL: ' . $name);
    ++$checked;
};

$mails = [
    'CURS' => OriginalPaymentMailTemplate::course([
        'source_type' => 'CURS',
        'course_title' => 'Atenció a la diversitat',
        'ds_order' => '20261113001',
        'payment_amount' => '60.00',
        'payment_status' => 'PAID',
        'num_visible' => 'A2026/000123',
    ], 'Joana'),
    'PACK' => OriginalPaymentMailTemplate::pack([
        'pack_title' => 'Pack neuroeducació',
        'ds_order' => '20261113002',
    ], 'Joana', '90.00', []),
    'GRUP' => OriginalPaymentMailTemplate::group([
        'ds_order' => '20261113003',
        'receipt_amount' => '150.00',
    ], 'Joana'),
];
$icons = [
    'instagram' => 'https://www.instagram.com/prisma.educacio/',
    'youtube' => 'https://www.youtube.com/channel/UCy5M8DYXgHm5IjI4MIUCXqg',
    'facebook' => 'https://www.facebook.com/PrisMaFormacio',
    'x' => 'https://x.com/PrisMaFormacio',
    'tiktok' => 'https://www.tiktok.com/@prisma.educacio',
];
$signatures = [];
foreach ($mails as $type => $mail) {
    $html = $mail['html'];
    $assert(str_starts_with($html, '<!doctype html><html lang="ca"><body>')
        && substr_count($html, '<!doctype html>') === 1
        && substr_count($html, '<body>') === 1
        && substr_count($html, '</body>') === 1,
        "$type remains one complete HTML document");
    $assert(str_contains($html,
        '<p style="margin:0 0 4px 0;">Salutacions ben cordials,</p>'
        . '<div style="margin:0;padding:0;text-align:left;">')
        && !str_contains($html, 'font:13px/1.5'),
        "$type greeting and signature are consecutive, with inherited typography");
    $assert(substr_count($html, '<img ') === 5
        && substr_count($html, 'height="28"') === 5
        && substr_count($html, 'border="0"') === 5,
        "$type has exactly five 28px corporate social images");
    foreach ($icons as $image => $url) {
        $assert(str_contains($html, 'src="https://www.prisma.cat/img/social/firma/'
                . $image . '.png"')
            && str_contains($html, 'href="' . $url . '"'),
            "$type includes the original $image icon + link");
    }
    $assert(str_contains($html, 'Departament de Formació')
        && str_contains($html, 'Associació per al Desenvolupament Infantil i Familiar PrisMa')
        && str_contains($html, '972 21 75 65 - 678 12 36 87')
        && str_contains($html, 'www.prisma.cat')
        && str_contains($html, 'comunicació, reproducció o distribució')
        && str_contains($html, 'atencio.usuari@formacio.prisma.cat')
        && str_contains($html, 'Avís legal'),
        "$type restores the habitual full Prisma signature and legal footer");
    $marker = '<div style="margin:0;padding:0;text-align:left;">';
    $signatures[$type] = substr($html, strpos($html, $marker));
}
$assert(count(array_unique($signatures)) === 1,
    'CURS, PACK and GRUP share the exact same corporate signature HTML');

foreach ($mails as $type => $mail) {
    $recipient = 'qa+simulacio@example.test';
    $decorated = NotificationPhpMailerTransport::withDevBanner($mail['html'], $recipient);
    $assert(str_starts_with($decorated, '<!doctype html>')
        && substr_count($decorated, '<!doctype html>') === 1
        && substr_count($decorated, '<body>') === 1
        && substr_count($decorated, '</body>') === 1
        && strpos($decorated, '<body>') < strpos($decorated, 'Simulació DEV.')
        && strpos($decorated, 'Simulació DEV.') < strpos($decorated, 'Benvolgut/da')
        && str_contains($decorated, $signatures[$type]),
        "$type DEV QA banner stays inside body, without splitting signature");
}
$fragment = '<p>Prova d’un missatge sense document complet.</p>';
$assert(str_ends_with(NotificationPhpMailerTransport::withDevBanner(
    $fragment, 'qa@example.test'
), $fragment), 'legacy HTML fragments retain their original contents');
$escaped = NotificationPhpMailerTransport::withDevBanner(
    '<!doctype html><html><body class="receipt"><p>Hola</p></body></html>',
    'qa"><script>alert(1)</script>@example.test'
);
$assert(str_starts_with($escaped, '<!doctype html>')
    && strpos($escaped, 'Simulació DEV.') > strpos($escaped, '<body class="receipt">')
    && !str_contains($escaped, '<script>'),
    'QA banner escapes its recipient and accepts body HTML attributes');

$worker = (string) file_get_contents(dirname(__DIR__)
    . '/scripts/process-course-notification-outbox.php');
$transport = (string) file_get_contents(dirname(__DIR__)
    . '/src/Service/NotificationPhpMailerTransport.php');
$assert(str_contains($worker, '$mail->addBCC(')
    && str_contains($transport, '$mail->addBCC(')
    && str_contains($transport, '$mail->send()')
    && str_contains($transport, 'self::withDevBanner('),
    'all original one-message SMTP/BCC guarantees still exist');

echo "UC058_ORIGINAL_CORPORATE_SIGNATURE_PASS: {$checked} (NO SMTP)\n";
