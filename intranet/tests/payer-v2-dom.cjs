// node intranet/tests/payer-v2-dom.cjs path/to/jquery.min.js > fixture.html
const read=p=>require('fs').readFileSync(p,'utf8');
console.log(`<!doctype html><meta charset="utf-8"><main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>
<script>${read(process.argv[2])}</script><script>${read(__dirname+'/../public/js/gestio-pagador-v2.js')}</script>
<script>
try {
let confirmed=0,stale=true;
const check=(v,m)=>{if(!v)throw Error(m)};
const press=t=>$('button').filter(function(){return $(this).text()===t}).click();
const item={revision:'version-A',company:'Escola',entity:'3',responsible:'7',name:'Joana',surname:'Pou',email:'j@example.org',nif:'TEST'};
PrismaPayerV2.mount($,$('main'),$('article'),{
 current:()=>true,canOpen:()=>true,refresh:()=>confirmed++,
 post:x=>{
 const r={ok:true,qa:true,events:{debt:{company:'Centre inicial'},link:'ROTATE',history:[{operation:'ASSIGN',actor:'Secretaria',created_at:'AVUI',reason:'<img src=x>',pending_cents:900}]},delivery:{qa:1,directory_state:'DONE',mail_state:'REVIEW'},course:'Curs',payer:'Alumne',version:'',paid:100,pending:900};
 if(x.op==='search') r.entities=[item];
 if(x.op==='preview'){
 check(x.revision==='version-A','directory revision');
 check(x.data.entity==='3'&&!x.data.sync&&x.data.email==='j@example.org','directory');
 if(stale) r.pending=800;
 Object.assign(r,{draft:x.data,mail:{text:'<img src=x>',subject:'Prova'},ticket:'k'});
 }
 if(x.op==='confirm'){check(x.ticket==='k','ticket'); r.saved=true;}
 return $.Deferred().resolve(r).promise();
 }});
check($('.payer-v2-summary').text().includes('Directori · actualitzat')&&$('.payer-v2-summary').text().includes('Correu de prova · cal revisar'),'delivery');
press('Open');
check($('details').text().includes('Assumpció')&&!$('img').length,'history');
const release=$('label:contains("Retirar") input'),debt=$('label:contains("Assignar") input');
check(!debt.prop('checked'),'no implicit reassignment');
release.click();check(!debt.prop('checked')&&release.prop('checked'),'release');
debt.click();check(!release.prop('checked')&&debt.prop('checked'),'replace'); $('input[type=search]').val('Es');press('Cercar');$('select').first().val('3').change();
$('input[type=text]').last().val('intern').trigger('input');
press('Guardar i enviar');check(!$('.payer-confirm').length&&$('[role=status]').text().includes('ha canviat'),'stale balance');
stale=false;
press('Correu al responsable');check($('.payer-v2').text().includes('bústia de proves'),'DEV routing');check(!$('img').length&&$('main').text().includes('<img src=x>'),'escape');
press('Vista PAY');check($('.payer-v2 .border').last().text().includes('TEST')&&!$('.payer-v2 .border').last().text().includes('intern'),'PAY');
press('Tornar al formulari');press('Guardar i enviar');check(!confirmed,'early write');press('Confirmar i enviar');
check(confirmed===1,'confirm');document.title='PASS payer V2 DOM';
} catch(e){document.title='FAIL '+e.message}
</script>`);
