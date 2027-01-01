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

/**
 * The committed receipt may display only its original accepted commercial
 * price, never the current balance, member identities or payment credentials.
 * The quote is write-once, linked to the exact journal and integrity checked.
 */
function originalGroupReceiptPrice(mysqli|WebReadOnlySession $db, int $groupId, string $token): ?string
{
    $stmt = $db->prepare(
        'SELECT q.REQUEST_KEY, q.SNAPSHOT_SHA256, q.SNAPSHOT_JSON, e.PAYLOAD_SHA256
           FROM group_enrollment_attempts e
           INNER JOIN uc091_group_quote_snapshot q
             ON q.IDPAG=e.IDPAG AND BINARY q.REQUEST_KEY=BINARY e.REQUEST_KEY
          WHERE e.IDPAG=? AND BINARY e.RETURN_TOKEN=BINARY ? AND q.REVISION=1
          LIMIT 2'
    );
    if (!$stmt) throw new RuntimeException('GROUP_ORIGINAL_PRICE_UNAVAILABLE');
    try {
        if (!$stmt->bind_param('is', $groupId, $token) || !$stmt->execute()
            || !$stmt->store_result() || $stmt->num_rows !== 1
            || !$stmt->bind_result($requestKey, $digest, $json, $payloadHash)
            || $stmt->fetch() !== true || $stmt->errno !== 0
            || !is_string($requestKey) || preg_match('/^[a-f0-9]{32}$/D', $requestKey) !== 1
            || !is_string($json) || strlen($json) > 250000
            || !is_string($digest) || !hash_equals($digest, hash('sha256', $groupId . '|' . $requestKey . '|' . $json))
            || !is_string($payloadHash) || preg_match('/^[a-f0-9]{64}$/D', $payloadHash) !== 1) {
            return null;
        }
        $quote = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($quote) || !is_array($quote['inscription_ids'] ?? null)
            || !is_string($quote['group_payload_sha256'] ?? null)
            || !hash_equals($payloadHash, $quote['group_payload_sha256'])
            || !is_string($quote['group_total'] ?? null)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $quote['group_total']) !== 1) {
            return null;
        }
        require_once PrismaWebLayout::path('inc/Uc091GroupTierQuoteSeal.php');
        Uc091GroupTierQuoteSeal::assertCurrentMatches($quote, $quote, $quote['inscription_ids']);
        return $quote['group_total'];
    } finally {
        $stmt->close();
    }
}

$connection = null;
try {
    if (!in_array(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')), ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        http_response_code(405);
        echo '{"status":"unavailable"}';
        return;
    }
    $token = PayBrowserAccess::token('/ajax/mostrar_confirmacio_inscripcio_grup.php');
    $connection = new ConnexioBBDDSTMT('READ_ONLY');
    $connection->connectarBD();
    $scope = GroupEnrollmentConfirmation::readScope($connection->connexio, $token);
    $academic = $scope['academic'];
    $originalPrice = null;
    try {
        $originalPrice = originalGroupReceiptPrice($connection->connexio, (int) $scope['idpag'], $token);
    } catch (Throwable $error) {
        // Old receipts or incomplete evidence must not fabricate a price.
        error_log('UC118_GROUP_ORIGINAL_PRICE_UNAVAILABLE class=' . get_class($error));
    }
    $freshProof = null;
    $freshStatus = 'disabled';
    if (class_exists(\Prisma\Sif\Service\FreshConfirmationSession::class)
        && \Prisma\Sif\Service\FreshConfirmationSession::groupFreshEnabled()) {
        $freshStatus = 'unavailable';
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
            $freshState = \Prisma\Sif\Service\FreshConfirmationSession::confirmationState(
                'GRUP', $groupId, (int)$anchorId, $token
            );
            $freshStatus = $freshState['status'];
            $freshProof = $freshState['proof'] ?? null;
        }
        if ($anchorStmt) $anchorStmt->close();
    }
    // Only the fresh enrollment session may receive financial amounts and a
    // checkout handoff. A historical academic bearer still uses the email gate.
    $freshCheckout = null;
    if (is_string($freshProof) && preg_match('/^[a-f0-9]{64}$/D', $freshProof) === 1
        && getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED') === '1'
        && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
        && filter_var(getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
        try {
            require_once PrismaWebLayout::path('GroupCheckoutToken.php');
            require_once PrismaWebLayout::path('inc/RecipientScopedCheckout.php');
            require_once PrismaWebLayout::path('inc/RedsysExactMoney.php');
            $stage = 'authorization';
            $checkoutToken = GroupCheckoutToken::issue($groupId);
            $config = require dirname(__DIR__, 3) . '/config/sif.php';
            $service = new \Prisma\Sif\Service\FreshConfirmationSession(
                \Prisma\Sif\Database\ConnectionFactory::make($config),
                \Prisma\Sif\Database\ConnectionFactory::makePaymentAccessWebReader($config)
            );
            $verified = $service->authorizeCheckout($checkoutToken, $freshProof, 'GRUP');
            $stage = 'balance';
            if (RecipientScopedCheckout::enabled()) {
                require_once PrismaWebLayout::path('inc/SifRecipientPaymentIntentClient.php');
                $balance = (new SifRecipientPaymentIntentClient())->scope(
                    'GRUP', $groupId, $verified['grouped_payment_access']
                );
                $total = $balance['total_amount'];
                $paid = $balance['paid_before'];
                $pending = $balance['pending_before'];
            } else {
                require_once PrismaWebLayout::path('inc/GroupBillingScopeReader.php');
                $balance = GroupBillingScopeReader::readBalance($connection->connexio, $groupId);
                $total = $balance['total'];
                $paid = $balance['paid'];
                $pending = $balance['pending'];
            }
            if (RedsysExactMoney::cents($paid) + RedsysExactMoney::cents($pending)
                !== RedsysExactMoney::cents($total)) {
                throw new RuntimeException('GROUP_FRESH_BALANCE_INVALID');
            }
            $freshCheckout = [
                'idpag' => (string) $groupId, 'checkout_token' => $checkoutToken,
                'total' => $total, 'paid' => $paid, 'pending' => $pending,
                'session_expires_at' => $freshState['valid_until'],
            ];
            $freshStatus = 'ready';
        } catch (Throwable $error) {
            // Keep the academic receipt available. No fiscal details, IDPAG
            // or fresh authorization are returned if checkout cannot be proved.
            $freshStatus = $error instanceof RuntimeException
                && $error->getMessage() === 'FRESH_CONFIRMATION_SESSION_REQUIRED'
                ? 'session_required' : 'unavailable';
            error_log('UC118_GROUP_FRESH_CHECKOUT_UNAVAILABLE stage=' . ($stage ?? 'prepare')
                . ' class=' . get_class($error));
            $freshProof = null;
        }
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
    $result = ['status' => 'confirmed', 'academic' => $academic,
        'fresh_status' => $freshStatus === 'ready' && $freshCheckout === null
            ? 'unavailable' : $freshStatus];
    if ($originalPrice !== null) {
        $result['original_group_price'] = $originalPrice;
    }
    if ($freshCheckout !== null) {
        $result['fresh_authorization'] = $freshProof;
        $result['fresh_checkout'] = $freshCheckout;
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable) {
    // A failed receipt read never sends SMTP, changes enrollment or launches payment.
    http_response_code(400);
    echo '{"status":"unavailable"}';
} finally {
    if ($connection !== null && ($connection->connexio instanceof mysqli || $connection->connexio instanceof WebReadOnlySession)) {
        try { $connection->desconectarBD(); } catch (Throwable) {
            // Preserve the single generic unavailable response already emitted.
        }
    }
}
