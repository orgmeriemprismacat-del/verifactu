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
$tallerTransaction = false;

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Date.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Mail.php');
include PrismaWebLayout::path('EdicioPack.php');
include PrismaWebLayout::path('Curs.php');
include PrismaWebLayout::path('MailSMTPComvive.php');
include PrismaWebLayout::path('MailSMTP.php');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo 'Error: mètode no permès.';
    return;
}

try {
	PublicWebMutationAuthorization::assertSameOriginAjax();
	// Academic document format only; no physical authenticity review.
	try {
		$uc087Student = Uc087EnrollmentDocumentInput::fromRequest($_POST);
	} catch (InvalidArgumentException $error) {
		http_response_code(422);
		echo 'Error: revisa el tipus, número i país emissor del document de matrícula.';
		return;
	}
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
	$textPagFrac = new Text($_POST['pagFrac']);
	$textConegut = new Text($_POST['conegut']);
	if ( $_POST['comentaris'] != '')
		$textComentaris = new Text($_POST['comentaris']);
	else
		$textComentaris = null;
	$textMailing = new Text($_POST['mailing']);
	$numPreuTaller = new Numero($_POST['preuTaller']);
	$textCodiTaller = new Text($_POST['codiTaller']);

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

	$connexio = new ConnexioBBDDSTMT();
	$connexio->connectarBD();
	// Same WEB connection, before locks, IDPAG, SMTP or any enrollment write.
	Uc087EnrollmentSchemaGuard::assertReady($connexio->connexio);

	/* ######################################################################### */
	$cnsInfo = "SELECT TITOL FROM informacio WHERE CODI_CURS=? AND ESTAT=1";
	if ( $stmt=$connexio->prepare($cnsInfo) ) {
		$stmt->bind_param("s", $codiTaller);
		$codiTaller = $textCodiTaller->obtenirText();
		$stmt->execute();
		$stmt->bind_result($titol);
		$stmt->fetch();
		$connexio->closeStmt();
	}
	else {
		throw new Exception('',2910);
	}

	$textTitolCurs = new Text($titol);
	$textTitolCurs->arreglarParaulaBD('text_no_mod');

	/* ######################################################################### */
	//consulta per buscar la key de prisma $key
	$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
	if ( $stmt=$connexio->prepare($cnsParam) ) {
		$stmt->bind_param("s", $tipusParam);
		$tipusParam = 'keyEncriptar';
		$stmt->execute();
		$stmt->bind_result($keyEncr);
		$stmt->fetch();
		$connexio->closeStmt();
	}
	else {
		throw new Exception('',2911);
	}

	$cipher = "AES-128-CBC";

	/* ######################################################################### */

	$cnsInfoOrig = "SELECT HORES, ID_PREU, DATAI, ANY, MES, CIUTAT, LLOC2
						FROM info_taller WHERE CODI_CURS = ? AND ESTAT = 1 AND DATAI >= CURRENT_DATE";
	if ( $stmt = $connexio->prepare($cnsInfoOrig) ) {
		$stmt->bind_param("s", $codiTaller);
		$stmt->execute();
		$stmt->bind_result($hores, $idPreu, $dataI, $any, $mes, $ciutat, $lloc);
		$stmt->fetch();
		$connexio->closeStmt();
	}
	else {
		throw new Exception('',2912);
	}


	// UC107: possession of the original random capability is required for replay.
	$uc107Attempted = true;
	$uc107Identity = ['dni' => $textDocumentacio->obtenirText(), 'curs' => $codiTaller, 'any' => $any, 'mes' => $mes];
	$uc107Store = new Uc107MysqliEnrollmentMutexStore($connexio->connexio, $uc087Student);
	$uc107Scope = Uc107EnrollmentWriteScope::acquire($uc107Store, $uc107Identity);
	$uc107Scope->assertOwned();
	$uc107Attempt = new Uc107EnrollmentReceipt(
		$connexio->connexio, $uc107Store->databaseScope(), $uc107Identity, 'TALLER', $_POST
	);
	$uc107Replay = $uc107Attempt->begin((string) $keyEncr);
	if ($uc107Replay !== null) {
		$uc107Scope->confirmPersisted($uc107Attempt->enrollmentId());
		$uc107Scope->release();
		$connexio->desconectarBD();
		echo $uc107Replay;
		return;
	}
	// Classification-free historical requests may only recover their own receipt.
	Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($uc087Student);
    // Preserve the current numeric account mapping without overflow or a float.
    Uc087LegacyStudentAccount::assertStorageReady($connexio->connexio);
    $usuariBD = Uc087LegacyStudentAccount::fromDocument($uc087Student['number']);
	// Proven private retries above retain their original receipt. Fresh attempts
	// must also reject different classifications of the same old academic key.
	$uc107Scope->assertOwned();
	if ($uc107Store->hasMatchingEnrollment($uc107Identity)) {
		throw new RuntimeException('UC107_EXISTING_ACTIVE_ENROLLMENT');
	}
	$uc107Scope->assertOwned();
	$objDateI = new Date($dataI);

	$textLlocTaller = "<p>El taller tindrà lloc <strong>a l'espai de ".$lloc." des de les 10 h fins a les 14 h</strong>.</p>";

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
	$uc107Scope->assertOwned();
	$uc107Attempt->start();
	$uc107Scope->startJournal();
	$idPag = $connexio->reserveIdPag();
	$uc107Scope->noteIdpag((int) $idPag);
	$uc107Scope->assertOwned();
	$uc107Attempt->recordIdpag((int) $idPag);

	if (getenv('SIF_ENV') === 'development') {
        if (!CourseCheckoutToken::invitationEnabled('TALLER')) throw new RuntimeException('TALLER_INVITATION_UNAVAILABLE');
        $urlIdPag = PrismaPayUrls::url('/pagament/#' . CourseCheckoutToken::issueInvitation((int) $idPag, 'TALLER'));
    } else {
		$ivlen = openssl_cipher_iv_length($cipher);
		$iv = openssl_random_pseudo_bytes($ivlen);
		$ciphertext_raw = openssl_encrypt($idPag, $cipher, $keyEncr, $options=OPENSSL_RAW_DATA, $iv);
		$hmac = hash_hmac('sha256', $ciphertext_raw, $keyEncr, $as_binary=true);
		$hashIdPag = base64_encode( $iv.$hmac.$ciphertext_raw );

		$urlIdPag = PrismaPayUrls::url('/pagament/').$hashIdPag;
	}

	$titolTaller = $textTitolCurs->obtenirText();
	$pagFrac = $textPagFrac->obtenirText();
	$preuTaller = $numPreuTaller->obtenirNumero();
	$mailing = $textMailing->obtenirText();

	$textManeresPagar ="
		<ul style='list-style: square; margin-bottom: 20px; margin-left: 30px; padding: 0;'>
			<li style='margin-top: 8px; line-height: 24px;'>
				TARGETA: clica a l'enllaç següent (cal que tinguis activat el codi
				de compra segura facilitat per la teva entitat bancària):
				<a style='color: #496BAA; text-decoration: none; font-weight: bold;'
				 href='$urlIdPag' title='Pagament del pack ".$titolTaller."'>".$urlIdPag."</a>.
			</li>
			<li style='margin-top: 8px; line-height: 24px;'>
				TRANSFERÈNCIA o INGRÉS BANCARI: indica clarament el concepte
				<strong>«".$textCodiTaller->obtenirText()." + el número
				del teu NIF/NIE/passaport»</strong>, en qualsevol dels comptes següents:
				<ul style='list-style: circle; margin-left: 30px; padding: 0;'>
					<li style='margin-top: 8px; line-height: 24px;'>La Caixa: ES30 2100 4279 21 2200080678 </li>
					<li style='margin-top: 8px; line-height: 24px;'>BBVA: ES04 0182 5117 00 0201534816</li>
				</ul>
			</li>
		</ul>
		<p>Un cop hagis realitzat el pagament és important que conservis el
		justificant bancari fins que t'arribi un correu electrònic que confirmi
		que l'hem rebut correctament.</p>";
	$textPagament = '';
	if ($pagFrac == 'Yes') {
		$textPagament = "
			<p>Perquè puguem fraccionar el pagament, t'agrairíem que ens comuniquis,
			contestant aquest mateix correu, com vols pagar els
			<strong>".$preuTaller." euros</strong> (quantitats i terminis) i que
			efectuís tots els ingressos escollint una de les opcions següents: </p>";
		$textPagament .= $textManeresPagar;

		$pagamentFraccionat="<p>Pagament fraccionat</p>";
	}
	else {
		$textPagament = "
			<p>Per tal de pagar els <strong> ".$preuTaller." euros</strong> de la matrícula,
			pots escollir una de les opcions següents:</p> ".$textManeresPagar;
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

	$objDataI = new Date($dataI);
	$datesRealitzacioCurs = $objDataI->getPronomEl()."".$objDataI->getDataLlarga();

	/* ######################################################################### */
	$missatge = "<p>Benvolgut/da ".$nom.",</p>";
	$missatge .= "<p>Hem rebut la teva sol·licitud i ens plau comunicar-te que ";
	$missatge .= "ja t'hem inscrit en el taller presencial <strong>".$titolTaller."</strong> ";

	$missatge .= "que es realitza <strong>".$datesRealitzacioCurs."</strong> amb les dades personals següents:</p>";

	$missatge .= "<div style='background-color:#e8ecf5;border:1px solid #d7deee;border-radius:2px;padding:5px 25px;margin-bottom:20px'>
		<p><strong>Nom:</strong> ".$nomCognoms."</p>
		<p><strong>NIF/NIE/passaport:</strong> ".$documentacio."</p>
		<p><strong>Correu electrònic:</strong> ".$email."</p>
		<p><strong>Telèfon de contacte:</strong> ".$telf."</p>
		<p><strong>Població:</strong> ".$adreca." - ".$codiPostal." ".$poblacio."</p>
	</div>";
	$missatge .= $textLlocTaller;
	$missatge .= $textPagament;
	$missatge .= $textConsentimentMailing;
	$missatge .= "<p>Per a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres.</p>";

	$msgInsc = "<p><strong>Nom:</strong> ".$nomCognoms."</p>";
	$msgInsc .= "<p><strong>Document:</strong> ".$documentacio."</p>";
	$msgInsc .= "<p><strong>Email:</strong> ".$email."</p>";
	$msgInsc .= "<p><strong>Telèfon:</strong> ".$telf."</p>";
	$msgInsc .= "<p><strong>Adreça:</strong> ".$adreca."</p>";
	$msgInsc .= "<p><strong>CP:</strong> ".$codiPostal."</p>";
	$msgInsc .= "<p><strong>Població:</strong> ".$poblacio."</p>";
	$msgInsc .= "<p><strong>Estic treballant a:</strong> ".$perfils."</p>";
	$msgInsc .= "<p><strong>Titulació / especialitat:</strong> ".$titulacions."</p>";
	$msgInsc .= "<p><strong>Taller:</strong> ".$titol."</p>";
	$msgInsc .= "<p><strong>Data:</strong> ".$datesRealitzacioCurs."</p>";
	$msgInsc .= "<p><strong>Com has conegut aquest curs?:</strong> ".$conegut."</p>";
	$msgInsc .= "<p><strong>Preu:</strong> ".$preuTaller." euros</p>";
	$msgInsc .= "<p><strong>IDPAG:</strong> ".$idPag."</p>";
	$msgInsc .= "<p><strong>URL pagament:</strong> ".$urlIdPag."</p>";
	if ($mailing=='Registred') $constMailing = 'Ja està subscrit';
	else if ($mailing=='Yes') $constMailing = 'Sí';
	else $constMailing = 'No';
	$msgInsc .= "<p><strong>Consentiment mailing:</strong> ".$constMailing."</p>";
	$msgInsc .= "<p><strong>Comentaris:</strong> ".$comentaris."</p>";
	$msgInsc .= $pagamentFraccionat;

	$subjectMailInsc = "Inscripció taller ".$codiTaller." - ".$documentacio;
	if ($comentaris != '') $subjectMailInsc .= " + O";

	/* ######################################################################### */

	//buscar el username i el password d'autentificació de prisma
	$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
	// CURS parity: original WEB.params credentials, safely buffered between queries.
	$stmt=$connexio->prepare($cnsParam);
	if (!$stmt || !$stmt->bind_param("s", $tipusParam)) {
		throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
	}
	$tipusParam = 'autentificacioInscripcioCopiaInscripcionsFormacio';
	if (!$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1
		|| !$stmt->bind_result($valor) || $stmt->fetch() !== true) {
		throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
	}
	$autentificacioInscripcio = explode('|', (string) $valor);
	if (count($autentificacioInscripcio) < 3
		|| $autentificacioInscripcio[0] === '' || $autentificacioInscripcio[1] === ''
		|| trim($autentificacioInscripcio[2]) === '') {
		throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
	}
	$usernameInsc = $autentificacioInscripcio[0];
	$passwordInsc = $autentificacioInscripcio[1];
	$nameUserInsc = $autentificacioInscripcio[2];

	$stmt->free_result();
	$valor = null;
	$tipusParam = 'autentificacioInscripcio';
	if (!$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1
		|| !$stmt->bind_result($valor) || $stmt->fetch() !== true) {
		throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
	}
	$autentificacioInscripcio = explode('|', (string) $valor);
	if (count($autentificacioInscripcio) < 3
		|| $autentificacioInscripcio[0] === '' || $autentificacioInscripcio[1] === ''
		|| trim($autentificacioInscripcio[2]) === '') {
		throw new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
	}
	$username = $autentificacioInscripcio[0];
	$password = $autentificacioInscripcio[1];
	$nameUser = $autentificacioInscripcio[2];

	$connexio->closeStmt();

	/* ######################################################################### */

	$subject = "Inscripció al taller ".$titolTaller;

	$nomFromHead = 'Secretaria PrisMa';
	$correuFromHead = 'inscripcions@formacio.prisma.cat';
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;

	$nomTo = 'Secretaria PrisMa';
	$correuTo = 'inscripcions@formacio.prisma.cat';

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

	$subject2 = "Inscripció al taller ".$titolTaller." ".$dataInsc;

	$mailCopiaSecre = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject2, $missatge);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopiaSecre);

	$nomTo = 'Secretaria PrisMa';
	$correuTo = 'inscripcions@formacio.prisma.cat';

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

	$pagFraccBD = 0;
	if ($pagFrac == 'Yes') $pagFraccBD = 1;

	if ($mailing=='Registred') $mailingBD = 'X';
	else if ($mailing=='Yes') $mailingBD = '1';
	else $mailingBD = '0';

	// $usuariBD was validated before the new receipt/IDPAG/SMTP path.

	$perenne = 'X';
	$tipusInsc = 'T';

	$connexio->beginTransaction();
	$tallerTransaction = true;
	$uc107Scope->assertOwned();
	$uc087StudentType = $uc087Student['type'];
	$uc087Issuer = $uc087Student['country'];
	$insertBD = "INSERT INTO inscripcions (ANY, MES, CURS, DATA_INSC, NOM, COGNOMS,
					 CORREU, DNI, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT, ADRECA, Codi_Postal, POBLACIO, PERFIL, TITULACIO,
					 TELEFON, COMENTARIS, FRACCIONAT, INSC_MAILING,
					 A_PAGAR, USUARI, IDPAG, PERENNE, CONEGUT, TIPUS_INSC, OBSERVACIONS)
					 VALUES (?,?,?,CURRENT_TIME,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
	if ( $stmt=$connexio->prepare($insertBD) ) {
		$stmt->bind_param("dsssssssssssssdsdsdsdssss", $any, $mes, $codiTaller,
			$nomBD, $cogBD, $emailBD, $documentacioBD, $uc087StudentType, $uc087Issuer, $adrecaBD, $codiPostalBD, $poblacioBD,
			$perfilsBD, $titulacionsBD, $telfBD, $comentarisBD, $pagFraccBD, $mailingBD,
			$preuTaller, $usuariBD, $idPag, $perenne, $conegutBD, $tipusInsc, $observacions);
		if (!$stmt->execute()) {
			throw new RuntimeException('TALLER_ENROLLMENT_INSERT_FAILED');
		}
		$idInserit = $connexio->lastInsertId();
		if ($idInserit <= 0) {
			throw new RuntimeException('TALLER_ENROLLMENT_INSERT_ID_MISSING');
		}
		$connexio->closeStmt();
	// El lock IDPAG ja s'ha alliberat dins reserveIdPag().
	}
	else {
		throw new Exception('',2915);
	}

	$uc107Scope->assertOwned();
	$hashIdInserit = $uc107Attempt->complete((int) $idPag, (int) $idInserit, (string) $keyEncr);
	$uc107Scope->assertOwned();
	$connexio->commitTransaction();
	$tallerTransaction = false;
	$uc107Scope->confirmPersisted((int) $idInserit);




	$nomFromHead = $nameUser;
	$correuFromHead = $username;
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;

	$nomTo = "Inscripcions PrisMa";
	$correuTo = "inscripcions.prisma@gmail.com";

	$mailCopia = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subjectMailInsc, $msgInsc);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopia);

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
				$stmt->execute();
				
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
			$stmt->execute();
			
		}
		$connexio->closeStmt();
	}
	else {
		throw new Exception('',2918);
	}

	/* ######################################################################### */

	//buscar el username i el password d'autentificació de prisma
	$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
	if ( $stmt=$connexio->prepare($cnsParam) ) {
		$stmt->bind_param("s", $tipusParam);
		$tipusParam = 'autentificacioInscripcio';
		$stmt->execute();
		$stmt->bind_result($valor);
		$stmt->fetch();
		$autentificacioInscripcio = explode('|',$valor);
		$username = $autentificacioInscripcio[0];
		$password = $autentificacioInscripcio[1];
		$nameUser = $autentificacioInscripcio[2];
		$connexio->closeStmt();
	}
	else {
		throw new Exception('',2919);
	}

	$subject = "Inscripció al taller ".$titolTaller;
	$subject2 = "Inscripció al taller ".$titolTaller." ".$dataInsc;

	$nomFromHead = $nameUser;
	$correuFromHead = $username;
	$nomReplyHead = $nomCognoms;
	$correuReplyHead = $email;

	$nomTo = "PrisMa Secretaria";
	$correuTo = "resguard.secretaria@formacio.prisma.cat";

	$mailCopia = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject2, $missatge);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailCopia);

	$nomTo = $nomCognoms;
	$correuTo = $email;
	// $correuTo = "suport.informatic@prisma.cat";

	$mailAlumne = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
										$nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
										$subject, $missatge);
	Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailAlumne);

    $connexio->desconectarBD();
    // Only a newly committed workshop enrollment can obtain the one-use
    // confirmation session. An idempotent UC107 replay exits earlier.
    try {
        require_once PrismaWebLayout::path('inc/FreshConfirmationTicket.php');
        $freshTicket = FreshConfirmationTicket::issue(
            'TALLER', (int)$idPag, (int)$idInserit, (string)$hashIdInserit
        );
        if (is_string($freshTicket)) {
            header('X-Prisma-Fresh-Confirmation-Ticket: ' . $freshTicket);
        }
    } catch (Throwable $ignored) {
        error_log('FRESH_CONFIRMATION_WORKSHOP_ISSUE_UNAVAILABLE');
    }
    echo $hashIdInserit;

}
catch(Throwable $e) {
	if ($tallerTransaction && isset($connexio)) {
		try { $connexio->rollbackTransaction(); }
		catch (Throwable $rollbackFailure) {
			error_log('UC107_ROLLBACK_FAILED ' . get_class($rollbackFailure));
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
	if ($uc107Attempted && $e->getMessage() === 'UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION') {
		try { $connexio->desconectarBD(); }
		catch (Throwable $closeFailure) { error_log('UC107_CONNECTION_CLOSE_FAILED ' . get_class($closeFailure)); }
		error_log('UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION ' . get_class($e));
		http_response_code(409);
		echo "Error: revisa el tipus i el país emissor del document de matrícula. Si les dades són correctes, contacta amb Secretaria per resoldre una coincidència administrativa; no cal enviar cap còpia del document.";
		return;
	}
	if ($uc107Attempted) {
		try { $connexio->desconectarBD(); }
		catch (Throwable $closeFailure) {
			error_log('UC107_CONNECTION_CLOSE_FAILED ' . get_class($closeFailure));
		}
		$uc107Reason = preg_match('/^UC107_[A-Z_]+$/D', $e->getMessage())
			? $e->getMessage() : 'UC107_ENROLLMENT_REVIEW_REQUIRED';
		error_log($uc107Reason . ' ' . get_class($e));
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

