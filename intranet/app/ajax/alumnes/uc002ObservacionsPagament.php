<?php

declare(strict_types=1);

// Explicit release barrier: do not authorize this HTTP writer by env flag.
// Review real WEB schema/grants, page ACL, CSRF, note version, MySQL rollback
// and notification policy before a separate approved cutover.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode([
    'ok' => false,
    'status' => 'UNAVAILABLE',
    'mutation_performed' => false,
    'notification_queued' => false,
    'mail_sent' => false,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
return;

// Staged, UNREACHABLE server contract below this line.
$root = dirname(__DIR__, 3);
chdir($root);
require_once $root . '/app/Uc002PaymentAccess.php';
require_once $root . '/app/IntranetMutationCsrf.php';
require_once $root . '/app/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/app/Uc002LegacyPaymentNoteCommand.php';
require_once $root . '/app/Uc002LegacyNoteHttpActionPolicy.php';
require_once $root . '/app/Uc002LegacyPaymentNoteRepository.php';
require_once $root . '/app/Uc002LegacyNoteSaveInspector.php';
require_once $root . '/app/Uc002LegacyNoteHeldOutboxInspector.php';
require_once $root . '/app/Uc002LegacyNoteWebConnection.php';

try {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        throw new RuntimeException('Només POST és admès', 405);
    }
    [$actorId] = Uc002PaymentAccess::open(true);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE, $_SERVER);
    $request = Uc002PaymentAccess::readJson(
        (string) file_get_contents('php://input', false, null, 0, 16385),
        (string) ($_SERVER['CONTENT_TYPE'] ?? '')
    );

    // Even after a future 503 cutover, HTTP SAVE_SEND must remain forbidden.
    // Enforce the action allowlist before opening any WEB writer connection.
    $action = Uc002LegacyNoteHttpActionPolicy::authorize($request);
    $repo = new Uc002LegacyPaymentNoteRepository();
    $web = Uc002LegacyNoteWebConnection::connect();
    if ($action === 'PREVIEW') {
        $fields = array_keys($request);
        sort($fields, SORT_STRING);
        if ($fields !== ['action', 'id_insc']) {
            throw new InvalidArgumentException('Consulta d’observacions invàlida', 422);
        }
        $idInsc = Uc002LegacyPaymentNoteCommand::enrollmentId($request['id_insc']);
        $reply = ['ok' => true] + $repo->preview($web, $idInsc);
    } elseif ($action === 'INSPECT_SAVE') {
        $fields = array_keys($request);
        sort($fields, SORT_STRING);
        if ($fields !== ['action', 'command_id', 'id_insc']) {
            throw new InvalidArgumentException('Comprovació del desament invàlida', 422);
        }
        $idInsc = Uc002LegacyPaymentNoteCommand::enrollmentId($request['id_insc']);
        if (!is_string($request['command_id'])) {
            throw new InvalidArgumentException('Identificador de desament invàlid', 422);
        }
        $reply = (new Uc002LegacyNoteSaveInspector())->inspect(
            $web, $idInsc, $request['command_id'], (string) $actorId
        );
    } elseif ($action === 'INSPECT_HOLD') {
        $fields = array_keys($request);
        sort($fields, SORT_STRING);
        if ($fields !== ['action', 'command_id', 'id_insc']) {
            throw new InvalidArgumentException('Consulta d’intenció de correu invàlida', 422);
        }
        $idInsc = Uc002LegacyPaymentNoteCommand::enrollmentId($request['id_insc']);
        if (!is_string($request['command_id'])) {
            throw new InvalidArgumentException('Identitat d’intenció invàlida', 422);
        }
        $reply = (new Uc002LegacyNoteHeldOutboxInspector())->inspect(
            $web, $request['command_id']
        );
        if ($reply['id_insc'] !== $idInsc) {
            throw new RuntimeException('Intenció no vinculada a la matrícula seleccionada', 409);
        }
        $reply = ['ok' => true] + $reply;
    } else {
        $reply = $repo->apply($web, $request, (string) $actorId);
    }

    http_response_code(200);
    echo json_encode($reply, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    if ($status < 400 || $status > 599) {
        $status = 500;
    }
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'mutation_performed' => false,
        'notification_queued' => false,
        'mail_sent' => false,
        'error' => $status >= 500
            ? 'No s’han pogut validar les observacions de pagament'
            : $error->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
