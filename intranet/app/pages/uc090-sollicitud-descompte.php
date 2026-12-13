<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
try {
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryRequestAccess.php';
    UC090SecretaryRequestAccess::assertEnabled();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        throw new RuntimeException('UC090_METHOD_NOT_ALLOWED',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    UC090SecretaryRequestAccess::actor((bool)($configOk ?? false));
    $csrf=UC090SecretaryRequestAccess::csrf();
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,405,503],true)?$code:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'El registre de sol·licituds UC-090 no està disponible.';
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="uc090-csrf" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
<title>Secretaria · Sol·licitud de descompte posterior al cobrament</title>
<?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head><body><main>
<h1>Sol·licitud de descompte posterior al cobrament</h1>
<p>Registra la sol·licitud d'un descompte després d'un cobrament confirmat. Aquesta pantalla <strong>no concedeix cap descompte</strong>, no modifica factures i no fa devolucions ni crea saldo.</p>
<section aria-labelledby="uc090-form-title"><h2 id="uc090-form-title">Identificar la sol·licitud</h2>
<form id="uc090-request" autocomplete="off">
<p><label for="uc090-inscription">ID de la inscripció</label>
<input id="uc090-inscription" inputmode="numeric" pattern="[1-9][0-9]*" required maxlength="12"></p>
<p><label for="uc090-payment">UUID del cobrament confirmat SIF</label>
<input id="uc090-payment" maxlength="36" spellcheck="false" required></p>
<p><label for="uc090-discount">Tipus de descompte sol·licitat (1–99)</label>
<input id="uc090-discount" inputmode="numeric" pattern="[1-9][0-9]?" maxlength="2" required></p>
<button id="uc090-open" type="submit">Registrar per revisar</button>
</form></section>
<section><h2>Estat de la petició</h2>
<p>Identificador de reintent: <code id="uc090-request-id">Encara no s'ha generat</code></p>
<p><label for="uc090-recovery-id">Recuperar una petició existent (UUID)</label>
<input id="uc090-recovery-id" type="text" maxlength="36" spellcheck="false" autocomplete="off"></p>
<button id="uc090-status" type="button" disabled>Recuperar estat</button>
<p id="uc090-result" role="status" aria-live="polite"></p>
</section>
<p>L'aprovació comercial, el tractament fiscal i l'elecció del pagador són processos independents. No s'envia cap enllaç de cobrament des d'aquí.</p>
</main><script defer src="/js/uc090-sollicitud-descompte.js"></script></body></html>
