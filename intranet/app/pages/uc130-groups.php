<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'");
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit;
}
try {
    require_once dirname(__DIR__, 2) . '/uc130/HttpBootstrap.php';
    $context = Uc130HttpBootstrap::pageContext();
    $config = [
        'api_url' => (string) ($context['api_url'] ?? 'ajax/uc130/groups.php'),
        'csrf_token' => (string) ($context['csrf_token'] ?? ''),
        'uc107_url' => $context['uc107_url'] ?? null,
    ];
    if ($config['csrf_token'] === '') throw new RuntimeException('UC130_SESSION_UNAVAILABLE', 503);
} catch (Throwable $error) {
    $status = in_array((int) $error->getCode(), [401, 403, 503], true) ? (int) $error->getCode() : 503;
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>Grups comercials</title><main><h1>Grups comercials</h1><p>'
        . ($status === 401 ? 'Cal iniciar sessió per accedir a aquest apartat.'
            : ($status === 403 ? 'No tens permís per accedir a aquest apartat.' : 'El servei de grups no està disponible. Torna-ho a provar més tard.'))
        . '</p><a href="./">Tornar a la intranet</a></main></html>';
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Grups comercials · Intranet</title>
    <link rel="stylesheet" href="/css/uc130-groups.css">
    <script type="application/json" id="uc130-config"><?= json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <script src="/js/uc130-groups.js" defer></script>
<?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body>
<a class="skip" href="#uc130-view">Saltar al contingut</a>
<header class="app-header">
    <a href="./" class="back-link">Intranet</a>
    <div><p class="eyebrow">Secretaria i Gestió</p><h1>Grups comercials</h1></div>
    <span class="actor"><?= htmlspecialchars((string) ($context['actor_label'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
</header>
<main id="uc130-app">
    <nav id="uc130-nav" aria-label="Gestió de grups comercials"></nav>
    <div id="uc130-notice" role="status" aria-live="polite" tabindex="-1" hidden></div>
    <div id="uc130-view" tabindex="-1"><p>Carregant els grups…</p></div>
    <noscript><p class="notice danger">Cal habilitar JavaScript per gestionar els esborranys de grup.</p></noscript>
</main>
<dialog id="uc130-confirm-dialog" aria-labelledby="uc130-confirm-title">
    <form method="dialog"><h2 id="uc130-confirm-title">Confirmar membres i preus</h2>
        <div id="uc130-confirm-summary"></div>
        <p>Aquesta confirmació publica conjuntament la composició comercial i els imports de la proposta. Retirar una persona del grup no dóna de baixa la seva matrícula acadèmica.</p>
        <p>Els preus pactats indicats a la proposta se substituiran només amb aquesta confirmació expressa.</p>
        <div class="actions"><button value="cancel">Tornar a revisar</button><button class="primary" id="uc130-confirm-submit" value="confirm">Confirmar conjuntament</button></div>
    </form>
</dialog>
</body>
</html>
