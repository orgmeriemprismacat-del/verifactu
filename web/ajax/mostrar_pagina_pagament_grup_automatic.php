<?php
// Legacy includes may emit trailing whitespace after ?>. Buffer their output
// so a rejected gp2/V1 token can still return HTTP 400 with output_buffering=0.
ob_start();
require_once __DIR__ . '/../inc/PayBrowserAccess.php';
require_once __DIR__ . '/../inc/LegacyPaymentToken.php';
require_once __DIR__ . '/../inc/GroupedPaymentAccessToken.php';
require_once __DIR__ . '/../inc/GroupedPaymentTokenPolicy.php';
require_once __DIR__ . '/../inc/GroupedPaymentLegacyCompatibility.php';

include("../ConnexioBBDD_PreparedStatment.php");
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");
include("../Text.php");
include("../Numero.php");
include("../Edicio.php");
include("../PagamentGrupAutomatic.php");

try {
	$encr = PayBrowserAccess::token('mostrar_pagina_pagament_grup_automatic.php');

	$connexio = new ConnexioBBDDSTMT();
	$connexio->connectarBD();

	$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
	$stmt=$connexio->prepare($cnsParam);
	$stmt->bind_param("s", $tipusParam);
	$tipusParam = 'keyEncriptar';
	$stmt->execute();
	$stmt->bind_result($keyEncr);
	$stmt->fetch();
	$connexio->closeStmt();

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
    if ($e->getCode() === 404) echo mostrarPagina404();
    else echo missatgeError('1501');
}

ob_end_flush();
?>
