<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
$root = dirname(__DIR__, 2);
try {
    require_once $root . '/app/IntranetPendingNoticeAccess.php';
    $user = IntranetPendingNoticeAccess::open();
    IntranetPendingNoticeAccess::assertPost();
    $idInsc = IntranetPendingNoticeAccess::input();

    // Ordinary communications consume the WEB commercial projection directly.
    // They do not depend on a SIF invoice or a FULL SIF read grant.
    require_once $root . '/app/IntranetPendingNoticeWebReader.php';
    require_once $root . '/app/IntranetNoticeEconomicPolicy.php';
    $web = IntranetPendingNoticeWebReader::forEnrollment($idInsc);
    $decision = IntranetNoticeEconomicPolicy::assess($idInsc, $web);
    // The temporary link is opened through a DIFFERENT staff route, which
    // rechecks /alumnes/mostrar-alumne/ READ. Do not advertise a navigation
    // action that this exact signed-in user cannot open.
    $canOpenSecretaryLink = false;
    if ($decision['staff_payment_link_available'] === true) {
        try {
            require_once $root . '/app/LegacyInvoiceReadAuthorization.php';
            LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/mostrar-alumne/');
            $canOpenSecretaryLink = true;
        } catch (Throwable) {
            // On missing/ambiguous ACL or backend error, hide the optional link.
            // The WEB financial status is still safe to display read-only.
        }
    }

    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'id_insc' => $idInsc,
        'source' => $decision['source'],
        'status' => $decision['status'],
        'payment_state' => $decision['payment_state'],
        'amount_due' => $decision['amount_due'],
        'amount_applied' => $decision['amount_applied'],
        'reason' => $decision['reason'],
        'payment_instructions_allowed' => $decision['payment_instructions_allowed'],
        'staff_payment_link_page' => $canOpenSecretaryLink
            ? '/enllac-pagament-curs.php?idInsc=' . $idInsc : null,
        'message' => match ($decision['payment_state']) {
            'NO_PAYMENT_REQUIRED' => 'La matrícula no té import a pagar.',
            'PAID' => 'El WEB registra el pagament complet de la matrícula.',
            'UNPAID' => 'El WEB no registra cap pagament per a aquesta matrícula.',
            'PARTIAL' => 'El WEB registra un pagament parcial. Queda un import pendent.',
            default => 'No es pot determinar un import pendent amb seguretat; cal revisar el cas.',
        },
        'email_sent' => false,
        'mutation_performed' => false,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    if (!in_array($status, [400,401,403,404,405,413,415,422], true)) $status = 503;
    http_response_code($status);
    error_log('INTRA_PENDING_NOTICE_PREVIEW_FAILED: ' . get_class($error) . ' status=' . $status);
    echo json_encode([
        'ok' => false, 'status' => 'UNAVAILABLE',
        'email_sent' => false, 'mutation_performed' => false,
    ], JSON_THROW_ON_ERROR);
}
