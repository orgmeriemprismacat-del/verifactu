<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        throw new RuntimeException('UC090_METHOD_NOT_ALLOWED', 405);
    }
    require_once __DIR__ . '/inc/CampusUC090PayerSession.php';
    CampusUC090PayerSession::principal(false);
    $csrf = (string)sesskey();
    $case = $_GET['case'] ?? '';
    if (!is_string($case)
        || ($case !== '' && preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $case) !== 1)) {
        throw new RuntimeException('UC090_INVALID_CASE', 422);
    }
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,405,422,503],true)?$code:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'L’elecció del pagador no està disponible.';
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="uc090-csrf" content="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>">
<title>Import a favor · Elecció del pagador</title>
</head>
<body>
<main>
<h1>Escolliu què fer amb l’import a favor</h1>
<p>Aquest tràmit només està disponible per al pagador verificat o la persona que el representa amb autorització específica.</p>
<p><label for="c-case">Referència de l’expedient</label>
<input id="c-case" maxlength="100" spellcheck="false" value="<?= htmlspecialchars($case,ENT_QUOTES,'UTF-8') ?>"></p>
<button type="button" id="c-view">Consultar l’import i l’estat</button>
<section id="c-choice" hidden>
<h2 id="c-amount"></h2>
<p id="c-terms"></p>
<fieldset>
<legend>Escolliu una opció. No n’hi ha cap de seleccionada per defecte.</legend>
<p><label><input id="c-refund" type="radio" name="choice" value="REFUND"> Devolució al pagador original per una via verificada.</label></p>
<p><label><input id="c-credit" type="radio" name="choice" value="CREDIT_BALANCE"> Saldo a favor del titular legítim per a una compra posterior.</label></p>
</fieldset>
<p><label><input id="c-confirmed" type="checkbox"> He llegit l’import i les condicions i confirmo expressament l’opció escollida.</label></p>
<button type="button" id="c-submit" disabled>Registrar la meva elecció</button>
</section>
<p id="c-status" role="status" aria-live="polite"></p>
<p>Registrar l’elecció no vol dir que la devolució ja s’hagi executat. Una resposta incerta es pot consultar de nou sense repetir l’operació.</p>
</main>
<script defer src="js/uc090-eleccio.js"></script>
</body></html>
