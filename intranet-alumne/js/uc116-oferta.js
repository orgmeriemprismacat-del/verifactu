'use strict';

(() => {
    const csrf = document.body.dataset.sesskey || '';
    const safeId = value => /^[1-9][0-9]{0,10}$/.test(value || '');
    const nonce = () => {
        if (!globalThis.crypto?.getRandomValues) throw new Error('Navegador segur obligatori.');
        if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
        const b=crypto.getRandomValues(new Uint8Array(16));
        b[6]=(b[6]&15)|64;b[8]=(b[8]&63)|128;
        const h=[...b].map(v=>v.toString(16).padStart(2,'0')).join('');
        return [h.slice(0,8),h.slice(8,12),h.slice(12,16),h.slice(16,20),h.slice(20)].join('-');
    };
    for (const form of document.querySelectorAll('form[data-uc116-offer="1"]')) {
        let busy = false;
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (busy) return;
            const id=form.dataset.idInsc;
            const accepted=form.querySelector('input[name="confirm"]')?.checked;
            const status=form.querySelector('output');
            const button=form.querySelector('button[type="submit"]');
            if (!safeId(id) || !accepted || !csrf) {
                status.textContent='Cal confirmar expressament la nova tarifa.';
                return;
            }
            const key='uc116:offer:accept:'+id;
            let request;
            try {
                request=sessionStorage.getItem(key);
                if (!/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(request||'')) {
                    request=nonce();
                    sessionStorage.setItem(key,request);
                }
            } catch (error) {
                status.textContent='No es pot conservar un reintent segur. Utilitza un altre navegador.';
                return;
            }
            busy=true;button.disabled=true;
            status.textContent='Confirmant l’oferta amb WEB i SIF, sense iniciar cap càrrec…';
            try {
                const result=await fetch('uc116-oferta-documental.php',{
                    method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',
                    headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8','Accept':'application/json'},
                    body:new URLSearchParams({id_insc:id,request_id:request,sesskey:csrf}),
                });
                if (!result.ok) throw new Error('UC116_OFFER_REQUIRES_REVIEW');
                const body=await result.json();
                if (body.ok!==true || body.status!=='ACCEPTED'
                    || ![0,1].includes(body.target_type)
                    || typeof body.target_amount!=='string'
                    || !/^[0-9]{1,10}\.[0-9]{2}$/.test(body.target_amount)) {
                    throw new Error('UC116_OFFER_UNCONFIRMED');
                }
                try {sessionStorage.removeItem(key);} catch (_) {}
                status.textContent='Oferta acceptada. Import reconfirmat: '+body.target_amount
                    +' €. Pots tornar a «Els meus cursos i pagaments» per continuar; encara no s’ha efectuat cap cobrament.';
                button.hidden=true;
                form.querySelector('input[name="confirm"]').disabled=true;
            } catch (error) {
                status.textContent='No s’ha pogut confirmar el resultat. Reintenta aquí amb la mateixa sol·licitud; no facis una altra matrícula.';
            } finally {
                busy=false;
                if (!button.hidden) button.disabled=false;
            }
        });
    }
})();