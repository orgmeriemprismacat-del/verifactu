<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

// Legacy includes may emit trailing whitespace after a PHP closing tag.
// Buffer it so rejected gp2/V1 tokens still return HTTP 400 with buffering disabled.
ob_start();
require_once PrismaWebLayout::path('inc/PayBrowserAccess.php');
require_once PrismaWebLayout::path('inc/LegacyPaymentToken.php');
require_once PrismaWebLayout::path('inc/GroupedPaymentAccessToken.php');
require_once PrismaWebLayout::path('inc/GroupedPaymentTokenPolicy.php');
require_once PrismaWebLayout::path('inc/GroupedPaymentLegacyCompatibility.php');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Edicio.php');
include PrismaWebLayout::path('PagamentGrupAutomatic.php');

try {
	$encr = PayBrowserAccess::token('mostrar_pagina_pagament_grup_automatic.php');

	$connexio = new ConnexioBBDDSTMT();
	$connexio->connectarBD();

	// Two simultaneous active key rows are a server-side ambiguity, not a
	// customer token error. Read at most two and fail closed unless unique.
	$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2";
	$stmt=$connexio->prepare($cnsParam);
	$stmt->bind_param("s", $tipusParam);
	$tipusParam = 'keyEncriptar';
	$stmt->execute();
	$keyEncr = null;
	$stmt->bind_result($keyEncr);
	$keyFound = $stmt->fetch();
	$secondKeyRow = $keyFound === true ? $stmt->fetch() : null;
	$connexio->closeStmt();
	// A missing, empty or ambiguous active key is a PAY service failure.
	// mysqli_stmt::fetch() returns null only when there is no next row;
	// false indicates an error and must not be accepted as unique.
	if ($keyFound !== true || $secondKeyRow !== null
		|| !is_string($keyEncr) || trim($keyEncr) === '') {
		throw new RuntimeException('GROUPED_PAYMENT_KEY_UNAVAILABLE', 503);
	}

	$mostrar = '';
	// Token failures MUST be HTTP denials, not HTTP 200 error pages.
	// This wrapper contains only crypto/allowlist verification, never SQL effects.
	try {
		// gp2 covers IV, ciphertext and expiry before decrypting. The
		// historical V1 link stays readable while the opt-in cutover is OFF.
		// After cutover, V1 requires an explicit token SHA-256 allowlist + end date.
		if (str_starts_with($encr, GroupedPaymentAccessToken::PREFIX)) {
			$original_idInsc = GroupedPaymentAccessToken::decode($encr, (string) $keyEncr);
		} else {
			if (GroupedPaymentTokenPolicy::cutoverEnabled()
				&& !GroupedPaymentLegacyCompatibility::isTokenAllowed($encr)) {
				throw new RuntimeException('GROUPED_PAYMENT_LEGACY_LINK_REVIEW_REQUIRED', 400);
			}
			$original_idInsc = LegacyPaymentToken::decode($encr, (string) $keyEncr);
		}
	} catch (RuntimeException $tokenError) {
		http_response_code(400);
		throw $tokenError;
	}
if ($original_idInsc > 0) {
		$pagament = new PagamentGrupAutomatic($original_idInsc);
		$mostrar = $pagament->mostrar();
   }
	else {
		$mostrar = missatgeError('1501');
	}

	$connexio->desconectarBD();

	echo $mostrar;
}
catch(Throwable $e) {
    if (isset($connexio) && is_object($connexio)) {
        try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
    }
    // A DB/service error must never look like a successful AJAX checkout.
    // Preserve a 400 from the authenticated token guard; unknown failures
    // are temporarily unavailable, not proof of missing or paid debt.
    $status = http_response_code();
    if (!is_int($status) || $status < 400) {
        http_response_code($e->getCode() === 404 ? 404 : 503);
    }
    if ($e->getCode() === 404) echo mostrarPagina404();
    else echo missatgeError('1501');
}

ob_end_flush();
?>
