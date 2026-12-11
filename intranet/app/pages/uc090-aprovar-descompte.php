<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
try {
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    UC090SecretaryApprovalAccess::assertEnabled();
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='GET') {
        throw new RuntimeException('UC090_METHOD_NOT_ALLOWED',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    UC090SecretaryApprovalAccess::actor((bool)($configOk ?? false));
    $csrf=UC090SecretaryApprovalAccess::csrf();
} catch (Throwable $e) {
    $code=(int)$e->getCode();
    http_response_code(in_array($code,[401,403,405,503],true)?$code:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'La concessió comercial UC-090 no està disponible.';
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="uc090-approval-csrf" content="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>">
<title>Secretaria · Revisió de descompte posterior al cobrament</title><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body><main>
<h1>Revisar i registrar una concessió comercial postcobrament</h1>
<p>Accés restringit. La revisió ha de tenir una tarifa autoritzada, justificació privada verificable i permís específic de l'expedient. Aquesta pantalla no concedeix cap devolució ni saldo.</p>
<section aria-labelledby="uc090-review-title"><h2 id="uc090-review-title">Identificadors de l'expedient</h2>
<p><label for="uc090-intake-id">UUID de sol·licitud de descompte</label>
<input id="uc090-intake-id" type="text" spellcheck="false" maxlength="36" required></p>
<p><label for="uc090-approval-id">UUID estable de la concessió (conservar-lo per a reintents)</label>
<input id="uc090-approval-id" type="text" spellcheck="false" maxlength="36"></p>
<p><label for="uc090-approval-request-id">UUID estable de la petició d'aprovació (conservar-lo per a reintents)</label>
<input id="uc090-approval-request-id" type="text" spellcheck="false" maxlength="36"></p>
<button id="uc090-approval-readiness" type="button">Comprovar requisits al SIF</button>
<button id="uc090-approval-preview" type="button">Consultar preu i prova autoritzats</button>
<button id="uc090-economic-review" type="button">Consultar deute i superàvit candidats</button>
</section>
<section id="uc090-approval-review" hidden aria-labelledby="uc090-review-summary">
<h2 id="uc090-review-summary">Revisió comercial</h2>
<p id="uc090-approval-amount" aria-live="polite"></p>
<p id="uc090-approval-rule"></p>
<label><input id="uc090-approval-confirmed" type="checkbox"> Confirmo la concessió comercial indicada, després de la revisió del cas i de la prova privada.</label>
<button id="uc090-approval-submit" type="button" disabled>Registrar concessió comercial</button>
</section>
<p id="uc090-approval-status" role="status" aria-live="polite"></p>
<p>Encara que es registri, la concessió resta pendent del tractament fiscal corresponent. La devolució o el saldo només es poden tramitar amb consentiment verificat del pagador i conciliació econòmica independent.</p>
<p><a href="/uc090-correccio-fiscal.php">Tractament fiscal de la concessió: previsualitzar, confirmar o recuperar el resultat</a> (requereix permís fiscal independent).</p>
</main><script defer src="/js/uc090-aprovar-descompte.js"></script></body></html>
