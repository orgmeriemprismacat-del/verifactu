<?php
// Keep headers mutable until the post-commit SMTP outcome is known.
// Legacy includes may emit incidental whitespace before the AJAX token.
ob_start(static function (string $body): string { return trim($body); });
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/Uc107MysqliEnrollmentMutexStore.php');
require_once PrismaWebLayout::path('inc/Uc107EnrollmentBatchScope.php');
$uc107Batch = null;
$uc107Attempted = false;
$uc107Acknowledged = false;

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Date.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Mail.php');
include PrismaWebLayout::path('EdicioPack.php');
include PrismaWebLayout::path('Curs.php');
include PrismaWebLayout::path('Template.php');
include PrismaWebLayout::path('MailSMTPComvive.php');
include PrismaWebLayout::path('MailSMTP.php');
require_once PrismaWebLayout::path('inc/PackConfirmationToken.php');
require_once PrismaWebLayout::path('inc/GroupedPaymentAccessToken.php');
require_once PrismaWebLayout::path('inc/GroupedPaymentTokenPolicy.php');
require_once PrismaWebLayout::path('inc/Uc087EnrollmentDocumentInput.php');
require_once PrismaWebLayout::path('inc/Uc087LegacyStudentAccount.php');
require_once PrismaWebLayout::path('inc/Uc087EnrollmentSchemaGuard.php');
require_once PrismaWebLayout::path('inc/PackEnrollmentMoneyAllocator.php');
require_once PrismaWebLayout::path('inc/PackEnrollmentPostCommitMailer.php');
require_once PrismaWebLayout::path('inc/PackEnrollmentRequestFingerprint.php');
require_once PrismaWebLayout::path('inc/PackEnrollmentConegut.php');

// Preserve the historical function signatures for callers/tests. The exact
// scalar canonicalization is unchanged; malformed nested POST data now fails
// before an idempotency lock, IDPAG reservation or mail can be sent.
function uc015PackRequestPayload(array $request) {
	$payload = PackEnrollmentRequestFingerprint::canonicalPayload($request);
	foreach (['tipus_document', 'pais_emissor_document'] as $field) {
		$value = $request[$field] ?? '';
		if (!is_scalar($value)) {
			throw new InvalidArgumentException('PACK_REQUEST_FIELD_INVALID', 422);
		}
		$payload[$field] = str_replace(["\r\n", "\r"], "\n", trim((string) $value));
	}
	// Preserve the pre-upgrade RH1 only for a genuinely untyped original
	// request. Typed requests can never retry using this legacy fingerprint.
	if (Uc087EnrollmentDocumentInput::isLegacyReplayRequest($request)) {
		unset($payload['tipus_document'], $payload['pais_emissor_document']);
	}
	ksort($payload);

	return $payload;
}

function uc015PackRequestHash(array $request) {
	if (Uc087EnrollmentDocumentInput::isLegacyReplayRequest($request)) {
		return PackEnrollmentRequestFingerprint::hash($request);
	}
	$json = json_encode(
		uc015PackRequestPayload($request),
		JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
	);
	if (!is_string($json)) {
		throw new InvalidArgumentException('PACK_REQUEST_ENCODING_INVALID', 422);
	}
	return hash('sha256', $json);
}

function uc015PackConfirmationHash($idInscripcio, $keyEncr) {
	return PackConfirmationToken::encode($idInscripcio, $keyEncr);
}

// Safe correlation for PACK: never log exception text, SQL or browser data.
function uc015PackDiagnostic(Throwable $error, string $stage, bool $attempted, bool $committed): array {
    $reason = match ($error->getMessage()) {
        'Dedicated WEB writer unavailable or privileges not verified' => 'DEDICATED_WEB_WRITER_REFUSED',
        'Dedicated WEB configuration changed' => 'DEDICATED_WEB_CONFIGURATION_CHANGED',
        'Legacy economic or unqualified SQL blocked; use the authorized SIF operation' => 'LEGACY_WRITER_GUARD_REFUSED',
        'WEB_DATABASE_CONFIGURATION_INVALID','WEB_DB_CHARSET_UTF8MB4_FAILED',
        'WEB_READ_ONLY_CONNECTION_UNAVAILABLE','WEB_READ_ONLY_SQL_BLOCKED',
        'UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE','UC087_WEB_SCHEMA_MIGRATION_REQUIRED',
        'UC087_PACK_REPLAY_LOOKUP_UNAVAILABLE','UC087_PACK_COMPOSITION_UNAVAILABLE',
        'PACK_PAYMENT_LINK_UNAVAILABLE','PACK_SMTP_DEV_CONFIG_UNAVAILABLE',
        'PACK_SMTP_CREDENTIALS_UNAVAILABLE','UC107_INNODB_REQUIRED','UC107_EXISTING_ACTIVE_ENROLLMENT',
        'PACK_TRANSFER_ID_PACK_INVALID','ACADEMIC_HISTORY_QUERY_FAILED',
        'CUR010_EDITION_EXCLUDED','CUR010_EDITION_BUSY',
        'PACK_REQUEST_FIELD_INVALID','PACK_REQUEST_ENCODING_INVALID' => $error->getMessage(),
        default => 'UNCLASSIFIED',
    };
    $stages = ['BEFORE_UC107','REQUEST_FINGERPRINT','WEB_WRITER_CONFIG','WEB_WRITER_CONNECT',
        'DOCUMENT_SCHEMA_PREFLIGHT','CONFIRMATION_KEY_PREFLIGHT','REPLAY_LOOKUP',
        'FORM_PREPARATION','PACK_COMPOSITION','SMTP_DEV_PREFLIGHT','SMTP_CREDENTIALS_COPY',
        'SMTP_CREDENTIALS_PRIMARY','ACADEMIC_LOCKS','PAYMENT_LINK_PREFLIGHT',
        'START_RECEIPTS','ALLOCATE_IDPAG','RECORD_IDPAG','PRE_INSERT_SMTP',
        'BEGIN_TRANSACTION','PREPARE_INSERT','INSERT_COMPONENT','COMPLETE_RECEIPT',
        'CENTS_CHECK','CONFIRMATION_TOKEN','COMMIT','ACK_RECEIPTS','POSTCOMMIT'];
    $files = ['enviarInscripcioPack.php','ConnexioBBDD_PreparedStatment.php',
        'WebDatabaseConfig.php','TransitionalDedicatedWebWriter.php','TransitionalLegacyWriterGuard.php',
        'WebReadOnlySession.php','Uc087EnrollmentSchemaGuard.php','Uc087LegacyStudentAccount.php',
        'PackConfirmationToken.php','GroupedPaymentAccessToken.php','GroupedPaymentTokenPolicy.php',
        'Uc107EnrollmentBatchScope.php','Uc107MysqliEnrollmentMutexStore.php',
        'PackEnrollmentRequestFingerprint.php','PackEnrollmentMoneyAllocator.php',
        'PackEnrollmentConegut.php','EdicioPack.php','Curs.php','Text.php','Numero.php','Template.php'];
    $linkReason = 'NONE';
    if ($reason === 'PACK_PAYMENT_LINK_UNAVAILABLE' && $error->getPrevious() !== null) {
        $linkReason = method_exists(GroupedPaymentAccessToken::class, 'preflightFailureReason')
            ? GroupedPaymentAccessToken::preflightFailureReason($error->getPrevious()) : 'GROUPED_LINK_RELEASE_OUTDATED';
        if ($linkReason === 'GROUPED_LINK_RELEASE_OUTDATED' || $error->getPrevious()->getMessage() === 'GROUPED_LINK_RELEASE_OUTDATED') {
            $linkReason = 'GROUPED_LINK_RELEASE_OUTDATED';
            $expectedFile = PrismaWebLayout::path('inc/GroupedPaymentAccessToken.php');
            $real = realpath($expectedFile);
            $loaded = class_exists(GroupedPaymentAccessToken::class, false)
                ? (new ReflectionClass(GroupedPaymentAccessToken::class))->getFileName() : false;
            $digest = is_readable($expectedFile) ? hash_file('sha256', $expectedFile) : false;
            error_log('UC015_PACK_LINK_RELEASE_MISMATCH disk_sha256='
                . (is_string($digest) ? $digest : 'UNAVAILABLE')
                . ' same_file=' . (int)($real !== false && $loaded !== false && realpath($loaded) === $real)
                . ' cached=' . (int)(function_exists('opcache_is_script_cached') && opcache_is_script_cached($expectedFile)));
        }
    }
    $source = basename($error->getFile());
    $sql = null;
    for ($e = $error, $i = 0; $e !== null && $i < 6; $e = $e->getPrevious(), $i++) {
        if ($e instanceof mysqli_sql_exception) { $sql = $e; break; }
    }
    $state = $sql !== null && method_exists($sql,'getSqlState') ? strtoupper((string)$sql->getSqlState()) : 'NONE';
    if (!preg_match('/^[A-Z0-9]{5}$/D', $state) && $state !== 'NONE') $state = 'UNKNOWN';
    return [
        'ref'=>bin2hex(random_bytes(8)),
        'stage'=>in_array($stage,$stages,true)?$stage:'UNKNOWN',
        'reason'=>$reason, 'link_reason'=>$linkReason, 'exception'=>get_class($error),
        'source'=>in_array($source,$files,true)?$source.':'.max(0,$error->getLine()):'UNKNOWN',
        'attempted'=>$attempted?'1':'0', 'committed'=>$committed?'1':'0',
        'mysql_errno'=>$sql!==null?(int)$sql->getCode():0, 'sqlstate'=>$state,
    ];
}

header('Cache-Control: no-store, max-age=0');
header('X-Prisma-Pack-Build: UC107-PACK-20261230-04');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
	header('Allow: POST');
	http_response_code(405);
	exit('Error: mètode no permès');
}

require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');
try {
	PublicWebMutationAuthorization::assertSameOriginAjax();
} catch (Throwable $exception) {
	$code = (int) $exception->getCode();
	http_response_code($code >= 400 && $code <= 599 ? $code : 403);
	exit('Error: petició no autoritzada');
}

$fetchSite = strtolower(trim((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
if ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'same-site', 'none'], true)) {
	http_response_code(403);
	exit('Error: origen no permès');
}

$request = $_POST;
// Validate academic data before request locks, banking or enrollment inserts.
try {
    $uc087Student = Uc087EnrollmentDocumentInput::fromRequest($request);
} catch (InvalidArgumentException $error) {
    http_response_code(422);
    exit('Error: revisa el tipus, número i país emissor del document de matrícula.');
}

$requestId = is_string($request['requestId'] ?? null)
	? strtolower(trim($request['requestId'])) : '';
if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $requestId) !== 1) {
	http_response_code(422);
	exit('Error: identificador de petició PACK invàlid');
}
$requestHash = null;

$idPagReserved = false;
$packTransactionStarted = false;
$packCommitAttempted = false;
$packEnrollmentCommitted = false;
$packRequestLockReserved = false;
$uc087SchemaPreflightPending = false;
$uc087PackReplayPending = false;
$uc087PackCompositionPending = false;
$uc107PackStage = 'BEFORE_UC107'; // Technical phase only: never PII or token.
$packRequestLockName = 'prisma_pack_req_' . substr(hash('sha256', $requestId), 0, 48);

try {
	$uc107PackStage = 'REQUEST_FINGERPRINT';
	$requestHash = uc015PackRequestHash($request);

	$uc107PackStage = 'WEB_WRITER_CONFIG';
	$connexio = new ConnexioBBDDSTMT('ENROLLMENT');
	$uc107PackStage = 'WEB_WRITER_CONNECT';
	$connexio->connectarBD();
	// Reject an incompletely migrated WEB schema before any UC107 lock,
	// IDPAG reservation, outgoing mail or enrollment transaction.
	$uc107PackStage = 'DOCUMENT_SCHEMA_PREFLIGHT';
	$uc087SchemaPreflightPending = true;
	Uc087EnrollmentSchemaGuard::assertReady($connexio->connexio);
	$uc087SchemaPreflightPending = false;

	/* ######################################################################### */
	//consulta per buscar la key de prisma $key
	$uc107PackStage = 'CONFIRMATION_KEY_PREFLIGHT';
	$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
	if ( $stmt=$connexio->prepare($cnsParam) ) {
		$stmt->bind_param("s", $tipusParam);
		$tipusParam = 'keyEncriptar';
		if (!$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1
			|| !$stmt->bind_result($keyEncr) || $stmt->fetch() !== true || trim((string)$keyEncr)==='') {
			throw new RuntimeException('PACK_PAYMENT_LINK_UNAVAILABLE',503);
		}
		$connexio->closeStmt();
	}
	else {
		throw new Exception('',2911);
	}

	$cipher = "AES-128-CBC";

	/* ######################################################################### */
	/* Idempotència de l'alta pública: REQUEST_ID + hash de payload. */
	$uc107PackStage = 'REPLAY_LOOKUP';
	$connexio->reserveNamedLock($packRequestLockName);
	$packRequestLockReserved = true;

	$existingPattern = '%RID|' . $requestId . '%';
	$cnsExistingRequest = "SELECT ID, IDPAG, OBSERVACIONS
		FROM inscripcions
		WHERE TIPUS_INSC='P' AND OBSERVACIONS LIKE ?
		ORDER BY ID";
	$existingId = null;
	$existingIdPag = null;
	$existingHash = null;
	$existingOrdinals = [];

	$uc087PackReplayPending = true;
	if ( $stmtExisting = $connexio->prepare($cnsExistingRequest) ) {
		if (!$stmtExisting->bind_param("s", $existingPattern)
			|| !$stmtExisting->execute() || !$stmtExisting->store_result()) {
			$stmtExisting->close();
			throw new Exception('',2915);
		}
		if (!$stmtExisting->bind_result($existingRowId, $existingRowIdPag, $existingObservations)) {
			$stmtExisting->close();
			throw new RuntimeException('UC087_PACK_REPLAY_LOOKUP_UNAVAILABLE', 503);
		}
		$existingRowsSeen = 0;
		$existingRowsExpected = $stmtExisting->num_rows;
		if (!is_int($existingRowsExpected) || $existingRowsExpected < 0) {
			$stmtExisting->close();
			throw new RuntimeException('UC087_PACK_REPLAY_LOOKUP_UNAVAILABLE', 503);
		}

		while (($existingFetched = $stmtExisting->fetch()) === true) {
			++$existingRowsSeen;
			$existingId = (int) $existingRowId;

			if ($existingIdPag === null) {
				$existingIdPag = (int) $existingRowIdPag;
			}
			else if ($existingIdPag !== (int) $existingRowIdPag) {
				http_response_code(409);
				echo 'Error: REQUEST_ID PACK associat a més d\'un IDPAG';
				$stmtExisting->close();
				return;
			}

			if (!preg_match('/(?:^|\\s)RH1\\|([a-f0-9]{64})(?=\\s|$)/i', (string) $existingObservations, $hashMatch)) {
				http_response_code(409);
				echo 'Error: REQUEST_ID PACK existent sense fingerprint vàlid';
				$stmtExisting->close();
				return;
			}
			$currentHash = strtolower($hashMatch[1]);
			if ($existingHash === null) {
				$existingHash = $currentHash;
			}
			else if (!hash_equals($existingHash, $currentHash)) {
				http_response_code(409);
				echo 'Error: REQUEST_ID PACK existent amb fingerprints interns diferents';
				$stmtExisting->close();
				return;
			}

			if (!preg_match('/(?:^|\\s)PACK_ORDINAL\\|([1-9][0-9]*)(?=\\s|$)/i', (string) $existingObservations, $ordinalMatch)) {
				http_response_code(409);
				echo 'Error: REQUEST_ID PACK existent sense ordinal comercial';
				$stmtExisting->close();
				return;
			}
			$existingOrdinals[] = (int) $ordinalMatch[1];
		}
		if ($existingFetched !== null || $stmtExisting->errno !== 0
			|| $existingRowsSeen !== $existingRowsExpected) {
			$stmtExisting->close();
			throw new RuntimeException('UC087_PACK_REPLAY_LOOKUP_UNAVAILABLE', 503);
		}
		$stmtExisting->close();
	}
	else {
		throw new Exception('',2915);
	}
	$uc087PackReplayPending = false;

	if ($existingId !== null) {
		// A completed prior RID may be reused by an older browser script that
		// keyed sessionStorage only by idPack, even for the NEXT student.
		// Prove the whole prior PACK snapshot before distinguishing this case.
		sort($existingOrdinals);
		$expectedOrdinals = range(1, count($existingOrdinals));
		if (count($existingOrdinals) < 2 || $existingOrdinals !== $expectedOrdinals) {
			http_response_code(409);
			echo 'Error: REQUEST_ID PACK existent amb snapshot incomplet';
			return;
		}
		if ($existingHash === null || !hash_equals($existingHash, $requestHash)) {
			// Proven committed previous RID, but NOT the current enrollment.
			// This marker permits a new RID only on a subsequent explicit click,
			// never an automatic second POST or an inferred payment receipt.
			header('Cache-Control: no-store');
			header('X-Prisma-Enrollment-Result: PREVIOUS_COMPLETED_REQUEST');
			http_response_code(409);
			echo 'Error: aquesta pestanya conserva una inscripció anterior del pack.';
			return;
		}

		echo uc015PackConfirmationHash($existingId, $keyEncr);
		$connexio->releaseNamedLock($packRequestLockName);
		$packRequestLockReserved = false;
		$connexio->desconectarBD();
		return;
	}

	/* ######################################################################### */
	// Validate only NEW enrollments: the exact legacy replay fingerprint is unchanged.
	try {
		$conegutValidat = PackEnrollmentConegut::validate($request['conegut'] ?? null);
	} catch (InvalidArgumentException $error) {
		$connexio->releaseNamedLock($packRequestLockName);
		$packRequestLockReserved = false;
		$connexio->desconectarBD();
		header('X-Prisma-Enrollment-Result: INVALID_CONEGUT');
		http_response_code(422);
		echo 'Error: revisa el camp «Com has conegut aquest curs?».';
		return;
	}
	// A pre-upgrade RID can only return the original proven product replay.
	Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($uc087Student);
    // Preserve the current numeric account mapping without overflow or a float.
	$uc107PackStage = 'FORM_PREPARATION';
    Uc087LegacyStudentAccount::assertStorageReady($connexio->connexio);
    $usuariBD = Uc087LegacyStudentAccount::fromDocument($uc087Student['number']);

	/* Només una alta nova valida i normalitza el formulari legacy. */
	$textNom = new Text($request['nom']);
	$textCog = new Text($request['cog']);
	$textDocumentacio = new Text($uc087Student === null ? $request['dni'] : $uc087Student['number']);
	$numTelf = new Numero($request['telf']);
	$textEmail = new Text($request['email']);
	$textAdreca = new Text($request['adreca']);
	$textCodiPostal = new Text($request['codiPostal']);
	$textPoblacio = new Text($request['poblacio']);
	$textPerfil = new Text($request['perfil']);
	if ( $request['perfil'] == "Altres")
		$textPerfilAltres = new Text($request['perfilAltres']);
	else
		$textPerfilAltres = null;
	if ( $request['titulacio'] == "Altres") {
		$textTitulacio = new Text($request['titulacio']);
		$textTitulacioAltres = new Text($request['titulacioAltres']);
		$textTitulacioSecundaria = null;
		$textTitulacioEstudiant = null;
	}
	else if ( $request['titulacio'] == "Prof. Ed. Secundària") {
		$textTitulacio = new Text('Ed. Secundària');
		$textTitulacioAltres = null;
		$textTitulacioSecundaria = new Text($request['titulacioSecundaria']);
		$textTitulacioEstudiant = null;
	}
	else if ( $request['titulacio'] == "Encara no tinc cap titulació, sóc estudiant de") {
		$textTitulacio = new Text('Estudiant');
		$textTitulacioAltres = null;
		$textTitulacioSecundaria = null;
		$textTitulacioEstudiant = new Text($request['titulacioEstudiant']);
	}
	else {
		$textTitulacio = new Text($request['titulacio']);
		$textTitulacioAltres = null;
		$textTitulacioSecundaria = null;
		$textTitulacioEstudiant = null;
	}
	if ( $request['tbTitulacio'] != '')
		$textTbTitulacio = new Text($request['tbTitulacio']);
	else
		$textTbTitulacio = null;
	// UC-015: l'ecommerce de packs no permet fraccionament; no acceptar aquesta decisió del client.
	$textPagFrac = new Text('No');
	$textConegut = new Text($conegutValidat);
	if ( $request['comentaris'] != '')
		$textComentaris = new Text($request['comentaris']);
	else
		$textComentaris = null;
	$textMailing = new Text($request['mailing']);
	// Els imports rebuts del navegador no són autoritatius. Es recalculen des de BD.
	$textIdPack = new Text($request['idPack']);

	$textNom->arreglarParaulaBD('noms');
	$textCog->arreglarParaulaBD('noms');
	$textDocumentacio->arreglarParaulaBD('text_maj');
	$textEmail->arreglarParaulaBD('email');
	$textAdreca->arreglarParaulaBD('text');
	$textCodiPostal->arreglarParaulaBD('text_maj');
	$textPoblacio->arreglarParaulaBD('noms');
	$textPerfil->arreglarParaulaBD('text_no_mod');
	$textTitulacio->arreglarParaulaBD('text_no_mod');
	$textPagFrac->arreglarParaulaBD('text');
	$textConegut->arreglarParaulaBD('text_no_mod');
	if ($textComentaris != null) $textComentaris->arreglarParaulaBD('text');
	$textMailing->arreglarParaulaBD('text');

	$dataInsc = date('d')."-".date('m')."-".date('Y')." ".date('H').":".date('i');

	$templates = new Template();

	/* ######################################################################### */
	/* Només una alta nova depèn de l'estat comercial actual del pack. */
	$cnsInfo = "SELECT TITOL, ID_PREU, ID_PACK FROM info_pack WHERE ID_PACK=? AND ESTAT=1";
	if ( $stmt=$connexio->prepare($cnsInfo) ) {
		$stmt->bind_param("s", $idPack);
		$idPack = $textIdPack->obtenirText();
		$stmt->execute();
		$stmt->bind_result($titol, $idPreuPack, $idPackDb);
		if (!$stmt->fetch()) {
			$connexio->closeStmt();
			throw new Exception('',2910);
		}
		if (!is_numeric($idPackDb) || (int) $idPackDb <= 0) {
			$connexio->closeStmt();
			throw new RuntimeException('PACK_TRANSFER_ID_PACK_INVALID');
		}
		// Use the numeric ID_PACK returned by the verified catalogue record.
		$idPack = (int) $idPackDb;
		$connexio->closeStmt();
	}
	else {
		throw new Exception('',2910);
	}

	$textTitolCurs = new Text($titol);
	$textTitolCurs->arreglarParaulaBD('text_no_mod');

	/* ######################################################################### */

	$edicions = [];

	// A partial list of PACK courses must never become the enrollment plan.
	// Existing committed replays above do not depend on this current catalog.
	$uc107PackStage = 'PACK_COMPOSITION';
	$uc087PackCompositionPending = true;
	$cnsInfoOrig = "SELECT DATAI, DATAF, CURS_ESCOLAR, FISS, GTAF, DATA_RESOL, ANY, MES,
		c.CURS, p.ID_CURS, HORES, i.ID, i.ID_AMIGABLE, i.TITOL, c.ESTAT
		FROM packs AS p INNER JOIN info_pack AS ip ON p.ID_PACK = ip.ID_PACK INNER JOIN curs AS c
		ON p.ID_CURS = c.ID_CURS INNER JOIN informacio AS i ON c.CURS = i.CODI_CURS
		WHERE ip.ID_PACK = ? AND p.PUBLIC=1 AND c.PUBLIC=1 AND c.CURS!='PROVA' AND
		c.CURS NOT LIKE '%0%' AND c.ESTAT!='0' AND i.ESTAT = 1
		AND c.CURS NOT LIKE '%JOR%' ORDER BY c.DATAI, p.ID_CURS";
	if ( $stmt = $connexio->prepare($cnsInfoOrig) ) {
		try {
			if (!$stmt->bind_param("d", $idPack) || !$stmt->execute() || !$stmt->store_result()
				|| !$stmt->bind_result($dataiEd, $datafEd, $cursEscEd, $fissEd, $gtafEd,
					$dataResEd, $anyEd, $mesEd, $cursEd, $idCursEd, $horesEd, $idInfoEd, $idUrl, $idTitol, $estatEd)) {
				throw new RuntimeException('UC087_PACK_COMPOSITION_UNAVAILABLE', 503);
			}
			$compositionRowsExpected = $stmt->num_rows;
			if (!is_int($compositionRowsExpected) || $compositionRowsExpected < 0) {
				throw new RuntimeException('UC087_PACK_COMPOSITION_UNAVAILABLE', 503);
			}
			$i = 0; $dispositiu = "ordinador";
			$datesRealitzacioCursos = "<ul style='list-style: square; margin-bottom: 0px; margin-left: 30px; padding: 0;'>";
			while (($compositionFetched = $stmt->fetch()) === true) {
				$edicio = new EdicioPack($cursEd, $idUrl, $dispositiu, $anyEd, $mesEd, $horesEd, $dataiEd, $datafEd, $cursEscEd, $gtafEd, $dataResEd, $fissEd, $estatEd);
				$edicio->setInfo();
				$datesRealitzacioCursos .= "<li style='margin-top: 8px; line-height: 24px;'>".$edicio->mostrarEdicioInscripcioPack()."</li>";
				$edicions[$i] = $edicio;
				$i++;
			}
			if ($compositionFetched !== null || $stmt->errno !== 0 || $i !== $compositionRowsExpected) {
				throw new RuntimeException('UC087_PACK_COMPOSITION_UNAVAILABLE', 503);
			}
			$datesRealitzacioCursos .= "</ul>";
		} finally {
			$stmt->close();
		}
	}
	else {
		throw new Exception('',2912);
	}

	if (count($edicions) < 2) {
		throw new Exception('',2912);
	}
	$uc087PackCompositionPending = false;

	/* ######################################################################### */
	/* Disponibilitat autoritativa: totes les edicions han de continuar obertes. */
	$diesInscripcioPerHores = [];
	$cnsDiesInscripcio = "SELECT VALOR FROM params
		WHERE TIPUS=? AND DATAI<=CURRENT_TIME AND (DATAF IS NULL OR CURRENT_TIME<=DATAF)
		ORDER BY VALOR";
	if ( $stmtDies = $connexio->prepare($cnsDiesInscripcio) ) {
		$tipusDies = 'dies-inscriu-cursos';
		$stmtDies->bind_param("s", $tipusDies);
		$stmtDies->execute();
		$stmtDies->bind_result($valorDies);

		while ($stmtDies->fetch()) {
			$partsDies = explode('|', (string) $valorDies);
			if (count($partsDies) !== 2 || !is_numeric($partsDies[0]) || !is_numeric($partsDies[1])) {
				$stmtDies->close();
				throw new Exception('',2912);
			}

			$horesConfigurades = (int) $partsDies[0];
			$diesConfigurats = (int) $partsDies[1];
			if (!isset($diesInscripcioPerHores[$horesConfigurades])) {
				$diesInscripcioPerHores[$horesConfigurades] = [];
			}
			if (!in_array($diesConfigurats, $diesInscripcioPerHores[$horesConfigurades], true)) {
				$diesInscripcioPerHores[$horesConfigurades][] = $diesConfigurats;
			}
		}
		$stmtDies->close();
	}
	else {
		throw new Exception('',2912);
	}

	foreach ($edicions as $edicioDisponibilitat) {
		$horesEdicio = (int) $edicioDisponibilitat->obtenirHores()->obtenirNumero();
		if (!isset($diesInscripcioPerHores[$horesEdicio])) {
			throw new Exception('',2624);
		}

		$edicioOberta = false;
		foreach ($diesInscripcioPerHores[$horesEdicio] as $diesOberts) {
			if ($edicioDisponibilitat->inscripcioOberta($diesOberts) > 0) {
				$edicioOberta = true;
				break;
			}
		}

		if (!$edicioOberta) {
			throw new Exception('',2624);
		}
	}

	/* ######################################################################### */
	/* Preus autoritatius del pack: mai confiar en preuPack/preuCursos del client. */
	$cnsPreuServidor = "SELECT IMPORT FROM preu
		WHERE ID=? AND DATAI<=CURRENT_TIME AND (CURRENT_TIME<=DATAF OR DATAF IS NULL)
		ORDER BY DATAI DESC LIMIT 1";
	if ( $stmtPreuServidor = $connexio->prepare($cnsPreuServidor) ) {
		$stmtPreuServidor->bind_param("d", $idPreuServidor);

		$idPreuServidor = $idPreuPack;
		$stmtPreuServidor->execute();
		$stmtPreuServidor->bind_result($preuPackServidor);
		if (!$stmtPreuServidor->fetch() || !is_numeric($preuPackServidor)) {
			$connexio->closeStmt();
			throw new Exception('',2906);
		}
		$preuPackServidor = (string) $preuPackServidor;
		$connexio->closeStmt();

		// Preserve MySQL price strings until integer-cent allocation.
		$preusCursosServidor = [];
		foreach ($edicions as $edicioPreu) {
			if ( $stmtPreuServidor = $connexio->prepare($cnsPreuServidor) ) {
				$idPreuServidor = $edicioPreu->obtenirIdPreu()->obtenirNumero();
				$stmtPreuServidor->bind_param("d", $idPreuServidor);
				$stmtPreuServidor->execute();
				$stmtPreuServidor->bind_result($preuCursServidor);
				if (!$stmtPreuServidor->fetch() || !is_numeric($preuCursServidor)) {
					$connexio->closeStmt();
					throw new Exception('',2907);
				}
				$preusCursosServidor[] = (string) $preuCursServidor;
				$connexio->closeStmt();
			}
			else {
				throw new Exception('',2916);
			}
		}
	}
	else {
		throw new Exception('',2916);
	}

	// Server-authoritative commercial split in exact cents before IDPAG/SMTP.
	try {
		$packPriceAllocation = PackEnrollmentMoneyAllocator::allocate(
			$preuPackServidor, $preusCursosServidor
		);
	} catch (RuntimeException $priceError) {
		error_log('UC015_PACK_PRICE_REVIEW_REQUIRED');
		throw new Exception('', 2906, $priceError);
	}
	$preuPackCents = $packPriceAllocation['pack_cents'];
	$preuCursosCents = $packPriceAllocation['original_cents'];
	$preuPack = $packPriceAllocation['pack_amount'];
	$preuCursos = $packPriceAllocation['original_amount'];

	$datai = $edicions[0]->obtenirDataInici()->obtenirText();
	$dataf = $edicions[count($edicions)-1]->obtenirDataFi()->obtenirText();

	$objDataF = new Text($dataf);
	$dataFiLlarga = $objDataF->convertirDataLlarga();

	/* ######################################################################### */
	$titolDocencia = 0;
	if ($textPerfil->obtenirText()=='Consulta privada' ||
		 $textPerfil->obtenirText()=='No estic treballant' ||
		 $textPerfil->obtenirText()=='Altres') {
		$titolDocencia = 1;
	}

	/* ######################################################################### */
	$esAlumne = 0;

	//Buscar si el usuari XXX ha realitzat el curs xxx
	$historyType = $uc087Student['type'] ?? null;
	$historyIssuer = $uc087Student['country'] ?? null;
	$cnsInsc = "SELECT i.ID FROM inscripcions i WHERE BINARY UPPER(TRIM(i.DNI)) = BINARY ?
        AND (
            (BINARY i.TIPUS_DOCUMENT = BINARY ? AND BINARY i.PAIS_EMISSOR_DOCUMENT = BINARY ?)
            OR (i.TIPUS_DOCUMENT IS NULL AND i.PAIS_EMISSOR_DOCUMENT IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM inscripcions uc087_other
                    WHERE BINARY UPPER(TRIM(uc087_other.DNI)) = BINARY UPPER(TRIM(i.DNI))
                      AND NOT (uc087_other.TIPUS_DOCUMENT IS NULL AND uc087_other.PAIS_EMISSOR_DOCUMENT IS NULL)
                      AND NOT (BINARY uc087_other.TIPUS_DOCUMENT <=> BINARY ?
                               AND BINARY uc087_other.PAIS_EMISSOR_DOCUMENT <=> BINARY ?)
                ))
        ) AND (NOT (UPPER(COALESCE(i.`INSC CURS`, '')) = 'R' OR UPPER(COALESCE(i.TIPUS_INSC, '')) = 'R' OR UPPER(COALESCE(i.OBSERVACIONS, '')) LIKE '%CURS REGAL%') OR (
            i.A_PAGAR = 0 AND
            (SELECT COUNT(*) = 1 AND COALESCE(SUM(CASE WHEN g.USAT = i.ID
                 AND g.FACT_REL <=> i.FACTURA_RELACIONADA THEN 1 ELSE 0 END), 0) = 1
             FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions)
        )) AND ((i.A_PAGAR>0 AND i.PAGAMENT>0) OR (i.A_PAGAR=0 AND (UPPER(COALESCE(i.`INSC CURS`, '')) = 'R' OR UPPER(COALESCE(i.TIPUS_INSC, '')) = 'R' OR UPPER(COALESCE(i.OBSERVACIONS, '')) LIKE '%CURS REGAL%'))) AND UPPER(i.`INSC CURS`)!='D'";
   if ( $stmt=$connexio->prepare($cnsInsc) ) {
	   $documentacio = $uc087Student['number'];
	   if (!$stmt->bind_param("sssss", $documentacio, $historyType, $historyIssuer, $historyType, $historyIssuer)
	       || !$stmt->execute() || !$stmt->store_result()) {
			throw new RuntimeException('ACADEMIC_HISTORY_QUERY_FAILED', 503);
		}
		if ($stmt->num_rows > 0) {
			$esAlumne = 1;
		}
	   $connexio->closeStmt();
	}
	else {
		throw new Exception('',2913);
	}

	/* ######################################################################### */
	// Same DEV SMTP isolation as CURS, but validate *before* reserving IDPAG.
	// No SMTP identity is ever loaded from env: authentication stays in WEB.params.
	$uc107PackStage = 'SMTP_DEV_PREFLIGHT';
	if (getenv('SIF_ENV') === 'development') {
		$packSmtpMode = strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE')));
		if (!in_array($packSmtpMode, ['mock', 'sink', 'redirect'], true)) {
			throw new RuntimeException('PACK_SMTP_DEV_CONFIG_UNAVAILABLE', 503);
		}
		if ($packSmtpMode === 'redirect') {
			$packSmtpTestInbox = trim((string) getenv('WEB_DEV_SMTP_TEST_RECIPIENT'));
			if ($packSmtpTestInbox === '' || filter_var($packSmtpTestInbox, FILTER_VALIDATE_EMAIL) === false
				|| strpbrk($packSmtpTestInbox, "\r\n") !== false) {
				throw new RuntimeException('PACK_SMTP_DEV_CONFIG_UNAVAILABLE', 503);
			}
			unset($packSmtpTestInbox);
		}
	}
	// Original SMTP profiles are validated before IDPAG and UC107 receipts;
	// failed/missing params must not reserve another commercial identifier.
	//buscar el username i el password d'autentificació de prisma
	$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
	$tipusParam = 'autentificacioInscripcioCopiaInscripcionsFormacio';
	$stmt=$connexio->prepare($cnsParam);
	if (!$stmt || !$stmt->bind_param("s", $tipusParam)) {
		throw new RuntimeException('PACK_SMTP_CREDENTIALS_UNAVAILABLE', 503);
	}

	$uc107PackStage = 'SMTP_CREDENTIALS_COPY';
	// A second execute() requires a buffered/drained previous SELECT (mysqli errno 2014).
	// Retain the two originally approved params identities, without SMTP fallbacks.
	if (!$stmt->execute() || !$stmt->store_result()
		|| $stmt->num_rows !== 1
		|| !$stmt->bind_result($valor) || $stmt->fetch() !== true) {
		throw new RuntimeException('PACK_SMTP_CREDENTIALS_UNAVAILABLE', 503);
	}
	$autentificacioInscripcio = \Prisma\Mail\MailConfig::parameterProfile((string)$valor, $tipusParam);
	if ($autentificacioInscripcio === null) {
		throw new RuntimeException('PACK_SMTP_CREDENTIALS_UNAVAILABLE', 503);
	}
	$usernameInsc = $autentificacioInscripcio[0];
	$passwordInsc = $autentificacioInscripcio[1];
	$nameUserInsc = $autentificacioInscripcio[2];

	$stmt->free_result();
	$valor = null;
	$tipusParam = 'autentificacioInscripcio';
	$uc107PackStage = 'SMTP_CREDENTIALS_PRIMARY';
	if (!$stmt->execute() || !$stmt->store_result()
		|| $stmt->num_rows !== 1
		|| !$stmt->bind_result($valor) || $stmt->fetch() !== true) {
		throw new RuntimeException('PACK_SMTP_CREDENTIALS_UNAVAILABLE', 503);
	}
	$autentificacioInscripcio = \Prisma\Mail\MailConfig::parameterProfile((string)$valor, $tipusParam);
	if ($autentificacioInscripcio === null) {
		throw new RuntimeException('PACK_SMTP_CREDENTIALS_UNAVAILABLE', 503);
	}
	$username = $autentificacioInscripcio[0];
	$password = $autentificacioInscripcio[1];
	$nameUser = $autentificacioInscripcio[2];

	$connexio->closeStmt();

	/* ######################################################################### */
	// Preserve REQUEST_ID replay above; new requests share every component lock
	// with ordinary/USOC enrollment writers, in deterministic order.
	$uc107PackStage = 'ACADEMIC_LOCKS';
	$uc107Identities = [];
	foreach ($edicions as $uc107Edition) {
		$uc107Identities[] = [
			'dni' => $textDocumentacio->obtenirText(),
			'curs' => $uc107Edition->obtenirCodiCurs()->obtenirText(),
			'any' => $uc107Edition->obtenirAny()->obtenirNumero(),
			'mes' => $uc107Edition->obtenirMes()->obtenirText(),
		];
	}
	$packLinkSigner = null;
	$uc107PackStage = 'PAYMENT_LINK_PREFLIGHT';
	try {
		if (in_array(getenv('SIF_ENV'), ['development','preproduction'], true)
                || GroupedPaymentAccessToken::productionPermanentAvailable('PACK')) {
			if (!is_callable([GroupedPaymentAccessToken::class, 'enrollmentSigner'])
				|| !is_callable([GroupedPaymentAccessToken::class, 'preflightFailureReason'])) {
				throw new RuntimeException('GROUPED_LINK_RELEASE_OUTDATED');
			}
			$packDb = $connexio->connexio->query('SELECT DATABASE()');
			if (!$packDb || !($packSchema=$packDb->fetch_row())) throw new RuntimeException('GROUPED_LINK_DATABASE_UNAVAILABLE');
			$packDb->free();
			$packLinkSigner = GroupedPaymentAccessToken::enrollmentSigner('PACK',(string)$packSchema[0],(string)$keyEncr);
			$packPayBase = PrismaPayUrls::url('/pagaments/#');
		} elseif (GroupedPaymentTokenPolicy::cutoverEnabled()
            || (getenv('SIF_ENV') === 'production' && strlen((string)$keyEncr) >= 32 && trim((string)$keyEncr) !== '')) {
            // Prefer the authenticated legacy locator (gl1) in PROD without
            // changing gates. Do not extend the short-key REGAL exception to
            // PACK/GRUP or break the existing CBC fallback with cutover OFF.
			GroupedPaymentAccessToken::issuePermanentLegacy(1,'PACK',(string)$keyEncr);
			$packLinkSigner = static fn(int $id): string => GroupedPaymentAccessToken::issuePermanentLegacy($id,'PACK',(string)$keyEncr);
			$packPayBase = PrismaPayUrls::url('/pagaments/#');
		}
	} catch (Throwable $linkFailure) {
		throw new RuntimeException('PACK_PAYMENT_LINK_UNAVAILABLE',503,$linkFailure);
	}
	if (getenv('SIF_ENV')==='production' && $packLinkSigner===null)
		error_log('PACK_PAYMENT_PERMANENT_SECRET_UNAVAILABLE legacy_fallback=1');
	$uc107PackStage = 'ACADEMIC_LOCKS';
	$uc107Attempted = true;
	$uc107Batch = Uc107EnrollmentBatchScope::begin(
		new Uc107MysqliEnrollmentMutexStore($connexio->connexio, $uc087Student), $uc107Identities
	);
	$uc107Engine = $connexio->connexio->prepare(
		"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'"
	);
	if (!$uc107Engine || !$uc107Engine->execute() || !$uc107Engine->bind_result($uc107Storage)
		|| !$uc107Engine->fetch() || strtoupper((string) $uc107Storage) !== 'INNODB') {
		throw new RuntimeException('UC107_INNODB_REQUIRED');
	}
	$uc107Engine->close();
	$uc107Batch->assertOwned();
	$uc107PackStage = 'START_RECEIPTS';
	$uc107Batch->startReceipts($connexio->connexio, 'PACK', $requestId, $requestHash);
	$uc107PackStage = 'ALLOCATE_IDPAG';
	$idPag = $connexio->reserveIdPag();
	$idPagReserved = true;
	$uc107PackStage = 'RECORD_IDPAG';
	$uc107Batch->recordIdpag((int) $idPag);
	// La reserva és persistent i el lock queda alliberat dins reserveIdPag().

	// UC-015 SEC-015-02: new invitation tokens are opt-in until the
	// historical-link TTL/reissue policy is approved. The secret stays private.
	if ($packLinkSigner !== null) {
		$hashIdPag = $packLinkSigner((int)$idPag);
	} else {
		// Historical format only for the inactive cutover/drainage period.
		$ivlen = openssl_cipher_iv_length($cipher);
		$iv = openssl_random_pseudo_bytes($ivlen);
		$ciphertext_raw = openssl_encrypt($idPag, $cipher, $keyEncr, $options=OPENSSL_RAW_DATA, $iv);
		$hmac = hash_hmac('sha256', $ciphertext_raw, $keyEncr, $as_binary=true);
		$hashIdPag = base64_encode($iv . $hmac . $ciphertext_raw);
	}
	// Use a fragment for DEV/PRE; keep the existing production path contract.
	$urlIdPag = ($packPayBase ?? PrismaPayUrls::url('/pagaments/')) . $hashIdPag;

	$titolPack = $textTitolCurs->obtenirText();
	$pagFrac = $textPagFrac->obtenirText();
	$mailing = $textMailing->obtenirText();

	$msg = $templates->getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar2();
	$names_template = array("[URL_PAGAMENT]", "[TITOL]", "[CODI]", "[TYPE]");
	// The PACK bank concept is the verified ID_PACK; IDPAG remains only in the payment URL.
	$names_function   = array($urlIdPag, $titolPack, (string) $idPack, "pack");
	$textManeresPagar = str_replace($names_template, $names_function, $msg);

	$textPagament = '';

	/* ######################################################################### */
	$nom = $textNom->obtenirText();
	$cog = $textCog->obtenirText();
	$nomCognoms = $nom." ".$cog;
	$documentacio = $textDocumentacio->obtenirText();
	$email = $textEmail->obtenirText();
	$telf = $numTelf->obtenirNumero();
	$adreca = $textAdreca->obtenirText();
	$codiPostal = $textCodiPostal->obtenirText();
	$poblacio = $textPoblacio->obtenirText();
	$perfils = $textPerfil->obtenirText();
	if ($textPerfilAltres!=null)  {
		$textPerfilAltres->arreglarParaulaBD('text');
		$perfils .= ': '.$textPerfilAltres->obtenirText();
	}

	$titulacions = $textTitulacio->obtenirText();
	if ($textTitulacioAltres!=null)  {
		$textTitulacioAltres->arreglarParaulaBD('text');
		$titulacions .= ', '.$textTitulacioAltres->obtenirText();
	}
	else if ($textTitulacioSecundaria!=null)  {
		$textTitulacioSecundaria->arreglarParaulaBD('text');
		$titulacions .= ', '.$textTitulacioSecundaria->obtenirText();
	}
	else if ($textTitulacioEstudiant!=null)  {
		$textTitulacioEstudiant->arreglarParaulaBD('text');
		$titulacions .= ', '.$textTitulacioEstudiant->obtenirText();
	}

	if ($textTbTitulacio!=null)  {
		$textTbTitulacio->arreglarParaulaBD('text');
		$titulacions .= ', També tinc la titulació de: '.$textTbTitulacio->obtenirText();
	}

	$conegut = $textConegut->obtenirText();
	if ($textComentaris != null)
		$comentaris = $textComentaris->obtenirText();

	/* ######################################################################### */

	/* ######################################################################### */
	$msg = $templates->getTemplate_Dades_RequadreDadesPersonals(1);
	$names_template = array("[NOM_ALUMNE]", "[COG_ALUMNE]", "[DNI_ALUMNE]", "[EMAIL_ALUMNE]",
		"[TEL_ALUMNE]", "[ADRECA_ALUMNE]", "[CP_ALUMNE]", "[POBLACIO_ALUMNE]");
	$names_function   = array($nom, $cog, $documentacio, $email, $telf, $adreca, $codiPostal, $poblacio);
	$reqDadesAlumne = str_replace($names_template, $names_function, $msg);

	$msg = $templates->getTemplate_Inscripcions_EnviamentPack($pagFrac, $titolDocencia,
	$esAlumne, $datai, $mailing, $textTitulacioEstudiant);
	$names_template = array("[NOM_ALUMNE]", "[TITOL]", "[CURSOS_PACK]",
	"[DATAF_LLARGA]", "[PAY_ORIG_ALUMNE]", "[PAY_PACK_ALUMNE]",
	"[TEXT_DADES_ALUMNE]", "[TEXT_DESC_ALUMNE]", "[TEXT_MANERES_PAGAR]");
	$names_function   = array($nom, $titolPack, $datesRealitzacioCursos,
		$dataFiLlarga, $preuCursos, $preuPack,
		$reqDadesAlumne, '', $textManeresPagar);
	$missatge = str_replace($names_template, $names_function, $msg);

	$msg = $templates->getTemplate_Inscripcions_EnviamentPackShort($mailing, $pagFrac);
	$names_template = array("[NOM_ALUMNE]", "[COG_ALUMNE]", "[DNI_ALUMNE]",
		"[EMAIL_ALUMNE]",	"[TEL_ALUMNE]", "[ADRECA_ALUMNE]", "[CP_ALUMNE]",
		"[POBLACIO_ALUMNE]", "[PERFIL_ALUMNE]", "[TITULACIO_ALUMNE]", "[TITOL]",
		"[DATAI_DATAF]", "[CONEGUT_ALUMNE]", "[PAY_PACK_ALUMNE]","[COMENTARIS_ALUMNE]",
		"[IDPAG_PAY]", "[URL_PAGAMENT]");
	$names_function   = array($nom, $cog, $documentacio, $email, $telf, $adreca,
	$codiPostal, $poblacio, $perfils, $titulacions, $titolPack, $datesRealitzacioCursos,
	$conegut, $preuPack, $comentaris, $idPag, $urlIdPag);
	$msgInsc = str_replace($names_template, $names_function, $msg);

	$subjectMailInsc = "Inscripció pack P".$idPack." - ".$documentacio;
	if ($comentaris != '') $subjectMailInsc .= " + O";

	/* ######################################################################### */


	/* ######################################################################### */

	$subject = "Inscripció al pack ".$titolPack;

	// DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01: these three
	// *internal recovery* emails intentionally precede the enrollment INSERT.
	// They are distinct from post-commit confirmations and must not be moved.
	$nomFromHead = 'Secretaria PrisMa';
	$correuFromHead = 'inscripcions@formacio.prisma.cat';
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;

	$nomTo = 'Secretaria PrisMa';
	$correuTo = 'inscripcions@formacio.prisma.cat';
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$uc107PackStage = 'PRE_INSERT_SMTP';
	$packDevMock = getenv('SIF_ENV') === 'development'
		&& strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE'))) === 'mock';
	$packPrecommitMailFailed = 0;
	$mailCopiaInsc = new MailSMTPComvive($usernameInsc, $passwordInsc, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subjectMailInsc, $msgInsc);
	if (!$packDevMock && !$mailCopiaInsc->enviat()) {
		++$packPrecommitMailFailed;
		error_log('UC015_PACK_PREINSERT_MAIL_REVIEW slot=SHORT');
	}

	$nomFromHead = 'Secretaria PrisMa';
	$correuFromHead = 'secretaria@prisma.cat';
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;

	$nomTo = "PrisMa Secretaria";
	$correuTo = "resguard.secretaria@formacio.prisma.cat";
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$subject2 = "Inscripció al pack ".$titolPack." ".$dataInsc;

	$mailCopiaSecre = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject2, $missatge);
	if (!$packDevMock && !$mailCopiaSecre->enviat()) {
		++$packPrecommitMailFailed;
		error_log('UC015_PACK_PREINSERT_MAIL_REVIEW slot=RESGUARD');
	}

	$nomTo = 'Secretaria PrisMa';
	$correuTo = 'inscripcions@formacio.prisma.cat';
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$mailCopiaSecre = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject, $missatge);
	if (!$packDevMock && !$mailCopiaSecre->enviat()) {
		++$packPrecommitMailFailed;
		error_log('UC015_PACK_PREINSERT_MAIL_REVIEW slot=SECRETARIA');
	}

	/* ######################################################################### */
	$nomBD = $textNom->obtenirText();
	$cogBD = $textCog->obtenirText();
	$nomCognomsBD = $nomBD." ".$cogBD;
	$documentacioBD = $textDocumentacio->obtenirText();
	$emailBD = $textEmail->obtenirText();
	$telfBD = $numTelf->obtenirNumero();
	$adrecaBD = $textAdreca->obtenirText();
	$codiPostalBD = $textCodiPostal->obtenirText();
	$poblacioBD = $textPoblacio->obtenirText();
	$perfilsBD = $textPerfil->obtenirText();
	if ($textPerfilAltres!=null)  {
		$textPerfilAltres->arreglarParaulaBD('text');
		$perfilsBD .= ': '.$textPerfilAltres->obtenirText();
	}
	$titulacionsBD = $textTitulacio->obtenirText();
	if ($textTitulacioAltres!=null)  {
		$textTitulacioAltres->arreglarParaulaBD('text');
		$titulacionsBD .= ': '.$textTitulacioAltres->obtenirText();
	}
	else if ($textTitulacioSecundaria!=null)  {
		$textTitulacioSecundaria->arreglarParaulaBD('text');
		$titulacionsBD .= ', '.$textTitulacioSecundaria->obtenirText();
	}
	else if ($textTitulacioEstudiant!=null)  {
		$textTitulacioEstudiant->arreglarParaulaBD('text');
		$titulacionsBD .= ', '.$textTitulacioEstudiant->obtenirText();
	}
	if ($textTbTitulacio!=null)  {
		$textTbTitulacio->arreglarParaulaBD('text');
		$titulacionsBD .= ', També tinc la titulació de: '.$textTbTitulacio->obtenirText();
	}

	$conegutBD = $textConegut->obtenirText();;

	$comentarisBD = '';
	if ($textComentaris!=null) $comentarisBD = $textComentaris->obtenirText();

	// UC-015: l'ecommerce de packs no crea fraccionament. Les excepcions es gestionen per intranet.
	$pagFraccBD = 0;

	if ($mailing=='Registred') $mailingBD = 'X';
	else if ($mailing=='Yes') $mailingBD = '1';
	else $mailingBD = '0';

	// $usuariBD was validated before the new receipt/IDPAG/SMTP path.

	$perenne = 'X';

	// Student document classification is committed atomically with the enrollment.
    $uc087StudentType = $uc087Student['type'];
    $uc087Issuer = $uc087Student['country'];
    $insertBD = "INSERT INTO inscripcions (ANY, MES, CURS, DATA_INSC, NOM, COGNOMS,
					 CORREU, DNI, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT, ADRECA, Codi_Postal, POBLACIO, PERFIL, TITULACIO,
					 TELEFON, COMENTARIS, FRACCIONAT, INSC_MAILING,
					 A_PAGAR, USUARI, IDPAG, PERENNE, CONEGUT, TIPUS_INSC, OBSERVACIONS)
					 VALUES (?,?,?,CURRENT_TIME,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
	$uc107PackStage = 'BEGIN_TRANSACTION';
	$connexio->beginTransaction();
	$packTransactionStarted = true;

	$uc107PackStage = 'PREPARE_INSERT';
	if ( $stmt=$connexio->prepare($insertBD) ) {
		$stmt->bind_param("dsssssssssssssdsdsssissss", $anyEd, $mesEd, $codiCursEd,
			$nomBD, $cogBD, $emailBD, $documentacioBD, $uc087StudentType, $uc087Issuer, $adrecaBD, $codiPostalBD, $poblacioBD,
			$perfilsBD, $titulacionsBD, $telfBD, $comentarisBD, $pagFraccBD, $mailingBD,
			$preuCurs, $usuariBD, $idPag, $perenne, $conegutBD, $tipusInsc, $observacions);

		$totalPackLinesCents = 0;
		$tipusInsc = 'P';
		$uc107PackStage = 'INSERT_COMPONENT';
		for ( $i=0; $i<count($edicions); $i++ ) {
			$edicio = $edicions[$i];

			/* Omplo les dades necessaries obtenides de l'edicio */
			$anyEd = $edicio->obtenirAny()->obtenirNumero();
			$mesEd = $edicio->obtenirMes()->obtenirText();
			$codiCursEd = $edicio->obtenirCodiCurs()->obtenirText();

			/*
			 * Reutilitzo exactament el snapshot autoritatiu de preus validat
			 * abans d'iniciar la transacció. No es rellegeix la taula preu
			 * entre la validació comercial i la persistència del PACK.
			 */
			$priceLine = $packPriceAllocation['lines'][$i] ?? null;
			if (!is_array($priceLine)) {
				throw new Exception('', 2916);
			}
			$preuCursOriginal = $priceLine['original'];
			$preuCurs = $priceLine['payable'];
			$descompteCurs = $priceLine['discount'];
			$descomptePct = $priceLine['discount_percent'];
			$totalPackLinesCents += $priceLine['payable_cents'];

			/* Snapshot comercial mínim per no reconstruir ordre/imports després del cobrament. */
			$observacions = sprintf(
				'PACK|%s PACK_ORDINAL|%d PACK_BASE|%s PACK_DISCOUNT|%s PACK_DISCOUNT_PCT|%s PACK_TOTAL|%s RID|%s RH1|%s',
				$idPack,
				$i + 1,
				$preuCursOriginal,
				$descompteCurs,
				$descomptePct,
				$preuCurs,
				$requestId,
				$requestHash
			);

			$uc107Batch->assertOwned();
			if (!$stmt->execute()) {
				throw new Exception('',2915);
			}
			$uc107LastPackId = (int) $connexio->lastInsertId();
			$uc107PackStage = 'COMPLETE_RECEIPT';
			$uc107Batch->completeReceipt(
				['dni'=>$documentacioBD,'curs'=>$codiCursEd,'any'=>$anyEd,'mes'=>$mesEd],
				$uc107LastPackId
			);
		}

		$uc107PackStage = 'CENTS_CHECK';
		if ($totalPackLinesCents !== $preuPackCents) {
			throw new Exception('',2915);
		}

		$idInserit = $uc107LastPackId;
		$connexio->closeStmt();
		// A confirmation encoder failure must roll back, not leave a committed PACK with an empty 200.
		$uc107PackStage = 'CONFIRMATION_TOKEN';
		$hashIdInserit = uc015PackConfirmationHash($idInserit, $keyEncr);
		$uc107Batch->assertOwned();
		// A network loss while COMMIT is in flight has an unknown outcome.
		// Preserve an explicit REVIEW signal instead of inviting a new IDPAG.
		$packCommitAttempted = true;
		$uc107PackStage = 'COMMIT';
		$connexio->commitTransaction();
		$packTransactionStarted = false;
		$packEnrollmentCommitted = true;
		$uc107PackStage = 'ACK_RECEIPTS';
		$uc107Batch->confirmPersisted((int) $idInserit);
		$uc107Acknowledged = true;
		try {
			$connexio->releaseNamedLock($packRequestLockName);
			$packRequestLockReserved = false;
		} catch (Throwable $unlockFailure) {
			// The receipt is acknowledged: still return its confirmation; finally retries cleanup.
			error_log('UC015_PACK_ACK_UNLOCK_FAILED');
		}
	}
	else {
		throw new Exception('',2915);
	}


    // A recovered/replayed PACK receipt must never issue a fresh-session grant.
    if ($uc107Acknowledged && $packEnrollmentCommitted) {
        try {
            require_once PrismaWebLayout::path('inc/FreshConfirmationTicket.php');
            $freshTicket = FreshConfirmationTicket::issue(
                'PACK', (int)$idPag, (int)$idInserit, (string)$hashIdInserit
            );
            if ($freshTicket !== null) {
                header('X-Prisma-Fresh-Confirmation-Ticket: ' . $freshTicket);
            }
        } catch (Throwable $freshError) {
            error_log('FRESH_CONFIRMATION_PACK_ISSUE_UNAVAILABLE');
        }
    }

	echo $hashIdInserit;

	// The 3 mandated internal recovery emails have already been attempted
	// before INSERT (DEC-IDPAG). These are the 3 distinct confirmation
	// notices and only run after the durable PACK transaction commits.
	// Send before optional mailing/location writes: their failure must not
	// suppress a confirmed student's receipt.
	$packPostCommitMails = [
		[$username, $password, $nameUser, $username, $nomCognoms, $email,
			'Inscripcions PrisMa', 'inscripcions.prisma@gmail.com',
			$subjectMailInsc, $msgInsc],
		[$username, $password, $nameUser, $username, $nomCognoms, $email,
			'PrisMa Secretaria', 'resguard.secretaria@formacio.prisma.cat',
			$subject2, $missatge],
		[$username, $password, $nameUser, $username, $nomCognoms, $email,
			$nomCognoms, $email, $subject, $missatge],
	];
	$packMailResult = PackEnrollmentPostCommitMailer::deliver(
		$packEnrollmentCommitted,
		$packPostCommitMails,
		static fn (array $args): MailSMTPComvive => new MailSMTPComvive(...$args),
		$packDevMock
	);
	if ($packMailResult['failed'] > 0) {
		// Legacy operations tag: a committed enrollment must not be rolled back.
		error_log('UC015_PACK_POSTCOMMIT_MAIL_REVIEW failed=' . $packMailResult['failed']);
	}
	if ($packMailResult['failed'] > 0 || $packPrecommitMailFailed > 0
		|| getenv('SIF_ENV') === 'development') {
		// SMTP accepted is never proof of mailbox delivery. No credentials,
		// destinations, document IDs or bearer tokens enter the diagnostics.
		error_log('UC015_PACK_MAIL_STATUS pre_failed=' . $packPrecommitMailFailed
			. ' post_attempted=' . $packMailResult['attempted']
			. ' post_accepted=' . $packMailResult['accepted']
			. ' post_mocked=' . $packMailResult['mocked']
			. ' post_failed=' . $packMailResult['failed']);
	}
	if (getenv('SIF_ENV') === 'development') {
		$packDevMailMode = strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE')));
		if (in_array($packDevMailMode, ['mock', 'sink', 'redirect'], true)) {
			header('X-Prisma-Enrollment-Mail-Mode: ' . strtoupper($packDevMailMode));
			$packMailHandoff = $packDevMock ? 'NOT_SENT'
				: (($packPrecommitMailFailed > 0 || $packMailResult['failed'] > 0)
					? 'SMTP_FAILURE_REVIEW' : 'TRANSPORT_ACCEPTED_NOT_DELIVERED');
			header('X-Prisma-Enrollment-Mail-Handoff: ' . $packMailHandoff);
		}
	}

	if ($mailingBD == '1') {
		$cnsMailing = "SELECT ID FROM mailing WHERE MAIL=?";
			if ( $stmt=$connexio->prepare($cnsMailing) ) {
			$stmt->bind_param("s", $emailBD);
			$stmt->execute();
			$stmt->store_result();
			if ( $stmt->num_rows <= 0 ) {
				$connexio->closeStmt();

				$insertMailing = "INSERT INTO mailing (mail, nom, usuari) VALUES (?, ?, ?)";
				$stmt=$connexio->prepare($insertMailing);
				$stmt->bind_param("sss", $emailBD, $nomBD, $usuariBD);
				if (!$stmt->execute()) {
					throw new RuntimeException('PACK_POSTCOMMIT_MAILING_INSERT_FAILED');
				}
			}
			$connexio->closeStmt();
		}
      else {
         throw new Exception('',2917);
      }
	}

	$cnsPoble = "SELECT ID FROM poblacions WHERE CP=? AND POBLE=?";
	if ( $stmt=$connexio->prepare($cnsPoble) ) {
		$stmt->bind_param("ds", $codiPostalBD, $poblacioBD);
		$stmt->execute();
		$stmt->store_result();
		if ( $stmt->num_rows <= 0 ) {
			$connexio->closeStmt();

			$insertMailing = "INSERT INTO poblacions_validar (CP, POBLE) VALUES (?,?)";
			$stmt=$connexio->prepare($insertMailing);
			$stmt->bind_param("ds", $codiPostalBD, $poblacioBD);
			if (!$stmt->execute()) {
				throw new RuntimeException('PACK_POSTCOMMIT_LOCATION_INSERT_FAILED');
			}
		}
		$connexio->closeStmt();
	}
	else {
		throw new Exception('',2918);
	}

	$connexio->desconectarBD();

}
catch(Throwable $e) {
	$packDiagnostic = uc015PackDiagnostic($e, $uc107PackStage, $uc107Attempted, $packEnrollmentCommitted);
	$packLog = 'UC015_PACK_FAILURE';
	foreach ($packDiagnostic as $name => $value) $packLog .= ' ' . $name . '=' . $value;
	error_log($packLog . ' build=UC107-PACK-20261230-04');
	header('X-Prisma-Enrollment-Incident: ' . $packDiagnostic['ref']);
	// Classify the ORIGINAL failure before lock/journal cleanup may wrap it.
	// Do not log raw Throwable messages (mysqli may include SQL/PII).
	if ($e instanceof mysqli_sql_exception) {
		$packSqlState = method_exists($e, 'getSqlState') ? (string) $e->getSqlState() : '';
		if (preg_match('/^[A-Z0-9]{5}$/D', $packSqlState) !== 1) $packSqlState = 'UNKNOWN';
		error_log('UC015_PACK_SQL_FAILURE stage=' . $uc107PackStage
			. ' errno=' . (int) $e->getCode() . ' sqlstate=' . $packSqlState);
	}
	if ($uc107PackStage === 'PRE_INSERT_SMTP') {
		error_log('UC015_PACK_PREINSERT_SMTP_EXCEPTION class=' . get_class($e));
	}
	$uc107FailureClass = get_class($e);
	$uc107FailureCode = (int) $e->getCode();
	$uc107FailureTag = $e->getMessage();
	if (preg_match('/^(?:UC087|UC106|UC107|PACK|WEB_DEV_SMTP)_[A-Z0-9_]{1,90}$/D', $uc107FailureTag) !== 1
		&& !in_array($uc107FailureTag, ['CUR010_EDITION_EXCLUDED', 'CUR010_EDITION_BUSY'], true)) {
		$uc107FailureTag = 'UNCLASSIFIED';
	}
	// Invalid POST structure is a client input error. It has no side effect:
	// the request fingerprint is calculated before the DB is even opened.
	if ($e instanceof InvalidArgumentException && $e->getCode() === 422
		&& !isset($connexio) && !$idPagReserved && !$packTransactionStarted && !$uc107Attempted) {
		http_response_code(422);
		echo 'Error: dades de la inscripció PACK invàlides.';
		return;
	}
	if ($packTransactionStarted && isset($connexio)) {
		try { $connexio->rollbackTransaction(); }
		catch (Throwable $rollbackFailure) { error_log('UC107_PACK_ROLLBACK_FAILED'); }
		$packTransactionStarted = false;
	}
	$uc107CleanupFailed = false;
	if ($uc107Batch !== null) {
		try { $uc107Batch->release($e); }
		catch (Throwable $cleanup) {
			$uc107CleanupFailed = true;
			$e = $cleanup;
		}
	}
	if ($packEnrollmentCommitted && !$uc107Acknowledged) {
		// The N academic rows may already be durable. A post-COMMIT UC107
		// receipt acknowledgement failure is NOT an enrollment rollback.
		// Never invite a fresh signup/IDPAG; manual journal review is needed.
		error_log('UC015_PACK_COMMITTED_RECEIPT_REVIEW ' . get_class($e));
		http_response_code(409);
		echo 'La inscripció s’ha registrat però la confirmació està pendent de verificació. Contacta amb secretaria abans de repetir-la.';
	}
	else if ($packCommitAttempted && !$packEnrollmentCommitted) {
		// A failed COMMIT call may have persisted the rows server-side;
		// rollback attempts do not prove that no transaction committed.
		error_log('UC015_PACK_COMMIT_OUTCOME_UNKNOWN ' . get_class($e));
		http_response_code(409);
		echo 'No es pot determinar encara l’estat de la inscripció. Contacta amb secretaria abans de tornar a provar-la.';
	}
	else if ($uc107FailureTag === 'PACK_PAYMENT_LINK_UNAVAILABLE') {
        // Explicit post-replay, pre-UC107 failure only. Retain the same RID.
        if ($uc107PackStage === 'PAYMENT_LINK_PREFLIGHT' && !$uc107Attempted
            && $uc107Batch === null && !$idPagReserved && !$packTransactionStarted
            && !$packCommitAttempted && !$packEnrollmentCommitted && !$uc107CleanupFailed) {
            header('X-Prisma-Enrollment-Result: PREFLIGHT_LINK_NOT_CREATED');
        }
		if ($packRequestLockReserved) {
			try { $connexio->releaseNamedLock($packRequestLockName); } catch (Throwable $unlockFailure) {}
			$packRequestLockReserved = false;
		}
		try { $connexio->desconectarBD(); } catch (Throwable $closeFailure) {}
		http_response_code(503);
		echo 'Error: no s’ha pogut preparar l’enllaç de pagament del pack. No s’ha creat cap matrícula.';
	}
	else if ($uc107FailureTag === 'PACK_SMTP_DEV_CONFIG_UNAVAILABLE'
		|| $uc107FailureTag === 'PACK_SMTP_CREDENTIALS_UNAVAILABLE') {
		// Fail before IDPAG/UC107 SMTP. No legacy renderer or real-recipient fallback.
		error_log('UC015_PACK_SMTP_PREFLIGHT_REFUSED tag=' . $uc107FailureTag);
		if (isset($connexio)) {
			if ($packRequestLockReserved) {
				try { $connexio->releaseNamedLock($packRequestLockName); }
				catch (Throwable $unlockFailure) { error_log('UC015_PACK_SMTP_PREFLIGHT_UNLOCK_FAILED'); }
				$packRequestLockReserved = false;
			}
			try { $connexio->desconectarBD(); } catch (Throwable $closeError) {
				error_log('UC015_PACK_SMTP_PREFLIGHT_CLOSE_FAILED');
			}
		}
		http_response_code(503);
		echo 'Error: el correu d’inscripció no està configurat correctament a proves. Contacta amb Secretaria.';
	}
	else if ($uc087SchemaPreflightPending) {
		// The legacy error renderer sends support mail. Schema unavailability
		// must stop here, including mysqli failures, without SMTP or a false 200.
		error_log('UC087_PACK_SCHEMA_PREFLIGHT_REFUSED ' . get_class($e));
		try { $connexio->desconectarBD(); }
		catch (Throwable $closeFailure) { error_log('UC087_PACK_SCHEMA_CONNECTION_CLOSE_FAILED'); }
		http_response_code(503);
		echo "Error: temporalment no es pot preparar la inscripció al pack. Torna-ho a provar més tard.";
	}
	else if ($uc087PackReplayPending) {
		// A failed replay read must not authorize a new claim or reach the
		// legacy error renderer, which sends support SMTP and writes logs.
		error_log('UC087_PACK_REPLAY_LOOKUP_REFUSED ' . get_class($e));
		if ($packRequestLockReserved) {
			try { $connexio->releaseNamedLock($packRequestLockName); }
			catch (Throwable $unlockFailure) { error_log('UC087_PACK_REPLAY_UNLOCK_FAILED'); }
			$packRequestLockReserved = false;
		}
		try { $connexio->desconectarBD(); }
		catch (Throwable $closeFailure) { error_log('UC087_PACK_REPLAY_CONNECTION_CLOSE_FAILED'); }
		http_response_code(503);
		echo "Error: no es pot confirmar el resultat de la inscripció al pack. Conserva aquesta pestanya i consulta Secretaria abans de tornar-ho a provar.";
	}
	else if ($uc087PackCompositionPending) {
		// A failed current-catalog read is not proof of a smaller PACK.
		// Stop before claims/IDPAG and before the legacy SMTP error renderer.
		error_log('UC087_PACK_COMPOSITION_REFUSED ' . get_class($e));
		if ($packRequestLockReserved) {
			try { $connexio->releaseNamedLock($packRequestLockName); }
			catch (Throwable $unlockFailure) { error_log('UC087_PACK_COMPOSITION_UNLOCK_FAILED'); }
			$packRequestLockReserved = false;
		}
		try { $connexio->desconectarBD(); }
		catch (Throwable $closeFailure) { error_log('UC087_PACK_COMPOSITION_CONNECTION_CLOSE_FAILED'); }
		http_response_code(503);
		echo "Error: temporalment no es pot confirmar la composició del pack. Conserva aquesta pestanya i torna-ho a provar més tard.";
	}
	else if ($e instanceof Uc087LegacyStudentAccountStorageException) {
        error_log('UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_REFUSED ' . get_class($e));
        http_response_code(503);
        echo 'Error: temporalment no es pot preparar la inscripció. Torna-ho a provar més tard.';
    }
    else if ($e instanceof InvalidArgumentException && $e->getCode() === 422
        && $e->getMessage() === 'UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE') {
        http_response_code(422);
        echo 'Error: el format del document és vàlid, però supera la capacitat numèrica del sistema actual. No s’ha creat cap nova inscripció. Contacta amb PrisMa per resoldre la incidència.';
    }
	else if ($e instanceof InvalidArgumentException && $e->getCode() === 422
		&& $e->getMessage() === 'UC087_DOCUMENT_FIELDS_REQUIRED') {
		http_response_code(422);
		echo 'Error: selecciona el tipus i el país emissor del document abans de crear una nova inscripció.';
	}
	else if ($uc107Attempted && !$uc107Acknowledged
		&& $e->getMessage() === 'UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION') {
		// The UC107 academic lock identified incompatible declarations.
		// This is not a document-authenticity investigation.
		error_log('UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION ' . get_class($e));
		http_response_code(409);
		echo "Error: revisa el tipus i el país emissor del document de matrícula. Si les dades són correctes, contacta amb Secretaria per resoldre una coincidència administrativa; no cal enviar cap còpia del document.";
	}
	else if ($uc107Attempted && !$uc107Acknowledged
		&& !$packCommitAttempted && !$packEnrollmentCommitted
		&& !$uc107CleanupFailed
		&& $uc107FailureTag === 'UC107_EXISTING_ACTIVE_ENROLLMENT') {
		// An academic component is already enrolled for this document.
		// This is a verified pre-INSERT duplicate, not a PAY or SMTP failure.
		// Do NOT return an original payment bearer or reveal which course or
		// student matched; invite the student to use the prior email.
		error_log('UC107_PACK_ALREADY_ENROLLED');
		header('Cache-Control: no-store');
		header('X-Prisma-Enrollment-Result: ALREADY_ENROLLED');
		http_response_code(409);
		echo "Ja existeix una inscripció per a algun dels cursos d'aquest pack. Si ja t'hi has inscrit, utilitza l'enllaç de pagament del correu rebut. Si creus que és un error, contacta amb Secretaria.";
	}
	else if ($uc107PackStage === 'ACADEMIC_LOCKS' && $uc107FailureCode === 409
		&& in_array($uc107FailureTag, ['CUR010_EDITION_EXCLUDED', 'CUR010_EDITION_BUSY'], true)
		&& $uc107Attempted && $uc107Batch === null && !$idPagReserved
		&& !$packTransactionStarted && !$packCommitAttempted && !$packEnrollmentCommitted
		&& !$uc107CleanupFailed) {
		// The batch acquires all leases before START_RECEIPTS. Its begin()
		// releases partial scopes on refusal; a failed cleanup is NOT this code.
		// Keep the request RID and do not retry or remove any prior attempts.
		if ($packRequestLockReserved) {
			try {
				$connexio->releaseNamedLock($packRequestLockName);
				$checkLock = $connexio->connexio->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
				if (!$checkLock) throw new RuntimeException('PACK_EDITION_PREFLIGHT_LOCK_PROOF');
				try {
					if (!$checkLock->bind_param('s', $packRequestLockName) || !$checkLock->execute()
						|| !$checkLock->bind_result($stillOwned) || !$checkLock->fetch()
						|| ($stillOwned !== null && (string)$stillOwned !== '0')) {
						throw new RuntimeException('PACK_EDITION_PREFLIGHT_LOCK_PROOF');
					}
				} finally { $checkLock->close(); }
				$packRequestLockReserved = false;
			} catch (Throwable $unlockFailure) {
				$uc107CleanupFailed = true;
				error_log('UC015_PACK_EDITION_PREFLIGHT_UNLOCK_FAILED');
			}
		}
		if (!$uc107CleanupFailed) {
			header('X-Prisma-Enrollment-Result: PREFLIGHT_EDITION_NOT_CREATED');
			echo "Error: una de les edicions del pack no està disponible temporalment. No s'ha creat cap matrícula en aquest intent. Consulta Secretaria.";
		} else {
			echo "Error: no s'ha pogut confirmar la inscripció. Consulta secretaria abans de tornar a provar-ho.";
		}
		http_response_code(409);
	}
	else if ($uc107Attempted && !$uc107Acknowledged) {
		error_log('UC107_PACK_REVIEW_REQUIRED class=' . $uc107FailureClass
			. ' reason=' . $uc107FailureTag . ' code=' . $uc107FailureCode
			. ' stage=' . $uc107PackStage);
		http_response_code(409);
		echo "Error: no s'ha pogut confirmar la inscripció. Consulta secretaria abans de tornar a provar-ho.";
	}
	else if ($packEnrollmentCommitted) {
		// La inscripció principal ja és persistent: no convertir una fallada auxiliar
		// (mailing, poblacions, credencials o correu) en un fals error de navegador.
		error_log('UC-015 PACK post-commit auxiliary failure; code=' . (int) $e->getCode());
	}
	else {
		// An enrollment mutation must never return the legacy HTML error
		// renderer as HTTP 200 or trigger its support SMTP side effects.
		// Keep the request ID for controlled reconciliation; do not imply rollback.
		http_response_code($uc107FailureCode === 404 ? 404 : 503);
		header('Content-Type: text/plain; charset=UTF-8');
		echo 'Error: no s’ha pogut confirmar la inscripció al pack. Conserva aquesta pestanya i consulta Secretaria. Referència: ' . $packDiagnostic['ref'] . '.';
	}
}
finally {
	if ($uc107Batch !== null) {
		try { $uc107Batch->release(); }
		catch (Throwable $cleanup) { error_log('UC107_PACK_UNLOCK_FAILED'); }
	}
	if ($packTransactionStarted && isset($connexio)) {
		try { $connexio->rollbackTransaction(); }
		catch (Throwable $cleanup) { error_log('UC015_PACK_FINAL_ROLLBACK_FAILED'); }
	}
	if ($packRequestLockReserved && isset($connexio)) {
		try { $connexio->releaseNamedLock($packRequestLockName); }
		catch (Throwable $cleanup) { error_log('UC015_PACK_FINAL_UNLOCK_FAILED'); }
	}
}

?>


