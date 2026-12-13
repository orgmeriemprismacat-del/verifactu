<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
try {
    require_once dirname(__DIR__, 2).'/app/UC116SecretaryAccess.php';
    UC116SecretaryAccess::assertEnabled();
    if(($_SERVER['REQUEST_METHOD']??'')!=='GET')throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    [$actor]=UC116SecretaryAccess::actor((bool)($configOk??false));
    $canWrite = false;
    try {
        UC116SecretaryAccess::actor((bool)($configOk??false), 'WRITE');
        $canWrite = true;
    } catch (RuntimeException $denied) {
        if ($denied->getCode() !== 403) throw $denied;
    }
    $csrf=UC116SecretaryAccess::csrf();
    $actorScope=hash('sha256',$actor);
} catch(Throwable $error) {
    $code=(int)$error->getCode();http_response_code(in_array($code,[401,403,405,503],true)?$code:503);
    header('Content-Type: text/plain; charset=utf-8');echo 'Servei de justificants no disponible.';return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="uc116-csrf" content="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>">
<meta name="uc116-actor-scope" content="<?= htmlspecialchars($actorScope,ENT_QUOTES,'UTF-8') ?>">
<title>Secretaria · Justificants de descompte</title><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body data-uc116-can-write="<?= $canWrite ? '1' : '0' ?>"><main><h1>Revisió manual de justificants de descompte</h1>
<p><a href="/alumnes/validar-descomptes/">Tornar a Validació de descomptes</a></p>
<?php if (!$canWrite): ?><p>Tens permís de consulta; la resolució requereix permís d’edició de l’apartat.</p><?php endif; ?>
<p>Documentació sensible. Cada lectura i decisió requereix un permís explícit d’expedient. No s’envia cap correu ni es cobra des d’aquesta pantalla.</p>
<section><h2>Expedients pendents autoritzats</h2>
<button id="uc116-refresh" type="button">Carregar pendents</button>
<button id="uc116-more" type="button" hidden>Següents</button>
<ul id="uc116-list"></ul><p id="uc116-queue-status" role="status"></p></section>
<section><h2>Expedient</h2>
<label>Identificador de validació<input id="uc116-validation" type="text" maxlength="36"></label>
<button type="button" id="uc116-preview">Previsualitzar metadades</button>
<p id="uc116-preview-status" role="status"></p>
<button type="button" id="uc116-download" disabled>Descarregar document privat</button>
</section>
<section id="uc116-review" hidden><h2>Resolució manual</h2>
<label>Decisió<select id="uc116-decision"><option value="APPROVED">Aprovar</option><option value="REJECTED">Denegar</option></select></label>
<label><input type="checkbox" id="uc116-reviewed"> He obert i revisat la prova del cas i confirmo la decisió.</label>
<button id="uc116-resolve" type="button">Registrar decisió</button>
<p id="uc116-decision-status" role="status"></p></section>
<p>Després de registrar-la, la decisió pot quedar pendent de projecció comercial a WEB. Una denegació conserva la matrícula i s'aplica la tarifa corresponent, sense exigir una nova acceptació de preu. La validació no genera cap cobrament automàtic.</p>
</main><script defer src="/js/uc116-secretaria.js"></script></body></html>

