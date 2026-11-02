<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php')
    ? __DIR__ . '/../../app/PrismaWebLayout.php'
    : __DIR__ . '/../PrismaWebLayout.php');

/**
 * Existing generic course/pack tastet GET.
 * The two entities retain their read models and eligibility; both render
 * with PrismaTastetModal. The gated CDD catalog has a separate read source.
 */
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');

function tastetFail(int $status, string $reason): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $reason;
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    tastetFail(405, 'METHOD_NOT_ALLOWED');
}
$code = $_GET['codi'] ?? null;
$type = $_GET['tipus'] ?? null;
$device = $_GET['dispositiu'] ?? null;
if (count($_GET) !== 3 || !is_string($code)
    || preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $code) !== 1
    || !is_string($type) || !in_array($type, ['0', '1'], true)
    || $device !== 'ordinador') {
    tastetFail(400, 'WEB_TASTET_INVALID_REQUEST');
}
try {
    require_once PrismaWebLayout::path('Text.php');
    require_once PrismaWebLayout::path('Url.php');
    require_once PrismaWebLayout::path('Curs.php');
    require_once PrismaWebLayout::path('Pack.php');
    $entity = $type === '0' ? new Curs($code, 'ordinador') : new Pack($code, 'ordinador');
    $html = $entity->crearTastet();
    if (!str_contains($html, 'class="veure-tastet modal fade prisma-tastet-modal"')) {
        throw new RuntimeException('WEB_TASTET_RENDER_INVALID');
    }
    echo $html;
} catch (Throwable $error) {
    error_log('WEB_TASTET_READ_FAILED: ' . get_class($error));
    tastetFail(503, 'WEB_TASTET_UNAVAILABLE');
}
