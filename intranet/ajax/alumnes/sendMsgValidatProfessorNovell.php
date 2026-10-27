<?php
// Preparatory endpoint: canonical Moodle/Date dependencies and HTTP cutover remain unverified.
// Keep every method blocked until the audited writer/journal cutover replaces
// this candidate. No environment flag can enable the unsafe legacy path.
http_response_code(503);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
echo json_encode([
    'ok' => false,
    'error_code' => 'UC111_SECRETARY_CUTOVER_PENDING',
    'mutation_performed' => false,
    'notification_queued' => false,
]);
return;


// UC-111 candidate A111-03 retained below the unconditional main 503.
// No flag can enable this path: cutover requires separate authorization,
// dependency reconciliation, MySQL and real HTTP/HMAC/SMTP evidence.
// UC-111: candidate A111-03 remains OFF until a separate, authorized
// deployment/cutover. A flag definition here does NOT activate the route.
if (getenv('SIF_NOVICE_SECRETARY_DECISION_ENABLED') !== '1') {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    echo json_encode([
        'ok' => false,
        'error_code' => 'UC111_SECRETARY_CUTOVER_PENDING',
        'mutation_performed' => false,
        'notification_queued' => false,
    ]);
    return;
}
// UC-111: secretary decision cutover.
// The legacy mutation is mail-free; the SIF projection/journal is awaited
// before reporting complete success. SMTP is deliberately decoupled.
// The canonical session bootstrap revalidates the current DB credentials,
// roles and serialized-class allowlist before any WEB/SIF operation.
$root = dirname(__DIR__, 2);
require_once $root . '/LegacyInvoiceReadContext.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/LegacyConnexioWeb.php';
require_once $root . '/LegacyNoviceDecisionWriter.php';
require_once $root . '/NoviceSecretaryCutoverGuard.php';
require_once $root . '/LegacyNoviceValidationLookup.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/SifInternalNovicePromotionClient.php';
require_once $root . '/NoviceValidationRequestMemo.php';

try {
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
		header('Allow: POST');
		http_response_code(405);
		throw new Exception('Error: mètode no permès.');
	}

	[$secretaryUser, $secretaryIntranet] = LegacyInvoiceReadContext::open('/alumnes/validar-descomptes/');
	LegacyInvoiceMutationAuthorization::assertSameOrigin();
	LegacyInvoiceMutationAuthorization::assertCanEdit(
		$secretaryUser, $secretaryIntranet, '/alumnes/validar-descomptes/'
	);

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
	[$actorId, $actorRoles] = SifAuthenticatedActor::fromUser($secretaryUser);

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

} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401, 403, 405, 409, 422, 503], true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    // Never echo SQL, actor credentials, signed requests or transport errors.
    echo 'Error: la decisió JASOM no s’ha completat; conserva el mateix identificador de petició per recuperar-la.';
}

?>
