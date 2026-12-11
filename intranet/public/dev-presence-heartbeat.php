<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
require_once dirname(__DIR__).'/app/IntranetRuntimeEnvironment.php';
require_once dirname(__DIR__).'/app/IntranetDevPresence.php';
try { IntranetRuntimeEnvironment::load(); } catch (Throwable) { http_response_code(503); exit; }
if (!IntranetDevPresence::enabled()) { http_response_code(404); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); http_response_code(405); exit; }
if (!in_array($_SERVER['HTTP_ORIGIN'] ?? '', ['https://intranet-dev.prisma.cat','https://intranet-dev.prisma.cat:443'], true)
    || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 1024) { http_response_code(403); exit; }
require dirname(__DIR__).'/app/inc/comprovarSessio.php';
if (!$configOk || session_status() !== PHP_SESSION_ACTIVE) { http_response_code(401); exit; }
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!is_string($token) || !is_string($_SESSION['dev_csrf'] ?? null) || !hash_equals($_SESSION['dev_csrf'],$token)) {
    http_response_code(403); exit;
}
// Do not refresh dev_seen_at, regenerate authentication or alter business ACLs.
$ok = IntranetDevPresence::heartbeat();
session_write_close();
http_response_code($ok ? 204 : 503);
