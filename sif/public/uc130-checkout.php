<?php

declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';
require_once dirname(__DIR__).'/config/load-runtime-secrets.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PayBrowserPrivacy;
use Prisma\Sif\Service\Uc130CheckoutLaunch;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Frame-Options: DENY');
header('Content-Type: text/html; charset=utf-8');

$escape=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
try {
    $environment=(string)getenv('SIF_ENV');
    // Canonical browser return pages require the agreed WEB DEV origin.
    // TEST remains usable for isolated service fixtures, not browser checkout.
    $hosts=['development'=>'pay-dev.prisma.cat'];
    if(getenv('PRISMA_UC130_ENABLED')!=='1' || !isset($hosts[$environment])
        || ($_SERVER['HTTP_HOST']??'')!==$hosts[$environment]) {
        throw SifException::notFound('Unavailable');
    }
    $method=(string)($_SERVER['REQUEST_METHOD']??'GET');
    if(!in_array($method,['GET','POST'],true)) {
        header('Allow: GET, POST'); http_response_code(405); exit;
    }
    header('Content-Security-Policy: '.PayBrowserPrivacy::policy($environment));
    $payBase='https://'.$hosts[$environment];
    $origin=$_SERVER['HTTP_ORIGIN']??'';
    // Referrer-Policy:no-referrer makes a native same-origin form submit an
    // opaque Origin. Match the existing PayCourseReturnContext boundary; the
    // exact PAY host, session-held capability and CSRF remain mandatory.
    $opaqueSameOrigin=$origin==='null'&&($_SERVER['HTTP_SEC_FETCH_SITE']??'')==='same-origin';
    if($method==='POST'&&$origin!==$payBase&&!$opaqueSameOrigin) throw SifException::forbidden('Unavailable');
    $public=realpath(__DIR__);
    $runtimePath=realpath((string)getenv('SIF_UC130_RUNTIME_FILE'));
    $webRoot=realpath((string)getenv('SIF_PAY_WEB_ROOT'));
    foreach([$runtimePath,$webRoot] as $path) {
        if($path===false || $path===$public || str_starts_with($path,$public.DIRECTORY_SEPARATOR)) {
            throw SifException::unavailable('Private UC130 PAY runtime is unavailable');
        }
    }
    if(!is_file($runtimePath)||!is_dir($webRoot)) throw SifException::unavailable('Private UC130 PAY runtime is unavailable');
    $runtime=require $runtimePath;
    if(!is_array($runtime) || !(($runtime['commercial_db']??null) instanceof PDO)
        || !is_string($runtime['grant_secret']??null)) throw SifException::unavailable('Invalid private UC130 runtime');
    $commercial=$runtime['commercial_db'];
    $sif=ConnectionFactory::make(require dirname(__DIR__).'/config/sif.php');
    $allowed=['sif_dev','intra_dev'];
    if($sif->query('SELECT DATABASE()')->fetchColumn()!==$allowed[0]
        || $commercial->query('SELECT DATABASE()')->fetchColumn()!==$allowed[1]) {
        throw SifException::unavailable('UC130 checkout database environment mismatch');
    }
    $launch=new Uc130CheckoutLaunch($runtime['grant_secret'],$payBase);
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    ini_set('session.use_trans_sid','0');
    session_name('PRISMA_UC130_LAUNCH');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/uc130-checkout.php','domain'=>'','secure'=>true,
        'httponly'=>true,'samesite'=>'Strict']);
    if(!session_start()) throw SifException::unavailable('UC130 checkout session unavailable');
    $entries=$_SESSION['launches']??[];
    if(!is_array($entries)) throw SifException::unavailable('UC130 checkout session invalid');
    foreach($entries as $key=>$entry) if(!is_array($entry)||($entry['expires_at']??0)<=time()) unset($entries[$key]);
    if($method==='GET' && array_key_exists('access',$_GET)) {
        if(!is_string($_GET['access'])) throw SifException::validation('Invalid launch');
        $resolved=$launch->resolve($sif,$commercial,$_GET['access']);
        if(count($entries)>=20) throw SifException::conflict('Too many checkout sessions');
        $view=bin2hex(random_bytes(16));
        $entries[$view]=['token'=>$_GET['access'],'expires_at'=>$resolved['launch_expires_at'],
            'csrf'=>bin2hex(random_bytes(32))];
        $_SESSION['launches']=$entries;
        if(!session_write_close()) throw SifException::unavailable('UC130 checkout session unavailable');
        // Keep credentials out of subsequent page URLs, scripts and referrers.
        header('Location: /uc130-checkout.php?view='.$view,true,303); exit;
    }
    $view=($method==='POST'?$_POST:$_GET)['view']??null;
    if(!is_string($view)||!preg_match('/^[a-f0-9]{32}$/D',$view)||!isset($entries[$view])) {
        throw SifException::conflict('UC130 checkout session expired');
    }
    $entry=$entries[$view];
    if($method==='POST' && (!is_string($_POST['csrf']??null)
        || !hash_equals($entry['csrf'],$_POST['csrf']))) throw SifException::forbidden('Invalid checkout CSRF');
    $_SESSION['launches']=$entries;
    if(!session_write_close()) throw SifException::unavailable('UC130 checkout session unavailable');
    $resolved=$launch->resolve($sif,$commercial,$entry['token']);
    $intent=$resolved['intent']; $snapshot=$resolved['snapshot'];
    $bankForm=null;
    if($method==='POST') {
        $returnRuntime=realpath($webRoot.'/inc/PayCourseReturnContext.php');
        if($returnRuntime===false||!str_starts_with($returnRuntime,$webRoot.DIRECTORY_SEPARATOR)) {
            throw SifException::unavailable('UC130 canonical return runtime unavailable');
        }
        require_once $returnRuntime;
        $returnView=\PayCourseReturnContext::remember([
            'ds_order'=>$intent['DS_ORDER'],'idpag'=>(int)$intent['IDPAG']],(int)$intent['IDPAG']);
        $bankForm=$launch->bankForm($resolved,$webRoot,$returnView);
    }
    $amount=$intent['EXPECTED_AMOUNT'];
    $recipient=$snapshot['confirmed_billing']['name'];
    $payer=$snapshot['declared_payer']['name'];
} catch(Throwable $error) {
    if(session_status()===PHP_SESSION_ACTIVE) session_write_close();
    $status=in_array($error->getCode(),[401,403,404,409,422,503],true)?$error->getCode():503;
    http_response_code($status);
    if($status!==404) echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>Pagament no disponible</title><p>Aquest pagament no està disponible. Torna a la intranet o contacta amb secretaria.</p></html>';
    error_log('UC130 checkout unavailable: '.get_class($error));
    exit;
}
?>
<!doctype html>
<html lang="ca">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pagament amb targeta · PrisMa</title>
<style>body{font:17px/1.5 system-ui,sans-serif;background:#f5f7fa;color:#172334;margin:0}main{max-width:36rem;margin:8vh auto;background:white;padding:2rem;border-radius:1rem}h1{font-size:1.8rem}dt{margin-top:1rem;color:#526173}dd{margin:0}button{margin-top:1.5rem;background:#075f97;color:white;border:0;padding:.8rem 1.4rem;border-radius:.4rem;font:inherit;cursor:pointer}</style></head>
<body><main>
<h1>Pagament amb targeta</h1>
<dl><dt>Destinatari de la factura</dt><dd><?= $escape($recipient) ?></dd>
<dt>Pagador declarat</dt><dd><?= $escape($payer) ?></dd>
<dt>Import a pagar ara</dt><dd><strong><?= $escape($amount) ?> €</strong></dd></dl>
<?php if($bankForm===null): ?>
<form method="post" action="/uc130-checkout.php">
<input type="hidden" name="view" value="<?= $escape($view) ?>">
<input type="hidden" name="csrf" value="<?= $escape($entry['csrf']) ?>">
<button type="submit">Continuar amb el pagament</button></form>
<?php else: ?>
<form method="post" action="<?= $escape($bankForm['action']) ?>">
<?php foreach($bankForm['fields'] as $name=>$value): ?>
<input type="hidden" name="<?= $escape($name) ?>" value="<?= $escape($value) ?>">
<?php endforeach; ?>
<button type="submit">Obrir el TPV segur</button></form>
<?php endif; ?>
</main></body></html>
