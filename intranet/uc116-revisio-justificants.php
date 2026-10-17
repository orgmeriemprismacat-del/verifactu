<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; script-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");

try {
    require_once __DIR__ . '/UC116SecretaryAccess.php';
    UC116SecretaryAccess::assertEnabled();
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {
        throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    }
    require __DIR__ . '/inc/comprovarSessio.php';
    [$actor]=UC116SecretaryAccess::actor((bool)($configOk??false));
    $csrf=UC116SecretaryAccess::csrf();
    $scope=hash('sha256',$actor);
} catch(Throwable $error) {
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,405,503],true)?$code:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Revisió de justificants no disponible o no autoritzada.';
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-uc116" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
<title>Secretaria · Justificants de descompte</title>
<style>
:root{font-family:system-ui,sans-serif;color-scheme:light}body{max-width:790px;margin:2rem auto;padding:0 1rem;line-height:1.5}
section{border:1px solid #999;border-radius:.5rem;padding:1rem;margin:1rem 0}
button,select,input{font:inherit;padding:.55rem;margin:.25rem}button{cursor:pointer}button:disabled{cursor:not-allowed;opacity:.5}
label{display:block;margin:.8rem 0 .25rem}output{display:block;white-space:pre-wrap;min-height:1.6rem}
.error{color:#961c1c}small{color:#444}#uc116-cases button{display:block;text-align:left}
</style>
</head>
<body data-uc116-actor="<?= htmlspecialchars($scope, ENT_QUOTES, 'UTF-8') ?>">
<main>
<h1>Revisió manual de justificants</h1>
<p>Descomptes documentals 5–8. La decisió no equival a aplicar el preu ni a enviar un avís o cobrar.</p>
<section>
<h2>Expedients pendents autoritzats</h2>
<button type="button" id="uc116-list">Actualitzar</button>
<button type="button" id="uc116-next" hidden>Següents</button>
<div id="uc116-cases"></div>
<output id="uc116-list-status" role="status" aria-live="polite"></output>
</section>
<section>
<form id="uc116-lookup">
<label for="uc116-id">Identificador de matrícula WEB</label>
<input id="uc116-id" type="number" min="1" step="1" inputmode="numeric" required>
<button type="submit">Consultar</button>
</form>
<output id="uc116-status" role="status" aria-live="polite"></output>
</section>
<section id="uc116-review" hidden>
<h2>Revisió del document</h2>
<p id="uc116-metadata"></p>
<button type="button" id="uc116-download">Descarregar justificant privat</button>
<label for="uc116-decision">Resultat de la revisió manual</label>
<select id="uc116-decision"><option value="APPROVED">Aprovar el dret</option><option value="REJECTED">Denegar el dret</option></select>
<label><input type="checkbox" id="uc116-reviewed"> Confirmo que he inspeccionat la prova i que aquesta decisió correspon a l'expedient consultat.</label>
<button type="button" id="uc116-submit">Registrar decisió</button>
<output id="uc116-decision-status" role="status" aria-live="polite"></output>
<small>Les causes personals i els justificants no s'envien per correu. Una denegació conserva la matrícula i necessita una oferta de pagament posterior acceptada per la persona.</small>
</section>
</main>
<script defer src="js/uc116-secretaria.js"></script>
</body>
</html>