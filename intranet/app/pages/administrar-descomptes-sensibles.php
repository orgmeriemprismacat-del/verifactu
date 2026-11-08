<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

try {
    require_once dirname(__DIR__, 2).'/app/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    if(getenv('SIF_ENV')!=='development'
        || getenv('SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED')!=='1'
        || getenv('SIF_UC116_GRANT_ADMIN_ENABLED')!=='1') {
        throw new RuntimeException('UC020b grant administration unavailable.',503);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/SifAuthenticatedActor.php';
    if(!($configOk??false) || session_status()!==PHP_SESSION_ACTIVE
        || !is_string($_SESSION['usuari']??null)
        || strlen($_SESSION['usuari'])>65536) {
        throw new RuntimeException('UC020b owner session not verified.',401);
    }
    $user=@unserialize($_SESSION['usuari'],[
        'allowed_classes'=>[Usuari::class,Text::class],
        'max_depth'=>64,
    ]);
    [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
    $roles=array_values(array_unique(array_map(
        static fn(mixed $role):string=>strtoupper(trim((string)$role)),$roles
    )));
    $requiredActor=(string)(getenv('SIF_UC116_GRANT_ADMIN_ACTOR')?:'');
    $requiredRole=(string)(getenv('SIF_UC020B_GRANT_ADMIN_ROLE')?:'');
    if($requiredActor===''||$requiredRole===''
        ||!hash_equals($requiredActor,$actor)
        ||!in_array($requiredRole,$roles,true)) {
        throw new RuntimeException('UC020b owner permissions missing.',403);
    }
    if(!is_string($_SESSION['csrf_uc020b_evidence']??null)
        ||preg_match('/^[a-f0-9]{64}$/D',$_SESSION['csrf_uc020b_evidence'])!==1) {
        $_SESSION['csrf_uc020b_evidence']=bin2hex(random_bytes(32));
    }
    $csrf=$_SESSION['csrf_uc020b_evidence'];
} catch(Throwable $e) {
    http_response_code(in_array((int)$e->getCode(),[401,403,503],true)?(int)$e->getCode():503);
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    echo 'La gestió de permisos documentals no està disponible.';
    return;
}
$nonce=base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Permisos de validació documental · PrisMa</title>
<style nonce="<?= htmlspecialchars($nonce,ENT_QUOTES,'UTF-8') ?>">
body{font:16px/1.5 system-ui,sans-serif;max-width:720px;margin:2rem auto;padding:0 1rem;color:#242424}
fieldset{border:1px solid #bbb;border-radius:8px;padding:1rem;margin:1.5rem 0}
label{display:block;margin:.75rem 0}
input,select,button{font:inherit;padding:.55rem;max-width:100%}
input[type=text],input[type=number]{width:100%;box-sizing:border-box}
button{cursor:pointer}
button:disabled{opacity:.5;cursor:default}
output{display:block;min-height:2rem;background:#f4f4f4;padding:.8rem;border-radius:6px;white-space:pre-wrap}
small{color:#555}
</style>
</head>
<body>
<h1>Permisos de revisió documental</h1>
<p>Només per a l'administració autoritzada. Els permisos són individuals,
revocables i vinculats a un únic expedient. No s'autoritza cap cobrament.</p>
<form id="owner" autocomplete="off">
<input type="hidden" name="csrfToken" value="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>">
<fieldset>
<legend>Localitzar la matrícula documental</legend>
<p><button type="button" id="listPending">Mostra les últimes sol·licituds pendents amb document rebut</button></p>
<output id="pendingStatus" aria-live="polite">Només expedients amb document en custòdia.</output>
<ul id="pendingCases"></ul>
<label for="idInsc">Identificador de matrícula WEB</label>
<input id="idInsc" type="number" min="1" max="2147483647" step="1" required>
<button type="button" id="lookup">Localitzar expedient</button>
<label for="caseId">UUID de l'expedient</label>
<input id="caseId" type="text" readonly maxlength="36" spellcheck="false">
<output id="lookupStatus" aria-live="polite">Introdueix el número de matrícula.</output>
</fieldset>
<fieldset>
<legend>Concedir o revocar l'accés per persona</legend>
<p><small>Cal que el document ja estigui desat en custòdia i que el rol consti
a la política privada del SIF. El rol, per si sol, no dona accés a cap expedient.</small></p>
<label for="targetActor">Usuari de Secretaria autoritzat</label>
<input id="targetActor" type="text" maxlength="100" required autocomplete="off" spellcheck="false">
<label for="targetRole">Rol tècnic corresponent</label>
<input id="targetRole" type="text" maxlength="64" required autocomplete="off" spellcheck="false">
<label for="accessAction">Acció</label>
<select id="accessAction">
<option value="READ_EVIDENCE">Consultar i descarregar document</option>
<option value="DECIDE_DISCOUNT">Aprovar o denegar document</option>
<option value="SUBMIT_EVIDENCE">Revocar accés de pujada WEB (només revocació)</option>
<optgroup label="Projecció de preu després de la revisió">
<option value="PROJECTION:inspect">Consultar l'estat de projecció</option>
<option value="PROJECTION:bind-approved-amount">Vincular l'import aprovat</option>
<option value="PROJECTION:prepare">Preparar el preu final</option>
<option value="PROJECTION:acknowledge">Confirmar el rebut de projecció</option>
<option value="PROJECTION:complete">Completar la projecció</option>
<option value="PROJECTION:reconcile">Reconciliar un resultat incert</option>
<option value="PROJECTION:reconcile-notification">Reconciliar la notificació</option>
</optgroup>
</select>
<p><small>Les accions de preu només es poden concedir després de la revisió
aprovada o denegada, i únicament si la política de projecció de PAY
ja n'ha autoritzat el codi i el rol específic. No habiliten pagament per si soles.</small></p>
<label for="duration">Caducitat en hores (1–720)</label>
<input id="duration" type="number" min="1" max="720" step="1" value="24" required>
<button type="button" id="grant" disabled>Concedir accés</button>
<button type="button" id="revoke" disabled>Revocar accés</button>
<output id="grantStatus" role="status" aria-live="polite">Cap permís modificat.</output>
</fieldset>
</form>
<p>Per fer la revisió, obre la <a href="validar-descomptes-sensibles.php">pantalla de Secretaria</a>
després de configurar els rols corresponents i comprovar l'expedient.</p>
<script nonce="<?= htmlspecialchars($nonce,ENT_QUOTES,'UTF-8') ?>">
(() => {
    'use strict';
    const form=document.getElementById('owner');
    const token=form.elements.csrfToken.value;
    const idInput=document.getElementById('idInsc');
    const caseInput=document.getElementById('caseId');
    const lookupButton=document.getElementById('lookup');
    const listPendingButton=document.getElementById('listPending');
    const pendingStatus=document.getElementById('pendingStatus');
    const pendingCases=document.getElementById('pendingCases');
    const grantButton=document.getElementById('grant');
    const revokeButton=document.getElementById('revoke');
    const lookupOutput=document.getElementById('lookupStatus');
    const grantOutput=document.getElementById('grantStatus');
    let busy=false;
    let selectedCase=null;
    const idPattern=/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
    const clearSelection=()=>{
        selectedCase=null;caseInput.value='';
        grantButton.disabled=true;revokeButton.disabled=true;
        lookupOutput.textContent='Torna a localitzar l’expedient abans de modificar permisos.';
    };
    idInput.addEventListener('input',clearSelection);
    async function request(payload) {
        const body=new FormData();
        body.append('csrfToken',token);
        for(const [key,value] of Object.entries(payload))body.append(key,String(value));
        const response=await fetch('ajax/alumnes/manageSensitiveDiscountGrants.php',{
            method:'POST',credentials:'same-origin',redirect:'error',cache:'no-store',
            headers:{'Accept':'application/json'},body,
        });
        let data;
        try{data=await response.json();}
        catch{throw new Error('La resposta de PAY no és verificable.');}
        if(!response.ok || data.ok!==true || !data.result) {
            throw new Error('L’operació no està disponible o no està autoritzada.');
        }
        return data.result;
    }
    listPendingButton.addEventListener('click',async()=>{
        if(busy)return;
        busy=true;listPendingButton.disabled=true;
        pendingCases.replaceChildren();
        pendingStatus.textContent='Consultant expedients pendents...';
        try {
            const result=await request({action:'list'});
            if(!Array.isArray(result.entries)||result.entries.length>30
                ||typeof result.has_more!=='boolean') {
                throw new Error('La llista no és verificable.');
            }
            for(const item of result.entries) {
                if(!Number.isSafeInteger(item.id_insc)||item.id_insc<1
                    ||item.id_insc>2147483647||!idPattern.test(item.uuid_validation)) {
                    throw new Error('Identificació d’expedient no verificable.');
                }
                const li=document.createElement('li');
                const btn=document.createElement('button');
                btn.type='button';
                btn.textContent='Matrícula '+item.id_insc;
                btn.addEventListener('click',()=>{
                    idInput.value=String(item.id_insc);
                    clearSelection();
                    lookupButton.click();
                });
                li.append(btn);pendingCases.append(li);
            }
            pendingStatus.textContent=result.entries.length===0
                ? 'No hi ha expedients pendents amb document en custòdia.'
                : 'Selecciona una matrícula per gestionar els permisos. '
                    +(result.has_more?'Es mostren només les últimes 30.':'');
        }catch(err){
            pendingStatus.textContent=err instanceof Error?err.message:'No es pot consultar la llista.';
            pendingCases.replaceChildren();
        }finally{busy=false;listPendingButton.disabled=false;}
    });
    lookupButton.addEventListener('click',async()=>{
        if(busy)return;
        busy=true;lookupButton.disabled=true;clearSelection();
        try{
            const value=Number(idInput.value);
            if(!Number.isSafeInteger(value)||value<1||value>2147483647){
                throw new Error('Introdueix una matrícula vàlida.');
            }
            const result=await request({action:'lookup',id_insc:value});
            if(!idPattern.test(result.uuid_validation)
                ||!idPattern.test(result.uuid_operation)
                ||!['PENDING','APPROVED','REJECTED'].includes(result.status)
                ||typeof result.evidence_ready!=='boolean'){
                throw new Error('La resposta d’expedient no és coherent.');
            }
            selectedCase=result.uuid_validation;
            caseInput.value=selectedCase;
            // A completed review can still need projection grants, even after
            // mandatory evidence deletion. PAY validates each action's status.
            grantButton.disabled=document.getElementById('accessAction').value==='SUBMIT_EVIDENCE';
            revokeButton.disabled=false;
            lookupOutput.textContent='Expedient '+result.status+'. Document en custòdia: '
                +(result.evidence_ready?'sí':'no')+'.';
        }catch(err){
            lookupOutput.textContent=err instanceof Error?err.message:'No s’ha localitzat l’expedient.';
        }finally{busy=false;lookupButton.disabled=false;}
    });
    async function modify(action) {
        if(busy || !selectedCase || !idPattern.test(selectedCase))return;
        busy=true;grantButton.disabled=true;revokeButton.disabled=true;
        try{
            const actor=document.getElementById('targetActor').value.trim();
            const role=document.getElementById('targetRole').value.trim().toUpperCase();
            const hours=Number(document.getElementById('duration').value);
            const access=document.getElementById('accessAction').value;
            if(!/^[A-Za-z0-9@._:-]{1,100}$/.test(actor)
                || !/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/.test(role)
                || !Number.isInteger(hours)||hours<1||hours>720
                || !['READ_EVIDENCE','DECIDE_DISCOUNT',
                    'PROJECTION:inspect','PROJECTION:bind-approved-amount',
                    'PROJECTION:prepare','PROJECTION:acknowledge',
                    'PROJECTION:complete','PROJECTION:reconcile',
                    'PROJECTION:reconcile-notification',
                    'SUBMIT_EVIDENCE'].includes(access)
                || (access==='SUBMIT_EVIDENCE'&&action!=='revoke')){
                throw new Error('Revisa usuari, rol, acció i caducitat.');
            }
            if(action==='revoke'
                && !window.confirm('Revocar el permís seleccionat per a aquest expedient?'))return;
            const result=await request({
                action,uuid_validation:selectedCase,actor_target:actor,
                role_target:role,access_action:access,hours,
            });
            if(typeof result.applied!=='boolean'||typeof result.revoked!=='boolean'
                ||typeof result.allowed!=='boolean'
                ||typeof result.already_granted!=='boolean'){
                throw new Error('La confirmació del canvi de permisos no és verificable.');
            }
            grantOutput.textContent=result.applied
                ? (result.revoked?'Accés revocat.':'Accés concedit.')
                : 'No s’ha modificat el permís. Revisa l’estat.';
        }catch(err){
            grantOutput.textContent=err instanceof Error?err.message:'Estat de permís incert.';
        }finally{
            busy=false;
            // A new lookup is required after a state change.
            clearSelection();
        }
    }
    document.getElementById('accessAction').addEventListener('change',()=>{
        if(selectedCase!==null){
            grantButton.disabled=document.getElementById('accessAction').value==='SUBMIT_EVIDENCE';
        }
    });
    grantButton.addEventListener('click',()=>{void modify('grant');});
    revokeButton.addEventListener('click',()=>{void modify('revoke');});
})();
</script>
</body>
</html>
