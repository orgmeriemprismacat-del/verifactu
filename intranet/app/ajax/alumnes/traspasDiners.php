<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$root=dirname(__DIR__,3);
require_once $root.'/app/DevStudentAjaxReadContext.php';
require_once $root.'/app/PendingRefundInbox.php';
try {
    [$user,$actor,$roles]=DevStudentAjaxReadContext::open('INTRA_RESERVED_TRANSFER_DEV','traspasDiners.php');
    LegacyInvoiceReadAuthorization::assertCanView($user,'/gestio/devolucions/');
    if (session_status()!==PHP_SESSION_ACTIVE || !is_int($_SESSION['dev_seen_at']??null)
        || $_SESSION['dev_seen_at']>time() || time()-$_SESSION['dev_seen_at']>1800) throw new RuntimeException('DENIED',403);
    if (!PendingRefundInbox::writable($actor,$roles)) throw new RuntimeException('DENIED',403);
    $cmd=DevStudentAjaxReadContext::jsonBody();
    $confirm=($cmd['action']??null)==='transfer_confirm';
    $status=($cmd['action']??null)==='transfer_status';
    if (!$confirm && !$status && ($cmd['action']??null)!=='transfer_preview') throw new DomainException();
    if (array_diff(array_keys($cmd),($confirm||$status)?['action','token']:['action','origin','destination','case_id'])) throw new DomainException();
    $key='money_transfer_preview';
    $receiptKey='money_transfer_receipt';
    if ($confirm||$status) {
        $saved=$_SESSION[$status?$receiptKey:$key]??null;
        if (!is_array($saved)||$saved['actor']!==$actor||$saved['expires']<time()
            ||!is_string($cmd['token']??null)||!hash_equals($saved['token'],$cmd['token'])) throw new DomainException();
        if ($confirm) {
            unset($_SESSION[$key]);
            $saved['expires']=time()+1800;
            $_SESSION[$receiptKey]=$saved;
            // Persist the spent confirmation and status token before the remote call.
            if (!session_write_close()) throw new RuntimeException('UNAVAILABLE',503);
        }
        $cmd=['action'=>$status?'transfer_status':'transfer_confirm']+$saved['command'];
    } else {
        unset($_SESSION[$key]);
        foreach (['origin','destination'] as $field) $cmd[$field]=DevStudentAjaxReadContext::id($cmd[$field]??null);
        if ($cmd['origin']===$cmd['destination']||!is_string($cmd['case_id']??null)
            ||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$cmd['case_id'])) throw new DomainException();
    }
    $result=PendingRefundInbox::dispatch($actor,array_merge($roles,['FAC044_WRITE','FAC044_TRANSFER']),$cmd)['transfer']??null;
    if (!is_array($result)) throw new RuntimeException('UNAVAILABLE',503);
    if (!$confirm&&!$status) {
        if (($result['status']??null)!=='PREVIEW'||!is_int($result['version']??null)
            ||!is_string($result['digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$result['digest'])) throw new DomainException();
        $token=bin2hex(random_bytes(32));
        unset($cmd['action']);
        $_SESSION[$key]=['actor'=>$actor,'expires'=>time()+300,'token'=>$token,
            'command'=>$cmd+['version'=>$result['version'],'digest'=>$result['digest']]];
        $result['token']=$token;
    }
    unset($result['version'],$result['digest']);
    DevStudentAjaxReadContext::send(['ok'=>true,'transfer'=>$result]);
} catch (Throwable $e) {
    DevStudentAjaxReadContext::send(['ok'=>false],$e instanceof DomainException?409:($e->getCode()===403?403:503));
}
