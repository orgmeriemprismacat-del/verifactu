<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
try {
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryProofAccess.php';
    UC090SecretaryProofAccess::assertEnabled();
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {
        throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    UC090SecretaryProofAccess::actor((bool)($configOk??false));
    $csrf=UC090SecretaryProofAccess::csrf();
} catch(Throwable $e) {
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,405,503],true)?$status:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'El justificant postcobrament UC-090 no està disponible.';
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="uc090-proof-csrf" content="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>">
<title>Secretaria · Justificant de descompte postcobrament</title><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body><main>
<h1>Justificant privat del descompte posterior al pagament</h1>
<p>Només personal autoritzat per expedient. Pujar i adjuntar un fitxer no n'aprova l'elegibilitat, no rectifica la factura ni executa devolucions o saldos.</p>
<section>
<h2>Expedient</h2>
<p><label for="uc090-proof-request">UUID de la sol·licitud</label>
<input id="uc090-proof-request" type="text" maxlength="36" spellcheck="false" required></p>
<p><label for="uc090-proof-upload-id">UUID estable d'aquesta pujada (manteniu-lo en un reintent)</label>
<input id="uc090-proof-upload-id" type="text" maxlength="36" spellcheck="false"></p>
<p><label for="uc090-proof-file">Document privat (PDF, PNG o JPEG; màxim 2 MiB)</label>
<input id="uc090-proof-file" type="file" accept="application/pdf,image/png,image/jpeg" required></p>
<button type="button" id="uc090-proof-upload">Desar document privat</button>
<button type="button" id="uc090-proof-attach">Vincular document a la matrícula</button>
</section>
<section>
<h2>Revisió humana del document</h2>
<button type="button" id="uc090-proof-preview">Comprovar document vinculat</button>
<p id="uc090-proof-fingerprint" aria-live="polite"></p>
<button type="button" id="uc090-proof-download">Obrir una còpia privada per revisar</button>
<p>Cal consultar el document exacte abans d'acceptar la revisió. La custòdia privada no es publica al web.</p>
<p><label for="uc090-proof-reason">Codi de motiu de la revisió</label>
<input id="uc090-proof-reason" type="text" value="DOCUMENT_CONFIRMED" pattern="[A-Z][A-Z0-9_.:-]{2,79}" maxlength="80" required></p>
<p><label><input type="checkbox" id="uc090-proof-eligibility"> He comprovat que es compleixen els requisits d'elegibilitat.</label></p>
<p><label><input type="checkbox" id="uc090-proof-retroactivity"> He comprovat la vigència i la retroactivitat de la norma.</label></p>
<p><label><input type="checkbox" id="uc090-proof-subject"> He comprovat que el justificant correspon a la persona beneficiària i a la matrícula.</label></p>
<button type="button" id="uc090-proof-review" disabled>Registrar revisió documental</button>
</section>
<p id="uc090-proof-status" role="status" aria-live="polite"></p>
<p>Després de la revisió cal registrar separadament la concessió comercial, la classificació fiscal i, si hi ha un superàvit real, demanar la decisió al pagador legítim.</p>
</main><script defer src="/js/uc090-justificant.js"></script></body></html>
