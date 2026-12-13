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
$lastSeen = $_SESSION['dev_seen_at'] ?? null;
if (!$configOk || session_status() !== PHP_SESSION_ACTIVE
    || !IntranetDevPresence::sessionFresh($lastSeen,time()) || !is_string($username ?? null)) {
    if (session_status() === PHP_SESSION_ACTIVE) session_abort();
    http_response_code(401); exit;
}
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
$expected = IntranetDevPresence::csrf();
if (!is_string($token) || $expected === null || !hash_equals($expected,$token)) {
    session_abort(); http_response_code(403); exit;
}
// Do not refresh dev_seen_at, regenerate authentication or alter business ACLs.
$ok = IntranetDevPresence::heartbeat($username);
// Presence is stored in its own table; do not persist a session refresh from this endpoint.
session_abort();
http_response_code($ok ? 204 : 503);
