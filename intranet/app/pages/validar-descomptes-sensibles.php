<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
require_once dirname(__DIR__, 2).'/app/UC020bSecretaryEvidenceGate.php';
try {
    UC020bSecretaryEvidenceGate::assertEnabled();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    UC020bSecretaryEvidenceGate::pageActor((bool)($configOk??false));
    $canWrite = false;
    try {
        UC020bSecretaryEvidenceGate::actor((bool)($configOk??false), 'resolve');
        $canWrite = true;
    } catch (RuntimeException $denied) {
        if ($denied->getCode() !== 403) throw $denied;
    }
    if(!is_string($_SESSION['csrf_uc020b_evidence']??null)
        || preg_match('/^[a-f0-9]{64}$/D',$_SESSION['csrf_uc020b_evidence'])!==1) {
        $_SESSION['csrf_uc020b_evidence']=bin2hex(random_bytes(32));
    }
    $csrf=$_SESSION['csrf_uc020b_evidence'];
} catch(Throwable $e) {
    $code=(int)$e->getCode();
    $code=in_array($code,[401,403,405,503],true)?$code:503;
    http_response_code($code);
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    echo 'La revisio documental no esta disponible.';
    return;
}
$nonce=base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Revisió documental restringida · PrisMa</title>
<style nonce="<?= htmlspecialchars($nonce,ENT_QUOTES,'UTF-8') ?>">
body{font:16px/1.5 system-ui,sans-serif;max-width:740px;margin:2rem auto;padding:0 1rem;color:#242424}
fieldset{border:1px solid #bbb;border-radius:8px;margin:1.5rem 0;padding:1rem}label{display:block;margin:.75rem 0}
input,select,button{font:inherit;max-width:100%}input[type=text],input[type=password]{width:100%;padding:.6rem;box-sizing:border-box}
button{padding:.6rem 1rem;cursor:pointer}button:disabled{opacity:.5;cursor:default}
output{display:block;white-space:pre-wrap;background:#f4f4f4;border-radius:6px;padding:1rem;min-height:2rem}
small{color:#555}
</style><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag($nonce); ?>
</head>
<body data-uc020b-can-write="<?= $canWrite ? '1' : '0' ?>">
<h1>Revisió documental restringida</h1>
<p><a href="/alumnes/validar-descomptes/">Tornar a Validació de descomptes</a></p>
<?php if (!$canWrite): ?><p>Tens permís de consulta; les modificacions requereixen permís d’edició de l’apartat.</p><?php endif; ?>
<p>Només expedients ja registrats al SIF. No s'hi aproven imports ni es genera cap cobrament.</p>
<form id="evidence" autocomplete="off">
<input type="hidden" name="csrfToken" value="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>">
<fieldset<?= $canWrite ? '' : ' hidden disabled' ?>><legend>Sol·licitar expedient sensible pendent</legend>
<p><small>Només per a una operació comercial que ja existeix al SIF i per a la qual tens una concessió explícita. No aprova cap preu.</small></p>
<label for="operationUuid">UUID d’operació comercial SIF</label>
<input id="operationUuid" type="text" maxlength="36" spellcheck="false" autocomplete="off">
<label for="subjectParty">Clau del beneficiari ja declarat a SIF</label>
<input id="subjectParty" type="text" maxlength="100" autocomplete="off">
<label for="documentaryType">Categoria documental a sol·licitar</label>
<select id="documentaryType"><option value="5">Categoria documental 5</option><option value="6">Categoria documental 6</option><option value="7">Categoria documental 7</option><option value="8">Categoria documental 8</option></select>
<p><button id="requestCase" type="button">Crear sol·licitud pendent</button></p>
</fieldset>
<fieldset><legend>Expedient</legend>
<label for="validation">UUID de validació</label>
<input id="validation" name="uuid_validation" type="text" inputmode="text" spellcheck="false" maxlength="36" required placeholder="xxxxxxxx-xxxx-4xxx-8xxx-xxxxxxxxxxxx">
<p><button id="preview" type="button">Comprovar evidència</button> <button id="download" type="button" disabled>Descarregar per revisar</button></p></fieldset>
<fieldset<?= $canWrite ? '' : ' hidden disabled' ?>><legend>Adjuntar prova privada (només si tens permís)</legend>
<label for="proof">Document PDF, JPEG o PNG (màxim 2 MiB)</label>
<input id="proof" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
<p><button id="submit" type="button">Enviar a custòdia privada</button></p></fieldset>
<fieldset<?= $canWrite ? '' : ' hidden disabled' ?>><legend>Decisió manual</legend>
<p><small>Primer has de consultar la prova. La decisió es vincula al hash de la versió revisada.</small></p>
<label for="decision">Decisió</label>
<select id="decision"><option value="APPROVED">Aprovar document</option><option value="REJECTED">Denegar document</option></select>
<label><input id="reviewed" type="checkbox" disabled> Confirmo que he revisat el document descarregat.</label>
<p><button id="resolve" type="button" disabled>Registrar decisió</button></p></fieldset>
<fieldset id="uc020bProjectionPanel"<?= $canWrite ? '' : ' hidden disabled' ?>><legend>Projecció comercial després de la revisió documental</legend>
<p><small>Cal un expedient documental resolt i permisos concedits per la responsable. Cap acció d'aquesta pantalla emet factura, cobra o envia correus.</small></p>
<label for="uc020bProjectionRequestId">Identificador estable de petició de preu</label>
<input id="uc020bProjectionRequestId" type="text" maxlength="120" spellcheck="false" autocomplete="off" placeholder="Automàtic en consultar; o el mateix ID de la recuperació">
<p><small>Conserva l'identificador en el registre restringit. Després d'un resultat incert, reutilitza'l; mai creïs una altra matrícula ni una segona petició amb un ID diferent.</small></p>
<p>Si la revisió ha aprovat el descompte, prepara primer l’import aprovat. Si l’ha denegat, consulta directament la nova tarifa.</p>
<p><button id="uc020bProjectionBind" type="button" disabled>Preparar import aprovat</button> <button id="uc020bProjectionInspect" type="button" disabled>Consultar tarifa autoritativa</button></p>
<output id="uc020bProjectionOffer" aria-live="polite">Sense oferta vigent per aplicar.</output>
<p><button id="uc020bProjectionPrepare" type="button" disabled>Preparar resultat de la validació</button></p>
<p>La validació aplica la tarifa corresponent i després es comunica el resultat a l’alumne. No cal una nova acceptació del preu.</p>
<p><button id="uc020bProjectionComplete" type="button" disabled>Aplicar resultat de la validació</button></p>
<p><button id="uc020bProjectionReconcile" type="button" disabled>Recuperar commit incert amb el mateix ID</button>
<button id="uc020bProjectionRetry" type="button" disabled>Reintentar l'operació pendent amb el mateix ID</button></p>
<p><button id="uc020bProjectionNotify" type="button" disabled>Reconciliar notificació neutra després de DONE</button></p>
<output id="uc020bProjectionStatus" role="status" aria-live="polite">Circuit de preu no iniciat.</output>
</fieldset>
</form>
<h2>Estat</h2><output id="status" role="status" aria-live="polite">Sense cap operació.</output>
<script nonce="<?= htmlspecialchars($nonce,ENT_QUOTES,'UTF-8') ?>">
(() => {
  'use strict';
  const form = document.getElementById('evidence');
  const canWrite = document.body.getAttribute('data-uc020b-can-write') === '1';
  const uuid = document.getElementById('validation');
  const output = document.getElementById('status');
  const button = document.getElementById('resolve');
  const fileInput = document.getElementById('proof');
  const opUuid = document.getElementById('operationUuid');
  const subjectParty = document.getElementById('subjectParty');
  const documentaryType = document.getElementById('documentaryType');
  const requestButton = document.getElementById('requestCase');
  let intakeRequestId = null;

  const download = document.getElementById('download');
  const reviewed = document.getElementById('reviewed');
  let downloadedHash = null;
  let previewHash = null;
  let previewUuid = null;
  let resolveRequestId = null;
  let resolveIntent = null;
  let submitRequestId = null;
  let busy = false;
  const csrf = form.elements.csrfToken.value;
  const setStatus = (message) => { output.textContent = message; };
  const clearEvidence = () => { previewHash = null;previewUuid = null;downloadedHash = null;submitRequestId = null;button.disabled = true;download.disabled = true;reviewed.checked = false;reviewed.disabled = true; };
  const reset = () => { clearEvidence();resolveRequestId = null;resolveIntent = null; };
  uuid.addEventListener('input',()=>{
    if(resolveRequestId!==null){clearEvidence();setStatus('La decisió anterior és incerta; reconcilia el mateix expedient abans de canviar-lo.');}
    else reset();
  });
  for (const control of [opUuid,subjectParty,documentaryType]) {
    control.addEventListener('input',()=>{intakeRequestId=null;});
    control.addEventListener('change',()=>{intakeRequestId=null;});
  }

  fileInput.addEventListener('change',clearEvidence);
  document.getElementById('decision').addEventListener('change',()=>{reviewed.checked=false;button.disabled=true;});
  async function call(data, binary = false) {
    const payload = new FormData();
    payload.append('csrfToken',csrf);
    payload.append('uuid_validation',uuid.value.trim().toLowerCase());
    for(const [k,v] of Object.entries(data)) payload.append(k,v);
    const res = await fetch('ajax/alumnes/manageSensitiveDiscountEvidence.php', {
      method:'POST',credentials:'same-origin',headers:{'Accept':'application/json'},body:payload,redirect:'error',cache:'no-store'
    });
    if(binary) {
      if(!res.ok) throw new Error('La descàrrega privada no ha estat autoritzada.');
      const mime = String(res.headers.get('Content-Type') || '').split(';')[0].trim();
      const ext = {'application/pdf':'pdf','image/jpeg':'jpg','image/png':'png'}[mime];
      const hash = res.headers.get('X-UC020B-Content-SHA256');
      const buf = await res.arrayBuffer();
      if(!ext || buf.byteLength < 1 || buf.byteLength > 2097152 || !hash || hash !== previewHash) {
        throw new Error('La versió de la prova ha canviat. Torna a consultar-la.');
      }
      const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', buf));
      const computed = [...digest].map(v=>v.toString(16).padStart(2,'0')).join('');
      if(computed !== hash)throw new Error('El document no ha superat la verificació SHA-256.');
      const url = URL.createObjectURL(new Blob([buf], {type:mime}));
      const a = document.createElement('a');a.href = url;a.download = 'justificant-uc020b.'+ext;
      document.body.appendChild(a);a.click();a.remove();
      setTimeout(()=>URL.revokeObjectURL(url),30000);
      return {content_hash:hash};
    }
    let result;
    try { result = await res.json(); } catch (_) { throw new Error('Resposta no verificable.'); }
    if(!res.ok || result.ok !== true) throw new Error(res.status === 409 ? 'Cal revisar l’expedient i repetir amb la mateixa identificació.' : 'Operació no disponible o no autoritzada.');
    return result;
  }
  async function createCase() {
    if(!canWrite||busy)return;
    if(resolveRequestId!==null){
      setStatus('Hi ha una decisió pendent de reconciliar. No obris un altre expedient en aquesta sessió.');
      return;
    }
    busy=true;requestButton.disabled=true;
    try {
      if(!intakeRequestId)intakeRequestId=crypto.randomUUID();
      const p=new FormData();
      p.append('csrfToken',csrf);
      p.append('uuid_operation',opUuid.value.trim().toLowerCase());
      p.append('subject_party_key',subjectParty.value.trim());
      p.append('discount_type',documentaryType.value);
      p.append('request_id',intakeRequestId);
      const res=await fetch('ajax/alumnes/requestSensitiveDiscountCase.php',{
        method:'POST',credentials:'same-origin',body:p,redirect:'error',cache:'no-store',
        headers:{'Accept':'application/json'}
      });
      let reply;
      try{reply=await res.json();}catch(_){throw new Error('La resposta de SIF no és verificable.');}
      if(!res.ok||reply.ok!==true||!reply.result||reply.result.status!=='PENDING'
         ||typeof reply.result.uuid_validation!=='string'
         ||!/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(reply.result.uuid_validation)
         ||typeof reply.result.idempotency_reused!=='boolean'
         ||reply.result.payment_enabled!==false||reply.result.commercial_applied!==false) {
        throw new Error(res.status===409?'Conflicte de sol·licitud: revisa l’operació al SIF.':'No s’ha autoritzat la creació de l’expedient.');
      }
      reset();
      uuid.value=String(reply.result.uuid_validation);
      setStatus('Sol·licitud pendent registrada. UUID: '+uuid.value+'. Falta verificar la prova; cap cobrament està habilitat.');
    }catch(error) {
      setStatus(error instanceof Error?error.message:'Sol·licitud no confirmada.');
    }finally{busy=false;requestButton.disabled=false;}
  }
  async function run(action) {
    if(busy)return;
    if(!canWrite && !['preview','download'].includes(action)) return;
    busy=true;
    document.getElementById('preview').disabled=true;
    document.getElementById('submit').disabled=true;
    download.disabled=true;
    button.disabled=true;
    try {
      if(action==='preview') {
        // Preview may be repeated after uncertain POST. Preserve the original
        // decision request id; otherwise a retry could create a second case decision.
        clearEvidence();const r=await call({action:'preview'});
        previewHash=r.content_hash;previewUuid=r.uuid_validation;downloadedHash=null;reviewed.checked=false;reviewed.disabled=true;
        setStatus('Prova revisable: '+r.mime_type+'; mida '+r.size_bytes+' bytes. Hash SHA-256: '+r.content_hash);
      } else if(action==='download') {
        if(!previewHash||previewUuid!==uuid.value.trim().toLowerCase())throw new Error('Consulta el document abans de descarregar.');
        const r=await call({action:'download'},true);
        downloadedHash=r.content_hash;reviewed.disabled=false;reviewed.checked=false;
        setStatus('Document descarregat i verificat. Obre’l i revisa’l abans de confirmar la decisió.');
      } else if(action==='submit') {
        if(resolveRequestId!==null)throw new Error('Hi ha una decisió pendent de reconciliar. No enviïs una altra prova.');
        const f=fileInput.files?.[0];
        if(!f || f.size<1 || f.size>2097152) throw new Error('Selecciona un document vàlid de màxim 2 MiB.');
        if(!submitRequestId)submitRequestId=crypto.randomUUID();
        const dataUrl=await new Promise((ok,fail)=>{const reader=new FileReader();reader.onload=()=>ok(reader.result);reader.onerror=()=>fail(new Error('No es pot llegir el document.'));reader.readAsDataURL(f);});
        const encoded=String(dataUrl).split(',')[1];
        if(!encoded)throw new Error('El document no es pot codificar.');
        const r=await call({action:'submit',request_id:submitRequestId,content_base64:encoded});
        reset();setStatus('Document rebut per custòdia. Estat '+r.storage_status+'. Cal tornar a consultar la prova abans de decidir.');
      } else if(action==='resolve') {
        if(!previewHash || previewUuid!==uuid.value.trim().toLowerCase() || downloadedHash!==previewHash || !reviewed.checked) throw new Error('Descarrega i revisa la versió actual abans de decidir.');
        const chosenDecision=document.getElementById('decision').value;
        const intent=uuid.value.trim().toLowerCase()+'|'+previewHash+'|'+chosenDecision;
        if(resolveRequestId!==null && resolveIntent!==intent) {
          throw new Error('La decisió anterior requereix conciliació. No enviïs una decisió diferent.');
        }
        if(resolveRequestId===null){resolveRequestId=crypto.randomUUID();resolveIntent=intent;}
        const r=await call({action:'resolve',request_id:resolveRequestId,content_hash:previewHash,decision:chosenDecision});
        setStatus('Decisió registrada: '+r.status+'. Projecció comercial: '+r.projection_status+'. No s\'ha habilitat cap cobrament.');
        reset();
      }
    }catch(err){setStatus(err instanceof Error?err.message:'Operació no confirmada.');}
    finally{busy=false;document.getElementById('preview').disabled=false;document.getElementById('submit').disabled=false;download.disabled=!previewHash||previewUuid!==uuid.value.trim().toLowerCase();button.disabled=!previewHash||previewUuid!==uuid.value.trim().toLowerCase()||downloadedHash!==previewHash||!reviewed.checked;}
  }
  requestButton.addEventListener('click',()=>{void createCase();});
  document.getElementById('preview').addEventListener('click',()=>{void run('preview');});
  document.getElementById('submit').addEventListener('click',()=>{void run('submit');});
  download.addEventListener('click',()=>{void run('download');});
  reviewed.addEventListener('change',()=>{button.disabled = busy||!previewHash||downloadedHash!==previewHash||!reviewed.checked;});
  button.addEventListener('click',()=>{void run('resolve');});
})();
</script>
<script nonce="<?= htmlspecialchars($nonce,ENT_QUOTES,'UTF-8') ?>" src="/js/uc020b-price-projection.js"></script>
</body></html>

