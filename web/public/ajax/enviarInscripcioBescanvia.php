<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
	http_response_code(405);
	header('Allow: POST');
	exit;
}

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Date.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('MailSMTPComvive.php');
include PrismaWebLayout::path('inc/SifGiftRedemptionClient.php');
require_once PrismaWebLayout::path('inc/GiftRedemptionConfirmationToken.php');
require_once PrismaWebLayout::path('inc/Uc087EnrollmentDocumentInput.php');
require_once PrismaWebLayout::path('inc/Uc087LegacyStudentAccount.php');
require_once PrismaWebLayout::path('inc/Uc107MysqliEnrollmentMutexStore.php');
require_once PrismaWebLayout::path('inc/Uc107EnrollmentWriteScope.php');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

try {
	GiftRedemptionConfirmationToken::assertConfigured();
	require_once PrismaWebLayout::path('inc/PostalAddressValidation.php');
	try {
		$postalAddress = array_key_exists('paisDomicili', $_POST)
			? PostalAddressValidation::validate($_POST['paisDomicili'], $_POST['codiPostal'] ?? null, $_POST['poblacio'] ?? null)
			: PostalAddressValidation::legacyReplay($_POST['codiPostal'] ?? null, $_POST['poblacio'] ?? null, 8, 50);
	} catch (InvalidArgumentException $error) {
		http_response_code(422);
		echo 'Error: revisa el país de domicili, el codi postal i la població.';
		return;
	}
	$countryBD = $postalAddress['country'];
	$textNom = new Text($_POST['nom']);
	$textCog = new Text($_POST['cog']);
	try {
        $giftDocument = Uc087EnrollmentDocumentInput::fromRequest($_POST);
    } catch (InvalidArgumentException $exception) {
        http_response_code(422);
        echo 'Error: revisa el tipus, número i país emissor del document de matrícula.';
        return;
    }
    $studentDocumentType = $giftDocument['type'] ?? null;
    $studentDocumentIssuer = $giftDocument['country'] ?? null;
    $textDocumentacio = new Text($giftDocument['number'] ?? $_POST['dni']);
	$numTelf = new Numero($_POST['telf']);
	$textEmail = new Text($_POST['email']);
	$textAdreca = new Text($_POST['adreca']);
	$textPerfil = new Text($_POST['perfil']);
	if ( $_POST['perfil'] == "Altres")
		$textPerfilAltres = new Text($_POST['perfilAltres']);
	else
		$textPerfilAltres = null;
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
	$textDates = new Text($_POST['dates']);
	$textConegut = new Text("Me l'han regalat");
	if ( $_POST['comentaris'] != '')
		$textComentaris = new Text($_POST['comentaris']);
	else
		$textComentaris = null;
	$textObservacions = new Text("CURS REGAL");
	$textMailing = new Text($_POST['mailing']);
	$textCodiRegal = new Text($_POST['codiRegal']);
	$textCodiCurs = new Text($_POST['codiCurs']);
	// The title is selected from the authoritative edition, not from POST.
	$mailing = ucfirst(strtolower(trim((string) ($_POST['mailing'] ?? ''))));
	if (!in_array($mailing, ['Yes', 'No', 'Registred'], true)) {
		throw new Exception('Consentiment de correu invàlid', 400);
	}
	$comentaris = '';
	$escapeMail = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$headerMail = static fn($value): string => trim(str_replace(["\r", "\n"], ' ', (string) $value));

	$connexio = new ConnexioBBDDSTMT('GIFT_REDEMPTION');
	$connexio->connectarBD();
	PostalAddressValidation::assertSchema($connexio->connexio, 'inscripcions');

	$textNom->arreglarParaulaBD('noms');
	$textCog->arreglarParaulaBD('noms');
	$textDocumentacio->arreglarParaulaBD('text');
	$textEmail->arreglarParaulaBD('email');
	$textAdreca->arreglarParaulaBD('text');
	$textPerfil->arreglarParaulaBD('text');
	$textTitulacio->arreglarParaulaBD('text');
	$textEdicio->arreglarParaulaBD('text');
	$textDates->arreglarParaulaBD('text');
	$textConegut->arreglarParaulaBD('text');
	if ($textComentaris != null) $textComentaris->arreglarParaulaBD('text');
	$textObservacions->arreglarParaulaBD('text');
	$textMailing->arreglarParaulaBD('text');
	$textCodiRegal->arreglarParaulaBD('text');
	$textCodiCurs->arreglarParaulaBD('text');


	$dataInsc = date('d')."-".date('m')."-".date('Y')." ".date('H').":".date('i');

	/* ######################################################################### */


	/* ######################################################################### */
	$datesRealitzacio = $textDates->convertirMin();

	$cnsDatesCurs = "SELECT DISTINCT DATAI, DATAF, HORES, DATA_RESOL, NOM_CURS FROM curs WHERE CURS=? AND ANY=? AND MES=?";
	$stmt=$connexio->prepare($cnsDatesCurs);
	$stmt->bind_param("sds", $codiCurs, $any, $mes);
	$codiCurs = $textCodiCurs->convertirMaj();
	$any = $numAny->obtenirNumero();
	$mes = $textEdicio->obtenirText();
	$stmt->execute();
	$stmt->store_result();
	if ($stmt->num_rows !== 1) {
		$connexio->closeStmt();
		throw new Exception('Edició de curs no identificada', 409);
	}
	$stmt->bind_result($datai, $dataf, $hores, $data_resol, $titolCurs);
	if ($stmt->fetch() !== true || trim((string) $titolCurs) === '') {
		$connexio->closeStmt();
		throw new Exception('Títol de curs no disponible', 409);
	}
	$connexio->closeStmt();

	/* ######################################################################### */
	// El replay no retorna aquí. La secció transaccional posterior reutilitza
	// `regal.USAT`/la mateixa ID_INSC i torna a entrar al SIF. Això permet
	// reconstruir o reutilitzar l'outbox idempotent si la resposta anterior es
	// va perdre després del CONSUME/reconciliació però abans de completar correus.
	$textCursReconegut = "<p>Aquest curs està reconegut pel Departament d'Educació
	de la Generalitat de Catalunya i té una durada lectiva de <strong>".$hores." hores</strong>.</p>";

	if ($data_resol==null or $data_resol=='') {
		$textCursReconegut = "<p>Aquest curs té una durada lectiva de <strong>";
		$textCursReconegut .= $hores." hores</strong>.</p>
		<p>El reconeixement d'aquesta edició pel Departament d'Educació encara
		no consta confirmat. Quan es publiqui la resolució, t'avisarem a través
		del correu electrònic.</p>";
	}

	if ($textPerfil->obtenirText()=='Consulta privada' ||
		 $textPerfil->obtenirText()=='No estic treballant' ||
		 $textPerfil->obtenirText()=='Altres') {
		$textCursReconegut .= "Els nostres cursos compten com Formació Permanent
		del Professorat sempre que es realitzin posteriorment a la data d’expedició
		del títol d’accés a la docència (Magisteri o CAP / Màster en Educació Secundària).";
	}

	/* ######################################################################### */
	$textEstudiant = '';
	if ($textTitulacioEstudiant !== null) {
		$textEstudiant = "<p>En el teu cas, ​atès que encara ​no disposes d'aquesta titulació
		finalitzada, rebràs un certificat de PrisMa que p​odràs fer constar​ com ​a ​
		currículum personal però ​que ​no ​te donarà punts en convocatòries oficials
		del Departament d'Educació. En el cas que tinguis uns estudis universitaris
		finalitzats, si us plau, contacta amb nosaltres perquè rectifiquem la sol·licitud.</p>";
	}

	/* ######################################################################### */
	$textHasRealitzatCurs='';
	//Buscar si el usuari XXX ha realitzat el curs xxx
	$documentacio = $giftDocument['number'] ?? $textDocumentacio->convertirMaj();
	$historyNumber = $giftDocument['number'] ?? strtoupper(trim($documentacio));
	$historyType = $giftDocument['type'] ?? null;
	$historyIssuer = $giftDocument['country'] ?? null;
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
		$stmt->bind_result($titolReal);
		$stmt->fetch();
		$connexio->closeStmt();

		$objMes = new Text($mesReal);
		$textMesReal = $objMes->obtenirMesLlarg();

		$textHasRealitzatCurs = "<p>Ja has realitzat el curs <strong>".$escapeMail($titolReal)."</strong> ";
		$textHasRealitzatCurs .= "en l'edició <strong>".$escapeMail($textMesReal)."</strong> ";
		$textHasRealitzatCurs .= "de l'any <strong>".$escapeMail($anyReal)."</strong>.</p>";
	}
   $connexio->closeStmt();

	/* ######################################################################### */
	// IDPAG es reserva només si realment cal crear una nova inscripció.


	/* ######################################################################### */
	//Busquem la data d'inici del curs
	if ( $datai <= date('Y-m-d') ) { /*ha començat el curs*/
		$textIniciCurs = "<p>En un període de 24 hores laborals rebràs un correu
			electrònic amb les teves dades d'accés al Campus Virtual de PrisMa.</p>";
	}
	else {
		$textIniciCurs = "<p>Uns dies abans de l'inici del curs rebràs un correu
			electrònic amb les teves dades d'accés al Campus Virtual de PrisMa.</p>";
	}

	/* ######################################################################### */
	$textConsentimentMailing = '';
	if ( $mailing == 'Yes' ) {
		$textConsentimentMailing = "
			<p>Et recordem que has marcat la casella per rebre correus electrònics
			informatius dels nostres cursos i serveis. Tot i això, podràs donar-te
			de baixa de la nostra llista de correus en qualsevol moment.</p>";
	}

	/* ######################################################################### */
	$textAlertaConfirmacioInscripcio = '';

	// Cercar paramatre X per veure si el curs actual té una alerta d'inscripció
	$cnsParams="SELECT VALOR FROM params WHERE TIPUS LIKE ? AND VALOR LIKE ? AND
	DATAI<=CURRENT_TIME AND (DATAF IS NULL OR CURRENT_TIME<=DATAF) ORDER BY ?";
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
		$textAlertaConfirmacioInscripcio = "<div style='background-color:#e8ecf5;border:1px solid #d7deee;
		border-radius:2px;padding:5px 25px;margin-bottom:20px'>";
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
	$documentacio = $giftDocument['number'] ?? $textDocumentacio->convertirMaj();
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

	$titulacions = $textTitulacio->obtenirText();
	if ($textTitulacioAltres!=null)  {
		$textTitulacioAltres->arreglarParaulaBD('text');
		$titulacions .= ': '.$textTitulacioAltres->obtenirText();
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


	$dates = $textDates->obtenirText();
	$conegut = $textConegut->obtenirText();
	$edicio = $textEdicio->obtenirText();
	if ($textComentaris != null)
		$comentaris = $textComentaris->obtenirText();
	$observacions = $textObservacions->obtenirText();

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

	/* ######################################################################### */


	$subject = $headerMail("Inscripció al curs regal ".$titolCurs);
	$subject2 = $headerMail("Inscripció al curs regal ".$titolCurs." ".$dataInsc);

	/* ######################################################################### */
	// FACT_REL i USAT es llegeixen sota FOR UPDATE just abans de crear/reutilitzar la inscripció.

	/* ######################################################################### */
	$nomBD = $textNom->obtenirText();
	$cogBD = $textCog->obtenirText();
	$nomCognomsBD = $nomBD." ".$cogBD;
	$documentacioBD = $giftDocument['number'] ?? $textDocumentacio->convertirMaj();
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
	$codiCursBD = $textCodiCurs->convertirMaj();
	$codiRegalBD = $textCodiRegal->obtenirText();
	$titolCursBD = $titolCurs;

	$comentarisBD = '';
	if ($textComentaris!=null) $comentarisBD = $textComentaris->obtenirText();
	$observacionsBD = $textObservacions->obtenirText();

	if ($mailing=='Registred') $mailingBD = 'X';
	else if ($mailing=='Yes') $mailingBD = '1';
	else $mailingBD = '0';

	// USUARI is resolved only from the locked replay or the new-enrollment guard.

	$currentDate = 'CURRENT_DATE';
	$perenne = 'X';
	$aPagar = 0;

	$legacyGiftTransaction = false;
	$giftCommitConfirmed = false;
	$giftWriterConnection = $connexio->connexio;
	$giftEnrollmentScope = null;
	$giftIdentity = ['dni' => $documentacioBD, 'curs' => $codiCursBD,
		'any' => (int) $any, 'mes' => $edicioBD];

	try {
		// Use the same academic mutex as CURS/PACK/GRUP before taking the gift
		// row lock. Check duplicates only for a new enrollment, not a replay.
		$giftEnrollmentStore = new Uc107MysqliEnrollmentMutexStore($giftWriterConnection, $giftDocument, [], true);
		$giftEnrollmentScope = Uc107EnrollmentWriteScope::acquire(
			$giftEnrollmentStore, $giftIdentity, 5, null, false
		);
		$giftEnrollmentScope->assertOwned();
		$giftEnrollmentStore->assertSameConnection($connexio->connexio);
		// FOR UPDATE and rollback only protect transactional tables.
		$engineResult = $connexio->connexio->query(
			"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
			 AND TABLE_NAME IN ('regal','inscripcions') AND ENGINE='InnoDB'"
		);
		if ($engineResult === false) {
			throw new RuntimeException('GIFT_LOCK_ENGINE_CHECK_FAILED', 503);
		}
		try {
			$engineRow = $engineResult->fetch_row();
			if ((int) ($engineRow[0] ?? 0) !== 2) {
				throw new RuntimeException('GIFT_LOCK_ENGINE_UNSAFE', 503);
			}
		} finally {
			$engineResult->free();
		}
		$giftEnrollmentScope->assertOwned();
		// Even a failed/ambiguous BEGIN must be cleaned on the owning session.
		$legacyGiftTransaction = true;
		if (!$giftWriterConnection->begin_transaction()) {
			throw new RuntimeException('GIFT_TRANSACTION_BEGIN_FAILED', 503);
		}

		$cnsGiftLock = "SELECT ID, FACT_REL, USAT FROM regal WHERE CODI=? FOR UPDATE";
		$stmt=$connexio->prepare($cnsGiftLock);
		if ($stmt === false) throw new RuntimeException('GIFT_LOCK_PREPARE_FAILED', 503);
		try {
			if (!$stmt->bind_param("s", $codiRegalBD) || !$stmt->execute() || !$stmt->store_result()) {
				throw new RuntimeException('GIFT_LOCK_READ_FAILED', 503);
			}
			if ($stmt->num_rows === 0) {
				throw new Exception('No s\'ha trobat el regal', 404);
			}
			if ($stmt->num_rows !== 1) {
				throw new RuntimeException('GIFT_LOCK_AMBIGUOUS', 409);
			}
			if (!$stmt->bind_result($giftId, $factRel, $giftUsedEnrollmentId)
				|| $stmt->fetch() !== true || $stmt->errno !== 0 || (int) $giftId <= 0) {
				throw new RuntimeException('GIFT_LOCK_RESULT_FAILED', 503);
			}
		} finally {
			$connexio->closeStmt();
		}

		$idInserit = 0;
		$isRecoveredEnrollment = false;
		$candidateId = 0;
		$candidateCourse = '';
		$candidateDni = '';
		$candidateAmount = null;
		$candidateFactRel = null;
		$candidateGiftCode = '';
		$candidateObservations = '';
		$candidateType = '';

		if ((int) $giftUsedEnrollmentId > 0) {
			$cnsExisting = "SELECT ID, CURS, DNI, A_PAGAR, FACTURA_RELACIONADA,
				pag_observacions, OBSERVACIONS, TIPUS_INSC
				FROM inscripcions WHERE ID=? FOR UPDATE";
			$stmt=$connexio->prepare($cnsExisting);
			if ($stmt === false) throw new RuntimeException('GIFT_USED_LOOKUP_PREPARE_FAILED', 503);
			try {
				if (!$stmt->bind_param("d", $giftUsedEnrollmentId) || !$stmt->execute() || !$stmt->store_result()) {
					throw new RuntimeException('GIFT_USED_LOOKUP_FAILED', 503);
				}
				if ($stmt->num_rows !== 1) {
					throw new RuntimeException('GIFT_USED_ENROLLMENT_CONFLICT', 409);
				}
				if (!$stmt->bind_result($candidateId, $candidateCourse, $candidateDni,
					$candidateAmount, $candidateFactRel, $candidateGiftCode, $candidateObservations, $candidateType)
					|| $stmt->fetch() !== true || $stmt->errno !== 0 || (int) $candidateId <= 0) {
					throw new RuntimeException('GIFT_USED_LOOKUP_RESULT_FAILED', 503);
				}
			} finally {
				$connexio->closeStmt();
			}
		}
		else {
			$cnsExisting = "SELECT ID, CURS, DNI, A_PAGAR, FACTURA_RELACIONADA,
				pag_observacions, OBSERVACIONS, TIPUS_INSC
				FROM inscripcions
				WHERE pag_observacions=?
				ORDER BY ID DESC LIMIT 2 FOR UPDATE";
			$stmt=$connexio->prepare($cnsExisting);
			if ($stmt === false) throw new RuntimeException('GIFT_CANDIDATE_PREPARE_FAILED', 503);
			try {
				if (!$stmt->bind_param("s", $codiRegalBD) || !$stmt->execute() || !$stmt->store_result()) {
					throw new RuntimeException('GIFT_CANDIDATE_LOOKUP_FAILED', 503);
				}
				$candidateCount = $stmt->num_rows;
				if ($candidateCount > 1) {
					throw new RuntimeException('GIFT_CANDIDATE_AMBIGUOUS', 409);
				}
				if ($candidateCount === 1) {
					if (!$stmt->bind_result($candidateId, $candidateCourse, $candidateDni,
						$candidateAmount, $candidateFactRel, $candidateGiftCode, $candidateObservations, $candidateType)
						|| $stmt->fetch() !== true || $stmt->errno !== 0 || (int) $candidateId <= 0) {
						throw new RuntimeException('GIFT_CANDIDATE_RESULT_FAILED', 503);
					}
				}
			} finally {
				$connexio->closeStmt();
			}
		}

		if ((int) $candidateId > 0) {
			$normalizeIdentity = static function($value) {
				$value = strtoupper(trim((string) $value));
				$value = preg_replace('/[^A-Z0-9]/', '', $value);
				return is_string($value) ? $value : '';
			};
			if (strtoupper(trim((string) $candidateCourse)) !== strtoupper(trim((string) $codiCursBD))
				|| ($giftDocument === null
                    ? $normalizeIdentity($candidateDni) !== $normalizeIdentity($documentacioBD)
                    : (string) $candidateDni !== $documentacioBD)
				|| number_format((float) $candidateAmount, 2, '.', '') !== '0.00'
				|| (string) $candidateFactRel !== (string) $factRel
				|| trim((string) $candidateGiftCode) !== trim((string) $codiRegalBD)
				|| ((string) $candidateType !== 'R' && stripos((string) $candidateObservations, 'CURS REGAL') === false)
			) {
				throw new Exception('La inscripció existent del regal és contradictòria', 409);
			}
			$idInserit = (int) $candidateId;
			$isRecoveredEnrollment = true;
			// A replay must not supply a different edition, recipient or mail
			// content for the same committed enrollment. No mutation here.
			$stmt = $connexio->prepare("SELECT ANY, MES, NOM, COGNOMS, CORREU, ADRECA, Codi_Postal,
				POBLACIO, PERFIL, TITULACIO, TELEFON, COMENTARIS, INSC_MAILING, PAIS_DOMICILI,
				DATE_FORMAT(DATA_INSC, '%d-%m-%Y %H:%i'), TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT, USUARI FROM inscripcions WHERE ID=? FOR UPDATE");
			if ($stmt === false) throw new RuntimeException('GIFT_REPLAY_PREPARE_FAILED', 503);
			try {
				if (!$stmt->bind_param("i", $idInserit) || !$stmt->execute() || !$stmt->store_result()) {
					throw new RuntimeException('GIFT_REPLAY_LOOKUP_FAILED', 503);
				}
				if ($stmt->num_rows !== 1) throw new RuntimeException('GIFT_REPLAY_ROW_CONFLICT', 409);
				if (!$stmt->bind_result($storedAny, $storedMes, $storedNom, $storedCog, $storedEmail,
					$storedAdreca, $storedCp, $storedPoble, $storedPerfil, $storedTitulacio,
					$storedTelf, $storedComentaris, $storedMailing, $storedCountry, $storedDate, $storedDocumentType, $storedDocumentIssuer, $storedUsuari)
					|| ($storedFound = $stmt->fetch()) !== true || $stmt->errno !== 0) {
					throw new RuntimeException('GIFT_REPLAY_RESULT_FAILED', 503);
				}
			} finally {
				$connexio->closeStmt();
			}
			$normalizeMailFields = static fn(array $values): array => array_map(
				static fn($value): string => trim((string) $value), $values
			);
			if ($storedFound !== true || $storedDocumentType !== $studentDocumentType
                || $storedDocumentIssuer !== $studentDocumentIssuer || ($storedCountry === null ? ($countryBD !== null && $countryBD !== 'ES') : $storedCountry !== $countryBD) || $normalizeMailFields([
				$storedAny, $storedMes, $storedNom, $storedCog, strtolower((string) $storedEmail),
				$storedAdreca, $storedCp, $storedPoble, $storedPerfil, $storedTitulacio,
				$storedTelf, $storedComentaris, $storedMailing
			]) !== $normalizeMailFields([
				$any, $edicioBD, $nomBD, $cogBD, strtolower((string) $emailBD),
				$adrecaBD, $codiPostalBD, $poblacioBD, $perfilsBD, $titulacionsBD,
				$telfBD, $comentarisBD, $mailingBD
			])) {
				throw new Exception('Les dades del reintent no coincideixen amb la matrícula registrada', 409);
			}
			// Use the locked enrollment, not the matching-but-client-supplied values.
			$nom = (string) $storedNom;
			$cog = (string) $storedCog;
			$nomCognoms = trim($nom.' '.$cog);
			$documentacio = (string) $candidateDni;
			$usuariBD = (string) $storedUsuari;
			$email = (string) $storedEmail;
			$telf = (string) $storedTelf;
			$adreca = (string) $storedAdreca;
			$codiPostal = (string) $storedCp;
			$poblacio = (string) $storedPoble;
			$perfils = (string) $storedPerfil;
			$titulacions = (string) $storedTitulacio;
			$comentaris = (string) $storedComentaris;
			$mailing = $storedMailing === 'X' ? 'Registred' : ((string) $storedMailing === '1' ? 'Yes' : 'No');
			$dataInsc = '';
			if (is_string($storedDate) && $storedDate !== '') {
				$dataInsc = $storedDate;
			}
		}
		else {
			if ($countryBD === null) throw new Exception('Cal indicar el país de domicili', 422);
			// Legacy input is admitted only by the proven existing-candidate replay above.
            Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($giftDocument);
            Uc087LegacyStudentAccount::assertStorageReady($connexio->connexio);
            $usuariBD = Uc087LegacyStudentAccount::fromDocument($giftDocument['number']);
            // Validate the exact destination at SIF before reserving IDPAG or inserting.
			if (preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $documentacioBD))) === '') {
				throw new Exception('Document d’identitat invàlid', 409);
			}
			// Existing candidates follow the idempotent redeem path (including CONSUMED).
			try {
				$giftAvailable = (new SifGiftRedemptionClient())
					->isDestinationAvailable(
						(string) $codiRegalBD, (int) $giftId,
						(string) $codiCursBD, (int) $any, (string) $edicioBD
					);
			} catch (\Throwable $exception) {
				throw new Exception('No s’ha pogut validar el regal. Torna-ho a provar.', 503, $exception);
			}
			if (!$giftAvailable) {
				throw new Exception('El regal o l’edició seleccionada no estan disponibles per al bescanvi', 409);
			}

			$giftEnrollmentScope->assertOwned();
			if ($giftEnrollmentStore->hasMatchingEnrollment($giftIdentity)) {
				throw new Exception('No es pot completar la sol·licitud amb aquestes dades', 409);
			}
			$giftEnrollmentScope->assertOwned();

			// Connexió independent: la reserva s'ha de confirmar fora de la
			// transacció de bescanvi que ja està oberta a $connexio.
			$idPagAllocator = new ConnexioBBDDSTMT('GIFT_REDEMPTION');
			$idPagAllocator->connectarBD();
			try {
				$idPag = $idPagAllocator->reserveIdPag();
			} finally {
				$idPagAllocator->desconectarBD();
			}

			$insertBD = "INSERT INTO inscripcions (ANY, MES, CURS, DATA_INSC, NOM, COGNOMS,
					 CORREU, DNI, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT, ADRECA, Codi_Postal, POBLACIO, PERFIL, TITULACIO,
					 TELEFON, OBSERVACIONS, COMENTARIS, INSC_MAILING, IDPAG,
					 A_PAGAR, FACTURA_RELACIONADA,pag_observacions, USUARI, PERENNE, CONEGUT, PAIS_DOMICILI, TIPUS_INSC)
					 VALUES (?,?,?,CURRENT_TIME,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'R')";
			$stmt=$connexio->prepare($insertBD);
			if ($stmt === false) throw new RuntimeException('GIFT_INSERT_PREPARE_FAILED', 503);
			try {
			if (!$stmt->bind_param("dsssssssssssssdsssdddsssss",
				$any, $edicioBD, $codiCursBD, $nomBD, $cogBD, $emailBD, $documentacioBD,
                $studentDocumentType, $studentDocumentIssuer,
				$adrecaBD, $codiPostalBD, $poblacioBD,	$perfilsBD, $titulacionsBD, $telfBD,
				$observacionsBD, $comentarisBD, $mailingBD, $idPag, $aPagar, $factRel, $codiRegalBD,
				$usuariBD, $perenne, $conegutBD, $countryBD)) {
				throw new RuntimeException('GIFT_INSERT_BIND_FAILED', 503);
			}
			$giftEnrollmentStore->assertSameConnection($connexio->connexio);
			$giftEnrollmentScope->assertOwned();
			if (!$stmt->execute()) {
				throw new RuntimeException('GIFT_ENROLLMENT_INSERT_FAILED', 503);
			}
			$idInserit = (int) $connexio->lastInsertId();
			} finally {
				$connexio->closeStmt();
			}

		}

		if ((int) $idInserit <= 0) {
			throw new Exception('No s\'ha pogut materialitzar la inscripció regal', 409);
		}

		$giftEnrollmentStore->assertSameConnection($connexio->connexio);
		$giftEnrollmentScope->assertOwned();
		if (!$giftWriterConnection->commit()) {
			throw new RuntimeException('GIFT_ENROLLMENT_COMMIT_UNCERTAIN', 503);
		}
		$legacyGiftTransaction = false;
		$giftCommitConfirmed = true;
		$giftEnrollmentScope->confirmPersisted((int) $idInserit);
	}
	catch(Throwable $writerException) {

		try {
			// A failed post-COMMIT unlock cannot be retried through an already closed scope.
			if ($giftCommitConfirmed || $giftEnrollmentScope === null || $giftWriterConnection !== $connexio->connexio) {
				throw new RuntimeException('GIFT_WRITER_SESSION_UNCERTAIN', 503);
			}
			if ($legacyGiftTransaction && !$giftWriterConnection->rollback()) {
				throw new RuntimeException('GIFT_ROLLBACK_UNCERTAIN', 503);
			}
			if ($giftEnrollmentScope !== null) {
				$giftEnrollmentScope->release($writerException);
			}
		} catch (Throwable $cleanupFailure) {
			// Close the owning session rather than release a named lock while
			// a failed rollback might still hold the transaction open.
			try { $giftWriterConnection->close(); } catch (Throwable $ignored) { error_log('UC107_GIFT_WRITER_SESSION_CLOSE_FAILED'); }
			if ($giftWriterConnection !== $connexio->connexio) {
				try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
			}
			error_log('UC107_GIFT_WRITER_CLEANUP_UNCERTAIN');
			throw new RuntimeException('GIFT_WRITER_CLEANUP_UNCERTAIN', 503, $writerException);
		}
		if ($writerException->getMessage() === 'UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION'
			|| in_array((int) $writerException->getCode(), [404, 409, 422, 503], true)) {
			throw $writerException;
		}
		// Driver failures and lock timeouts must never look like a successful
		// response or authorize a different enrollment.
		throw new RuntimeException('GIFT_WRITER_UNAVAILABLE', 503, $writerException);
	}

	// Frontera servidor→SIF: només ID compromès + codi. Holder i preu es
	// resolen dins del SIF i el reintent reutilitza la mateixa ID_INSC.
	// Never delete a committed enrollment on timeout: the SIF may already
	// have consumed the right. Replay the same gift/enrollment on a retry.
	try {
		$sifGiftClient = new SifGiftRedemptionClient();
		$sifGiftRedemption = $sifGiftClient->redeemCommittedEnrollment([
			'enrollment_id' => (int) $idInserit,
			'gift_code' => $codiRegalBD,
		]);
		$redemption = $sifGiftRedemption['redemption'];
		$reconciliation = $sifGiftRedemption['legacy_reconciliation'];
		if (($redemption['status'] ?? null) !== 'CONSUMED'
			|| (string) ($redemption['enrollment_id'] ?? '') !== (string) $idInserit
			|| ($reconciliation['status'] ?? null) !== 'RECONCILED'
			|| (string) ($reconciliation['enrollment_id'] ?? '') !== (string) $idInserit
			|| (string) ($reconciliation['gift_id'] ?? '') !== (string) $giftId
		) {
			throw new RuntimeException('GIFT_REDEMPTION_ACK_UNCERTAIN');
		}
	} catch (\Throwable $exception) {
		error_log('UC018_GIFT_REDEMPTION_REVIEW enrollment_id=' . (int) $idInserit);
		$connexio->desconectarBD();
		http_response_code(503);
		header('Content-Type: text/plain; charset=UTF-8');
		echo 'GIFT_REDEMPTION_PENDING';
		return;
	}

	// Issue the existing private confirmation token only after the verified ACK.
	// Mail preparation cannot invalidate an already registered enrollment.
	$hashIdInserit = GiftRedemptionConfirmationToken::issue((int) $idInserit);
	try {
	// A recovered enrollment may be old: do not repeat time-sensitive promises,
	// temporary alerts or history warnings reconstructed from today's state.
	if ($isRecoveredEnrollment) {
		$textHasRealitzatCurs = '';
		$textAlertaConfirmacioInscripcio = '';
		$textIniciCurs = "<p>Si encara no disposes de les dades d'accés al Campus Virtual de PrisMa, contacta amb Secretaria.</p>";
		$textCursReconegut = "<p>El curs té una durada lectiva de <strong>".$escapeMail($hores)." hores</strong>. Per a qualsevol consulta sobre el reconeixement del curs, contacta amb Secretaria.</p>";
		$textEstudiant = '';
		if ($mailing !== 'Yes') {
			$textConsentimentMailing = '';
		}
	}
	// Compose only after the SIF has acknowledged CONSUMED and RECONCILED.
	$subject2 = $headerMail("Inscripció al curs regal ".$titolCurs." ".$dataInsc);
	$missatge = "<p>Benvolgut/da ".$escapeMail($nom).",</p>";
	$missatge .= "<p>Et confirmem que la teva inscripció està registrada en el curs en línia <strong>".$escapeMail($titolCurs)."</strong> ";
	$missatge .= "que es realitza <strong>".$escapeMail($datesRealitzacio)."</strong> amb les dades personals següents:</p>";
	$missatge .= "<div style='background-color:#e8ecf5;border:1px solid #d7deee;border-radius:2px;padding:5px 25px;margin-bottom:20px'>
		<p><strong>Nom:</strong> ".$escapeMail($nomCognoms)."</p>
		<p><strong>NIF/NIE/passaport:</strong> ".$escapeMail($documentacio)."</p>
		<p><strong>Correu electrònic:</strong> ".$escapeMail($email)."</p>
		<p><strong>Telèfon de contacte:</strong> ".$escapeMail($telf)."</p>
		<p><strong>Adreça:</strong> ".$escapeMail($adreca)." - ".$escapeMail($codiPostal)." ".$escapeMail($poblacio)."</p>
	</div>";
	$missatge .= $textCursReconegut;
	$missatge .= $textEstudiant;
	$missatge .= $textHasRealitzatCurs;
	$missatge .= $textIniciCurs;
	$missatge .= $textAlertaConfirmacioInscripcio;
	$missatge .= $textConsentimentMailing;
	$missatge .= "<p>Per a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres.</p>";

	$msgInsc = "<p><strong>Nom:</strong> ".$escapeMail($nomCognoms)."</p>";
	$msgInsc .= "<p><strong>Document:</strong> ".$escapeMail($documentacio)."</p>";
	$msgInsc .= "<p><strong>Email:</strong> ".$escapeMail($email)."</p>";
	$msgInsc .= "<p><strong>Telèfon:</strong> ".$escapeMail($telf)."</p>";
	$msgInsc .= "<p><strong>Adreça:</strong> ".$escapeMail($adreca)."</p>";
	$msgInsc .= "<p><strong>CP:</strong> ".$escapeMail($codiPostal)."</p>";
	$msgInsc .= "<p><strong>Població:</strong> ".$escapeMail($poblacio)."</p>";
	$msgInsc .= "<p><strong>Estic treballant a:</strong> ".$escapeMail($perfils)."</p>";
	$msgInsc .= "<p><strong>Titulació / especialitat:</strong> ".$escapeMail($titulacions)."</p>";
	$msgInsc .= "<p><strong>Curs:</strong> ".$escapeMail($titolCurs)."</p>";
	$msgInsc .= "<p><strong>Data:</strong> ".$escapeMail($datesRealitzacio)."</p>";
	$msgInsc .= "<p><strong>Referència de matrícula:</strong> ".$escapeMail((int) $idInserit)."</p>";
	if ($mailing=='Registred') $constMailing = 'Ja està subscrit';
	else if ($mailing=='Yes') $constMailing = 'Sí';
	else $constMailing = 'No';
	$msgInsc .= "<p><strong>Consentiment mailing:</strong> ".$escapeMail($constMailing)."</p>";
	$msgInsc .= "<p><strong>Comentaris:</strong> ".$escapeMail($comentaris)."</p>";

	// Restore the original internal subject (owner decision 2026-12-07).
	$subjectMailInsc = $headerMail("Inscripció regal ".$codiCurs." ".$edicio." - ".$documentacio);
	if ($comentaris != '') $subjectMailInsc .= " + O";


	$giftMailIssues = [];
	$giftMailNotifications = [];
	$expectedCodes = [
		'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY',
		'GIFT_REDEEM_RESGUARD_PRIMARY',
		'GIFT_REDEEM_SECRETARY_CONFIRMATION',
		'GIFT_REDEEM_INTERNAL_DETAIL_GMAIL',
		'GIFT_REDEEM_RESGUARD_SECONDARY',
		'GIFT_REDEEM_STUDENT_CONFIRMATION',
	];
	$notificationBundle = $sifGiftRedemption['notification_bundle'] ?? null;
	$notificationItems = is_array($notificationBundle)
		? ($notificationBundle['notifications'] ?? null)
		: null;
	try {
		if (($notificationBundle['status'] ?? null) === 'REVIEW_REQUIRED'
			|| !is_array($notificationItems) || count($notificationItems) !== 6) {
			throw new RuntimeException('Gift notification bundle requires review');
		}
		foreach ($notificationItems as $notificationItem) {
			if (!is_array($notificationItem)) {
				throw new RuntimeException('Gift notification identity invalid');
			}
			$messageCode = $notificationItem['message_code'] ?? null;
			$uuidNotification = $notificationItem['uuid_notification'] ?? null;
			if (!is_string($messageCode) || !in_array($messageCode, $expectedCodes, true)
				|| isset($giftMailNotifications[$messageCode])
				|| !is_string($uuidNotification)
				|| !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $uuidNotification)
				|| in_array($uuidNotification, $giftMailNotifications, true)) {
				throw new RuntimeException('Gift notification identity invalid or duplicate');
			}
			$giftMailNotifications[$messageCode] = $uuidNotification;
		}
	} catch (Throwable $bundleFailure) {
		// All-or-nothing validation BEFORE any claim: do not send a partial
		// or malformed bundle, and do not invent notification identities.
		$giftMailNotifications = [];
		$giftMailIssues[] = 'BUNDLE_REQUIRES_REVIEW';
	}

	$sendGovernedGiftMail = static function(
		string $messageCode,
		string $recipient,
		callable $factory,
		bool $transportReady
	) use ($sifGiftClient, $giftMailNotifications, &$giftMailIssues): void {
		if (!$transportReady) {
			$giftMailIssues[] = $messageCode.':SMTP_CONFIGURATION_REVIEW';
			return;
		}
		$uuidNotification = $giftMailNotifications[$messageCode] ?? null;
		if (!is_string($uuidNotification) || trim($uuidNotification) === '') {
			$giftMailIssues[] = $messageCode.':MISSING_NOTIFICATION';
			return;
		}

		try {
			$claim = $sifGiftClient->claimNotificationBundle($uuidNotification, $messageCode, $recipient);
		}
		catch (Throwable $claimException) {
			// A lost claim response can mean SENDING. Never send or retry blindly.
			$giftMailIssues[] = $messageCode.':CLAIM_REQUIRES_REVIEW';
			return;
		}
		if (($claim['uuid_notification'] ?? null) !== $uuidNotification) {
			$giftMailIssues[] = $messageCode.':CLAIM_IDENTITY_REVIEW';
			return;
		}
		if (($claim['should_send'] ?? false) !== true) {
			if (strtoupper((string) ($claim['status'] ?? '')) !== 'SENT') {
				$giftMailIssues[] = $messageCode.':'.(string) ($claim['reason'] ?? 'NOT_SENDABLE');
			}
			return;
		}

		$uuidAttempt = $claim['uuid_delivery_attempt'] ?? null;
		if (($claim['uuid_notification'] ?? null) !== $uuidNotification
			|| ($claim['status'] ?? null) !== 'SENDING'
			|| !is_string($uuidAttempt)
			|| !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $uuidAttempt)) {
			$giftMailIssues[] = $messageCode.':MISSING_ATTEMPT';
			return;
		}

		try {
			$mailer = $factory($recipient);
			$accepted = $mailer instanceof MailSMTPComvive && $mailer->enviat();
			$delivery = $sifGiftClient->completeNotificationBundle(
				$uuidNotification,
				$uuidAttempt,
				$accepted
			);
			if (($delivery['uuid_notification'] ?? null) !== $uuidNotification
				|| ($delivery['status'] ?? null) !== ($accepted ? 'SENT' : 'FAILED')) {
				throw new RuntimeException('Gift notification completion acknowledgement uncertain');
			}
			if (!$accepted) {
				$giftMailIssues[] = $messageCode.':SMTP_SEND_FAILED';
			}
		}
		catch(Throwable $mailException) {
			// El claim queda SENDING: és ambigu i no es reenvia automàticament.
			$giftMailIssues[] = $messageCode.':AMBIGUOUS_SENDING';
		}
	};

	// Resolve credentials only after the committed academic ACK, before any
	// claim. Each SMTP account is independent; do not claim a message if its
	// transport cannot be prepared. Use the existing WEB.params policy.
	$loadMailCredentials = static function(string $type) use ($connexio): array {
		$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
		try {
			$stmt = $connexio->prepare($cnsParam);
			if (!$stmt || !$stmt->bind_param("s", $type)
				|| !$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1
				|| !$stmt->bind_result($valor) || $stmt->fetch() !== true) {
				throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
			}
			$parts = explode('|', (string) $valor);
			if (count($parts) < 3 || $parts[0] === '' || $parts[1] === ''
				|| trim($parts[2]) === '') {
				throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
			}
			$stmt->free_result();
			return [$parts[0], $parts[1], $parts[2]];
		} finally {
			if (isset($stmt) && $stmt) {
				$connexio->closeStmt();
			}
		}
	};
	$usernameInsc = $passwordInsc = $nameUserInsc = null;
	$username = $password = $nameUser = null;
	if ($giftMailNotifications !== []) {
		try {
			[$usernameInsc, $passwordInsc, $nameUserInsc] = $loadMailCredentials('autentificacioInscripcioCopiaInscripcionsFormacio');
		} catch (Throwable $credentialFailure) {
			$giftMailIssues[] = 'PRIMARY_SMTP_CONFIGURATION_REVIEW';
		}
		try {
			[$username, $password, $nameUser] = $loadMailCredentials('autentificacioInscripcio');
		} catch (Throwable $credentialFailure) {
			$giftMailIssues[] = 'STANDARD_SMTP_CONFIGURATION_REVIEW';
		}
	}

	$sendGovernedGiftMail(
		'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY',
		'inscripcions@formacio.prisma.cat',
		static function(string $recipient) use (
			$usernameInsc, $passwordInsc, $nomCognoms, $email,
			$subjectMailInsc, $msgInsc
		) {
			return new MailSMTPComvive(
				$usernameInsc,
				$passwordInsc,
				'Secretaria PrisMa',
				'inscripcions@formacio.prisma.cat',
				$nomCognoms,
				$email,
				'Secretaria PrisMa',
				$recipient,
				$subjectMailInsc,
				$msgInsc
			);
		},
		$usernameInsc !== null
	);

	$sendGovernedGiftMail(
		'GIFT_REDEEM_RESGUARD_PRIMARY',
		'resguard.secretaria@formacio.prisma.cat',
		static function(string $recipient) use (
			$username, $password, $nomCognoms, $email, $subject2, $missatge
		) {
			return new MailSMTPComvive(
				$username,
				$password,
				'Secretaria PrisMa',
				'secretaria@prisma.cat',
				$nomCognoms,
				$email,
				'PrisMa Secretaria',
				$recipient,
				$subject2,
				$missatge
			);
		},
		$username !== null
	);

	$sendGovernedGiftMail(
		'GIFT_REDEEM_SECRETARY_CONFIRMATION',
		'inscripcions@formacio.prisma.cat',
		static function(string $recipient) use (
			$username, $password, $nomCognoms, $email, $subject, $missatge
		) {
			return new MailSMTPComvive(
				$username,
				$password,
				'Secretaria PrisMa',
				'secretaria@prisma.cat',
				$nomCognoms,
				$email,
				'Secretaria PrisMa',
				$recipient,
				$subject,
				$missatge
			);
		},
		$username !== null
	);

	$sendGovernedGiftMail(
		'GIFT_REDEEM_INTERNAL_DETAIL_GMAIL',
		'inscripcions.prisma@gmail.com',
		static function(string $recipient) use (
			$username, $password, $nameUser, $nomCognoms, $email,
			$subjectMailInsc, $msgInsc
		) {
			return new MailSMTPComvive(
				$username,
				$password,
				$nameUser,
				$username,
				$nomCognoms,
				$email,
				'Inscripcions PrisMa',
				$recipient,
				$subjectMailInsc,
				$msgInsc
			);
		},
		$username !== null
	);

	$sendGovernedGiftMail(
		'GIFT_REDEEM_RESGUARD_SECONDARY',
		'resguard.secretaria@formacio.prisma.cat',
		static function(string $recipient) use (
			$username, $password, $nameUser, $nomCognoms, $email,
			$subject2, $missatge
		) {
			return new MailSMTPComvive(
				$username,
				$password,
				$nameUser,
				$username,
				$nomCognoms,
				$email,
				'PrisMa Secretaria',
				$recipient,
				$subject2,
				$missatge
			);
		},
		$username !== null
	);

	$sendGovernedGiftMail(
		'GIFT_REDEEM_STUDENT_CONFIRMATION',
		$email,
		static function(string $recipient) use (
			$username, $password, $nameUser, $nomCognoms, $email,
			$subject, $missatge
		) {
			return new MailSMTPComvive(
				$username,
				$password,
				$nameUser,
				$username,
				$nomCognoms,
				$email,
				$nomCognoms,
				$recipient,
				$subject,
				$missatge
			);
		},
		$username !== null
	);

	// Auxiliary legacy effects cannot prevent the independent mail deliveries.
	// Keep the existing consent and Spanish catalog rules.
	try {
		if ($mailingBD == '1') {
			$stmt = $connexio->prepare("SELECT ID FROM mailing WHERE MAIL=?");
			if (!$stmt || !$stmt->bind_param("s", $emailBD)
				|| !$stmt->execute() || !$stmt->store_result()) {
				throw new RuntimeException('Gift mailing lookup failed');
			}
			$missing = $stmt->num_rows <= 0;
			$connexio->closeStmt();
			if ($missing) {
				$stmt = $connexio->prepare("INSERT INTO mailing (mail, nom, usuari) VALUES (?, ?, ?)");
				if (!$stmt || !$stmt->bind_param("sss", $emailBD, $nomBD, $usuariBD) || !$stmt->execute()) {
					throw new RuntimeException('Gift mailing insert failed');
				}
				$connexio->closeStmt();
			}
		}
	} catch (Throwable $auxFailure) {
		error_log('UC018_GIFT_MAILING_REVIEW enrollment_id=' . (int) $idInserit);
		try { $connexio->closeStmt(); } catch (Throwable $ignoredCloseFailure) {}
	}

	try {
		if (PostalAddressValidation::usesSpanishCatalog($countryBD, $codiPostalBD)
			&& preg_match('/[^\x{0000}-\x{00FF}]/u', $poblacioBD) === 0) {
			$stmt = $connexio->prepare("SELECT ID FROM poblacions WHERE CP=? AND POBLE=?");
			if (!$stmt || !$stmt->bind_param("ss", $codiPostalBD, $poblacioBD)
				|| !$stmt->execute() || !$stmt->store_result()) {
				throw new RuntimeException('Gift postal lookup failed');
			}
			$missing = $stmt->num_rows <= 0;
			$connexio->closeStmt();
			if ($missing) {
				$stmt = $connexio->prepare("INSERT INTO poblacions_validar (CP, POBLE) VALUES (?,?)");
				if (!$stmt || !$stmt->bind_param("ss", $codiPostalBD, $poblacioBD) || !$stmt->execute()) {
					throw new RuntimeException('Gift postal insert failed');
				}
				$connexio->closeStmt();
			}
		}
	} catch (Throwable $auxFailure) {
		error_log('UC018_GIFT_POSTAL_REVIEW enrollment_id=' . (int) $idInserit);
		try { $connexio->closeStmt(); } catch (Throwable $ignoredCloseFailure) {}
	}

	if ($giftMailIssues !== []) {
		// CONSUMED + RECONCILED has already succeeded. Mail is a separate
		// effect; keep its durable state for operational reconciliation.
		// Do not log recipient data, gift codes, tokens or remote error text.
		error_log('UC018_GIFT_MAIL_RECONCILIATION_REQUIRED enrollment_id=' . (int) $idInserit
			. ' count=' . count($giftMailIssues));
	}

	/* ######################################################################### */

	} catch (Throwable $postCommitFailure) {
		// The enrollment and use of the gift are already acknowledged.
		// Do not return an enrollment failure or retry SMTP blindly.
		error_log('UC018_GIFT_POSTCOMMIT_REVIEW enrollment_id=' . (int) $idInserit);
	}

	// regal.USAT ja ha estat reconciliat pel SIF amb compare-and-set.
	try {
		$connexio->desconectarBD();
	} catch (Throwable $closeFailure) {
		error_log('UC018_GIFT_POSTCOMMIT_CLOSE_FAILED enrollment_id=' . (int) $idInserit);
	}
	echo $hashIdInserit;
}
catch(Throwable $e) {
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
        header('Content-Type: text/plain; charset=UTF-8');
        header('X-Prisma-Error-Code: UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE');
        echo 'Error: el format del document és vàlid, però supera la capacitat numèrica del sistema actual. No s’ha creat cap nova inscripció. Contacta amb PrisMa per resoldre la incidència.';
        return;
    }
    if ($e instanceof InvalidArgumentException && $e->getCode() === 422) {
        http_response_code(422);
        echo 'Error: selecciona el tipus i el país emissor del document abans de crear una nova inscripció.';
        return;
    }
    if ($e->getMessage() === 'UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION') {
        http_response_code(409);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'GIFT_REDEMPTION_UNAVAILABLE';
        return;
    }
	if ((int)$e->getCode() === 422) {
		http_response_code(422);
		echo 'Error: revisa el país de domicili, el codi postal i la població.';
		return;
	}
	if (in_array((int) $e->getCode(), [409, 503], true)) {
		http_response_code((int) $e->getCode());
		header('Content-Type: text/plain; charset=UTF-8');
		echo (int) $e->getCode() === 409 ? 'GIFT_REDEMPTION_UNAVAILABLE' : 'GIFT_REDEMPTION_PENDING';
	}
	else if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}

?>
