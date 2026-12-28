<?php
declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Service\DebtClaimTransitionalInvitation;
use Prisma\Sif\Service\TransitionalBusinessRuntime;
use Prisma\Sif\Service\TransitionalCronEnvironment;

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Content-Type: text/html; charset=utf-8');
$phase='RUNTIME';
try {
    require_once dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    if (getenv('SIF_ENV')!=='development' || !TransitionalCronEnvironment::runtimeTransitional()
        || !TransitionalBusinessRuntime::payRequest($_SERVER) || ($_SERVER['QUERY_STRING']??'')!==''
        || !filter_var(getenv('SIF_DEV_SMTP_TEST_RECIPIENT'),FILTER_VALIDATE_EMAIL)) {
        http_response_code(404); return;
    }
    if (($_SERVER['REQUEST_METHOD']??'')==='GET') {
        // The durable bearer never reaches URL paths, query strings, logs or
        // third-party scripts. No personal data is displayed by this page.
        $nonce=base64_encode(random_bytes(18));
        header("Content-Security-Policy: default-src 'none'; script-src 'nonce-".$nonce."'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>Accés al pagament · PrisMa</title>'
            .'<main><h1>Accés al pagament</h1><p id="status">Comprovant la reclamació…</p>'
            .'<form id="access" method="post"><input type="hidden" name="token" id="token"></form>'
            .'<noscript>Cal activar JavaScript per obrir l’enllaç.</noscript></main>'
            .'<script nonce="'.htmlspecialchars($nonce,ENT_QUOTES,'UTF-8').'">(()=>{const t=location.hash.slice(1);history.replaceState(null,"",location.pathname);'
            .'if(!/^dc1\.[a-f0-9-]{36}\.[a-f0-9]{64}$/.test(t)){document.getElementById("status").textContent="Enllaç no disponible.";return;}'
            .'document.getElementById("token").value=t;document.getElementById("access").submit();})();</script></html>';
        return;
    }
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || ($_SERVER['HTTP_ORIGIN']??'')!=='https://pay-dev.prisma.cat'
        || !in_array($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin',['same-origin'],true)
        || (int)($_SERVER['CONTENT_LENGTH']??0)>512
        || count($_POST)!==1 || !is_string($_POST['token']??null)) {
        http_response_code(403); return;
    }
    $phase='ACCEPTED_NOTICE';
    $result=DebtClaimTransitionalInvitation::resolveAccepted($_POST['token']);
    header('Location: '.$result['location'],true,303);
} catch (Throwable $e) {
    // No recipient, token, amount, SQL, checkout path or source ID in logs.
    error_log('FAC028_PAYMENT_LINK stage='.$phase.' class='.get_class($e));
    http_response_code(409);
    echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>Accés no disponible</title>'
        .'<h1>Enllaç no disponible</h1><p>El pagament pendent o l’accés ha canviat. Contacta amb Gestió.</p></html>';
}
