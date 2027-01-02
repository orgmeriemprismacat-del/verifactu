<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PayBrowserAccess.php');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('inc/LegacyPaymentToken.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('PagamentTallerAutomatic.php');
include PrismaWebLayout::path('PagamentCursAutomatic.php');

$stage = 'WEB_DB_CONNECT';
try {
	$connexio = new ConnexioBBDDSTMT('READ_ONLY');
	$connexio->connectarBD();

	// Selective promotion of the UC-106 v1 handoff from the owner PR #1004.
	// USOC secretary handoff is still owned by #1004; do not enable it here.
	$stage = 'TOKEN_AND_ENROLLMENT_ACCESS';
	$accessToken = PayBrowserAccess::token('mostrar_pagina_pagament_automatic.php');
	// Do not permit a manually replayed old cookie to bypass the recovery screen.
	if (getenv('SIF_ENV') !== 'production' && getenv('SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED') === '1'
		&& !preg_match('/^cp2[.]([1-9][0-9]{0,9})[.][0-9a-f]{64}$/D', $accessToken)
		&& !str_starts_with($accessToken, 'v1.') && !UsocPaymentHandoffToken::matches($accessToken)) {
		http_response_code(403);
		exit('Cal recuperar l’accés des de l’enllaç original de pagament.');
	}
	if (preg_match('/^cp2[.]([1-9][0-9]{0,9})[.][0-9a-f]{64}$/D',$accessToken,$payerParts)) {
        if (!isset($GLOBALS['prisma_payer_admit'])) throw new RuntimeException('PAYMENT_LINK_REVOKED',403);
        $originalIdPag=(int)$payerParts[1];
    } elseif (str_starts_with($accessToken, 'v1.')) {
		// UC106 portal: reuse UC014's signed, expiring CURS handoff.
		// The issuer checked the logged-in student; PAY rechecks durable identity.
		require_once PrismaWebLayout::path('CourseCheckoutToken.php');
		$courseAccess = CourseCheckoutToken::verify($accessToken);
		$idpagClaim = (string) $courseAccess['idpag'];
        $stmt = $connexio->prepare("SELECT ID FROM inscripcions WHERE IDPAG = ?
			AND (TIPUS_INSC IS NULL OR TIPUS_INSC IN ('', 'I', 'R'))
			AND `INSC CURS` IN ('0', '1', 'M')
			AND (TIPUS_DESC IS NULL OR TIPUS_DESC <> 4 OR VALID_DESC = 1)
            AND NOT EXISTS (SELECT 1 FROM inscripcions other WHERE other.IDPAG = inscripcions.IDPAG
                AND other.ID <> inscripcions.ID AND other.`INSC CURS` IN ('0', '1', 'M'))
			LIMIT 2");
		$stmt->bind_param('s', $idpagClaim);
		$stmt->execute();
		$stmt->store_result();
		if ($stmt->num_rows !== 1) {
			throw new RuntimeException('COURSE_ACCESS_ENROLLMENT_NOT_UNIQUE', 409);
		}
		$stmt->bind_result($currentEnrollmentId);
		$stmt->fetch();
		$connexio->closeStmt();
		if ((string) $currentEnrollmentId !== (string) $courseAccess['enrollment_id']) {
			throw new RuntimeException('COURSE_ACCESS_ENROLLMENT_CHANGED', 409);
		}
		$originalIdPag = $courseAccess['idpag'];
	} elseif (UsocPaymentHandoffToken::matches($accessToken)) {
		$claims = UsocPaymentHandoffToken::verify($accessToken);
		$stmt = $connexio->prepare('SELECT ID, IDPAG, CORREU, TIPUS_DESC, VALID_DESC, A_PAGAR, '
			. 'USOC_PAYMENT_MODEL, ENTITAT, `INSC CURS`, TIPUS_INSC '
			. 'FROM inscripcions WHERE IDPAG = ? AND `INSC CURS` IN (\'0\', \'1\', \'M\') LIMIT 2');
		$idpagClaim = (string) $claims['idpag'];
		$stmt->bind_param('s', $idpagClaim);
		$stmt->execute();
		$stmt->store_result();
		if ($stmt->num_rows !== 1) {
			throw new RuntimeException('USOC_HANDOFF_ENROLLMENT_NOT_UNIQUE', 409);
		}
		$stmt->bind_result($id, $idpag, $email, $type, $valid, $webPayable, $model, $entity, $state, $product);
		$stmt->fetch();
		UsocPaymentHandoffToken::assertEnrollment($claims, [
			'ID' => $id, 'IDPAG' => $idpag, 'CORREU' => $email,
			'TIPUS_DESC' => $type, 'VALID_DESC' => $valid,
			'USOC_PAYMENT_MODEL' => $model, 'ENTITAT' => $entity,
			'INSC CURS' => $state, 'TIPUS_INSC' => $product,
		]);
		$connexio->closeStmt();
		if (in_array($claims['model'], ['DENIED_USOC_ORDINARY', 'DENIED_USOC_PRISMA'], true)) {
			// The usoc2 token is access only. A WEB offer is needed before
			// rendering the price; later POST and SIF independently recheck it.
			require_once PrismaWebLayout::path('inc/Uc019DeniedWebOfferGuard.php');
			Uc019DeniedWebOfferGuard::assertFrozenWebOffer(
				$connexio->connexio, (int) $id, (int) $idpag,
				(int) $type, (string) $webPayable
			);
		}
		$originalIdPag = $claims['idpag'];
	} elseif (str_starts_with($accessToken,'ct3.')) {
        require_once PrismaWebLayout::path('CourseCheckoutToken.php');
        if (!CourseCheckoutToken::productionDirectAllowed()
            || (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')==='1' && !isset($GLOBALS['prisma_payment_revocation_notice'])))
            throw new RuntimeException('COURSE_INVITATION_UNAVAILABLE',403);
        $productionPermanentLink = true;
        $originalIdPag = CourseCheckoutToken::verifyProductionPermanent($accessToken);
    } else {
		$uc107Link = str_starts_with($accessToken, 'ct1.') || str_starts_with($accessToken, 'ct2.');
		$cnsParam = "SELECT VALOR, DATABASE() FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
						AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
		$stmt=$connexio->prepare($cnsParam);
		$stmt->bind_param("s", $tipusParam);
		$tipusParam = 'keyEncriptar';
		$stmt->execute();
		if (!$stmt->store_result() || ($uc107Link && $stmt->num_rows !== 1)) {
			throw new RuntimeException('COURSE_INVITATION_KEY_INVALID', 503);
		}
		$stmt->bind_result($keyEncr, $paymentDatabase);
		$stmt->fetch();
		$connexio->closeStmt();

		if ($uc107Link) {
			require_once PrismaWebLayout::path('CourseCheckoutToken.php');
			if (!isset($GLOBALS['prisma_payer_admit'], $GLOBALS['prisma_payment_revocation_notice'])) {
				throw new RuntimeException('COURSE_INVITATION_UNAVAILABLE', 403);
			}
			$originalIdPag = CourseCheckoutToken::verifyTransitional(
				$accessToken, (string)$paymentDatabase, (string)$keyEncr
			);
		} else {
			$originalIdPag = LegacyPaymentToken::decode($accessToken, (string) $keyEncr);
		}

	}
	// A denied USOC enrollment may only enter through the actor-bound,
	// encrypted usoc2 secretary handoff. V1 portal and legacy tokens must
	// never be promoted into an alternative course-payment bypass.
	if (isset($GLOBALS['prisma_payer_admit'])) {
        ($GLOBALS['prisma_payer_admit'])((int)$originalIdPag,$accessToken);
    }
    if (!UsocPaymentHandoffToken::matches($accessToken)) {
		$denied = $connexio->prepare(
			'SELECT ID,TIPUS_DESC,A_PAGAR FROM inscripcions WHERE IDPAG = ? '
			. 'AND `INSC CURS` IN (\'0\', \'1\', \'M\') AND VALID_DESC = 2 AND TIPUS_DESC IN (0, 1) LIMIT 2'
		);
		$denyIdpag = (string) $originalIdPag;
		$denied->bind_param('s', $denyIdpag);
		$denied->execute();
		$denied->store_result();
		$hasDenied = $denied->num_rows > 0;
        if($denied->num_rows>1)throw new RuntimeException('PAYMENT_ENROLLMENT_NOT_UNIQUE',409);
        if($hasDenied){$denied->bind_result($deniedId,$deniedType,$deniedAmount);$denied->fetch();}
		$denied->close();
		if ($hasDenied) {
            require_once PrismaWebLayout::path('inc/Uc020bDeniedWebOfferGuard.php');
            if(!str_starts_with($accessToken,'v1.')||Uc020bDeniedWebOfferGuard::find($connexio->connexio,(int)$deniedId,(int)$originalIdPag,(int)$deniedType,$deniedAmount)===null)
                throw new RuntimeException('UC019_DENIAL_REQUIRES_USOC2_HANDOFF',409);
		}
	}
	$stage = 'PAYMENT_ENROLLMENT_LOOKUP';
	$mostrar = '';

	// Select the payment product only when the durable IDPAG has one
	// active academic source only; historical rows are retained. PACK/GRUP use different routes.
	// Never select an arbitrary eligible sibling or cast IDPAG to double.
	$cnsInsc = "SELECT ID,TIPUS_INSC FROM inscripcions WHERE IDPAG=? AND (`INSC CURS`='0' OR `INSC CURS`='1'
			OR (`INSC CURS`='M' AND (TIPUS_INSC <> 'T' OR TIPUS_INSC IS NULL)))
		AND NOT EXISTS (SELECT 1 FROM inscripcions other
						WHERE other.IDPAG = inscripcions.IDPAG
						  AND other.ID <> inscripcions.ID
                          AND other.`INSC CURS` IN ('0', '1', 'M'))
		LIMIT 2";
	$stmt=$connexio->prepare($cnsInsc);
	$stmt->bind_param("s", $originalIdPag);
	$stmt->execute();
	$stmt->store_result();
	if ($stmt->num_rows !== 1) {
		$connexio->closeStmt();
		throw new RuntimeException('PAYMENT_ENROLLMENT_NOT_UNIQUE', 409);
	}
	$stmt->bind_result($scopeEnrollmentId,$tipusInsc);
	$stmt->fetch();
	$connexio->closeStmt();

    // A legacy TALLER may continue through its original path; CURS must
    // enter through the historical OTP exchange or an authenticated v1.
    if (getenv('SIF_ENV') === 'production' && getenv('SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED') === '1'
        && $tipusInsc !== 'T' && !str_starts_with($accessToken, 'v1.')
        && !UsocPaymentHandoffToken::matches($accessToken)) {
        http_response_code(403);
        exit('Cal recuperar l’accés des de l’enllaç original de pagament.');
    }

    // Only verified signed handoffs may disclose a confirmed cancellation.
    // The historical CBC path remains deliberately indistinguishable before OTP.
    if ($tipusInsc !== 'T' && isset($GLOBALS['prisma_payment_revocation_notice'])
        && (str_starts_with($accessToken, 'v1.') || UsocPaymentHandoffToken::matches($accessToken))) {
        $notice = ($GLOBALS['prisma_payment_revocation_notice'])((int)$scopeEnrollmentId,(int)$originalIdPag);
        if ($notice !== null) {
            $connexio->desconectarBD();
            echo $notice;
            return;
        }
    }

	$stage = 'PAYMENT_RENDER';
	if (!empty($productionPermanentLink) && !in_array($tipusInsc,[null,'','I','R'],true))
        throw new RuntimeException('COURSE_INVITATION_SCOPE_INVALID',403);
    if (!empty($productionPermanentLink) && isset($GLOBALS['prisma_payment_revocation_notice'])) {
        $notice = ($GLOBALS['prisma_payment_revocation_notice'])((int)$scopeEnrollmentId,(int)$originalIdPag);
        if ($notice !== null) { $connexio->desconectarBD(); echo $notice; return; }
    }
	if (!empty($uc107Link)) {
		if (!in_array($tipusInsc, [null, '', 'I', 'R'], true)) {
			throw new RuntimeException('COURSE_INVITATION_SCOPE_INVALID', 403);
		}
		$notice = ($GLOBALS['prisma_payment_revocation_notice'])((int)$scopeEnrollmentId, (int)$originalIdPag);
		if ($notice !== null) {
			$connexio->desconectarBD();
			echo $notice;
			return;
		}
	}
	if ( $tipusInsc == 'T' ) {
		$pagamentInscripcio = new PagamentTallerAutomatic($originalIdPag);
		$mostrar = $pagamentInscripcio->mostrar();
	}
	else {
		$pagamentInscripcio = new PagamentCursAutomatic($originalIdPag, (!empty($uc107Link) || !empty($productionPermanentLink)) ? (int)$scopeEnrollmentId : null);
		$mostrar = $pagamentInscripcio->mostrar();
		// Public, non-personal release marker to distinguish stale PHP/Template.php
		// from stale CSS/JS without exposing private paths or the payment token.
		$uiMarker = "data-prisma-payment-ui='uc014-20261116f'";
		header('X-Prisma-Course-Payment-UI: ' . (
			str_contains($mostrar, $uiMarker) ? 'uc014-20261116f' : 'legacy-template'
		));
	}

	$connexio->desconectarBD();
	if (($tipusInsc??'')!=='T') {
        require_once PrismaWebLayout::path('inc/PayReturnNavigation.php');
        PayReturnNavigation::capture('course',(int)$originalIdPag,$accessToken);
    }
    echo $mostrar;
}
catch(Throwable $e) {
	if (isset($connexio) && is_object($connexio)) {
		try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
	}

	if ($e->getCode()==404)
		echo mostrarPagina404();
	else {
		$knownReasons = [
			'WEB_DATABASE_CONFIGURATION_INVALID',
			'COURSE_CHECKOUT_TOKEN_INVALID',
			'COURSE_CHECKOUT_TOKEN_EXPIRED',
			'UC014_COURSE_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED',
			'COURSE_ACCESS_ENROLLMENT_NOT_UNIQUE',
			'COURSE_ACCESS_ENROLLMENT_CHANGED',
			'UC019_DENIAL_REQUIRES_USOC2_HANDOFF',
			'PAYMENT_ENROLLMENT_NOT_UNIQUE',
		];
		$reason = in_array($e->getMessage(), $knownReasons, true)
			? $e->getMessage() : 'UNCLASSIFIED';
		error_log(sprintf(
			'PAY_CHECKOUT_1501 stage=%s reason=%s class=%s code=%d source=%s:%d',
			$stage, $reason, get_debug_type($e), (int) $e->getCode(),
			basename($e->getFile()), $e->getLine()
		));
		echo missatgeError('1501');
	}
}

?>
