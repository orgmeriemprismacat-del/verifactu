<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$root = dirname(__DIR__, 3);
require_once $root . '/app/DevStudentAjaxReadContext.php';
$stage = 'BOUNDARY';
try {
    [, $actor, $roles] = DevStudentAjaxReadContext::open('SIF_NOVICE_PROMOTION_UI_ENABLED', 'mostrarPromocioDocentNovell.php');
    $stage = 'INPUT';
    $dni = $_POST['dni'] ?? null;
    if (!is_string($dni) || strlen($dni) > 30 || strlen($dni) < 3
        || preg_match('/^[A-Za-z0-9. _-]{3,30}$/D', $dni) !== 1) {
        throw new RuntimeException('IDENTITY_INVALID', 422);
    }
    $id = DevStudentAjaxReadContext::id($_POST['id_insc'] ?? null);
    $stage = 'SIF_TRANSPORT';
    require_once $root . '/app/SifInternalApiClient.php';
    DevStudentAjaxReadContext::upstream(
        SifInternalApiClient::forStudentConsultation()->viewNovicePromotionSummary($actor, $roles, $id, trim($dni)),
        'UC111'
    );
} catch (Throwable $error) {
    DevStudentAjaxReadContext::error($error, 'UC111', $stage);
}
