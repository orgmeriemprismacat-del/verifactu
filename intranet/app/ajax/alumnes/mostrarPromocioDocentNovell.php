<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$root = dirname(__DIR__, 3);
require_once $root . '/app/DevStudentAjaxReadContext.php';
try {
    DevStudentAjaxReadContext::open('SIF_NOVICE_PROMOTION_UI_ENABLED', 'mostrarPromocioDocentNovell.php');
    $dni = $_POST['dni'] ?? null;
    if (!is_string($dni) || strlen($dni) > 30 || strlen($dni) < 3
        || preg_match('/^[A-Za-z0-9. _-]{3,30}$/D', $dni) !== 1) {
        throw new RuntimeException('IDENTITY_INVALID', 422);
    }
    $sifRoot = rtrim((string) (getenv('SIF_APP_ROOT') ?: dirname(__DIR__, 4) . '/sif'), '/');
    $autoload = $sifRoot . '/src/autoload.php';
    $configuration = $sifRoot . '/config/sif.php';
    if (!is_file($autoload) || is_link($autoload)
        || !is_file($configuration) || is_link($configuration)) {
        throw new RuntimeException('SIF_NOT_CONFIGURED', 503);
    }
    require_once $autoload;
    $config = require $configuration;
    if (!is_array($config)) throw new RuntimeException('SIF_NOT_CONFIGURED', 503);
    $db = Prisma\Sif\Database\ConnectionFactory::make($config);
    $summary = (new Prisma\Sif\Service\NovicePromotionStudentSummaryService())->byIdentity($db, trim($dni));
    if (!is_array($summary)) throw new RuntimeException('SIF_INVALID_SUMMARY', 502);
    DevStudentAjaxReadContext::send(['ok'=>true] + $summary);
} catch (Throwable $error) {
    DevStudentAjaxReadContext::error($error);
}
