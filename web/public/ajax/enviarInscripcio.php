<?php
// Keep HTTP status mutable until the final AJAX response. Legacy PHP includes
// can emit whitespace before the token, so normalize leading/trailing whitespace
// without altering its opaque contents or the HTTP error status.
ob_start(static function (string $body): string { return trim($body); });
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/WebRuntimeSecrets.php');

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('CourseCheckoutToken.php');
require_once PrismaWebLayout::path('inc/Uc107MysqliEnrollmentMutexStore.php');
require_once PrismaWebLayout::path('inc/Uc107EnrollmentWriteScope.php');
require_once PrismaWebLayout::path('inc/Uc107EnrollmentReceipt.php');
require_once PrismaWebLayout::path('inc/Uc107CourseFailureDiagnostic.php');
require_once PrismaWebLayout::path('inc/Uc111JasomEnrollmentLink.php');
require_once PrismaWebLayout::path('inc/Uc111JasomStageOutbox.php');
require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');
require_once PrismaWebLayout::path('inc/Uc087EnrollmentDocumentInput.php');
require_once PrismaWebLayout::path('inc/Uc087LegacyStudentAccount.php');
require_once PrismaWebLayout::path('inc/Uc087EnrollmentSchemaGuard.php');
header('Cache-Control: no-store, private');
// Non-secret build identity on both GET 405 and POST. FTP/OPcache verification
// must not require another enrollment or access to the private configuration.
$uc107HandlerBuild = 'UC107-CURS-PREFLIGHT-20261230-02';
$uc107DiagnosticBuild = defined('Uc107CourseFailureDiagnostic::BUILD')
    ? Uc107CourseFailureDiagnostic::BUILD : 'LEGACY';
header('X-Prisma-Course-Build: ' . $uc107HandlerBuild);
header('X-Prisma-Course-Diagnostic-Build: ' . $uc107DiagnosticBuild);
$uc107Scope = null;
$uc107Attempted = false;
$enrollmentTransactionCommitted = false;
// Fixed diagnostic labels only; never log SQL text, browser payloads or identity.
$uc107SqlStage = 'BEFORE_UC107';

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Date.php');
include PrismaWebLayout::path('Mail.php');
include PrismaWebLayout::path('Template.php');
include PrismaWebLayout::path('MailSMTP.php');
include PrismaWebLayout::path('MailSMTPComvive.php');
include PrismaWebLayout::path('MailSMTPFile.php');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	header('Allow: POST');
	http_response_code(405);
	echo 'Error: mètode no permès. Build: ' . $uc107HandlerBuild . ' / ' . $uc107DiagnosticBuild . '.';
	return;
}

try {
	$uc107SqlStage = 'REQUEST_AUTHORIZATION';
	PublicWebMutationAuthorization::assertSameOriginAjax();
	$uc107SqlStage = 'DOCUMENT_INPUT';
    // UC-087: only document format and issuing country, never authenticity.
    try {
        $uc087Student = Uc087EnrollmentDocumentInput::fromRequest($_POST);
    } catch (InvalidArgumentException $error) {
        http_response_code(422);
        echo 'Error: revisa el tipus, número i país emissor del document de matrícula.';
        return;
    }
	$uc107SqlStage = 'DISCOUNT_ADMISSION';
	// UC-020a: reject malformed type before DB, mutex, IDPAG, SMTP or INSERT.
	require_once PrismaWebLayout::path('inc/CourseRegistrationDevActivation.php');
	$submittedDiscountType = CourseRegistrationDevActivation::parseSubmittedDiscountType(
		$_POST['tipusDescompte'] ?? null
	);
	if ($submittedDiscountType === null) {
		http_response_code(409);
		echo 'Error: el tipus de descompte no es pot confirmar. Torna a calcular el preu.';
		return;
	}
	// UC-020b DEV-only provisional admission is a SEPARATE no-checkout path.
	// Its dedicated writer reserves the canonical IDPAG, without recovery SMTP,
	// payment link, course seat or fiscal record. The feature
	// remains disabled without an explicitly approved category/course policy.
	if (in_array($submittedDiscountType, [5, 6, 7, 8], true)
		&& in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
		&& WebRuntimeSecrets::databaseValue('WEB_DB_NAME') === (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')
		&& getenv('WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED') === '1'
		&& strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) === (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')) {
		require PrismaWebLayout::path('ajax/requestSensitiveDiscountPendingEnrollment.php');
		return;
	}
	// UC-020b: documentary discounts lack the authorized UC-116 case
	// bridge. Deny before opening WEB DB, reserving IDPAG or taking UC-107 lock.
	require_once PrismaWebLayout::path('inc/UC020bSensitiveDiscountAdmission.php');
	$uc020bRejection = UC020bSensitiveDiscountAdmission::rejectionStatus($submittedDiscountType);
	if ($uc020bRejection !== null) {
		http_response_code($uc020bRejection);
		header('Cache-Control: no-store');
		echo 'Error: aquesta sol·licitud de descompte no està disponible.';
		return;
	}

	$uc107SqlStage = 'POSTAL_INPUT';
	require_once PrismaWebLayout::path('inc/PostalAddressValidation.php');
    // A payload from before the address migration can only recover its
    // original UC107 receipt, never create a new enrollment.
    $postalAddress = null;
    $countryBD = null;
    if (array_key_exists('paisDomicili', $_POST)) {
        try {
            $postalAddress = PostalAddressValidation::validate($_POST['paisDomicili'], $_POST['codiPostal'] ?? null, $_POST['poblacio'] ?? null);
            $countryBD = $postalAddress['country'];
        } catch (InvalidArgumentException $error) {
            http_response_code(422);
            echo 'Error: revisa el país de domicili, el codi postal i la població.';
            return;
        }
    }
	$uc107SqlStage = 'FORM_PREPARATION';
	// UC-020: `tipusCurs` es deriva d'informacio.TIPUS_CURS; el navegador no és autoritat.
	$textNom = new Text($_POST['nom']);
	$textCog = new Text($_POST['cog']);
	$textDocumentacio = new Text($uc087Student === null ? $_POST['dni'] : $uc087Student['number']);
	$numTelf = new Numero($_POST['telf']);
	$textEmail = new Text($_POST['email']);
	$textAdreca = new Text($_POST['adreca']);
	$textPerfil = new Text($_POST['perfil']);
	if ( $_POST['perfil'] == "Altres")
		$textPerfilAltres = new Text($_POST['perfilAltres']);
	else
		$textPerfilAltres = null;

	if ( $_POST['perfilCentre'] != '' )
		$textPerfilCentre = new Text($_POST['perfilCentre']);
	else
		$textPerfilCentre = '';

	if ( $_POST['titulacio'] == "Altres") {
		$textTitulacio = new Text($_POST['titulacio']);
		$textTitulacioAltres = new Text($_POST['titulacioAltres']);
		$textTitulacioSecundaria = null;
		$textTitulacioEstudiant = null;
	}
	else if ( $_POST['titulacio'] == "Prof. Ed. Secundària") {
		$textTitulacio = new Text('Ed. Secundària');
		$textTitulacioAltres = null;
		$textTitulacioSecundaria = new Text($_POST['titulacioSecundaria']);
		$textTitulacioEstudiant = null;
	}
	else if ( $_POST['titulacio'] == "Encara no tinc cap titulació, sóc estudiant de") {
		$textTitulacio = new Text('Estudiant');
		$textTitulacioAltres = null;
		$textTitulacioSecundaria = null;
		$textTitulacioEstudiant = new Text($_POST['titulacioEstudiant']);
	}
	else {
		$textTitulacio = new Text($_POST['titulacio']);
		$textTitulacioAltres = null;
		$textTitulacioSecundaria = null;
		$textTitulacioEstudiant = null;
	}
	if ( $_POST['tbTitulacio'] != '')
		$textTbTitulacio = new Text($_POST['tbTitulacio']);
	else
		$textTbTitulacio = null;
	$numAny = new Numero($_POST['any']);
	$textEdicio = new Text($_POST['edicio']);
	$textPagFrac = new Text($_POST['pagFrac']);
	$textNovell = new Text($_POST['novell']);
	$novell = 0;
	if ( $_POST['novell'] == 'yes' ) $novell = 1;
	$textDates = new Text($_POST['dates']);
	$textConegut = new Text($_POST['conegut']);
	if ( $_POST['comentaris'] != '')
		$textComentaris = new Text($_POST['comentaris']);
	else
		$textComentaris = null;
	$textMailing = new Text($_POST['mailing']);
	$numTipusDescompte = new Numero($submittedDiscountType);
	$numPreuCar = new Numero($_POST['preuCar']);
	$numPreuDescompte = new Numero($_POST['preuDescompte']);
	$promocioATrobadaplicada = $_POST['promocioATrobadaplicada'] ?? '';
	$promocioAplicada = $_POST['promocioAplicada'] ?? '';
	// Invalid form types fail before any database access or external effect.
	if (!is_string($promocioAplicada) || !is_string($promocioATrobadaplicada)) {
		http_response_code(400);
		echo 'Error: el codi promocional no és vàlid.';
		return;
	}
	// UNIQUE and MEETING are mutually exclusive before any WEB/IDPAG/SMTP side effect.
	// The authoritative price guard also enforces this deeper in the flow.
	if (trim($promocioAplicada) !== '' && trim($promocioATrobadaplicada) !== '') {
		http_response_code(409);
		echo 'Error: no es poden combinar dos codis promocionals.';
		return;
	}
	$textCodiCurs = new Text($_POST['codiCurs']);
	$textTitolCurs = new Text($_POST['titolCurs']);

	$uc107SqlStage = 'WEB_WRITER_CONFIG';
	$connexio = new ConnexioBBDDSTMT('ENROLLMENT');
	$uc107SqlStage = 'WEB_WRITER_CONNECT';
	$connexio->connectarBD();
	// DEV-only: promotions use non-unique coupon indexes with FOR UPDATE.
	// READ COMMITTED disables the InnoDB gap locks required for a safe claim.
	// Configure only this new WEB-DEV mysqli session, before the UC107 lock,
	// receipt or transaction. Never change GLOBAL or PRE/PROD MySQL settings.
	// The promotion guard still verifies isolation and InnoDB before any write.
	if (($promocioAplicada !== '' || $promocioATrobadaplicada !== '')
		&& in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
		&& $connexio->nomBD === (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')) {
		try {
			if ($connexio->connexio->query(
				'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ'
			) !== true) {
				throw new RuntimeException('COURSE_PROMOTION_SESSION_ISOLATION_SETUP_FAILED');
			}
		} catch (Throwable $isolationError) {
			// No code, identity, SQL or client values in operational logs.
			error_log('UC020A PROMOTION_SESSION_ISOLATION_SETUP_FAILED '
				. get_class($isolationError));
			http_response_code(503);
			$connexio->desconectarBD();
			echo 'Error: ara no es pot validar la promoció. Contacta amb secretaria.';
			return;
		}
	}
	// Reject an incompletely migrated WEB schema before any UC107 lock,
	// IDPAG reservation, outgoing mail or enrollment transaction.
	$uc107SqlStage = 'DOCUMENT_SCHEMA_PREFLIGHT';
	Uc087EnrollmentSchemaGuard::assertReady($connexio->connexio);
	$uc107SqlStage = 'POSTAL_SCHEMA_PREFLIGHT';
	PostalAddressValidation::assertSchema($connexio->connexio, 'inscripcions');
	$uc107SqlStage = 'FORM_PREPARATION';

	$textNom->arreglarParaulaBD('noms');
	$textCog->arreglarParaulaBD('noms');
	$textDocumentacio->arreglarParaulaBD('text_maj');
	$textEmail->arreglarParaulaBD('email');
	$textAdreca->arreglarParaulaBD('text');
	$textPerfil->arreglarParaulaBD('text_no_mod');
	$textTitulacio->arreglarParaulaBD('text_no_mod');
	$textEdicio->arreglarParaulaBD('text_no_mod');
	$textPagFrac->arreglarParaulaBD('text');
	$textDates->arreglarParaulaBD('text_min');
	$textConegut->arreglarParaulaBD('text_no_mod');
	if ($textComentaris != null) $textComentaris->arreglarParaulaBD('text');
	$textMailing->arreglarParaulaBD('text');
	$textCodiCurs->arreglarParaulaBD('text_maj');
	$textTitolCurs->arreglarParaulaBD('text_no_mod');

	$tipusDescompte = $numTipusDescompte->obtenirNumero();

	$dataInsc = date('d')."-".date('m')."-".date('Y')." ".date('H').":".date('i');

	$templates = new Template();

	/* ######################################################################### */
	$uc107SqlStage = 'COURSE_INFO_SELECT';
	$cnsINFO = "SELECT DISTINCT TITOL, TIPUS_CURS FROM informacio WHERE CODI_CURS=? AND ESTAT=1 LIMIT 2";
	$stmt=$connexio->prepare($cnsINFO);
	$stmt->bind_param("s", $codiCurs);
	$codiCurs = $textCodiCurs->obtenirText();
	try {
        if (!$stmt->execute() || !$stmt->store_result()) {
            throw new RuntimeException('COURSE_INFO_RESULT_BUFFER_FAILED');
        }
        if ((int)$stmt->num_rows !== 1 || !$stmt->bind_result($titol, $tipusCursServidor)
            || $stmt->fetch() !== true || !is_string($titol) || trim($titol) === ''
            || $tipusCursServidor === null) {
            throw new RuntimeException('COURSE_INFO_NOT_UNIQUE_OR_INVALID');
        }
        $tipusCurs = (string) $tipusCursServidor;
    } finally { $connexio->closeStmt(); }

	$textTitolCurs = new Text($titol);
	$textTitolCurs->arreglarParaulaBD('text_no_mod');

	/* ######################################################################### */
	$uc107SqlStage = 'PAYMENT_LINK_PREFLIGHT';
	//consulta per buscar la key de prisma $key
	$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
	$stmt=$connexio->prepare($cnsParam);
	$stmt->bind_param("s", $tipusParam);
	$tipusParam = 'keyEncriptar';
	// Validate the academic/replay key before acquiring UC107 or reading prior receipts.
	if (!$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1
		|| !$stmt->bind_result($keyEncr) || $stmt->fetch() !== true
		|| !is_string($keyEncr) || trim($keyEncr) === '') {
		$connexio->closeStmt();
		throw new RuntimeException('COURSE_INVITATION_KEY_INVALID', 503);
	}
	$connexio->closeStmt();

	$cipher = "AES-128-CBC";
	// UC107: possession of the original random capability is required for replay.
	$uc107Attempted = true;
	$uc107SqlStage = 'UC107_LOCK_AND_RECEIPT';
	$uc111NeedsLink = Uc111JasomEnrollmentLink::applies(
		$textCodiCurs->obtenirText(), $novell === 1
	);
	$uc107Identity = ['dni' => $textDocumentacio->obtenirText(), 'curs' => $textCodiCurs->obtenirText(), 'any' => $numAny->obtenirNumero(), 'mes' => $textEdicio->obtenirText()];
	// Only CURS opts into complete buffered single-row GET_LOCK/IS_USED_LOCK reads.
	$uc107Store = new Uc107MysqliEnrollmentMutexStore($connexio->connexio, $uc087Student, [], true);
	$uc107Scope = Uc107EnrollmentWriteScope::acquire($uc107Store, $uc107Identity);
	$uc107Scope->assertOwned();
	if ($uc111NeedsLink) {
		// Both JASOM rows and the staging intent must roll back with UC107.
		// Fail closed on missing/MyISAM tables before durable IDPAG or SMTP.
		Uc111JasomEnrollmentLink::assertTransactionalTables($connexio->connexio);
		Uc111JasomStageOutbox::assertReady($connexio->connexio);
	}
	$uc107Attempt = new Uc107EnrollmentReceipt(
		$connexio->connexio, $uc107Store->databaseScope(), $uc107Identity, 'CURS', $_POST
	);
	$uc107Replay = $uc107Attempt->begin((string) $keyEncr);
	if ($uc107Replay !== null) {
		if ($uc111NeedsLink) {
			// A stale legacy receipt cannot fabricate a missing JASOM link.
			Uc111JasomEnrollmentLink::assertReplayLink(
				$connexio->connexio, $uc107Attempt->enrollmentId()
			);
			Uc111JasomStageOutbox::assertReplayQueued(
				$connexio->connexio, $uc107Attempt->enrollmentId()
			);
		}
		$uc107Scope->confirmPersisted($uc107Attempt->enrollmentId());
		$uc107Scope->release();
		$connexio->desconectarBD();
		echo $uc107Replay;
		return;
	}



    // Legacy input is recovery-only: no original receipt means no new claim.
    if ($postalAddress === null) {
        $uc107Scope->release();
        $connexio->desconectarBD();
        http_response_code(422);
        echo 'Error: selecciona el país de domicili i torna a enviar el formulari.';
        return;
    }
    Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($uc087Student);
    // Preserve the current numeric account mapping without overflow or a float.
    Uc087LegacyStudentAccount::assertStorageReady($connexio->connexio);
    $usuariBD = Uc087LegacyStudentAccount::fromDocument($uc087Student['number']);

    // After a proven UC-107 replay, check the same academic key under its
    // existing named lock before IDPAG/SMTP. Identical numbers with distinct
    // type/issuer fail closed; matching rows remain legacy duplicates.
    $uc107Scope->assertOwned();
    if ($uc107Store->hasMatchingEnrollment($uc107Identity)) {
        throw new RuntimeException('UC107_EXISTING_ACTIVE_ENROLLMENT');
    }
    $uc107Scope->assertOwned();

/* ######################################################################### */
	$datesRealitzacio = $textDates->obtenirText();

	$cnsDatesCurs = "SELECT ID_CURS, DATAI, DATAF, HORES, DATA_RESOL, ID_PREU, ESTAT FROM curs WHERE CURS=? AND ANY=? AND MES=?";
	$stmt=$connexio->prepare($cnsDatesCurs);
	$stmt->bind_param("sds", $codiCurs, $any, $mes);
	$codiCurs = $textCodiCurs->obtenirText();
	$any = $numAny->obtenirNumero();
	$mes = $textEdicio->obtenirText();
	$stmt->execute();
	if (!$stmt->store_result()) throw new RuntimeException('COURSE_DATES_RESULT_BUFFER_FAILED');
	$stmt->bind_result($idCursServidor, $datai, $dataf, $hores, $data_resol, $idPreuServidor, $cursEstatServidor);
	$stmt->fetch();
	$connexio->closeStmt();

	/* ######################################################################### */
	$titolDocencia = 0;
	if ($textPerfil->obtenirText()=='Consulta privada' ||
		 $textPerfil->obtenirText()=='No estic treballant' ||
		 $textPerfil->obtenirText()=='Altres') {
		$titolDocencia = 1;
	}

	/* ######################################################################### */
	$textHasRealitzatCurs='';
	//Buscar si el usuari XXX ha realitzat el curs xxx
	$documentacio = $textDocumentacio->obtenirText();
	$historyNumber = $uc087Student['number'] ?? strtoupper(trim($documentacio));
	$historyType = $uc087Student['type'] ?? null;
	$historyIssuer = $uc087Student['country'] ?? null;
	$cnsInsc = "SELECT i.ANY, i.MES FROM inscripcions i WHERE i.CURS=? AND i.GENERAT=1 AND BINARY UPPER(TRIM(i.DNI)) = BINARY ?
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
        ))";
   $stmt=$connexio->prepare($cnsInsc);
   if (!$stmt || !$stmt->bind_param("ssssss", $codiCurs, $historyNumber, $historyType, $historyIssuer, $historyType, $historyIssuer)
       || !$stmt->execute() || !$stmt->store_result()) {
       throw new RuntimeException('ACADEMIC_HISTORY_QUERY_FAILED', 503);
   }
	if ($stmt->num_rows > 0) {
		$stmt->bind_result($anyReal, $mesReal);
		$stmt->fetch();
	   $connexio->closeStmt();

		$cnsTitol = "SELECT NOM_CURS FROM curs WHERE CURS=? AND ANY=? AND MES=?";
	   $stmt=$connexio->prepare($cnsTitol);
	   $stmt->bind_param("sds", $codiCurs, $anyReal, $mesReal);
	   $stmt->execute();
		if (!$stmt->store_result()) throw new RuntimeException('COURSE_PREVIOUS_TITLE_RESULT_BUFFER_FAILED');
		$stmt->bind_result($titolReal);
		$stmt->fetch();
		$connexio->closeStmt();

		$objMes = new Text($mesReal);
		$textMesReal = $objMes->obtenirMesLlarg();

		$textHasRealitzatCurs = "<p>Ja has realitzat el curs <strong>".$titolReal."</strong> ";
		$textHasRealitzatCurs .= "en l'edició <strong>".$textMesReal."</strong> ";
		$textHasRealitzatCurs .= "de l'any <strong>".$anyReal."</strong>.</p>";
	} else {
		$connexio->closeStmt();
	}

	/* ######################################################################### */
	if ($tipusDescompte == 0) $textAlumne='';
	else if ($tipusDescompte == 1) $textAlumne=' (per ser alumne/a de PrisMa)';
	else if ($tipusDescompte == 2) $textAlumne=" (per ser titular d'un Carnet Jove)";
	else if ($tipusDescompte == 3) $textAlumne=' (per ser alumne/a de PrisMa)';

	if ( $promocioATrobadaplicada != '' ) {
		$textAlumne = ' (per haver utilitzat el codi de descompte '.explode('|', $promocioATrobadaplicada)[0].")";
	}
	if ( $promocioAplicada != '' ) {
		$textAlumne = ' (per haver utilitzat el codi promocional '.explode('|', $promocioAplicada)[0].")";
	}

	// WEB-DEV on web_dev uses the authoritative price check for test enrollments
	// by default. Set WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=0 for rollback.
	// PRE/PROD remain explicit opt-in; no credit or promotional fiscal cutover
	// is granted by this flag.
	$approvedPrice = null;
	$promotion = null;
	$edicio = $textEdicio->obtenirText();
	$titolCurs = $textTitolCurs->obtenirText();
	$pagFrac = $textPagFrac->obtenirText();
	// Must decide DEV mail isolation BEFORE reserving IDPAG and before the
	// mandatory internal recovery SMTP (which stays before INSERT).
	if (getenv('SIF_ENV') === 'development'
		&& !in_array(strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE'))),
			['mock', 'sink', 'redirect'], true)) {
		http_response_code(503);
		$uc107Scope->release();
		$connexio->desconectarBD();
		echo 'Error: el correu de proves de DEV encara no està configurat.';
		return;
	}
	// Before allocating IDPAG or sending recovery mail, ensure DEV test
	// delivery cannot fall back to a real learner/secretary address.
	if (getenv('SIF_ENV') === 'development'
		&& strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE'))) === 'redirect') {
		$testInbox = trim((string) getenv('WEB_DEV_SMTP_TEST_RECIPIENT'));
		if ($testInbox === '' || filter_var($testInbox, FILTER_VALIDATE_EMAIL) === false
			|| strpbrk($testInbox, "\r\n") !== false) {
			http_response_code(503);
			$uc107Scope->release();
		$connexio->desconectarBD();
			echo 'Error: falta configurar el destinatari del correu de proves.';
			return;
		}
	}
	$creditRequested = trim((string) ($_POST['aplicarSaldo'] ?? '0'));
	$creditSelected = trim((string) ($_POST['saldoSeleccionat'] ?? ''));
	$creditAmount = trim((string) ($_POST['importSaldoSollicitat'] ?? ''));
	if ($creditRequested !== '0' || $creditSelected !== '' || $creditAmount !== '') {
		http_response_code(409);
		$uc107Scope->release();
		$connexio->desconectarBD();
		echo 'Error: el pagament amb saldo encara no està disponible.';
		return;
	}
	require_once PrismaWebLayout::path('inc/CourseRegistrationDevActivation.php');
	// UC-020a: if CJ is claimed, verify entitlement even when general pricing is OFF.
	// The mutex/receipt replay from UC-106/107 are preserved before this check.
	$uc020dPricingEnabled = CourseRegistrationDevActivation::pricingFromEnvironment();
	if ($uc111NeedsLink && !$uc020dPricingEnabled) {
		// Do not freeze a browser/legacy amount as a trusted JASOM quote.
		// Requires the existing authoritative-pricing gate, never enables it.
		throw new RuntimeException('UC111_STAGE_AUTHORITATIVE_PRICE_REQUIRED');
	}
	$temporalOffer = false;
	$temporalPreviewProof = null;
	$temporalLockedProof = null;
	$temporalNetAmount = null;
	$stackedPromotion = false;
	// A flag rollback must never resurrect the legacy browser-priced coupon.
	// Keep UC-107's academic lock/receipt and release on a blocked attempt.
	if (CourseRegistrationDevActivation::promoBlockedByPricingRollback(
		$uc020dPricingEnabled, $promocioAplicada, $promocioATrobadaplicada
	)) {
		http_response_code(409);
		$uc107Scope->release();
		$connexio->desconectarBD();
		echo 'Error: els codis promocionals requereixen validació del preu al servidor.';
		return;
	}
	if (CourseRegistrationDevActivation::mustValidateSubmittedDiscount(
		$uc020dPricingEnabled,
		$tipusDescompte
	) || $submittedDiscountType === 4 || $uc111NeedsLink) {
		// Preserve main UC019: never restore browser-priced affiliation
		// merely because the broader WEB pricing rollout was disabled.
		// Authoritative pre-INSERT price: browser values are only compared, never
		// persisted as the source of truth. Reserve IDPAG only after this passes.
		require_once PrismaWebLayout::path('inc/CourseRegistrationPriceGuard.php');
		try {
			$approvedPrice = CourseRegistrationPriceGuard::validate(
				$connexio->connexio,
				(int) $idPreuServidor,
				$textCodiCurs->obtenirText(),
				(string) $hores,
				$textEdicio->obtenirText(),
				$textDocumentacio->obtenirText(),
				$tipusCurs,
				$_POST
			);
		} catch (\Throwable $priceError) {
			// A SOAP exception is an unavailable verification, not a denial.
			$reason = $priceError instanceof \RuntimeException ? $priceError->getMessage() : '';
			// A nontransactional or otherwise unqualified WEB engine is an
			// operational refusal, not a wrong coupon or an eligibility denial.
			$promotionEngineUnready = in_array($reason, [
				'COURSE_PROMOTION_ENGINE_READ_FAILED',
				'COURSE_PROMOTION_REQUIRES_INNODB',
				'COURSE_PROMOTION_ISOLATION_READ_FAILED',
				'COURSE_PROMOTION_REQUIRES_REPEATABLE_READ',
				'COURSE_PROMOTION_COURSE_ENGINE_READ_FAILED',
				'COURSE_PROMOTION_COURSE_REQUIRES_INNODB',
				'COURSE_PROMOTION_SNAPSHOT_SCHEMA_UNREADY',
			], true);
			$unavailable = $promotionEngineUnready
				|| !($priceError instanceof \RuntimeException)
				|| in_array($reason, [
					'COURSE_CARNET_JOVE_NOT_VERIFIED',
					'COURSE_CARNET_JOVE_NOT_CONFIGURED',
					'COURSE_CARNET_JOVE_RESPONSE_INVALID',
					'COURSE_BASE_PRICE_QUERY_FAILED',
					'COURSE_DISCOUNT_QUERY_FAILED',
					'COURSE_DISCOUNT_HISTORY_QUERY_FAILED',
				], true);
			error_log('UC020A COURSE_PRICE_REJECTED ' .
				(preg_match('/^COURSE_[A-Z0-9_]+$/D', $reason) ? $reason : get_class($priceError)));
			// UC-107 now owns the academic lock *before* pricing validation.
			// Fail closed and always release it before returning any response.
			$uc107Scope->release($priceError);
			http_response_code($unavailable ? 503 : 409);
			$connexio->desconectarBD();
			if ($reason === 'COURSE_PROMOTION_ZERO_NET_FLOW_UNQUALIFIED') {
				// The zero-euro academic/fiscal route is not yet approved. A
				// retry cannot turn this into a valid Redsys payment.
				echo 'Error: aquesta promoció requereix un circuit de confirmació sense pagament. Contacta amb secretaria.';
			} elseif ($promotionEngineUnready) {
				echo 'Error: ara no es pot validar la promoció. Contacta amb secretaria.';
			} else {
				echo $unavailable
					? 'Error: la verificació del descompte no està disponible. Torna-ho a provar.'
					: 'Error: el preu, el descompte o el saldo no es poden confirmar. Revisa les opcions i torna a calcular el preu abans de continuar.';
			}
			return;
		}
		$tipusDescompte = $approvedPrice['discount_type'];
		// Double-check the SERVER-resolved type under UC-107 lock.
		// A denied operation must release the mutex before returning.
		$uc020bRejection = UC020bSensitiveDiscountAdmission::rejectionStatus($tipusDescompte);
		if ($uc020bRejection !== null) {
			http_response_code($uc020bRejection);
			header('Cache-Control: no-store');
			$uc107Scope->release();
			$connexio->desconectarBD();
			echo 'Error: aquesta sol·licitud de descompte no està disponible.';
			return;
		}

		$preuCar = $approvedPrice['base'];
		$preuDescompte = $approvedPrice['net'];
		$promotion = $approvedPrice['promotion'] ?? null;
		$temporalOffer = $tipusDescompte >= 11 && $tipusDescompte <= 99;
		$stackedPromotion = $temporalOffer && is_array($promotion);
		if ($temporalOffer) {
			// This is an independently gated UC020c WEB commercial source.
			// A failed preflight precedes IDPAG and every recovery SMTP.
			if ($tipusCurs === 'S'
				|| getenv('WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED') !== '1'
				|| getenv('WEB_COURSE_TEMPORAL_PROMOTION_ENABLED') !== '1') {
				throw new RuntimeException('COURSE_TEMPORAL_BRIDGE_UNAVAILABLE');
			}
			require_once PrismaWebLayout::path('inc/CourseTemporalPromotionEnrollment.php');
			CourseTemporalPromotionEnrollment::assertAvailable($connexio->connexio);
			$temporalNetAmount = $approvedPrice['temporal_net'] ?? null;
			if (!is_string($temporalNetAmount)) {
				throw new RuntimeException('COURSE_TEMPORAL_FIRST_NET_MISSING');
			}
			if ($stackedPromotion) {
				// The remote PAY/SIF flag must be independently qualified;
				// this flag alone never activates billing on the SIF host.
				if (($promotion['kind'] ?? '') !== 'UNIQUE'
					|| ($promotion['acum'] ?? null) !== 1
					|| !is_array($promotion['stacked_quote'] ?? null)
					|| getenv('WEB_COURSE_STACKED_PROMOTION_ENABLED') !== '1') {
					throw new RuntimeException('COURSE_STACKED_BRIDGE_UNAVAILABLE');
				}
				require_once PrismaWebLayout::path('inc/CourseTemporalStackedSnapshotEnrollment.php');
				CourseTemporalStackedSnapshotEnrollment::assertAvailable($connexio->connexio);
			}
			$temporalPreviewProof = CourseTemporalPromotionEnrollment::selectedProof(
				$connexio->connexio, (int) $idPreuServidor,
				$textCodiCurs->obtenirText(), (string) $hores,
				$textEdicio->obtenirText(), (int) $tipusDescompte,
				$preuCar, $temporalNetAmount
			);
		}
		// WEB and SIF live on different hosts. A price snapshot must not
		// turn into an unitemized fiscal receipt if SIF is not yet qualified.
		if (is_array($promotion)
			&& getenv('WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED') !== '1') {
			http_response_code(409);
			$uc107Scope->release();
		$connexio->desconectarBD();
			echo 'Error: la confirmació fiscal de la promoció encara no està disponible.';
			return;
		}
		if (is_array($promotion)) {
			// Do not retain the client claimed percentage/amount in persisted notes.
			$promocioAplicada = $promotion['kind'] === 'UNIQUE' ? $promotion['canonical'] : '';
			$promocioATrobadaplicada = $promotion['kind'] === 'MEETING' ? $promotion['canonical'] : '';
			$textAlumne = ' (per haver utilitzat el codi promocional ' . $promotion['code'] . ')';
		}
		$edicio = $textEdicio->obtenirText();
		$titolCurs = $textTitolCurs->obtenirText();
		$pagFrac = $textPagFrac->obtenirText();
	} else {
		if ((int) $tipusDescompte >= 11 && (int) $tipusDescompte <= 99) {
			// Never accept a browser price for a temporal offer in rollback.
			throw new RuntimeException('COURSE_TEMPORAL_PRICE_GUARD_DISABLED');
		}
		// Preserve the previously integrated Alumne PrisMa verification
		// until full DEV qualification of the new validator is complete.
		$preuDescompte = $numPreuDescompte->obtenirNumero();
		$preuCar = $numPreuCar->obtenirNumero();
		/*
		 * UC-020: el navegador pot proposar Alumne PrisMa, però no és autoritat.
		 * Abans de persistir TIPUS_DESC=1/A_PAGAR, tornem a acreditar historial
		 * i tarifa amb dades de servidor. La branca FACTURA_RELACIONADA del SQL
		 * legacy no és executable amb "!= NULL" i, per tant, no concedeix el dret.
		 */
		if ($tipusDescompte == 1) {
			// UC-020/UC-023: el fraccionament és una modalitat de cobrament;
			// l'elegibilitat i el preu total AP es validen igualment al servidor.
			// Cada cobrament s'ha de vincular al seu tractament fiscal al SIF.
			if ($promocioATrobadaplicada != '' || $promocioAplicada != '') {
				http_response_code(409);
				$uc107Scope->release();
		$connexio->desconectarBD();
				echo "Error: Alumne PrisMa no es pot combinar amb un codi promocional en la mateixa oferta. Recalcula el preu.";
				return;
			}
			$cnsApHistoric = "SELECT i.ID FROM inscripcions i WHERE BINARY UPPER(TRIM(i.DNI)) = BINARY ?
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
        )) AND ((i.A_PAGAR>0 AND i.PAGAMENT>0) OR (i.A_PAGAR=0 AND (UPPER(COALESCE(i.`INSC CURS`, '')) = 'R' OR UPPER(COALESCE(i.TIPUS_INSC, '')) = 'R' OR UPPER(COALESCE(i.OBSERVACIONS, '')) LIKE '%CURS REGAL%')) OR i.GENERAT=1) AND UPPER(i.`INSC CURS`)!='D' AND UPPER(i.`INSC CURS`)!='M' LIMIT 1";
			$stmtApHistoric = $connexio->prepare($cnsApHistoric);
			if (!$stmtApHistoric || !$stmtApHistoric->bind_param("sssss", $historyNumber, $historyType, $historyIssuer, $historyType, $historyIssuer)
				|| !$stmtApHistoric->execute() || !$stmtApHistoric->store_result()) {
				throw new RuntimeException('COURSE_AP_HISTORY_QUERY_FAILED', 503);
			}
			$apEligibleServidor = $stmtApHistoric->num_rows > 0;
			$connexio->closeStmt();
			if (!$apEligibleServidor) {
				http_response_code(409);
				$uc107Scope->release();
		$connexio->desconectarBD();
				echo "Error: l'oferta Alumne PrisMa ja no és vàlida. Recalcula el preu abans de continuar.";
				return;
			}
			$cnsBaseServidor = "SELECT IMPORT FROM preu
				WHERE ID=? AND DATAI<=CURRENT_TIMESTAMP
				AND (DATAF IS NULL OR CURRENT_TIMESTAMP<=DATAF)";
			$stmtBaseServidor = $connexio->prepare($cnsBaseServidor);
			$stmtBaseServidor->bind_param("i", $idPreuServidor);
			$stmtBaseServidor->execute();
			$stmtBaseServidor->store_result();
			if ($stmtBaseServidor->num_rows !== 1) {
				$connexio->closeStmt();
				http_response_code(409);
				$uc107Scope->release();
		$connexio->desconectarBD();
				echo "Error: no s'ha pogut determinar una tarifa base única per a la inscripció.";
				return;
			}
			$stmtBaseServidor->bind_result($preuBaseServidor);
			$stmtBaseServidor->fetch();
			$connexio->closeStmt();
			$cnsApServidor = "SELECT PREU FROM descomptes
				WHERE ID_PREU=? AND TIPUS=1
				AND DATAI<=CURRENT_TIMESTAMP
				AND (DATAF IS NULL OR CURRENT_TIMESTAMP<=DATAF)
				AND (CURS='TOTS' OR CURS=? OR CURS=?)
				AND (MES='TOTS' OR MES=?)";
			$stmtApServidor = $connexio->prepare($cnsApServidor);
			$stmtApServidor->bind_param("isss", $idPreuServidor, $codiCurs, $hores, $edicio);
			$stmtApServidor->execute();
			$stmtApServidor->store_result();
			if ($stmtApServidor->num_rows !== 1) {
				$connexio->closeStmt();
				http_response_code(409);
				$uc107Scope->release();
		$connexio->desconectarBD();
				echo "Error: la tarifa Alumne PrisMa és inexistent o ambigua. Contacta amb secretaria.";
				return;
			}
			$stmtApServidor->bind_result($preuApServidor);
			$stmtApServidor->fetch();
			$connexio->closeStmt();
			if (!is_numeric($preuBaseServidor) || !is_numeric($preuApServidor)
				|| (float) $preuBaseServidor <= 0
				|| (float) $preuApServidor <= 0
				|| (float) $preuApServidor >= (float) $preuBaseServidor
			) {
				http_response_code(409);
				$uc107Scope->release();
		$connexio->desconectarBD();
				echo "Error: la tarifa Alumne PrisMa no és coherent amb la tarifa base.";
				return;
			}
			$clientBaseCents = (int) round(((float) $preuCar) * 100);
			$clientApCents = (int) round(((float) $preuDescompte) * 100);
			$serverBaseCents = (int) round(((float) $preuBaseServidor) * 100);
			$serverApCents = (int) round(((float) $preuApServidor) * 100);
			if ($clientBaseCents !== $serverBaseCents || $clientApCents !== $serverApCents) {
				http_response_code(409);
				$uc107Scope->release();
		$connexio->desconectarBD();
				echo "Error: el preu del curs ha canviat. Torna a calcular el preu abans de confirmar la inscripció.";
				return;
			}
			$preuCar = (float) $preuBaseServidor;
			$preuDescompte = (float) $preuApServidor;
		}
	}

	$uc107Scope->assertOwned();
	$uc107SqlStage = 'SMTP_PREFLIGHT';
	if (getenv('SIF_ENV') === 'development') {
		$devMode = strtolower(trim((string)getenv('WEB_DEV_SMTP_MODE')));
		$testInbox = trim((string)getenv('WEB_DEV_SMTP_TEST_RECIPIENT'));
		if (!in_array($devMode, ['mock','sink','redirect'], true)
			|| ($devMode === 'redirect' && (filter_var($testInbox, FILTER_VALIDATE_EMAIL) === false
				|| strpbrk($testInbox, "\r\n") !== false))) {
			throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
		}
	}
	$readEnrollmentMail = static function(string $profile) use ($connexio): array {
		$stmt = $connexio->prepare("SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
			AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2");
		if (!$stmt) throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
		try {
			if (!$stmt->bind_param('s', $profile) || !$stmt->execute() || !$stmt->store_result()
				|| $stmt->num_rows !== 1 || !$stmt->bind_result($value) || $stmt->fetch() !== true) {
				throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
			}
			return \Prisma\Mail\MailConfig::requireParameterProfile((string)$value, $profile);
		} finally { $connexio->closeStmt(); }
	};
	[$usernameInsc, $passwordInsc, $nameUserInsc] = $readEnrollmentMail('autentificacioInscripcioCopiaInscripcionsFormacio');
	[$username, $password, $nameUser] = $readEnrollmentMail('autentificacioInscripcio');
	unset($readEnrollmentMail);
	// FEUSOC's recipient is a different params row, not an SMTP identity.
	// Resolve it before receipts, IDPAG and any mail; never reuse a closed cursor.
	$dadesMailFEUSOC = null;
	if ($tipusDescompte == 4) {
		$feusocParam = 'dadesMailFEUSOC';
		$feusocStmt = $connexio->prepare("SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
			AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2");
		if (!$feusocStmt) throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
		try {
			if (!$feusocStmt->bind_param('s', $feusocParam) || !$feusocStmt->execute()
				|| !$feusocStmt->store_result() || $feusocStmt->num_rows !== 1
				|| !$feusocStmt->bind_result($feusocValue) || $feusocStmt->fetch() !== true) {
				throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
			}
			$dadesMailFEUSOC = explode('|', (string)$feusocValue);
			if (count($dadesMailFEUSOC) !== 3
				|| filter_var($dadesMailFEUSOC[0], FILTER_VALIDATE_EMAIL) === false
				|| trim($dadesMailFEUSOC[1]) === '' || trim($dadesMailFEUSOC[2]) === '') {
				throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
			}
		} finally { $connexio->closeStmt(); }
	}

	
	$uc107Signer = null;
	if (in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || (getenv('SIF_ENV') === 'production' && (getenv('SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED') === '1'
            || CourseCheckoutToken::productionPermanentAvailable()))) {
		$uc107SqlStage = 'PAYMENT_LINK_PREFLIGHT';
		$uc107PaymentBase = PrismaPayUrls::url('/pagament/#');
		$uc107Signer = CourseCheckoutToken::enrollmentSigner($uc107Store->databaseScope(), (string)$keyEncr);
	}
	if (getenv('SIF_ENV')==='production' && $uc107Signer===null)
		error_log('COURSE_PAYMENT_PERMANENT_SECRET_UNAVAILABLE legacy_fallback=1');
	$uc107SqlStage = 'UC107_START_RECEIPT';
	$uc107Attempt->start();
	$uc107BeforeEffects = true;
	$uc107SqlStage = 'UC106_JOURNAL_START';
	$uc107Scope->startJournal();
	$uc107SqlStage = 'IDPAG_ALLOCATION';
	$idPag = $connexio->reserveIdPag();
	$uc107SqlStage = 'UC106_JOURNAL_IDPAG';
	$uc107Scope->noteIdpag((int) $idPag);
	$uc107Scope->assertOwned();
	$uc107SqlStage = 'UC107_RECEIPT_IDPAG';
	$uc107Attempt->recordIdpag((int) $idPag);
	$uc107SqlStage = 'IDPAG_RESERVED';

	if ($uc107Signer !== null) {
		$urlIdPag = $uc107PaymentBase . $uc107Signer((int)$idPag);
	} else {
		$ivlen = openssl_cipher_iv_length($cipher);
		$iv = openssl_random_pseudo_bytes($ivlen);
		$ciphertext_raw = openssl_encrypt($idPag, $cipher, $keyEncr, $options=OPENSSL_RAW_DATA, $iv);
		$hmac = hash_hmac('sha256', $ciphertext_raw, $keyEncr, $as_binary=true);
		$hashIdPag = base64_encode( $iv.$hmac.$ciphertext_raw );
	
		$urlIdPag = PrismaPayUrls::url('/pagament/').$hashIdPag;
	}

	$mailing = $textMailing->obtenirText();

	$msg = $templates->getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar();
	$names_template = array("[URL_PAGAMENT]", "[TITOL]", "[CODI_CURS]", "[MES]");
	$names_function   = array($urlIdPag, $titolCurs, $textCodiCurs->obtenirText(), $edicio);
	$textManeresPagar = str_replace($names_template, $names_function, $msg);

	/* ######################################################################### */
	$textAlertaConfirmacioInscripcio = '';

	// Cercar paramatre X per veure si el curs actual té una alerta d'inscripció
	$cnsParams="SELECT VALOR FROM params WHERE TIPUS LIKE ? AND VALOR LIKE ? AND
	DATAI<=CURRENT_TIME AND (DATAF IS NULL OR CURRENT_TIME<=DATAF) ORDER BY ?";
	$uc107SqlStage = 'COURSE_ALERT_SELECT';
	$stmtParam = $connexio->prepare($cnsParams);
	$stmtParam->bind_param("sss", $tipus, $valor, $orderBy);
	$tipus = 'alerta-confirmació-inscripcio';
	$valor = $codiCurs.'%';
	$orderBy='VALOR';
	$stmtParam->execute();
	$stmtParam->store_result();
	// Si té una alerta d'inscripció
	if ( $stmtParam->num_rows > 0 ) {
		$stmtParam->bind_result($valorRes);
		$stmtParam->fetch();
		$arrValors = explode('|',$valorRes);
		$textAlertaConfirmacioInscripcio = "<div style='background-color:#e8ecf5;
			border:1px solid #d7deee; border-radius:2px; padding:5px 25px; margin-bottom:20px'>";
      $textAlertaConfirmacioInscripcio .= $arrValors[1];
      $textAlertaConfirmacioInscripcio .= "</div>";
	}
	else {
		$textAlertaConfirmacioInscripcio = '';
	}
	$connexio->closeStmt();

	/* ######################################################################### */
	$nom = $textNom->obtenirText();
	$cog = $textCog->obtenirText();
	$nomCognoms = $nom." ".$cog;
	$documentacio = $textDocumentacio->obtenirText();
	$email = $textEmail->obtenirText();
	$telf = $numTelf->obtenirNumero();
	$adreca = $textAdreca->obtenirText();
	$codiPostal = $postalAddress['postal'];
	$poblacio = $postalAddress['city'];
	$perfils = $textPerfil->obtenirText();
	if ($textPerfilAltres!=null)  {
		$textPerfilAltres->arreglarParaulaBD('text');
		$perfils .= ': '.$textPerfilAltres->obtenirText();
	}
	if ( $tipusCurs == 'S' && $textPerfilCentre != '' ) {
		$textPerfilCentre->arreglarParaulaBD('text');
		$perfils .= ", Centre: ".$textPerfilCentre->obtenirText();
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

	// $codiCurs = $textCodiCurs->obtenirText();
	$titolCurs = $textTitolCurs->obtenirText();
	$dates = $textDates->obtenirText();
	$conegut = $textConegut->obtenirText();
	// UC-020: no tornar a carregar preuDescompte del navegador en aquest punt.
	// Si TIPUS_DESC=1, el valor ja ha estat substituït per la tarifa AP autoritativa
	// rellegida al servidor. Per als altres tipus conserva el valor inicial validat.
	$edicio = $textEdicio->obtenirText();
	$comentaris = '';
	if ($textComentaris != null)
		$comentaris = $textComentaris->obtenirText();

	/* ######################################################################### */

	$objDataI = new Date($datai);
	$objDataF = new Date($dataf);

	if ( $objDataI->getAny() != $objDataF->getAny() ) {
		//De l'1 de desembre de 2021 al 15 de febrer de 2022
		//De l'1 de desembre de 2021 a l'11 de febrer de 2022
		//Del 2 de desembre de 2021 al 15 de febrer de 2022
		//Del 2 de desembre de 2021 a l'11 de febrer de 2022
		$textDates = $objDataI->getPronomDel()."".$objDataI->getDataLlarga()."
		".$objDataF->getPronomAl()."".$objDataF->getDataLlarga()."";
	}
	else {
		if ( $objDataI->getMes() != $objDataF->getMes() ) {
			//Del 4 d'abril a l'11 de maig de 2022
			$textDates = $objDataI->getPronomDel()."".intval($objDataI->getDia())."
			".$objDataI->getNomMesArticle()."
			".$objDataF->getPronomAl()."".$objDataF->getDataLlarga()."";
		}
		else {
			//Del 4 al 31 de juliol de 2022
			$textDates = $objDataI->getPronomDel()."".intval($objDataI->getDia())."
			".$objDataF->getPronomAl()."".$objDataF->getDataLlarga()."";
		}
	}
	$datesRealitzacio = $textDates;

	/* ######################################################################### */


	$msg = $templates->getTemplate_Dades_RequadreDadesPersonals(1);
	$names_template = array("[NOM_ALUMNE]", "[COG_ALUMNE]", "[DNI_ALUMNE]", "[EMAIL_ALUMNE]",
		"[TEL_ALUMNE]", "[ADRECA_ALUMNE]", "[CP_ALUMNE]", "[POBLACIO_ALUMNE]");
	$names_function   = array($nom, $cog, $documentacio, $email, $telf, $adreca, $codiPostal, $poblacio);
	$reqDadesAlumne = str_replace($names_template, $names_function, $msg);

	$msg = $templates->getTemplate_Inscripcions_EnviamentInscripcio($pagFrac, $tipusCurs,
	$tipusDescompte, $data_resol, $datai, $mailing, $titolDocencia, $textTitulacioEstudiant);
	$names_template = array("[NOM_ALUMNE]", "[TITOL]", "[DATAI_DATAF]", "[HORES]", "[PAY_DESC_ALUMNE]",
		"[TEXT_DADES_ALUMNE]", "[TEXT_HAS_REALITZAT_CURS]", "[TEXT_DESC_ALUMNE]",
		"[TEXT_INICI_CURS]", "[TEXT_ALERT_CONF_INSCR]", "[TEXT_MANERES_PAGAR]");
	$names_function   = array($nom, $titolCurs, $datesRealitzacio, $hores, $preuDescompte,
		$reqDadesAlumne, $textHasRealitzatCurs, $textAlumne, $textIniciCurs,
		$textAlertaConfirmacioInscripcio, $textManeresPagar);

	$missatge = str_replace($names_template, $names_function, $msg);
	$descompteTextCas = '';
	if ( $tipusDescompte == 4 || $tipusDescompte == 5 || $tipusDescompte == 6 || $tipusDescompte == 7 || $tipusDescompte == 8 ) {
		// CAS USOC
		if ( $tipusDescompte == 4 ) {
			$descompteTextCas = "descompte afiliat USOC";
			$textIntroCasDesc = "<p>Hem rebut la teva sol·licitud amb les dades següents i ens hem posat en contacte amb la FEUSOC (la Federació d’Educació de la Unió Sindical Obrera de Catalunya) perquè ens confirmin la teva afiliació al sindicat:</p>";
		}
		else {
			$textIntroCasDesc ="<p>Hem rebut la teva sol·licitud amb les dades següents i
			des de PrisMa validarem els documents que ens has enviat per aplicar els
			descomptes per ser titular d’un ";
			if ( $tipusDescompte == 5 ) {
				$descompteTextCas = "descompte carnet de discapacitat";
				$textIntroCasDesc .= "carnet de discapacitat";
			}
			else if ( $tipusDescompte == 6 ) {
				$descompteTextCas = "descompte carnet de familia nombrosa";
				$textIntroCasDesc .= "carnet de familia nombrosa";
			}
			else if ( $tipusDescompte == 7 ) {
				$descompteTextCas = "descompte carnet de familia monoparental";
				$textIntroCasDesc .= "carnet de familia monoparental";
			}
			else if ( $tipusDescompte == 8 ) {
				$descompteTextCas = "descompte víctima de violència de gènere";
				$textIntroCasDesc .= "víctima de violència de gènere";
			}

			if ( $novell ) $textIntroCasDesc .=  " i per ser docent novell";
			$textIntroCasDesc .= ".</p>";
		}

		$msg = $templates->getTemplate_Dades_RequadreDadesPersonalsCurs(1);
		$names_template = array("[NOM_ALUMNE]", "[COG_ALUMNE]", "[DNI_ALUMNE]",
		"[EMAIL_ALUMNE]",	"[TEL_ALUMNE]", "[TITOL]", "[DATAI_DATAF]",
		"[PAY_ORIG_ALUMNE]", "[PAY_DESC_ALUMNE]", "[MOTIU_DESCOMPTE_ALUMNE]");
		$names_function   = array($nom, $cog, $documentacio, $email, $telf,
		$titolCurs, $datesRealitzacio, $preuCar, $preuDescompte, $descompteTextCas);
		$reqDadesPersonalsCurs = str_replace($names_template, $names_function, $msg);

		$msg = $templates->getTemplate_Inscripcions_EnviamentInscripcioAmbDescompte($novell);
		$names_template = array("[NOM_ALUMNE]", "[TEXT_INTRO_CAS_DESCOMPTE]", "[TEXT_DADES_ALUMNECURS]");
		$names_function   = array($nom, $textIntroCasDesc, $reqDadesPersonalsCurs);
		$missatge = str_replace($names_template, $names_function, $msg);
	}

	if ( $novell && ( $tipusDescompte == 0 || $tipusDescompte == 1 || $tipusDescompte == 2 || $tipusDescompte == 3 ) ) {
		$msg = $templates->getTemplate_Dades_RequadreDadesPersonalsCurs(2);
		$names_template = array("[NOM_ALUMNE]", "[COG_ALUMNE]", "[DNI_ALUMNE]",
			"[EMAIL_ALUMNE]",	"[TEL_ALUMNE]", "[TITOL]", "[DATAI_DATAF]",
			"[PAY_ORIG_ALUMNE]", "[PAY_DESC_ALUMNE]", "[MOTIU_DESCOMPTE_ALUMNE]");
		$names_function   = array($nom, $cog, $documentacio, $email, $telf,
		$titolCurs, $datesRealitzacio, $preuCar, $preuDescompte, $descompteTextCas);
		$reqDadesPersonalsCurs = str_replace($names_template, $names_function, $msg);

		$missatge = "<p>Benvolgut/da ".$nom.",</p>";
		$missatge .= "<p>Hem rebut la teva sol·licitud amb les dades següents:</p>";
		$missatge .= $reqDadesPersonalsCurs;
		$missatge .= "<p>Tan bon punt hàgim pogut validar el títol, t’enviarem les dades
			per fer el pagament de la inscripció. La sol·licitud no implica una plaça reservada.</p>
			<p>I un cop confirmat el títol i rebut el pagament rebràs un codi de descompte
			per valor de ".$preuDescompte." euros per al pròxim curs de PrisMa a què et matriculis.</p>
			<p>Per a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres.</p>";
	}

	$msg = $templates->getTemplate_Inscripcions_EnviamentInscripcioShort($tipusCurs, $codiCurs,
	$promocioATrobadaplicada, $promocioAplicada, $mailing, $tipusDescompte, $pagFrac);

	$names_template = array("[NOM_ALUMNE]", "[COG_ALUMNE]", "[DNI_ALUMNE]",
		"[EMAIL_ALUMNE]",	"[TEL_ALUMNE]", "[ADRECA_ALUMNE]", "[CP_ALUMNE]",
		"[POBLACIO_ALUMNE]", "[PERFIL_ALUMNE]", "[TITULACIO_ALUMNE]", "[TITOL]",
		"[DATAI_DATAF]", "[CONEGUT_ALUMNE]", "[PAY_DESC_ALUMNE]","[COMENTARIS_ALUMNE]",
		"[IDPAG_PAY]", "[URL_PAGAMENT]", "[TEXT_NOVELL]");
	$names_function   = array($nom, $cog, $documentacio, $email, $telf, $adreca,
	$codiPostal, $poblacio, $perfils, $titulacions, $titolCurs, $datesRealitzacio,
	$conegut, $preuDescompte, $comentaris, $idPag, $urlIdPag, $textNovell->obtenirText());
	$msgInsc = str_replace($names_template, $names_function, $msg);

	$uc107SqlStage = 'SMTP_CREDENTIALS';
	$subjectMailInsc = "Inscripció ".$codiCurs." ".$edicio." - ".$documentacio;
	if ($comentaris != '' || $tipusDescompte==4 || $tipusDescompte == 5 || $tipusDescompte == 6 || $tipusDescompte == 7  || $tipusDescompte == 8 )
		$subjectMailInsc .= " + O";

	/* ######################################################################### */



	/* ######################################################################### */

	$subject = "Inscripció al curs ".$titolCurs;

	$nomFromHead = 'Secretaria PrisMa';
	$correuFromHead = 'inscripcions@formacio.prisma.cat';
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;

	$nomTo = 'Secretaria PrisMa';
	$correuTo = 'inscripcions@formacio.prisma.cat';
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$uc107BeforeEffects = false;
	$uc107SqlStage = 'PRECOMMIT_SMTP_COPY';
	$mailCopiaInsc = new MailSMTPComvive($usernameInsc, $passwordInsc, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subjectMailInsc, $msgInsc);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopiaInsc);

	$nomFromHead = 'Secretaria PrisMa';
	$correuFromHead = 'secretaria@prisma.cat';
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;

	$nomTo = "PrisMa Secretaria";
	$correuTo = "resguard.secretaria@formacio.prisma.cat";
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$subject2 = "Inscripció al curs ".$titolCurs." ".$dataInsc;

	$uc107SqlStage = 'PRECOMMIT_SMTP_SECRETARIA';
	$mailCopiaSecre = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject2, $missatge);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopiaSecre);

	$nomTo = 'Secretaria PrisMa';
	$correuTo = 'inscripcions@formacio.prisma.cat';
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$uc107SqlStage = 'PRECOMMIT_SMTP_NOTIFICATION';
	$mailCopiaSecre = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject, $missatge);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopiaSecre);

	/* ######################################################################### */
	$nomBD = $textNom->obtenirText();
	$cogBD = $textCog->obtenirText();
	$nomCognomsBD = $nomBD." ".$cogBD;
	$documentacioBD = $textDocumentacio->obtenirText();
	$emailBD = $textEmail->obtenirText();
	$telfBD = $numTelf->obtenirNumero();
	$adrecaBD = $textAdreca->obtenirText();
	$codiPostalBD = $postalAddress['postal'];
	$poblacioBD = $postalAddress['city'];
	$perfilsBD = $textPerfil->obtenirText();
	if ($textPerfilAltres!=null)  {
		$textPerfilAltres->arreglarParaulaBD('text');
		$perfilsBD .= ': '.$textPerfilAltres->obtenirText();
	}
	if ( $tipusCurs == 'S' && $textPerfilCentre != '' ) {
		$textPerfilCentre->arreglarParaulaBD('text');
		$perfilsBD .= ", Centre: ".$textPerfilCentre->obtenirText();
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

	$conegutBD = $textConegut->obtenirText();
	$edicioBD = $textEdicio->obtenirText();
	$codiCursBD = $textCodiCurs->obtenirText();
	$titolCursBD = $textTitolCurs->obtenirText();
	$pagFracBD = $textPagFrac->obtenirText();

	$comentarisBD = '';
	if ($textComentaris!=null) $comentarisBD = $textComentaris->obtenirText();

	$pagFraccBD = 0;
	if ($pagFrac == 'Yes') $pagFraccBD = 1;

	if ($mailing=='Registred') $mailingBD = 'X';
	else if ($mailing=='Yes') $mailingBD = '1';
	else $mailingBD = '0';

	// $usuariBD was validated before the new receipt/IDPAG/SMTP path.

	$currentDate = 'CURRENT_DATE';
	$carnetJove = '';
	if ($tipusDescompte == 2) $carnetJove = 'Carnet Jove';
	else if ($tipusDescompte==4) $carnetJove = 'Carnet USOC';
	else if ($tipusDescompte==5) $carnetJove = 'Carnet de discapacitat';
	else if ($tipusDescompte==6) $carnetJove = 'Carnet de familia nombrosa';
	else if ($tipusDescompte==7) $carnetJove = 'Carnet de familia monoparental';
	$perenne = 'X';
	if (is_array($promotion) && ($promotion['kind'] ?? null) === 'UNIQUE') {
		// Already checked and frozen during price validation, before any
		// recovery SMTP or IDPAG. Never recalculate from browser fields.
		if (!is_string($promotion['observation_note'] ?? null)) {
			throw new RuntimeException('COURSE_PROMOTION_NOTE_INVALID');
		}
		$carnetJove .= $promotion['observation_note'];
	}

	$tipusDesc=$tipusDescompte;
	$validDesc=1;
	if ( $tipusDescompte == 4 || $tipusDescompte == 5 || $tipusDescompte == 6 || $tipusDescompte == 7 || $tipusDescompte == 8 )
		$validDesc = 0;
	// En la inscripció ordinària TIPUS_DESC=4 significa afiliació USOC.
	// No implica que USOC assumeixi cap part del preu del curs.
	$usocPaymentModel = $tipusDescompte == 4 ? 'AFFILIATE_DISCOUNT' : null;

	if ( $tipusCurs == 'S' ) $preuDescompte = 0;

	// Every enrollment must be durable before the academic mutex is released.
	// Promotions keep their claim and fiscal-price snapshot in this same transaction.
	$hasPromotion = is_array($promotion);
	$enrollmentTransactionActive = false;
	$uc107SqlStage = 'BUSINESS_TRANSACTION_BEGIN';
	$connexio->beginTransaction();
	$enrollmentTransactionActive = true;
	if ($hasPromotion) {
		$uc107SqlStage = 'PROMOTION_TARIFF_RECHECK';
		// Hold the academic course/edition -> ID_PREU binding until COMMIT.
		CourseRegistrationPromotionGuard::assertCourseTariffBinding(
			$connexio->connexio, $promotion, $codiCursBD, (int) $any,
			$edicioBD, (string) $hores, (string) $cursEstatServidor,
			(string) $idCursServidor
		);
	}
	if ($temporalOffer) {
		$uc107SqlStage = 'TEMPORAL_PROMOTION_RECHECK';
		// The academic mutex and InnoDB transaction are held. Re-select
		// and lock the originally approved temporal rule; a new winning
		// offer or a different row must be reconfirmed.
		$temporalLockedProof = CourseTemporalPromotionEnrollment::selectedProof(
			$connexio->connexio, (int) $idPreuServidor,
			$textCodiCurs->obtenirText(), (string) $hores,
			$textEdicio->obtenirText(), (int) $tipusDescompte,
			$preuCar, $temporalNetAmount, true
		);
		if (!is_array($temporalPreviewProof)
			|| !hash_equals(
				(string) ($temporalPreviewProof['rule_fingerprint'] ?? ''),
				(string) ($temporalLockedProof['rule_fingerprint'] ?? '')
			)) {
			throw new RuntimeException('COURSE_TEMPORAL_RECONFIRM');
		}
	}
	if ($hasPromotion) {
		$uc107SqlStage = 'PROMOTION_CLAIM';
		// Recompute the ACUM=1 quote against the locked DB code row and
		// run conditional USED=1 with exact fingerprint and ACUM in the
		// SAME transaction as both upcoming immutable snapshots.
		CourseRegistrationPromotionGuard::claimUnique($connexio->connexio, $promotion);
	}
	$uc107Scope->assertOwned();
	// Student document classification is committed atomically with the enrollment.
    $uc087StudentType = $uc087Student['type'];
    $uc087Issuer = $uc087Student['country'];
    $insertBD = "INSERT INTO inscripcions (ANY, MES, CURS, DATA_INSC, NOM, COGNOMS,
					 CORREU, DNI, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT, ADRECA, Codi_Postal, POBLACIO, PERFIL, TITULACIO,
					 TELEFON, OBSERVACIONS, COMENTARIS, FRACCIONAT, INSC_MAILING,
					 A_PAGAR, USUARI, IDPAG, PERENNE, CONEGUT, TIPUS_DESC, VALID_DESC,
					 USOC_PAYMENT_MODEL, PAIS_DOMICILI)
					 VALUES (?,?,?,CURRENT_TIME,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
	$uc107SqlStage = 'INSCRIPCIONS_INSERT';
	$stmt=$connexio->prepare($insertBD);
	// TELEFON is VARCHAR(20), never a floating-point value (leading zeros/+).
	$stmt->bind_param("dssssssssssssssssdsssdssddss", $any, $edicioBD, $codiCursBD, $nomBD,
		$cogBD, $emailBD, $documentacioBD, $uc087StudentType, $uc087Issuer, $adrecaBD, $codiPostalBD, $poblacioBD,
		$perfilsBD, $titulacionsBD, $telfBD, $carnetJove, $comentarisBD, $pagFraccBD,
		$mailingBD, $preuDescompte, $usuariBD, $idPag, $perenne, $conegutBD,
		$tipusDesc, $validDesc, $usocPaymentModel, $countryBD);
	$uc107SqlStage = 'INSCRIPCIONS_INSERT_EXECUTE';
	if (!$stmt->execute()) {
		throw new RuntimeException('COURSE_ENROLLMENT_INSERT_FAILED');
	}
	$idInserit = $connexio->lastInsertId();
	if ($idInserit <= 0) {
		throw new RuntimeException('COURSE_ENROLLMENT_INSERT_ID_MISSING');
	}
	// INSERT has no result rows; calling fetch() here was a legacy misuse.
	$connexio->closeStmt();
	$uc107SqlStage = 'POST_INSERT_SNAPSHOTS';
	if ($stackedPromotion) {
		// The approved 100 -> 80 -> 72 quote is one commercial decision:
		// the first and second snapshots must commit or roll back together.
		$row = CourseTemporalStackedEvidence::freeze(
			$temporalLockedProof, $promotion['stacked_quote'],
			$promotion['row_fingerprint'], (int) $idInserit, (int) $idPag
		);
		CourseTemporalStackedSnapshotEnrollment::insertPair(
			$connexio->connexio, $temporalLockedProof, $row,
			(int) $idInserit, (int) $idPag
		);
	} elseif ($temporalOffer) {
		CourseTemporalPromotionEnrollment::insertSnapshot(
			$connexio->connexio, $temporalLockedProof,
			(int) $idInserit, (int) $idPag, $preuCar, $temporalNetAmount
		);
	} elseif ($hasPromotion) {
		CourseRegistrationPromotionGuard::insertPriceSnapshot(
			$connexio->connexio, $promotion, (int) $idInserit, (int) $idPag,
			$preuCar, $preuDescompte
		);
	}
	if ($usocPaymentModel === 'AFFILIATE_DISCOUNT') {
		// This is the owner writer's only UC-019 hook. The helper is supplied
		// by draft #1060; without it the entire UC107 transaction rolls back.
		// Never create a type-4 enrollment with an unfrozen original price.
		if (!is_array($approvedPrice)
			|| ($approvedPrice['discount_type'] ?? null) !== 4
			|| ($approvedPrice['promotion'] ?? null) !== null) {
			throw new RuntimeException('UC019_AFFILIATE_AUTHORITATIVE_PRICE_REQUIRED');
		}
		require_once PrismaWebLayout::path('inc/Uc019AffiliateEnrollmentPriceFreeze.php');
		Uc019AffiliateEnrollmentPriceFreeze::freeze(
			$connexio->connexio, (int) $idInserit, (int) $idPag,
			(int) $idPreuServidor, (int) $any, (string) $edicioBD,
			(string) $codiCursBD, (string) $hores, $approvedPrice
		);
	}
	$uc107Scope->assertOwned();
	if ($uc111NeedsLink) {
		if ($codiCursBD !== 'JASOM' || $novell !== 1) {
			throw new RuntimeException('UC111_JASOM_LINK_CONTEXT_CHANGED');
		}
		// Existing UC020/UC019 snapshots are already frozen here.
		Uc111JasomEnrollmentLink::insertPending(
			$connexio->connexio, (int) $idInserit
		);
		Uc111JasomStageOutbox::enqueue(
			$connexio->connexio, (int) $idInserit, (int) $idPag,
			Uc111JasomCommercialPriceSnapshot::freeze(
				$approvedPrice, (int) $idInserit, (int) $idPag,
				(int) $any, (string) $edicioBD,
				Uc111JasomFiscalPolicy::currentOrNull()
			)
		);
	}
	$uc107Scope->assertOwned();
	$uc107SqlStage = 'UC107_RECEIPT_COMPLETION';
	$hashIdInserit = $uc107Attempt->complete((int) $idPag, (int) $idInserit, (string) $keyEncr);
	$uc107Scope->assertOwned();
	$uc107SqlStage = 'BUSINESS_COMMIT';
	$connexio->commitTransaction();
	$enrollmentTransactionCommitted = true;
	$enrollmentTransactionActive = false;
	$uc107SqlStage = 'UC106_POSTCOMMIT_ACK';
	$uc107Scope->confirmPersisted((int) $idInserit);
	// reserveIdPag() ja ha alliberat el lock després de persistir la reserva.



	$nomFromHead = $nameUser;
	$correuFromHead = $username;
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;

	$uc107SqlStage = 'POSTCOMMIT_SMTP';
	$nomTo = "PrisMa Secretaria";
	$correuTo = "inscripcions.prisma@gmail.com";
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$mailCopia = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subjectMailInsc, $msgInsc);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopia);

	if ($mailingBD == '1') {
		$uc107SqlStage = 'POSTCOMMIT_MAILING_SELECT';
		$cnsMailing = "SELECT ID FROM mailing WHERE MAIL=?";
		$stmt=$connexio->prepare($cnsMailing);
		$stmt->bind_param("s", $emailBD);
		if (!$stmt->execute() || !$stmt->store_result()) {
			throw new RuntimeException('COURSE_POSTCOMMIT_MAILING_SELECT_FAILED');
		}
		if ( $stmt->num_rows <= 0 ) {
			$connexio->closeStmt();

			$uc107SqlStage = 'POSTCOMMIT_MAILING_INSERT';
			$insertMailing = "INSERT INTO mailing (mail, nom, usuari) VALUES (?, ?, ?)";
			$stmt=$connexio->prepare($insertMailing);
			$stmt->bind_param("sss", $emailBD, $nomBD, $usuariBD);
			if (!$stmt->execute()) throw new RuntimeException('COURSE_POSTCOMMIT_MAILING_INSERT_FAILED');
		}
		$connexio->closeStmt();
	}

	$uc107SqlStage = 'POSTCOMMIT_POBLACIONS_SELECT';
	// Keep the legacy Spanish catalog isolated; skip non-Latin-1 names pending catalog migration.
	if (PostalAddressValidation::usesSpanishCatalog($countryBD, $codiPostalBD)
		&& preg_match('/[^\x{0000}-\x{00FF}]/u', $poblacioBD) === 0) {
	$cnsPoble = "SELECT ID FROM poblacions WHERE CP=? AND POBLE=?";
	$stmt=$connexio->prepare($cnsPoble);
	$stmt->bind_param("ss", $codiPostalBD, $poblacioBD);
	if (!$stmt->execute() || !$stmt->store_result()) {
		throw new RuntimeException('COURSE_POSTCOMMIT_LOCATION_SELECT_FAILED');
	}
	if ( $stmt->num_rows <= 0 ) {
		$connexio->closeStmt();

		$uc107SqlStage = 'POSTCOMMIT_POBLACIONS_INSERT';
		$insertMailing = "INSERT INTO poblacions_validar (CP, POBLE) VALUES (?,?)";
		$stmt=$connexio->prepare($insertMailing);
		$stmt->bind_param("ss", $codiPostalBD, $poblacioBD);
		if (!$stmt->execute()) throw new RuntimeException('COURSE_POSTCOMMIT_LOCATION_INSERT_FAILED');
	}
	$connexio->closeStmt();
	}


	// The one-use promotion is claimed with the INSERT, never updated later.

	// Reuse the preflight-validated Secretaria profile and FEUSOC recipient.
	$nomFromHead = $nameUser;
	$correuFromHead = $username;
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;
	if ( $tipusDescompte == 4 ) {
		$mailFeusoc = $dadesMailFEUSOC[0];
		$nomSrFeusoc = $dadesMailFEUSOC[1];
		$nomCompletSrFeusoc = $dadesMailFEUSOC[2];


		$msg = $templates->getTemplate_Dades_RequadreDadesPersonals(0);
		$names_template = array("[NOM_ALUMNE]", "[COG_ALUMNE]", "[DNI_ALUMNE]",
		"[EMAIL_ALUMNE]",	"[TEL_ALUMNE]", "[TITOL]", "[DATAI_DATAF]",
		"[PAY_ORIG_ALUMNE]", "[PAY_DESC_ALUMNE]", "[MOTIU_DESCOMPTE_ALUMNE]");
		$names_function   = array($nom, $cog, $documentacio, $email, $telf,
		$titolCurs, $datesRealitzacio, $preuCar, $preuDescompte, $descompteTextCas);
		$reqDadesPersonalsCurs = str_replace($names_template, $names_function, $msg);

		$msg = $templates->getTemplate_Inscripcions_USOC_EnviamentInscripcioAmbDescompte();
		$names_template = array("[NOM_FEUSOC]", "[TITOL]", "[DATAI_DATAF]", "[TEXT_DADES_ALUMNECURS]");
		$names_function   = array($nomSrFeusoc, $titolCurs, $datesRealitzacio, $reqDadesPersonalsCurs);
		$msgFeusoc = str_replace($names_template, $names_function, $msg);

		$subjectFeusoc = "PrisMa. Inscripció al curs ".$titolCurs." ".$dataInsc;

		$nomTo = $nomCompletSrFeusoc;
		$correuTo = $mailFeusoc;
		$nomReplyHeadFeu = "Secretaria PrisMa";
		$correuReplyHeadFeu = "secretaria@prisma.cat";
		// $correuTo = 'meriem.prisma.cat@gmail.com';
		$uc107SqlStage = 'POSTCOMMIT_SMTP_FEUSOC';
		$mailFeu = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
											$nomReplyHeadFeu, $correuReplyHeadFeu, $nomTo, $correuTo,
											$subjectFeusoc, $msgFeusoc);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailFeu);
	}



	$subject = "Inscripció al curs ".$titolCurs;
	$nomTo = "PrisMa Secretaria";
	$correuTo = "resguard.secretaria@formacio.prisma.cat";
	$subject2 = "Inscripció al curs ".$titolCurs." ".$dataInsc;
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$uc107SqlStage = 'POSTCOMMIT_SMTP_SECRETARIA';
	$mailCopia = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject2, $missatge);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopia);

	$nomTo = $nomCognoms;
	$correuTo = $email;
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$uc107SqlStage = 'POSTCOMMIT_SMTP_STUDENT';
	$mailAlumne = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject, $missatge);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailAlumne);

	$uc107SqlStage = 'CLOSE_AFTER_COMMIT';
	$connexio->desconectarBD();
	// Successful UC107 enrollment does not prove delivery to a mailbox.
	// Show DEV's deliberately isolated delivery policy without any recipient,
	// token, SMTP secret, or personal data in response headers.
	if (strtolower(trim((string) getenv('SIF_ENV'))) === 'development') {
		$devMailMode = strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE')));
		if (in_array($devMailMode, ['mock', 'sink', 'redirect'], true)) {
			header('X-Prisma-Enrollment-Mail-Mode: ' . strtoupper($devMailMode));
			header('X-Prisma-Enrollment-Mail-Handoff: '
			. ($devMailMode === 'mock' ? 'NOT_SENT' : 'TRANSPORT_ACCEPTED_NOT_DELIVERED'));
		}
	}
    // Only this freshly committed enrollment may issue a short one-use
    // session handoff. Never send it for UC107 replays or in payment mail.
    try {
        require_once PrismaWebLayout::path('inc/FreshConfirmationTicket.php');
        $freshTicket = FreshConfirmationTicket::issue(
            'CURS', (int)$idPag, (int)$idInserit, (string)$hashIdInserit
        );
        if ($freshTicket !== null) {
            header('X-Prisma-Fresh-Confirmation-Ticket: ' . $freshTicket);
        }
    } catch (Throwable $freshError) {
        // Enrollment remains committed; fallback is the existing code gate.
        error_log('FRESH_CONFIRMATION_CURS_ISSUE_UNAVAILABLE');
    }
	echo $hashIdInserit;
}
catch(Throwable $e) {
    $uc107OriginalFailure = $e;
    // Capture the ORIGINAL database failure before rollback/lock cleanup may
    // wrap it. Do not log exception messages, SQL, params, PII or tokens.
    if ($uc107Attempted && $e instanceof mysqli_sql_exception) {
        $uc107SqlState = method_exists($e, 'getSqlState') ? (string) $e->getSqlState() : '';
        if (preg_match('/^[A-Z0-9]{5}$/D', $uc107SqlState) !== 1) {
            $uc107SqlState = 'UNKNOWN';
        }
        error_log('UC107_SQL_FAILURE stage=' . $uc107SqlStage
            . ' errno=' . (int) $e->getCode()
            . ' sqlstate=' . $uc107SqlState);
    }
	if (isset($connexio) && ($enrollmentTransactionActive ?? false)) {
		try { $connexio->rollbackTransaction(); }
		catch (Throwable $rollbackFailure) {
			error_log('UC107_ROLLBACK_FAILED ' . get_class($rollbackFailure));
		}
	}
    // A prior request, or any failure after the first possible side effect,
    // remains fail-closed. Only this process may retire its untouched claim.
    if (($uc107BeforeEffects ?? false) && isset($uc107Attempt) && $uc107Scope !== null) {
        try {
            if ($uc107Attempt->retireBeforeEffects()) {
                $e = new RuntimeException('UC107_RECONCILED_REQUEST_RETIRED', 409, $e);
            }
        } catch (Throwable $retirementFailure) {
            error_log('UC107_PRE_EFFECT_RETIREMENT_REFUSED ' . get_class($retirementFailure));
        }
    }
	if ($uc107Scope !== null) {
		try { $uc107Scope->release($e); }
		catch (Throwable $cleanupFailure) { $e = $cleanupFailure; }
	}
    // Classify AFTER cleanup so an unlock/journal failure takes priority over
    // the original error. The original SQL exception remains in the private log.
    $uc107Diagnostic = Uc107CourseFailureDiagnostic::inspect(
        $e, $uc107SqlStage, $uc107Attempted, $enrollmentTransactionCommitted
    );
    Uc107CourseFailureDiagnostic::log($uc107Diagnostic);
    if ($e !== $uc107OriginalFailure) {
        // Cleanup may replace the primary exception; preserve both under the
        // SAME incident reference without writing messages, SQL or PII.
        $uc107Primary = Uc107CourseFailureDiagnostic::inspect(
            $uc107OriginalFailure, $uc107SqlStage,
            $uc107Attempted, $enrollmentTransactionCommitted
        );
        error_log('UC107_COURSE_PRIMARY ref=' . $uc107Diagnostic['reference']
            . ' code=' . $uc107Primary['code']
            . ' exception=' . $uc107Primary['exception']
            . ' mysql_errno=' . $uc107Primary['errno']
            . ' sqlstate=' . $uc107Primary['sqlstate']);
    }
    Uc107CourseFailureDiagnostic::headers($uc107Diagnostic);
	if ($e instanceof Uc087LegacyStudentAccountStorageException) {
        try { $connexio->desconectarBD(); }
        catch (Throwable $closeFailure) { error_log('UC087_ACCOUNT_CONNECTION_CLOSE_FAILED'); }
        error_log('UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_REFUSED ' . get_class($e));
        http_response_code(503);
        echo 'Error: temporalment no es pot preparar la inscripció. Torna-ho a provar més tard.';
        return;
    }
    if ($e instanceof InvalidArgumentException && $e->getCode() === 422
        && $e->getMessage() === 'UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE') {
        try { $connexio->desconectarBD(); }
        catch (Throwable $closeFailure) { error_log('UC087_ACCOUNT_CONNECTION_CLOSE_FAILED'); }
        http_response_code(422);
        echo 'Error: el format del document és vàlid, però supera la capacitat numèrica del sistema actual. No s’ha creat cap nova inscripció. Contacta amb PrisMa per resoldre la incidència.';
        return;
    }
	if ($e instanceof InvalidArgumentException && $e->getCode() === 422
		&& $e->getMessage() === 'UC087_DOCUMENT_FIELDS_REQUIRED') {
		try { $connexio->desconectarBD(); }
		catch (Throwable $closeFailure) { error_log('UC087_LEGACY_CONNECTION_CLOSE_FAILED'); }
		http_response_code(422);
		echo 'Error: selecciona el tipus i el país emissor del document abans de crear una nova inscripció.';
		return;
	}
	if ($uc107Attempted
		&& $e->getMessage() === 'UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION') {
		// Cleanup and lock release occurred above. Do not disclose which
		// academic row matched and never request document authentication.
		try { $connexio->desconectarBD(); }
		catch (Throwable $closeFailure) { error_log('UC107_CONNECTION_CLOSE_FAILED ' . get_class($closeFailure)); }
		error_log('UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION ' . get_class($e));
		http_response_code(409);
		echo "Error: revisa el tipus i el país emissor del document de matrícula. Si les dades són correctes, contacta amb Secretaria per resoldre una coincidència administrativa; no cal enviar cap còpia del document.";
		return;
	}
	if ($uc107Attempted) {
		// Cleanup before returning, including uncertain COMMIT/unlock outcomes.
		try { $connexio->desconectarBD(); }
		catch (Throwable $closeFailure) {
			error_log('UC107_CONNECTION_CLOSE_FAILED ' . get_class($closeFailure));
		}
		$uc107Reason = preg_match('/^(?:UC107|UC111)_[A-Z_]+$/D', $e->getMessage())
			? $e->getMessage() : 'UC107_ENROLLMENT_REVIEW_REQUIRED';
		error_log($uc107Reason . ' ' . get_class($e));
		Uc107CourseFailureDiagnostic::respond($uc107Diagnostic);
		return;
	}

    // The preflight can fail after connecting but before the UC107 lock.
    if (isset($connexio) && isset($connexio->connexio)) {
        try { $connexio->desconectarBD(); }
        catch (Throwable $closeFailure) { error_log('UC107_PREFLIGHT_CONNECTION_CLOSE_FAILED ' . get_class($closeFailure)); }
    }
	Uc107CourseFailureDiagnostic::respond($uc107Diagnostic);
}

?>
