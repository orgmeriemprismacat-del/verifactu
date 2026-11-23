'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),vm=require('node:vm');
const root=path.resolve(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8'),mirror='sif/private/checkout-release/';
const enrollment=['pagina_inscripcions.php','pagina_inscripcio_pack.php','pagina_descompte_grup.php'],billing=['pagina_confirmar_facturacio_automatic.php','pagina_confirmar_facturacio_pack.php','pagina_confirmar_facturacio_grup.php','pagina_confirmar_facturacio_receptor.php'];
for(const p of enrollment.concat(billing))for(const base of ['web/public/',mirror])assert.match(read(base+p),/prisma-email-reentry\.js/,base+p);
for(const p of billing)for(const base of ['web/public/',mirror]){
 const content=read(base+p);assert.match(content,/name="billing_email_confirmation"/,p);
 assert.match(content,/\['email_confirmation'\]\s*=\s*(?:\$posted|\$_POST)\['billing_email_confirmation'\]/,p);
}
for(const base of ['web/app/',mirror]){
 const lines=read(base+'DescompteGrup.php').split('\n').filter(x=>x.includes("id='email_conf' name='email_conf'"));
 assert.equal(lines.length,2,'GRUP has contact and student confirmation inputs');
 for(const line of lines)assert.match(line,/value=\\"\\"/,'both GRUP confirmations must be blank');
}
for(const base of ['web/app/inc/',mirror+'inc/'])assert.match(read(base+'CourseBillingConfirmation.php'),/BILLING_EMAIL_CONFIRMATION_MISMATCH/);
const handlers={};vm.runInNewContext(read('web/public/js1619773569/prisma-email-reentry.js'),{document:{addEventListener(name,handler){handlers[name]=handler;}}});
const field=(name,value='')=>({name,value,error:'',reported:false,focused:false,matches(x){return x.includes('name="'+this.name+'"');},setCustomValidity(v){this.error=v;},reportValidity(){this.reported=true;},focus(){this.focused=true;},setAttribute(){}});
const fire=(kind,target,more={})=>{let stopped=false;handlers[kind]({target,preventDefault(){stopped=true;},...more});return stopped;};
const main=field('email','x@example.com'),confirm=field('email_conf');
assert.equal(fire('paste',main),false);assert.equal(fire('paste',confirm),true);assert.equal(fire('drop',confirm),true);assert.equal(fire('beforeinput',confirm,{inputType:'insertFromPaste'}),true);assert.equal(fire('beforeinput',confirm,{inputType:'insertText'}),false);assert.equal(confirm.reported,true);
confirm.value='x@example.com';fire('input',confirm);assert.equal(confirm.error,'');
const original=field('billing_email','x@example.com'),repeated=field('billing_email_confirmation','other@example.com'),form={elements:{namedItem(n){return n==='billing_email'?original:n==='billing_email_confirmation'?repeated:null;}}};
assert.equal(fire('submit',form),true);assert.equal(repeated.focused,true);repeated.value='x@example.com';assert.equal(fire('submit',form),false);repeated.value='';assert.equal(fire('submit',form),true);
const manifest=JSON.parse(read(mirror+'release-manifest.json'));
for(const p of ['DescompteGrup.php',...enrollment,...billing,'inc/CourseBillingConfirmation.php','js1619773569/prisma-email-reentry.js']){
 const item=manifest.files.find(x=>x.path===p);assert.ok(item,p);
 assert.equal(crypto.createHash('sha256').update(read(mirror+p)).digest('hex'),item.sha256,p);
}
console.log('OK: reentrada de correu + fiscal POST + mirall PAY');
