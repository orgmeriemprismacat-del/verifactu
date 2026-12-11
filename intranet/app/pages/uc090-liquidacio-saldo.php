<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
try {
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryCreditAccess.php';
    UC090SecretaryCreditAccess::assertEnabled();
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    UC090SecretaryCreditAccess::actor((bool)($configOk??false));
    $csrf=UC090SecretaryCreditAccess::csrf();
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,405,503],true)?$code:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'La liquidació UC-090 no està disponible.'; return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="uc090-credit-csrf" content="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>">
<title>UC-090 · Liquidació a saldo del pagador</title><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head><body><main>
<h1>Liquidar a saldo la tria acreditada del pagador</h1>
<p>Només per a una F1 del preu complet, pagador directe únic, rectificativa de diferències confirmada i elecció CREDIT_BALANCE autenticada. La identitat, NIF i import es verifiquen al SIF; no es poden introduir manualment. No executa devolucions bancàries.</p>
<p><label>Identificador de concessió UC-090 <input id="c-case" spellcheck="false" maxlength="100" required></label></p>
<p><label>Nom o raó social fiscal revisat del titular acreditat <input id="c-name" maxlength="180" autocomplete="off" required></label></p>
<p><label>Identificador estable de petició (conservar per recuperar reintents) <input id="c-request" spellcheck="false" maxlength="36" required></label></p>
<button id="c-preview" type="button">Revisar dret a saldo i titular</button>
<button id="c-status-check" type="button">Consultar resultat amb la mateixa petició</button>
<section id="c-review" hidden><h2>Confirmació econòmica</h2>
<p id="c-summary"></p>
<label><input id="c-consent" type="checkbox"> Confirmo el titular legal, el dret econòmic verificat i que el pagador ja va escollir saldo. Aquesta acció crea saldo real.</label>
<button id="c-confirm" type="button" disabled>Confirmar creació de saldo canònic</button>
</section>
<p id="c-status" role="status" aria-live="polite"></p>
<p>Si la resposta és incerta, no canvieu l'identificador de petició. Consulteu la liquidació amb el mateix ID abans de qualsevol altra actuació.</p>
<a href="uc090-correccio-fiscal.php">Tornar al circuit fiscal</a>
</main><script defer src="/js/uc090-liquidacio-saldo.js"></script></body></html>
