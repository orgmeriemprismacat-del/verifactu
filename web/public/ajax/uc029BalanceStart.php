<?php
declare(strict_types=1);

// WEB browser only. Starts a same-session anti-login-CSRF state before Moodle.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'");
try {
    if (($_SERVER['REQUEST_METHOD']??null)!=='POST'
        ||($_SERVER['HTTP_ORIGIN']??null)!=='https://web-dev.prisma.cat'
        ||(isset($_SERVER['HTTP_SEC_FETCH_SITE'])&&$_SERVER['HTTP_SEC_FETCH_SITE']!=='same-origin')
        ||($_SERVER['CONTENT_TYPE']??null)!=='application/json') {
        throw new RuntimeException('UC029_LOGIN_DENIED',403);
    }
    $size=$_SERVER['CONTENT_LENGTH']??null;
    if (!is_string($size)||!ctype_digit($size)||(int)$size<2||(int)$size>200) {
        throw new RuntimeException('UC029_LOGIN_DENIED',403);
    }
    $raw=file_get_contents('php://input',false,null,0,201);
    if (!is_string($raw)||strlen($raw)!==(int)$size) {
        throw new RuntimeException('UC029_LOGIN_DENIED',403);
    }
    $input=json_decode($raw,true,6,JSON_THROW_ON_ERROR);
    if (!is_array($input)||array_keys($input)!==['course_code']
        ||!is_string($input['course_code']??null)) {
        throw new RuntimeException('UC029_LOGIN_DENIED',403);
    }
    require_once (is_file(__DIR__.'/../../app/PrismaWebLayout.php')
        ? __DIR__.'/../../app/PrismaWebLayout.php'
        : __DIR__.'/../PrismaWebLayout.php');
    require_once PrismaWebLayout::path('inc/Uc029BrowserCreditSession.php');
    $portal=getenv('WEB_UC029_PORTAL_LOGIN_URL');
    $origin=getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN');
    $url=is_string($portal)?parse_url($portal):false;
    if (!is_array($url)||!is_string($origin)||$origin===''
        ||($url['scheme']??null)!=='https'
        ||$origin!=='https://'.($url['host']??'')
        ||!is_string($url['path']??null)
        ||preg_match('#^/(?:[a-z0-9_-]+/)*uc029-credit-connect\.php$#D',$url['path'])!==1
        ||isset($url['port'])||isset($url['user'])||isset($url['pass'])
        ||isset($url['query'])||isset($url['fragment'])) {
        throw new RuntimeException('UC029_LOGIN_UNAVAILABLE',503);
    }
    $return=Uc029BrowserCreditSession::returnPathFromReferrer(
        $_SERVER['HTTP_REFERER']??null
    );
    $state=Uc029BrowserCreditSession::begin($input['course_code'],$return);
    $location=$portal.'?state='.$state.'&course_code='.rawurlencode($input['course_code']);
    echo json_encode(['ok'=>true,'login_url'=>$location],JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    http_response_code((int)$error->getCode()===403?403:503);
    echo '{"ok":false}';
}
