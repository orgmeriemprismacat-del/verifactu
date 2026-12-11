<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/IntranetCourseConsultationAccess.php';
require_once dirname(__DIR__) . '/IntranetMutationCsrf.php';

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

$method = $_SERVER['REQUEST_METHOD'] ?? '';
$json = $method === 'POST';
try {
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new RuntimeException('Mètode no permès', 405);
    }
    if (($_SERVER['QUERY_STRING'] ?? '') !== '') {
        throw new RuntimeException('Paràmetres no admesos', 422);
    }
    $user = IntranetCourseConsultationAccess::open($json);
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        if (preg_match('~^application/json(?:\s*;\s*charset=utf-8)?$~iD',
            (string) ($_SERVER['CONTENT_TYPE'] ?? '')) !== 1) {
            throw new RuntimeException('Cal JSON', 415);
        }
        $raw = file_get_contents('php://input', false, null, 0, 2049);
        if (!is_string($raw) || strlen($raw) > 2048) throw new RuntimeException('Petició massa gran', 413);
        try { $input = json_decode($raw, true, 4, JSON_THROW_ON_ERROR); }
        catch (JsonException $error) { throw new RuntimeException('JSON invàlid', 422, $error); }
        if (!is_array($input) || array_is_list($input)) throw new RuntimeException('Objecte JSON requerit', 422);
        $keys = array_keys($input);
        sort($keys);
        require_once dirname(__DIR__) . '/IntranetCourseEditionReader.php';

        if ($keys === ['filters'] && is_array($input['filters']) && !array_is_list($input['filters'])) {
            IntranetMutationCsrf::assertValid(IntranetCourseConsultationAccess::CSRF_SCOPE, $_SERVER);
            $editions = IntranetCourseEditionReader::search($input['filters']);
            echo json_encode(['ok' => true, 'editions' => $editions], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            return;
        } elseif ($keys === ['code'] && is_string($input['code'])) {
            IntranetMutationCsrf::assertValid(IntranetCourseConsultationAccess::CSRF_SCOPE, $_SERVER);
            $code = $input['code'];
            if (preg_match('/^([1-9][0-9]{3})([A-Za-z0-9_-]{1,8})(0[1-9]|1[0-2])$/D', $code, $parts) !== 1
                || IntranetCourseEditionReader::editionCode((int) $parts[1], $parts[3], $parts[2]) !== $code) {
                throw new RuntimeException('Codi d’edició no vàlid', 422);
            }
            $data = IntranetCourseEditionReader::read((int) $parts[1], $parts[3], $parts[2]);
        } elseif ($keys === ['dni', 'id']) {
            IntranetCourseConsultationAccess::assertStudentRead($user);
            IntranetMutationCsrf::assertValid(IntranetStudentConsultationAccess::CSRF_SCOPE, $_SERVER);
            if (!is_string($input['id']) || preg_match('/^[1-9][0-9]{0,9}$/D', $input['id']) !== 1
                || (int) $input['id'] > 2147483647 || !is_string($input['dni'])
                || preg_match('~^[A-Za-z0-9./ -]{1,32}$~D', $input['dni']) !== 1) {
                throw new RuntimeException('Matrícula no vàlida', 422);
            }
            $data = IntranetCourseEditionReader::readForEnrollment((int) $input['id'], $input['dni']);
            // Only a same-origin course identifier is needed by the student caller.
            echo json_encode(['ok' => true, 'code' => $data['code']], JSON_THROW_ON_ERROR);
            return;
        } else {
            throw new RuntimeException('Camps de consulta no admesos', 422);
        }
        // Minimize the browser projection; keep internal relationship IDs private.
        $editionFields = array_flip(['TITOL','DATAI','DATAF','HORES','CURS_ESCOLAR','GTAF','FISS',
            'DATA_RESOL','DATA_QUAL','DATA_BLOQUEIG','DATA_VALORACIO','DATA_VALORACIO_FISS',
            'ESTAT','PUBLIC','OBSERVACIONS','CODI_UDG']);
        $roomFields = array_flip(['DATA_REVISIO','DATA_INFORME','OBSERVACIONS',
            'DATA_BLOQUEIG','GTAF_AULA','DATA_RES','DATA_VALORACIO_AULA','TUTORS','TUTOR_STATUS']);
        foreach (['current', 'legacy_reference'] as $key) {
            if (is_array($data[$key])) $data[$key] = array_intersect_key($data[$key], $editionFields);
        }
        foreach ($data['rooms'] as &$room) {
            foreach (['current', 'legacy'] as $key) {
                if (is_array($room[$key])) $room[$key] = array_intersect_key($room[$key], $roomFields);
            }
        }
        unset($room);
        echo json_encode(['ok' => true, 'edition' => $data], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        return;
    }
    $csrf = IntranetMutationCsrf::token(IntranetCourseConsultationAccess::CSRF_SCOPE);
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    if (!in_array($status, [401,403,404,405,409,413,415,422,503], true)) $status = 503;
    http_response_code($status);
    $message = match ($status) {
        401 => 'Sessió no autoritzada.',
        403 => 'No tens permís per fer aquesta consulta.',
        404 => 'No s’ha trobat l’edició o la matrícula.',
        409 => 'Les dades de l’edició són ambigües o incoherents.',
        413 => 'El volum de la consulta és massa gran. Afegeix algun filtre per acotar-la.',
        422 => 'Identificador o dades de consulta no vàlids.',
        default => 'Consulta curs no disponible.',
    };
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token-curs-consulta" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
    <title>Consulta curs | Intranet</title>
    <link rel="stylesheet" href="/css/curs-mostrar-curs-dev.css">
    <script defer src="/js/curs-mostrar-curs-dev.js"></script>
</head>
<body>
<main>
    <nav><a href="/">Inici</a></nav>
    <h1>Consulta curs</h1>
    <p>Consulta de dades acadèmiques de l'edició i les seves aules. Només lectura.</p>
    <form id="course-search">
        <label for="course-code">Codi d'edició del curs</label>
        <input id="course-code" maxlength="14" autocomplete="off" spellcheck="false">
        <details id="course-advanced">
            <summary>Cerca avançada</summary>
            <div class="course-filters">
                <label for="course-year">Any</label>
                <input id="course-year" inputmode="numeric" maxlength="4" pattern="[1-9][0-9]{3}" autocomplete="off">
                <label for="course-month">Mes</label>
                <select id="course-month">
                    <option value="">Qualsevol mes</option>
                    <?php foreach (['Gener','Febrer','Març','Abril','Maig','Juny','Juliol','Agost','Setembre','Octubre','Novembre','Desembre'] as $index => $month): ?>
                        <option value="<?= sprintf('%02d', $index + 1) ?>"><?= $month ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="course-kind">Codi de curs</label>
                <input id="course-kind" maxlength="8" autocomplete="off" spellcheck="false">
            </div>
        </details>
        <button type="submit">Cercar</button>
    </form>
    <p id="course-status" role="status" aria-live="polite"></p>
    <section id="course-detail" aria-label="Dades del curs"></section>
</main>
</body>
</html>
