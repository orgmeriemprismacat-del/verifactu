'use strict';
// Only the new opt-in UC111 portal forms. No legacy document URLs or emails.
const endpoint=new URL('../ajax/cursos/enviarTitulacioNovell.php',document.currentScript.src);
const message=document.getElementById('uc111-status');
const refusal='No s’ha pogut confirmar la custòdia. No tornis a enviar automàticament el document; contacta amb secretaria.';
document.addEventListener('submit',async(event)=>{
  const form=event.target;
  if (!(form instanceof HTMLFormElement) || form.dataset.uc111EvidenceForm!=='1') return;
  event.preventDefault();
  if (form.dataset.busy==='1') return;
  const button=form.querySelector('button[type="submit"]');
  if (!button) return;
  form.dataset.busy='1'; button.disabled=true;
  if(message)message.textContent='Enviant el document de manera privada…';
  try {
    const response=await fetch(endpoint,{
      method:'POST',credentials:'same-origin',cache:'no-store',
      headers:{'Accept':'application/json'},body:new FormData(form),redirect:'error',
    });
    if(!response.ok)throw new Error('UC111_REVIEW_REQUIRED');
    const result=await response.json();
    if(result.ok!==true||result.storage_status!=='READY')throw new Error('UC111_REVIEW_REQUIRED');
    if(message)message.textContent='Justificant rebut per revisió de secretaria.';
    form.querySelectorAll('input').forEach(input=>{input.disabled=true;});
  }catch(error){
    if(message)message.textContent=refusal;
    // Result can be uncertain after a timeout; no retry from this form.
  }
  // Keep the button disabled even after a failure: manual reconciliation only.
},{capture:true});
