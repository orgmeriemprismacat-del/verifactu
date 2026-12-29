<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow, noarchive');
require_once PrismaWebLayout::path('inc/PayBrowserAccess.php');
require_once PrismaWebLayout::path('inc/Uc107ConfirmationTokenV2.php');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('PagamentTallerAutomatic.php');

try {
	$encr = PayBrowserAccess::token('mostrar_confirmacio_taller_automatic.php');

	$connexio = new ConnexioBBDDSTMT('READ_ONLY');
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
	// Autenticar abans de desxifrar: rebutjar base64, MAC i ID invalids.
	$original_id = Uc107ConfirmationTokenV2::decode($encr, (string) $keyEncr, 'TALLER');
if ($original_id > 0) {
		$cnsInsc = "SELECT IDPAG FROM inscripcions WHERE ID=? LIMIT 2";
		$stmt=$connexio->prepare($cnsInsc);
		if ($stmt === false || !$stmt->bind_param('i', $original_id)
            || !$stmt->execute() || !$stmt->store_result()
            || $stmt->num_rows !== 1 || !$stmt->bind_result($idPag)
            || $stmt->fetch() !== true) {
            throw new RuntimeException('UC107_TALLER_CONFIRMATION_UNAVAILABLE', 503);
        }
		$connexio->closeStmt();
        // Only a session exchanged from a newly committed enrollment may
        // carry the short-lived proof into this confirmation checkout.
        $GLOBALS['prisma_fresh_confirmation_proof'] =
            class_exists(\Prisma\Sif\Service\FreshConfirmationSession::class)
                ? \Prisma\Sif\Service\FreshConfirmationSession::confirmationProof(
                    'TALLER', (int)$idPag, (int)$original_id, $encr
                ) : null;
        $pagamentInscripcio= new PagamentTallerAutomatic($idPag, $original_id);
        $mostrar = $pagamentInscripcio->mostrarPaginaConfirmacio();
   }
	else {
		$mostrar = missatgeError('1401');
	}

	$connexio->desconectarBD();

	echo $mostrar;
}
catch(Throwable $e) {
    // V1 CBC tokens cannot authenticate their IV: deny rather than reveal a
    // different enrollment selected by a modified IV. No token or ID is logged.
    $status = (int) $e->getCode();
    http_response_code($status === 404 ? 404 : ($status === 400 ? 400 : 503));
    if (isset($connexio) && is_object($connexio)) {
        try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
    }
    if ($e instanceof RuntimeException && in_array($e->getMessage(), [
        'UC107_TALLER_CONFIRMATION_UNAVAILABLE',
        'UC107_TALLER_CONFIRMATION_ENROLLMENT_INVALID',
    ], true)) {
        // Academic read denial must not invoke the legacy SMTP/log renderer.
        http_response_code(503);
        echo "<p>No s'ha pogut recuperar la confirmació. Conserva aquesta pestanya i contacta amb Secretaria.</p>";
        return;
    }
    if ($e->getCode() === 404) echo mostrarPagina404();
    else echo missatgeError('1401');
}

?>
