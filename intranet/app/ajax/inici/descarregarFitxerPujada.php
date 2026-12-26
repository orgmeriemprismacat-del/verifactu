<?php
require_once __DIR__ . '/../../IntranetSectionAccess.php';
require_once __DIR__ . '/../../IntranetPrivateFilePaths.php';
require_once __DIR__ . '/../../inc/comprovarSessio.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    $route = ($_GET['origen'] ?? '') === 'ao' ? '/cursos/fi-cursos/pujar-aules-obertes/' : '/cursos/inici-cursos/generar-fitxer-pujada-alumnes/';
    IntranetSectionAccess::authorize((bool) ($configOk ?? false), $route, IntranetSectionAccess::WRITE);
    $file = $_GET['fitxer'] ?? '';
    if (!is_string($file) || !preg_match('/^pujada-inscripcions-[0-9-]+_[0-9-]+-[a-f0-9]{32}\.csv$/D', $file) || ($_SESSION['pujada_fitxers'][$file] ?? null) !== $route) throw new RuntimeException('FILE_DENIED', 403);
    $path = IntranetPrivateFilePaths::file($file);
    if (!is_file($path) || is_link($path)) throw new RuntimeException('FILE_NOT_FOUND', 404);
    $handle = fopen($path, 'rb');
    if (!$handle || !flock($handle, LOCK_SH)) throw new RuntimeException('FILE_UNAVAILABLE', 503);
    header('Cache-Control: no-store');
    header('Content-Type: text/csv');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    fpassthru($handle);
    fclose($handle);
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [401,403,404,405], true) ? $e->getCode() : 503);
    echo 'No s’ha pogut descarregar el fitxer.';
}
