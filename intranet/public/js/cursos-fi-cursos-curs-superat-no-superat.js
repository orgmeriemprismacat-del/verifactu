'use strict';
document.addEventListener('DOMContentLoaded',()=>{
    const root=document.getElementById('course-outcome-results'),form=document.getElementById('course-outcome-search'),msg=document.getElementById('course-outcome-message');
    if(!root||!form||!msg)return;
    let pending=false;
    root.addEventListener('click',async ev=>{
        const button=ev.target.closest('button.course-outcome-change');
        if(!button||pending||!window.confirm('Confirma el canvi de resultat acadèmic?'))return;
        pending=true;button.disabled=true;
        const data=new URLSearchParams(new FormData(form));data.set('action','change');data.set('id',button.dataset.id);
        try{
            const r=await fetch('/ajax/cursos/course-outcome.php',{method:'POST',credentials:'same-origin',headers:{'X-CSRF-Token':root.dataset.csrf,'X-Requested-With':'XMLHttpRequest'},body:data});
            const j=await r.json();
            if(!r.ok||j.ok!==true)throw new Error('Canvi no confirmat. Recarrega la consulta abans de reintentar.');
            msg.textContent='Canvi registrat correctament. Actualitza la cerca.';
            button.closest('tr').remove();
        }catch(e){msg.textContent='Canvi no confirmat. Recarrega la consulta abans de reintentar.';}
        finally{pending=false;}
    });
});
