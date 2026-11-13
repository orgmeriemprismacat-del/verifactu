<?php
declare(strict_types=1);
// CLI-server test adapter only. Never copy to a public deployment.
if(PHP_SAPI!=='cli-server'||getenv('PRISMA_NOTIFICATION_TEST_ALLOW_DATABASE')!=='1')exit;
$root=dirname(__DIR__,2);$work=getenv('PRISMA_NOTIFICATION_TEST_WORK');$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$_SERVER['HTTPS']='on';$_SERVER['SERVER_PORT']='443';
if($path==='/ajax/errorNotificationsFeed.php'){
    $fixture=json_decode(file_get_contents($work.'/fixture.json'),true,8,JSON_THROW_ON_ERROR);
    $web=$fixture['web_root'];
    if(!str_starts_with($web,$work.'/web-')){http_response_code(503);return;}
    $_SERVER['DOCUMENT_ROOT']=$web.'/public';require $web.'/public/ajax/errorNotificationsFeed.php';return;
}
$_SERVER['DOCUMENT_ROOT']=$root.'/public';
if(in_array($path,['/ajax/notificacions.php','/ajax/syncSifNotificacions.php'],true)){
    $_SERVER['SCRIPT_FILENAME']=$root.'/public'.$path;require $root.'/public'.$path;return;
}
if($path==='/notificacions/'){
    require $root.'/app/pages/notificacions.php';
    echo '<!doctype html><html lang="ca"><meta charset="utf-8"><link rel="stylesheet" href="/css/notificacions.css"><body class="portal-page"><a href="/notificacions/"><span data-notificacions-badge hidden></span></a>',IntranetNotificationsView::render(),'<script src="/js/notificacions.js" defer></script></body></html>';return;
}
if(in_array($path,['/js/notificacions.js','/css/notificacions.css'],true)){
    header('Content-Type: '.(str_ends_with($path,'.js')?'application/javascript':'text/css'));readfile($root.'/public'.$path);return;
}
http_response_code(404);
