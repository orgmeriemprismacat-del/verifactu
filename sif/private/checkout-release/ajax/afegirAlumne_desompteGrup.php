<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

/** UC-015: only POST+CSRF may mutate the in-session GRUP participants. */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo 'Error: metode no permes';
    exit;
}
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/plain; charset=utf-8');
if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
    http_response_code(503);
    echo 'Error: sessio no disponible';
    exit;
}
$providedCsrf = $_POST['csrf_token'] ?? null;
$expectedCsrf = $_SESSION['group_enrollment_csrf'] ?? null;
if (!is_string($providedCsrf) || !is_string($expectedCsrf) ||
    !preg_match('/^[a-f0-9]{64}$/D', $expectedCsrf) ||
    !hash_equals($expectedCsrf, $providedCsrf)) {
    http_response_code(403);
    echo 'Error: sessio del formulari no autoritzada';
    exit;
}
require_once PrismaWebLayout::path('inc/Uc118GroupFormTransport.php');
$groupState = Uc118GroupFormTransport::readDraft($_SESSION);
if ($groupState === null) {
    http_response_code(409);
    echo 'Error: sessio de compra caducada';
    exit;
}
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('Text.php');
require_once PrismaWebLayout::path('Url.php');
require_once PrismaWebLayout::path('Numero.php');
require_once PrismaWebLayout::path('DescompteGrup.php');
require_once PrismaWebLayout::path('inc/buscarPaginaStmt.php');
require_once PrismaWebLayout::path('inc/missatgesError.php');
try {
    // Read the authoritative session roster without reinitializing the course,
    // rewriting the draft, allocating an IDPAG or submitting a participant.
    // The existing POST/CSRF checks above apply to this view as well.
    if (($_POST['response_format'] ?? '') === 'participants_read_v1') {
        if (!Uc118GroupFormTransport::validPayload(
            $_POST, $_GET, $_SESSION, ['response_format']
        )) {
            http_response_code(403);
            echo 'Error: consulta de grup no autoritzada';
            exit;
        }
        $group = unserialize($groupState, ['allowed_classes' => true]);
        if (!$group instanceof DescompteGrup) {
            http_response_code(409);
            echo 'Error: sessio de compra no valida';
            exit;
        }
        $readView = $group->groupParticipantView();
        if (!session_abort()) {
            throw new RuntimeException('UC118_GROUP_SESSION_READ_FAILED');
        }
        header('Content-Type: text/html; charset=utf-8');
        echo $readView;
        return;
    }
    $fields = ['nom', 'cog', 'dni', 'tel', 'email', 'adreca', 'cp',
        'poble', 'perfil', 'titulacio', 'comentaris', 'tipus_document', 'pais_emissor_document'];
    $values = [];
    foreach ($fields as $field) {
        $value = $_POST[$field] ?? null;
        if (!is_string($value)) {
            http_response_code(422);
            echo 'Error: dades del participant incompletes';
            exit;
        }
        $values[] = $value;
    }
    $group = unserialize($groupState, ['allowed_classes' => true]);
    if (!($group instanceof DescompteGrup)) {
        http_response_code(409);
        echo 'Error: sessio de compra no valida';
        exit;
    }
    // Bind mutation to the roster count actually reviewed by the new client.
    $viewRequested = ($_POST['response_format'] ?? '') === 'participants_v1';
    if ($viewRequested && (!is_string($_POST['expected_count'] ?? null)
        || (string) $group->groupParticipantCount() !== $_POST['expected_count'])) {
        http_response_code(409);
        echo 'Error: el grup ha canviat; actualitza el grup';
        exit;
    }
    $group->afegirDadesAlumne(...$values);
    $view = $viewRequested ? $group->groupParticipantView() : null;
    // ACK only after the authoritative participant list has been written.
    Uc118GroupFormTransport::persistDraft(serialize($group));
    if ($viewRequested) {
        header('Content-Type: text/html; charset=utf-8');
        echo $view;
    } else {
        echo 'OK';
    }
} catch (DomainException $error) {
    // La sessio ja conte aquesta persona o l'alta ja es CONFIRMADA.
    // Cap dada de participant no s'ha escrit en aquests dos casos.
    http_response_code(409);
    echo 'Error: grup ja confirmat o participant duplicat; revisa les dades abans de continuar';
} catch (InvalidArgumentException $error) {
    http_response_code(422);
    if ($error->getMessage() === 'UC118_GROUP_MEMBER_LIMIT_EXCEEDED') {
        echo 'Error: el grup no pot superar 500 participants';
    } else {
        echo 'Error: revisa el tipus, número i país emissor del document de l’alumne';
    }
} catch (Throwable $error) {
    $ref = bin2hex(random_bytes(6));
    $mode = ($_POST['response_format'] ?? '') === 'participants_read_v1' ? 'READ' : 'STAGE';
    header('X-Prisma-Group-Trace: ' . $ref);
    error_log('UC118_GROUP_PARTICIPANT_FAILURE ref=' . $ref . ' mode=' . $mode
        . ' type=' . get_class($error) . ' build=UC118-ROSTER-20261230-01');
    http_response_code(503);
    echo 'Error: no s\'ha pogut incorporar el participant; revisa el grup abans de tornar a provar';
}
