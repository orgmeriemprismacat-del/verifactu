<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('CourseCheckoutToken.php');
require_once PrismaWebLayout::path('inc/Uc107MysqliEnrollmentMutexStore.php');
require_once PrismaWebLayout::path('inc/Uc107EnrollmentWriteScope.php');
require_once PrismaWebLayout::path('inc/Uc107EnrollmentReceipt.php');
require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');
require_once PrismaWebLayout::path('inc/Uc087EnrollmentDocumentInput.php');
require_once PrismaWebLayout::path('inc/Uc087LegacyStudentAccount.php');
require_once PrismaWebLayout::path('inc/Uc087EnrollmentSchemaGuard.php');
header('Cache-Control: no-store, private');
$uc107Scope = null;
$uc107Attempted = false;
require_once PrismaWebLayout::path('inc/UsocFinancingTariff.php');
$usocTransaction = false;

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Date.php');
include PrismaWebLayout::path('Mail.php');
include PrismaWebLayout::path('MailSMTP.php');
include PrismaWebLayout::path('MailSMTPComvive.php');
include PrismaWebLayout::path('MailSMTPFile.php');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo 'Error: mètode no permès.';
    return;
}

try {
	PublicWebMutationAuthorization::assertSameOriginAjax();
    // UC-087: only document format and issuing country, never authenticity.
    try {
        $uc087Student = Uc087EnrollmentDocumentInput::fromRequest($_POST);
    } catch (InvalidArgumentException $error) {
        http_response_code(422);
        echo 'Error: revisa el tipus, número i país emissor del document de matrícula.';
        return;
    }
	$tipusCurs = $_POST['tipusCurs'];
	$textNom = new Text($_POST['nom']);
	$textCog = new Text($_POST['cog']);
	$textDocumentacio = new Text($uc087Student === null ? $_POST['dni'] : $uc087Student['number']);
	$numTelf = new Numero($_POST['telf']);
	$textEmail = new Text($_POST['email']);
	$textAdreca = new Text($_POST['adreca']);
	$textCodiPostal = new Text($_POST['codiPostal']);
	$textPoblacio = new Text($_POST['poblacio']);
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
	// $textDates = new Text($_POST['dates']);
	$textConegut = new Text($_POST['conegut']);
	if ( $_POST['comentaris'] != '')
		$textComentaris = new Text($_POST['comentaris']);
	else
		$textComentaris = null;
	$textMailing = new Text($_POST['mailing']);
	// Calcular
	// $numPreuCar = new Numero($_POST['preuCar']);
	$textCodiCurs = new Text($_POST['codiCurs']);
	$textTitolCurs = new Text($_POST['titolCurs']);

	$connexio = new ConnexioBBDDSTMT();
	$connexio->connectarBD();
	// Reject an incompletely migrated WEB schema before any UC107 lock,
	// IDPAG reservation, outgoing mail or enrollment transaction.
	Uc087EnrollmentSchemaGuard::assertReady($connexio->connexio);

	$textNom->arreglarParaulaBD('noms');
	$textCog->arreglarParaulaBD('noms');
	$textDocumentacio->arreglarParaulaBD('text_maj');
	$textEmail->arreglarParaulaBD('email');
	$textAdreca->arreglarParaulaBD('text');
	$textCodiPostal->arreglarParaulaBD('text_maj');
	$textPoblacio->arreglarParaulaBD('noms');
	$textPerfil->arreglarParaulaBD('text_no_mod');
	$textTitulacio->arreglarParaulaBD('text_no_mod');
	$textEdicio->arreglarParaulaBD('text_no_mod');
	$textPagFrac->arreglarParaulaBD('text');
	$textConegut->arreglarParaulaBD('text_no_mod');
	if ($textComentaris != null) $textComentaris->arreglarParaulaBD('text');
	$textMailing->arreglarParaulaBD('text');
	$textCodiCurs->arreglarParaulaBD('text_maj');
	$textTitolCurs->arreglarParaulaBD('text_no_mod');

	$dataInsc = date('d')."-".date('m')."-".date('Y')." ".date('H').":".date('i');

	/* ######################################################################### */
	$cnsINFO = "SELECT TITOL FROM informacio WHERE CODI_CURS=? AND ESTAT=1";
	$stmt=$connexio->prepare($cnsINFO);
	$stmt->bind_param("s", $codiCurs);
	$codiCurs = $textCodiCurs->obtenirText();
	$stmt->execute();
	$stmt->bind_result($titol);
	$stmt->fetch();
	$connexio->closeStmt();

	$textTitolCurs = new Text($titol);
	$textTitolCurs->arreglarParaulaBD('text_no_mod');

	/* ######################################################################### */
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
	$stmt->free_result();
	$tipusParam = 'anticipi-preu-usoc';
	$stmt->execute();
	$stmt->bind_result($anticipiPreu);
	$stmt->fetch();
	$connexio->closeStmt();

	$cipher = "AES-128-CBC";
	// UC107: possession of the original random capability is required for replay.
	$uc107Attempted = true;
	$uc107Identity = ['dni' => $textDocumentacio->obtenirText(), 'curs' => $textCodiCurs->obtenirText(), 'any' => $numAny->obtenirNumero(), 'mes' => $textEdicio->obtenirText()];
	$uc107Store = new Uc107MysqliEnrollmentMutexStore($connexio->connexio, $uc087Student);
	$uc107Scope = Uc107EnrollmentWriteScope::acquire($uc107Store, $uc107Identity);
	$uc107Scope->assertOwned();
	$uc107Attempt = new Uc107EnrollmentReceipt(
		$connexio->connexio, $uc107Store->databaseScope(), $uc107Identity, 'USOC', $_POST
	);
	$uc107Replay = $uc107Attempt->begin((string) $keyEncr);
	if ($uc107Replay !== null) {
		$uc107Scope->confirmPersisted($uc107Attempt->enrollmentId());
		$uc107Scope->release();
		$connexio->desconectarBD();
		echo $uc107Replay;
		return;
	}


	
    // Legacy input is recovery-only: no original receipt means no new claim.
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
	// $datesRealitzacio = $textDates->obtenirText();

	$cnsDatesCurs = "SELECT DATAI, DATAF, HORES, DATA_RESOL, ID_PREU FROM curs WHERE CURS=? AND ANY=? AND MES=?";
	$stmt=$connexio->prepare($cnsDatesCurs);
	$stmt->bind_param("sds", $codiCurs, $any, $mes);
	$codiCurs = $textCodiCurs->obtenirText();
	$any = $numAny->obtenirNumero();
	$mes = $textEdicio->obtenirText();
	$stmt->execute();
	$stmt->bind_result($datai, $dataf, $hores, $data_resol, $idPreu);
	$stmt->fetch();
	$connexio->closeStmt();

	// Contract price comes from a private descomptes tariff, never the browser.
	UsocFinancingTariff::assertTransactional($connexio->connexio);
	$usocQuote = UsocFinancingTariff::load(
		$connexio->connexio, (int) $idPreu, (int) $any, (string) $mes,
		(string) $codiCurs, $anticipiPreu
	);
	$anticipiPreu = $usocQuote['student_amount'];

	/* ######################################################################### */
	$textCursReconegut = "<p>Aquest curs està reconegut pel Departament d'Educació
	de la Generalitat de Catalunya i té una durada lectiva de <strong>".$hores." hores</strong>.</p>";

	if ($data_resol==null or $data_resol=='') {
		$textCursReconegut = "<p>Aquest curs té una durada lectiva de <strong>";
		$textCursReconegut .= $hores." hores</strong>.<p>
		<p>PrisMa, com a entitat organitzadora, ha sol·licitat el reconeixement de
		les edicions del curs escolar 2023-2024 al Departament d'Educació. Tan bon
		punt surti la resolució t'avisarem a través del correu electrònic.";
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
	if ( $titulacioEstudiant != null) {
		$textEstudiant = "<p>En el teu cas, ​atès que encara ​no disposes d'aquesta titulació
		finalitzada, rebràs un certificat de PrisMa que p​odràs fer constar​ com ​a ​
		currículum personal però ​que ​no ​te donarà punts en convocatòries oficials
		del Departament d'Educació. En el cas que tinguis uns estudis universitaris
		finalitzats, si us plau, contacta amb nosaltres perquè rectifiquem la sol·licitud.</p>";
	}

	/* ######################################################################### */
	$textHasRealitzatCurs='';
	//Buscar si el usuari XXX ha realitzat el curs xxx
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
   $documentacio = $uc087Student['number'];
   if (!$stmt || !$stmt->bind_param("ssssss", $codiCurs, $documentacio, $historyType, $historyIssuer, $historyType, $historyIssuer)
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

		$textHasRealitzatCurs = "<p>Ja has realitzat el curs <strong>".$titolReal."</strong> ";
		$textHasRealitzatCurs .= "en l'edició <strong>".$textMesReal."</strong> ";
		$textHasRealitzatCurs .= "de l'any <strong>".$anyReal."</strong>.</p>";
	} else {
		$connexio->closeStmt();
	}

	/* ######################################################################### */
	$textAlumne='';

	$uc107Scope->assertOwned();
	$uc107CheckingLink = true;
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
			$parts = explode('|', (string)$value);
			if (count($parts) < 3 || trim($parts[0]) === '' || $parts[1] === '' || trim($parts[2]) === '') {
				throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
			}
			return array_slice($parts, 0, 3);
		} finally { $connexio->closeStmt(); }
	};
	[$usernameInsc, $passwordInsc, $nameUserInsc] = $readEnrollmentMail('autentificacioInscripcioCopiaInscripcionsFormacio');
	[$username, $password, $nameUser] = $readEnrollmentMail('autentificacioInscripcio');
	unset($readEnrollmentMail);
	$uc107CheckingLink = false;
	$uc107Signer = null;
	if (in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)) {
		$uc107CheckingLink = true;
		$uc107PaymentBase = PrismaPayUrls::url('/pagament/#');
		$uc107Signer = CourseCheckoutToken::enrollmentSigner($uc107Store->databaseScope(), (string)$keyEncr);
		$uc107CheckingLink = false;
	}
	$uc107Attempt->start();
	$uc107BeforeEffects = true;
	$uc107Scope->startJournal();
	$idPag = $connexio->reserveIdPag();
	$uc107Scope->noteIdpag((int) $idPag);
	$uc107Scope->assertOwned();
	$uc107Attempt->recordIdpag((int) $idPag);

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

	$edicio = $textEdicio->obtenirText();
	$titolCurs = $textTitolCurs->obtenirText();
	$pagFrac = $textPagFrac->obtenirText();
	$mailing = $textMailing->obtenirText();

	/* ######################################################################### */
	//Busquem la data d'inici del curs
	if ( $datai <= date('Y-m-d') ) { /*ha començat el curs*/
		$textIniciCurs = "<p>En un període de 24 hores laborals podràs accedir al
		curs amb les teves claus.</p>";
		if ( $tipusDescompte == 0 )
			$textIniciCurs = "<p>En un període de 24 hores laborals rebràs un correu
			electrònic amb les teves dades d'accés al Campus Virtual de PrisMa.</p>";
	}
	else {
		$textIniciCurs = "<p>Uns dies abans de l'inici del curs podràs accedir a
		l'apartat general de l'aula amb les teves claus.</p>";
		if ( $tipusDescompte == 0 )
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
	$conegut = $textConegut->obtenirText();
	$edicio = $textEdicio->obtenirText();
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

	/* ######################################################################### */
	$tipusDescompte = 4;
	// CAS USOC
	$descompteTextCas = "descompte afiliat USOC";
	$textIntroCasDesc = "<p>Hem rebut la teva sol·licitud amb les dades següents i ens hem posat en contacte amb la FEUSOC (la Federació d’Educació de la Unió Sindical Obrera de Catalunya) perquè ens confirmin que ets afiliat/da al sindicat:</p>";

	$missatge = "<p>Benvolgut/da ".$nom.",</p>";
	$missatge .= $textIntroCasDesc;
	$missatge .= "<div style='background-color:#e8ecf5;border:1px solid #d7deee;border-radius:2px;padding:5px 25px;margin-bottom:20px'>
		<p><strong>Nom:</strong> ".$nomCognoms."</p>
		<p><strong>NIF/NIE/passaport:</strong> ".$documentacio."</p>
		<p><strong>Correu electrònic:</strong> ".$email."</p>
		<p><strong>Telèfon de contacte:</strong> ".$telf."</p>
		<p><strong>Curs en línia:</strong> ".$titolCurs."</p>
		<p><strong>Dates:</strong> ".$datesRealitzacio."</p>
		<p><strong>Preu:</strong> ".$anticipiPreu." euros</p>
	</div>";
	$missatge .= "<p>Un cop validada la inscripció, t’enviarem un correu de confirmació. La sol·licitud no implica una plaça reservada.</p>";
	$missatge .= "<p>Per a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres.</p>";

	$msgFeusoc = "<p>
		Ens ha arribat aquesta sol·licitud per fer el curs en línia <strong style='color: #496baa'>".$titolCurs."</strong>
		 que es realitza <strong>".$datesRealitzacio."</strong>  amb les dades personals següents:
	</p>
	<div style='background-color:#e8ecf5;border:1px solid #d7deee;border-radius:2px;padding:5px 25px;margin-bottom:20px'>
		<p><strong>Nom:</strong> ".$nomCognoms."</p>
		<p><strong>NIF/NIE/passaport:</strong> ".$documentacio."</p>
		<p><strong>Correu electrònic:</strong> ".$email."</p>
		<p><strong>Telèfon de contacte:</strong> ".$telf."</p>
	</div>
	<p>Confirma’ns si us plau, si aquesta persona és afiliada per tal de poder bonificar el preu i continuar el procés d’inscripció.</p>
	<p>Atentament,</p>";

	$msgInsc = "<p><strong>Nom:</strong> ".$nomCognoms."</p>";
	$msgInsc .= "<p><strong>Document:</strong> ".$documentacio."</p>";
	$msgInsc .= "<p><strong>Email:</strong> ".$email."</p>";
	$msgInsc .= "<p><strong>Telèfon:</strong> ".$telf."</p>";
	$msgInsc .= "<p><strong>Adreça:</strong> ".$adreca."</p>";
	$msgInsc .= "<p><strong>CP:</strong> ".$codiPostal."</p>";
	$msgInsc .= "<p><strong>Població:</strong> ".$poblacio."</p>";
	$msgInsc .= "<p><strong>Estic treballant a:</strong> ".$perfils."</p>";
	$msgInsc .= "<p><strong>Titulació / especialitat:</strong> ".$titulacions."</p>";
	$msgInsc .= "<p><strong>Curs:</strong> ".$titolCurs."</p>";
	$msgInsc .= "<p><strong>Data:</strong> ".$datesRealitzacio."</p>";
	$msgInsc .= "<p><strong>Com has conegut aquest curs?:</strong> ".$conegut."</p>";
	$msgInsc .= "<p><strong>Preu:</strong> ".$anticipiPreu." euros</p>";
	$msgInsc .= "<p><strong>IDPAG:</strong> ".$idPag."</p>";
	$msgInsc .= "<p><strong>Comentaris:</strong> ".$comentaris."</p>";
	$msgInsc .= '<p>Carnet USOC</p>';

	$subjectMailInsc = "Inscripció ".$codiCurs." ".$edicio." - ".$documentacio;
	if ($comentaris != '' || $tipusDescompte==4 )
		$subjectMailInsc .= " + O";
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

	$mailingBD = '0';

	// $usuariBD was validated before the new receipt/IDPAG/SMTP path.

	$currentDate = 'CURRENT_DATE';
	$carnetJove = '';
	if ($tipusDescompte == 2) $carnetJove = 'Carnet Jove';
	else if ($tipusDescompte==4) $carnetJove = 'Carnet USOC';
	else if ($tipusDescompte==5) $carnetJove = 'Carnet de discapacitat';
	else if ($tipusDescompte==6) $carnetJove = 'Carnet de familia nombrosa';
	else if ($tipusDescompte==7) $carnetJove = 'Carnet de familia monoparental';
	$perenne = 'X';

	$tipusDesc=$tipusDescompte;
	$validDesc = 0;

	$preuDescompte = $anticipiPreu;
	// Aquesta ruta és exclusivament el curs personalitzat finançat per USOC.
	// TIPUS_DESC=4 també s'utilitza per l'afiliació ordinària; per això
	// persistim el model de pagament de forma explícita i server-side.
	$entitatBD = 'USOC';
	$usocPaymentModel = 'ENTITY_FINANCING';

	$uc107BeforeEffects = false;
	$connexio->beginTransaction();
	$usocTransaction = true;
	$uc107Scope->assertOwned();
	// Student document classification is committed atomically with the enrollment.
    $uc087StudentType = $uc087Student['type'];
    $uc087Issuer = $uc087Student['country'];
    $insertBD = "INSERT INTO inscripcions (ANY, MES, CURS, DATA_INSC, NOM, COGNOMS,
					 CORREU, DNI, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT, ADRECA, Codi_Postal, POBLACIO, PERFIL, TITULACIO,
					 TELEFON, OBSERVACIONS, COMENTARIS, FRACCIONAT, INSC_MAILING,
					 A_PAGAR, USUARI, IDPAG, PERENNE, CONEGUT, TIPUS_DESC, VALID_DESC,
					 ENTITAT, USOC_PAYMENT_MODEL)
					 VALUES (?,?,?,CURRENT_TIME,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
	$stmt=$connexio->prepare($insertBD);
	$stmt->bind_param("dsssssssssssssdssdsssdssddss", $any, $edicioBD, $codiCursBD, $nomBD,
		$cogBD, $emailBD, $documentacioBD, $uc087StudentType, $uc087Issuer, $adrecaBD, $codiPostalBD, $poblacioBD,
		$perfilsBD, $titulacionsBD, $telfBD, $carnetJove, $comentarisBD, $pagFraccBD,
		$mailingBD, $preuDescompte, $usuariBD, $idPag, $perenne, $conegutBD,
		$tipusDesc, $validDesc, $entitatBD, $usocPaymentModel);
	if (!$stmt->execute()) {
		throw new RuntimeException('USOC_ENROLLMENT_WRITE_FAILED');
	}
	$idInserit = $connexio->lastInsertId();
	if ($idInserit <= 0) {
		throw new RuntimeException('USOC_ENROLLMENT_INSERT_ID_MISSING');
	}
	$stmt->fetch();
	$connexio->closeStmt();
	UsocFinancingTariff::freeze($connexio->connexio, (int) $idInserit, (int) $idPag, $usocQuote);
	$uc107Scope->assertOwned();
	$hashIdInserit = $uc107Attempt->complete((int) $idPag, (int) $idInserit, (string) $keyEncr);
	$uc107Scope->assertOwned();
	$connexio->commitTransaction();
	$usocTransaction = false;
	$uc107Scope->confirmPersisted((int) $idInserit);
	// El lock IDPAG ja s'ha alliberat dins reserveIdPag().



	/* ######################################################################### */

	$subject = "Inscripció al curs ".$titolCurs;

	$nomFromHead = 'Secretaria PrisMa';
	$correuFromHead = 'inscripcions@formacio.prisma.cat';
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;

	$nomTo = 'Secretaria PrisMa';
	$correuTo = 'inscripcions@formacio.prisma.cat';
	// $correuTo = 'meriem.prisma.cat@gmail.com';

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

	$mailCopiaSecre = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject2, $missatge);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopiaSecre);

	$nomTo = 'Secretaria PrisMa';
	$correuTo = 'inscripcions@formacio.prisma.cat';
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$mailCopiaSecre = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject, $missatge);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopiaSecre);

	/* ######################################################################### */





	$nomFromHead = $nameUser;
	$correuFromHead = $username;
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;

	$nomTo = "PrisMa Secretaria";
	$correuTo = "inscripcions.prisma@gmail.com";
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$mailCopia = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subjectMailInsc, $msgInsc);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopia);

	$cnsPoble = "SELECT ID FROM poblacions WHERE CP=? AND POBLE=?";
	$stmt=$connexio->prepare($cnsPoble);
	$stmt->bind_param("ds", $codiPostalBD, $poblacioBD);
	$stmt->execute();
	$stmt->store_result();
	if ( $stmt->num_rows <= 0 ) {
		$connexio->closeStmt();

		$insertMailing = "INSERT INTO poblacions_validar (CP, POBLE) VALUES (?,?)";
		$stmt=$connexio->prepare($insertMailing);
		$stmt->bind_param("ds", $codiPostalBD, $poblacioBD);
		$stmt->execute();
		$stmt->fetch();
	}
	$connexio->closeStmt();

	/* ######################################################################### */

	//buscar el username i el password d'autentificació de prisma
	$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
	$stmt=$connexio->prepare($cnsParam);
	$stmt->bind_param("s", $tipusParam);
	$tipusParam = 'autentificacioInscripcio';
	$stmt->execute();
	$stmt->bind_result($valor);
	$stmt->fetch();
	$autentificacioInscripcio = explode('|',$valor);
	$username = $autentificacioInscripcio[0];
	$password = $autentificacioInscripcio[1];
	$nameUser = $autentificacioInscripcio[2];

	$nomFromHead = $nameUser;
	$correuFromHead = $username;
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;
	//
	if ( $tipusDescompte == 4 ) {
		$tipusParam = 'dadesMailFEUSOC';
		$stmt->execute();
		$stmt->bind_result($valor);
		$stmt->fetch();
		$dadesMailFEUSOC = explode('|',$valor);

		$mailFeusoc = $dadesMailFEUSOC[0];
		$nomSrFeusoc = $dadesMailFEUSOC[1];
		$nomCompletSrFeusoc = $dadesMailFEUSOC[2];

		$msgFeusoc = "<p>Hola ".$nomSrFeusoc.",</p>".$msgFeusoc;
		$subjectFeusoc = "PrisMa. Inscripció al curs ".$titolCurs." ".$dataInsc;

		$nomTo = $nomCompletSrFeusoc;
		$correuTo = $mailFeusoc;
		$nomReplyHeadFeu = "Secretaria PrisMa";
		$correuReplyHeadFeu = "secretaria@prisma.cat";
		// $correuTo = 'meriem.prisma.cat@gmail.com';
		$mailFeu = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
											$nomReplyHeadFeu, $correuReplyHeadFeu, $nomTo, $correuTo,
											$subjectFeusoc, $msgFeusoc);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailFeu);
	}

	$connexio->closeStmt();


	$subject = "Inscripció al curs ".$titolCurs;
	$nomTo = "PrisMa Secretaria";
	$correuTo = "resguard.secretaria@formacio.prisma.cat";
	$subject2 = "Inscripció al curs ".$titolCurs." ".$dataInsc;
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$mailCopia = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject2, $missatge);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopia);

	$nomTo = $nomCognoms;
	$correuTo = $email;
	// $correuTo = 'meriem.prisma.cat@gmail.com';

	$mailAlumne = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject, $missatge);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailAlumne);

	$connexio->desconectarBD();
	echo $hashIdInserit;
}
catch(Throwable $e) {
	if (isset($connexio) && ($usocTransaction ?? false)) {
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
		$uc107Reason = preg_match('/^UC107_[A-Z_]+$/D', $e->getMessage())
			? $e->getMessage() : 'UC107_ENROLLMENT_REVIEW_REQUIRED';
		error_log($uc107Reason . ' ' . get_class($e));
        if ($e->getMessage() === 'UC107_RECONCILED_REQUEST_RETIRED') {
            http_response_code(409);
            header('X-Prisma-Enrollment-Error: CURS_REQUEST_RETIRED');
            echo 'Error: l’intent anterior s’ha tancat sense matrícula. Inicia una sol·licitud nova.';
            return;
        }
		if (!empty($uc107CheckingLink) && (str_starts_with($e->getMessage(), 'COURSE_INVITATION_') || $e->getMessage() === 'WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE')) {
			http_response_code(503);
			header('X-Prisma-Enrollment-Error: ' . ($e->getMessage()==='WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE'
				? 'CURS_SMTP_CONFIG_UNAVAILABLE' : 'CURS_PAYMENT_LINK_UNAVAILABLE'));
			echo "Error: no s’ha pogut preparar l’enllaç de pagament o el correu. No s’ha creat cap matrícula.";
			return;
		}
		http_response_code(409);
		echo "Error: no s'ha pogut confirmar la inscripció. Consulta secretaria abans de tornar a provar-ho.";
		return;
	}

	$uc107Status = in_array((int) $e->getCode(), [403,404,405,422], true) ? (int) $e->getCode() : 503;
	http_response_code($uc107Status);
	error_log('UC107_ENROLLMENT_REFUSED ' . get_class($e));
	echo "Error: no s'ha pogut preparar la inscripció. Consulta secretaria.";
}

?>


