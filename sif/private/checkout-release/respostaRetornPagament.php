<?php
declare(strict_types=1);
require_once (is_file(__DIR__.'/../app/PrismaWebLayout.php')?__DIR__.'/../app/PrismaWebLayout.php':__DIR__.'/PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/PayReturnNavigation.php');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET'||($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin')!=='same-origin'
        ||count($_GET)!==2||!is_string($_GET['kind']??null)||!is_string($_GET['view']??null)
        ||preg_match('/^[a-f0-9]{32}$/D',$_GET['view'])!==1)throw new RuntimeException('RETURN_INVALID');
    $view=$_GET['view'];$kind=$_GET['kind'];
    if($kind==='recipient'){
        require_once PrismaWebLayout::path('inc/RecipientScopedReturnContext.php');
        require_once PrismaWebLayout::path('inc/SifRecipientPaymentIntentClient.php');
        $i=RecipientScopedReturnContext::resolve($view);
        $p=(new SifRecipientPaymentIntentClient())->status($i);
        $target='group';$id=$i['idpag'];
    }else{
        $name=match($kind){'course'=>'Course','group'=>'Group','pack'=>'Pack','gift'=>'Gift',default=>throw new RuntimeException('RETURN_INVALID')};
        require_once PrismaWebLayout::path('inc/Pay'.$name.'ReturnContext.php');
        require_once PrismaWebLayout::path('inc/Pay'.$name.'StatusClient.php');
        $context='Pay'.$name.'ReturnContext';$client='Pay'.$name.'StatusClient';
        $i=$context::resolve($view);
        $id=$kind==='gift'?$i['gift_id']:$i['idpag'];
        $reader=new $client();
        $p=in_array($kind,['pack','group'],true)?$reader->read($i['ds_order'],$id,$i['uuid_intent']):$reader->read($i['ds_order'],$id);
        $target=$kind==='pack'?'group':$kind;
    }
    if(!PayReturnNavigation::eligible($p))throw new RuntimeException('RETURN_NOT_READY');
    PayReturnNavigation::redirect($target,(int)$id);
    exit;
}catch(Throwable){
    http_response_code(410);
    echo 'La sessió de pagament no està disponible. Torna a obrir l’enllaç original del correu de confirmació. No cal repetir la inscripció.';
}
