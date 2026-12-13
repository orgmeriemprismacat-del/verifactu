<?php

declare(strict_types=1);

// Staged DEV-only back-office economic review. Not mounted in any menu.
require_once dirname(__DIR__, 2) . '/app/LegacyPaymentRecoveryIntranetGate.php';
require_once dirname(__DIR__, 2) . '/app/LegacyInvoiceReadContext.php';
require_once dirname(__DIR__, 2) . '/app/LegacyInvoiceMutationAuthorization.php';
require_once dirname(__DIR__, 2) . '/app/IntranetMutationCsrf.php';

$user = null;
$intranet = null;
try {
    LegacyPaymentRecoveryIntranetGate::assertEnabled($_SERVER);
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/pagaments/');
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $user, $intranet, '/alumnes/pagaments/'
    );
    $csrf = IntranetMutationCsrf::token('legacy_recovery');
} catch (Throwable $error) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No tens permís per consultar la recuperació V1.';
    return;
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; style-src 'self'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'");
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Revisió interna · pagament històric V1</title>
<link rel="stylesheet" href="/css/alumnes-recuperacio-pagaments-v1.css">
<script src="/js/alumnes-recuperacio-pagaments-v1.js" defer></script>
<?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body>
<main id="legacy-payment-review" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<h1>Revisió de pagaments històrics (V1)</h1>
<p>Consulta interna d'evidències econòmiques. No valida el titular de la compra,
no confirma dades fiscals i <strong>no autoritza ni inicia cap cobrament</strong>.</p>
<form id="legacy-review-form" autocomplete="off">
<label for="legacy-id-type">Quin identificador coneixes?</label>
<select id="legacy-id-type" name="identity_type" required>
<option value="ENROLLMENT_ID">ID d'inscripció històric</option>
<option value="LEGACY_IDPAG">IDPAG de grup de pagament històric</option>
</select>
<label for="legacy-id">Identificador numèric intern</label>
<input id="legacy-id" name="id" type="text" inputmode="numeric" pattern="[1-9][0-9]*"
 maxlength="10" autocomplete="off" spellcheck="false" required>
<button id="legacy-submit" type="submit">Consultar evidències, sense cobrar</button>
</form>
<p id="legacy-review-status" role="status" aria-live="polite"></p>
<section id="legacy-review-result" hidden aria-label="Evidències del pagament">
<h2>Revisió requerida</h2>
<p><strong>Bloquejat fins a verificar comprador, factura i confirmació fiscal.</strong></p>
<dl id="legacy-review-evidence"></dl>
<p id="legacy-review-reasons"></p>
</section>
</main>
</body>
</html>
