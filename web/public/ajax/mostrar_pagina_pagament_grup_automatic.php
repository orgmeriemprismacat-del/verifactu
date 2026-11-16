<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

// Legacy includes may emit trailing whitespace after a PHP closing tag.
// Buffer it so rejected gp2/V1 tokens still return HTTP 400 with buffering disabled.
ob_start();
require_once PrismaWebLayout::path('inc/PayBrowserAccess.php');
require_once PrismaWebLayout::path('inc/LegacyPaymentToken.php');
require_once PrismaWebLayout::path('inc/GroupedPaymentAccessToken.php');
require_once PrismaWebLayout::path('inc/GroupedPaymentTokenPolicy.php');
require_once PrismaWebLayout::path('inc/GroupedPaymentLegacyCompatibility.php');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Edicio.php');
include PrismaWebLayout::path('PagamentGrupAutomatic.php');

// DEV-only content fingerprints identify which private checkout PHP actually
// runs; GitHub main and an FTP deployment are not the same thing. Never expose
// filesystem paths or secrets and never use these fingerprints for authorization.
if ((string) getenv('SIF_ENV') === 'development') {
    foreach ([
        'PagamentGrupAutomatic.php' => 'X-Prisma-Pay-Renderer-SHA',
        'Curs.php' => 'X-Prisma-Pay-Curs-SHA',
    ] as $logical => $headerName) {
        $sourceFile = PrismaWebLayout::path($logical);
        $sourceSha = is_file($sourceFile) ? hash_file('sha256', $sourceFile) : false;
        if (is_string($sourceSha) && preg_match('/^[a-f0-9]{64}$/D', $sourceSha) === 1) {
            header($headerName . ': ' . substr($sourceSha, 0, 12));
        }
    }
}

// Only stable phase names may reach the private log. Never record a bearer,
 // IDPAG, customer identity, credentials, request path, query or SQL text.
$groupPaymentStage = 'ACCESS_TOKEN';
try {
	$encr = PayBrowserAccess::token('mostrar_pagina_pagament_grup_automatic.php');
	$groupPaymentStage = 'WEB_DB_CONNECT';

	$connexio = new ConnexioBBDDSTMT();
	$connexio->connectarBD();
	$groupPaymentStage = 'ENCRYPTION_KEY_READ';

	// Two simultaneous active key rows are a server-side ambiguity, not a
	// customer token error. Read at most two and fail closed unless unique.
	$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2";
	$stmt=$connexio->prepare($cnsParam);
	if (!$stmt) {
		throw new RuntimeException('GROUPED_PAYMENT_KEY_QUERY_UNAVAILABLE', 503);
	}
	$tipusParam = 'keyEncriptar';
	$keyEncr = null;
	if (!$stmt->bind_param("s", $tipusParam) || !$stmt->execute()
		|| !$stmt->bind_result($keyEncr)) {
		$connexio->closeStmt();
		throw new RuntimeException('GROUPED_PAYMENT_KEY_QUERY_UNAVAILABLE', 503);
	}
	$keyFound = $stmt->fetch();
	$secondKeyRow = $keyFound === true ? $stmt->fetch() : null;
	$connexio->closeStmt();
	// A missing, empty or ambiguous active key is a PAY service failure.
	// mysqli_stmt::fetch() returns null only when there is no next row;
	// false indicates an error and must not be accepted as unique.
	if ($keyFound !== true || $secondKeyRow !== null
		|| !is_string($keyEncr) || trim($keyEncr) === '') {
		throw new RuntimeException('GROUPED_PAYMENT_KEY_UNAVAILABLE', 503);
	}

	$mostrar = '';
	$groupPaymentStage = 'TOKEN_DECODE';
	// Token failures MUST be HTTP denials, not HTTP 200 error pages.
	// This wrapper contains only crypto/allowlist verification, never SQL effects.
	try {
		// gp2 covers IV, ciphertext and expiry before decrypting. The
		// historical V1 link stays readable while the opt-in cutover is OFF.
		// After cutover, V1 requires an explicit token SHA-256 allowlist + end date.
		if (str_starts_with($encr, GroupedPaymentAccessToken::PREFIX)) {
			$original_idInsc = GroupedPaymentAccessToken::decode($encr, (string) $keyEncr);
		} else {
			if (GroupedPaymentTokenPolicy::cutoverEnabled()
				&& !GroupedPaymentLegacyCompatibility::isTokenAllowed($encr)) {
				throw new RuntimeException('GROUPED_PAYMENT_LEGACY_LINK_REVIEW_REQUIRED', 400);
			}
			$original_idInsc = LegacyPaymentToken::decode($encr, (string) $keyEncr);
		}
	} catch (RuntimeException $tokenError) {
		http_response_code(400);
		throw $tokenError;
	}
if ($original_idInsc > 0) {
		$groupPaymentStage = 'ENROLLMENT_SCOPE';
		$pagament = new PagamentGrupAutomatic($original_idInsc);
		$groupPaymentStage = 'VIEW_RENDER';
		$mostrar = $pagament->mostrar();
   }
	else {
		$mostrar = missatgeError('1501');
	}

	$connexio->desconectarBD();
	$groupPaymentStage = 'COMPLETE';

	echo $mostrar;
}
catch(Throwable $e) {
    // An Error 1501 is a presentation fallback, not a diagnosis. Correlate
    // only fixed phase/cause tags in the PRIVATE PHP log with this opaque ID.
    $groupPaymentTrace = bin2hex(random_bytes(8));
    header('X-Prisma-Pay-Group-Trace: ' . $groupPaymentTrace);
    $known = [
        'GROUPED_PAYMENT_KEY_UNAVAILABLE' => 'KEY_NOT_UNIQUE_OR_MISSING',
        'GROUPED_PAYMENT_KEY_QUERY_UNAVAILABLE' => 'KEY_QUERY_FAILED',
        'GROUPED_PAYMENT_LEGACY_LINK_REVIEW_REQUIRED' => 'LEGACY_LINK_DISABLED',
        'Token de pagament no vàlid.' => 'TOKEN_INVALID',
        'GROUP_VIEW_QUERY_UNAVAILABLE' => 'GROUP_QUERY_FAILED',
        'GROUP_VIEW_SCOPE_AMBIGUOUS' => 'GROUP_SCOPE_AMBIGUOUS',
        'GROUP_VIEW_SCOPE_NOT_FOUND' => 'GROUP_SCOPE_NOT_FOUND',
        'PACK_VIEW_SCOPE_QUERY_UNAVAILABLE' => 'PACK_SCOPE_QUERY_FAILED',
        'PACK_VIEW_SCOPE_NOT_FOUND' => 'PACK_SCOPE_NOT_FOUND',
        'PACK_VIEW_MEMBERS_QUERY_UNAVAILABLE' => 'PACK_MEMBERS_QUERY_FAILED',
        'PACK_CHECKOUT_ID_INVALID' => 'PACK_CHECKOUT_ID_INVALID',
        'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED' => 'PACK_CHECKOUT_SECRET_MISSING',
        'PAY_URL_ENVIRONMENT_NOT_CONFIGURED' => 'PAY_URL_ENVIRONMENT_MISSING',
        'WEB_URL_ENVIRONMENT_NOT_CONFIGURED' => 'WEB_URL_ENVIRONMENT_MISSING',
        'PACK_VIEW_INFO_QUERY_UNAVAILABLE' => 'PACK_INFO_QUERY_FAILED',
        'PACK_VIEW_INFO_NOT_FOUND' => 'PACK_INFO_NOT_FOUND',
        'PACK_VIEW_REFERENCE_MALFORMED' => 'PACK_REFERENCE_MALFORMED',
        'PACK_VIEW_REFERENCE_CONFLICT' => 'PACK_REFERENCE_CONFLICT',
        'PACK_VIEW_REFERENCE_NOT_FOUND' => 'PACK_REFERENCE_NOT_FOUND',
        'PACK_VIEW_EDITION_INFO_UNAVAILABLE' => 'PACK_EDITION_INFO_FAILED',
        'PACK_VIEW_EDITION_NOT_FOUND' => 'PACK_EDITION_NOT_FOUND',
        'PACK_VIEW_EDITION_AMBIGUOUS' => 'PACK_EDITION_AMBIGUOUS',
        'PACK_VIEW_EDITION_METADATA_INVALID' => 'PACK_EDITION_METADATA_INVALID',
        'PACK_VIEW_MEMBERS_NOT_FOUND' => 'PACK_MEMBERS_NOT_FOUND',
        'GROUPED_VIEW_BALANCE_UNAVAILABLE' => 'GROUP_BALANCE_INVALID',
    ];
    $reason = $known[$e->getMessage()] ?? 'UNCLASSIFIED';
    $sqlState = '';
    if ($e instanceof mysqli_sql_exception) {
        $reason = 'MYSQL_ERRNO_' . max(0, (int) $e->getCode());
        $rawState = method_exists($e, 'getSqlState') ? (string) $e->getSqlState() : '';
        if (preg_match('/^[A-Z0-9]{5}$/D', $rawState) === 1) {
            $sqlState = ' sqlstate=' . $rawState;
        }
    }
    // getFile()/getLine() describe the site of the PHP failure without
    // recording the exception text, private absolute paths or stack arguments.
    // Only allowlisted source basenames appear in the private log.
    $safeFiles = [
        'PagamentGrupAutomatic.php', 'Edicio.php', 'EdicioPack.php',
        'Curs.php', 'Perfil.php', 'ConnexioBBDD_PreparedStatment.php',
        'Text.php', 'Numero.php', 'Url.php', 'Video.php', 'Imatge.php',
        'RecipientScopedCheckout.php', 'WebDatabaseConfig.php',
    ];
    $originName = basename((string) $e->getFile());
    $origin = in_array($originName, $safeFiles, true) ? $originName : 'OTHER';
    $originLine = max(0, (int) $e->getLine());
    if ($e instanceof Error) {
        $errorText = $e->getMessage();
        if (str_contains($errorText, 'Call to a member function')
            && str_contains($errorText, ' on bool')) {
            $reason = 'LEGACY_PREPARE_FALSE';
        } elseif (str_contains($errorText, 'mysqli_stmt object is already closed')) {
            $reason = 'MYSQLI_STMT_ALREADY_CLOSED';
        } elseif (str_starts_with($errorText, 'Call to undefined function')) {
            $reason = 'UNDEFINED_FUNCTION';
        } elseif (str_contains($errorText, 'Class ')
            && str_contains($errorText, ' not found')) {
            $reason = 'MISSING_CLASS';
        } elseif (str_contains($errorText, 'Failed opening required')) {
            $reason = 'MISSING_DEPENDENCY';
        } elseif (str_starts_with($errorText, 'Call to undefined method')) {
            $reason = 'UNDEFINED_METHOD';
        }
        unset($errorText);
    }
    // Trace only the closeStmt callsite, never stack arguments, SQL or user data.
    // getFile()/getLine() point at mysqli_stmt::close() in the wrapper, which
    // hides the actual legacy caller. A single allowlisted frame is enough.
    $closeStmtCallsite = '';
    if ($originName === 'ConnexioBBDD_PreparedStatment.php' && $e instanceof Error) {
        foreach ($e->getTrace() as $frame) {
            if (($frame['class'] ?? '') !== 'ConnexioBBDDSTMT'
                || ($frame['function'] ?? '') !== 'closeStmt') {
                continue;
            }
            $callerName = basename((string) ($frame['file'] ?? ''));
            $callerLine = max(0, (int) ($frame['line'] ?? 0));
            $closeStmtCallsite = ' callsite='
                . (in_array($callerName, $safeFiles, true) && $callerLine > 0
                    ? $callerName . ':' . $callerLine : 'OTHER');
            break;
        }
        if ($closeStmtCallsite === '') {
            $closeStmtCallsite = ' callsite=UNKNOWN';
        }
    }
    error_log('PAY_GROUP_VIEW_1501 trace=' . $groupPaymentTrace
        . ' stage=' . $groupPaymentStage . ' reason=' . $reason
        . ' site=' . $origin . ' line=' . $originLine
        . $sqlState . $closeStmtCallsite . ' class=' . get_class($e));
    if (isset($connexio) && is_object($connexio)) {
        try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
    }
    // A DB/service error must never look like a successful AJAX checkout.
    // Preserve a 400 from the authenticated token guard; unknown failures
    // are temporarily unavailable, not proof of missing or paid debt.
    $status = http_response_code();
    if (!is_int($status) || $status < 400) {
        http_response_code($e->getCode() === 404 ? 404 : 503);
    }
    if ($e->getCode() === 404) echo mostrarPagina404();
    else echo missatgeError('1501');
}

ob_end_flush();
?>
