'use strict';
(() => {
 const root=document.getElementById('com007'); if(!root) return;
 const form=root.querySelector('form'), result=root.querySelector('#com007-results'), status=root.querySelector('#com007-status');
 const dialog=root.querySelector('#com007-preview'), message=root.querySelector('#com007-message');
 const base='/ajax/cursos/'; let filters=null, order='hores', asc='1', page=1, listRequest=0, previewRequest=0;
 const el=(tag,text)=>{const n=document.createElement(tag); if(text!==undefined)n.textContent=String(text);return n;};
 async function request(name,params){
  const res=await fetch(base+name+'?'+new URLSearchParams(params),{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
  const body=await res.json(); if(!res.ok||body.ok!==true)throw Error(body.error||'Consulta no disponible'); return body.data;
 }
 async function load(sorted){
  const seq=++listRequest; ++previewRequest; if(dialog.open)dialog.close(); status.textContent='Carregant…';result.replaceChildren();
  try {
   const data=await request(sorted?'showMeTableComunicateTancament.php':'showMeContainerComunicateTancament.php',{...filters,page:String(page),orderBy:order,asc});
   if(seq!==listRequest)return;
   status.textContent=data.rows.length?'Resultats de la pàgina '+data.page:'No hi ha resultats.';
   const table=el('table');table.className='table table-striped';const head=el('thead'), tr=el('tr');
   [['Any'],['Mes'],['Curs','codi'],['Aula'],['Hores','hores'],['Nom curs','title'],['Estat'],['Moodle'],['Comunicat']].forEach(([label,key])=>{
    const th=el('th');th.scope='col';
    if(key){const b=el('button',label+(order===key?(asc==='1'?' ↑':' ↓'):''));b.type='button';b.addEventListener('click',()=>{asc=order===key&&asc==='1'?'0':'1';order=key;page=1;load(true);});th.append(b);}else th.textContent=label;tr.append(th);
   });head.append(tr);table.append(head);const tbody=el('tbody');
   for(const r of data.rows){
    const row=el('tr');for(const k of ['ANY','MES','CURS','AULA','HORES','NOM_CURS'])row.append(el('td',r[k]??''));
    row.append(el('td',({P:'PENDENT','1':'ACTIU',T:'TANCAT'})[r.ESTAT]||r.ESTAT),el('td','Pendent de verificar'));
    const cell=el('td'),b=el('button','Previsualitza');b.type='button';b.addEventListener('click',()=>preview(r));cell.append(b);row.append(cell);tbody.append(row);
   }
   table.append(tbody);const wrap=el('div');wrap.className='table-responsive';wrap.append(table);result.append(wrap);
   for(const [label,enabled,delta] of [['Anterior',page>1,-1],['Següent',data.more,1]]){
    const b=el('button',label);b.type='button';b.disabled=!enabled;b.addEventListener('click',()=>{page+=delta;load(true);});result.append(b);
   }
  }catch(e){if(seq===listRequest)status.textContent=e.message||'Error de consulta';}
 }
 async function preview(r){
  const seq=++previewRequest;message.textContent='Carregant…';if(!dialog.open)dialog.showModal();
  try{const data=await request('viewModalComunicate_Tancament.php',{idCurs:r.ID_CURS,aula:r.AULA});if(seq===previewRequest)message.textContent=data.text;}
  catch(e){if(seq===previewRequest)message.textContent=e.message||'Error de previsualització';}
 }
 dialog.addEventListener('close',()=>{++previewRequest;});
 form.addEventListener('submit',e=>{e.preventDefault();filters=Object.fromEntries(new FormData(form));order='hores';asc='1';page=1;load(false);});
})();
