<?php
/**
 * Static/offline checks for delta bbe3a010. No imports, DB connections,
 * sessions, SMTP, filesystem writes or external network access.
 */
declare(strict_types=1);
$root = dirname(__DIR__, 2);
$failures = 0;
function originalDeltaAssert(string $name, bool $ok): void {
    global $failures;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) { $failures++; }
}
function originalDeltaRead(string $path): string {
    global $root;
    $content = @file_get_contents($root . '/' . $path);
    if ($content === false) { throw new RuntimeException('Missing file: ' . $path); }
    return $content;
}
try {
    $template = originalDeltaRead('intranet/Template.php');
    $payment = originalDeltaRead('intranet/templates/inscripcions/pagaments/missatgeTextManeresPagar.php');
    $main = originalDeltaRead('intranet/Intranet.php');
    $prova = originalDeltaRead('intranet/IntranetProva.php');
    $regal = originalDeltaRead('web/RegalCurs.php');
    $mailing = originalDeltaRead('web/ajax/mailingNou.php');
    originalDeltaAssert('Template routes are __DIR__ scoped', substr_count($template, "require (__DIR__ . '/templates/") === 22);
    originalDeltaAssert('Personal data template method present', strpos($template, 'function getTemplate_Dades_RequadreDadesPersonals(') !== false);
    originalDeltaAssert('Claim uses existing Template method', strpos($main, '->getTemplate_RespEntity_LastClaimPay_EntityClaimPayDefaulter(') === false && strpos($main, '->getTemplate_RespEntity_EntityClaimPayDefaulter(') !== false);
    originalDeltaAssert('No invented claim alias', strpos($template, 'function getTemplate_RespEntity_LastClaimPay_EntityClaimPayDefaulter(') === false);
    foreach (['[URL_PAGAMENT]', '[TITOL]', '[CODI_CURS]', '[MES]'] as $key) {
        originalDeltaAssert('Payment placeholder ' . $key, strpos($payment, $key) !== false);
    }
    originalDeltaAssert('Four Intranet payment-template calls', substr_count($main, '->getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar(') === 4);
    originalDeltaAssert('Five legacy Prova payment-template calls', substr_count($prova, '->getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar(') === 5);
    originalDeltaAssert('Intranet mailto repaired', strpos($main, 'href=\'mailto:".$emilInsc."\'') === false);
    originalDeltaAssert('Gift template loaded explicitly', strpos($regal, "require_once __DIR__ . '/Template.php';") !== false);
    originalDeltaAssert('Spam check is not bypassed', strpos($mailing, "\$comprovaSpam = '';") === false && strpos($mailing, "if (\$comprovaSpam!='' || \$correu=='')") !== false);
    $tutor = originalDeltaRead('intranet-tutor/IntranetTutor.php');
    originalDeltaAssert('Tutor class cannot instantiate legacy writer', strpos($tutor, 'throw new RuntimeException(\'Intranet Tutor legacy no habilitada') !== false);
    originalDeltaAssert('Tutor billing address changed', substr_count($tutor, 'facturacio@prisma.cat') >= 2 && strpos($tutor, 'facturacio@formacio.prisma.cat') === false);
    foreach (['intranet-tutor/cobraments/gestio-cobraments.php', 'intranet-tutor/cobraments/inc/cobraments.php'] as $path) {
        $source = originalDeltaRead($path);
        $guard = substr($source, 0, (int) strpos($source, '?>'));
        originalDeltaAssert('Early 503: ' . $path, strpos($guard, 'http_response_code(503)') !== false && strpos($guard, 'exit(') !== false);
        originalDeltaAssert('No obsolete billing address: ' . $path, strpos($source, 'facturacio@formacio.prisma.cat') === false);
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
exit($failures === 0 ? 0 : 1);
