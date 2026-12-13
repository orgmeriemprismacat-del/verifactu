<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
try {
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryRefundAccess.php';
    UC090SecretaryRefundAccess::assertEnabled();
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET')throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    UC090SecretaryRefundAccess::actor((bool)($configOk??false));
    $csrf=UC090SecretaryRefundAccess::csrf();
} catch (\Throwable $e) {
    $code=(int)$e->getCode();
    http_response_code(in_array($code,[401,403,405,503],true)?$code:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'La conciliació de la devolució UC-090 no està disponible.';
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="uc090-refund-csrf" content="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>">
<title>UC-090 · Conciliar una devolució bancària confirmada</title>
<?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head><body><main>
<h1>Registrar una devolució bancària ja confirmada</h1>
<p>Aquesta pantalla <strong>no ordena cap transferència</strong>. Només registra a SIF
una devolució que el banc o proveïdor ha confirmat mitjançant un justificant
independent signat i vinculat a l'elecció REFUND del pagador. No reutilitza
el permís de creació de saldo. No accepta imports, comptes ni referències
bancàries introduïts per Secretaria.</p>
<p>Abast actual: una F1 que representa tot el contracte del curs, amb titular
directe acreditat i rectificativa de diferències. Els casos compartits
i multifactura exigeixen el seu circuit propi.</p>
<p><label for="r-case">Identificador de la concessió UC-090</label>
<input id="r-case" maxlength="100" spellcheck="false" autocomplete="off" required></p>
<p><label for="r-request">Identificador immutable de conciliació bancària
(conserveu-lo per recuperar reintents)</label>
<input id="r-request" maxlength="36" spellcheck="false" autocomplete="off"></p>
<button type="button" id="r-preview">Verificar prova bancària i previsualitzar</button>
<button type="button" id="r-status-check">Consultar el resultat d'una petició</button>
<section id="r-review" hidden><h2>Confirmació de registre econòmic</h2>
<p id="r-summary"></p>
<label><input id="r-consent" type="checkbox"> He revisat que el justificant extern
és real i que la tria del pagador és REFUND. Autoritzo el registre comptable
a SIF; no l'execució bancària.</label>
<button id="r-confirm" type="button" disabled>Registrar la devolució confirmada</button>
</section>
<p id="r-status" role="status" aria-live="polite"></p>
<p>Si un enviament retorna un error incert, no feu una segona devolució ni
genereu un altre identificador. Consulteu primer el mateix REQUEST_ID.</p>
<a href="uc090-correccio-fiscal.php">Tornar a la revisió fiscal</a>
</main><script defer src="/js/uc090-liquidacio-devolucio.js"></script></body></html>
