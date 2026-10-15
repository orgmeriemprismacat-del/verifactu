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
include ('../../LegacyUsocLifecycleGuard.php');
require_once ('../../LegacyUsocCourseChangePricingSourceInterface.php');
require_once ('../../LegacyUsocCourseChangePricingMysqlSource.php');
require_once ('../../LegacyUsocCourseChangePricingResolver.php');
require_once ('../../SifAuthenticatedActor.php');
require_once ('../../SifInternalUsocClient.php');
require_once ('../../SifInternalApiClient.php');
session_start();

function normalizeLegacyCourseChangeMoney(mixed $value, string $field): string
{
    if (!is_numeric($value)) {
        throw new RuntimeException('Error: import no vàlid per a ' . $field . '.', 422);
    }
    $amount = (float) $value;
    if ($amount < 0) {
        throw new RuntimeException('Error: import negatiu no permès per a ' . $field . '.', 422);
    }
    return number_format($amount, 2, '.', '');
}

function loadLegacyCourseChangeSource(int $idInsc): array
{
    $conWeb = new ConnexioWeb();
    $conWeb->connectarBD();

    try {
        $stmt = $conWeb->prepare(
            "SELECT CURS, A_PAGAR, PAGAMENT, TIPUS_DESC, VALID_DESC, DNI, CORREU, IDPAG
             FROM inscripcions WHERE ID = ? LIMIT 1"
        );
        $stmt->bind_param("i", $idInsc);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows() !== 1) {
            $conWeb->closeStmt();
            throw new RuntimeException('Error: inscripció origen no trobada o ambigua.', 409);
        }
        $stmt->bind_result($course, $amount, $paid, $discountType, $discountStatus, $dni, $email, $idpag);
        $stmt->fetch();
        $conWeb->closeStmt();

        return [
            'course' => (string) $course,
            'amount' => normalizeLegacyCourseChangeMoney($amount, 'preu origen'),
            'paid' => normalizeLegacyCourseChangeMoney($paid, 'pagament origen'),
            'discount_type' => (int) $discountType,
            'discount_status' => (int) $discountStatus,
            'dni' => trim((string) $dni),
            'email' => trim((string) $email),
            'idpag' => (int) $idpag,
        ];
    } finally {
        $conWeb->desconectarBD();
    }
}

function resolveLegacyPrismaStudentCourseChangePrice(int $any, string $mes, string $curs): string
{
    $conWeb = new ConnexioWeb();
    $conWeb->connectarBD();

    try {
        $idPreu = null;
        $hores = null;

        $stmt = $conWeb->prepare(
            "SELECT HORES, ID_PREU FROM curs
             WHERE ANY = ? AND MES = ? AND CURS = ? LIMIT 2"
        );
        $stmt->bind_param("iss", $any, $mes, $curs);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows() === 1) {
            $stmt->bind_result($hores, $idPreu);
            $stmt->fetch();
            $conWeb->closeStmt();
        } else {
            $conWeb->closeStmt();
            $stmt = $conWeb->prepare(
                "SELECT HORES, ID_PREU FROM jornades
                 WHERE ANY = ? AND MES = ? AND CODI_CURS = ? LIMIT 2"
            );
            $stmt->bind_param("iss", $any, $mes, $curs);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows() !== 1) {
                $conWeb->closeStmt();
                throw new RuntimeException(
                    'Error: no s\'ha pogut determinar una edició única per al canvi de curs.',
                    409
                );
            }
            $stmt->bind_result($hores, $idPreu);
            $stmt->fetch();
            $conWeb->closeStmt();
        }

        $stmt = $conWeb->prepare(
            "SELECT IMPORT FROM preu
             WHERE ID = ? AND DATAI <= CURRENT_TIMESTAMP
               AND (DATAF IS NULL OR CURRENT_TIMESTAMP <= DATAF)"
        );
        $stmt->bind_param("i", $idPreu);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows() !== 1) {
            $conWeb->closeStmt();
            throw new RuntimeException('Error: tarifa base inexistent o ambigua.', 409);
        }
        $stmt->bind_result($basePrice);
        $stmt->fetch();
        $conWeb->closeStmt();

        $stmt = $conWeb->prepare(
            "SELECT PREU FROM descomptes
             WHERE ID_PREU = ? AND TIPUS = 1
               AND DATAI <= CURRENT_TIMESTAMP
               AND (DATAF IS NULL OR CURRENT_TIMESTAMP <= DATAF)
               AND (CURS = 'TOTS' OR CURS = ? OR CURS = ?)
               AND (MES = 'TOTS' OR MES = ?)"
        );
        $horesSelector = (string) $hores;
        $stmt->bind_param("isss", $idPreu, $curs, $horesSelector, $mes);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows() !== 1) {
            $conWeb->closeStmt();
            throw new RuntimeException(
                'Error: tarifa Alumne PrisMa inexistent o ambigua per al curs destí.',
                409
            );
        }
        $stmt->bind_result($discountPrice);
        $stmt->fetch();
        $conWeb->closeStmt();

        $base = (float) normalizeLegacyCourseChangeMoney($basePrice, 'tarifa base destí');
        $discount = (float) normalizeLegacyCourseChangeMoney(
            $discountPrice,
            'tarifa Alumne PrisMa destí'
        );
        if ($base <= 0 || $discount <= 0 || $discount >= $base) {
            throw new RuntimeException(
                'Error: tarifa Alumne PrisMa incoherent amb la tarifa base del curs destí.',
                409
            );
        }

        return number_format($discount, 2, '.', '');
    } finally {
        $conWeb->desconectarBD();
    }
}

function findLegacyCourseChangeTargetByEvent(string $uuidEvent): ?array
{
    $uuidEvent = strtolower(trim($uuidEvent));
    if ($uuidEvent === '') {
        return null;
    }

    $conWeb = new ConnexioWeb();
    $conWeb->connectarBD();
    try {
        $needle = '%[SIF_EVENT:' . $uuidEvent . ']%';
        $stmt = $conWeb->prepare(
            "SELECT ID, OBS FROM inscripcions WHERE OBS LIKE ? ORDER BY ID DESC LIMIT 3"
        );
        $stmt->bind_param("s", $needle);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows() > 1) {
            $conWeb->closeStmt();
            throw new RuntimeException(
                'Error: hi ha més d’una projecció acadèmica per al mateix event SIF.',
                409
            );
        }
        if ($stmt->num_rows() === 0) {
            $conWeb->closeStmt();
            return null;
        }

        $stmt->bind_result($id, $obs);
        $stmt->fetch();
        $conWeb->closeStmt();

        return [
            'id' => (int) $id,
            'completed' => str_contains(
                (string) $obs,
                '[SIF_ACADEMIC_COMPLETE:' . $uuidEvent . ']'
            ),
        ];
    } finally {
        $conWeb->desconectarBD();
    }
}

function markLegacyCourseChangeAcademicComplete(int $targetEnrollmentId, string $uuidEvent): void
{
    $conWeb = new ConnexioWeb();
    $conWeb->connectarBD();
    try {
        $marker = ' [SIF_ACADEMIC_COMPLETE:' . strtolower(trim($uuidEvent)) . ']';
        $stmt = $conWeb->prepare(
            "UPDATE inscripcions
             SET OBS = CONCAT(COALESCE(OBS, ''), ?)
             WHERE ID = ? AND OBS NOT LIKE ?"
        );
        $needle = '%[SIF_ACADEMIC_COMPLETE:' . strtolower(trim($uuidEvent)) . ']%';
        $stmt->bind_param("sis", $marker, $targetEnrollmentId, $needle);
        $stmt->execute();
        $conWeb->closeStmt();
    } finally {
        $conWeb->desconectarBD();
    }
}

function sifCourseChangeResponseOk(array $response): bool
{
    $status = (int) ($response['_http_status'] ?? 0);
    return $status >= 200 && $status < 300 && ($response['ok'] ?? false) === true;
}


function normalizeUc013CourseChangeMoney(mixed $value, string $field): string
{
    $text = str_replace(',', '.', trim((string) $value));
    if (preg_match('/^\\d{1,10}(?:\\.\\d{1,2})?$/D', $text) !== 1) {
        throw new RuntimeException('Error: import USOC no vàlid per a ' . $field . '.', 422);
    }

    [$whole, $decimals] = array_pad(explode('.', $text, 2), 2, '');
    $cents = ((int) $whole * 100)
        + (int) substr(str_pad($decimals, 2, '0'), 0, 2);

    return intdiv($cents, 100)
        . '.'
        . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

function findLegacyUsocCourseChangeTargetByMarker(string $marker): ?array
{
    $marker = trim($marker);
    if (preg_match('/^SIF-USOC-CC:[a-f0-9]{32}$/D', $marker) !== 1) {
        throw new RuntimeException('Error: marcador USOC no vàlid.', 409);
    }

    $conWeb = new ConnexioWeb();
    $conWeb->connectarBD();
    try {
        $needle = '%[' . $marker . ']%';
        $stmt = $conWeb->prepare(
            "SELECT ID, IDPAG, `ANY`, MES, CURS, A_PAGAR, PAGAMENT,
                    TIPUS_DESC, VALID_DESC, `INSC CURS`, OBSERVACIONS
             FROM inscripcions
             WHERE OBSERVACIONS LIKE ?
             ORDER BY ID DESC
             LIMIT 3"
        );
        $stmt->bind_param("s", $needle);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows() > 1) {
            $conWeb->closeStmt();
            throw new RuntimeException(
                'Error: hi ha més d’una matrícula destí per al mateix checkpoint USOC.',
                409
            );
        }
        if ($stmt->num_rows() === 0) {
            $conWeb->closeStmt();
            return null;
        }

        $stmt->bind_result(
            $id,
            $idpag,
            $year,
            $month,
            $course,
            $amount,
            $paid,
            $discountType,
            $discountStatus,
            $status,
            $obs
        );
        $stmt->fetch();
        $conWeb->closeStmt();

        return [
            'id' => (int) $id,
            'idpag' => (int) $idpag,
            'year' => (string) $year,
            'month' => (string) $month,
            'course' => (string) $course,
            'amount' => normalizeUc013CourseChangeMoney($amount, 'total destí'),
            'paid' => normalizeUc013CourseChangeMoney($paid, 'pagament destí'),
            'discount_type' => (int) $discountType,
            'discount_status' => (int) $discountStatus,
            'status' => (string) $status,
            'obs' => (string) $obs,
        ];
    } finally {
        $conWeb->desconectarBD();
    }
}

$usuariDeserialitzat = false;
$intranetDeserialitzada = false;

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        throw new RuntimeException('Error: mètode no permès.');
    }

    if (getenv('SIF_COURSE_CHANGE_ORCHESTRATOR_ENABLED') !== '1') {
        http_response_code(503);
        throw new RuntimeException(
            'Error: el canvi de curs està bloquejat fins activar l\'orquestrador SIF.'
        );
    }

    if (!isset($_SESSION['usuari'], $_SESSION['intranet'])) {
        http_response_code(401);
        throw new RuntimeException('Error: sessió no vàlida.');
    }

    $_SESSION['usuari'] = unserialize($_SESSION['usuari']);
    $usuariDeserialitzat = true;
    $_SESSION['intranet'] = unserialize($_SESSION['intranet']);
    $intranetDeserialitzada = true;

    if (!is_object($_SESSION['usuari']) || !is_object($_SESSION['intranet'])) {
        http_response_code(401);
        throw new RuntimeException('Error: sessió no vàlida.');
    }

    $csrfSessio = (string) ($_SESSION['csrf_alumnes_lifecycle'] ?? '');
    $csrfRebut = (string) ($_POST['csrfToken'] ?? '');
    if ($csrfSessio === '' || $csrfRebut === '' || !hash_equals($csrfSessio, $csrfRebut)) {
        http_response_code(403);
        throw new RuntimeException('Error: token CSRF no vàlid.');
    }

    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $_SESSION['usuari'],
        $_SESSION['intranet'],
        '/alumnes/mostrar-alumne/'
    );

    $idInscRaw = $_POST['idinsc'] ?? null;
    if (filter_var($idInscRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        http_response_code(422);
        throw new RuntimeException('Error: inscripció no vàlida.');
    }
    $idInsc = (int) $idInscRaw;

    $anyC = (string) ($_POST['any'] ?? '');
    $mesC = (string) ($_POST['mes'] ?? '');
    $cursC = trim((string) ($_POST['curs'] ?? ''));
    $numeroCanvi = (string) ($_POST['numero'] ?? '');
    $apagarC = (string) ($_POST['apagar'] ?? '');
    $despesesC = normalizeLegacyCourseChangeMoney(
        $_POST['despeses'] ?? '0',
        'despeses de gestió'
    );
    $obsCanvi = (string) ($_POST['obs'] ?? '');
    $motiuCanvi = trim((string) ($_POST['motiu'] ?? ''));
    $noEnviarCoreu = (string) ($_POST['enviarCoreu'] ?? '');
    $expectedFingerprint = strtolower(trim((string) ($_POST['sif_preview_fingerprint'] ?? '')));
    $excessResolution = strtoupper(trim((string) ($_POST['sif_excess_resolution'] ?? '')));
    $compensationAmount = normalizeLegacyCourseChangeMoney(
        $_POST['sif_compensation_amount'] ?? '0',
        'compensació'
    );
    $uuidCredit = trim((string) ($_POST['sif_uuid_credit'] ?? ''));

    if ($cursC === '' || $motiuCanvi === '') {
        http_response_code(422);
        throw new RuntimeException('Error: curs destí i motiu són obligatoris.');
    }
    $source = loadLegacyCourseChangeSource($idInsc);
    $tipusDesc = (string) $source['discount_type'];
    $validDesc = (string) $source['discount_status'];

    $isValidatedUsoc = (int) $tipusDesc === 4 && (int) $validDesc === 1;

    if ($isValidatedUsoc) {
        if (getenv('SIF_USOC_UI_ENABLED') !== '1') {
            http_response_code(503);
            throw new RuntimeException(
                'Error: el canvi de curs USOC està deshabilitat per configuració.'
            );
        }

        if (
            filter_var(
                $numeroCanvi,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0, 'max_range' => 4]]
            ) === false
        ) {
            http_response_code(422);
            throw new RuntimeException('Error: número de canvi USOC no vàlid.');
        }

        $pricing = (new LegacyUsocCourseChangePricingResolver(
            new LegacyUsocCourseChangePricingMysqlSource()
        ))->resolve(
            $idInsc,
            $anyC,
            $mesC,
            $cursC,
            (int) $numeroCanvi
        );

        if (
            (int) ($source['idpag'] ?? 0) <= 0
            || (int) ($pricing['idpag'] ?? 0) !== (int) $source['idpag']
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: la identitat IDPAG USOC ha canviat abans de confirmar.'
            );
        }

        [$actorIdUsoc, $rolesUsoc] = SifAuthenticatedActor::fromUser($_SESSION['usuari']);
        $suppressEmailUsoc = in_array(
            strtolower(trim($noEnviarCoreu)),
            ['1', 'true', 'on', 'yes'],
            true
        );

        $semantic = [
            'id_insc' => $idInsc,
            'idpag' => (int) $pricing['idpag'],
            'change_number' => (int) $numeroCanvi,
            'year' => (string) ($pricing['target']['year'] ?? ''),
            'month' => (string) ($pricing['target']['month'] ?? ''),
            'course' => (string) ($pricing['target']['course'] ?? ''),
            'price_id' => (int) ($pricing['target']['price_id'] ?? 0),
            'target_standard_course_amount' =>
                (string) ($pricing['target']['target_standard_course_amount'] ?? ''),
            'target_student_course_amount' =>
                (string) ($pricing['target']['target_student_course_amount'] ?? ''),
            'management_fee' =>
                (string) ($pricing['target']['management_fee'] ?? ''),
            'reason' => $motiuCanvi,
            'observations' => trim($obsCanvi),
            'suppress_email' => $suppressEmailUsoc,
        ];
        $context = $_SESSION['sif_usoc_course_change'] ?? null;
        $requestIdUsoc = is_array($context)
            ? trim((string) ($context['request_id'] ?? ''))
            : '';
        $markerUsoc = $requestIdUsoc !== ''
            ? 'SIF-USOC-CC:' . substr(hash('sha256', $requestIdUsoc), 0, 32)
            : '';
        if (
            !is_array($context)
            || !is_array($context['semantic'] ?? null)
            || $context['semantic'] != $semantic
            || $requestIdUsoc === ''
            || (string) ($context['request_id'] ?? '') !== $requestIdUsoc
            || (int) ($context['source_id_insc'] ?? 0) !== $idInsc
            || (int) ($context['source_idpag'] ?? 0) !== (int) $pricing['idpag']
            || (string) ($context['reservation_marker'] ?? '') !== $markerUsoc
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: cal recalcular i confirmar el preview USOC abans de continuar.'
            );
        }

        $usocClient = new SifInternalUsocClient();
        $prepareResponse = $usocClient->prepareCourseChange(
            $actorIdUsoc,
            $rolesUsoc,
            $idInsc,
            (int) $pricing['idpag'],
            $requestIdUsoc,
            $pricing['target']
        );
        $prepareStatus = (int) ($prepareResponse['_http_status'] ?? 0);
        unset($prepareResponse['_http_status']);
        if (
            $prepareStatus < 200
            || $prepareStatus >= 300
            || ($prepareResponse['ok'] ?? false) !== true
            || !is_array($prepareResponse['preparation'] ?? null)
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: el checkpoint USOC ja no és executable; torna a revisar el canvi.'
            );
        }

        $preparation = $prepareResponse['preparation'];
        $preview = $preparation['preview'] ?? null;
        $target = is_array($preview) ? ($preview['target'] ?? null) : null;
        if (!is_array($target)) {
            http_response_code(409);
            throw new RuntimeException('Error: checkpoint USOC incomplet.');
        }

        $targetStudentTotal = normalizeUc013CourseChangeMoney(
            $target['target_student_total'] ?? null,
            'total alumne destí'
        );
        if (
            normalizeUc013CourseChangeMoney(
                $context['target_student_total'] ?? null,
                'total congelat destí'
            ) !== $targetStudentTotal
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: l’import destí ha canviat després de preparar el checkpoint USOC.'
            );
        }

        $targetRow = findLegacyUsocCourseChangeTargetByMarker($markerUsoc);
        if ($targetRow === null) {
            $studentCourseAmount = normalizeUc013CourseChangeMoney(
                $target['target_student_course_amount'] ?? null,
                'part alumne del curs'
            );
            $managementFee = normalizeUc013CourseChangeMoney(
                $target['management_fee'] ?? '0',
                'despeses de gestió'
            );

            $obsUsoc = trim($obsCanvi . ' [' . $markerUsoc . ']');

            ob_start();
            try {
                $targetEnrollmentId = $_SESSION['intranet']->realitzarCanviCurs_modalCanviCurs(
                    $idInsc,
                    $anyC,
                    $mesC,
                    $cursC,
                    $numeroCanvi,
                    $studentCourseAmount,
                    '0.00',
                    $targetStudentTotal,
                    $managementFee,
                    $obsUsoc,
                    $motiuCanvi,
                    'true',
                    '4',
                    '1',
                    true,
                    true,
                    null,
                    $markerUsoc
                );
            } finally {
                ob_end_clean();
            }

            if (!is_int($targetEnrollmentId) && !ctype_digit((string) $targetEnrollmentId)) {
                http_response_code(409);
                throw new RuntimeException(
                    'Error: l’adaptador acadèmic USOC no ha retornat la matrícula destí.'
                );
            }

            $targetRow = findLegacyUsocCourseChangeTargetByMarker($markerUsoc);
            if (
                $targetRow === null
                || (int) $targetRow['id'] !== (int) $targetEnrollmentId
            ) {
                http_response_code(409);
                throw new RuntimeException(
                    'Error: no s’ha pogut recuperar durablement la matrícula destí USOC.'
                );
            }
        }

        if (
            (int) $targetRow['idpag'] <= 0
            || (int) $targetRow['idpag'] === (int) $pricing['idpag']
            || (string) $targetRow['year'] !== (string) ($pricing['target']['year'] ?? '')
            || (string) $targetRow['month'] !== (string) ($pricing['target']['month'] ?? '')
            || (string) $targetRow['course'] !== (string) ($pricing['target']['course'] ?? '')
            || (string) $targetRow['amount'] !== $targetStudentTotal
            || (string) $targetRow['paid'] !== '0.00'
            || (int) $targetRow['discount_type'] !== 4
            || (int) $targetRow['discount_status'] !== 1
            || (string) $targetRow['status'] !== '0'
            || !str_contains((string) $targetRow['obs'], '[' . $markerUsoc . ']')
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: la matrícula destí USOC no coincideix amb el checkpoint congelat.'
            );
        }

        $bindingResponse = $usocClient->bindCourseChangeDestination(
            $actorIdUsoc,
            $rolesUsoc,
            $requestIdUsoc,
            $idInsc,
            (int) $pricing['idpag'],
            (int) $targetRow['id'],
            (int) $targetRow['idpag'],
            $markerUsoc,
            $targetStudentTotal
        );
        $bindingStatus = (int) ($bindingResponse['_http_status'] ?? 0);
        unset($bindingResponse['_http_status']);
        if (
            $bindingStatus < 200
            || $bindingStatus >= 300
            || ($bindingResponse['ok'] ?? false) !== true
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: no s’ha pogut vincular la matrícula destí al checkpoint USOC.'
            );
        }

        $context['destination_id_insc'] = (int) $targetRow['id'];
        $context['destination_idpag'] = (int) $targetRow['idpag'];
        $_SESSION['sif_usoc_course_change'] = $context;

        $handoffResponse = $usocClient->confirmCourseChangeLegacyHandoff(
            $actorIdUsoc,
            $rolesUsoc,
            $requestIdUsoc
        );
        $handoffStatus = (int) ($handoffResponse['_http_status'] ?? 0);
        unset($handoffResponse['_http_status']);
        $handoff = $handoffResponse['handoff'] ?? null;
        if (
            $handoffStatus < 200
            || $handoffStatus >= 300
            || ($handoffResponse['ok'] ?? false) !== true
            || !is_array($handoff)
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: la BD legacy no confirma durablement el canvi de curs USOC.'
            );
        }

        if (
            ($handoff['completed'] ?? false) !== true
            && ($handoff['ready_for_legacy'] ?? false) === true
        ) {
            ob_start();
            try {
                $recoveredTargetId = $_SESSION['intranet']->realitzarCanviCurs_modalCanviCurs(
                    $idInsc, $anyC, $mesC, $cursC, $numeroCanvi,
                    normalizeUc013CourseChangeMoney(
                        $target['target_student_course_amount'] ?? null,
                        'part alumne del curs'
                    ),
                    '0.00',
                    $targetStudentTotal,
                    normalizeUc013CourseChangeMoney(
                        $target['management_fee'] ?? '0',
                        'despeses de gestió'
                    ),
                    trim($obsCanvi . ' [' . $markerUsoc . ']'),
                    $motiuCanvi, 'true', '4', '1',
                    true, true, (int) $targetRow['id'], $markerUsoc
                );
            } finally {
                ob_end_clean();
            }

            if ((int) $recoveredTargetId !== (int) $targetRow['id']) {
                throw new RuntimeException(
                    'Error: la recuperació legacy ha canviat la matrícula destí USOC.',
                    409
                );
            }

            $handoffResponse = $usocClient->confirmCourseChangeLegacyHandoff(
                $actorIdUsoc,
                $rolesUsoc,
                $requestIdUsoc
            );
            if (!sifCourseChangeResponseOk($handoffResponse)) {
                throw new RuntimeException(
                    'Error: no s’ha pogut verificar el handoff USOC després de reprendre el legacy.',
                    409
                );
            }
            unset($handoffResponse['_http_status']);
            $handoff = $handoffResponse['handoff'] ?? null;
        }

        if (!is_array($handoff) || ($handoff['completed'] ?? false) !== true) {
            throw new RuntimeException(
                'Error: la BD legacy no confirma durablement el canvi de curs USOC.',
                409
            );
        }

        $context['legacy_completed'] = true;
        $_SESSION['sif_usoc_course_change'] = $context;

        $effectiveAt = trim((string) ($context['effective_at'] ?? ''));
        if ($effectiveAt === '') {
            $effectiveAt = trim((string) ($preparation['created_at'] ?? ''));
        }
        if ($effectiveAt === '') {
            http_response_code(409);
            throw new RuntimeException('Error: falta la data estable del checkpoint USOC.');
        }

        $notificationRecipients = [];
        if (!$suppressEmailUsoc && trim((string) ($source['email'] ?? '')) !== '') {
            $notificationRecipients[] = [
                'recipient_type' => 'STUDENT',
                'recipient_hash' => hash(
                    'sha256',
                    mb_strtolower(trim((string) $source['email']), 'UTF-8')
                ),
            ];
        }

        $executionResponse = $usocClient->executeCourseChange(
            $actorIdUsoc,
            $rolesUsoc,
            $requestIdUsoc,
            $idInsc,
            (int) $pricing['idpag'],
            (int) $targetRow['id'],
            [
                'effective_at' => $effectiveAt,
                'notification_recipients' => $notificationRecipients,
            ]
        );
        $executionStatus = (int) ($executionResponse['_http_status'] ?? 0);
        unset($executionResponse['_http_status']);
        $execution = $executionResponse['execution'] ?? null;
        if (
            $executionStatus < 200
            || $executionStatus >= 300
            || ($executionResponse['ok'] ?? false) !== true
            || !is_array($execution)
            || (string) ($execution['state'] ?? '') !== 'COMPLETED'
        ) {
            $error = trim((string) ($executionResponse['error'] ?? ''));
            http_response_code(
                $executionStatus >= 400 && $executionStatus <= 599
                    ? $executionStatus
                    : 503
            );
            throw new RuntimeException(
                $error !== ''
                    ? 'Error: ' . $error
                    : 'Error: el SIF no ha pogut finalitzar el canvi de curs USOC.'
            );
        }

        unset($_SESSION['sif_usoc_course_change']);
        echo 'OK|UC013_SIF_COMPLETED|TARGET_INSC:' . (int) $targetRow['id'];
        return;
    }

    if (preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1) {
        http_response_code(409);
        throw new RuntimeException(
            'Error: cal recalcular la previsualització SIF abans de confirmar.'
        );
    }

    (new LegacyUsocLifecycleGuard())->assertMayUseLegacyMutation(
        $_SESSION['usuari'],
        $idInsc,
        'course_change'
    );

    $proposedTargetAmount = normalizeLegacyCourseChangeMoney($apagarC, 'preu final destí');

    if ((int) $tipusDesc === 1) {
        $standardTargetAmount = resolveLegacyPrismaStudentCourseChangePrice(
            (int) $anyC,
            $mesC,
            $cursC
        );
    } else {
        $standardTargetAmount = normalizeLegacyCourseChangeMoney(
            $_SESSION['intranet']->buscarPreuAPagar_modalCanviCurs(
                $idInsc,
                $anyC,
                $mesC,
                $cursC,
                $source['amount'],
                $tipusDesc,
                $validDesc
            ),
            'preu destí'
        );
    }

    $apagarC = $proposedTargetAmount;

    $actorText = $_SESSION['usuari']->getUsuari();
    $actorId = is_object($actorText) && method_exists($actorText, 'get')
        ? trim((string) $actorText->get())
        : '';
    $roles = $_SESSION['usuari']->getRols();
    if (!is_array($roles) || $actorId === '') {
        http_response_code(403);
        throw new RuntimeException('Error: actor SIF no vàlid.');
    }

    $manualPriceReason = trim((string) ($_POST['sif_manual_price_reason'] ?? ''));
    if ($proposedTargetAmount !== $standardTargetAmount && $manualPriceReason === '') {
        http_response_code(422);
        throw new RuntimeException('Error: el preu manual requereix un motiu.');
    }
    $idempotencyKey = 'UC071|INSC:' . $idInsc . '|FP:' . $expectedFingerprint;

    $notificationRecipients = [];
    $userSuppressedMail = in_array(strtolower($noEnviarCoreu), ['1', 'true', 'on', 'yes'], true);
    if (!$userSuppressedMail && $source['email'] !== '') {
        $notificationRecipients[] = [
            'recipient_type' => 'STUDENT',
            'recipient_hash' => hash('sha256', mb_strtolower($source['email'], 'UTF-8')),
        ];
    }

    $command = [
        'source_enrollment_id' => $idInsc,
        'source_course' => $source['course'],
        'target_course' => $cursC,
        'original_amount' => $source['amount'],
        'standard_target_amount' => $standardTargetAmount,
        'proposed_target_amount' => $proposedTargetAmount,
        'paid_amount' => $source['paid'],
        'management_fee' => $despesesC,
        'manual_price_reason' => $manualPriceReason,
        'holder_nif_cif' => $source['dni'],
        'discounts' => [[
            'scope' => 'SOURCE',
            'type' => $tipusDesc,
            'status' => $validDesc,
            'label' => 'Descompte heretat del registre origen',
        ]],
        'idempotency_key' => $idempotencyKey,
        'expected_preview_fingerprint' => $expectedFingerprint,
        'reason' => $motiuCanvi,
        'excess_resolution' => $excessResolution,
        'compensation_amount' => $compensationAmount,
        'uuid_credit' => $uuidCredit !== '' ? $uuidCredit : null,
        'notification_recipients' => $notificationRecipients,
    ];

    $client = new SifInternalApiClient();
    $confirmed = $client->confirmCourseChange($actorId, $roles, $command);
    if (!sifCourseChangeResponseOk($confirmed)) {
        $status = (int) ($confirmed['_http_status'] ?? 502);
        http_response_code($status >= 400 && $status <= 599 ? $status : 502);
        throw new RuntimeException(
            'Error: el SIF no ha pogut confirmar el canvi de curs.'
        );
    }
    unset($confirmed['_http_status']);

    $uuidEvent = (string) ($confirmed['uuid_event'] ?? '');
    $status = strtoupper((string) ($confirmed['status'] ?? ''));

    if ($status === 'COMPLETED') {
        echo 'OK|SIF_EVENT:' . $uuidEvent . '|IDEMPOTENT_REUSE';
        return;
    }

    if ($status === 'FISCAL_PENDING') {
        http_response_code(409);
        throw new RuntimeException(
            'Error: canvi registrat al SIF però pendent de completar l\'efecte fiscal. '
            . 'No s\'ha modificat la inscripció ni Moodle. Event: ' . $uuidEvent
        );
    }

    if ($status !== 'ACADEMIC_PENDING') {
        http_response_code(409);
        throw new RuntimeException(
            'Error: el canvi SIF no està preparat per a la fase acadèmica. Event: ' . $uuidEvent
        );
    }

    $confirmedCompensation = 0.0;
    foreach ((array) ($confirmed['movements'] ?? []) as $movement) {
        if (!is_array($movement)
            || strtoupper((string) ($movement['MOVEMENT_TYPE'] ?? '')) !== 'APPLY_CREDIT'
        ) {
            continue;
        }
        $confirmedCompensation += (float) normalizeLegacyCourseChangeMoney(
            $movement['AMOUNT'] ?? '0',
            'compensació confirmada'
        );
    }

    $pendentC = number_format(
        max(
            0,
            (float) $apagarC
                + (float) $despesesC
                - (float) $source['paid']
                - $confirmedCompensation
        ),
        2,
        '.',
        ''
    );

    $existingProjection = findLegacyCourseChangeTargetByEvent($uuidEvent);
    if ($existingProjection !== null && !$existingProjection['completed']) {
        http_response_code(409);
        throw new RuntimeException(
            'Error: existeix una execució acadèmica parcial o ambigua per aquest event SIF. '
            . 'No es repetirà automàticament. Cal reconciliació manual. Event: ' . $uuidEvent
        );
    }

    if ($existingProjection !== null) {
        $targetEnrollmentId = (int) $existingProjection['id'];
    } else {
        ob_start();
        try {
            $targetEnrollmentId = $_SESSION['intranet']->realitzarCanviCurs_modalCanviCurs(
                $idInsc,
                $anyC,
                $mesC,
                $cursC,
                $numeroCanvi,
                $apagarC,
                $source['paid'],
                $pendentC,
                $despesesC,
                $obsCanvi . ' [SIF_EVENT:' . $uuidEvent . ']',
                $motiuCanvi,
                'true',
                $tipusDesc,
                $validDesc,
                true
            );
        } finally {
            ob_end_clean();
        }

        if (!is_int($targetEnrollmentId) && !ctype_digit((string) $targetEnrollmentId)) {
            throw new RuntimeException(
                'Error: l\'adapter acadèmic no ha retornat la inscripció destí.'
            );
        }
        $targetEnrollmentId = (int) $targetEnrollmentId;
        markLegacyCourseChangeAcademicComplete($targetEnrollmentId, $uuidEvent);
    }

    $completed = $client->completeCourseChangeAcademic($actorId, $roles, [
        'uuid_event' => $uuidEvent,
        'target_enrollment_id' => $targetEnrollmentId,
        'academic_result' => [
            'adapter' => 'legacy-academic-moodle-v1',
            'source_enrollment_id' => $idInsc,
            'target_enrollment_id' => $targetEnrollmentId,
            'legacy_financial_fields_are_projection_only' => true,
        ],
    ]);

    if (!sifCourseChangeResponseOk($completed)
        || strtoupper((string) ($completed['status'] ?? '')) !== 'COMPLETED'
    ) {
        throw new RuntimeException(
            'Error: fase acadèmica completada però no s\'ha pogut tancar l\'event SIF. '
            . 'Requereix reconciliació manual. Event: ' . $uuidEvent
        );
    }

    echo 'OK|SIF_EVENT:' . $uuidEvent . '|TARGET_INSC:' . $targetEnrollmentId;
} catch (Throwable $e) {
    $code = (int) $e->getCode();
    $status = http_response_code();
    if (!is_int($status) || $status < 400) {
        $status = $code >= 400 && $code <= 599 ? $code : 500;
        http_response_code($status);
    }

    if ($status >= 500 && !str_starts_with($e->getMessage(), 'Error:')) {
        echo 'Error: no s’ha pogut completar l’operació.';
    } else {
        echo $e->getMessage() !== '' ? $e->getMessage() : missatgeError($status);
    }
} finally {
    if ($usuariDeserialitzat && is_object($_SESSION['usuari'] ?? null)) {
        $_SESSION['usuari'] = serialize($_SESSION['usuari']);
    }
    if ($intranetDeserialitzada && is_object($_SESSION['intranet'] ?? null)) {
        $_SESSION['intranet'] = serialize($_SESSION['intranet']);
    }
}
?>