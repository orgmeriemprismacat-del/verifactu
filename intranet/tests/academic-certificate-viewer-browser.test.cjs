/* Visual regression with Chromium, using the shipped markup, CSS and application
 * JS. Only the HTTP response and Bootstrap modal opening are fixture-local;
 * the independent MySQL/PDF runtime job exercises the real server. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const root = path.resolve(__dirname, '..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const php = read('app/Intranet.php');
const at = php.indexOf('private function __modalConsultaCertificat_resultatCerca()');
const modal = php.slice(at).match(/\$mostrar = "([\s\S]*?)";/)[1];
const source = read('public/js/alumnes-mostrar-alumne.js');
const init = source.lastIndexOf('    $(function () {');
assert.ok(init > 0, 'locate page initialization');
const harness = String.raw`
    const check = (v,m) => {if(!v) throw Error(m);};
    const q = s => document.querySelector(s);
    const color=(s)=>getComputedStyle(q(s)).backgroundColor;
    const finish = m => {
        document.getElementById('certificate-test-result').textContent=m;
        if(window.parent!==window) window.parent.postMessage(m,'*');
    };
    (async function () { try {
        window.bootstrap={Modal:{getOrCreateInstance(el){return {show(){
            el.classList.remove('fade');el.classList.add('show');
            el.style.display='block';el.removeAttribute('aria-hidden');
        },hide(){el.style.display='none';}};}}};
        currentDni='TEST'; canEdit=true;
        const formats=[];
        $.ajax = function(o) {
            const type=JSON.parse(o.data).tipus; formats.push(type);
            const d=$.Deferred();
            const div='<div class="'+(type==='DIGITAL'?'prisma-certificat-fons':'')+'" style="max-width:760px;height:'+(type==='SOBRE'?319:1090)+'px;padding:60px"><p>Document de prova</p></div>';
            d.resolve('<section class="prisma-certificate-journal" '+(type==='INSCRIT'?'hidden ':'')+'data-academic-revision="0" data-academic-context="'+'a'.repeat(64)+'">'+(type==='INSCRIT'?'':'Observacions de certificació')+'</section>'+div);
            return d.promise({readyState:4,abort(){}});
        };
        installHandlers();
        openCertificate(42,'FINAL');
        const preview=q('#prisma-certificate-preview'), footer=q('#modalConsultaCertificat .modal-footer');
        const close=q('#modalConsultaCertificat .close'), size=q('.prisma-certificate-size');
        check(certificate.ready && !q('.download-certificat').disabled,'preview and PDF button ready');
        check(color('#modalConsultaCertificat .modal-header')==='rgb(72, 106, 169)','corporate modal header (no later override)');
        check(color('#modalConsultaCertificat .close')==='rgba(0, 0, 0, 0)' && getComputedStyle(close).color==='rgb(255, 255, 255)','white cross without box');
        const toolbar=q('.prisma-certificate-formats'),group=q('.prisma-certificate-format-options');
        const middle=el=>{const r=el.getBoundingClientRect();return (r.left+r.right)/2;};
        check(Math.abs(middle(group)-middle(toolbar))<2,'format group centered independently of view control');
        const formatButtons=Array.from(document.querySelectorAll('.boto-certificat'));
        check(formatButtons.every(b=>Math.abs(b.getBoundingClientRect().width-formatButtons[0].getBoundingClientRect().width)<1 && Math.abs(b.getBoundingClientRect().height-formatButtons[0].getBoundingClientRect().height)<1),'equal final format buttons');
        check(color('.boto-certificat.marcat')==='rgb(72, 106, 169)','selected format');
        check(color('.prisma-certificate-close')==='rgb(240, 248, 255)','secondary button');
        check(color('.download-certificat')==='rgb(72, 106, 169)','primary action');
        check(close.getBoundingClientRect().right<=footer.getBoundingClientRect().right,'close inside modal');
        const f=footer.getBoundingClientRect();
        check(f.bottom<=innerHeight+1 && f.top>0 && f.left>=-1 && f.right<=innerWidth+1,'footer visible in viewport');
        check(!q('.prisma-certificate-journal').hidden && getComputedStyle(q('.prisma-certificate-journal')).display!=='none','real observations visible');
        // On a very narrow screen a width-fitted portrait can be shorter than
        // the viewport. Exercise scrolling at natural scale, then restore fit.
        if(preview.scrollHeight<=preview.clientHeight){
            certificate.viewMode='actual'; fitCertificatePreview();
        }
        check(preview.scrollHeight>preview.clientHeight,'long document scrollable');
        preview.scrollTop=100;
        check(preview.scrollTop>0 && Math.abs(footer.getBoundingClientRect().top-f.top)<1,'footer fixed during scroll');
        certificate.viewMode='width'; fitCertificatePreview();
        // Browser layout (including fonts, CSS zoom and ResizeObserver) must
        // settle after the modal is shown, just as on the real page.
        await new Promise(resolve=>setTimeout(resolve,60));
        fitCertificatePreview();
        let sheet=preview.querySelector(':scope > div');
        check(sheet.getBoundingClientRect().width<=preview.clientWidth+1,'full document fits viewport '+innerWidth+' / sheet='+sheet.getBoundingClientRect().width+' / preview='+preview.clientWidth+' / zoom='+getComputedStyle(sheet).zoom);
        check(!size.hidden && size.value==='width','view control available on desktop and mobile');
        const setSize=value=>{size.value=value;size.dispatchEvent(new Event('change',{bubbles:true}));};
        setSize('page');
        check(sheet.getBoundingClientRect().height<=preview.clientHeight+1,'complete portrait fits view');
        setSize('actual');
        check(Math.abs(sheet.getBoundingClientRect().width-709)<2,'real size independent of viewport');
        if(innerWidth<709)check(preview.scrollWidth>preview.clientWidth,'real size horizontal scroll');
        setSize('width');
        check(sheet.getBoundingClientRect().width<=preview.clientWidth+1,'width fit restored');
        preview.scrollTop=100;
        q('[data-tipus="PAPER"]').click();
        check(certificate.ready && certificate.type==='PAPER' && preview.scrollTop===0 && preview.scrollLeft===0,'paper selected from start');
        preview.scrollTop=100;
        q('[data-tipus="SOBRE"]').click();
        check(certificate.ready && certificate.type==='SOBRE' && preview.scrollTop===0 && preview.scrollLeft===0,'envelope selected from start');
        sheet=preview.querySelector(':scope > div');
        setSize('page');
        check(sheet.getBoundingClientRect().height<=preview.clientHeight+1 && sheet.getBoundingClientRect().width<=preview.clientWidth+1,'complete envelope fits view');
        check(formats.join(',')==='DIGITAL,PAPER,SOBRE','only original formats requested');
        openCertificate(42,'INSCRIT');
        check(q('.modal-title').textContent==='Certificat d’inscripció' && document.querySelectorAll('.boto-certificat').length===1 && certificate.type==='INSCRIT','single inscription format');
        check(q('.prisma-certificate-journal').hidden && getComputedStyle(q('.prisma-certificate-journal')).display==='none','empty observation hidden but preview remains authorized');
        check(Math.abs(middle(q('.prisma-certificate-format-options'))-middle(q('.prisma-certificate-formats')))<2,'inscription format centered');
        check(q('.prisma-certificate-size').value==='width' && q('#prisma-certificate-preview').scrollTop===0,'new modal resets preview');
        check(q('.prisma-certificate-download-icon') && q('.prisma-certificate-download-label').textContent==='Descarrega PDF','visible download label and decorative icon');
        // Real application click and response processing. Only endpoint
        // response is simulated; capture the generated browser download link.
        let posts=0, clicked=0, fail=false;
        window.fetch=async (url,options)=>{
            ++posts;
            check(url==='/ajax/alumnes/certificat.php?action=download' && options.method==='POST','PDF POST route');
            const body=JSON.parse(options.body);
            check(body.tipus==='INSCRIT' && body.projection_revision===0 && body.projection_context==='a'.repeat(64),'reviewed document context');
            return fail ? new Response(JSON.stringify({message:'El compte dedicat de certificats de WEB no està disponible.'}),{status:503,headers:{'Content-Type':'application/json'}})
              : new Response('%PDF-test fixture',{headers:{'Content-Type':'application/pdf; charset=binary'}});
        };
        const nativeClick=HTMLAnchorElement.prototype.click;
        HTMLAnchorElement.prototype.click=function(){ if(this.download){++clicked; return;} return nativeClick.call(this); };
        q('.download-certificat').click();
        check(q('.download-certificat').disabled && q('.download-certificat').getAttribute('aria-busy')==='true' && q('.prisma-certificate-download-label').textContent==='Generant PDF…','pending download state');
        for(let i=0;i<100 && certificateDownloadInFlight;i++) await new Promise(resolve=>setTimeout(resolve,10));
        check(q('.prisma-certificate-download-label').textContent==='Descarrega PDF' && q('.download-certificat').getAttribute('aria-busy')==='false','download label restored');
        check(posts===1 && clicked===1,'download POST and automatic click (posts='+posts+', clicks='+clicked+', pending='+certificateDownloadInFlight+', status='+q('#prisma-certificate-status').textContent+')');
        const ready=q('.prisma-certificate-pdf-ready');
        check(!ready.hidden && ready.href.startsWith('blob:') && ready.download==='certificat-42-inscrit.pdf','clickable fallback for blocked automatic download');
        // The extra fallback link may wrap on phones; no action may escape
        // the fixed footer or the viewport when the PDF is ready.
        const readyFooter=q('#modalConsultaCertificat .modal-footer').getBoundingClientRect();
        check(readyFooter.bottom<=innerHeight+1 && readyFooter.left>=-1 && readyFooter.right<=innerWidth+1,'PDF-ready footer remains visible');
        for(const action of [ready,q('.prisma-certificate-close'),q('.download-certificat')]){
            const r=action.getBoundingClientRect();
            check(r.left>=readyFooter.left-1 && r.right<=readyFooter.right+1 && r.top>=readyFooter.top-1 && r.bottom<=readyFooter.bottom+1,'PDF-ready actions inside footer');
        }
        ready.click();
        check(clicked===2 && posts===1,'fallback never sends duplicate journal POST');
        fail=true;
        q('.download-certificat').click();
        for(let i=0;i<100 && certificateDownloadInFlight;i++) await new Promise(resolve=>setTimeout(resolve,10));
        check(posts===2 && !certificate.ready && q('.download-certificat').disabled && ready.hidden,'server failure disables stale retry');
        check(q('#prisma-certificate-status').textContent.includes('compte dedicat'),'specific server failure shown');
        HTMLAnchorElement.prototype.click=nativeClick;
        canEdit=false;openCertificate(42,'FINAL');
        check(getComputedStyle(q('.download-certificat')).display==='none','read-only download hidden');
        const calls=formats.length;openCertificate(42,'INSCRIT');
        check(formats.length===calls,'read-only inscription denied');
        finish('PASS certificate viewer '+innerWidth+'x'+innerHeight);
    } catch (e) {finish('FAIL '+e.message);} })();
}(jQuery));
`;
const dir = fs.mkdtempSync(path.join(os.tmpdir(),'certificate-viewer-'));
const chrome = process.env.CHROME_BIN || 'google-chrome';
try {
    const css = ['public/assets/vendor/bootstrap.min.css','public/assets/css/variables.css','public/assets/css/general.min.css','public/assets/css/general_v5.min.css','public/css/modals.min.css','public/css/alumnes-mostrar-alumne.css']
        .map(p=>read(p).replace(/@import url\(variables\.css\);/g,'')).join('\n');
    const script = s => '<script>'+s.replace(/<\/script/gi,'<\\/script')+'</script>';
    const html = '<!doctype html><html lang="ca"><head><meta charset="UTF-8"><meta name="prisma-student-edit" content="1"><style>'+css+'</style></head><body data-consulta-alumne-shell="1"><div class="mainpanel">'+modal+'</div><pre id="certificate-test-result">PENDING</pre>'+script(read('public/assets/vendor/jquery-3.6.1.min.js'))+script(source.slice(0,init)+harness)+'</body></html>';
    const file=path.join(dir,'fixture.html');
    fs.writeFileSync(file,html);
    // Chromium headless clamps a top-level 360px window to 500px. An
    // explicitly sized iframe creates an actual 360 or 320px CSS viewport.
    const cases=[{viewport:'1280,900',file},{viewport:'500,820',file}];
    for(const [width,height] of [[360,640],[320,640]]){
        const frameFile=path.join(dir,'mobile-'+width+'.html');
        fs.writeFileSync(frameFile,'<!doctype html><meta charset="UTF-8"><pre id="certificate-test-result">PENDING</pre><script>window.addEventListener("message",function(e){if(e.source===document.querySelector("iframe").contentWindow&&typeof e.data==="string")document.getElementById("certificate-test-result").textContent=e.data;});</script><iframe src="fixture.html" style="border:0;display:block;width:'+width+'px;height:'+height+'px"></iframe>');
        cases.push({viewport:'500,820',file:frameFile,expected:width+'x'+height});
    }
    for(const entry of cases){
        const run=spawnSync(chrome,['--headless','--no-sandbox','--disable-dev-shm-usage','--disable-background-networking','--no-first-run','--disable-gpu','--window-size='+entry.viewport,'--virtual-time-budget=3000','--dump-dom','file://'+entry.file],{encoding:'utf8',timeout:45000,maxBuffer:8*1024*1024});
        assert.ifError(run.error);
        assert.equal(run.status,0,run.stderr);
        const result=run.stdout.match(/<pre id="certificate-test-result">([^<]*)<\/pre>/)?.[1];
        assert.match(result||'MISSING',/^PASS certificate viewer /,result);
        if(entry.expected) assert.equal(result,'PASS certificate viewer '+entry.expected,'actual mobile viewport, not a clamped window');
        console.log(result);
    }
} finally {fs.rmSync(dir,{recursive:true,force:true});}
