import fs from 'node:fs';
import vm from 'node:vm';
import crypto from 'node:crypto';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
const here=path.dirname(fileURLToPath(import.meta.url));
function node(tag='p'){
  return {tag,textContent:'',hidden:false,disabled:false,children:[],attrs:{},selectors:{},
    querySelector(s){return this.selectors[s]??null;}, appendChild(n){this.children.push(n);},
    replaceChildren(...n){this.children=n;},setAttribute(k,v){this.attrs[k]=v;},addEventListener(){}};
}
const cases=[['CURS','pay-course-return.js','view','/ajax/consultar_estat_pagament_curs.php'],
             ['PACK','pay-pack-return.js','view','/ajax/consultar_estat_pagament_pack.php'],
             ['GRUP','pay-group-return.js','groupview','/ajax/consultar_estat_pagament_grup.php'],
             ['PACK/GRUP per receptor','pay-recipient-return.js','view','/ajax/consultar_estat_pagament_receptor.php']];
const rendered=[];
for(const [name,file,selector,endpoint] of cases){
 const panel=node('section'),title=node('h1'),message=node(),advice=node(),progress=node(),contact=node(),note=node(),retry=node('button'),status=node('section'),cont=node('section');
 for (const [k,v] of Object.entries({'h1':title,'p':message,'.prisma-course-return-message':message,'.prisma-course-return-advice':advice,'.prisma-course-return-progress':progress,'.prisma-course-return-contact':contact,'.prisma-course-return-document-note':note,'#pay-course-return-retry':retry})) panel.selectors[k]=v;
 status.selectors={'h1':title,'.prisma-course-return-message':message};cont.selectors.button=node('button');
 const ids={'pay-course-return-status':panel,'pay-pack-return-status':panel,'pay-pack-return-recheck':retry,'recipient-payment-status':status,'recipient-payment-refresh':retry,'recipient-payment-continue':cont};
 const view='00000000000000000000000000000001';let reads=0;
 const root={document:{hidden:false,getElementById(s){return ids[s]??null;},createElement:t=>node(t),addEventListener(){}},
  location:{hostname:'pay-dev.prisma.cat',search:'?'+selector+'='+view},
  AbortController,setTimeout(){return 1;},clearTimeout(){},addEventListener(){},
  fetch:async (url,options)=>{
   if(url!==endpoint+'?'+selector+'='+view||options.method!=='GET')throw Error('unexpected network route');
   reads++;return {ok:true,json:async()=>({ok:true,payment:{status:'CONFIRMED',document_status:'NOT_CHECKED',has_pending_balance:false}})};
  }};
 const code=fs.readFileSync(path.join(here,'../../web/public/js1619773569',file),'utf8');
 vm.runInNewContext(code,{window:root, URLSearchParams,AbortController,Date});
 await new Promise(resolve=>setImmediate(resolve));
 const texts=name==='PACK'?panel.children.map(c=>c.textContent):[title.textContent,message.textContent,...(name==='GRUP'?panel.children.filter(c=>!c.hidden&&c.tag==='p').map(c=>c.textContent):[advice,note].filter(c=>!c.hidden&&c.textContent).map(c=>c.textContent))];
 if(reads!==1||texts[0]!=='El pagament s’ha registrat correctament'||!texts.some(x=>x.startsWith('Rebràs un correu')))throw Error(name+' fixture failed: '+JSON.stringify(texts));
 rendered.push({name,texts,source:file,sha256:crypto.createHash('sha256').update(code).digest('hex')});console.log('PASS',name,texts.join(' | '));
}
const esc=s=>s.replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;');
const html='<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'"><title>QA confirmació - no és un cobrament</title><style>body{font:16px/1.6 system-ui;margin:0;background:#f4f6fb;color:#21324f}main{max-width:760px;margin:32px auto;padding:16px}.warning{background:#fff1cf;padding:14px;border:2px solid #925300;font-weight:700}article{background:white;border:1px solid #d6deee;border-radius:12px;padding:24px;margin:16px 0}h1{font-size:25px;color:#496baa;margin:.5em 0}small{overflow-wrap:anywhere;display:block;color:#526174}</style></head><body><main><p class="warning">QA-POSTPAYMENT-20261230-R3 · PROVA SINTÈTICA · CAP PAGAMENT REAL · NO ÉS UNA PANTALLA DE PAGAMENT ACTIVA</p><p>Textos obtinguts executant els JavaScript existents sobre una resposta fictícia CONFIRMED, amb DOM de proves i cap petició a PAY o Redsys.</p>'+rendered.map(r=>'<article><small>'+esc(r.name)+'</small><h1>'+esc(r.texts[0])+'</h1>'+r.texts.slice(1).map(t=>'<p>'+esc(t)+'</p>').join('')+'<small>'+esc(r.source)+' · SHA256 '+r.sha256+'</small></article>').join('')+'</main></body></html>';
const snapshot=path.join(here,'../scripts/qa-confirmation-20261230.html');
if(process.argv.includes('--update-fixture'))fs.writeFileSync(snapshot,html);
else if(fs.readFileSync(snapshot,'utf8')!==html)throw Error('QA confirmation snapshot outdated; review texts and regenerate deliberately');
