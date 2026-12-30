(() => {
    'use strict';
    const root=document.getElementById('course-detail-content');
    if (!root) return;
    let active=null;
    const get=async (path,params,signal) => {
        const response=await fetch(path+'?'+new URLSearchParams(params),{
            method:'GET',credentials:'same-origin',cache:'no-store',signal,headers:{Accept:'text/html'}
        });
        if (!response.ok || !response.headers.get('content-type')?.includes('text/html')) {
            const ref=response.headers.get('X-Intra-Course-Detail-Ref');
            throw new Error((({401:'Sessió requerida',403:'Sense permís de consulta del curs',404:'Edició no trobada',409:'Edició ambigua o inconsistent',422:'Identitat d’edició no vàlida'})[response.status] || 'Consulta no disponible') + (/^[a-f0-9]{16}$/.test(ref??'')?' · Referència: '+ref:''));
        }
        return response.text();
    };
    const exact=/^[1-9][0-9]{3}[A-Za-z0-9_-]{1,50}(0[1-9]|1[0-2])$/;
    async function read(params) {
        const result=root.querySelector('#course-detail-result');
        const message=root.querySelector('#course-detail-message');
        if (!result||!message) return;
        active?.abort();
        const controller=new AbortController();active=controller;
        result.replaceChildren();result.setAttribute('aria-busy','true');message.textContent='Carregant el curs…';
        try {
            const html=await get('/ajax/cursos/mostrarInfoEdicioCurs.php',params,controller.signal);
            if(active!==controller) return;
            result.innerHTML=html;message.textContent='';
        } catch(e) {
            if(active!==controller||e.name==='AbortError') return;
            message.textContent=e.message;
        } finally {if(active===controller) result.removeAttribute('aria-busy');}
    }
    root.addEventListener('submit',e=>{
        if(e.target.id!=='course-detail-search') return;
        e.preventDefault();
        const id=e.target.elements.idCurs.value.trim();
        if(!exact.test(id)) {
            active?.abort();active=null;
            root.querySelector('#course-detail-result').replaceChildren();
            root.querySelector('#course-detail-result').removeAttribute('aria-busy');
            root.querySelector('#course-detail-message').textContent='Introdueix el codi complet d’edició.';
            return;
        }
        read({idCurs:id});
    });
    (async()=>{
        try {
            root.innerHTML=await get('/ajax/mostrarMain.php',{url:'/curs/mostrar-curs/'});
            const form=root.querySelector('#course-detail-search');
            if(!form) throw new Error('Vista no disponible');
            const q=new URLSearchParams(location.search);
            if(q.size===3&&['any','mes','curs'].every(k=>q.getAll(k).length===1)) {
                const any=q.get('any'),mes=q.get('mes'),curs=q.get('curs');
                const id=any+curs+mes;
                if(exact.test(id)&&/^[1-9][0-9]{3}$/.test(any)&&/^(0[1-9]|1[0-2])$/.test(mes)&&/^[A-Za-z0-9_-]{1,50}$/.test(curs)){
                    form.elements.idCurs.value=id;read({any,mes,curs});return;
                }
            } else if(q.size===1&&q.has('idCurs')&&exact.test(q.get('idCurs'))) {
                form.elements.idCurs.value=q.get('idCurs');read({idCurs:q.get('idCurs')});return;
            } else if(q.size===0&&location.hash.startsWith('#/')) {
                const id=decodeURIComponent(location.hash.slice(2));
                if(exact.test(id)){form.elements.idCurs.value=id;read({idCurs:id});return;}
            }
            if(q.size||location.hash) root.querySelector('#course-detail-message').textContent='Identitat d’edició no vàlida.';
        } catch(e){root.textContent=e.message||'No s’ha pogut carregar la consulta.';}
        finally{root.removeAttribute('aria-busy');}
    })();
})();
