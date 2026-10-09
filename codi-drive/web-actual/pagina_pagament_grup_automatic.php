<?php
require_once __DIR__ . '/inc/BrowserTokenExchangeAuthorization.php';
require_once __DIR__ . '/inc/GroupedPaymentLegacyCompatibility.php';
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: frame-ancestors 'none'");
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow, noarchive');

$groupedPaymentCookie = 'grouped_payment_access';
$groupedPaymentCookiePath = '/ajax/mostrar_pagina_pagament_grup_automatic.php';
$groupedLegacyPaymentCookie = 'grouped_payment_legacy_access';
$groupedLegacyPaymentCookiePath = '/ajax/mostrar_pagina_pagament_grup_automatic.php';

$clearGroupedPaymentCookie = static function () use (
    $groupedPaymentCookie,
    $groupedPaymentCookiePath
) {
    setcookie($groupedPaymentCookie, '', [
        'expires' => time() - 3600,
        'path' => $groupedPaymentCookiePath,
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
};

$clearGroupedLegacyPaymentCookie = static function () use (
    $groupedLegacyPaymentCookie,
    $groupedLegacyPaymentCookiePath
) {
    setcookie($groupedLegacyPaymentCookie, '', [
        'expires' => time() - 3600,
        'path' => $groupedLegacyPaymentCookiePath,
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
};

$setGroupedPaymentCookie = static function ($token) use (
    $groupedPaymentCookie,
    $groupedPaymentCookiePath,
    $clearGroupedLegacyPaymentCookie
) {
    $clearGroupedLegacyPaymentCookie();
    setcookie($groupedPaymentCookie, $token, [
        'expires' => time() + 86400,
        'path' => $groupedPaymentCookiePath,
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
};

$setGroupedLegacyPaymentCookie = static function ($token) use (
    $groupedLegacyPaymentCookie,
    $groupedLegacyPaymentCookiePath,
    $clearGroupedPaymentCookie
) {
    $clearGroupedPaymentCookie();
    setcookie($groupedLegacyPaymentCookie, $token, [
        'expires' => time() + 3600,
        'path' => $groupedLegacyPaymentCookiePath,
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
};

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
    try {
        BrowserTokenExchangeAuthorization::assertAllowedFormPost();
    }
    catch (RuntimeException $authorizationException) {
        $statusCode = $authorizationException->getCode();
        http_response_code(
            is_int($statusCode) && $statusCode >= 400 && $statusCode <= 599
                ? $statusCode
                : 403
        );
        exit;
    }
    $postedToken = trim((string) ($_POST['paymentToken'] ?? ''));
    if (strlen($postedToken) <= 2048
        && preg_match('/^gp2\.[A-Za-z0-9_-]+$/D', $postedToken) === 1
    ) {
        $setGroupedPaymentCookie($postedToken);
        header('Location: https://www.prisma.cat/pagaments/', true, 303);
        exit;
    }

    http_response_code(400);
}
else {
    // Captura qualsevol token al path abans de carregar analytics/scripts.
    // gp2 es migra a la cookie principal. El format legacy només es converteix
    // a cookie HttpOnly temporal si la finestra de compatibilitat és vigent.
    $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if (is_string($requestPath)
        && preg_match(
            '#^/pagaments/(gp2\\.[A-Za-z0-9_-]+)/?$#D',
            $requestPath,
            $pathMatch
        ) === 1
    ) {
        $setGroupedPaymentCookie($pathMatch[1]);
        header('Location: https://www.prisma.cat/pagaments/', true, 303);
        exit;
    }

    $legacyPrefix = '/pagaments/';
    if (is_string($requestPath)
        && str_starts_with($requestPath, $legacyPrefix)
        && strlen($requestPath) > strlen($legacyPrefix)
    ) {
        $legacyToken = rawurldecode(substr($requestPath, strlen($legacyPrefix)));
        if (strlen($legacyToken) <= 2048
            && preg_match('#^[A-Za-z0-9+/=]+$#D', $legacyToken) === 1
            && GroupedPaymentLegacyCompatibility::isTokenAllowed($legacyToken)
        ) {
            $setGroupedLegacyPaymentCookie($legacyToken);
        }
        else {
            // Un enllaç legacy invàlid/caducat no pot reutilitzar una cookie
            // segura anterior i acabar mostrant un altre IDPAG.
            $clearGroupedPaymentCookie();
            $clearGroupedLegacyPaymentCookie();
        }

        // La URL amb bearer no es renderitza, fins i tot després del cutoff.
        header('Location: https://www.prisma.cat/pagaments/', true, 303);
        exit;
    }
}
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
		<script>
		(function groupedPaymentFragmentMigration() {
			if (!window.location.hash || window.location.hash.length <= 1) return;
			var token = '';
			try {
				token = decodeURIComponent(window.location.hash.substring(1));
			}
			catch (e) {
				token = '';
			}
			if (!/^gp2\.[A-Za-z0-9_-]+$/.test(token)) {
				window.history.replaceState(null, document.title, window.location.pathname);
				return;
			}
			window.history.replaceState(null, document.title, '/pagaments/');
			var form = document.createElement('form');
			form.method = 'POST';
			form.action = 'https://www.prisma.cat/pagaments/';
			var input = document.createElement('input');
			input.type = 'hidden';
			input.name = 'paymentToken';
			input.value = token;
			form.appendChild(input);
			document.documentElement.appendChild(form);
			form.submit();
		})();
		</script>
		<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  if ( !localStorage.getItem("acceptCookies") ) {
    console.log('consent default');
    gtag('consent', 'default', {
      'ad_storage': 'denied',
      'ad_user_data': 'denied',
      'ad_personalization': 'denied',
      'analytics_storage': 'denied'
    });
  }
	else {
		console.log('consent');
		gtag('consent', 'default', {
      'ad_storage': 'granted',
      'ad_user_data': 'granted',
      'ad_personalization': 'granted',
      'analytics_storage': 'granted'
    });
	}
</script>
<script async src="https://www.googletagmanager.com/gtag/js?id=G-DD77YFRVS0"></script>
<script>
  gtag('js', new Date());
  gtag('config', 'G-DD77YFRVS0', {'send_page_view': false});
  gtag('config', 'AW-10936157157', {'send_page_view': false});

  function consentGrantedAdStorage() {
    console.log('consentGrantedAdStorage');
    gtag('consent', 'update', {
      'ad_storage': 'granted'
    });
  }
  function consentGrantedAdUserData() {
    console.log('consentGrantedAdUserData');
    gtag('consent', 'update', {
      'ad_user_data': 'granted'
    });
  }
  function consentGrantedAdPersonalization() {
    console.log('consentGrantedAdPersonalization');
    gtag('consent', 'update', {
      'ad_personalization': 'granted'
    });
  }
  function consentGrantedAnalyticsStorage() {
    console.log('consentGrantedAnalyticsStorage');
    gtag('consent', 'update', {
      'analytics_storage': 'granted'
    });
  }
</script>
		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php include("./inc/buscarMetaTags.php");flush();?>
		<link rel='stylesheet' href='https://www.prisma.cat/css1619773569/estructura.min.css?ver=5.0' />
		<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
	</head>
	<body class="index">
		<header></header>

		<div id='cnt-pagament-inscripcio' class="prisma-container container separacio-peu" role="main"></div>
		<footer class="prisma-footer"></footer>
		<script async>
			var headerCSS = "<link rel='stylesheet' href='https://www.prisma.cat/css1619773569/header.min.css?ver=5.2' />";
			if(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
				headerCSS += "<link rel='stylesheet' href='https://www.prisma.cat/css1619773569/header_mbl.min.css?ver=5.0' />";
			}
			else {
				headerCSS += "<link rel='stylesheet' media='screen and (min-width: 769px)' href='https://www.prisma.cat/css1619773569/header_wind.min.css?ver=5.0' />";
				headerCSS += "<link rel='stylesheet' media='screen and (max-width: 768px)' href='https://www.prisma.cat/css1619773569/header_mbl.min.css?ver=5.0' />";
			}
			var footerCSS = "<link rel='stylesheet' href='https://www.prisma.cat/css1619773569/footer.min.css?ver=6.1' />";
			$('head').append(headerCSS);
			$('head').append(footerCSS);
		</script>
		<link rel='stylesheet' href='https://www.prisma.cat/css1619773569/pagamentGrup.min.css?ver=5.0' />
		<script async src="https://www.prisma.cat/js1619773569/mostrarPagamentGrupAutomatic.min.js?ver=6.3"></script>
		<script async src="https://www.prisma.cat/js1619773569/lazysizes.min.js?ver=1.0"></script>
		<script async src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>
	</body>
</html>
