<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PayBrowserAccess.php');
require_once PrismaWebLayout::path('inc/GiftRedemptionConfirmationToken.php');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit;
}

try {
    $encr = PayBrowserAccess::token('mostrar_confirmacio_bescanvia.php');
    // Authenticate before connecting to WEB, including for expired tokens.
    $original_id = GiftRedemptionConfirmationToken::parse($encr);
} catch (Throwable $e) {
    if ($e->getCode() === 400) {
        try {
            PayBrowserAccess::finishGiftConfirmationView();
        } catch (Throwable $ignored) {
            http_response_code(503);
            exit('La confirmació no està disponible temporalment.');
        }
        http_response_code(400);
        exit('Aquest enllaç no és vàlid o ha caducat.');
    }
    http_response_code(503);
    exit('La confirmació no està disponible temporalment.');
}

try {
    $connexio = new ConnexioBBDDSTMT();
    $connexio->connectarBD();
    // A linked provisional row is contradictory, never a confirmation.
    $stmt = $connexio->prepare("SELECT 1 FROM regal r INNER JOIN inscripcions i ON i.ID=r.USAT
        WHERE r.USAT=? AND i.pag_observacions=r.CODI AND i.OBSERVACIONS LIKE '%CURS REGAL%' LIMIT 1");
    if (!$stmt || !$stmt->bind_param('i', $original_id) || !$stmt->execute() || !$stmt->store_result()) {
        throw new RuntimeException('GIFT_CONFIRMATION_UNAVAILABLE', 503);
    }
    $confirmed = $stmt->num_rows() === 1;
    $connexio->closeStmt();
    $connexio->desconectarBD();
    unset($connexio);
    if (!$confirmed) {
        PayBrowserAccess::finishGiftConfirmationView();
        http_response_code(400);
        exit('Aquest enllaç no és vàlid o ha caducat.');
    }
    $mostrar = '';
			$mostrar .= ("
			<h1 class='mb-4'>Confirmació de la inscripció</h1>
			<div class='info-banner mb-4 pt-3'>
				<picture>
					<source type='image/webp' class='w-100 border-radius-2 banner-img'
						data-srcset='" . PrismaPayUrls::webBase() . "/img/portades/bescanvia-curs.webp'
						alt='Bescanvia la targeta regal!' 
						srcset='" . PrismaPayUrls::webBase() . "/img/portades/bescanvia-curs.webp'>
					<source type='image/jpeg' class='w-100 border-radius-2 banner-img'
						data-srcset='" . PrismaPayUrls::webBase() . "/img/portades/bescanvia-curs.jpg'
						alt='Bescanvia la targeta regal!'
						srcset='" . PrismaPayUrls::webBase() . "/img/portades/bescanvia-curs.jpg'>
					<img role='img' class='w-100 border-radius-2 banner-img lazyloaded'
					 	data-src='" . PrismaPayUrls::webBase() . "/img/portades/bescanvia-curs.jpg'
						alt='Bescanvia la targeta regal!'
						src='" . PrismaPayUrls::webBase() . "/img/portades/bescanvia-curs.jpg'>
				</picture>
			</div>
			<p>
				Acabes de bescanviar el teu regal.
			</p>
			<p>
				Consulta la <span class='font-weight-bold'>safata d'entrada o el
				correu brossa (<em>spam</em>)</span> de l'adreça
				<span class='email font-weight-bold'>que has indicat</span> per
				comprovar si has rebut el missatge de confirmació. Si encara no ha arribat, no cal repetir el bescanvi.
			</p>
			<p>
				Si necessites recuperar la confirmació o no reps el correu, contacta amb nosaltres al
			 	telèfon <span class='font-weight-bold'>972 21 75 65</span> o
				a través del
				<a class='font-weight-bold' href='" . PrismaPayUrls::webBase() . "/contacte'
				title='Contacta amb PrisMa'>formulari de contacte</a>.
			</p>
			<p>
				Gràcies per confiar en PrisMa.
			</p>");
    // Successful render consumes only this view. A temporary failure keeps the
    // existing cookie; neither its expiry nor the authenticated token is renewed.
    PayBrowserAccess::finishGiftConfirmationView();
    echo $mostrar;
} catch (Throwable $e) {
    if (isset($connexio) && is_object($connexio)) {
        try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
    }
    error_log('UC018_CONFIRMATION_READ_UNAVAILABLE');
    http_response_code(503);
    echo 'La confirmació no està disponible temporalment.';
}
