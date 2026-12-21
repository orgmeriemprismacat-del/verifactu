<?php
declare(strict_types=1);

// Repository-only source/manifest regression; does not execute the legacy
// callback or open a database/SMTP connection.
$root = dirname(__DIR__, 2);
$web = file_get_contents($root . '/web/public/realitzaPagamentRegalAutomatic.php');
$pay = file_get_contents($root . '/sif/private/checkout-release/realitzaPagamentRegalAutomatic.php');
if (!is_string($web) || $web !== $pay) throw new RuntimeException('REGAL callback mirror drift');
$manifest = file_get_contents($root . '/sif/private/checkout-release/release-manifest.json');
if (!is_string($manifest) || !preg_match('/"path": "realitzaPagamentRegalAutomatic\.php",\s*"sha256": "([a-f0-9]{64})"/', $manifest, $match)
    || !hash_equals($match[1], hash('sha256', $pay))) {
    throw new RuntimeException('REGAL callback manifest mismatch');
}
foreach ([
    '$archiveAddress = \'resguard.gestio@formacio.prisma.cat\'',
    '$archiveBody(true, [',
    '$archiveBody(false, [',
    '\'Confirmació de pagament del val regal - \' . $order',
    '\'Error en el pagament del val regal - \' . $order',
    '$archiveField($nomC, $codiRegal)',
    '$archiveField($nomCurs, $codiRegal)',
    'SIF_POSTPAYMENT_RESGUARD_NONPROD_ENABLED',
    'WEB_DEV_SMTP_TEST_RECIPIENT',
] as $required) {
    if (!str_contains($web, $required)) throw new RuntimeException('Missing legacy resguard protection');
}
if (substr_count($web, '$sendArchive($username, $password, $nameUser,') !== 2
    || substr_count($web, 'if ($buyerDeliveryAllowed($mailC))') !== 2
    || str_contains($web, '$correuTo = \'resguard.gestio@prisma.cat\';')) {
    throw new RuntimeException('Legacy internal/buyer dispatch separation invalid');
}
if (str_contains($web, 'Consulta l’estat actual abans de fer cap gestió')
    || str_contains($web, 'Resguard intern de gestió')
    || !str_contains($web, 'dos dies laborables')
    || !str_contains($web, '$giftPaymentOptions = true;')) {
    throw new RuntimeException('Legacy mail wording regression');
}
$templatePath = '/templates/dades/pagaments/missatgeTextManeresPagar2.php';
$webOptions = file_get_contents($root . '/web/app' . $templatePath);
$payOptions = file_get_contents($root . '/sif/private/checkout-release' . $templatePath);
if (!is_string($webOptions) || $webOptions !== $payOptions
    || !preg_match('~"path": "templates/dades/pagaments/missatgeTextManeresPagar2\.php",\s*"sha256": "([a-f0-9]{64})"~', $manifest, $match)
    || !hash_equals($match[1], hash('sha256', $payOptions))) {
    throw new RuntimeException('Shared payment template mirror/manifest mismatch');
}
echo "OK legacy REGAL source and manifest parity\n";
