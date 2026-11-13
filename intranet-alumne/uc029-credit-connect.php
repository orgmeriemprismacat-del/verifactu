<?php
declare(strict_types=1);

/**
 * UC029 Moodle DEV browser handoff.
 * Requires an authenticated Moodle session + explicit same-origin sesskey.
 * All identity claims travel over the server backchannel, not the browser.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'");
header('Content-Type: text/html; charset=utf-8');

try {
    if (getenv('UC029_BROWSER_PORTAL_ENABLED')!=='1'
        || getenv('UC029_IDENTITY_PORTAL_ENABLED')!=='1'
        || getenv('SIF_ENV')!=='development') {
        throw new RuntimeException('UC029_PORTAL_UNAVAILABLE',503);
    }
    $configured=getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $root=is_string($configured)?realpath($configured):false;
    $portalRoot=realpath(__DIR__);
    $webroot=realpath((string)($_SERVER['DOCUMENT_ROOT']??''));
    if ($root===false||$portalRoot===false||$webroot===false
        ||$root===$portalRoot||str_starts_with($root,$portalRoot.'/')
        ||$root===$webroot||str_starts_with($root,$webroot.'/')) {
        throw new RuntimeException('UC029_PORTAL_UNAVAILABLE',503);
    }
    $layout=realpath(is_file($root.'/app/PrismaWebLayout.php')
        ?$root.'/app/PrismaWebLayout.php':$root.'/PrismaWebLayout.php');
    if (!$layout||!is_readable($layout)
        || $layout===$webroot||str_starts_with($layout,$webroot.'/')) {
        throw new RuntimeException('UC029_PORTAL_UNAVAILABLE',503);
    }
    require_once $layout;
    require_once PrismaWebLayout::path('inc/Uc029BrowserCreditProtocol.php');
    require_once __DIR__ . '/inc/CampusPaymentSession.php';
    $principal=CampusPaymentSession::principal();
    $course=$_SERVER['REQUEST_METHOD']==='POST'
        ? ($_POST['course_code']??null) : ($_GET['course_code']??null);
    $state=$_SERVER['REQUEST_METHOD']==='POST'
        ? ($_POST['state']??null) : ($_GET['state']??null);
    if (!is_string($state)||preg_match('/^[a-f0-9]{64}$/D',$state)!==1
        ||!is_string($course)||preg_match('/^[A-Z0-9_-]{2,32}$/D',$course)!==1
        || $course!==getenv('WEB_UC029_DEV_BALANCE_COURSE_CODE')) {
        throw new RuntimeException('UC029_PORTAL_DENIED',403);
    }
    if (($_SERVER['REQUEST_METHOD']??null)==='GET') {
        if (!function_exists('sesskey')) throw new RuntimeException('UC029_PORTAL_UNAVAILABLE',503);
        $esc=static fn(string $x):string=>htmlspecialchars($x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        echo '<!doctype html><html lang="ca"><head><meta charset="utf-8"><title>Connectar saldo · PrisMa DEV</title></head><body>';
        echo '<main><h1>Connectar amb PrisMa</h1><p>Confirma que vols consultar el saldo del teu compte de proves.</p>';
        echo '<form method="post" action=""><input type="hidden" name="state" value="'.$esc($state).'">';
        echo '<input type="hidden" name="course_code" value="'.$esc($course).'">';
        echo '<input type="hidden" name="sesskey" value="'.$esc((string)sesskey()).'">';
        echo '<button type="submit">Confirmar connexió</button></form></main></body></html>';
        return;
    }
    if (($_SERVER['REQUEST_METHOD']??null)!=='POST') {
        header('Allow: GET, POST');
        throw new RuntimeException('UC029_PORTAL_DENIED',405);
    }
    if (($_SERVER['HTTP_ORIGIN']??null)!==getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN')
        || (isset($_SERVER['HTTP_SEC_FETCH_SITE'])
            && $_SERVER['HTTP_SEC_FETCH_SITE']!=='same-origin')
        || !function_exists('confirm_sesskey')
        || !is_string($_POST['sesskey']??null)
        || !confirm_sesskey($_POST['sesskey'])) {
        throw new RuntimeException('UC029_PORTAL_DENIED',403);
    }
    $secret=getenv('UC029_PORTAL_WEB_HMAC_SECRET');
    if (!is_string($secret)||!function_exists('curl_init')) {
        throw new RuntimeException('UC029_PORTAL_UNAVAILABLE',503);
    }
    $assertion=Uc029BrowserCreditProtocol::issue($principal,$course,$state,$secret);
    $curl=curl_init('https://web-dev.prisma.cat'.Uc029BrowserCreditProtocol::PATH);
    if ($curl===false) throw new RuntimeException('UC029_PORTAL_UNAVAILABLE',503);
    $reply='';
    try {
        $options=[
            CURLOPT_POST=>true,
            CURLOPT_POSTFIELDS=>$assertion['body'],
            CURLOPT_HTTPHEADER=>[
                'Content-Type: application/json',
                'X-UC029-Browser-Signature: '.$assertion['signature'],
            ],
            CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>12,
            CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_WRITEFUNCTION=>static function ($handle,string $part) use (&$reply):int {
                if (strlen($reply)+strlen($part)>256) return 0;
                $reply.=$part; return strlen($part);
            },
        ];
        if (defined('CURLOPT_PROTOCOLS')&&defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
        }
        if (!curl_setopt_array($curl,$options)
            ||curl_exec($curl)===false
            ||(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200) {
            throw new RuntimeException('UC029_PORTAL_UNAVAILABLE',503);
        }
    } finally {curl_close($curl);}
    $response=json_decode($reply,true);
    $keys=is_array($response)?array_keys($response):[];sort($keys);
    if ($keys!==['code','ok']||($response['ok']??null)!==true
        || !is_string($response['code']??null)
        || preg_match('/^[a-f0-9]{64}$/D',$response['code'])!==1) {
        throw new RuntimeException('UC029_PORTAL_UNAVAILABLE',503);
    }
    header('Location: https://web-dev.prisma.cat/ajax/uc029CreditFinish.php?state='
        .$state.'&code='.$response['code'],true,303);
} catch (Throwable $error) {
    $status=(int)$error->getCode();
    http_response_code(in_array($status,[401,403,405],true)?$status:503);
    echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>Connexió pendent</title><body>';
    echo '<p>No s’ha pogut confirmar la connexió del saldo. Torna a iniciar-la des del formulari de PrisMa.</p>';
    echo '</body></html>';
}
