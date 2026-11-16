<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php')
    ? __DIR__ . '/../../app/PrismaWebLayout.php'
    : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('PagamentGrupAutomatic.php');
require_once PrismaWebLayout::path('inc/PackConfirmationToken.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=utf-8');

// Only DEV exposes code fingerprints to confirm the actual private PAY release.
// These hashes cannot grant checkout access and contain no path, token or PII.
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

$connexio = null;
$stmt = null;
$packConfirmationStage = 'TOKEN_COOKIE';
try {
    // This scoped cookie was issued only by pagina_confirmacio_grup_automatic.php.
    // The bearer remains out of the AJAX URL and must never reach logs/email.
    $token = $_COOKIE['uc015_pack_confirmation'] ?? null;
    if (!is_string($token) || $token === '' || strlen($token) > 2048) {
        throw new RuntimeException('PACK_CONFIRMATION_TOKEN_INVALID', 400);
    }

    $packConfirmationStage = 'WEB_DB_CONNECT';
    $connexio = new ConnexioBBDDSTMT();
    $connexio->connectarBD();

    // A missing or overlapping active encryption key is a service failure,
    // not evidence that the customer's signed confirmation link is invalid.
    $packConfirmationStage = 'ENCRYPTION_KEY_READ';
    $stmt = $connexio->prepare("SELECT VALOR FROM params
        WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
          AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2");
    $tipus = 'keyEncriptar';
    if (!$stmt || !$stmt->bind_param('s', $tipus) || !$stmt->execute()
        || !$stmt->bind_result($keyEncr)) {
        throw new RuntimeException('PACK_CONFIRMATION_KEY_UNAVAILABLE', 503);
    }
    $firstKeyRow = $stmt->fetch();
    $secondKeyRow = $firstKeyRow === true ? $stmt->fetch() : null;
    $stmt->close();
    $stmt = null;
    if ($firstKeyRow !== true || $secondKeyRow !== null
        || !is_string($keyEncr) || trim($keyEncr) === '') {
        throw new RuntimeException('PACK_CONFIRMATION_KEY_UNAVAILABLE', 503);
    }

    try {
        // The V2 token contains an enrollment ID, NOT an IDPAG.
        $packConfirmationStage = 'TOKEN_DECODE';
        $idInscripcio = PackConfirmationToken::decode($token, $keyEncr);
    } catch (Throwable $ignored) {
        throw new RuntimeException('PACK_CONFIRMATION_TOKEN_INVALID', 400);
    }
    unset($token, $keyEncr);

    // Resolve the authenticated enrollment to the exact PACK receipt before
    // rendering anything. Using $idInscripcio directly as IDPAG could display
    // another payer's data when unrelated numeric identifiers coincide.
    $packConfirmationStage = 'ENROLLMENT_SCOPE';
    $stmt = $connexio->prepare("SELECT IDPAG FROM inscripcions
        WHERE ID=? AND TIPUS_INSC='P'
          AND `INSC CURS` IN ('0','1','M') LIMIT 2");
    if (!$stmt || !$stmt->bind_param('i', $idInscripcio)
        || !$stmt->execute() || !$stmt->store_result()) {
        throw new RuntimeException('PACK_CONFIRMATION_SCOPE_UNAVAILABLE', 503);
    }
    if ($stmt->num_rows !== 1) {
        throw new RuntimeException('PACK_CONFIRMATION_SCOPE_NOT_FOUND', 404);
    }
    $idPag = null;
    if (!$stmt->bind_result($idPag) || $stmt->fetch() !== true
        || !is_numeric($idPag) || (int) $idPag < 1) {
        throw new RuntimeException('PACK_CONFIRMATION_SCOPE_UNAVAILABLE', 503);
    }
    $stmt->close();
    $stmt = null;
    $connexio->desconectarBD();
    $connexio = null;

    $packConfirmationStage = 'VIEW_CONSTRUCT';
    $pagament = new PagamentGrupAutomatic((int) $idPag);
    $packConfirmationStage = 'VIEW_RENDER';
    echo $pagament->mostrarPaginaConfirmacio();
    $packConfirmationStage = 'COMPLETE';
} catch (Throwable $error) {
    $code = $error instanceof RuntimeException ? (int) $error->getCode() : 503;
    if (!in_array($code, [400, 404, 503], true)) $code = 503;
    http_response_code($code);

    // The same neutral public reply as before, but a private correlation ID
    // and fixed diagnostic categories make a subsequent failure actionable.
    // Never log the token, IDPAG, PII, SQL, exception text or absolute path.
    $trace = bin2hex(random_bytes(8));
    header('X-Prisma-Pay-Pack-Trace: ' . $trace);
    $known = [
        'PACK_CONFIRMATION_TOKEN_INVALID' => 'TOKEN_INVALID',
        'PACK_CONFIRMATION_KEY_UNAVAILABLE' => 'KEY_UNAVAILABLE',
        'PACK_CONFIRMATION_SCOPE_UNAVAILABLE' => 'ENROLLMENT_QUERY_FAILED',
        'PACK_CONFIRMATION_SCOPE_NOT_FOUND' => 'ENROLLMENT_NOT_FOUND',
        'PACK_VIEW_SCOPE_QUERY_UNAVAILABLE' => 'PACK_SCOPE_QUERY_FAILED',
        'PACK_VIEW_SCOPE_NOT_FOUND' => 'PACK_SCOPE_NOT_FOUND',
        'PACK_CHECKOUT_ID_INVALID' => 'PACK_CHECKOUT_ID_INVALID',
        'PAY_URL_ENVIRONMENT_NOT_CONFIGURED' => 'PAY_URL_ENVIRONMENT_MISSING',
        'WEB_URL_ENVIRONMENT_NOT_CONFIGURED' => 'WEB_URL_ENVIRONMENT_MISSING',
        'PACK_VIEW_INFO_QUERY_UNAVAILABLE' => 'PACK_INFO_QUERY_FAILED',
        'PACK_VIEW_INFO_NOT_FOUND' => 'PACK_INFO_NOT_FOUND',
        'PACK_VIEW_MEMBERS_QUERY_UNAVAILABLE' => 'PACK_MEMBERS_QUERY_FAILED',
        'PACK_VIEW_MEMBERS_NOT_FOUND' => 'PACK_MEMBERS_NOT_FOUND',
        'PACK_VIEW_EDITION_INFO_UNAVAILABLE' => 'PACK_EDITION_INFO_FAILED',
        'PACK_VIEW_REFERENCE_MALFORMED' => 'PACK_REFERENCE_MALFORMED',
        'PACK_VIEW_REFERENCE_CONFLICT' => 'PACK_REFERENCE_CONFLICT',
        'PACK_VIEW_REFERENCE_NOT_FOUND' => 'PACK_REFERENCE_NOT_FOUND',
        'PACK_VIEW_EDITION_NOT_FOUND' => 'PACK_EDITION_NOT_FOUND',
        'PACK_VIEW_EDITION_AMBIGUOUS' => 'PACK_EDITION_AMBIGUOUS',
        'PACK_VIEW_EDITION_METADATA_INVALID' => 'PACK_EDITION_METADATA_INVALID',
        'PACK_TRANSFER_REFERENCE_NOT_AVAILABLE' => 'PACK_TRANSFER_REFERENCE_MISSING',
        'GROUP_VIEW_QUERY_UNAVAILABLE' => 'GROUP_QUERY_FAILED',
        'GROUPED_VIEW_BALANCE_UNAVAILABLE' => 'VIEW_BALANCE_INVALID',
        'PACK_CHECKOUT_TOKEN_INVALID' => 'PACK_CHECKOUT_TOKEN_INVALID',
        'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED' => 'PACK_CHECKOUT_SECRET_MISSING',
    ];
    $reason = $known[$error->getMessage()] ?? 'PACK_CONFIRMATION_RENDER_UNAVAILABLE';
    $sqlState = '';
    if ($error instanceof mysqli_sql_exception) {
        $reason = 'MYSQL_ERRNO_' . max(0, (int) $error->getCode());
        $rawState = method_exists($error, 'getSqlState') ? (string) $error->getSqlState() : '';
        if (preg_match('/^[A-Z0-9]{5}$/D', $rawState) === 1) {
            $sqlState = ' sqlstate=' . $rawState;
        }
    }
    $safeFiles = [
        'mostrar_pagina_confirmacio_pagament_grup_automatic.php',
        'PagamentGrupAutomatic.php', 'Curs.php', 'Edicio.php',
        'EdicioPack.php', 'Template.php', 'PackCheckoutToken.php',
        'PackConfirmationToken.php', 'ConnexioBBDD_PreparedStatment.php',
        'Text.php', 'Numero.php', 'Perfil.php', 'Url.php',
        'Video.php', 'Imatge.php', 'RecipientScopedCheckout.php',
        'WebDatabaseConfig.php',
    ];
    $sourceName = basename((string) $error->getFile());
    $site = in_array($sourceName, $safeFiles, true) ? $sourceName : 'OTHER';
    $line = max(0, (int) $error->getLine());
    if ($error instanceof Error) {
        $errorText = $error->getMessage();
        if (str_contains($errorText, 'Call to a member function')
            && str_contains($errorText, ' on bool')) {
            $reason = 'LEGACY_PREPARE_FALSE';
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
    error_log('PAY_PACK_CONFIRMATION_FAILURE trace=' . $trace
        . ' stage=' . $packConfirmationStage . ' reason=' . $reason
        . ' site=' . $site . ' line=' . $line
        . $sqlState . ' class=' . get_class($error));
    echo "No podem mostrar aquesta confirmació ara mateix. Contacta amb suport.informatic@prisma.cat"
        . " i indica la referència " . $trace . "."
        . " Si ja has pagat, no tornis a pagar fins a comprovar-ne l'estat.";
} finally {
    if ($stmt instanceof mysqli_stmt) {
        try { $stmt->close(); } catch (Throwable $ignored) {}
    }
    if ($connexio instanceof ConnexioBBDDSTMT) {
        try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
    }
}
