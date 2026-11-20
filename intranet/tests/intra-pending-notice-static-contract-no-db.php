<?php
declare(strict_types=1);

// Static safety contract: no DB, requests, credentials, email or SIF traffic.
$root = dirname(__DIR__);
$files = [
    'app/IntranetNoticeEconomicPolicy.php',
    'app/IntranetPendingNoticeAccess.php',
    'app/ajax/avisos-cursos-pendents.php',
    'app/pages/avisos-cursos-pendents.php',
    'public/ajax/avisos-cursos-pendents.php',
    'public/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php',
    'public/js/intra-pending-notice.js',
    'public/css/intra-pending-notice.css',
    'app/IntranetDevAccess.php',
    'app/IntranetDevHome.php',
    'app/IntranetRuntimeEnvironment.php',
    'app/ajax/menu.php',
];
$source = [];
foreach ($files as $file) {
    $content = file_get_contents($root . '/' . $file);
    if (!is_string($content) || $content === '') {
        throw new RuntimeException('Missing or empty notice asset: ' . $file);
    }
    $source[$file] = $content;
}
$checks = [
    'explicit flag' => str_contains($source['app/IntranetPendingNoticeAccess.php'], "INTRA_PENDING_NOTICE_PREVIEW_ENABLED"),
    'session recheck' => str_contains($source['app/IntranetPendingNoticeAccess.php'], "comprovarSessio.php"),
    'apartats ACL' => str_contains($source['app/IntranetPendingNoticeAccess.php'], 'LegacyInvoiceReadAuthorization::assertCanView'),
    'read HMAC' => str_contains($source['app/ajax/avisos-cursos-pendents.php'], 'viewStudentEconomics'),
    'no old mail GET in endpoint' => !preg_match('/sendMsgAvis|MailSMTP|registerPayment\s*\(/i', $source['app/ajax/avisos-cursos-pendents.php']),
    'CSRF in POST' => str_contains($source['app/IntranetPendingNoticeAccess.php'], 'X_CSRF_TOKEN'),
    'same-origin JS' => str_contains($source['public/js/intra-pending-notice.js'], "fetch('/ajax/avisos-cursos-pendents.php'"),
    'no prod AJAX link' => !str_contains($source['public/js/intra-pending-notice.js'], 'https://intranet.prisma.cat/ajax/'),
    'no legacy money status' => !preg_match('/\$read\[[\'"](?:A_PAGAR|PAGAMENT)[\'"]\]/', $source['app/IntranetNoticeEconomicPolicy.php']),
    'branch page uses shell' => str_contains($source['app/pages/avisos-cursos-pendents.php'], 'IntranetDevHome::render'),
    'public boundary page' => str_contains($source['public/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php'], 'IntranetPublicBoundary::enforce'),
    'public boundary ajax' => str_contains($source['public/ajax/avisos-cursos-pendents.php'], 'IntranetPublicBoundary::enforce'),
    'no instructions on REVIEW' => str_contains($source['app/IntranetNoticeEconomicPolicy.php'], "'payment_instructions_allowed' => false"),
    'no email output' => str_contains($source['app/ajax/avisos-cursos-pendents.php'], "'email_sent' => false"),
];
foreach ($checks as $name=>$ok) {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $name . PHP_EOL);
        exit(1);
    }
    echo 'PASS: ' . $name . PHP_EOL;
}
echo count($checks) . ' static checks PASS' . PHP_EOL;
