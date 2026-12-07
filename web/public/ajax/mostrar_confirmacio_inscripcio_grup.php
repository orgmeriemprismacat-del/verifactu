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
    $scope = GroupEnrollmentConfirmation::readScope($connection->connexio, $token);
    $academic = $scope['academic'];
    $freshProof = null;
    if (class_exists(\Prisma\Sif\Service\FreshConfirmationSession::class)
        && \Prisma\Sif\Service\FreshConfirmationSession::enabled()) {
        // A signed academic receipt alone grants no checkout access. The
        // fresh PAY session must also match this exact journal and anchor.
        $anchorStmt = $connection->prepare(
            "SELECT ID FROM inscripcions WHERE IDPAG=? AND TIPUS_INSC='G'
             AND `INSC CURS` IN ('0','1','M') ORDER BY ID ASC LIMIT 1"
        );
        $groupId = (int)$scope['idpag'];
        if ($anchorStmt && $anchorStmt->bind_param('i', $groupId)
            && $anchorStmt->execute() && $anchorStmt->bind_result($anchorId)
            && $anchorStmt->fetch() === true) {
            $freshProof = \Prisma\Sif\Service\FreshConfirmationSession::confirmationProof(
                'GRUP', $groupId, (int)$anchorId, $token
            );
        }
        if ($anchorStmt) $anchorStmt->close();
    }
    $view = $_GET['view'] ?? null; // Already validated by PayBrowserAccess
    if (!is_string($view) || preg_match('/^[a-f0-9]{16}$/D', $view) !== 1) {
        throw new RuntimeException('GROUP_PAYMENT_CONTINUATION_VIEW_INVALID');
    }
    // After journal proof, issue an independent short-lived POST-only cookie.
    // Keep legacy ?view confirmations working without exposing the bearer.
    $postPath = '/continuarPagamentGrup';
    $cookie = 'pay_access_' . substr(hash('sha256', $postPath), 0, 16) . '_' . $view;
    if (!setcookie($cookie, $token, [
        'expires' => time() + 900, 'path' => $postPath,
        'secure' => true, 'httponly' => true, 'samesite' => 'Strict',
    ])) {
        throw new RuntimeException('GROUP_PAYMENT_CONTINUATION_COOKIE_UNAVAILABLE');
    }
    // Finish cleanup before committing a success body. A close failure cannot
    // append an exception to an already successful JSON response.
    $connection->desconectarBD();
    $connection = null;
    $result = ['status' => 'confirmed', 'academic' => $academic];
    if (is_string($freshProof) && preg_match('/^[a-f0-9]{64}$/D', $freshProof) === 1) {
        $result['fresh_authorization'] = $freshProof;
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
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
