<?php
declare(strict_types=1);

/**
 * DEV-only, allowlisted adapter of the original Consulta / Modifica alumne.
 * It does not expose legacy GET writers or change/cancellation operations.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$root = dirname(__DIR__, 3);
require_once $root . '/app/IntranetStudentConsultationAccess.php';

$renderJson = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
};
$fail = static function (int $status, string $message) use ($renderJson): void {
    $renderJson(['ok' => false, 'message' => $message], $status);
};
$hasExactFields = static function (array $input, array $expected): bool {
    // Strict allowlist without depending on JSON object insertion order.
    return count($input) === count($expected)
        && array_diff(array_keys($input), $expected) === [];
};
$positiveId = static function (mixed $raw): int {
    if (!is_string($raw) || preg_match('/^[1-9][0-9]{0,9}$/D', $raw) !== 1
        || (int) $raw > 2147483647) throw new RuntimeException('Identificador invàlid', 422);
    return (int) $raw;
};
$readString = static function (mixed $value, int $max = 150): string {
    if (!is_string($value) || strlen($value) > $max * 4
        || mb_strlen($value, 'UTF-8') > $max
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1) {
        throw new RuntimeException('Camp de consulta invàlid', 422);
    }
    return trim($value);
};
$studentId = static function (mixed $value) use ($readString): string {
    $value = $readString($value, 32);
    if ($value === '' || preg_match('~^[a-z0-9./ -]{1,32}$~iD', $value) !== 1) {
        throw new RuntimeException('Document identificatiu invàlid', 422);
    }
    return $value;
};
$body = static function (int $maxBytes = 16384): array {
    if (preg_match('~^application/json(?:\\s*;\\s*charset=utf-8)?$~iD',
        (string) ($_SERVER['CONTENT_TYPE'] ?? '')) !== 1) {
        throw new RuntimeException('Cal JSON', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if (!is_string($raw) || strlen($raw) > $maxBytes) throw new RuntimeException('Petició massa gran', 413);
    try { $data = json_decode($raw, true, 12, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw new RuntimeException('JSON invàlid', 422, $error); }
    if (!is_array($data) || array_is_list($data)) throw new RuntimeException('Objecte JSON requerit', 422);
    return $data;
};

try {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
    $action = $_GET['action'] ?? null;
    $getActions = ['page'];
    $postReadActions = ['search', 'list', 'student', 'notes', 'enrollment_academic', 'personal_fields', 'enrollment_kind', 'academic_correction_fields', 'academic_correction_pending'];
    $postActions = ['add_note', 'hide_note', 'personal_save', 'academic_correction_save', 'academic_correction_review'];
    if (!is_string($action) || !in_array(
        $action, array_merge($getActions, $postReadActions, $postActions), true
    )) {
        throw new RuntimeException('Operació desconeguda', 404);
    }
    if ($method !== 'GET' && $method !== 'POST') throw new RuntimeException('Mètode no permès', 405);
    if (($method === 'GET' && !in_array($action, $getActions, true))
        || ($method === 'POST' && !in_array($action, array_merge($postReadActions, $postActions), true))) {
        throw new RuntimeException('Operació no admesa', 405);
    }
    $write = $method === 'POST' && in_array($action, $postActions, true);
    [$user, $actor] = IntranetStudentConsultationAccess::open($write);
    if ($method === 'POST' && in_array($action, $postReadActions, true)) {
        // Read-only POST: CSRF yes, but do NOT require WRITE authorization.
        require_once $root . '/app/IntranetMutationCsrf.php';
        IntranetMutationCsrf::assertValid(IntranetStudentConsultationAccess::CSRF_SCOPE, $_SERVER);
    }
    require_once $root . '/app/Intranet.php';
    require_once $root . '/app/Date.php';
    require_once $root . '/app/ConnexioMoodle.php';
    require_once $root . '/app/ConnexioMoodleAntic.php';
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl(IntranetStudentConsultationAccess::ROUTE);
    if ($write) {
        $input = $body(in_array($action, ['personal_save', 'academic_correction_save'], true) ? 100000 : 16384);
        if ($action === 'academic_correction_review') {
            require_once $root . '/app/IntranetAcademicCorrectionCandidate.php';
            if (!IntranetAcademicCorrectionCandidate::canReview($actor)) {
                throw new RuntimeException('Sense permís de conciliació', 403);
            }
            if (!$hasExactFields($input, ['id', 'dni', 'operation', 'evidence', 'reference'])
                || !is_string($input['operation']) || !is_string($input['evidence'])
                || !is_string($input['reference'])) {
                throw new RuntimeException('Camps de conciliació invàlids', 422);
            }
            $id = $positiveId($input['id']);
            $dni = $studentId($input['dni']);
            IntranetAcademicCorrectionCandidate::reviewPending($id, $dni, $input['operation'],
                $actor, $input['evidence'], $input['reference']);
            $renderJson(['ok' => true]);
            return;
        }
        if ($action === 'academic_correction_save') {
            require_once $root . '/app/IntranetAcademicCorrectionCandidate.php';
            if (!IntranetAcademicCorrectionCandidate::enabled()) throw new RuntimeException('Correcció no disponible', 404);
            if (!$hasExactFields($input, ['id', 'dni', 'expected', 'note'])
                || !is_array($input['expected']) || !is_string($input['note'])) {
                throw new RuntimeException('Camps de correcció invàlids', 422);
            }
            $id = $positiveId($input['id']);
            $dni = $studentId($input['dni']);
            IntranetAcademicCorrectionCandidate::save($id, $dni, $actor, $input['expected'], $input['note']);
            $renderJson(['ok' => true]);
            return;
        }
        if ($action === 'personal_save') {
            if (!$hasExactFields($input, ['scope', 'id', 'dni', 'changes'])
                || !is_string($input['scope']) || !is_array($input['changes'])) {
                throw new RuntimeException('Camps d’edició invàlids', 422);
            }
            $id = $positiveId($input['id']);
            $dni = $studentId($input['dni']);
            require_once $root . '/app/IntranetStudentPersonalEditor.php';
            IntranetStudentPersonalEditor::save($input['scope'], $id, $dni, $input['changes']);
            $renderJson(['ok' => true]);
            return;
        }
        if ($action === 'add_note') {
            if (!$hasExactFields($input, ['dni', 'observacio'])) throw new RuntimeException('Camps no admesos', 422);
            $dni = $studentId($input['dni']);
            $note = $readString($input['observacio'], 1500);
            if ($note === '') throw new RuntimeException('Escriu una observació', 422);
            if (strpbrk($note, '<>') !== false) {
                throw new RuntimeException('Caràcters no admesos en una observació', 422);
            }
            // Same legacy fields and journal date, now one checked MyISAM-safe
            // INSERT SELECT: do not report success if the student disappeared.
            $db = new LegacyConnexioWeb();
            $db->connectarBD();
            try {
                $stmt = $db->prepare(
                    'INSERT INTO aobservacions (dni, observacio, data, qui) '
                    . 'SELECT DNI, ?, CURRENT_DATE, ? FROM inscripcions '
                    . 'WHERE DNI = ? LIMIT 1'
                );
                if (!$stmt instanceof mysqli_stmt) {
                    throw new RuntimeException('No es pot preparar l’observació', 503);
                }
                try {
                    $stmt->bind_param('sss', $note, $actor, $dni);
                    if (!$stmt->execute()) throw new RuntimeException('No es pot afegir l’observació', 503);
                    if ($stmt->affected_rows !== 1) throw new RuntimeException('Alumne no trobat', 404);
                } finally {
                    $stmt->close();
                }
            } finally {
                if ($db->connexio instanceof mysqli) $db->desconectarBD();
            }
            $renderJson(['ok' => true]);
            return;
        }
        if ($action === 'hide_note') {
            if (!$hasExactFields($input, ['id', 'dni'])) throw new RuntimeException('Camps no admesos', 422);
            $id = $positiveId($input['id']);
            $dni = $studentId($input['dni']);
            // Atomic conditional update on the old MyISAM table. The same
            // SQL statement checks note ID, exact DNI and current visibility,
            // preventing a stale authorization check from hiding another note.
            $db = new LegacyConnexioWeb();
            $db->connectarBD();
            try {
                $stmt = $db->prepare(
                    'UPDATE aobservacions SET VISIBLE = 0 '
                    . 'WHERE ID = ? AND DNI = ? AND VISIBLE = 1'
                );
                if (!$stmt instanceof mysqli_stmt) {
                    throw new RuntimeException('No es pot preparar l’ocultació', 503);
                }
                try {
                    $stmt->bind_param('is', $id, $dni);
                    if (!$stmt->execute()) throw new RuntimeException('No es pot ocultar l’observació', 503);
                    if ($stmt->affected_rows !== 1) throw new RuntimeException('Observació no trobada', 404);
                } finally {
                    $stmt->close();
                }
            } finally {
                if ($db->connexio instanceof mysqli) $db->desconectarBD();
            }
            $renderJson(['ok' => true]);
            return;
        }
    }

    header('Content-Type: text/html; charset=utf-8');
    if ($action === 'page') {
        $html = $intranet->mostrarPage($user);
        echo IntranetStudentConsultationAccess::readOnlyHtml($html, 'page');
        return;
    }
    if ($action === 'search') {
        header('Content-Type: application/json; charset=utf-8');
        $input = $body(6000);
        if (!$hasExactFields($input, ['filters'])) {
            throw new RuntimeException('Filtres invàlids', 422);
        }
        $filters = $input['filters'];
        if (!is_array($filters) || array_is_list($filters)) {
            throw new RuntimeException('Filtres invàlids', 422);
        }
        // The original search predicates and their AND/intersection semantics.
        // No new student-search SQL and no invoices or payment mutations.
        $originalFilters = [
            'dni' => 'buscaDNIDni', 'email' => 'buscaDNICorreu',
            'nom' => 'buscaDNINom', 'cog' => 'buscaDNICog',
            'tel' => 'buscaDNITel', 'any' => 'buscaDNIAny',
            'mes' => 'buscaDNIMes', 'curs' => 'buscaDNICurs',
            'inscrit' => 'buscaDNIInsc', 'cert' => 'buscaDNICert',
            'poblacio' => 'buscaDNIPobl', 'perfil' => 'buscaDNIPerf',
            'titol' => 'buscaDNITitol', 'com-ha-pagat' => 'buscaDNIComPag',
            'obs-pag' => 'buscaDNIObsPag', 'reclamat' => 'buscaDNIRec',
            'obs' => 'buscaDNIObs', 'comentaris' => 'buscaDNIComent',
            'data-baixa' => 'buscaDNIDatBaix', 'perenne' => 'buscaDNIPerenne',
        ];
        if (array_diff(array_keys($filters), array_keys($originalFilters)) !== []) {
            throw new RuntimeException('Filtre desconegut', 422);
        }
        // Validate every supplied filter, even if an earlier intersection
        // would be empty. The result limit applies to the final intersection.
        $activeFilters = [];
        foreach ($originalFilters as $field => $sqlKey) {
            if (!array_key_exists($field, $filters)) continue;
            $value = $readString($filters[$field], 100);
            if ($value !== '') $activeFilters[$field] = $value;
        }
        if ($activeFilters === []) throw new RuntimeException('Indica algun criteri de cerca', 422);
        $ids = null;
        foreach ($activeFilters as $field => $value) {
            $sqlKey = $originalFilters[$field];
            if ($field === 'com-ha-pagat') {
                // The original SQL uses exact "=" for this legacy invoice
                // dimension, while the generic helper incorrectly wraps
                // every search term in "%". Preserve the intended equality
                // rather than silently returning no students.
                $web = new LegacyConnexioWeb();
                $web->connectarBD();
                try {
                    // A pre-intersection LIMIT would silently omit matching
                    // students when combining a common method with other filters.
                    // Keep the early limit only for a standalone method search.
                    $limit = count($activeFilters) === 1 ? ' LIMIT 2001' : '';
                    $stmt = $web->prepare(
                        'SELECT DISTINCT i.DNI FROM inscripcions i '
                        . 'INNER JOIN factures f ON i.FACTURA_RELACIONADA = f.factura_relacionada '
                        . 'WHERE f.forma_pagament = ?' . $limit
                    );
                    if (!$stmt instanceof mysqli_stmt) {
                        throw new RuntimeException('No es pot consultar la forma de pagament', 503);
                    }
                    try {
                        $stmt->bind_param('s', $value);
                        if (!$stmt->execute()) {
                            throw new RuntimeException('No es pot consultar la forma de pagament', 503);
                        }
                        $stmt->bind_result($matchedDni);
                        $values = [];
                        while ($stmt->fetch()) $values[] = (string) $matchedDni;
                    } finally {
                        $web->closeStmt();
                    }
                } finally {
                    if ($web->connexio instanceof mysqli) $web->desconectarBD();
                }
            } else {
                $values = array_values(array_unique(array_filter(
                    explode('|', $intranet->searUserByParam($sqlKey, $value)),
                    static fn (string $item): bool => $item !== ''
                )));
            }
            $ids = $ids === null ? $values : array_values(array_intersect($ids, $values));
            if ($ids === []) break;
        }
        if (count($ids ?? []) > 2000) throw new RuntimeException('Acota la cerca a menys de 2.000 alumnes', 413);
        $renderJson(['ok' => true, 'ids' => $ids ?? []]);
        return;
    }
    if ($action === 'list') {
        // Read-only POST avoids the Apache request-line limit for up to 2,000
        // documents and keeps all searched DNI out of URL access logs.
        $input = $body(85000);
        if (!$hasExactFields($input, ['ids', 'orderBy', 'asc'])) {
            throw new RuntimeException('Camps del llistat invàlids', 422);
        }
        $ids = $input['ids'];
        if (!is_array($ids) || !array_is_list($ids)
            || count($ids) < 1 || count($ids) > 2000) {
            throw new RuntimeException('Llistat invàlid', 422);
        }
        foreach ($ids as $dni) $studentId($dni);
        $order = $input['orderBy'];
        $asc = $input['asc'];
        if (!is_string($order) || !in_array($order, ['cog', 'nom', 'dni'], true)
            || !is_int($asc) || !in_array($asc, [0, 1], true)) {
            throw new RuntimeException('Ordre invàlid', 422);
        }
        $html = $intranet->mostrarTaulaUsuaris_Alumnes(
            json_encode($ids, JSON_THROW_ON_ERROR), $order, $asc
        );
        echo IntranetStudentConsultationAccess::readOnlyHtml($html, 'list');
        return;
    }
    if ($action === 'student') {
        $input = $body(3000);
        if (!$hasExactFields($input, ['dni', 'cercaPer'])) {
            throw new RuntimeException('Camps de consulta d’alumne invàlids', 422);
        }
        $dni = $studentId($input['dni']);
        $label = $readString($input['cercaPer'], 400);
        $html = $intranet->mostrarInformacioUsuari_Alumnes($dni, $label);
        echo IntranetStudentConsultationAccess::readOnlyHtml($html, 'student');
        return;
    }
    if ($action === 'academic_correction_pending') {
        IntranetStudentConsultationAccess::requireEditPermission($user);
        require_once $root . '/app/IntranetAcademicCorrectionCandidate.php';
        if (!IntranetAcademicCorrectionCandidate::canReview($actor)) {
            throw new RuntimeException('Sense permís de conciliació', 403);
        }
        $input = $body(1000);
        if (!$hasExactFields($input, ['id', 'dni'])) throw new RuntimeException('Camps de conciliació invàlids', 422);
        $id = $positiveId($input['id']);
        $dni = $studentId($input['dni']);
        $renderJson(['ok' => true, 'id' => (string) $id,
            'pending' => IntranetAcademicCorrectionCandidate::findPending($id, $dni, $actor)]);
        return;
    }
    if ($action === 'academic_correction_fields') {
        IntranetStudentConsultationAccess::requireEditPermission($user);
        require_once $root . '/app/IntranetAcademicCorrectionCandidate.php';
        if (!IntranetAcademicCorrectionCandidate::enabled()) throw new RuntimeException('Correcció no disponible', 404);
        $input = $body(1000);
        if (!$hasExactFields($input, ['id', 'dni'])) throw new RuntimeException('Camps de correcció invàlids', 422);
        $id = $positiveId($input['id']);
        $dni = $studentId($input['dni']);
        $renderJson(['ok' => true, 'id' => (string) $id,
            'expected' => IntranetAcademicCorrectionCandidate::snapshot($id, $dni)]);
        return;
    }
    if ($action === 'personal_fields') {
        // This is the editor snapshot, not a public read of contact details.
        IntranetStudentConsultationAccess::requireEditPermission($user);
        $input = $body(1000);
        if (!$hasExactFields($input, ['scope', 'id', 'dni']) || !is_string($input['scope'])) {
            throw new RuntimeException('Camps d’edició invàlids', 422);
        }
        $id = $positiveId($input['id']);
        $dni = $studentId($input['dni']);
        require_once $root . '/app/IntranetStudentPersonalEditor.php';
        $renderJson(IntranetStudentPersonalEditor::snapshot($input['scope'], $id, $dni));
        return;
    }
    if ($action === 'enrollment_kind') {
        $input = $body(1000);
        if (!$hasExactFields($input, ['id', 'dni'])) {
            throw new RuntimeException('Camps de matrícula invàlids', 422);
        }
        $id = $positiveId($input['id']);
        $dni = $studentId($input['dni']);
        require_once $root . '/app/IntranetEnrollmentKindReader.php';
        echo IntranetEnrollmentKindReader::read($id, $dni);
        return;
    }
    if ($action === 'enrollment_academic') {
        $input = $body(1000);
        if (!$hasExactFields($input, ['id', 'dni'])) {
            throw new RuntimeException('Camps de matrícula invàlids', 422);
        }
        $id = $positiveId($input['id']);
        $dni = $studentId($input['dni']);
        require_once $root . '/app/IntranetEnrollmentAcademicReader.php';
        require_once $root . '/app/IntranetAcademicCorrectionCandidate.php';
        echo IntranetEnrollmentAcademicReader::read($id, $dni, IntranetAcademicCorrectionCandidate::canReview($actor));
        return;
    }
    if ($action === 'notes') {
        $input = $body(1000);
        if (!$hasExactFields($input, ['dni'])) {
            throw new RuntimeException('Camps de consulta d’observacions invàlids', 422);
        }
        $dni = $studentId($input['dni']);
        echo IntranetStudentConsultationAccess::readOnlyHtml(
            $intranet->mostrarObservacionsGenerals_resultatCerca($dni), 'notes'
        );
        return;
    }
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    if (!in_array($status, [401, 403, 404, 405, 409, 413, 415, 422, 503], true)) $status = 503;
    error_log('INTRA_DEV_STUDENT_CONSULTATION_FAIL action='
        . (is_string($action ?? null) ? preg_replace('/[^a-z_]/', '', $action) : 'unknown')
        . ' class=' . get_class($error) . ' status=' . $status);
    $fail($status, $status >= 500 ? 'Consulta d’alumne temporalment no disponible' : $error->getMessage());
}
