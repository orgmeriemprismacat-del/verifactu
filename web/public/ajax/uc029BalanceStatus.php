<?php
declare(strict_types=1);

/**
 * Authenticated WEB-only presentation of SIF-backed DEV monetary credit.
 * The actor comes from the browser-bound Moodle login session, NOT from DNI
 * or e-mail fields. SIF revalidates ownership and eligibility on every read.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'");
try {
    if (($_SERVER['REQUEST_METHOD']??null)!=='GET'
        ||count($_GET)!==1
        ||!is_string($_GET['course_code']??null)
        ||getenv('WEB_UC029_DEV_BALANCE_READ_ENABLED')!=='1') {
        throw new RuntimeException('UC029_BALANCE_DENIED',403);
    }
    require_once (is_file(__DIR__.'/../../app/PrismaWebLayout.php')
        ? __DIR__.'/../../app/PrismaWebLayout.php'
        : __DIR__.'/../PrismaWebLayout.php');
    require_once PrismaWebLayout::path('inc/Uc029BrowserCreditSession.php');
    require_once PrismaWebLayout::path('inc/Uc029DevVerifiedBalanceSifClient.php');
    $course=(string)$_GET['course_code'];
    if ($course!==getenv('WEB_UC029_DEV_BALANCE_COURSE_CODE')) {
        throw new RuntimeException('UC029_BALANCE_DENIED',403);
    }
    $holder=Uc029BrowserCreditSession::current($course);
    $result=(new Uc029DevVerifiedBalanceSifClient())->forTrustedHolder($holder);
    // This is information, not an authorization to consume credit. A
    // standalone browser POST amount is never a fiscal compensation.
    echo json_encode(['ok'=>true] + $result,JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    http_response_code((int)$error->getCode()===403?403:503);
    echo '{"ok":false}';
}
