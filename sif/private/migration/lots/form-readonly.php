<?php
declare(strict_types=1);
// Alternate DEV-only diagnostic login. No engine, lot control or migration POSTs.
if (!defined('PRISMA_BATCH_PRIVATE')) exit(1);

function lotDevFormConfig(array $c):bool{
    return ($c['form_readonly']??false)===true
        &&($c['environment']??null)==='development'&&getenv('SIF_ENV')==='development'
        &&($c['scope']??null)==='DEV'&&array_key_exists('permit',$c)&&$c['permit']===null
        &&($c['cron_hash']??null)===''
        &&is_string($c['user']??null)&&$c['user']!==''&&$c['user']!=='cron-migracio'
        &&is_string($c['form_binding']??null)&&preg_match('/^[a-f0-9]{64}$/D',$c['form_binding'])===1;
}
function lotDevFormOrigin(array $server):bool{
    return ($server['HTTPS']??'')==='on'&&($server['HTTP_HOST']??'')==='pay-dev.prisma.cat'
        &&empty($server['QUERY_STRING']);
}
function lotDevFormAuthorized(array $c,array $server,array $session,int $now):bool{
    $login=$session['migration_read_login']??null;
    return lotDevFormConfig($c)&&lotDevFormOrigin($server)
        &&($server['REQUEST_METHOD']??null)==='GET'
        &&is_array($login)&&is_string($login['binding']??null)&&is_string($login['user']??null)
        &&hash_equals($c['form_binding'],$login['binding'])&&hash_equals($c['user'],$login['user'])
        &&is_int($login['expires']??null)&&$login['expires']>$now&&$login['expires']<=$now+900;
}
function lotDevFormPost(array $server,array $post,array $session):bool{
    return lotDevFormOrigin($server)&&($server['REQUEST_METHOD']??null)==='POST'
        &&($server['HTTP_ORIGIN']??null)==='https://pay-dev.prisma.cat'
        &&is_string($session['migration_read_csrf']??null)&&is_string($post['token']??null)
        &&hash_equals($session['migration_read_csrf'],$post['token'])
        &&(($post['action']??null)==='login'||($post['action']??null)==='logout');
}
function lotDevFormPassword(array $c,array $post):bool{
    if(!is_string($post['operator']??null)||!is_string($post['password']??null)
        ||strlen($post['operator'])>256||strlen($post['password'])<20||strlen($post['password'])>72
        ||!is_string($c['password_hash']??null)||$c['password_hash']==='')return false;
    $valid=password_verify($post['password'],$c['password_hash']);
    return $valid&&hash_equals($c['user'],$post['operator']);
}
function lotDevFormEscape(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function lotDevFormRoute(array $c):void{
    lotAssert(lotDevFormConfig($c)&&lotDevFormOrigin($_SERVER),'DEV_READ_ONLY');
    $method=$_SERVER['REQUEST_METHOD']??'';
    lotAssert(in_array($method,['GET','POST'],true),'METHOD');
    session_name('__Host-PrismaMigrationRead');
    lotAssert(session_start(['use_strict_mode'=>1,'use_only_cookies'=>1,'cookie_secure'=>1,
        'cookie_httponly'=>1,'cookie_samesite'=>'Strict','cookie_path'=>'/','cookie_domain'=>'']),'SESSION');
    $_SESSION['migration_read_csrf']??=bin2hex(random_bytes(32));
    $error='';
    if($method==='POST'){
        lotAssert(lotDevFormPost($_SERVER,$_POST,$_SESSION),'FORM_POST');
        if($_POST['action']==='logout'){
            $_SESSION=[];
            lotAssert(session_regenerate_id(true),'SESSION');
            session_write_close();
            header('Location: ./migracio.php',true,303);return;
        }
        // Per-session cooldown, in addition to the existing long operator secret.
        $now=time();
        if(($now<($_SESSION['migration_read_retry_at']??0))){
            $error='Espera uns segons abans de tornar-ho a provar.';
            http_response_code(429);
        }elseif(lotDevFormPassword($c,$_POST)){
            $_SESSION=[];
            lotAssert(session_regenerate_id(true),'SESSION');
            $_SESSION['migration_read_login']=['user'=>$c['user'],'binding'=>$c['form_binding'],'expires'=>$now+900];
            $_SESSION['migration_read_csrf']=bin2hex(random_bytes(32));
            session_write_close();
            header('Location: ./migracio.php',true,303);return;
        }else{
            unset($_SESSION['migration_read_login']);
            $attempts=(int)($_SESSION['migration_read_attempts']??0)+1;
            $_SESSION['migration_read_attempts']=$attempts;
            if($attempts>=5){$_SESSION['migration_read_retry_at']=$now+30;$_SESSION['migration_read_attempts']=0;}
            usleep(300000);
            $error='Usuari o clau incorrectes.';
            http_response_code(401);
            error_log('MIGRATION_DEV_FORM_AUTH_REJECTED');
        }
    }
    $authenticated=lotDevFormAuthorized($c,$_SERVER,$_SESSION,time());
    if(!$authenticated&&$method==='GET')unset($_SESSION['migration_read_login']);
    $csrf=(string)$_SESSION['migration_read_csrf'];
    $session=$authenticated?$_SESSION:[];
    session_write_close();
    $checks=[];
    if($authenticated){
        require_once __DIR__.'/connection-check.php';
        $checks=lotDevConnectionCheck($c,$_SERVER,$session);
    }
    ?>
<!doctype html><html lang="ca"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Migració · DEV</title><style>
body{font:16px/1.5 system-ui;background:#f2f6fa;color:#183047;margin:5vh auto;padding:0 1rem;max-width:60rem}
section,form{padding:1.2rem;background:white;border-radius:12px;margin:1rem 0} label{display:block;margin:.7rem 0} input,button{font:inherit;padding:.6rem;border:1px solid #264a69;border-radius:6px}button{color:white;background:#154562;cursor:pointer}td,th{padding:.5rem;text-align:left;border-bottom:1px solid #dde5ea}
</style><main><h1>Migració · PAY-DEV</h1><p>Mode transitori · Només lectura</p>
<?php if(!$authenticated): ?>
<form method="post" action="./migracio.php">
<h2>Accés privat</h2>
<?php if($error!==''):?><p role="alert"><?=lotDevFormEscape($error)?></p><?php endif;?>
<input type="hidden" name="action" value="login">
<input type="hidden" name="token" value="<?=lotDevFormEscape($csrf)?>">
<label>Usuari <input name="operator" autocomplete="username" required maxlength="256"></label>
<label>Clau del panell <input name="password" type="password" autocomplete="current-password" required maxlength="72"></label>
<button type="submit">Entra</button></form>
<?php else: ?>
<section><h2>Connexions · comprovació només lectura</h2>
<table><tr><th>Base de dades</th><th>Connexió del migrador</th><th>Control general PAY (independent)</th></tr>
<?php foreach($checks as $schema=>$check): ?>
<tr><td><?=lotDevFormEscape($schema)?></td><td><?=lotDevFormEscape($check['read'])?></td><td><?=lotDevFormEscape($check['policy']??'—')?></td></tr>
<?php endforeach;?>
</table>
<?php $web=$checks['web_dev']['migration']??['status'=>'NO_VERIFICAT','ok'=>0,'checked'=>0,'total'=>0,'failed'=>[]]; ?>
<h3>Permisos del migrador WEB DEV (compte existent)</h3>
<p><strong><?=lotDevFormEscape($web['status'])?></strong> · <?=$web['ok']?> / <?=$web['total']?> comprovacions conformes (<?=$web['checked']?> verificades).</p>
<p>El control general PAY exigeix el seu perfil lector. El migrador DEV utilitza el compte WEB existent amb un àmbit propi; no es canvia ni es qualifica el control general.</p>
<?php if($web['failed']): ?>
<table><tr><th>Taula</th><th>Operació comprovada</th><th>Resultat</th></tr>
<?php foreach($web['failed'] as $failure): ?>
<tr><td><?=lotDevFormEscape($failure['table'])?></td><td><?=lotDevFormEscape($failure['operation'])?></td><td><?=lotDevFormEscape($failure['reason'])?></td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<p>Només EXPLAIN natiu de consultes del catàleg privat. No s'ha executat cap INSERT ni UPDATE; no és una autorització de lots ni una certificació de tots els registres.</p>
<?php
// The optional private report must never block the already validated login/checks.
if(is_file(__DIR__.'/analysis-view.php')&&is_file(__DIR__.'/analysis-core.php')){
    ob_start();
    try{require_once __DIR__.'/analysis-view.php';lotLiveAnalysisView();echo ob_get_clean();}
    catch(Throwable){ob_end_clean();echo '<p>Informe d’anàlisi no disponible. Es conserva el diagnòstic de connexions.</p>';}
}
?>
<h3>Pla de lots i durada</h3>
<?php
$engine=$c['config']??[];
$prepared=is_string($engine['sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$engine['sha256'])===1
    &&is_string($engine['plan']??null)&&is_file($engine['plan'])&&is_readable($engine['plan'])
    &&is_array($engine['servers']??null)
    &&count(array_filter(array_intersect_key($engine['servers'],array_flip(['sif_dev','web_dev','gestio_dev'])),fn($pin)=>is_string($pin)&&$pin!==''))===3;
?>
<p><?=$prepared?'Pla i pins configurats; pendent de verificar el contingut i mesurar els lots.':'Pendent del pla privat actualitzat, la seva empremta i els pins dels tres servidors. Encara no es pot calcular una durada fiable.'?></p>
<p>Aplicació bloquejada en aquest formulari només lectura. No s'executen lots, crons ni migracions en actualitzar la pàgina.</p>
<a href="./migracio.php">Actualitza la comprovació</a>
</section>
<form method="post" action="./migracio.php">
<input type="hidden" name="action" value="logout"><input type="hidden" name="token" value="<?=lotDevFormEscape($csrf)?>">
<button type="submit">Tanca la sessió</button></form>
<?php endif; ?>
</main></html>
<?php
}

