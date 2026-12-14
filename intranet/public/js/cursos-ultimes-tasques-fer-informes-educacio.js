'use strict';
(() => {
    const root=document.querySelector('#valora-cursos-ense');
    if (!root) return;
    const result=root.querySelector('[data-result]'), details=root.querySelector('[data-details]');
    const route='/cursos/ultimes-tasques/fer-informes-educacio/';
    let busy=false;
    async function mutate(action,row) {
        const response=await fetch(route,{method:'POST',credentials:'same-origin',redirect:'error',
            headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':root.dataset.csrf},
            body:JSON.stringify({action,key:JSON.parse(row.dataset.scope)})});
        let data;
        try { data=await response.json(); } catch (_) { throw new Error('Resposta no disponible. Actualitza la pàgina.'); }
        if (!response.ok||data.ok!==true) throw new Error(data.message||'Operació no disponible.');
    }
    function setBusy(value) {
        busy=value; root.querySelectorAll('button').forEach(b=>{b.disabled=value||b.dataset.done==='1';});
        root.setAttribute('aria-busy',String(value));
    }
    function select(b,marked) {
        b.setAttribute('aria-pressed',String(marked)); b.textContent=marked?'Valora':'No valoris';
        b.classList.toggle('education-positive',marked); b.classList.toggle('education-negative',!marked);
    }
    function detail(row,message) {
        const key=JSON.parse(row.dataset.scope), item=document.createElement('li');
        item.textContent=key.year+'/'+key.month+' '+key.course+' · '+key.gtaf+': '+message; details.append(item);
    }
    root.addEventListener('click',async event=>{
        const b=event.target.closest('button');
        if (!b||!root.contains(b)||busy||b.disabled) return;
        const row=b.closest('tr[data-scope]');
        if (b.hasAttribute('data-select')&&row) {select(b,b.getAttribute('aria-pressed')!=='true');return;}
        if (b.hasAttribute('data-generated')&&row) {
            setBusy(true); details.replaceChildren(); result.textContent='Registrant la generació…';
            try {
                await mutate('mark_generated',row);
                const label=document.createElement('span'); label.className='education-generated'; label.textContent='Generat';
                row.querySelector('[data-marker]').replaceChildren(label); result.textContent='S’ha registrat la generació.';
            } catch (e) {result.textContent=e.message||'Registre no confirmat.';} finally {setBusy(false);}
            return;
        }
        if (!b.hasAttribute('data-confirm')) return;
        const selected=[...root.querySelectorAll('[data-select][aria-pressed="true"]')];
        if (!selected.length) {result.textContent='No has marcat cap canvi.';return;}
        setBusy(true); details.replaceChildren(); let successes=0;
        try {
            for (const [i,choice] of selected.entries()) {
                const target=choice.closest('tr[data-scope]'); result.textContent='Confirmant '+(i+1)+' de '+selected.length+'…';
                try {
                    await mutate('confirm',target); successes++; choice.dataset.done='1'; choice.textContent='Valorat';
                    choice.setAttribute('aria-pressed','false'); detail(target,'Data de valoració registrada.');
                } catch (e) {detail(target,e.message||'No confirmat.');}
            }
            result.textContent=successes+' de '+selected.length+' valoracions confirmades. '+(successes===selected.length?'Actualitza la pàgina.':'Revisa els errors abans de reintentar.');
        } finally {setBusy(false);}
    });
})();
