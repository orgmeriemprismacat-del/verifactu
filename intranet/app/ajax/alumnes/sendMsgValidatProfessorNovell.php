<?php
// UC-111: the candidate is installed but disabled by default.
// Both the qualified cutover and the decision flag are required. A separate
// production flag prevents an accidental PROD activation when testing DEV.
$root = dirname(__DIR__, 3);
require_once $root . '/app/NoviceSecretaryRuntimeGate.php';
require_once $root . '/app/IntranetRuntimeEnvironment.php';
try {
    IntranetRuntimeEnvironment::load();
} catch (Throwable $error) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    echo json_encode(['ok'=>false, 'error_code'=>'UC111_RUNTIME_UNAVAILABLE',
        'mutation_performed'=>false, 'notification_queued'=>false]);
    return;
}

if (!NoviceSecretaryRuntimeGate::fromEnvironment()) {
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

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    echo json_encode(['ok' => false, 'error_code' => 'METHOD_NOT_ALLOWED']);
    return;
}

// UC-111: secretary decision cutover.
// The legacy mutation is mail-free; the SIF projection/journal is awaited
// before reporting complete success. SMTP is deliberately decoupled.
// The canonical session bootstrap revalidates the current DB credentials,
// roles and serialized-class allowlist before any WEB/SIF operation.
try {
require_once $root . '/app/IntranetDiscountSectionAccess.php';
require_once $root . '/app/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/app/NoviceSecretaryWebWriterConnection.php';
require_once $root . '/app/LegacyNoviceDecisionWriter.php';
require_once $root . '/app/NoviceSecretaryCutoverGuard.php';
require_once $root . '/app/LegacyNoviceValidationLookup.php';
require_once $root . '/app/SifAuthenticatedActor.php';
require_once $root . '/app/SifInternalNovicePromotionClient.php';
require_once $root . '/app/NoviceValidationRequestMemo.php';
require_once $root . '/app/DiscountValidationNotificationStatus.php';

	require $root . '/app/inc/comprovarSessio.php';
	[$actorId, $actorRoles] = IntranetDiscountSectionAccess::actor(
		(bool) ($configOk ?? false), 'WRITE'
	);
	LegacyInvoiceMutationAuthorization::assertSameOrigin();

	$csrfSessio = $_SESSION['csrf_validar_docent_novell'] ?? null;
	$csrfRebut = $_POST['csrfToken'] ?? null;
	if (!is_string($csrfSessio) || !is_string($csrfRebut)
        || preg_match('/^[a-f0-9]{64}$/D', $csrfSessio) !== 1
        || !hash_equals($csrfSessio, $csrfRebut)) {
		throw new RuntimeException('Error: token CSRF no vàlid.', 403);
	}

	$idInscRaw = $_POST['idInsc'] ?? null;
	$verificatRaw = $_POST['verificat'] ?? null;
	// Mirror PAY/SIF's durable journal identity before the INTRA session memo.
	// Never coerce an array/boolean or strip CR/LF into an existing key.
	$requestId = NoviceValidationRequestMemo::canonicalRequestId($_POST['requestId'] ?? null);

	if (filter_var($idInscRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
		throw new RuntimeException('Error: inscripció no vàlida.', 422);
	}

	if (!in_array($verificatRaw, ['0', '1', 0, 1], true)) {
		throw new RuntimeException('Error: decisió de validació no vàlida.', 422);
	}

	if (!isset($_SESSION['validar_docent_novell_requests']) || !is_array($_SESSION['validar_docent_novell_requests'])) {
		$_SESSION['validar_docent_novell_requests'] = [];
	}

	$idInsc = (int) $idInscRaw;
	$verificat = (int) $verificatRaw;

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
		throw new DomainException('Novice decision already finalized differently.', 409);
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
		$web = NoviceSecretaryWebWriterConnection::open();
		try {
			if (!$web instanceof mysqli || !$web->set_charset('utf8mb4')) {
				throw new RuntimeException('UC111_WEB_CONNECTION_UNTRUSTED', 503);
			}
			$write = (new LegacyNoviceDecisionWriter())->apply($web, $idInsc, $verificat);
		} finally {
			$web->close();
		}
		$resultat = $write['status'] === 'REUSED'
			? 'La decisió de docent novell ja constava aplicada al sistema WEB.'
			: 'La decisió de docent novell s’ha registrat correctament.';
	} elseif ($currentLegacyStatus === $desiredLegacyStatus) {
		$resultat = 'La decisió de docent novell ja constava aplicada al sistema WEB.';
	} else {
		throw new RuntimeException('Error: la decisió de docent novell entra en conflicte amb l’estat legacy existent.', 409);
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

	// Reuse the stable message only after current authority, WEB state and
	// the live SIF/outbox checkpoint have all been revalidated above.
	$resultat = $cachedResponse ?? $resultat;

	NoviceValidationRequestMemo::rememberSuccess(
		$_SESSION['validar_docent_novell_requests'],
		$requestId, $idInsc, $verificat, $actorId, $resultat
	);

	if (($_POST['responseFormat'] ?? null) === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo json_encode([
            'ok'=>true, 'idInsc'=>$idInsc, 'requestId'=>$requestId,
            'status'=>$currentLegacyStatus === $desiredLegacyStatus ? 'ALREADY_APPLIED' : 'APPLIED',
            'notification_queued'=>true, 'message'=>$resultat,
            // requireCompleted proves both notices exist; it does not read
            // their current worker states, including on an idempotent replay.
            'notification_deliveries'=>DiscountValidationNotificationStatus::recorded(),
        ], JSON_THROW_ON_ERROR);
        return;
    }
	header('Content-Type: text/plain; charset=utf-8');
	header('Cache-Control: private, no-store, max-age=0');
	header('X-Content-Type-Options: nosniff');
	echo $resultat;

} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401, 403, 405, 409, 422, 503], true) ? $code : 503);
    header('Cache-Control: private, no-store, max-age=0');
    if (($_POST['responseFormat'] ?? null) === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>false, 'code'=>'UC111_DECISION_INCOMPLETE',
            'message'=>'La decisió no s’ha completat. Conserva el mateix identificador per recuperar-la.']);
        return;
    }
    header('Content-Type: text/plain; charset=utf-8');
    // Never echo SQL, actor credentials, signed requests or transport errors.
    echo 'Error: la decisió de docent novell no s’ha completat; conserva el mateix identificador de petició per recuperar-la.';
}

?>

