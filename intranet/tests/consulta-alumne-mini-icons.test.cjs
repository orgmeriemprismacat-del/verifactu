'use strict';
// CSS contract plus optional real Chromium computation against the production
// stylesheet. This fixture contains no students, financial data or read calls.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const os=require('node:os'),{spawnSync}=require('node:child_process');
const read=f=>fs.readFileSync(path.join(__dirname,'..',f),'utf8');
const css=read('public/css/alumnes-mostrar-alumne.css'),js=read('public/js/alumnes-mostrar-alumne.js');
const palette={Info:'#19589d',ArrowLeftRight:'#7344a1',CircleX:'#ae3541',ReceiptText:'#914e05',Award:'#336432',Wallet:'#04635c'};
for(const [name,color] of Object.entries(palette)) assert(css.includes('[data-v12-icon="'+name+'"] {--v12-icon-fg:'+color));
assert(js.includes("control.attr('data-v12-icon',name)"));
assert.match(css,/\.v12-action-strip :is\(button,i\) \{[^}]*width:31px!important; min-width:31px!important; height:32px!important/);
assert.match(css,/\.v12-action-strip \.v12-outline-icon \{\s*width:20px!important; height:20px!important/);
assert.match(css,/\.prisma-enrollment-kind \.v12-outline-icon \{\s*width:19px!important; height:19px!important/);
assert.match(css,/\.v3-fold::after \{[^}]*align-self:center; margin:0 2px 0 auto/);
if(process.env.CHROMIUM){
    const dir=fs.mkdtempSync(path.join(os.tmpdir(),'consulta-mini-'));
    const svg='<svg class="v12-outline-icon" viewBox="0 0 24 24"><path d="M1 1L20 20" /></svg>';
    const html='<!doctype html><meta charset="utf-8"><style>'+css+'\nsvg,path{color:blue;stroke:blue}</style>'+
        '<body data-consulta-alumne-shell="1"><div id="resultats-cerca"><div class="v3-group"><div class="titol-apartat">'+
        '<button class="v3-fold" aria-expanded="true">Inscripcions acabades <span>4</span></button></div>'+
        '<table class="v12-enrollment-table"><tbody><tr><td><button class="prisma-enrollment-kind lightBlue">'+svg+'</button></td>'+
        '<td class="v3-actions"><div class="v12-action-strip">'+Object.keys(palette).map(n=>'<button data-v12-icon="'+n+'">'+svg+'</button>').join('')+
        '</div></td></tr></tbody></table></div></div><pre id="result"></pre><script>'+
        'const c=e=>getComputedStyle(e);const dim=e=>[c(e).width,c(e).height];'+
        'const fold=document.querySelector(".v3-fold");const a=[...document.querySelectorAll("[data-v12-icon]")].map(e=>[e.dataset.v12Icon,dim(e),dim(e.querySelector("svg")),c(e.querySelector("path")).stroke]);'+
        'const kind=document.querySelector(".prisma-enrollment-kind");const open=c(fold,"::after").transform;fold.setAttribute("aria-expanded","false");'+
        'document.querySelector("#result").textContent=JSON.stringify({a,kind:dim(kind),kindSvg:dim(kind.querySelector("svg")),center:c(fold,"::after").alignSelf,open,closed:c(fold,"::after").transform});</script>';
    try{
        const file=path.join(dir,'fixture.html');fs.writeFileSync(file,html);
        const run=spawnSync(process.env.CHROMIUM,['--headless','--no-sandbox','--disable-gpu','--disable-dev-shm-usage','--dump-dom','--window-size=1435,900','file://'+file],{encoding:'utf8',timeout:15000,maxBuffer:4*1024*1024});
        assert.equal(run.status,0,run.stderr);
        const data=JSON.parse(run.stdout.match(/<pre id="result">([^<]+)<\/pre>/)[1]);
        const rgb=hex=>'rgb('+[1,3,5].map(i=>parseInt(hex.slice(i,i+2),16)).join(', ')+')';
        for(const [name,button,icon,stroke] of data.a){assert.deepEqual(button,['31px','32px']);assert.deepEqual(icon,['20px','20px']);assert.equal(stroke,rgb(palette[name]));}
        assert.deepEqual(data.kind,['31px','31px']);assert.deepEqual(data.kindSvg,['19px','19px']);
        assert.equal(data.center,'center');assert.notEqual(data.open,data.closed);
        console.log('Chromium: six semantic strokes, mini controls, type, centered toggle PASS');
    }finally{fs.rmSync(dir,{recursive:true,force:true});}
}
console.log('Mini icons and centered fold contract PASS');
