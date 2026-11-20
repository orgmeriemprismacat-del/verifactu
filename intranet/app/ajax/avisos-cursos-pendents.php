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
    if (getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED') !== '1') {
        throw new RuntimeException('INTRA_PENDING_NOTICE_SIF_READ_DISABLED', 503);
    }
    require_once $root . '/app/SifInternalApiClient.php';
    require_once $root . '/app/IntranetNoticeEconomicPolicy.php';
    [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
    $result = (new SifInternalApiClient())->viewStudentEconomics($actor, $roles, $idInsc);
    $status = (int) ($result['_http_status'] ?? 0);
    if ($status !== 200 || ($result['ok'] ?? null) !== true) {
        throw new RuntimeException('INTRA_PENDING_NOTICE_SIF_UNAVAILABLE', 503);
    }
    // Only an aggregated conclusion leaves this endpoint; not the person-wide
    // SIF payload, invoices, documents, identities or recipient emails.
    $decision = IntranetNoticeEconomicPolicy::assess($idInsc, $result);
    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'id_insc' => $idInsc,
        'status' => $decision['status'],
        'amount_due' => $decision['amount_due'],
        'reason' => $decision['reason'],
        'payment_instructions_allowed' => $decision['payment_instructions_allowed'],
        'invoice_count' => $decision['invoice_count'],
        'staff_payment_link_page' => $decision['payment_instructions_allowed']
            ? '/enllac-pagament-curs.php?idInsc=' . $idInsc : null,
        'message' => match ($decision['status']) {
            'PENDING' => 'El SIF confirma un pendent en factures exclusives de la matrícula. Obtingues l’enllaç autoritzat abans de preparar l’avís.',
            'COVERED' => 'Les factures exclusives de la matrícula no presenten import pendent. No adjuntis instruccions de pagament.',
            default => 'No es pot confirmar de manera segura si aquesta matrícula té un pendent. Cal revisió manual.',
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
