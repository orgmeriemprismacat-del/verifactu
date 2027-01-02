<?php

require dirname(__DIR__) . '/src/autoload.php';

header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

require_once dirname(__DIR__) . '/config/load-runtime-secrets.php';
header('Content-Security-Policy: ' . \Prisma\Sif\Http\PayBrowserPrivacy::policy(trim((string) getenv('SIF_ENV'))));

// Fresh enrollment is a short-lived, single-use POST from WEB to PAY.
// A direct GET to /confirmacio/ or /pagament/ NEVER grants access.
if (parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) === '/entradaConfirmacio/') {
    if (!\Prisma\Sif\Service\FreshConfirmationSession::enabled()) {
        http_response_code(404); exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || !\Prisma\Sif\Service\FreshConfirmationSession::trustedPair(
            (string) ($_SERVER['HTTP_HOST'] ?? ''), (string) ($_SERVER['HTTP_ORIGIN'] ?? '')
        )
        || !in_array(strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-site')),
            ['same-site', 'same-origin'], true)) {
        http_response_code(403); exit('No es pot autoritzar aquesta confirmació.');
    }
    $ordinaryLocation = null;
    $handoffStage = 'INPUT';
    try {
        $ticket = $_POST['fresh_ticket'] ?? null;
        $receipt = $_POST['confirmation_token'] ?? null;
        if (!is_string($ticket) || !is_string($receipt) || strlen($receipt) > 2048
            || strlen($ticket) > 512) {
            throw new RuntimeException('FRESH_CONFIRMATION_INPUT_INVALID', 403);
        }
        $handoffStage = 'TICKET';
        // Validate HMAC, source, receipt hash and expiry before even preparing
        // a fallback. The ordinary reader performs its own access checks.
        $ordinaryLocation = \Prisma\Sif\Service\FreshConfirmationSession::ordinaryConfirmationLocation($ticket, $receipt);
        $handoffStage = 'CONFIG';
        $config = require dirname(__DIR__) . '/config/sif.php';
        $handoffStage = 'SIF_CONNECTION';
        $sifDb = \Prisma\Sif\Database\ConnectionFactory::make($config);
        $handoffStage = 'WEB_CONNECTION';
        $freshSource = match (true) {
            str_starts_with($ordinaryLocation, '/confirmacio/') => 'CURS',
            str_starts_with($ordinaryLocation, '/packs/confirmacio/') => 'PACK',
            str_starts_with($ordinaryLocation, '/descompte-curs-grup/confirmacio/') => 'GRUP',
            default => null,
        };
        $webDb = \Prisma\Sif\Database\ConnectionFactory::makePaymentAccessWebReader($config, $freshSource);
        $handoffStage = 'REDEEM';
        $fresh = new \Prisma\Sif\Service\FreshConfirmationSession($sifDb, $webDb);
        $location = $fresh->redeem($ticket, $receipt);
        header('Location: ' . $location, true, 303);
    } catch (Throwable $error) {
        // No ticket, receipt, email, enrolment identity or SQL in HTTP/logs.
        // On an operational failure the optional fresh session must not
        // strand a committed enrolment. Explicit scope/access denials still
        // fail closed; an authenticated ordinary URL grants no fresh session.
        $reason = \Prisma\Sif\Service\FreshConfirmationSession::handoffFailureReason($error);
        $trace = bin2hex(random_bytes(8));
        header('X-Prisma-Fresh-Confirmation-Trace: ' . $trace);
        $fallback = \Prisma\Sif\Service\FreshConfirmationSession::allowsOrdinaryFallback(
            $ordinaryLocation, $handoffStage, $error
        );
        error_log('FRESH_CONFIRMATION_HANDOFF_DENIED ref=' . $trace
            . ' stage=' . $handoffStage . ' reason=' . $reason
            . ' class=' . get_class($error) . ' ordinary_fallback=' . (int)$fallback
            . ' build=FRESH-CONFIRMATION-20261230-02');
        if ($fallback) {
            header('Location: ' . $ordinaryLocation, true, 303);
        } else {
            http_response_code(403);
            echo "No podem reprendre automàticament aquesta confirmació. Utilitza l'enllaç del correu amb el codi d'accés.";
        }
    }
    exit;
}

// UC-1764: on-demand code endpoints live on PAY, never on the public WEB host.
// They use the already configured SIF + read-only WEB DB connectors, no new WEB
// database credentials or post-payment SMTP jobs.
$paymentAccessPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$paymentAccessActions = [
    '/sollicitarCodiPagament/' => 'request',
    '/verificarCodiPagament/' => 'verify',
    '/estatCodiPagament/' => 'status',
];
if (is_string($paymentAccessPath) && isset($paymentAccessActions[$paymentAccessPath])) {
    header('Content-Type: application/json; charset=utf-8');
    if (!\Prisma\Sif\Service\PaymentAccessOtpService::courseEnabled()
        && !\Prisma\Sif\Service\PaymentAccessOtpService::giftEnabled()
        && !\Prisma\Sif\Service\GroupedPaymentAccessOtpService::enabled()) {
        http_response_code(404);
        echo '{"ok":false,"error":"UNAVAILABLE"}';
        exit;
    }
    $hosts = ['development' => 'pay-dev.prisma.cat', 'test' => 'pay-test.prisma.cat',
        'preproduction' => 'pay-pre.prisma.cat', 'production' => 'pay.prisma.cat'];
    $host = $hosts[(string) getenv('SIF_ENV')] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || ($_SERVER['HTTP_HOST'] ?? '') !== $host
        || ($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://' . $host
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest') {
        http_response_code(403);
        echo '{"ok":false,"error":"ACCESS_DENIED"}';
        exit;
    }
    $otpStage = 'INPUT';
    $service = null;
    $action = $paymentAccessActions[$paymentAccessPath];
    try {
        $token = $_POST['checkout_token'] ?? null;
        if (!is_string($token) || strlen($token) > 256) {
            throw new RuntimeException('PAYMENT_OTP_TOKEN_REQUIRED', 403);
        }
        if (str_starts_with($token, 'h1.')) {
            $result = \Prisma\Sif\Http\HistoricalPaymentAccessController::otp(
                $action, $token, $_POST['code'] ?? null, __DIR__
            );
            echo json_encode($result, JSON_THROW_ON_ERROR);
            exit;
        }
        $otpStage = 'CONFIG';
        $config = require dirname(__DIR__) . '/config/sif.php';
        $otpStage = 'SIF_CONNECTION';
        $sifDb = \Prisma\Sif\Database\ConnectionFactory::make($config);
        $otpStage = 'WEB_CONNECTION';
        $webDb = \Prisma\Sif\Database\ConnectionFactory::makePaymentAccessWebReader($config,
            match (true) {
                str_starts_with($token, 'v1.') => 'CURS',
                preg_match('/^p[12]\\./D', $token) === 1 => 'PACK',
                preg_match('/^g[12]\\./D', $token) === 1 => 'GRUP',
                preg_match('/^[1-9][0-9]*\\.[1-9][0-9]*\\.[A-Za-z0-9_-]+$/D', $token) === 1 => 'REGAL',
                default => null,
            });
        $otpStage = 'OTP_SERVICE';
        $groupedOtp = preg_match('/^([pg][12])\\./D', $token) === 1;
        if ($groupedOtp && !\Prisma\Sif\Service\GroupedPaymentAccessOtpService::enabled()) {
            throw new RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503);
        }
        $service = $groupedOtp
            ? new \Prisma\Sif\Service\GroupedPaymentAccessOtpService($sifDb, $webDb, $config)
            : new \Prisma\Sif\Service\PaymentAccessOtpService($sifDb, $webDb, $config);
        if ($action === 'request') {
            $result = $service->request($token);
        } elseif ($action === 'verify') {
            $code = $_POST['code'] ?? null;
            $result = $service->verify($token, is_string($code) ? $code : '');
        } else {
            $result = $service->status($token);
        }
        echo json_encode($result, JSON_THROW_ON_ERROR);
    } catch (Throwable $error) {
        $status = $error instanceof RuntimeException ? (int) $error->getCode() : 503;
        if (!in_array($status, [403, 409, 422, 429, 503], true)) $status = 503;
        http_response_code($status);
        // The reference is random and has no connection to any personal data.
        // Detailed cause is logged privately, never returned over HTTP.
        $trace = bin2hex(random_bytes(8));
        header('X-Prisma-Payment-Access-Trace: ' . $trace);
        $stage = ($service instanceof \Prisma\Sif\Service\PaymentAccessOtpService
            || $service instanceof \Prisma\Sif\Service\GroupedPaymentAccessOtpService)
            ? $service->diagnosticStage() : $otpStage;
        if ($status === 503) {
            $known = [
                'PAY_ACCESS_WEB_READER_CONTEXT' => 'WEB_READER_CONTEXT',
                'PAY_ACCESS_WEB_READER_CONFIG' => 'WEB_READER_CONFIG',
                'PAY_ACCESS_WEB_READER_CONNECTION' => 'WEB_READER_CONNECTION',
                'PAY_ACCESS_WEB_READER_READ_ONLY' => 'WEB_READER_READ_ONLY',
                'Cross-channel fence not qualified; retry original operation' => 'WEB_FENCE_UNQUALIFIED',
                'Transitional database privilege boundary not verified' => 'WEB_PRIVILEGE_BOUNDARY',
                'PAYMENT_OTP_SECRET_MISSING' => 'OTP_SECRET_MISSING',
                'PAYMENT_OTP_DEV_QA_ADDRESS_UNAVAILABLE' => 'QA_RECIPIENT_MISSING',
                'Legacy course SMTP source requires independent DEV read' => 'SMTP_SOURCE_INVALID',
                'Legacy course SMTP WEB database target invalid' => 'SMTP_WEB_DB_MISMATCH',
                'Legacy course SMTP profile cannot be read' => 'SMTP_PROFILE_QUERY',
                'Legacy course SMTP profile missing or overlapping' => 'SMTP_PROFILE_NOT_UNIQUE',
                'Legacy course SMTP profile malformed' => 'SMTP_PROFILE_FORMAT',
                'Legacy course SMTP profile credentials invalid' => 'SMTP_PROFILE_INVALID',
                'PAYMENT_OTP_DELIVERY_UNAVAILABLE' => 'SMTP_OR_EVIDENCE',
            ];
            $reason = $error instanceof \PDOException ? 'DATABASE_FAILURE'
                : ($known[$error->getMessage()] ?? 'UNCLASSIFIED');
            error_log('UC1764_OTP_FAILED trace=' . $trace
                . ' action=' . $action . ' stage=' . $stage
                . ' reason=' . $reason);
        } elseif (in_array($status, [403, 409], true)) {
            // Fail closed as before; only fixed non-personal reason codes reach
            // PAY's private PHP log. The browser still gets the generic 403/409.
            $denials = [
                'PAYMENT_OTP_TOKEN_REQUIRED' => 'TOKEN_MISSING',
                'PAYMENT_OTP_TOKEN_INVALID' => 'TOKEN_INVALID',
                'PAYMENT_OTP_CHECKOUT_TOKEN_INVALID' => 'CHECKOUT_TOKEN_INVALID_OR_EXPIRED',
                'PAYMENT_OTP_SCOPE_INVALID' => 'SCOPE_INVALID',
                'PAYMENT_OTP_SCOPE_NOT_PAYABLE' => 'SCOPE_NOT_PAYABLE',
                'PAYMENT_OTP_SCOPE_AMBIGUOUS' => 'SCOPE_AMBIGUOUS',
                'PAYMENT_OTP_LINK_REVOKED' => 'PAYMENT_LINK_REVOKED',
                'PAYMENT_OTP_CONTACT_REVOKED' => 'CONTACT_REVOKED',
                'PAYMENT_OTP_CONTACT_AMBIGUOUS' => 'CONTACT_AMBIGUOUS',
                'PAYMENT_OTP_CONTACT_CHANGED' => 'CONTACT_CHANGED',
                'PAYMENT_OTP_RECIPIENT_UNAVAILABLE' => 'RECIPIENT_UNAVAILABLE',
                'PAYMENT_OTP_SESSION_REQUIRED' => 'OTP_SESSION_REQUIRED',
                'PAYMENT_OTP_VERIFICATION_REQUIRED' => 'OTP_VERIFICATION_REQUIRED',
                'PAYMENT_OTP_CODE_EXPIRED' => 'OTP_CODE_EXPIRED',
                'PAYMENT_OTP_CHALLENGE_REVOKED' => 'OTP_CHALLENGE_REVOKED',
            ];
            $reason = $error instanceof RuntimeException
                ? ($denials[$error->getMessage()] ?? 'UNCLASSIFIED') : 'UNCLASSIFIED';
            error_log('UC1764_OTP_DENIED trace=' . $trace
                . ' action=' . $action . ' stage=' . $stage
                . ' status=' . $status . ' reason=' . $reason);
        }
        echo json_encode(['ok' => false, 'error' => 'ACCESS_UNAVAILABLE',
            'reference' => $trace], JSON_THROW_ON_ERROR);
    }
    exit;
}

// UC-2172: legacy numeric payment links are candidate locators, not access grants.
$historicalMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$historicalUri = $_SERVER['REQUEST_URI'] ?? '/';
$historicalInline = false;
$historicalConfigured = getenv(\Prisma\Sif\Service\HistoricalPaymentAccess::FLAG) === '1';
$router = new \Prisma\Sif\Http\PayWebRouter(require dirname(__DIR__) . '/config/pay-web-routes.php');
$route = $router->resolve($_SERVER['REQUEST_URI'] ?? '/', $_SERVER['REQUEST_METHOD'] ?? 'GET');
// An existing historical cookie must never fall back to the ordinary renderer,
 // even if the feature is subsequently disabled.
if ($route['status'] === 200
    && \Prisma\Sif\Http\HistoricalPaymentAccessController::renderIfHistorical($route, $historicalMethod)) {
    exit;
}
if ($route['status'] === 200) {
    $historicalPost = $_POST['accessToken'] ?? null;
    $historicalCandidate = \Prisma\Sif\Http\HistoricalPaymentAccessController::candidate(
        $route, $historicalMethod, is_string($historicalPost) ? $historicalPost : null
    );
    if ($historicalCandidate !== null
        && ((getenv('SIF_ENV') === 'production' && in_array($historicalCandidate['prefix'], ['pagaments','regal/pagament'], true)
                && \Prisma\Sif\Service\HistoricalPaymentAccess::candidateEnabled($historicalCandidate['prefix'], $historicalCandidate['token']))
            || ($historicalConfigured && getenv('SIF_ENV') !== 'production')
            || (getenv('SIF_ENV') === 'production' && $historicalCandidate['prefix'] === 'pagament'
                && \Prisma\Sif\Service\PaymentAccessOtpService::courseProductionEnabled())
            || \Prisma\Sif\Service\HistoricalPaymentAccess::nativeShape(
            $historicalCandidate['prefix'], $historicalCandidate['token']))) {
        if (\Prisma\Sif\Http\HistoricalPaymentAccessController::start($historicalCandidate, $historicalMethod, $historicalUri)) exit;
        // The signed historical cookie, not an ordinary bearer cookie, owns this first AJAX view.
        $historicalInline = true;
    }
}

if ($route['status'] !== 200) {
    http_response_code($route['status']);
    if (isset($route['allow'])) header('Allow: ' . $route['allow']);
    exit;
}
// UC-1764: PACK and GRUP use one email code per IDPAG/payment scope.
// This gate runs BEFORE the private PHP form and BEFORE any intent creation.
// The browser never authorizes a receiver or an amount.
$groupedOtpFiles = [
    'pagina_pagament_grup_automatic.php',
    'ajax/mostrar_pagina_pagament_grup_automatic.php',
    'pagina_confirmar_facturacio_pack.php',
    'pagina_confirmar_facturacio_grup.php',
    'pagina_efectuar_pagament_grup_automatic.php',
    'pagina_pagament_receptor.php',
];
$groupedOtpPostFiles = [
    'pagina_confirmar_facturacio_pack.php' => 'PACK',
    'pagina_confirmar_facturacio_grup.php' => 'GRUP',
    'pagina_efectuar_pagament_grup_automatic.php' => null,
    'pagina_pagament_receptor.php' => null,
];
if (getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED') === '1'
    && in_array($route['file'] ?? '', $groupedOtpFiles, true)) {
    if (!\Prisma\Sif\Service\GroupedPaymentAccessOtpService::enabled()) {
        http_response_code(503);
        exit('Aquest accés al pagament no està disponible en aquest entorn.');
    }
    if (array_key_exists($route['file'], $groupedOtpPostFiles)) {
        try {
            $source = $groupedOtpPostFiles[$route['file']];
            // The recipient final step carries the same signed P/G handoff
            // under the generic name. No acceptance by IDPAG alone.
            $token = $route['file'] === 'pagina_pagament_receptor.php'
                ? ($_POST['checkout_token'] ?? null)
                : ($_POST['pack_checkout_token'] ?? $_POST['group_checkout_token'] ?? null);
            if (!is_string($token) || strlen($token) > 256) {
                throw new RuntimeException('GROUPED_PAYMENT_OTP_TOKEN_REQUIRED');
            }
            $config = require dirname(__DIR__) . '/config/sif.php';
            $readerSource = $source ?? (str_starts_with($token,'p') ? 'PACK' : 'GRUP');
            $service = new \Prisma\Sif\Service\GroupedPaymentAccessOtpService(
                \Prisma\Sif\Database\ConnectionFactory::make($config),
                \Prisma\Sif\Database\ConnectionFactory::makePaymentAccessWebReader($config, $readerSource),
                $config
            );
            if (array_key_exists('fresh_authorization', $_POST)) {
                // Only a fresh, server-bound PACK or GRUP confirmation may
                // skip the second email code. Ordinary payment links never do.
                if (!str_starts_with($token, 'p1.') && !str_starts_with($token, 'g1.')) {
                    throw new RuntimeException('FRESH_GROUP_PAYMENT_NOT_ALLOWED', 403);
                }
                $freshSource = str_starts_with($token, 'p1.') ? 'PACK' : 'GRUP';
                $fresh = new \Prisma\Sif\Service\FreshConfirmationSession(
                    \Prisma\Sif\Database\ConnectionFactory::make($config),
                    \Prisma\Sif\Database\ConnectionFactory::makePaymentAccessWebReader($config, $freshSource)
                );
                $verified = $fresh->authorizeCheckout(
                    $token, is_string($_POST['fresh_authorization']) ? $_POST['fresh_authorization'] : '',
                    $freshSource
                );
            } else {
                $verified = $service->verifiedPayer($token);
            }
            if (($source !== null && $verified['source_type'] !== $source)
                || ($route['file'] === 'pagina_pagament_receptor.php'
                    && ($_POST['source_type'] ?? null) !== $verified['source_type'])
                || (isset($_POST['idPag']) && (string)$_POST['idPag'] !== (string)$verified['idpag'])) {
                throw new RuntimeException('GROUPED_PAYMENT_OTP_SCOPE_MISMATCH');
            }
            $GLOBALS['prisma_payment_verified_payer'] = $verified;
            $GLOBALS['prisma_grouped_payment_otp_verified'] = true;
            // Pass only the server-verified contact to the FIRST fiscal step.
            // Later billing stages remain editable and CSRF-protected.
            if (in_array($route['file'], [
                    'pagina_confirmar_facturacio_pack.php',
                    'pagina_confirmar_facturacio_grup.php'
                ], true)
                && !array_key_exists('billing_csrf', $_POST)
                && !array_key_exists('recipient_confirm', $_POST)
                && !array_key_exists('confirmar_facturacio_pack', $_POST)
                && !array_key_exists('confirmar_facturacio_grup', $_POST)) {
                $_POST['nom-titular'] = $verified['name'];
                $_POST['dni'] = $verified['document'];
                $_POST['nif'] = $verified['document'];
            }
        } catch (Throwable $error) {
            error_log('UC1764_GROUPED_CHECKOUT_OTP_DENIED route=' . $route['file']);
            http_response_code(403);
            if (($freshSource ?? null) === 'GRUP' && $error instanceof RuntimeException
                && in_array($error->getMessage(), ['FRESH_CONFIRMATION_SESSION_REQUIRED',
                    'PAYMENT_OTP_CHECKOUT_TOKEN_INVALID'], true)) {
                exit('La sessió de pagament ha caducat o ja no està disponible. Accedeix a l’enllaç de pagament del correu de confirmació. No cal repetir la inscripció.');
            }
            exit('Cal verificar el codi temporal abans de consultar dades fiscals o pagar.');
        }
    }
}

// TALLER legacy bank endpoint: access must be proved before private PHP
// reads identity or creates a Redsys order. A normal payment URL never
// contains a fresh proof; it uses the email code.
if (getenv('SIF_ENV') === 'development'
    && getenv('SIF_PAYMENT_TALLER_ACCESS_CODE_ENABLED') === '1'
    && ($route['file'] ?? '') === 'pagina_efectuar_pagament_taller_automatic.php') {
    try {
        if (getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1') {
            throw new RuntimeException('TALLER_ACCESS_CODE_PARENT_DISABLED', 503);
        }
        $token = $_POST['checkout_token'] ?? null;
        if (!is_string($token) || strlen($token) > 256) {
            throw new RuntimeException('TALLER_CHECKOUT_TOKEN_REQUIRED', 403);
        }
        $config = require dirname(__DIR__) . '/config/sif.php';
        $sifDb = \Prisma\Sif\Database\ConnectionFactory::make($config);
        $webDb = \Prisma\Sif\Database\ConnectionFactory::makePaymentAccessWebReader($config);
        if (array_key_exists('fresh_authorization', $_POST)) {
            $verified = (new \Prisma\Sif\Service\FreshConfirmationSession(
                $sifDb, $webDb
            ))->authorizeCheckout($token,
                is_string($_POST['fresh_authorization']) ? $_POST['fresh_authorization'] : '',
                'TALLER');
        } else {
            $verified = (new \Prisma\Sif\Service\PaymentAccessOtpService(
                $sifDb, $webDb, $config
            ))->verifiedPayer($token);
        }
        if (($verified['source_type'] ?? null) !== 'TALLER'
            || ($verified['kind'] ?? null) !== 'ALUMNE'
            || !is_string($verified['name'] ?? null)
            || !is_string($verified['document'] ?? null)
            || !is_string($verified['email'] ?? null)
            || $verified['document'] === '') {
            throw new RuntimeException('TALLER_ACCESS_SCOPE_REJECTED', 403);
        }
        $_POST['nom-titular'] = $verified['name'];
        $_POST['dni'] = $verified['document'];
        $_POST['email'] = $verified['email'];
        $GLOBALS['prisma_payment_verified_payer'] = $verified;
    } catch (Throwable $error) {
        error_log('TALLER_ACCESS_DENIED class=' . get_class($error));
        http_response_code(403);
        exit('Cal verificar el codi d’accés abans de continuar al pagament.');
    }
}

// REGAL buyer access: both canonical fiscal confirmation and the legacy
// bank form require the email code on resumed links. Only the just-created
// confirmation can provide fresh_authorization. Buyer/gift values are
// reloaded from WEB, never accepted from hidden browser form fields.
if (getenv('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED') === '1'
    && in_array($route['file'] ?? '', [
        'pagina_confirmar_facturacio_regal.php',
        'pagina_efectuar_pagament_regal_automatic.php',
        'pagina_efectuar_pagament_regal_sif.php'
    ], true)) {
    try {
        if (!\Prisma\Sif\Service\PaymentAccessOtpService::giftEnabled()) {
            throw new RuntimeException('GIFT_ACCESS_CODE_REQUIRES_SIF_CUTOVER', 503);
        }
        $token = $_POST['giftToken'] ?? null;
        if (!is_string($token) || strlen($token) > 256) {
            throw new RuntimeException('GIFT_CHECKOUT_TOKEN_REQUIRED', 403);
        }
        $config = require dirname(__DIR__) . '/config/sif.php';
        $sifDb = \Prisma\Sif\Database\ConnectionFactory::make($config);
        $webDb = \Prisma\Sif\Database\ConnectionFactory::makePaymentAccessWebReader($config, 'REGAL');
        if (array_key_exists('fresh_authorization', $_POST)) {
            $verified = (new \Prisma\Sif\Service\FreshConfirmationSession(
                $sifDb, $webDb
            ))->authorizeCheckout(
                $token,
                is_string($_POST['fresh_authorization']) ? $_POST['fresh_authorization'] : '',
                'REGAL'
            );
        } else {
            $verified = (new \Prisma\Sif\Service\PaymentAccessOtpService(
                $sifDb, $webDb, $config
            ))->verifiedPayer($token);
        }
        if (($verified['source_type'] ?? null) !== 'REGAL'
            || !in_array(($verified['kind'] ?? null), ['GIFT_BUYER','REGAL_COMPRADOR'], true)
            || !is_string($verified['name'] ?? null)
            || !is_string($verified['document'] ?? null)
            || !is_string($verified['email'] ?? null)
            || $verified['name'] === '' || $verified['document'] === '') {
            throw new RuntimeException('GIFT_ACCESS_SCOPE_INVALID', 403);
        }
        $giftId = (int)explode('.', $token, 2)[0];
        $q = $webDb->prepare(
            'SELECT ID,CODI,CCURS,NOM_CURS,MAILC,IMPORT,FACT_REL
             FROM regal WHERE ID=? LIMIT 2'
        );
        $q->execute([$giftId]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || (int)$rows[0]['ID'] !== $giftId
            || !in_array(trim((string)($rows[0]['FACT_REL'] ?? '')), ['', '0'], true)
            || !is_numeric($rows[0]['IMPORT'] ?? null)
            || (float)$rows[0]['IMPORT'] <= 0) {
            throw new RuntimeException('GIFT_NOT_PAYABLE', 403);
        }
        // Also fence fresh-session access, not only the recovered OTP path.
        \Prisma\Sif\Service\RedsysGiftPaymentIntentService::assertNoCoveredPurchase($sifDb, $giftId);
        $_POST['nom-titular'] = $verified['name'];
        $_POST['dni'] = $verified['document'];
        $_POST['nif'] = $verified['document'];
        $_POST['email'] = $verified['email'];
        $_POST['codiRegal'] = (string)$rows[0]['CODI'];
        $_POST['codiCurs'] = (string)$rows[0]['CCURS'];
        $_POST['titol'] = (string)$rows[0]['NOM_CURS'];
        $GLOBALS['prisma_payment_verified_payer'] = $verified;
    } catch (Throwable $error) {
        error_log('GIFT_ACCESS_DENIED class=' . get_class($error));
        http_response_code(403);
        exit('Cal verificar el codi d’accés abans de continuar al pagament.');
    }
}

// If a release accidentally enables the OTP flag outside DEV, stop the
// affected CURS path instead of silently falling back to name/DNI identity.
if ((getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
    || (getenv('SIF_ENV') === 'production' && getenv('SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED') === '1'))
    && !\Prisma\Sif\Service\PaymentAccessOtpService::courseEnabled()
    && in_array($route['file'] ?? '', [
        'pagina_pagament_automatic.php',
        'ajax/mostrar_pagina_pagament_automatic.php',
        'pagina_confirmar_facturacio_automatic.php',
        'pagina_efectuar_pagament_automatic.php',
    ], true)) {
    http_response_code(503);
    exit('Aquest accés al pagament no està disponible en aquest entorn.');
}


// A fresh registration grant may not bypass a subsequent payer rotation.
if (getenv('SIF_ENV')==='development' && in_array($route['file']??'',[
    'pagina_confirmar_facturacio_automatic.php','pagina_efectuar_pagament_automatic.php'],true)
    && (array_key_exists('fresh_authorization',$_POST)||!\Prisma\Sif\Service\PaymentAccessOtpService::courseEnabled())) {
    try {
        $config=require dirname(__DIR__).'/config/sif.php';
        $guardDb=\Prisma\Sif\Database\ConnectionFactory::make($config);
        if (\Prisma\Sif\Service\CoursePayerEvents::enforce($guardDb)) {
            // Use this only to deny a protected scope. Original signature and OTP checks still follow.
            $raw=$_POST['checkout_token']??null;
            if (!is_string($raw)||!preg_match('/^v1[.]([1-9][0-9]*)[.]/D',$raw,$scope)
                || \Prisma\Sif\Service\CoursePayerEvents::latest($guardDb,(int)$scope[1],'LINK')) throw new RuntimeException();
        }
    } catch (Throwable $e) {http_response_code(403);exit('Accés no vigent.');}
}

// Authenticate BEFORE any fiscal page reads personal information or creates
// a Redsys intent. A verified email proves access only to this one enrollment.
if ((getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
        || \Prisma\Sif\Service\PaymentAccessOtpService::courseProductionEnabled())
    && \Prisma\Sif\Service\PaymentAccessOtpService::courseEnabled()
    && in_array($route['file'] ?? '', [
        'pagina_confirmar_facturacio_automatic.php',
        'pagina_efectuar_pagament_automatic.php',
    ], true)) {
    try {
        $token = $_POST['checkout_token'] ?? null;
        if (!is_string($token)) throw new RuntimeException('PAYMENT_OTP_TOKEN_REQUIRED', 403);
        $config = require dirname(__DIR__) . '/config/sif.php';
        $service = new \Prisma\Sif\Service\PaymentAccessOtpService(
            \Prisma\Sif\Database\ConnectionFactory::make($config),
            \Prisma\Sif\Database\ConnectionFactory::makePaymentAccessWebReader($config, 'CURS'), $config
        );
        if (array_key_exists('fresh_authorization', $_POST)) {
            $fresh = new \Prisma\Sif\Service\FreshConfirmationSession(
                \Prisma\Sif\Database\ConnectionFactory::make($config),
                \Prisma\Sif\Database\ConnectionFactory::makePaymentAccessWebReader($config, 'CURS')
            );
            $GLOBALS['prisma_payment_verified_payer'] = $fresh->authorizeCheckout(
                $token, is_string($_POST['fresh_authorization']) ? $_POST['fresh_authorization'] : '',
                'CURS'
            );
        } else {
            $GLOBALS['prisma_payment_verified_payer'] = $service->verifiedPayer($token);
        }
    } catch (Throwable $error) {
        http_response_code(403);
        exit('Cal verificar el codi temporal abans de consultar les dades fiscals o pagar.');
    }
}

if (!$historicalInline && \Prisma\Sif\Http\PayBrowserPrivacy::exchange($route, $_SERVER['REQUEST_URI'] ?? '/', $_SERVER['REQUEST_METHOD'] ?? 'GET')) exit;

// Load the existing private configuration loader, also used by native SIF APIs.
require_once dirname(__DIR__) . '/config/load-runtime-secrets.php';
$configuredRoot = trim((string) getenv('SIF_PAY_WEB_ROOT'));
$runtime = $configuredRoot === '' ? false : realpath($configuredRoot);
$public = realpath(__DIR__);
if ($runtime === false || $runtime === $public
    || str_starts_with(str_replace('\\', '/', $runtime) . '/', str_replace('\\', '/', $public) . '/')
) {
    error_log('PAY_WEB_PRIVATE_CHECKOUT_ROOT_NOT_READY');
    http_response_code(503);
    exit('El servei de pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat.');
}
$file = realpath($runtime . '/' . $route['file']);
if ($file === false || !str_starts_with($file, $runtime . DIRECTORY_SEPARATOR)) {
    // The route is allowlisted; do not log a private root or browser token.
    error_log('PAY_WEB_PRIVATE_CHECKOUT_FILE_NOT_READY file=' . $route['file']);
    http_response_code(503);
    exit('El servei de pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat.');
}
if (isset($route['type'])) {
    header('Content-Type: ' . $route['type']);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') readfile($file);
    exit;
}
if ($route['key'] !== null) $_GET['key'] = $route['key'];
// Legacy AJAX includes use ../; page includes use ./.
chdir(dirname($file));
try {
    // Only PHP checkout routes need the scoped WEB DB bridge; static assets do not.
    \Prisma\Sif\Http\PayCheckoutWebDatabaseEnvironment::apply();
    // FAC028 QA-only historical group/pack invitation: accept only the
    // signed notice capability after re-reading its real accepted event.
    // The global is server-owned; the private renderer still checks product.
    if ($route['file']==='ajax/mostrar_pagina_pagament_grup_automatic.php'
        && getenv('SIF_ENV')==='development') {
        $endpoint='mostrar_pagina_pagament_grup_automatic.php';
        $view=$_GET['view']??null;
        $token=is_string($view)&&preg_match('/^[a-f0-9]{16}$/D',$view)
            ? ($_COOKIE[\Prisma\Sif\Http\PayBrowserPrivacy::cookieName($endpoint,$view)]??null):null;
        if (is_string($token)&&str_starts_with($token,'dc1.')) {
            try {
                $scope=\Prisma\Sif\Service\DebtClaimTransitionalInvitation::resolveAccepted($token);
                if (!in_array($scope['source'],['PACK','GRUP'],true)) throw new RuntimeException('FAC028 scope mismatch');
                $GLOBALS['prisma_fac028_grouped_checkout']=['source'=>$scope['source'],'idpag'=>$scope['idpag'],
                    'token_sha256'=>hash('sha256',$token)];
            } catch (Throwable $e) {
                error_log('FAC028 grouped invitation denied class='.get_class($e));
                http_response_code(403);
                exit('Aquest enllaç de reclamació no està disponible.');
            }
        }
        unset($token,$scope);
    }
    // cp3 only unwraps in this private request. The original cp2 journal
    // admission, actor, OTP and revocation checks remain authoritative.
    if ($route['file']==='ajax/mostrar_pagina_pagament_automatic.php' && getenv('SIF_ENV')==='development') {
        $view=$_GET['view']??null;
        if (is_string($view)&&preg_match('/^[a-f0-9]{16}$/D',$view)) {
            $cookie=\Prisma\Sif\Http\PayBrowserPrivacy::cookieName('mostrar_pagina_pagament_automatic.php',$view);
            $candidate=$_COOKIE[$cookie]??null;
            if (is_string($candidate)&&str_starts_with($candidate,'cp3.')) {
                try { $_COOKIE[$cookie]=\Prisma\Sif\Service\CoursePayerEvents::unwrapInvitation($candidate); }
                catch (Throwable $e) { http_response_code(403); exit('Aquest enllaç de pagament no està disponible.'); }
            }
        }
    }
    // PROD CURS already runs in this PAY/SIF process. Its legacy preflight
    // must use the authoritative local guard, not a loopback request to the
    // deliberately DEV/TEST-only status API. Bind only the actual private
    // checkout routes, after the existing gateway and OTP POST checks.
    if (in_array($route['file'], [
            'ajax/mostrar_pagina_pagament_automatic.php',
            'ajax/mostrar_confirmacio_inscripcio_automatic.php',
            'pagina_efectuar_pagament_automatic.php',
        ], true)
        && \Prisma\Sif\Service\PaymentAccessOtpService::courseProductionEnabled()
        && \Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER)) {
        $GLOBALS['prisma_course_link_status_assert'] = static function(int $id, int $idpag): void {
            $config = require dirname(__DIR__).'/config/sif.php';
            $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
            \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db, 'sif');
            (new \Prisma\Sif\Service\PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db, $id, $idpag);
        };
    }
    if ($route['file']==='ajax/mostrar_pagina_pagament_automatic.php'
        && (in_array(getenv('SIF_ENV'), ['development', 'test'], true)
            || \Prisma\Sif\Service\PaymentAccessOtpService::courseProductionEnabled()
            || (getenv('SIF_ENV')==='production' && getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')==='1'))) {
        $GLOBALS['prisma_payment_revocation_notice']=static function(int $id,int $idpag):?string {
            $config=require dirname(__DIR__).'/config/sif.php';
            $db=\Prisma\Sif\Database\ConnectionFactory::make($config);
            try {
                (new \Prisma\Sif\Service\PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db,$id,$idpag);
                return null;
            } catch (Throwable $error) {
                $reference=\Prisma\Sif\Service\PaymentLinkRevocationNotice::reference($error);
                if ($reference===null) throw $error;
                return \Prisma\Sif\Service\PaymentLinkRevocationNotice::html($reference);
            }
        };
    }
    if ($route['file']==='ajax/mostrar_pagina_pagament_automatic.php' && getenv('SIF_ENV')==='development') {
        $GLOBALS['prisma_payer_admit']=static function(int $order,string $token):void {
            $config=require dirname(__DIR__).'/config/sif.php';
            $db=\Prisma\Sif\Database\ConnectionFactory::make($config);
            \Prisma\Sif\Service\PaymentAccessOtpService::admitInvitation($db,$order,$token);
        };
    }
    // DEV locator admission for grouped enrollments, before disclosing the receipt.
if ($route['file']==='ajax/mostrar_pagina_pagament_grup_automatic.php'
    && (getenv('SIF_ENV')==='development'
        || (getenv('SIF_ENV')==='production' && getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')==='1'))) {
    $GLOBALS['prisma_grouped_transitional_admit']=static function(string $source,int $order):void {
        $config=require dirname(__DIR__).'/config/sif.php';
        $db=\Prisma\Sif\Database\ConnectionFactory::make($config);
        if ($source==='GRUP') {
            (new \Prisma\Sif\Service\GroupSchoolPayerTakeoverGuard())->assertOriginalGroupCheckoutAllowed($db,$order);
        }
        if (\Prisma\Sif\Service\GroupedPaymentInvitationPolicy::current($db,$source,$order)!==null) {
            throw new RuntimeException('GROUPED_INVITATION_SUPERSEDED',403);
        }
        $q=$db->prepare('SELECT ID FROM payment_link_source_block WHERE IDPAG=? LIMIT 1');
        if (!$q || !$q->execute([$order]) || $q->fetchColumn()!==false
            || !in_array($q->errorCode(),[null,'00000','02000'],true)) {
            throw new RuntimeException('GROUPED_INVITATION_REVOKED_OR_UNAVAILABLE',403);
        }
        $q->closeCursor();
    };
}
if (in_array($route['file'],['ajax/mostrar_pagina_pagament_grup_automatic.php','pagina_continuar_pagament_grup.php'],true)
        && \Prisma\Sif\Service\GroupedPaymentAccessOtpService::enabled()) {
        $GLOBALS['prisma_grouped_invitation_config'] = require dirname(__DIR__).'/config/sif.php';
        if ($route['file']==='ajax/mostrar_pagina_pagament_grup_automatic.php'
            && getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')==='1') {
            // Gate the existing renderer at the private PAY entry point.
            // No renderer change and no browser authority by IDPAG alone.
            try {
                foreach (['inc/PayBrowserAccess.php','inc/GroupedPaymentAccessToken.php'] as $codec) {
                    \Prisma\Sif\Service\CoursePaymentContinuationLink::loadPrivateCodec($codec);
                }
                $token=PayBrowserAccess::token('mostrar_pagina_pagament_grup_automatic.php');
                if (!GroupedPaymentAccessToken::isNative($token))
                    throw new RuntimeException('GROUPED_RECOVERY_REQUIRED',403);
                $claims=GroupedPaymentAccessToken::decodeNative($token);
                $source=$claims['source'];
                \Prisma\Sif\Service\CoursePaymentContinuationLink::loadPrivateCodec(
                    $source==='PACK'?'PackCheckoutToken.php':'GroupCheckoutToken.php');
                $short=$source==='PACK' ? PackCheckoutToken::issue($claims['idpag'],$claims['version']??0)
                    : GroupCheckoutToken::issue($claims['idpag'],$claims['version']??0);
                $config=$GLOBALS['prisma_grouped_invitation_config'];
                $service=new \Prisma\Sif\Service\GroupedPaymentAccessOtpService(
                    \Prisma\Sif\Database\ConnectionFactory::make($config),
                    \Prisma\Sif\Database\ConnectionFactory::makePaymentAccessWebReader($config, $source),$config);
                $GLOBALS['prisma_payment_verified_payer']=$service->verifiedPayer($short);
            } catch (Throwable $e) {
                http_response_code(403);
                exit('Cal recuperar l’accés i verificar el codi temporal.');
            }
        }
    }
    require $file;
} catch (\Throwable $exception) {
    $code = $exception instanceof \RuntimeException
        && str_starts_with($exception->getMessage(), 'PAY_WEB_DB_RUNTIME_')
        ? $exception->getMessage() : 'UNCLASSIFIED';
    $sqlStateDetail = '';
    if ($exception instanceof \mysqli_sql_exception) {
        // Numeric MySQL diagnostics only: no query text, credentials, or PII.
        $code = 'MYSQL_ERRNO_' . max(0, (int) $exception->getCode());
        $sqlState = $exception->getSqlState();
        if (preg_match('/^[A-Z0-9]{5}$/D', $sqlState) === 1) {
            $sqlStateDetail = ' sqlstate=' . $sqlState;
        }
    }
    error_log('PAY checkout failure: ' . get_class($exception) . ' reason=' . $code
        . $sqlStateDetail . ' file=' . $route['file']);
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'El servei de pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat.';
}
