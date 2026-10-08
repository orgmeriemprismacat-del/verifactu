<?php
require_once __DIR__ . '/inc/BrowserTokenExchangeAuthorization.php';
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: frame-ancestors 'none'");
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow, noarchive');

$groupedPaymentCookie = 'grouped_confirmation_access';
$groupedPaymentCookiePath = '/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php';

$clearPackConfirmationCookie = static function () {
    setcookie('uc015_pack_confirmation', '', [
        'expires' => time() - 3600,
        'path' => '/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
};

$setGroupedPaymentCookie = static function ($token) use (
    $groupedPaymentCookie,
    $groupedPaymentCookiePath,
    $clearPackConfirmationCookie
) {
    $clearPackConfirmationCookie();
    setcookie($groupedPaymentCookie, $token, [
        'expires' => time() + 86400,
        'path' => $groupedPaymentCookiePath,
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
    $postedToken = trim((string) ($_POST['groupedPaymentToken'] ?? ''));
    if (strlen($postedToken) <= 2048
        && preg_match('/^gp2\.[A-Za-z0-9_-]+$/D', $postedToken) === 1
    ) {
        $setGroupedPaymentCookie($postedToken);
        header('Location: https://www.prisma.cat/descompte-curs-grup/confirmacio/', true, 303);
        exit;
    }

    http_response_code(400);
}
else {
    $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if (is_string($requestPath)
        && preg_match(
            '#^/descompte-curs-grup/confirmacio/(gp2\.[A-Za-z0-9_-]+)/?$#D',
            $requestPath,
            $pathMatch
        ) === 1
    ) {
        $setGroupedPaymentCookie($pathMatch[1]);
        header('Location: https://www.prisma.cat/descompte-curs-grup/confirmacio/', true, 303);
        exit;
    }
}
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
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

		<div id='cnt-pagament-grup' class="prisma-container container separacio-peu" role="main"></div>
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
		<script async src="https://www.prisma.cat/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js?ver=2.4"></script>
		<script async src="https://www.prisma.cat/js1619773569/lazysizes.min.js?ver=1.0"></script>
		<script async src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>
	</body>
</html>
