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
$body = static function () use ($readString): array {
    if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) {
        throw new RuntimeException('Cal JSON', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 16385);
    if (!is_string($raw) || strlen($raw) > 16384) throw new RuntimeException('Petició massa gran', 413);
    try { $data = json_decode($raw, true, 12, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw new RuntimeException('JSON invàlid', 422, $error); }
    if (!is_array($data) || array_is_list($data)) throw new RuntimeException('Objecte JSON requerit', 422);
    return $data;
};

try {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
    $action = $method === 'GET' ? ($_GET['action'] ?? null) : ($_GET['action'] ?? null);
    $getActions = ['page', 'search', 'list', 'student', 'enrollment', 'notes'];
    $postActions = ['contact', 'add_note', 'hide_note'];
    if (!is_string($action) || !in_array($action, array_merge($getActions, $postActions), true)) {
        throw new RuntimeException('Operació desconeguda', 404);
    }
    if ($method !== 'GET' && $method !== 'POST') throw new RuntimeException('Mètode no permès', 405);
    if (($method === 'GET' && !in_array($action, $getActions, true))
        || ($method === 'POST' && !in_array($action, $postActions, true))) {
        throw new RuntimeException('Operació no admesa', 405);
    }
    $write = $method === 'POST';
    [$user, $actor] = IntranetStudentConsultationAccess::open($write);
    require_once $root . '/app/Intranet.php';
    require_once $root . '/app/Date.php';
    require_once $root . '/app/ConnexioMoodle.php';
    require_once $root . '/app/ConnexioMoodleAntic.php';
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl(IntranetStudentConsultationAccess::ROUTE);
    if ($write) {
        $input = $body();
        if ($action === 'contact') {
            $expectedKeys = ['id_insc', 'nom', 'cognoms', 'dni', 'email', 'telefon',
                'adreca', 'cp', 'poblacio', 'perfil', 'titulacio'];
            $foundKeys = array_keys($input);
            sort($expectedKeys);
            sort($foundKeys);
            if ($expectedKeys !== $foundKeys) throw new RuntimeException('Camps no admesos', 422);
            $id = $positiveId((string) $input['id_insc']);
            $values = [];
            foreach (['nom', 'cognoms', 'dni', 'email', 'telefon', 'adreca', 'cp', 'poblacio', 'perfil', 'titulacio'] as $field) {
                $values[$field] = $readString($input[$field], $field === 'adreca' ? 220 : 120);
                if (strpbrk($values[$field], '<>') !== false) {
                    throw new RuntimeException('Caràcters no admesos en dades personals', 422);
                }
            }
            if (in_array('', [$values['nom'], $values['cognoms'], $values['dni'], $values['email']], true)
                || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Dades personals incompletes', 422);
            }
            $values['dni'] = $studentId($values['dni']);
            $db = new LegacyConnexioWeb();
            $db->connectarBD();
            try {
                $stmt = $db->prepare('SELECT DNI FROM inscripcions WHERE ID = ? LIMIT 2');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows !== 1) throw new RuntimeException('Matrícula no trobada', 404);
                $stmt->bind_result($originalDni);
                $stmt->fetch();
                $db->closeStmt();
                if (!hash_equals((string) $originalDni, $values['dni'])) {
                    throw new RuntimeException('El canvi de document requereix una validació separada', 409);
                }
                // The original helper binds TELEFON as a double (d), which
                // loses international prefixes/leading zeros. Keep its same
                // contact fields but bind every text field as a string.
                // No fiscal, payment, course or enrollment-state column is
                // mutable through this administrative form.
                $update = $db->prepare(
                    'UPDATE inscripcions SET NOM=?, COGNOMS=?, CORREU=?, TELEFON=?, '
                    . 'ADRECA=?, Codi_Postal=?, Poblacio=?, PERFIL=?, Titulacio=? '
                    . 'WHERE ID=? AND DNI=?'
                );
                $update->bind_param(
                    'sssssssssis',
                    $values['nom'], $values['cognoms'], $values['email'],
                    $values['telefon'], $values['adreca'], $values['cp'],
                    $values['poblacio'], $values['perfil'], $values['titulacio'],
                    $id, $values['dni']
                );
                $update->execute();
                $db->closeStmt();
            } finally {
                if ($db->connexio instanceof mysqli) $db->desconectarBD();
            }
            $renderJson(['ok' => true, 'message' => 'Dades personals actualitzades a la matrícula WEB.']);
            return;
        }
        if ($action === 'add_note') {
            if (array_keys($input) !== ['dni', 'observacio']) throw new RuntimeException('Camps no admesos', 422);
            $dni = $studentId($input['dni']);
            $note = $readString($input['observacio'], 1500);
            if ($note === '') throw new RuntimeException('Escriu una observació', 422);
            if (strpbrk($note, '<>') !== false) {
                throw new RuntimeException('Caràcters no admesos en una observació', 422);
            }
            $db = new LegacyConnexioWeb();
            $db->connectarBD();
            try {
                $stmt = $db->prepare('SELECT ID FROM inscripcions WHERE DNI = ? LIMIT 1');
                $stmt->bind_param('s', $dni);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows === 0) throw new RuntimeException('Alumne no trobat', 404);
                $db->closeStmt();
            } finally {
                if ($db->connexio instanceof mysqli) $db->desconectarBD();
            }
            $intranet->afegirObservacioGeneral_resultatCerca($note, $dni, $actor);
            $renderJson(['ok' => true]);
            return;
        }
        if ($action === 'hide_note') {
            if (array_keys($input) !== ['id', 'dni']) throw new RuntimeException('Camps no admesos', 422);
            $id = $positiveId((string) $input['id']);
            $dni = $studentId($input['dni']);
            $db = new LegacyConnexioWeb();
            $db->connectarBD();
            try {
                $stmt = $db->prepare('SELECT DNI FROM aobservacions WHERE ID = ? AND VISIBLE = 1 LIMIT 2');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows !== 1) throw new RuntimeException('Observació no trobada', 404);
                $stmt->bind_result($noteDni);
                $stmt->fetch();
                $db->closeStmt();
                if (!hash_equals((string) $noteDni, $dni)) throw new RuntimeException('Observació d’un altre alumne', 403);
            } finally {
                if ($db->connexio instanceof mysqli) $db->desconectarBD();
            }
            $intranet->amagarObservacioGeneral_resultatCerca($id);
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
        $raw = $_GET['filters'] ?? null;
        if (!is_string($raw) || strlen($raw) > 6000) throw new RuntimeException('Filtres invàlids', 422);
        try { $filters = json_decode($raw, true, 10, JSON_THROW_ON_ERROR); }
        catch (JsonException $e) { throw new RuntimeException('Filtres invàlids', 422, $e); }
        if (!is_array($filters) || array_is_list($filters)) throw new RuntimeException('Filtres invàlids', 422);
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
        $ids = null;
        $count = 0;
        foreach ($originalFilters as $field => $sqlKey) {
            if (!array_key_exists($field, $filters)) continue;
            $value = $readString($filters[$field], 100);
            if ($value === '') continue;
            ++$count;
            if ($count > 20) throw new RuntimeException('Massa filtres', 422);
            if ($field === 'com-ha-pagat') {
                // The original SQL uses exact "=" for this legacy invoice
                // dimension, while the generic helper incorrectly wraps
                // every search term in "%". Preserve the intended equality
                // rather than silently returning no students.
                $web = new LegacyConnexioWeb();
                $web->connectarBD();
                try {
                    $stmt = $web->prepare(
                        'SELECT DISTINCT i.DNI FROM inscripcions i '
                        . 'INNER JOIN factures f ON i.FACTURA_RELACIONADA = f.factura_relacionada '
                        . 'WHERE f.forma_pagament = ? LIMIT 2001'
                    );
                    $stmt->bind_param('s', $value);
                    $stmt->execute();
                    $stmt->bind_result($matchedDni);
                    $values = [];
                    while ($stmt->fetch()) $values[] = (string) $matchedDni;
                    $web->closeStmt();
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
        if ($count === 0) throw new RuntimeException('Indica algun criteri de cerca', 422);
        if (count($ids ?? []) > 2000) throw new RuntimeException('Acota la cerca a menys de 2.000 alumnes', 413);
        $renderJson(['ok' => true, 'ids' => $ids ?? []]);
        return;
    }
    if ($action === 'list') {
        $input = $_GET['ids'] ?? null;
        if (!is_string($input) || strlen($input) > 85000) throw new RuntimeException('Llistat massa gran', 413);
        $ids = json_decode($input, true);
        if (!is_array($ids) || count($ids) < 1 || count($ids) > 2000) throw new RuntimeException('Llistat invàlid', 422);
        foreach ($ids as $dni) $studentId($dni);
        $order = $_GET['orderBy'] ?? 'cog';
        $asc = $_GET['asc'] ?? '1';
        if (!in_array($order, ['cog', 'nom', 'dni'], true) || !in_array((string) $asc, ['0', '1'], true))
            throw new RuntimeException('Ordre invàlid', 422);
        $html = $intranet->mostrarTaulaUsuaris_Alumnes(json_encode($ids), (string) $order, (int) $asc);
        echo IntranetStudentConsultationAccess::readOnlyHtml($html, 'list');
        return;
    }
    if ($action === 'student') {
        $dni = $studentId($_GET['dni'] ?? null);
        $label = $readString($_GET['cercaPer'] ?? 'RESULTATS DE LA CERCA', 400);
        $html = $intranet->mostrarInformacioUsuari_Alumnes($dni, $label);
        echo IntranetStudentConsultationAccess::readOnlyHtml($html, 'student');
        return;
    }
    if ($action === 'enrollment') {
        $id = $positiveId((string) ($_GET['idInsc'] ?? ''));
        try {
            $html = $intranet->modalConsultaInformacio_resultatCerca($id);
        } catch (Throwable $legacyError) {
            // An unavailable Moodle connection must not block the WEB record.
            error_log('INTRA_DEV_STUDENT_ENROLLMENT_LEGACY_FALLBACK class=' . get_class($legacyError));
            $db = new LegacyConnexioWeb();
            $db->connectarBD();
            try {
                $stmt = $db->prepare(
                    'SELECT ID, ANY, MES, CURS, Grup, NOM, COGNOMS, DNI, CORREU, TELEFON, '
                    . 'ADRECA, Codi_Postal, Poblacio, PERFIL, Titulacio, DATA_INSC, '
                    . 'CERTIFICAT, OBSERVACIONS, COMENTARIS, A_PAGAR, PAGAMENT, IDPAG '
                    . 'FROM inscripcions WHERE ID = ? LIMIT 2'
                );
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows !== 1) throw new RuntimeException('Matrícula no trobada', 404);
                $row = array_fill(0, 22, null);
                $refs = [];
                foreach (array_keys($row) as $index) $refs[] = &$row[$index];
                $stmt->bind_result(...$refs);
                $stmt->fetch();
                $db->closeStmt();
                $names = ['ID', 'ANY', 'MES', 'CURS', 'GRUP', 'NOM', 'COGNOMS', 'DNI', 'CORREU',
                    'TELÈFON', 'ADREÇA', 'CP', 'POBLACIÓ', 'PERFIL', 'TITULACIÓ',
                    'DATA INSCRIPCIÓ', 'CERTIFICAT', 'OBSERVACIONS', 'COMENTARIS',
                    'A PAGAR (històric WEB)', 'PAGAMENT (històric WEB)', 'IDPAG'];
                $html = '<section class="p-3"><p class="text-muted">Consulta acadèmica WEB (sense Moodle).</p>'
                    . '<dl class="row">';
                foreach ($names as $i => $name) {
                    $html .= '<dt class="col-sm-5">'
                        . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</dt><dd class="col-sm-7">'
                        . htmlspecialchars((string) ($row[$i] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                        . '</dd>';
                }
                $html .= '</dl></section>';
            } finally {
                if ($db->connexio instanceof mysqli) $db->desconectarBD();
            }
        }
        echo IntranetStudentConsultationAccess::readOnlyHtml($html, 'enrollment');
        return;
    }
    if ($action === 'notes') {
        $dni = $studentId($_GET['dni'] ?? null);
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
