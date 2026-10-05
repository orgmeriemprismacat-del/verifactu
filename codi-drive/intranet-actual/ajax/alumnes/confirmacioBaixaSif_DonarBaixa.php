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
        throw new RuntimeException('Mètode no permès.', 405);
    }

    if (!isset($_SESSION['usuari'], $_SESSION['intranet'])) {
        throw new RuntimeException('Sessió no vàlida.', 401);
    }

    $_SESSION['usuari'] = unserialize($_SESSION['usuari']);
    $usuariDeserialitzat = true;
    $_SESSION['intranet'] = unserialize($_SESSION['intranet']);
    $intranetDeserialitzada = true;

    if (!is_object($_SESSION['usuari'])
        || !is_object($_SESSION['intranet'])
    ) {
        throw new RuntimeException('Sessió no vàlida.', 401);
    }

    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $_SESSION['usuari'],
        $_SESSION['intranet'],
        '/alumnes/mostrar-alumne/'
    );

    $csrfSession = (string) (
        $_SESSION['csrf_alumnes_lifecycle'] ?? ''
    );
    $csrfHeader = trim((string) (
        $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''
    ));
    if ($csrfSession === ''
        || $csrfHeader === ''
        || !hash_equals($csrfSession, $csrfHeader)
    ) {
        throw new RuntimeException('Token CSRF no vàlid.', 403);
    }

    $rawBody = file_get_contents('php://input');
    $payload = json_decode(
        $rawBody === false ? '' : $rawBody,
        true
    );
    if (!is_array($payload)) {
        throw new RuntimeException('JSON no vàlid.', 400);
    }

    $idInscRaw = $payload['id_insc'] ?? null;
    if (filter_var(
        $idInscRaw,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    ) === false) {
        throw new RuntimeException(
            'Inscripció no vàlida.',
            422
        );
    }
    $idInsc = (int) $idInscRaw;

    $motiu = trim((string) ($payload['motiu'] ?? ''));
    if ($motiu === '') {
        throw new RuntimeException(
            'Cal indicar el motiu de baixa.',
            422
        );
    }

    $requestId = trim((string) (
        $_SESSION['sif_enrollment_cancellation'][$idInsc]
        ?? ''
    ));
    if ($requestId === '') {
        throw new RuntimeException(
            'No hi ha cap baixa SIF preparada per aquesta inscripció.',
            409
        );
    }

    $usuari = $_SESSION['usuari'];
    $actorText = $usuari->getUsuari();
    $actorId = is_object($actorText)
        && method_exists($actorText, 'get')
        ? trim((string) $actorText->get())
        : '';
    $roles = $usuari->getRols();
    if ($actorId === ''
        || !is_array($roles)
        || $roles === []
    ) {
        throw new RuntimeException(
            'L’actor autenticat no té identitat o rols utilitzables.',
            403
        );
    }

    $suppress = filter_var(
        $payload['suppress_student_notification'] ?? false,
        FILTER_VALIDATE_BOOL
    );

    $client = new SifInternalApiClient();
    $statusResponse = $client->manageEnrollmentCancellation(
        $actorId,
        $roles,
        [
            'action' => 'status',
            'request_id' => $requestId,
            'id_insc' => $idInsc,
        ]
    );
    $statusCode = (int) (
        $statusResponse['_http_status'] ?? 200
    );
    unset($statusResponse['_http_status']);

    if ($statusCode < 200 || $statusCode >= 300) {
        throw new RuntimeException(
            'No s’ha pogut verificar l’estat de la baixa SIF.',
            $statusCode >= 400 && $statusCode <= 599
                ? $statusCode
                : 502
        );
    }

    $case = $statusResponse['case'] ?? null;
    if (!is_array($case)) {
        throw new RuntimeException(
            'Resposta d’estat de baixa no vàlida.',
            502
        );
    }

    $state = (string) ($case['state'] ?? '');
    $allowedStates = [
        'ECONOMIC_FISCAL_APPLIED',
        'ACADEMIC_REVIEW_REQUIRED',
        'ACADEMIC_APPLIED',
        'COMMUNICATION_QUEUED',
        'COMPLETED',
    ];
    if (!in_array($state, $allowedStates, true)) {
        throw new RuntimeException(
            'La baixa econòmica/fiscal encara no està resolta; '
            . 'no es pot tocar l’estat acadèmic.',
            409
        );
    }

    if ($state === 'COMPLETED') {
        unset($_SESSION['sif_enrollment_cancellation'][$idInsc]);
        http_response_code(200);
        echo json_encode(
            [
                'ok' => true,
                'request_id' => $requestId,
                'state' => 'COMPLETED',
                'idempotency_reused' => true,
            ],
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
        );
        return;
    }

    if (in_array(
        $state,
        [
            'ECONOMIC_FISCAL_APPLIED',
            'ACADEMIC_REVIEW_REQUIRED',
        ],
        true
    )) {
        // In ACADEMIC_REVIEW_REQUIRED the local enrollment was already
        // cancelled. Retry only access/Moodle reconciliation.
        $academic = $_SESSION['intranet']->aplicaBaixaAcademicaSif(
            $idInsc,
            $motiu,
            $state === 'ACADEMIC_REVIEW_REQUIRED'
        );

        $academicResponse =
            $client->manageEnrollmentCancellation(
                $actorId,
                $roles,
                [
                    'action' => 'academic',
                    'request_id' => $requestId,
                    'id_insc' => $idInsc,
                    'academic' => $academic,
                ]
            );
        $academicCode = (int) (
            $academicResponse['_http_status'] ?? 200
        );
        unset($academicResponse['_http_status']);

        if ($academicCode < 200 || $academicCode >= 300) {
            throw new RuntimeException(
                'La baixa local s’ha aplicat, però no s’ha pogut '
                . 'registrar/reconciliar l’estat acadèmic al SIF.',
                409
            );
        }

        $state = (string) (
            $academicResponse['state'] ?? ''
        );

        if ($state === 'ACADEMIC_REVIEW_REQUIRED') {
            http_response_code(200);
            echo json_encode(
                [
                    'ok' => true,
                    'request_id' => $requestId,
                    'state' => $state,
                    'can_complete' => false,
                    'academic' =>
                        $academicResponse['academic'] ?? $academic,
                    'message' =>
                        'La baixa administrativa està aplicada, '
                        . 'però Moodle/accessos requereixen reconciliació. '
                        . 'No s’ha repetit cap moviment econòmic ni fiscal.',
                ],
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
            );
            return;
        }

        if ($state !== 'ACADEMIC_APPLIED') {
            throw new RuntimeException(
                'La fase acadèmica no ha arribat a ACADEMIC_APPLIED.',
                409
            );
        }
    }

    // From this point, never mutate the legacy enrollment or Moodle again.
    if (in_array(
        $state,
        ['ACADEMIC_APPLIED', 'COMMUNICATION_QUEUED'],
        true
    )) {
        $communication =
            $client->manageEnrollmentCancellation(
                $actorId,
                $roles,
                [
                    'action' => 'communicate',
                    'request_id' => $requestId,
                    'id_insc' => $idInsc,
                    'suppress_student_notification' =>
                        $suppress,
                ]
            );
        $communicationCode = (int) (
            $communication['_http_status'] ?? 200
        );
        unset($communication['_http_status']);

        if ($communicationCode < 200
            || $communicationCode >= 300
        ) {
            throw new RuntimeException(
                'La baixa acadèmica està aplicada. '
                . 'La comunicació queda pendent de reconciliació; '
                . 'no es repetirà Moodle ni cap efecte econòmic/fiscal.',
                409
            );
        }

        if (($communication['state'] ?? '') !== 'COMPLETED') {
            throw new RuntimeException(
                'La comunicació no ha deixat la baixa en estat COMPLETED.',
                409
            );
        }

        unset($_SESSION['sif_enrollment_cancellation'][$idInsc]);

        http_response_code(200);
        echo json_encode(
            $communication,
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
        );
        return;
    }

    throw new RuntimeException(
        'Estat de baixa no recuperable des de la intranet.',
        409
    );
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599
        ? $code
        : 500;
    http_response_code($status);
    echo json_encode(
        [
            'ok' => false,
            'error' => $status >= 500
                ? 'No s’ha pogut completar la fase acadèmica de la baixa.'
                : $exception->getMessage(),
        ],
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );
} finally {
    if ($usuariDeserialitzat
        && is_object($_SESSION['usuari'] ?? null)
    ) {
        $_SESSION['usuari'] =
            serialize($_SESSION['usuari']);
    }
    if ($intranetDeserialitzada
        && is_object($_SESSION['intranet'] ?? null)
    ) {
        $_SESSION['intranet'] =
            serialize($_SESSION['intranet']);
    }
}
