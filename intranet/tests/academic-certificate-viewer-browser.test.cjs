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
    const finish = m => document.getElementById('certificate-test-result').textContent=m;
    try {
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
            d.resolve('<section class="prisma-certificate-journal" data-academic-revision="0" data-academic-context="'+'a'.repeat(64)+'">Observacions de certificació</section>'+div);
            return d.promise({readyState:4,abort(){}});
        };
        installHandlers();
        openCertificate(42,'FINAL');
        const preview=q('#prisma-certificate-preview'), footer=q('#modalConsultaCertificat .modal-footer');
        const close=q('#modalConsultaCertificat .close'), size=q('.prisma-certificate-size');
        check(certificate.ready && !q('.download-certificat').disabled,'preview and PDF button ready');
        check(color('#modalConsultaCertificat .modal-header')==='rgb(72, 106, 169)','corporate header');
        check(color('.boto-certificat.marcat')==='rgb(72, 106, 169)','selected format');
        check(color('.prisma-certificate-close')==='rgb(240, 248, 255)','secondary button');
        check(color('.download-certificat')==='rgb(72, 106, 169)','primary action');
        check(close.getBoundingClientRect().right<=footer.getBoundingClientRect().right,'close inside modal');
        const f=footer.getBoundingClientRect();
        check(f.bottom<=innerHeight+1 && f.top>0,'footer visible');
        check(preview.scrollHeight>preview.clientHeight,'long document scrollable');
        preview.scrollTop=100;
        check(preview.scrollTop>0 && Math.abs(footer.getBoundingClientRect().top-f.top)<1,'footer fixed during scroll');
        let sheet=preview.querySelector(':scope > div');
        check(sheet.getBoundingClientRect().width<=preview.clientWidth+1,'full document fits viewport');
        if(!size.hidden) {
            size.click();
            check(sheet.getBoundingClientRect().width>=708 && preview.scrollWidth>preview.clientWidth,'real size with horizontal scroll');
            size.click();
            check(sheet.getBoundingClientRect().width<=preview.clientWidth+1,'fit restored');
        }
        q('[data-tipus="PAPER"]').click();
        check(certificate.ready && certificate.type==='PAPER','paper selected');
        q('[data-tipus="SOBRE"]').click();
        check(certificate.ready && certificate.type==='SOBRE','envelope selected');
        check(formats.join(',')==='DIGITAL,PAPER,SOBRE','only original formats requested');
        openCertificate(42,'INSCRIT');
        check(q('.modal-title').textContent==='Certificat d’inscripció' && document.querySelectorAll('.boto-certificat').length===1 && certificate.type==='INSCRIT','single inscription format');
        canEdit=false;openCertificate(42,'FINAL');
        check(getComputedStyle(q('.download-certificat')).display==='none','read-only download hidden');
        const calls=formats.length;openCertificate(42,'INSCRIT');
        check(formats.length===calls,'read-only inscription denied');
        finish('PASS certificate viewer '+innerWidth+'x'+innerHeight);
    } catch (e) {finish('FAIL '+e.message);}
}(jQuery));
`;
const dir = fs.mkdtempSync(path.join(os.tmpdir(),'certificate-viewer-'));
const chrome = process.env.CHROME_BIN || 'google-chrome';
try {
    const css = ['public/assets/vendor/bootstrap.min.css','public/assets/css/general.min.css','public/assets/css/general_v5.min.css','public/css/modals.min.css','public/css/alumnes-mostrar-alumne.css']
        .map(p=>read(p)).join('\n');
    const script = s => '<script>'+s.replace(/<\/script/gi,'<\\/script')+'</script>';
    const html = '<!doctype html><html lang="ca"><head><meta charset="UTF-8"><meta name="prisma-student-edit" content="1"><style>'+css+'</style></head><body data-consulta-alumne-shell="1"><div class="mainpanel">'+modal+'</div><pre id="certificate-test-result">PENDING</pre>'+script(read('public/assets/vendor/jquery-3.6.1.min.js'))+script(source.slice(0,init)+harness)+'</body></html>';
    const file=path.join(dir,'fixture.html');
    fs.writeFileSync(file,html);
    for(const viewport of ['1280,900','500,820']){
        const run=spawnSync(chrome,['--headless','--no-sandbox','--disable-dev-shm-usage','--disable-background-networking','--no-first-run','--disable-gpu','--window-size='+viewport,'--virtual-time-budget=3000','--dump-dom','file://'+file],{encoding:'utf8',timeout:45000,maxBuffer:8*1024*1024});
        assert.ifError(run.error);
        assert.equal(run.status,0,run.stderr);
        const result=run.stdout.match(/<pre id="certificate-test-result">([^<]*)<\/pre>/)?.[1];
        assert.match(result||'MISSING',/^PASS certificate viewer /,result);
        console.log(result);
    }
} finally {fs.rmSync(dir,{recursive:true,force:true});}
