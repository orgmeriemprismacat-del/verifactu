'use strict';
import { readDocumentReceipt, storageKey } from './uc116-capability-store.js';
import { parseReissuedUc107Url } from './uc116-reissued-link.js';
const byId=id=>document.getElementById(id);
const out=byId('uc116-status');
const amount=byId('uc116-amount');
const terms=byId('uc116-terms');
const accept=byId('uc116-accept');
const previewButton=byId('uc116-preview');
let token=null,secret='',quote=null,busy=false;
function say(message,problem=false) {
    out.textContent=message;out.classList.toggle('error',problem);
}
function uuid() {
    if (typeof globalThis.crypto?.randomUUID !== 'function') throw new Error('UC116_SECURE_BROWSER_REQUIRED');
    return crypto.randomUUID();
}
async function api(action,requestId=null) {
    const payload=new URLSearchParams({action,receipt_token:token,request_token:secret});
    if(action==='accept') {
        payload.set('request_id',requestId);
        payload.set('confirmed_amount',quote.target_amount);
    }
    const response=await fetch('/ajax/uc116-acceptar-oferta.php',{
        method:'POST',credentials:'same-origin',redirect:'error',cache:'no-store',
        headers:{'Accept':'application/json','Content-Type':'application/x-www-form-urlencoded;charset=UTF-8',
            'X-Requested-With':'XMLHttpRequest'}, body:payload
    });
    const result=await response.json().catch(()=>null);
    if(!response.ok||result?.ok!==true||!result.result)throw new Error('UC116_OFFER_REVIEW_REQUIRED');
    return result.result;
}
async function preview() {
    if(busy) return;busy=true;accept.disabled=true;previewButton.disabled=true;
    try {
        say('Comprovant la matrícula i el preu vigent...');
        const result=await api('preview');
        quote=result;
        if(result.state==='ACCEPTED') {
            say('L’oferta ja consta acceptada. Continua al circuit de pagament existent, sense crear-ne un de nou.');
            terms.hidden=true;amount.textContent='';return;
        }
        if(result.state!=='AWAITING_RECONFIRMATION'||![0,1].includes(result.target_type)
            || !/^\d+\.\d{2}$/.test(result.target_amount)) throw new Error('UC116_OFFER_REVIEW_REQUIRED');
        amount.textContent=(result.target_type===1?'Tarifa Alumne PrisMa: ':'Tarifa ordinària: ')
            +result.target_amount+' €';
        terms.hidden=false;
        byId('uc116-confirm').checked=false;
        say('Revisa i confirma expressament la nova tarifa. No s’ha efectuat cap cobrament.');
    } catch(_error) { quote=null;terms.hidden=true;say('No es pot confirmar l’oferta. Contacta amb Secretaria.',true); }
    finally {busy=false;previewButton.disabled=false;accept.disabled=false;}
}
async function confirm() {
    if(busy||quote?.state!=='AWAITING_RECONFIRMATION'||!byId('uc116-confirm').checked)return;
    busy=true;accept.disabled=true;previewButton.disabled=true;
    try {
        const key='uc116:accept:'+await storageKey(token);
        let requestId=sessionStorage.getItem(key);
        if(!/^[a-f0-9]{8}-[a-f0-9-]{27}$/.test(requestId||'')) {
            requestId=uuid();sessionStorage.setItem(key,requestId);
        }
        const result=await api('accept',requestId);
        if(result.state!=='ACCEPTED'||result.target_amount!==quote.target_amount
            ||result.target_type!==quote.target_type)throw new Error('UC116_ACCEPTANCE_UNCERTAIN');
        sessionStorage.removeItem(key);
        quote=null;terms.hidden=true;
        say('Nova tarifa acceptada i registrada. Pots continuar al circuit de pagament habitual.');
    } catch(_error) {say('La confirmació és incerta. Conserva aquesta pestanya i torna-ho a provar abans de pagar.',true);}
    finally {busy=false;previewButton.disabled=false;accept.disabled=false;}
}
const pasteButton=byId('uc116-use-reissue');
const pasteInput=byId('uc116-reissued-link');
pasteButton?.addEventListener('click', async () => {
    if(busy || !pasteInput)return;
    try {
        const next=parseReissuedUc107Url(pasteInput.value, window.location.hostname);
        token=next;
        secret=''; // WEB must verify fresh UC107 recovery audit, never V2 alone.
        quote=null;
        terms.hidden=true;
        say('Verificant el comprovant recuperat i la nova tarifa...');
        await preview();
    } catch(_error) {
        token=null;secret='';quote=null;terms.hidden=true;
        say('L’enllaç recuperat no és vàlid per a aquest entorn. Contacta amb Secretaria.',true);
    } finally {
        pasteInput.value='';
    }
});
previewButton.addEventListener('click',preview);
accept.addEventListener('click',confirm);
(async()=>{
    const fragment=decodeURIComponent(window.location.hash.slice(1));
    history.replaceState(null,'',window.location.pathname);
    if(!/^uc107v2\.[A-Za-z0-9_-]{39,240}$/.test(fragment)){
        say('Cal obrir un enllaç privat de confirmació de matrícula.',true);return;
    }
    token=fragment;
    secret=await readDocumentReceipt(token).catch(()=>null);
    // A reissued V2 without the original request secret must be verified on WEB
    // against the freshly authenticated UC107 reissue audit; normal V2 alone fails.
    if(!secret){secret='';say('Comprovant l’accés recuperat i la verificació del titular...');}
    await preview();
})();
