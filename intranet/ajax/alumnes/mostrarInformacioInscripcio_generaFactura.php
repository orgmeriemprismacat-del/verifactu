<?php

// UC-004 P06: read-only inscription search protected by the same edit role as
// invoice preview/confirmation. Historical original/ and codi-drive/ stay intact.
$root = dirname(__DIR__, 2);
chdir($root);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo 'Method not allowed';
    return;
}

ob_start();
require_once $root . '/inc/comprovarSessio.php';
ob_end_clean();

if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'], $_SESSION['intranet'])) {
    http_response_code(401);
    echo 'Session not authorized';
    return;
}

// Intranet may be serialized in the session; its class must exist before
// unserialize(). The session bootstrap only loads Usuari, not Intranet.
require_once $root . '/Date.php';
require_once $root . '/Intranet.php';
require_once $root . '/SifInvoiceBeforePaymentAccess.php';

$user = null;
$intranet = null;
try {
    $user = is_string($_SESSION['usuari'])
        ? unserialize($_SESSION['usuari'], ['allowed_classes' => true])
        : $_SESSION['usuari'];
    $intranet = is_string($_SESSION['intranet'])
        ? unserialize($_SESSION['intranet'], ['allowed_classes' => true])
        : $_SESSION['intranet'];

    if (!is_object($user) || !is_object($intranet)) {
        throw new RuntimeException('Invalid authenticated session', 401);
    }

    SifInvoiceBeforePaymentAccess::resolve($user, $intranet);

    $rawDni = $_GET['dni'] ?? null;
    if (!is_string($rawDni)) {
        throw new RuntimeException('Invalid NIF/NIE search', 422);
    }
    $dni = strtoupper(trim($rawDni));
    // Accept exact NIF/NIE or a short lookup prefix without exposing SQL
    // metacharacters to the existing legacy HTML lookup implementation.
    if (preg_match('/^[A-Z0-9.\\-]{3,32}$/D', $dni) !== 1) {
        throw new RuntimeException('Invalid NIF/NIE search', 422);
    }

    if (!method_exists($intranet, 'mostrarInformacioInscripcio_generaFactura_Alumnes')) {
        throw new RuntimeException('Inscription query is unavailable', 503);
    }

    echo (string) $intranet->mostrarInformacioInscripcio_generaFactura_Alumnes($dni);
} catch (Throwable $exception) {
    $status = (int) $exception->getCode();
    if (!in_array($status, [401, 403, 422, 503], true)) {
        $status = 500;
    }
    http_response_code($status);
    echo match ($status) {
        401 => 'Session not authorized',
        403 => 'Invoice-before-payment access denied',
        422 => 'Invalid NIF/NIE search',
        default => 'Could not load inscription information',
    };
} finally {
    if (is_object($user)) {
        $_SESSION['usuari'] = serialize($user);
    }
    if (is_object($intranet)) {
        $_SESSION['intranet'] = serialize($intranet);
    }
}
