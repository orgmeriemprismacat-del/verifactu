<?php
// UC-111: secretary decision cutover.
// The legacy mutation is mail-free; the SIF projection/journal is awaited
// before reporting complete success. SMTP is deliberately decoupled.
include ('../../ConnexioIntranet.php');
include ('../../ConnexioWeb.php');
include ('../../LegacyConnexioWeb.php');
include ('../../LegacyNoviceDecisionWriter.php');
include ('../../NoviceSecretaryCutoverGuard.php');
include ('../../ConnexioMoodle.php');
include ('../../ConnexioMoodleAntic.php');
include ('../../Text.php');
include ('../../Date.php');
include ('../../Usuari.php');
include ('../../Intranet.php');
include ('../../inc/missatgesError.php');
include ('../../LegacyInvoiceMutationAuthorization.php');
include ('../../LegacyNoviceValidationLookup.php');
include ('../../SifAuthenticatedActor.php');
include ('../../SifInternalNovicePromotionClient.php');
include ('../../NoviceValidationRequestMemo.php');
session_start();

$usuariDeserialitzat = false;
$intranetDeserialitzada = false;

try {
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
		header('Allow: POST');
		http_response_code(405);
		throw new Exception('Error: mètode no permès.');
	}

	if (!isset($_SESSION['usuari'], $_SESSION['intranet'])) {
		http_response_code(401);
		throw new Exception('Error: sessió no vàlida.');
	}

	$_SESSION['usuari'] = unserialize($_SESSION['usuari']);
	$usuariDeserialitzat = true;
	$_SESSION['intranet'] = unserialize($_SESSION['intranet']);
	$intranetDeserialitzada = true;

	if (!is_object($_SESSION['usuari']) || !is_object($_SESSION['intranet'])) {
		http_response_code(401);
		throw new Exception('Error: sessió no vàlida.');
	}

	LegacyInvoiceMutationAuthorization::assertSameOrigin();

	$csrfSessio = (string) ($_SESSION['csrf_validar_descomptes'] ?? '');
	$csrfRebut = (string) ($_POST['csrfToken'] ?? '');
	if ($csrfSessio === '' || $csrfRebut === '' || !hash_equals($csrfSessio, $csrfRebut)) {
		http_response_code(403);
		throw new Exception('Error: token CSRF no vàlid.');
	}

	$rolsEdicio = (string) $_SESSION['intranet']->consultaRolsEdiicio('/alumnes/validar-descomptes/');
	if ($rolsEdicio === '' || !$_SESSION['usuari']->tePermisVisualitzacio($rolsEdicio)) {
		http_response_code(403);
		throw new Exception('Error: no tens permisos per validar docents novells.');
	}

	$idInscRaw = $_POST['idInsc'] ?? null;
	$verificatRaw = $_POST['verificat'] ?? null;
	$requestId = trim((string) ($_POST['requestId'] ?? ''));

	if (filter_var($idInscRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
		http_response_code(422);
		throw new Exception('Error: inscripció no vàlida.');
	}

	if (!in_array((string) $verificatRaw, ['0', '1'], true)) {
		http_response_code(422);
		throw new Exception('Error: decisió de validació no vàlida.');
	}

	if (
		$requestId === ''
		|| strlen($requestId) > 120
		|| preg_match('/^[A-Za-z0-9._:-]+$/D', $requestId) !== 1
	) {
		http_response_code(422);
		throw new Exception('Error: requestId no vàlid.');
	}

	if (!isset($_SESSION['validar_docent_novell_requests']) || !is_array($_SESSION['validar_docent_novell_requests'])) {
		$_SESSION['validar_docent_novell_requests'] = [];
	}

	$idInsc = (int) $idInscRaw;
	$verificat = (int) $verificatRaw;
	[$actorId, $actorRoles] = SifAuthenticatedActor::fromUser($_SESSION['usuari']);

	try {
		$cachedResponse = NoviceValidationRequestMemo::cachedResponse(
			$_SESSION['validar_docent_novell_requests'],
			$requestId, $idInsc, $verificat, $actorId
		);
	} catch (DomainException $exception) {
		http_response_code(409);
		throw $exception;
	}
	// A session memo detects request mismatches but never replaces a live
	// SIF checkpoint or turns an ambiguous prior result into success.
	$desiredLegacyStatus = $verificat === 1 ? 1 : 2;

	$currentLegacyStatus = (new LegacyNoviceValidationLookup())->status($idInsc);
	if ($currentLegacyStatus !== 0 && $currentLegacyStatus !== $desiredLegacyStatus) {
		http_response_code(409);
		throw new DomainException('JASOM decision already finalized differently.', 409);
	}

	// Two-phase cutover: commit the durable SIF REQUESTED entry before
	// updating the authoritative WEB recent_titulat row.
	$noviceClient = new SifInternalNovicePromotionClient();
	$preclaim = $noviceClient->beginDecision(
		$actorId, $actorRoles, $requestId, $idInsc, $desiredLegacyStatus
	);
	NoviceSecretaryCutoverGuard::requirePreclaim(
		$preclaim, $requestId, $currentLegacyStatus, $desiredLegacyStatus
	);

	if ($currentLegacyStatus === 0) {
		$web = new LegacyConnexioWeb();
		$web->connectarBD();
		try {
			$write = (new LegacyNoviceDecisionWriter())->apply($web->connexio, $idInsc, $verificat);
		} finally {
			$web->desconectarBD();
		}
		$resultat = $write['status'] === 'REUSED'
			? 'La decisió de docent novell ja constava aplicada al sistema WEB.'
			: 'La decisió de docent novell s’ha registrat correctament.';
	} elseif ($currentLegacyStatus === $desiredLegacyStatus) {
		$resultat = 'La decisió de docent novell ja constava aplicada al sistema WEB.';
	} else {
		http_response_code(409);
		throw new Exception('Error: la decisió de docent novell entra en conflicte amb l’estat legacy existent.');
	}

	$sifResponse = $noviceClient->projectDecision(
		$actorId,
		$actorRoles,
		$requestId,
		$idInsc
	);

	// Success only after SIF projection AND both outbox messages were
	// committed and validated against their recipients.
	NoviceSecretaryCutoverGuard::requireCompleted(
		$sifResponse, $requestId, $desiredLegacyStatus
	);

	NoviceValidationRequestMemo::rememberSuccess(
		$_SESSION['validar_docent_novell_requests'],
		$requestId, $idInsc, $verificat, $actorId, $resultat
	);

	echo $resultat;

} catch (Exception $e) {
	if ($e->getCode() !== 0) {
		echo missatgeError($e->getCode());
	} else {
		echo $e->getMessage();
	}
} finally {
	if ($usuariDeserialitzat && is_object($_SESSION['usuari'] ?? null)) {
		$_SESSION['usuari'] = serialize($_SESSION['usuari']);
	}
	if ($intranetDeserialitzada && is_object($_SESSION['intranet'] ?? null)) {
		$_SESSION['intranet'] = serialize($_SESSION['intranet']);
	}
}

?>