<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow, noarchive');
require_once PrismaWebLayout::path('inc/PayBrowserAccess.php');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
require_once PrismaWebLayout::path('inc/Uc107ConfirmationTokenV2.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('PagamentCursAutomatic.php');

$stage = 'WEB_DB_CONNECT';
try {
	$connexio = new ConnexioBBDDSTMT('READ_ONLY');
	$connexio->connectarBD();

    $stage = 'CONFIRMATION_KEY';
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
    $stage = 'TOKEN_DECODE';
    $confirmationToken = PayBrowserAccess::token('mostrar_confirmacio_inscripcio_automatic.php');
    $originalId = Uc107ConfirmationTokenV2::decode($confirmationToken, (string)$keyEncr, 'COURSE');

    $stage = 'ENROLLMENT_LOOKUP';
	$cnsInsc = "SELECT IDPAG FROM inscripcions WHERE ID=? LIMIT 2";
	$stmt=$connexio->prepare($cnsInsc);
	if ($stmt === false || !$stmt->bind_param('i', $originalId)
        || !$stmt->execute() || !$stmt->store_result()
        || $stmt->num_rows !== 1 || !$stmt->bind_result($idPag)
        || $stmt->fetch() !== true) {
        throw new RuntimeException('UC107_COURSE_CONFIRMATION_UNAVAILABLE', 503);
    }
	$connexio->closeStmt();
    // A bookmarked confirmation URL cannot create this grant; it must have
    // arrived via the fresh enrollment POST and its PAY-host-only session.
    $stage = 'FRESH_PROOF';
    $GLOBALS['prisma_fresh_confirmation_proof'] =
        class_exists(\Prisma\Sif\Service\FreshConfirmationSession::class)
        ? \Prisma\Sif\Service\FreshConfirmationSession::confirmationProof(
            'CURS', (int)$idPag, (int)$originalId, $confirmationToken
        ) : null;
    $stage = 'PAYMENT_RENDER';
    $pagamentInscripcio= new PagamentCursAutomatic($idPag, $originalId);
    $mostrar = $pagamentInscripcio->mostrarPaginaConfirmacio();

	$connexio->desconectarBD();
	echo $mostrar;
}
catch(Throwable $e) {
    // Match the payment 1501 trace: no URL, token, SQL, credential or PII.
    $known = ['WEB_DATABASE_CONFIGURATION_INVALID', 'WEB_READ_ONLY_CONNECTION_UNAVAILABLE',
        'WEB_READ_ONLY_SQL_BLOCKED', 'UC107_COURSE_CONFIRMATION_UNAVAILABLE',
        'UC107_COURSE_CONFIRMATION_ENROLLMENT_INVALID', 'UC107_CONFIRMATION_INVALID',
        'UC107_SECURE_CONFIRMATION_REQUIRED', 'UC107_CONFIRMATION_KEY_REQUIRED'];
    $reason = in_array($e->getMessage(), $known, true) ? $e->getMessage() : 'UNCLASSIFIED';
    if ($e->getMessage() === 'Legacy economic or unqualified SQL blocked; use the authorized SIF operation') {
        $reason = 'WEB_WRITER_GUARD_BLOCKED';
    }
    error_log(sprintf('PAY_CONFIRMATION_1401 stage=%s reason=%s class=%s code=%d source=%s:%d',
        $stage, $reason, get_debug_type($e), (int)$e->getCode(), basename($e->getFile()), $e->getLine()));
    // V1 CBC tokens cannot authenticate their IV: deny rather than reveal a
    // different enrollment selected by a modified IV. No token or ID is logged.
    $status = (int) $e->getCode();
    http_response_code($status === 404 ? 404 : ($status === 400 ? 400 : 503));
	if (isset($connexio) && is_object($connexio)) {
		try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
	}
    if ($e instanceof RuntimeException && in_array($e->getMessage(), [
        'UC107_COURSE_CONFIRMATION_UNAVAILABLE',
        'UC107_COURSE_CONFIRMATION_ENROLLMENT_INVALID',
    ], true)) {
        // Academic read denial must not invoke the legacy SMTP/log renderer.
        http_response_code(503);
        echo "<p>No s'ha pogut recuperar la confirmació. Conserva aquesta pestanya i contacta amb Secretaria.</p>";
        return;
    }

	if ($e->getCode()==404)
		echo mostrarPagina404();
	else
		echo missatgeError('1401');
}

?>
