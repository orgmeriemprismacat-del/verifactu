<?php
require_once __DIR__ . '/../../Intranet.php';
require_once __DIR__ . '/../../Date.php';
require_once __DIR__ . '/../../IntranetSectionAccess.php';
require_once __DIR__ . '/../../IntranetMutationCsrf.php';
require_once __DIR__ . '/../../inc/comprovarSessio.php';
try {
    $route = '/cursos/fi-cursos/pujar-gtaf/';
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), $route, IntranetSectionAccess::WRITE);
    IntranetMutationCsrf::assertValid('pujar_gtaf', $_SERVER);
    header('Cache-Control: no-store');
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $cert = $_POST['certificat'] ?? null;
    if (!$id || !is_string($cert) || !in_array($cert, ['PUJAT','NO TROBAT','DIGITAL','ESTUDIANT','DEMANAT','ALTA','GTAF'], true)) {
        throw new RuntimeException('INVALID_INPUT', 400);
    }
    if (true) throw new RuntimeException('GTAF_WRITE_DISABLED', 503);
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl($route);
    echo $intranet->actualitzaCertificatInscripcions($id, $cert);
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [400,401,403,405,409,503], true) ? $e->getCode() : 503);
    echo 'Error: no s’ha pogut actualitzar el certificat.';
}
