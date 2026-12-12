<?php
declare(strict_types=1);

header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
if (getenv('INTRA_PENDING_REFUNDS_DEV') !== '1') {
    http_response_code(404);
    exit;
}
$post=($_SERVER['REQUEST_METHOD']??'')==='POST';
if (!$post && ($_SERVER['REQUEST_METHOD']??'')!=='GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}
require_once dirname(__DIR__) . '/SifAuthenticatedActor.php';
require_once dirname(__DIR__) . '/LegacyInvoiceReadAuthorization.php';
require_once dirname(__DIR__) . '/PendingRefundInbox.php';
try {
    $configOk = false;
    $level = ob_get_level();
    ob_start();
    try {
        require dirname(__DIR__) . '/inc/comprovarSessio.php';
    } finally {
        while (ob_get_level() > $level) ob_end_clean();
    }
    $seen = $_SESSION['dev_seen_at'] ?? null;
    if (!$configOk || session_status() !== PHP_SESSION_ACTIVE || !is_int($seen)
        || $seen > time() || time() - $seen > 1800) {
        throw new RuntimeException('Session required', 401);
    }
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
    [$actor,$roles] = SifAuthenticatedActor::fromUser($user);
    LegacyInvoiceReadAuthorization::assertCanView($user, '/gestio/devolucions/');
    require_once dirname(__DIR__).'/Uc007InvoiceEntryPageTag.php';
    $invoiceEntry=Uc007InvoiceEntryPageTag::render()!=='';
    $write=PendingRefundInbox::writable($actor,$roles);
    $csrf='';
    if ($post) {
        if (!$write) throw new RuntimeException('Forbidden',403);
        IntranetPaymentLinkAuthorization::assertSameOrigin();
        IntranetMutationCsrf::assertValid('pending_refund_cases',$_SERVER);
        $name=trim(($user->getNom()?->get()??'').' '.($user->getCognom()?->get()??''));
        if ($name==='') throw new RuntimeException('Missing operator',403);
    } elseif ($write) {
        $csrf=IntranetMutationCsrf::token('pending_refund_cases');
    }
    $_SESSION['dev_seen_at'] = time();
    session_write_close();
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [401,403], true) ? $e->getCode() : 503);
    exit('Accés no disponible');
}
try {
    if ($post) {
        $cmd=json_decode(file_get_contents('php://input',false,null,0,8193),true,5,JSON_THROW_ON_ERROR);
        if (!is_array($cmd) || !in_array($cmd['action']??null,['start','incident','resolve','authorize','retain'],true)
            || !is_int($cmd['version']??null) || !is_string($cmd['case_id']??null) || !is_string($cmd['reason']??null)) {
            throw new RuntimeException('Invalid command',409);
        }
        PendingRefundInbox::dispatch($actor,['FAC044_WRITE'],['name'=>$name,'case_id'=>$cmd['case_id'],
            'version'=>$cmd['version'],'action'=>$cmd['action'],'reason'=>$cmd['reason']]);
        http_response_code(204);
        exit;
    }
    $cases=PendingRefundInbox::dispatch($actor,['FAC044_READ'],['action'=>'list'])['cases']??null;
    if (!is_array($cases)||!array_is_list($cases)) throw new RuntimeException();
    $payload=json_encode($cases,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP);
} catch (Throwable $e) {
    http_response_code($e->getCode()===409?409:503);
    if ($post) exit;
    $payload='null';
}
?>
<!doctype html>
<html lang="ca"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Gestió de devolucions · Intranet DEV</title>
<link rel="stylesheet" href="/css/gestio-devolucions.css">
<script defer src="/js/gestio-devolucions.js"></script>
</head><body>
<main><header><div><small>PrisMa　 /　 Intranet DEV　 /　 Gestió</small><h1>Gestió de devolucions</h1></div>
<a href="/">Tornar a la intranet</a></header>
<p id="status" role="status">No s’ha pogut carregar la cua de devolucions. Els imports no estan disponibles.</p>
<div id="inbox" data-invoices="<?= (int)$invoiceEntry ?>" data-csrf="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>" hidden>
<div class="cards" id="cards"></div>
<div class="layout"><aside id="menu" aria-label="Estats"></aside>
<article><section><h2 id="heading"></h2><small class="right" id="count" aria-live="polite"></small></section>
<nav><input type="search" id="q" placeholder="DNI, codi de curs, alumne, curs, expedient o factura" aria-label="Cerca">
<select id="originFilter" aria-label="Origen"><option value="">Tots els orígens</option><option>Baixa</option><option>Canvi de curs</option><option>Excés</option><option>Consulta alumne</option></select>
<select id="sort" aria-label="Ordenació"><option>Més antics</option><option>Més recents</option><option>Import més alt</option></select></nav>
<table><thead><tr><th>Alumne i curs</th><th>Estat</th><th>Antiguitat</th><th id="amount">Import</th></tr></thead><tbody id="rows"></tbody></table>
<footer id="foot"></footer></article></div></div></main>
<dialog id="modal" aria-labelledby="title"><header><div><small>PrisMa　 /　 Gestió de devolucions</small><h1 id="title"></h1></div><button id="close" class="right" aria-label="Tancar">✕</button></header><div id="detail"></div></dialog>
<script type="application/json" id="cases"><?= $payload ?></script>
</body></html>
