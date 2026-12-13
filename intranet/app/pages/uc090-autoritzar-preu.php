<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
try {
    require_once dirname(__DIR__, 2) . '/app/UC090SecretaryPriceAccess.php';
    UC090SecretaryPriceAccess::assertEnabled();
    if(($_SERVER['REQUEST_METHOD']??'')!=='GET') {
        throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    }
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    UC090SecretaryPriceAccess::actor((bool)($configOk??false));
    $csrf=UC090SecretaryPriceAccess::csrf();
} catch(Throwable $e) {
    $code=(int)$e->getCode();
    http_response_code(in_array($code,[401,403,405,503],true)?$code:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'La revisió del preu UC-090 no està disponible.';
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="uc090-price-csrf" content="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>">
<title>Secretaria · Autoritzar preu postcobrament</title><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body><main>
<h1>Autoritzar el nou preu d'un descompte postcobrament</h1>
<p>Només per a personal amb permís específic per expedient. Aquesta fase registra una decisió comercial sobre el preu; no aprova el justificant, no rectifica factures i no efectua devolucions ni crea saldo.</p>
<section aria-labelledby="uc090-price-scope-title">
<h2 id="uc090-price-scope-title">Expedient de la compra</h2>
<label for="uc090-price-intake">UUID de la sol·licitud UC-090</label>
<input id="uc090-price-intake" type="text" maxlength="36" spellcheck="false" required>
<button id="uc090-price-preview" type="button">Consultar la factura i norma autoritzades</button>
</section>
<section id="uc090-price-review" hidden>
<h2>Autorització comercial del nou preu</h2>
<p id="uc090-price-original" aria-live="polite"></p>
<p id="uc090-price-rule"></p>
<label for="uc090-price-net">Import net final autoritzat (€)</label>
<input id="uc090-price-net" type="text" inputmode="decimal" maxlength="16" autocomplete="off" placeholder="80,00">
<p>Introduïu el preu net final, no la quantia de la devolució. El SIF comprova que sigui menor que la factura original.</p>
<label><input type="checkbox" id="uc090-price-verified"> He revisat i autoritzo aquest preu comercial segons la norma vigent de l'expedient. Entenc que encara falta revisar el justificant i la fiscalitat.</label>
<button id="uc090-price-submit" type="button" disabled>Registrar autorització de preu</button>
</section>
<p id="uc090-price-status" role="status" aria-live="polite"></p>
<p>Si es perd la resposta, conserveu el UUID original i torneu a presentar exactament el mateix import. El SIF rebutja imports diferents per al mateix expedient.</p>
</main><script defer src="/js/uc090-autoritzar-preu.js"></script></body></html>
