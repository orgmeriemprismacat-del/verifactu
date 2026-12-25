<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

	$giftCutoverEnabled = filter_var(
		getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0',
		FILTER_VALIDATE_BOOLEAN
	);
	$legacyDrainConfirmed = filter_var(
		getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0',
		FILTER_VALIDATE_BOOLEAN
	);
	if ($giftCutoverEnabled && $legacyDrainConfirmed) {
		http_response_code(410);
		header('Content-Type: text/plain; charset=utf-8');
		exit('Callback legacy de regal retirat. El pagament es processa pel SIF.');
	}

    require_once PrismaWebLayout::path('inc/TransitionalLegacyWriterGuard.php');
    if (TransitionalLegacyWriterGuard::requested()) {
        // Do not ACK or recreate the original order before the legacy drain.
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Callback legacy de regal pendent de reconciliació.');
    }
	require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
	include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
	include PrismaWebLayout::path('inc/apiRedsys.php');
	include PrismaWebLayout::path('Text.php');
	include PrismaWebLayout::path('Curs.php');
	include PrismaWebLayout::path('MailSMTPComvive.php');
	include PrismaWebLayout::path('MailSMTP.php');
	include PrismaWebLayout::path('Mail.php');

	$order = '';
	$giftId = 0;
	$codiRegal = '';
	$importPag = '0.00';

	// Internal payment receipts are separate messages. Never pass the buyer's
	// subject, HTML, redeemable code or private payment link to Resguard.
	$archiveAddress = 'resguard.gestio@formacio.prisma.cat';
	$isArchive = static function ($address): bool {
		return in_array(strtolower(trim((string) $address)),
			['resguard.gestio@formacio.prisma.cat', 'resguard.gestio@prisma.cat'], true);
	};
	$buyerDeliveryAllowed = static function ($address) use ($isArchive): bool {
		if ($isArchive($address)) return false;
		return !(getenv('SIF_ENV') === 'development'
			&& strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE'))) === 'redirect'
			&& $isArchive(getenv('WEB_DEV_SMTP_TEST_RECIPIENT')));
	};
	$archiveField = static function ($value, $credential): string {
		if (!is_string($value) && !is_int($value)) return '';
		$secret = trim((string) $credential);
		$text = trim((string) $value);
		$decoded = html_entity_decode(rawurldecode($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		if ($secret === '' || strlen($text) > 250
			|| preg_match('~[\x00-\x1F\x7F<>]|://|www\.|/regal/|/targetes-regal/|(?:^|[^A-Za-z0-9])(?:v2|giftconf2)\.~i', $decoded)
			|| stripos($decoded, $secret) !== false || stripos($text, $secret) !== false) return '';
		return $text;
	};
	$archiveDate = static function ($date, $hour): string {
		$date = (string) $date;
		$hour = (string) $hour;
		if (preg_match('~^\d{2}/\d{2}/\d{4}$~D', $date) !== 1
			|| preg_match('~^\d{2}:\d{2}(?::\d{2})?$~D', $hour) !== 1) return '';
		if (strlen($hour) === 5) $hour .= ':00';
		$raw = $date . ' ' . $hour;
		$parsed = DateTimeImmutable::createFromFormat('!d/m/Y H:i:s', $raw, new DateTimeZone('Europe/Madrid'));
		return $parsed && $parsed->format('d/m/Y H:i:s') === $raw ? $raw : '';
	};
	$archiveBody = static function (bool $ok, array $details): string {
		$body = '<p>Benvolgut/da Gestió,</p><p>' . ($ok
			? 'Hem rebut correctament el pagament del val regal.'
			: 'El pagament amb targeta de crèdit del val regal no s’ha completat amb èxit.')
			. '</p><div style="background:#e8ecf5;border:1px solid #D7DEEE;padding:5px 25px;">';
		foreach ($details as $label => $value) {
			if ($value === '') continue;
			$body .= '<p><strong>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . ':</strong> '
				. htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
		}
		return $body . '</div><p>Salutacions ben cordials,</p>';
	};
	$sendArchive = static function ($username, $password, $nameUser, $subject, $body)
		use ($archiveAddress, $isArchive): void {
		// Respect the existing DEV transport isolation and require explicit
		// authorization for a real PRE archive copy, as in the SIF worker.
		$env = (string) getenv('SIF_ENV');
		if (!in_array($env, ['development', 'preproduction', 'production'], true)) return;
		if ($env === 'preproduction' && getenv('SIF_POSTPAYMENT_RESGUARD_NONPROD_ENABLED') !== '1') return;
		if ($env === 'development'
			&& strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE'))) === 'redirect'
			&& $isArchive(getenv('WEB_DEV_SMTP_TEST_RECIPIENT'))) return;
		try {
			$mail = new MailSMTPComvive($username, $password, $nameUser, $username,
				$nameUser, $username, 'Resguard Gestió PrisMa', $archiveAddress, $subject, $body);
			if (!$mail->enviat()) error_log('UC-017 legacy resguard SMTP not acknowledged');
		} catch (Throwable $error) {
			// A failed internal copy must not prevent the original buyer mail.
			// No retry from an ambiguous SMTP result and no sensitive logs.
			error_log('UC-017 legacy resguard SMTP requires review');
		}
	};

	try {
		// Se crea Objeto
		$miObj = new RedsysAPI;

		$version = trim((string) ($_POST["Ds_SignatureVersion"] ?? ''));
		$datos = (string) ($_POST["Ds_MerchantParameters"] ?? '');
		$signatureRecibida = (string) ($_POST["Ds_Signature"] ?? '');
		if ($version === '' || $datos === '' || $signatureRecibida === '') {
			throw new RuntimeException('INVALID_REDSYS_SIGNATURE_ENVELOPE');
		}

		$decodec = $miObj->decodeMerchantParameters($datos);
		$kc = trim((string) getenv('REDSYS_MERCHANT_KEY'));
		if ($kc === '') {
			throw new RuntimeException('REDSYS_MERCHANT_KEY_NOT_CONFIGURED');
		}
		$firma = $miObj->createMerchantSignatureNotifForVersion($kc, $datos, $version);
		$normalizeSignature = static function (string $value): string {
			return rtrim(strtr(trim($value), '-_', '+/'), '=');
		};
		if (!hash_equals(
			$normalizeSignature((string) $firma),
			$normalizeSignature($signatureRecibida)
		)) {
			throw new RuntimeException('INVALID_REDSYS_SIGNATURE');
		}

	   $ordre = $miObj->getParameter('Ds_Order');
		$dateComanda = $miObj->getParameter('Ds_Date');
		$horaComanda = $miObj->getParameter('Ds_Hour');
		$preu = $miObj->getParameter('Ds_Amount');
		$merchantData = trim((string) $miObj->getParameter('Ds_MerchantData'));
	   $codiResposta = $miObj->getParameter("Ds_Response");
		$currency = trim((string) $miObj->getParameter('Ds_Currency'));
		$callbackTerminal = trim((string) $miObj->getParameter('Ds_Terminal'));
		$callbackMerchantCode = trim((string) $miObj->getParameter('Ds_MerchantCode'));
		$transactionType = trim((string) $miObj->getParameter('Ds_TransactionType'));

		$order = trim((string) $ordre);
		if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order)) {
			throw new RuntimeException('INVALID_REDSYS_ORDER');
		}
		if (!preg_match('/^UC017G([1-9][0-9]*)A([1-9][0-9]*)$/D', $merchantData, $context)) {
			throw new RuntimeException('INVALID_REDSYS_MERCHANT_CONTEXT');
		}
		$giftId = (int) $context[1];
		$expectedCents = (int) $context[2];
		if (!ctype_digit((string) $preu) || (int) $preu !== $expectedCents) {
			throw new RuntimeException('REDSYS_AMOUNT_MISMATCH');
		}
		if ($currency !== '978') {
			throw new RuntimeException('REDSYS_CURRENCY_MISMATCH');
		}
		$expectedTerminal = trim((string) getenv('REDSYS_TERMINAL'));
		if ($expectedTerminal === '' || $callbackTerminal !== $expectedTerminal) {
			throw new RuntimeException('REDSYS_TERMINAL_MISMATCH');
		}
		$expectedMerchantCode = trim((string) getenv('REDSYS_MERCHANT_CODE'));
		if ($expectedMerchantCode === '' || $callbackMerchantCode !== $expectedMerchantCode) {
			throw new RuntimeException('REDSYS_MERCHANT_CODE_MISMATCH');
		}
		if ($transactionType !== '0') {
			throw new RuntimeException('REDSYS_TRANSACTION_TYPE_MISMATCH');
		}
		$importPag = number_format($expectedCents / 100, 2, '.', '');

		if (intval($codiResposta)>=0 && intval($codiResposta)<=99) {
			$tipusError =  "Transacció autoritzada per a pagaments i preautoritzacions";

			require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
			$connexio = new ConnexioBBDDSTMT();
			$connexio->connectarBD();

			// El regal es resol exclusivament des de l'ID inclòs al MerchantData signat.
			$lockName = 'uc017_legacy_gift_' . $giftId;
			$stmtLock = $connexio->prepare('SELECT GET_LOCK(?, 5)');
			$stmtLock->bind_param("s", $lockName);
			$stmtLock->execute();
			$stmtLock->bind_result($lockAcquired);
			$stmtLock->fetch();
			$connexio->closeStmt();
			if ((int) $lockAcquired !== 1) {
				throw new RuntimeException('LEGACY_GIFT_CALLBACK_LOCK_UNAVAILABLE');
			}

			$cnsRegal = "SELECT CODI, IMPORT, NOM_CURS, CCURS, NOMC, NIFC, MAILC, ADRECAC,
				POBLEC, CPC, FACT_REL FROM regal WHERE ID=? LIMIT 2";
			$stmtRegal=$connexio->prepare($cnsRegal);
			$stmtRegal->bind_param("i", $giftId);
			$stmtRegal->execute();
			$stmtRegal->store_result();
			if ($stmtRegal->num_rows() !== 1) {
				$connexio->closeStmt();
				throw new RuntimeException('LEGACY_GIFT_CALLBACK_TARGET_INVALID');
			}
			$stmtRegal->bind_result($codiRegal, $authoritativeAmount, $nomCurs, $codiCurs, $nomC, $nifC,
				$mailC, $adrecaC, $pobleC, $cpC, $factRel);
			$stmtRegal->fetch();
			$connexio->closeStmt();
			$authoritativeCents = (int) round((float) $authoritativeAmount * 100);
			if ($authoritativeCents !== $expectedCents) {
				throw new RuntimeException('LEGACY_GIFT_AUTHORITATIVE_AMOUNT_MISMATCH');
			}

			// Calculem la data de pagament de la comanda
			$textDataPag = new Text($dateComanda);
			$dataPagRevert = $textDataPag->replace('%2F','-');
			$vectDataPagRevert = explode('-', $dataPagRevert);
			$dataPag = $vectDataPagRevert[2]."-".$vectDataPagRevert[1]."-".$vectDataPagRevert[0];

			$horaComanda .= ":00";

			$dataPagCompleta = $dataPag." ".$horaComanda;
			$dataPagNewFormat = $dateComanda." ".$horaComanda;

			// Calculem el número de la factura relacionada
			$cnsFactRel = "SELECT factura_relacionada FROM factures
				ORDER BY factura_relacionada DESC LIMIT 1";
			$stmtFactRel=$connexio->prepare($cnsFactRel);
			$stmtFactRel->execute();
			$stmtFactRel->bind_result($lastFactRel);
			$stmtFactRel->store_result();
			if ( $stmtFactRel->num_rows() > 0 ) {
				$stmtFactRel->fetch();
				$factura = intval($lastFactRel)+1;
			}
			else {
				$factura = 1;
			}
			$connexio->closeStmt();

			// Calculem l'any fiscal
			$anyFiscal = date('Y');

			$tipusFact = "A";

			// Calculem l'ordre de la factura
			$cnsOrdre = "SELECT ordre FROM factures WHERE ANY = ? AND TIPUS = ?
			ORDER BY any DESC, ordre DESC LIMIT 1";
			$stmtOrdre=$connexio->prepare($cnsOrdre);
			$stmtOrdre->bind_param("ds", $anyFiscal, $tipusFact);
			$stmtOrdre->execute();
			$stmtOrdre->bind_result($lastOrdreFact);
			$stmtOrdre->store_result();
			if ( $stmtOrdre->num_rows() > 0 ) {
				$stmtOrdre->fetch();
				$ordreFact = intval($lastOrdreFact)+1;
			}
			else {
				$ordreFact = 1;
			}
			$connexio->closeStmt();

			// Calculem el número  de la factura
			$numFact = "A".$anyFiscal."/".$ordreFact;

			// Buscquem la data actual de la factura'
			$dataActual = date('Y')."-".date('m')."-".date('d')." ".date('H').":".date('i').":".date('s');

			// Calculem la rao de la factura
			$rao = $nomC;
			$cif = $nifC;

			// Calculem el concepte 1 i el concepte 2 de la factura
			$concepte1 = "Curs regal ".$nomCurs;
			$concepte2 = "Codi ".$codiRegal;

			// Calculem el valor de l'entitat i la forma de pagament de la factura
			$entitat = "Asso";
			$formaPagament = "TPV";

			require_once PrismaWebLayout::path('Curs.php');

			if (intval($codiCurs)==0) {
				$cursR = new Curs($codiCurs, '');
				$hores = $cursR->obtenirHores()->obtenirNumero();
			}
			else {
				$hores = intval($codiCurs);
			}

			if ($factRel==0) { //No ha pagat
				//afegir la factura a FACTURES
				$insertBD = "INSERT INTO factures (factura_relacionada, TIPUS, ANY, ORDRE, NUM, DATA,
									data_pagament, NUM_COMANDA, RAO, CIF, ADRECA, CP, POBLACIO, CONCEPTE1,
									CONCEPTE2, IMPORT, ENTITAT, FORMA_PAGAMENT, CURS, HORES)
								 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
				$stmtInsert=$connexio->prepare($insertBD);
				$stmtInsert->bind_param("dsddsssdsssssssdsssd",
					$factura, $tipusFact, $anyFiscal, $ordreFact, $numFact, $dataActual, $dataActual,
					$order, $rao, $cif, $adrecaC, $cpC, $pobleC, $concepte1, $concepte2,
					$importPag, $entitat, $formaPagament, $codiCurs, $hores);
				$stmtInsert->execute();
				$idInserit = $connexio->lastInsertId();
				$stmtInsert->fetch();
				$connexio->closeStmt();

				//actualitzar el registre del regal amb la factura utilitzada
				$updateBD = "UPDATE regal SET FACT_REL=? WHERE ID=?";
				$stmtUpdate=$connexio->prepare($updateBD);
				$stmtUpdate->bind_param("di", $factura, $giftId);
				$stmtUpdate->execute();
				$stmtUpdate->fetch();
				$connexio->closeStmt();

				//buscar el username i el password d'autentificació de prisma
				$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND
								DATAI<=CURRENT_TIMESTAMP AND
								(DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
				$stmt=$connexio->prepare($cnsParam);
				$stmt->bind_param("s", $tipusParam);
				$tipusParam = 'autentificacioPagament';
				$stmt->execute();
				$stmt->bind_result($valor);
				$stmt->fetch();
				$autentificacioInscripcio = explode('|',$valor);
				$username = $autentificacioInscripcio[0];
				$password = $autentificacioInscripcio[1];
				$nameUser = $autentificacioInscripcio[2];
				$connexio->closeStmt();

				$subject = "Confirmació de pagament del val regal ".$codiRegal;

				$missatge = "<p>Benvolgut/da ".$nomC.",</p>
				<p>
					Hem rebut correctament el teu pagament per al val regal
					amb el codi <strong>".$codiRegal.("</strong>.
				</p>
				<p>
					En <a title='Targeta regal. Versió digital'
						 href=\"" . PrismaPayUrls::webBase() . "/targetes-regal/").$codiRegal."_targeta_regal_versio_digital.pdf\">
						 aquest enllaç</a> trobaràs la targeta regal en format PDF.
				</p>
				<p>Et recordem que el codi té una validesa d’un any des
				de la compra de la targeta regal.</p>
				<p>Gràcies per haver escollit regalar un dels nostres cursos!</p>";

				$nomFromHead = $nameUser;
				$correuFromHead = $username;
				$nomReplyHead = $nameUser;
				$correuReplyHead = $username;

				$sendArchive($username, $password, $nameUser,
					'Confirmació de pagament del val regal - ' . $order,
					$archiveBody(true, [
						'Comprador' => $archiveField($nomC, $codiRegal),
						'Curs o val regal' => $archiveField($nomCurs, $codiRegal),
						'Import' => $importPag . ' EUR',
						'Data i hora de compra' => $archiveDate($dateComanda, $horaComanda),
						'N. de comanda' => $order,
						'Identificador intern del regal' => (string) $giftId,
						'Referència de factura' => (int) $idInserit > 0 ? $archiveField($numFact, $codiRegal) : '',
					])
				);
				// Keep the original customer confirmation, never send its
				// credential-bearing message to an archive alias.
				if ($buyerDeliveryAllowed($mailC)) {
					$mailAlumne = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
						$nomReplyHead, $correuReplyHead, $nomC, $mailC, $subject, $missatge);
				} else {
					error_log('UC-017 legacy buyer delivery requires recipient review');
				}
			}

			$stmtUnlock = $connexio->prepare('SELECT RELEASE_LOCK(?)');
			$stmtUnlock->bind_param("s", $lockName);
			$stmtUnlock->execute();
			$connexio->closeStmt();
			$connexio->desconectarBD();
		}
	   else {
	      if ($codiResposta == "0101") {
				$tipusError =  "Targeta caducada";
			}
			else if ($codiResposta == "0102") {
				$tipusError =  "Targeta en excepció transitòria o sota sospita de frau";
			}
			else if ($codiResposta == "0106") {
				$tipusError =  "Intents de PIN excedits";
			}
			else if ($codiResposta == "0125") {
				$tipusError =  "Targeta no efectiva";
			}
			else if ($codiResposta == "0129") {
				$tipusError =  "Codi de seguretat (CVV2/CVC2) incorrecte";
			}
			else if ($codiResposta == "0180") {
				$tipusError =  "Targeta aliena al servei";
			}
			else if ($codiResposta == "0184") {
				$tipusError =  "Error en la autenticación del titular";
				$tipusError =  "Error en l’autenticació del titular";
			}
			else if ($codiResposta == "0190") {
				$tipusError =  "Denegación del emisor sin especificar motivo";
				$tipusError =  "Denegació de l’emissor sense especificar el motiu";
			}
			else if ($codiResposta == "0191") {
				$tipusError =  "Fecha de caducidad errónea";
				$tipusError =  "Data de caducitat errònia";
			}
			else if ($codiResposta == "0195") {
				$tipusError =  "Requiere autenticación SCA";
				$tipusError =  "Es requereix autenticació SCA";
			}
			else if ($codiResposta == "0202") {
				$tipusError =  "Tarjeta en excepción transitoria o bajo sospecha de fraude con retirada de tarjeta";
				$tipusError =  "Targeta en excepció transitòria o sota sospita de frau amb retirada de targeta";
			}
			else if ($codiResposta == "0904") {
				$tipusError =  "Comerç no registrat al FUC";
			}
			else if ($codiResposta == "0909") {
				$tipusError =  "Error de sistema";
			}
			else if ($codiResposta == "0913") {
				$tipusError =  "Pedido repetido";
				$tipusError =  "Comanda repetida";
			}
			else if ($codiResposta == "0944") {
	         $tipusError =  "Sesión Incorrecta";
				$tipusError =  "Sessió Incorrecta";
			}
			else if ($codiResposta == "0950") {
				$tipusError =  "Operación de devolución no permitida";
				$tipusError =  "Operació de devolució no permesa";
			}
			else if ($codiResposta == "9912/0912") {
				$tipusError =  "Emisor no disponible";
				$tipusError =  "Emissor no disponible";
			}
			else if ($codiResposta == "9064") {
				$tipusError =  "Número de posiciones de la tarjeta incorrecto";
				$tipusError =  "Número de posicions de la targeta incorrecte";
			}
			else if ($codiResposta == "9078") {
				$tipusError =  "Tipo de operación no permitida para esa tarjeta";
				$tipusError =  "Tipus d’operació no permesa per a aquesta targeta";
			}
			else if ($codiResposta == "9093") {
				$tipusError =  "Tarjeta no existente";
				$tipusError =  "Targeta inexistent";
			}
			else if ($codiResposta == "9094") {
				$tipusError =  "Rechazo servidores internacionales";
				$tipusError =  "Rebuig de servidors internacionals";
			}
			else if ($codiResposta == "9104") {
				$tipusError =  "Comercio con \"titular seguro\" y titular sin clave de compra segura";
				$tipusError =  "Comerç amb «titular segur» i titular sense clau de compra segura";
			}
			else if ($codiResposta == "9218") {
				$tipusError =  "El comercio no permite op. seguras por entrada /operaciones";
				$tipusError =  "El comerç no permet operacions segures per les entrades «operacions»";
			}
			else if ($codiResposta == "9253") {
				$tipusError =  "Tarjeta no cumple el check-digit";
				$tipusError =  "La targeta no compleix el <em>check-digit</em>";
			}
			else if ($codiResposta == "9256") {
				$tipusError =  "El comercio no puede realizar preautorizaciones";
				$tipusError =  "El comerç no pot realitzar preautoritzacions";
			}
			else if ($codiResposta == "9257") {
				$tipusError =  "Esta tarjeta no permite operativa de preautorizaciones";
				$tipusError =  "Aquesta targeta no permet l’ús de preautorizacions";
			}
			else if ($codiResposta == "9261") {
				$tipusError =  "Operación detenida por superar el control de restricciones en la entrada al SIS";
				$tipusError =  "Operació aturada per superar el control de restriccions en l’entrada al SIS";
			}
			else if ($codiResposta == "9915") {
				$tipusError =  "A petición del usuario se ha cancelado el pago";
				$tipusError =  "Pagament cancel·lat a petició de l’usuari";
			}
			else if ($codiResposta == "9997") {
				$tipusError =  "Se está procesando otra transacción en SIS con la misma tarjeta";
				$tipusError =  "S’està processant una altra transacció SIS amb la mateixa targeta";
			}
			else if ($codiResposta == "9998") {
				$tipusError =  "Operación en proceso de solicitud de datos de tarjeta";
				$tipusError =  "Operació en procés de sol·licitud de dades de targeta";
			}

			require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
			$connexio = new ConnexioBBDDSTMT();
			$connexio->connectarBD();

			$cnsRegal = "SELECT CODI, NOM_CURS, CCURS, NOMC, NIFC, MAILC, ADRECAC,
				POBLEC, CPC, FACT_REL FROM regal WHERE ID=? LIMIT 2";
			$stmtRegal=$connexio->prepare($cnsRegal);
			$stmtRegal->bind_param("i", $giftId);
			$stmtRegal->execute();
			$stmtRegal->store_result();
			if ($stmtRegal->num_rows() !== 1) {
				$connexio->closeStmt();
				throw new RuntimeException('LEGACY_GIFT_CALLBACK_TARGET_INVALID');
			}
			$stmtRegal->bind_result($codiRegal, $nomCurs, $codiCurs, $nomC, $nifC,
				$mailC, $adrecaC, $pobleC, $cpC, $factRel);
			$stmtRegal->fetch();
			$connexio->closeStmt();

			//consulta per buscar la key de prisma $key
			$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
							AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
			$stmt=$connexio->prepare($cnsParam);
			$stmt->bind_param("s", $tipusParam);
			$tipusParam = 'keyEncriptar';
			$stmt->execute();
			$stmt->bind_result($keyEncr);
			$stmt->fetch();
			$connexio->closeStmt();

			require_once PrismaWebLayout::path('GiftLegacyLinkToken.php');
			$hashIdPag = GiftLegacyLinkToken::issue(
				(string) $codiRegal,
				(string) $keyEncr,
				'payment'
			);


			//buscar el username i el password d'autentificació de prisma
			$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND
							DATAI<=CURRENT_TIMESTAMP AND
							(DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
			$stmt=$connexio->prepare($cnsParam);
			$stmt->bind_param("s", $tipusParam);
			$tipusParam = 'autentificacioPagament';
			$stmt->execute();
			$stmt->bind_result($valor);
			$stmt->fetch();
			$autentificacioInscripcio = explode('|',$valor);
			$username = $autentificacioInscripcio[0];
			$password = $autentificacioInscripcio[1];
			$nameUser = $autentificacioInscripcio[2];
			$connexio->closeStmt();

			$connexio->desconectarBD();

			$subject = "Error en el pagament del val regal ".$codiRegal;
			$paymentOptions = (static function (): string {
				$giftPaymentOptions = true;
				$giftCardAvailable = true;
				$missatge = '';
				require PrismaWebLayout::path('templates/dades/pagaments/missatgeTextManeresPagar2.php');
				return (string) $missatge;
			})();
			$paymentOptions = strtr($paymentOptions, [
				'[URL_PAGAMENT]' => htmlspecialchars(PrismaPayUrls::url('/regal/pagament/').$hashIdPag, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
				'[TYPE]' => 'val regal',
				'[TITOL]' => htmlspecialchars((string) $nomCurs, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
				'[CODI]' => htmlspecialchars((string) $codiRegal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
			]);

			$missatge = "<p>Benvolgut/da ".htmlspecialchars((string) $nomC, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').",</p>
			<p>Hem detectat que el teu pagament amb targeta de crèdit del curs <strong>"
				.htmlspecialchars((string) $nomCurs, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."</strong>
				no s’ha completat amb èxit.</p>
			<p>Pots tornar a intentar el pagament amb targeta o fer-lo per transferència:</p>"
			.$paymentOptions.
			"<p>Recorda que per realitzar el pagament amb targeta cal que des de la teva entitat
			bancària t'hagin activat el servei de pagament segur.</p>
			<p>Si fas el pagament per transferència, un cop l’hàgim rebut correctament, en dos dies laborables
			com a màxim t’enviarem un correu electrònic de confirmació del moviment bancari.</p>";

			$nomFromHead = $nameUser;
			$correuFromHead = $username;
			$nomReplyHead = $nameUser;
			$correuReplyHead = $username;
			$sendArchive($username, $password, $nameUser,
				'Error en el pagament del val regal - ' . $order,
				$archiveBody(false, [
					'Comprador' => $archiveField($nomC, $codiRegal),
					'Curs o val regal' => $archiveField($nomCurs, $codiRegal),
					'Import de l’intent' => $importPag . ' EUR',
					'Data i hora' => $archiveDate($dateComanda, $horaComanda),
					'N. de comanda' => $order,
					'Identificador intern del regal' => (string) $giftId,
					'Resposta Redsys' => preg_match('/^\d{4}$/D', (string) $codiResposta) ? (string) $codiResposta : '',
				])
			);
			if ($buyerDeliveryAllowed($mailC)) {
				$mailAlumne = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
					$nomReplyHead, $correuReplyHead, $nomC, $mailC, $subject, $missatge);
			} else {
				error_log('UC-017 legacy buyer delivery requires recipient review');
			}

			$connexio->desconectarBD();
	   }
	}
	catch(Throwable $e) {
		http_response_code(400);
		error_log(
			'UC-017 legacy Redsys callback rejected: '
			. get_class($e)
			. ' code='
			. (string) $e->getCode()
		);
	}

?>
