'use strict';
// Exercise the real form and styles offline. No SIF request or payment fixture.
const fs=require('node:fs'),path=require('node:path'),os=require('node:os');
const {execFileSync}=require('node:child_process');
const root=path.resolve(__dirname,'../public');
const script=fs.readFileSync(path.join(root,'js/alumnes-mostrar-alumne.js'),'utf8');
const form=script.slice(script.indexOf('function mountEntityReassignment('),script.indexOf('function mountUsocEntityInvoice('));
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'fac044-layout-'));
try{
    for(const f of ['assets/vendor/jquery-3.6.1.min.js','assets/vendor/bootstrap.min.css','css/alumnes-mostrar-alumne.css'])
        fs.copyFileSync(path.join(root,f),path.join(tmp,path.basename(f)));
    const file=path.join(tmp,'form.html');
    fs.writeFileSync(file,`<!doctype html><meta charset="utf-8">
        <meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'">
        <link rel="stylesheet" href="bootstrap.min.css"><link rel="stylesheet" href="alumnes-mostrar-alumne.css">
        <body data-consulta-alumne-shell="1"><div id="prisma-modal-academic-enrollment"><div class="v3-money"></div></div>
        <script src="jquery-3.6.1.min.js"></script><script>
        const academicEnrollmentId='',currentDni='',academicDetailVersion=0;
        ${form}
        const detail=$('.v3-money'),box=mountEntityReassignment(detail,detail);
        const secondary=box.find('.btn-outline-primary').first()[0],primary=box.find('.btn-primary')[0];
        const colors=[secondary,primary].map(el=>getComputedStyle(el).backgroundColor);
        const good=colors[0]==='rgb(240, 248, 255)'&&colors[1]==='rgb(72, 106, 169)'&&primary.hidden;
        const widths=[320,480,900].map(width=>{
            detail.css('width',width+'px');
            const fields=box.find('input:visible');
            return fields.length===3&&fields.toArray().every(el=>el.labels.length===1)
                &&secondary.offsetWidth>0&&detail[0].scrollWidth<=width+1;
        });
        document.title=good&&widths.every(Boolean)?'PASS':JSON.stringify({colors,widths});
        </script>`);
    const html=execFileSync(process.env.CHROME_BIN||'google-chrome',['--headless','--disable-gpu',
        '--user-data-dir='+path.join(tmp,'profile'),'--dump-dom','file://'+file],{encoding:'utf8',timeout:30000});
    if(!html.includes('<title>PASS</title>'))throw Error('USOC layout '+html.match(/<title>.*?<\/title>/)?.[0]);
    console.log('USOC form widths 320, 480, 900 and corporate colors PASS');
}finally{fs.rmSync(tmp,{recursive:true,force:true});}
