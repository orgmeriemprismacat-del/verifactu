<?php
declare(strict_types=1);
// Controlador preparat: no activar fins a validar SMTP i permisos.
header('Content-Type: text/plain; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('METHOD_NOT_ALLOWED');
}
try {
    require_once __DIR__ . '/../../inc/comprovarSessio.php';
    require_once __DIR__ . '/../../IntranetSectionAccess.php';
    IntranetSectionAccess::authorize((bool) ($configOk ?? false), '/cursos/fi-cursos/correu-comunicat-certificat/', IntranetSectionAccess::WRITE);
    $raw = $_POST['idInsc'] ?? null;
    if (!is_string($raw) || !preg_match('/^[1-9][0-9]*$/D', $raw) || filter_var($raw, FILTER_VALIDATE_INT) === false) {
        throw new RuntimeException('INPUT', 422);
    }
    // No invocar sendMsgAvisCursosCertificat fins a validar el resultat SMTP i CSRF.
    http_response_code(503);
    echo 'ENVIAMENT_CERTIFICAT_NO_DISPONIBLE';
} catch (Throwable $e) {
    $status = in_array($e->getCode(), [401, 403, 422], true) ? $e->getCode() : 503;
    http_response_code($status);
    echo 'No s’ha pogut completar la petició.';
}
