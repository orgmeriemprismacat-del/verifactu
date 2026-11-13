<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow, noarchive');

$uc015ConfirmationCookie = 'uc015_pack_confirmation';
$uc015ConfirmationCookiePath = '/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php';

$rejectUc015Confirmation = static function (int $status = 400) use (
    $uc015ConfirmationCookie, $uc015ConfirmationCookiePath
): never {
    setcookie($uc015ConfirmationCookie, '', [
        'expires' => time() - 3600,
        'path' => $uc015ConfirmationCookiePath,
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Aquest enllaç de confirmació no és vàlid o ha caducat. Torna a obrir l\'enllaç original o contacta amb secretaria. No repeteixis el pagament.');
};

$setUc015ConfirmationCookie = static function ($token) use (
    $uc015ConfirmationCookie,
    $uc015ConfirmationCookiePath
) {
    return setcookie($uc015ConfirmationCookie, $token, [
        'expires' => time() + 86400,
        'path' => $uc015ConfirmationCookiePath,
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
};

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
    $posted = $_POST['confirmationToken'] ?? null;
    $postedToken = is_string($posted) ? trim($posted) : '';
    $payHost = (string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST);
    $allowedHosts = [$payHost];
    $allowedOrigins = [PrismaPayUrls::base()];
    try {
        $allowedHosts[] = (string) parse_url(PrismaPayUrls::webBase(), PHP_URL_HOST);
        $allowedOrigins[] = PrismaPayUrls::webBase();
    } catch (Throwable) {
        // TEST has no WEB origin; never fall back to production.
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if (!in_array($host, $allowedHosts, true)
        || !in_array($origin, $allowedOrigins, true)) {
        $rejectUc015Confirmation(403);
    }
    if (strlen($postedToken) <= 2048
        && preg_match('/^v2\.[A-Za-z0-9_-]+$/D', $postedToken) === 1
    ) {
        // In-flight forms from www transfer the token with a fresh POST.
        // Cookies set on www are not available to AJAX on pay.
        if (strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== parse_url(PrismaPayUrls::base(), PHP_URL_HOST)) {
            $action = htmlspecialchars(PrismaPayUrls::url('/packs/confirmacio/'), ENT_QUOTES, 'UTF-8');
            $token = htmlspecialchars($postedToken, ENT_QUOTES, 'UTF-8');
            echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>Confirmació</title>'
                . '<form id="pay-transfer" method="post" action="' . $action . '">'
                . '<input type="hidden" name="confirmationToken" value="' . $token . '">'
                . '<button type="submit">Continuar a la confirmació</button></form>'
                . '<script>document.getElementById("pay-transfer").submit();</script></html>';
            exit;
        }
        $setUc015ConfirmationCookie($postedToken);
        header('Location: /packs/confirmacio/', true, 303);
        exit;
    }
    else {
        $rejectUc015Confirmation();
    }
}
else {
    // Contracte original PrisMa: HASH en el path. Es captura abans
    // de renderitzar la pàgina i es conserva a la mateixa URL.
    $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $uc015PathTokenAccepted = false;
    if (is_string($requestPath)
        && preg_match(
            '#^/packs/confirmacio/(v2\.[A-Za-z0-9_-]+)/?$#D',
            $requestPath,
            $pathMatch
        ) === 1
    ) {
        if (strlen($pathMatch[1]) > 2048) $rejectUc015Confirmation();
        // Preserve the original shareable URL /packs/confirmacio/HASH.
        // The AJAX reader still verifies the v2 MAC, edition and 24h TTL.
        if (!$setUc015ConfirmationCookie($pathMatch[1])) {
            $rejectUc015Confirmation(503);
        }
        // No 303: the HASH is the path identity of this browser visit.
        $uc015PathTokenAccepted = true;
    }
    if (!$uc015PathTokenAccepted && is_string($requestPath)
        && str_starts_with($requestPath, '/packs/confirmacio/')
        && $requestPath !== '/packs/confirmacio/') {
        $rejectUc015Confirmation();
    }
}
?>
<!doctype html>
<html lang="ca">
<head>
<script src="/js1619773569/pay-browser-privacy.js?ver=1"></script>
<script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
    <script src="/js1619773569/prisma-pay.js?ver=2"></script>
	<script>
	(function uc015FragmentMigration() {
		if (!window.location.hash || window.location.hash.length <= 1) return;
		var token = '';
		try {
			token = decodeURIComponent(window.location.hash.substring(1));
		}
		catch (e) {
			token = '';
		}
		window.prismaPackTokenExchange = true;
		if (token.length > 2048 || !/^v2\.[A-Za-z0-9_-]+$/.test(token)) {
			token = ''; // Terminal POST rejection clears any previous cookie.
		}
		window.history.replaceState(null, document.title, '/packs/confirmacio/');
		var form = document.createElement('form');
		form.method = 'POST';
		form.action = PrismaPay.url('/packs/confirmacio/');
		var input = document.createElement('input');
		input.type = 'hidden';
		input.name = 'confirmationToken';
		input.value = token;
		form.appendChild(input);
		document.documentElement.appendChild(form);
		form.submit();
	})();
	</script>
	<meta name="robots" content="noindex,nofollow,noarchive">


   <meta charset="utf-8">
   <meta http-equiv="X-UA-Compatible" content="IE=edge">
   <meta name="viewport" content="width=device-width, initial-scale=1">
   <title>Confirmació de la inscripció PACK · PrisMa</title>
   <style>.url-no-mostrar{display:none}</style>
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=5.0' />
<link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/header.min.css?ver=5.2">
<link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/footer.min.css?ver=6.2-uc014-svg">
<style>
          .prisma-route-fallback-head{min-height:76px;padding:16px max(16px,calc((100% - 1140px)/2));display:flex;align-items:center;justify-content:space-between;gap:20px;background:#496baa;color:#fff}
          .prisma-route-fallback-head a{color:#fff;font-weight:700;text-decoration:none}
          .prisma-route-fallback-head img{display:block;width:139px;max-width:100%;height:auto}
          .prisma-route-fallback-head span{font-size:.95rem;font-weight:600;text-align:right}
          .prisma-route-fallback-foot{padding:23px 15px;text-align:center;background:#f7f8fa;color:#505c6c;font-size:.89rem}
          .prisma-route-fallback-foot a{color:#496baa;text-decoration:underline}
          @media(max-width:575px){.prisma-route-fallback-head{padding:16px;gap:12px}.prisma-route-fallback-head span{font-size:.8rem}}
</style>
   <script src="/js1619773569/jquery-3.5.1.min.js"></script>
</head>
<body class="index">
   <header><div class="prisma-route-fallback-head">
<a href="<?= htmlspecialchars(PrismaPayUrls::webBase(), ENT_QUOTES, 'UTF-8') ?>/" aria-label="PrisMa, anar al web"><img src="<?= htmlspecialchars(PrismaPayUrls::webBase(), ENT_QUOTES, 'UTF-8') ?>/img/logo-prisma-light.png" alt="PrisMa"></a>
<span>Confirmació de la inscripció PACK</span>
</div></header>

   <div id="cnt-pagament-grup" class="prisma-container container separacio-peu" role="main" aria-live="polite">Carregant les dades de confirmació del pack…</div>
   <footer class="prisma-footer"><div class="prisma-route-fallback-foot">PrisMa · <a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/avis-legal'), ENT_QUOTES, 'UTF-8') ?>">Avís legal</a> · <a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/politica-privacitat'), ENT_QUOTES, 'UTF-8') ?>">Privacitat</a> · <a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/contacte'), ENT_QUOTES, 'UTF-8') ?>">Contacte</a></div></footer>
   <script async>
      var headerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header.min.css?ver=5.2' />";
      if(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
         headerCSS += "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_mbl.min.css?ver=5.0' />";
      }
      else {
         headerCSS += "<link rel='stylesheet' media='screen and (min-width: 769px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_wind.min.css?ver=5.0' />";
         headerCSS += "<link rel='stylesheet' media='screen and (max-width: 768px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_mbl.min.css?ver=5.0' />";
      }
		var footerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/footer.min.css?ver=6.2-uc014-svg' />";
      $('head').append(headerCSS);
      $('head').append(footerCSS);
   </script>
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/pagamentGrup.min.css?ver=5.0-uc015-016-shell-20261113' />
   <script async src="/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js?ver=pay-privacy-1-web-flow-20261030-uc015-shell-20261113-idpag-20261113"></script>
   <script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/obrirTancar.min.js"></script>
   <script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js"></script>
   <script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
</body>
</html>
