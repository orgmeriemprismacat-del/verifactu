<?php

include ('../../ConnexioIntranet.php');
include ('../../ConnexioWeb.php');
include ('../../ConnexioMoodle.php');
include ('../../ConnexioMoodleAntic.php');
include ('../../Text.php');
include ('../../Usuari.php');
include ('../../Intranet.php');
include ('../../Date.php');
include ('../../Mail.php');
include ('../../inc/missatgesError.php');
include ('../../LegacyInvoiceMutationAuthorization.php');
include ('../../SifInternalApiClient.php');

header('Content-Type: application/json; charset=utf-8');
session_start();

$usuariDeserialitzat = false;
$intranetDeserialitzada = false;

try {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        throw new RuntimeException('Mètode no permès.', 405);
    }

    if (!isset($_SESSION['usuari'], $_SESSION['intranet'])) {
        throw new RuntimeException('Sessió no vàlida.', 401);
    }

    $_SESSION['usuari'] = unserialize($_SESSION['usuari']);
    $usuariDeserialitzat = true;
    $_SESSION['intranet'] = unserialize($_SESSION['intranet']);
    $intranetDeserialitzada = true;

    if (!is_object($_SESSION['usuari']) || !is_object($_SESSION['intranet'])) {
        throw new RuntimeException('Sessió no vàlida.', 401);
    }

    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $_SESSION['usuari'],
        $_SESSION['intranet'],
        '/alumnes/mostrar-alumne/'
    );

    $csrfSession = (string) ($_SESSION['csrf_alumnes_lifecycle'] ?? '');
    $csrfHeader = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($csrfSession === '' || $csrfHeader === ''
        || !hash_equals($csrfSession, $csrfHeader)
    ) {
        throw new RuntimeException('Token CSRF no vàlid.', 403);
    }

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        throw new RuntimeException('JSON no vàlid.', 400);
    }

    $idInscRaw = $payload['id_insc'] ?? null;
    if (filter_var(
        $idInscRaw,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    ) === false) {
        throw new RuntimeException('Inscripció no vàlida.', 422);
    }
    $idInsc = (int) $idInscRaw;

    $motiu = trim((string) ($payload['motiu'] ?? ''));
    if ($motiu === '') {
        throw new RuntimeException('Cal indicar el motiu de baixa.', 422);
    }

    $requestId = trim((string) (
        $_SESSION['sif_enrollment_cancellation'][$idInsc] ?? ''
    ));
    if ($requestId === '') {
        throw new RuntimeException(
            'No hi ha cap baixa SIF preparada per aquesta inscripció.',
            409
        );
    }

    $usuari = $_SESSION['usuari'];
    $actorText = $usuari->getUsuari();
    $actorId = is_object($actorText) && method_exists($actorText, 'get')
        ? trim((string) $actorText->get())
        : '';
    $roles = $usuari->getRols();
    if ($actorId === '' || !is_array($roles) || $roles === []) {
        throw new RuntimeException(
            'L’actor autenticat no té identitat o rols utilitzables.',
            403
        );
    }

    $client = new SifInternalApiClient();

    // Fail closed: abans de mutar legacy/Moodle, el SIF ha d'haver tancat
    // explícitament tota la fase econòmica i fiscal.
    $status = $client->manageEnrollmentCancellation(
        $actorId,
        $roles,
        [
            'action' => 'status',
            'request_id' => $requestId,
            'id_insc' => $idInsc,
        ]
    );
    $httpStatus = (int) ($status['_http_status'] ?? 200);
    unset($status['_http_status']);

    if ($httpStatus < 200 || $httpStatus >= 300) {
        throw new RuntimeException(
            'No s’ha pogut verificar l’estat de la baixa SIF.',
            $httpStatus >= 400 && $httpStatus <= 599
                ? $httpStatus
                : 502
        );
    }

    $case = $status['case'] ?? null;
    if (!is_array($case)
        || !in_array(
            (string) ($case['state'] ?? ''),
            ['ECONOMIC_FISCAL_APPLIED', 'ACADEMIC_APPLIED', 'COMMUNICATION_QUEUED'],
            true
        )
    ) {
        throw new RuntimeException(
            'La baixa econòmica/fiscal encara no està resolta; no es pot tocar l’estat acadèmic.',
            409
        );
    }

    if ((string) ($case['state'] ?? '') === 'ECONOMIC_FISCAL_APPLIED') {
        $academic = $_SESSION['intranet']->aplicaBaixaAcademicaSif(
            $idInsc,
            $motiu
        );
    } else {
        // Reintent després d'una resposta ambigua: el SIF ja havia acceptat
        // la fase acadèmica. No repetim la mutació legacy/Moodle.
        $academic = [
            'legacy_status' => 'ALREADY_CANCELLED',
            'moodle_status' => 'NOT_ENROLLED',
            'academic_state_before' => 'UNKNOWN',
            'access_state_before' => 'UNKNOWN',
            'recipient_hash' => null,
        ];
    }

    $recipientHash = $academic['recipient_hash'] ?? null;
    unset($academic['recipient_hash']);

    $suppress = filter_var(
        $payload['suppress_student_notification'] ?? false,
        FILTER_VALIDATE_BOOL
    );

    if (!$suppress && ($recipientHash === null || $recipientHash === '')) {
        throw new RuntimeException(
            'No es pot resoldre el destinatari del correu de baixa.',
            409
        );
    }

    $final = $client->manageEnrollmentCancellation(
        $actorId,
        $roles,
        [
            'action' => 'finalize',
            'request_id' => $requestId,
            'id_insc' => $idInsc,
            'academic' => $academic,
            'recipient_hash' => $recipientHash,
            'suppress_student_notification' => $suppress,
        ]
    );

    $finalStatus = (int) ($final['_http_status'] ?? 200);
    unset($final['_http_status']);

    if ($finalStatus < 200 || $finalStatus >= 300) {
        throw new RuntimeException(
            'L’estat acadèmic s’ha aplicat però el tancament SIF necessita reconciliació.',
            409
        );
    }

    if (($final['state'] ?? '') === 'COMPLETED') {
        unset($_SESSION['sif_enrollment_cancellation'][$idInsc]);
    }

    http_response_code(200);
    echo json_encode(
        $final,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500
            ? 'No s’ha pogut completar la fase acadèmica de la baixa.'
            : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if ($usuariDeserialitzat && is_object($_SESSION['usuari'] ?? null)) {
        $_SESSION['usuari'] = serialize($_SESSION['usuari']);
    }
    if ($intranetDeserialitzada && is_object($_SESSION['intranet'] ?? null)) {
        $_SESSION['intranet'] = serialize($_SESSION['intranet']);
    }
}
