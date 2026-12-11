<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$root = dirname(__DIR__, 3);
require_once $root . '/app/DevStudentAjaxReadContext.php';
try {
    [$user, $actor, $roles] = DevStudentAjaxReadContext::open('SIF_COURSE_CHANGE_UI_ENABLED', 'sifCanviCursPreview.php');
    $payload = DevStudentAjaxReadContext::jsonBody();
    $id = DevStudentAjaxReadContext::id($payload['source_enrollment_id'] ?? null);
    // No course-change writes are wired here. Preview is the only permitted action.
    if (isset($payload['action']) && $payload['action'] !== 'preview') {
        throw new RuntimeException('PREVIEW_ONLY', 422);
    }
    $web = new ConnexioWeb();
    try {
        $web->connectarBD();
        $stmt = $web->prepare(
            'SELECT CURS, A_PAGAR, PAGAMENT, TIPUS_DESC, VALID_DESC, DNI, NOM, COGNOMS, TIPUS_INSC, IDPAG, OBSERVACIONS '
            . 'FROM inscripcions WHERE ID = ? LIMIT 2'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows !== 1) throw new RuntimeException('SOURCE_ENROLLMENT_AMBIGUOUS', 409);
        $stmt->bind_result($course, $amount, $paid, $discountType, $discountValid, $dni, $first, $last, $kind, $idpag, $observations);
        if (!$stmt->fetch()) throw new RuntimeException('SOURCE_ENROLLMENT_UNAVAILABLE', 503);
        $web->closeStmt();
        // A shared PACK may affect several other lines. Never send just one
        // line to the ordinary UC071 planner or trust the client price.
        if (strtoupper((string) $kind) === 'P'
            || preg_match('/(?:^|\s)PACK[|][0-9]+/i', (string) $observations) === 1) {
            if ((int) $discountType === 4) {
                throw new RuntimeException('USOC_REQUIRES_DEDICATED_COURSE_CHANGE', 409);
            }
            if (strtoupper((string) $kind) !== 'P') {
                throw new RuntimeException('PACK_HISTORICAL_IDENTITY_REVIEW', 409);
            }
            require_once $root . '/app/PackCourseChangeReader.php';
            $preview = PackCourseChangeReader::read($web, $id, (string) $dni, (int) $idpag,
                $payload['target_edition'] ?? null, $payload['fee_requested'] ?? false,
                $payload['change_responsibility'] ?? 'UNSPECIFIED');
            DevStudentAjaxReadContext::send(['ok'=>true] + $preview);
            return;
        }
    } finally {
        $web->desconectarBD();
    }
    // The legacy USOC guard is not ported. Deny until the dedicated SIF
    // financing/multirecipient orchestration can authorize this situation.
    if ((int) $discountType === 4) {
        throw new RuntimeException('USOC_REQUIRES_DEDICATED_COURSE_CHANGE', 409);
    }
    $payload['source_course'] = (string) $course;
    $payload['original_amount'] = number_format((float) $amount, 2, '.', '');
    $payload['paid_amount'] = number_format((float) $paid, 2, '.', '');
    $payload['holder_nif_cif'] = trim((string) $dni);
    $payload['holder_name'] = trim((string) $first . ' ' . (string) $last);
    $payload['discounts'] = [[
        'scope'=>'SOURCE',
        'type'=>(string) $discountType,
        'status'=>(string) $discountValid,
        'label'=>'Descompte heretat del registre origen',
    ]];
    require_once $root . '/app/SifInternalApiClient.php';
    DevStudentAjaxReadContext::upstream(
        (new SifInternalApiClient())->previewCourseChange($actor, $roles, $payload)
    );
} catch (Throwable $error) {
    DevStudentAjaxReadContext::error($error);
}
