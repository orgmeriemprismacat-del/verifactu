<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('inc/PayBrowserAccess.php');
require_once PrismaWebLayout::path('inc/GroupEnrollmentConfirmation.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');

$connection = null;
try {
    if (!in_array(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')), ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        http_response_code(405);
        echo '{"status":"unavailable"}';
        return;
    }
    $token = PayBrowserAccess::token('/ajax/mostrar_confirmacio_inscripcio_grup.php');
    $connection = new ConnexioBBDDSTMT();
    $connection->connectarBD();
    $academic = GroupEnrollmentConfirmation::read($connection->connexio, $token);
    // Finish cleanup before committing a success body. A close failure cannot
    // append an exception to an already successful JSON response.
    $connection->desconectarBD();
    $connection = null;
    echo json_encode(['status' => 'confirmed', 'academic' => $academic], JSON_THROW_ON_ERROR);
} catch (Throwable) {
    // A failed receipt read never sends SMTP, changes enrollment or launches payment.
    http_response_code(400);
    echo '{"status":"unavailable"}';
} finally {
    if ($connection !== null && $connection->connexio instanceof mysqli) {
        try { $connection->desconectarBD(); } catch (Throwable) {
            // Preserve the single generic unavailable response already emitted.
        }
    }
}
