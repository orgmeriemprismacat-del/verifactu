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
require_once ('../../SifInternalApiClient.php');
require_once ('../../SifInternalIncidentClient.php');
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
            "SELECT CURS, A_PAGAR, PAGAMENT, TIPUS_DESC, VALID_DESC,
                    DNI, CORREU, NOM, COGNOMS
             FROM inscripcions WHERE ID = ? LIMIT 1"
        );
        $stmt->bind_param("i", $idInsc);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows() !== 1) {
            $conWeb->closeStmt();
            throw new RuntimeException('Error: inscripció origen no trobada o ambigua.', 409);
        }
        $stmt->bind_result(
            $course,
            $amount,
            $paid,
            $discountType,
            $discountStatus,
            $dni,
            $email,
            $name,
            $surnames
        );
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
            'holder_name' => trim(
                trim((string) $name)
                . ' '
                . trim((string) $surnames)
            ),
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

function acquireLegacyCourseChangeProjectionLock(string $uuidEvent): ConnexioWeb
{
    $uuidEvent = strtolower(trim($uuidEvent));
    if ($uuidEvent === '') {
        throw new RuntimeException(
            'Error: event SIF buit en reservar la projecció acadèmica.',
            409
        );
    }

    $conWeb = new ConnexioWeb();
    $conWeb->connectarBD();
    $lockName = 'SIF_CC_PROJ:' . $uuidEvent;

    try {
        $stmt = $conWeb->prepare('SELECT GET_LOCK(?, 10)');
        if (!$stmt) {
            throw new RuntimeException(
                'Error: no es pot preparar el bloqueig de la projecció acadèmica.',
                409
            );
        }
        $stmt->bind_param('s', $lockName);
        $stmt->execute();
        $stmt->bind_result($acquired);
        $stmt->fetch();
        $conWeb->closeStmt();

        if ((int) $acquired !== 1) {
            throw new RuntimeException(
                'Error: no s’ha pogut obtenir el bloqueig del canvi de curs. Torna-ho a provar.',
                409
            );
        }

        return $conWeb;
    } catch (Throwable $exception) {
        $conWeb->desconectarBD();
        throw $exception;
    }
}

function releaseLegacyCourseChangeProjectionLock(
    ConnexioWeb $conWeb,
    string $uuidEvent
): void {
    $lockName = 'SIF_CC_PROJ:'
        . strtolower(trim($uuidEvent));

    try {
        $stmt = $conWeb->prepare('SELECT RELEASE_LOCK(?)');
        if ($stmt) {
            $stmt->bind_param('s', $lockName);
            $stmt->execute();
            $conWeb->closeStmt();
        }
    } finally {
        $conWeb->desconectarBD();
    }
}

/**
 * A read-only retry may recover the already completed SIF event from the
 * source row, before reconstructing payment data that completion has changed.
 * This marker alone is never authority: SIF status and target evidence are
 * revalidated before an acknowledgement is sent.
 */
function findLegacyCompletedCourseChangeEventForSource(
    int $sourceEnrollmentId
): ?string {
    $conWeb = new ConnexioWeb();
    $conWeb->connectarBD();
    try {
        $stmt = $conWeb->prepare(
            'SELECT MOTIU_BAIXA FROM inscripcions WHERE ID = ? LIMIT 1'
        );
        if (!$stmt) {
            throw new RuntimeException(
                'Error: no es pot consultar la baixa de la matrícula origen.',
                409
            );
        }
        $stmt->bind_param('i', $sourceEnrollmentId);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows() !== 1) {
            $conWeb->closeStmt();
            throw new RuntimeException(
                'Error: matrícula origen absent durant la recuperació del canvi SIF.',
                409
            );
        }
        $stmt->bind_result($reason);
        $stmt->fetch();
        $conWeb->closeStmt();

        preg_match_all(
            '/\\[SIF_COURSE_CHANGE_COMPLETE:([0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12})\\]/i',
            (string) $reason,
            $matches
        );
        $events = $matches[1] ?? [];
        if (count($events) > 1) {
            throw new RuntimeException(
                'Error: hi ha més d\'un canvi SIF completat a la matrícula origen. '
                . 'Cal revisió manual.',
                409
            );
        }
        return count($events) === 1
            ? strtolower((string) $events[0])
            : null;
    } finally {
        $conWeb->desconectarBD();
    }
}

/**
 * Compare the requested destination with the existing completed legacy row.
 * This is deliberately read-only, unlike the pre-economic inactive reserve.
 */
function assertLegacyCompletedCourseChangeDestination(
    int $targetEnrollmentId,
    string $targetYear,
    string $targetMonth,
    string $targetCourse
): void {
    $conWeb = new ConnexioWeb();
    $conWeb->connectarBD();
    try {
        $stmt = $conWeb->prepare(
            'SELECT `ANY`, `MES`, CURS
             FROM inscripcions WHERE ID = ? LIMIT 1'
        );
        if (!$stmt) {
            throw new RuntimeException(
                'Error: no es pot consultar la matrícula destí completada.',
                409
            );
        }
        $stmt->bind_param('i', $targetEnrollmentId);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows() !== 1) {
            $conWeb->closeStmt();
            throw new RuntimeException(
                'Error: no existeix la matrícula destí de la recuperació SIF.',
                409
            );
        }
        $stmt->bind_result($year, $month, $course);
        $stmt->fetch();
        $conWeb->closeStmt();
        if ((int) $year !== (int) $targetYear
            || (int) $month !== (int) $targetMonth
            || (string) $course !== $targetCourse
        ) {
            throw new RuntimeException(
                'Error: el curs destí no concorda amb el canvi SIF completat.',
                409
            );
        }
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
        $needle = '[SIF_EVENT:' . $uuidEvent . ']';
        $stmt = $conWeb->prepare(
            "SELECT ID, OBSERVACIONS FROM inscripcions\n             WHERE LOCATE(?, COALESCE(OBSERVACIONS, '')) > 0\n             ORDER BY ID DESC LIMIT 3"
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

/**
 * Check the actual legacy destination row under the per-event projection lock.
 * Only the signed intranet/SIF backend sends the reservation: browsers cannot
 * provide a target ID or make this attestation themselves.
 */
function assertLegacyCourseChangeTargetReservation(
    int $targetEnrollmentId,
    string $uuidEvent,
    array $source,
    string $targetYear,
    string $targetMonth,
    string $targetCourse,
    string $targetTotal
): void {
    if ($targetEnrollmentId <= 0 || $uuidEvent === '') {
        throw new RuntimeException(
            'Error: reserva acadèmica sense destinació o esdeveniment.',
            409
        );
    }
    $conWeb = new ConnexioWeb();
    $conWeb->connectarBD();
    try {
        $stmt = $conWeb->prepare(
            'SELECT `ANY`, `MES`, CURS, DNI, OBSERVACIONS, `INSC CURS`, A_PAGAR
             FROM inscripcions WHERE ID = ? LIMIT 1'
        );
        $stmt->bind_param('i', $targetEnrollmentId);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows() !== 1) {
            $conWeb->closeStmt();
            throw new RuntimeException(
                'Error: inscripció destí absent o ambigua.',
                409
            );
        }
        $stmt->bind_result(
            $year, $month, $course, $nif, $obs,
            $inCourse, $total
        );
        $stmt->fetch();
        $conWeb->closeStmt();
        $actualNif = preg_replace(
            '/[^A-Z0-9]/',
            '',
            strtoupper(trim((string) $nif))
        );
        $sourceNif = preg_replace(
            '/[^A-Z0-9]/',
            '',
            strtoupper(trim((string) ($source['dni'] ?? '')))
        );
        if ((int) $year !== (int) $targetYear
            || (int) $month !== (int) $targetMonth
            || (string) $course !== $targetCourse
            || $sourceNif === '' || $actualNif !== $sourceNif
            || !str_contains(
                (string) $obs,
                '[SIF_EVENT:' . strtolower($uuidEvent) . ']'
            )
            || trim((string) $inCourse) !== '0'
            || normalizeLegacyCourseChangeMoney(
                $total, 'import total de la reserva destí'
            ) !== $targetTotal
        ) {
            throw new RuntimeException(
                'Error: la reserva destí no coincideix amb el canvi SIF confirmat.',
                409
            );
        }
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
             SET OBSERVACIONS = CONCAT(COALESCE(OBSERVACIONS, ''), ?)
             WHERE ID = ? AND LOCATE(?, COALESCE(OBSERVACIONS, '')) = 0"
        );
        $needle = '[SIF_ACADEMIC_COMPLETE:' . strtolower(trim($uuidEvent)) . ']';
        $stmt->bind_param("sis", $marker, $targetEnrollmentId, $needle);
        if (!$stmt->execute()) {
            $conWeb->closeStmt();
            throw new RuntimeException(
                'Error: no s\'ha pogut persistir la marca de finalització acadèmica SIF.',
                409
            );
        }
        $conWeb->closeStmt();

        // An idempotent UPDATE may affect zero rows when already stamped;
        // a missing destination also affects zero rows. Only a subsequent
        // read of the exact marker distinguishes successful reuse from loss.
        $verify = $conWeb->prepare(
            "SELECT LOCATE(?, COALESCE(OBSERVACIONS, ''))
             FROM inscripcions WHERE ID = ? LIMIT 1"
        );
        if (!$verify) {
            throw new RuntimeException(
                'Error: no es pot verificar la finalització acadèmica SIF.',
                409
            );
        }
        $verify->bind_param('si', $needle, $targetEnrollmentId);
        if (!$verify->execute()) {
            $conWeb->closeStmt();
            throw new RuntimeException(
                'Error: no es pot llegir la marca de finalització acadèmica SIF.',
                409
            );
        }
        $verify->store_result();
        if ($verify->num_rows() !== 1) {
            $conWeb->closeStmt();
            throw new RuntimeException(
                'Error: la matrícula destí ha desaparegut abans de registrar el canvi SIF.',
                409
            );
        }
        $verify->bind_result($markerPosition);
        $verify->fetch();
        $conWeb->closeStmt();
        if ((int) $markerPosition <= 0) {
            throw new RuntimeException(
                'Error: no consta la marca de finalització acadèmica a la matrícula destí.',
                409
            );
        }
    } finally {
        $conWeb->desconectarBD();
    }
}

function sifCourseChangeResponseOk(array $response): bool
{
    $status = (int) ($response['_http_status'] ?? 0);
    return $status >= 200 && $status < 300 && ($response['ok'] ?? false) === true;
}

$usuariDeserialitzat = false;
$intranetDeserialitzada = false;
$client = null;
$actorId = '';
$roles = [];
$idInsc = 0;
$uuidEvent = '';
$courseChangeCorrelationId = '';
$targetEnrollmentId = 0;
$economicCommitted = false;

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

    (new LegacyUsocLifecycleGuard())->assertMayUseLegacyMutation(
        $_SESSION['usuari'],
        $idInsc,
        'course_change'
    );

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
    $refundConfirmed = filter_var(
        $_POST['sif_refund_confirmed'] ?? false,
        FILTER_VALIDATE_BOOL
    );
    $refundMethod = strtoupper(trim((string) (
        $_POST['sif_refund_method'] ?? ''
    )));
    $refundReference = trim((string) (
        $_POST['sif_refund_reference'] ?? ''
    ));
    $refundMovementDate = trim((string) (
        $_POST['sif_refund_movement_date'] ?? ''
    ));
    $refundBank = trim((string) (
        $_POST['sif_refund_bank'] ?? ''
    ));

    if ($cursC === '' || $motiuCanvi === '') {
        http_response_code(422);
        throw new RuntimeException('Error: curs destí i motiu són obligatoris.');
    }
    if (preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1) {
        http_response_code(409);
        throw new RuntimeException(
            'Error: cal recalcular la previsualització SIF abans de confirmar.'
        );
    }

    // Authorize before reading an existing event. A completed legacy source
    // may already have PAGAMENT=0 and INSC CURS=C: do not rebuild a new
    // financial command from those post-completion amounts.
    $actorText = $_SESSION['usuari']->getUsuari();
    $actorId = is_object($actorText) && method_exists($actorText, 'get')
        ? trim((string) $actorText->get())
        : '';
    $roles = $_SESSION['usuari']->getRols();
    if (!is_array($roles) || $actorId === '') {
        http_response_code(403);
        throw new RuntimeException('Error: actor SIF no vàlid.');
    }

    $recoveredUuid = findLegacyCompletedCourseChangeEventForSource(
        $idInsc
    );
    if ($recoveredUuid !== null) {
        $uuidEvent = $recoveredUuid;
        $client = new SifInternalApiClient();
        $recovered = $client->courseChangeStatus(
            $actorId,
            $roles,
            $recoveredUuid
        );
        $recoveredStatus = strtoupper(trim((string) (
            $recovered['status'] ?? ''
        )));
        if (!sifCourseChangeResponseOk($recovered)
            || $recoveredStatus !== 'COMPLETED'
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: la matrícula origen indica un canvi SIF finalitzat, '
                . 'però l\'event no consta completat al SIF. '
                . 'Requereix reconciliació manual. Event: ' . $uuidEvent,
                409
            );
        }
        $economicCommitted = true;
        $courseChangeCorrelationId = trim((string) (
            $recovered['correlation_id'] ?? ''
        ));
        $recoveredTarget = (int) (
            $recovered['target_enrollment_id'] ?? 0
        );
        if ((int) ($recovered['source_enrollment_id'] ?? 0) !== $idInsc
            || $recoveredTarget <= 0
            || $recoveredTarget === $idInsc
            || !hash_equals(
                strtolower(trim((string) (
                    $recovered['preview_fingerprint'] ?? ''
                ))),
                $expectedFingerprint
            )
            || !hash_equals(
                (string) ($recovered['target_course'] ?? ''),
                $cursC
            )
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: la reentrada no concorda amb el curs, la petició '
                . 'o la matrícula confirmada al SIF. Event: ' . $uuidEvent,
                409
            );
        }

        $recoveryLock = acquireLegacyCourseChangeProjectionLock(
            $uuidEvent
        );
        try {
            $recoveryProjection = findLegacyCourseChangeTargetByEvent(
                $uuidEvent
            );
            if ($recoveryProjection === null
                || (int) $recoveryProjection['id'] !== $recoveredTarget
                || !$recoveryProjection['completed']
            ) {
                http_response_code(409);
                throw new RuntimeException(
                    'Error: no consta la finalització acadèmica llegada '
                    . 'de la matrícula confirmada. Event: ' . $uuidEvent,
                    409
                );
            }
            assertLegacyCompletedCourseChangeDestination(
                $recoveredTarget,
                $anyC,
                $mesC,
                $cursC
            );
        } finally {
            releaseLegacyCourseChangeProjectionLock(
                $recoveryLock,
                $uuidEvent
            );
        }
        echo 'OK|SIF_EVENT:' . $uuidEvent
            . '|TARGET_INSC:' . $recoveredTarget
            . '|IDEMPOTENT_REUSE';
        return;
    }

    $source = loadLegacyCourseChangeSource($idInsc);
    $tipusDesc = (string) $source['discount_type'];
    $validDesc = (string) $source['discount_status'];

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
        'holder_name' => $source['holder_name'],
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
    $courseChangeCorrelationId = trim((string) (
        $confirmed['correlation_id'] ?? ''
    ));
    $status = strtoupper((string) ($confirmed['status'] ?? ''));

    if ($status === 'COMPLETED') {
        $economicCommitted = true;
        $confirmedSourceId = (int) ($confirmed['source_enrollment_id'] ?? 0);
        $confirmedTargetId = (int) ($confirmed['target_enrollment_id'] ?? 0);
        if ($uuidEvent === ''
            || $confirmedSourceId !== $idInsc
            || $confirmedTargetId <= 0
            || $confirmedTargetId === $idInsc
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: la confirmació SIF finalitzada no concorda amb la matrícula origen i destí. '
                . 'Requereix reconciliació manual. Event: ' . $uuidEvent,
                409
            );
        }
        $completedLock = acquireLegacyCourseChangeProjectionLock(
            $uuidEvent
        );
        try {
            $completedProjection = findLegacyCourseChangeTargetByEvent(
                $uuidEvent
            );
            if ($completedProjection === null
                || (int) $completedProjection['id'] !== $confirmedTargetId
                || !$completedProjection['completed']
            ) {
                http_response_code(409);
                throw new RuntimeException(
                    'Error: el SIF està completat però no consta una matrícula destí '
                    . 'amb marca de finalització corresponent. '
                    . 'Requereix reconciliació manual. Event: ' . $uuidEvent,
                    409
                );
            }
        } finally {
            releaseLegacyCourseChangeProjectionLock(
                $completedLock,
                $uuidEvent
            );
        }
        echo 'OK|SIF_EVENT:' . $uuidEvent
            . '|TARGET_INSC:' . $confirmedTargetId
            . '|IDEMPOTENT_REUSE';
        return;
    }

    if ($status === 'FISCAL_PENDING') {
        http_response_code(409);
        throw new RuntimeException(
            'Error: canvi registrat al SIF però pendent de completar l\'efecte fiscal. '
            . 'No s\'ha modificat la inscripció ni Moodle. Event: ' . $uuidEvent
        );
    }

    if (!in_array($status, ['ECONOMIC_PENDING', 'ACADEMIC_PENDING'], true)) {
        http_response_code(409);
        throw new RuntimeException(
            'Error: el canvi SIF no està preparat per continuar. Event: ' . $uuidEvent
        );
    }

    $projectedTargetPaid = 0.0;
    foreach ((array) ($confirmed['movements'] ?? []) as $movement) {
        if (!is_array($movement)) {
            continue;
        }

        $movementType = strtoupper((string) (
            $movement['MOVEMENT_TYPE'] ?? ''
        ));
        if (!in_array(
            $movementType,
            ['REALLOCATE_COLLECTED_FUNDS', 'APPLY_CREDIT'],
            true
        )) {
            continue;
        }

        $projectedTargetPaid += (float) normalizeLegacyCourseChangeMoney(
            $movement['AMOUNT'] ?? '0',
            'fons projectats al curs destí'
        );
    }
    $projectedTargetPaid = number_format(
        min(
            (float) $apagarC + (float) $despesesC,
            max(0, $projectedTargetPaid)
        ),
        2,
        '.',
        ''
    );

    $pendentC = number_format(
        max(
            0,
            (float) $apagarC
                + (float) $despesesC
                - (float) $projectedTargetPaid
        ),
        2,
        '.',
        ''
    );

    $projectionLock = acquireLegacyCourseChangeProjectionLock(
        $uuidEvent
    );
    try {
        $existingProjection = findLegacyCourseChangeTargetByEvent(
            $uuidEvent
        );
        if ($status === 'ECONOMIC_PENDING'
            && $existingProjection !== null
            && $existingProjection['completed']
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: la projecció acadèmica consta completada abans de l\'economia SIF. '
                . 'Cal reconciliació manual. Event: ' . $uuidEvent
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
                    $projectedTargetPaid,
                    $pendentC,
                    $despesesC,
                    $obsCanvi . ' [SIF_EVENT:' . $uuidEvent . ']',
                    $motiuCanvi,
                    'true',
                    $tipusDesc,
                    $validDesc,
                    true,
                    true
                );
            } finally {
                ob_end_clean();
            }

            if (!is_int($targetEnrollmentId)
                && !ctype_digit((string) $targetEnrollmentId)
            ) {
                throw new RuntimeException(
                    'Error: l\'adapter acadèmic no ha reservat la inscripció destí.'
                );
            }
            $targetEnrollmentId = (int) $targetEnrollmentId;
            $existingProjection = [
                'id' => $targetEnrollmentId,
                'completed' => false,
            ];
        }

        // Bind the authenticated event to the actual inactive legacy row
        // BEFORE any SIF transfer/refund/credit or Moodle side effect.
        $targetTotal = normalizeLegacyCourseChangeMoney(
            (float) $apagarC + (float) $despesesC,
            'total curs destí'
        );
        assertLegacyCourseChangeTargetReservation(
            $targetEnrollmentId,
            $uuidEvent,
            $source,
            $anyC,
            $mesC,
            $cursC,
            $targetTotal
        );
        $reservation = $client->reserveCourseChangeTarget(
            $actorId,
            $roles,
            [
                'uuid_event' => $uuidEvent,
                'target_enrollment_id' => $targetEnrollmentId,
                'source_enrollment_id' => $idInsc,
                'target_course' => $cursC,
                'projection_status' => 'INACTIVE',
            ]
        );
        if (!sifCourseChangeResponseOk($reservation)
            || (int) ($reservation['target_enrollment_id'] ?? 0)
                !== $targetEnrollmentId
        ) {
            http_response_code(409);
            throw new RuntimeException(
                'Error: el SIF no ha pogut fixar la reserva destí. '
                . 'No es poden executar efectes econòmics. Event: '
                . $uuidEvent
            );
        }
    } finally {
        releaseLegacyCourseChangeProjectionLock(
            $projectionLock,
            $uuidEvent
        );
    }

    if ($status === 'ECONOMIC_PENDING') {
        $economic = $client->completeCourseChangeEconomic(
            $actorId,
            $roles,
            [
                'uuid_event' => $uuidEvent,
                'target_enrollment_id' => $targetEnrollmentId,
                'refund' => [
                    'confirmed' => $refundConfirmed,
                    'method' => $refundMethod,
                    'reference' => $refundReference,
                    'movement_date' => $refundMovementDate,
                    'bank' => $refundBank !== '' ? $refundBank : null,
                ],
            ]
        );

        $economicCourseStatus = strtoupper((string) (
            $economic['status'] ?? ''
        ));
        if (!sifCourseChangeResponseOk($economic)
            || !in_array(
                $economicCourseStatus,
                ['ACADEMIC_PENDING', 'COMPLETED'],
                true
            )
        ) {
            $economicHttpStatus = (int) (
                $economic['_http_status'] ?? 409
            );
            http_response_code(
                $economicHttpStatus >= 400
                    && $economicHttpStatus <= 599
                    ? $economicHttpStatus
                    : 409
            );
            throw new RuntimeException(
                'Error: no s\'ha pogut completar l\'economia UC-006 del canvi. '
                . 'La projecció destí queda reservada però no s\'ha modificat Moodle. '
                . 'Event: ' . $uuidEvent
            );
        }

        unset($economic['_http_status']);
        if (trim((string) ($economic['correlation_id'] ?? '')) !== '') {
            $courseChangeCorrelationId = trim((string) (
                $economic['correlation_id']
            ));
        }
        if ($economicCourseStatus === 'COMPLETED') {
            echo 'OK|SIF_EVENT:' . $uuidEvent
                . '|TARGET_INSC:' . $targetEnrollmentId
                . '|IDEMPOTENT_REUSE';
            return;
        }

        $confirmed = $economic;
        $status = 'ACADEMIC_PENDING';
    }

    if ($status === 'ACADEMIC_PENDING') {
        $economicCommitted = true;
    }

    $academicLock = acquireLegacyCourseChangeProjectionLock(
        $uuidEvent
    );
    try {
        $freshProjection = findLegacyCourseChangeTargetByEvent(
            $uuidEvent
        );
        if ($freshProjection === null
            || (int) $freshProjection['id'] !== $targetEnrollmentId
        ) {
            throw new RuntimeException(
                'Error: la projecció destí ha canviat abans de completar la fase acadèmica.',
                409
            );
        }

        $_SESSION['intranet']->projectarEconomiaCanviCursSif_modalCanviCurs(
            $targetEnrollmentId,
            $projectedTargetPaid,
            $uuidEvent
        );

        if (!$freshProjection['completed']) {
            ob_start();
            try {
                $_SESSION['intranet']->finalitzarCanviCursSif_modalCanviCurs(
                    $idInsc,
                    $targetEnrollmentId,
                    $motiuCanvi,
                    $uuidEvent
                );
            } finally {
                ob_end_clean();
            }
            markLegacyCourseChangeAcademicComplete(
                $targetEnrollmentId,
                $uuidEvent
            );
        }
    } finally {
        releaseLegacyCourseChangeProjectionLock(
            $academicLock,
            $uuidEvent
        );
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
    if ($economicCommitted
        && $client instanceof SifInternalApiClient
        && $actorId !== ''
        && $roles !== []
        && $uuidEvent !== ''
    ) {
        try {
            (new SifInternalIncidentClient())->request(
                $actorId,
                $roles,
                [
                    'action' => 'open',
                    'idempotency_key' =>
                        'UC071|LEGACY_DIVERGENCE|' . $uuidEvent,
                    'correlation_id' =>
                        $courseChangeCorrelationId !== ''
                            ? $courseChangeCorrelationId
                            : 'UC071|COURSE_CHANGE|' . $uuidEvent,
                    'resource_type' => 'COURSE_CHANGE_EVENT',
                    'resource_id' => $uuidEvent,
                    'source_type' => 'INTRANET',
                    'source_id' => $actorId,
                    'type' => 'COURSE_CHANGE_LEGACY_DIVERGENCE',
                    'severity' => 'HIGH',
                    'reason_code' =>
                        'POST_ECONOMIC_LEGACY_FAILURE',
                    'message' =>
                        'UC-006 economic commit completed but legacy academic projection/finalization did not complete.',
                    'evidence' => [
                        'source_enrollment_id' => $idInsc,
                        'target_enrollment_id' =>
                            $targetEnrollmentId > 0
                                ? $targetEnrollmentId
                                : null,
                        'uuid_event' => $uuidEvent,
                        'event_status' => in_array(
                            $status,
                            ['ACADEMIC_PENDING', 'COMPLETED'],
                            true
                        ) ? $status : 'ACADEMIC_PENDING',
                        'error_class' => get_class($e),
                        'error_code' => (int) $e->getCode(),
                    ],
                ]
            );
        } catch (Throwable) {
            // Incident reporting is fail-soft: preserve the original failure.
        }
    }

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