<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PayBrowserAccess.php');
require_once PrismaWebLayout::path('inc/GiftRedemptionConfirmationToken.php');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('PagamentRegal.php');

try {
	$encr = PayBrowserAccess::token('mostrar_confirmacio_bescanvia.php');

	$connexio = new ConnexioBBDDSTMT();
	$connexio->connectarBD();

	$mostrar = '';
	$original_id = GiftRedemptionConfirmationToken::parse($encr);
	if ($original_id > 0) {
		$cnsInsc = "SELECT 1 FROM regal WHERE USAT=?";
		$stmt=$connexio->prepare($cnsInsc);
		$stmt->bind_param("s", $original_id);
		$stmt->execute();
		$stmt->store_result();
		if ( $stmt->num_rows() > 0 ) {
			$stmt->bind_result($giftExists);
			$stmt->fetch();
			$connexio->closeStmt();
			$cnsInsc = "SELECT CORREU FROM inscripcions WHERE ID=?";
			$stmt=$connexio->prepare($cnsInsc);
			$stmt->bind_param("s", $original_id);
			$stmt->execute();
			$stmt->store_result();
			$stmt->bind_result($email);
			$stmt->fetch();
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
				Acabes de bescanviar el teu regal.") . ("
			</p>
			<p>
				Consulta la <span class='font-weight-bold'>safata d'entrada o el
				correu brossa (<em>spam</em>)</span> de l'adreça
				<span class='email font-weight-bold'>que has indicat</span> per
				comprovar que has rebut el missatge de confirmació que se t'ha enviat.
			</p>
			<p>
				Si la inscripció no s'ha realitzat correctament, contacta amb nosaltres al
			 	telèfon <span class='font-weight-bold'>972 21 75 65</span> o
				a través del
				<a class='font-weight-bold' href='" . PrismaPayUrls::webBase() . "/contacte'
				title='Contacta amb PrisMa'>formulari de contacte</a>.
			</p>
			<p>
				Gràcies per confiar en PrisMa.
			</p>");


		}
		$connexio->closeStmt();
   }
	else {
		$mostrar = missatgeError('1701');
	}

	$connexio->desconectarBD();
	if ($mostrar === '') { http_response_code(400); echo 'Aquest enllaç no és vàlid o ha caducat.'; exit; }
	echo $mostrar;
}
catch(Throwable $e) {
    if (isset($connexio) && is_object($connexio)) {
        try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
    }
    http_response_code($e->getCode() === 503 ? 503 : 400);
    echo 'Aquest enllaç no és vàlid o ha caducat.';
}

?>
