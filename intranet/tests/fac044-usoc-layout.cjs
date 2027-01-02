'use strict';
// Exercise the real form and styles offline. No SIF request or payment fixture.
const fs=require('node:fs'),path=require('node:path'),os=require('node:os');
const {execFileSync}=require('node:child_process');
const root=path.resolve(__dirname,'../public');
const script=fs.readFileSync(path.join(root,'js/alumnes-mostrar-alumne.js'),'utf8');
const ordinary=script.slice(script.indexOf('function currentRowWalletSnapshot('),script.indexOf('function snapshotOtherWalletAmount('))+
    script.slice(script.indexOf('function walletTransferLimit('),script.indexOf('function matchesEntityReview('));
const form=script.match(/function balanceCurrency[^\n]+/)[0]+'\n'+script.slice(script.indexOf('function matchesEntityReview('),script.indexOf('function mountUsocEntityInvoice('));
const page=fs.readFileSync(path.resolve(root,'../app/pages/alumnes-mostrar-alumne.php'),'utf8');
const start=page.indexOf('<div class="modal modal-info" id="prisma-modal-academic-enrollment"');
const shell=page.slice(start,page.indexOf('<link',start));
if(start<0||shell.includes('<?'))throw Error('Missing standalone academic modal');
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'fac044-layout-'));
try{
    for(const f of ['assets/vendor/jquery-3.6.1.min.js','assets/vendor/bootstrap.min.css','css/modals.min.css','css/alumnes-mostrar-alumne.css'])
        fs.copyFileSync(path.join(root,f),path.join(tmp,path.basename(f)));
    const file=path.join(tmp,'form.html');
    fs.writeFileSync(file,`<!doctype html><meta charset="utf-8"><meta name="prisma-wallet-transfer" content="1">
        <meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'">
        <link rel="stylesheet" href="bootstrap.min.css"><link rel="stylesheet" href="modals.min.css"><link rel="stylesheet" href="alumnes-mostrar-alumne.css">
        <body data-consulta-alumne-shell="1">${shell}
        <script src="jquery-3.6.1.min.js"></script><script>
        const academicEnrollmentId='',currentDni='',academicDetailVersion=0;
        const canEdit=true,rowWalletSnapshot=null;
        ${ordinary}
        ${form}
        const modal=$('#prisma-modal-academic-enrollment').addClass('show').show();
        const header=modal.find('.modal-header')[0],title=modal.find('.modal-title').text('Gestió de diners')[0];
        const detail=$('<section class="v3-money"></section>').appendTo(modal.find('.modal-body'));
        const layout=$('<div class="v12-wallet-layout"></div>').appendTo(detail);
        const choices=$('<section class="v12-money-choices"><h3>Què vols fer?</h3></section>').appendTo(layout);
        const grid=$('<div class="v12-money-choice-grid"></div>').appendTo(choices);
        const action=$('<button class="btn btn-outline-primary">Traspassa la part pagada per USOC</button>').appendTo(grid);
        const panel=$('<section class="v12-wallet-detail"></section>').appendTo(layout);
        const free=mountFreeWalletTransfer(detail,panel,'OUT');
        if(free.find('input[required][maxlength="130"]').length!==1||!free.text().includes('Cancel·la'))throw Error('Missing ordinary controls');
        const box=mountEntityReassignment(detail,panel);
        const a='11111111-1111-4111-8111-111111111111',b='22222222-2222-4222-8222-222222222222';
        let chosen=null;
        const split=combinedFundingForm(free,{available:{[a]:5000,[b]:4000},limit:7000},null,
            ()=>{chosen=null;},parts=>{chosen=parts;});
        const fieldsSplit=split.find('input');
        fieldsSplit.eq(0).val('40,00').trigger('input');
        fieldsSplit.eq(1).val('30').trigger('input');
        split.find('button').trigger('click');
        if(!chosen||chosen[a]!==4000||chosen[b]!==3000)throw Error('Missing USOC split');
        fieldsSplit.eq(0).val('40,01').trigger('input');
        split.find('button').trigger('click');
        if(chosen||fieldsSplit.length!==2||!fieldsSplit.toArray().every(el=>el.labels.length===1))throw Error('Invalid USOC split');
        if(getComputedStyle(header).backgroundColor!=='rgb(72, 106, 169)')throw Error('Incorrect header color');
        const secondary=box.find('.btn-outline-primary').first()[0],primary=box.find('.btn-primary')[0];
        const colors=[secondary,primary].map(el=>getComputedStyle(el).backgroundColor);
        const good=colors[0]==='rgb(240, 248, 255)'&&colors[1]==='rgb(72, 106, 169)'&&primary.hidden;
        const widths=[320,480,900].map(width=>{
            modal.css('width',width+'px');
            const head=header.getBoundingClientRect(),label=title.getBoundingClientRect();
            const centered=Math.abs(head.left+head.width/2-label.left-label.width/2)<2;
            const close=modal.find('.btn-close')[0].getBoundingClientRect();
            const fields=box.find('input:visible');
            const oneColumn=width>480||panel.offset().top>=choices.offset().top+choices.outerHeight()-1;
            const valid=split[0].scrollWidth<=split[0].clientWidth+1&&free[0].scrollWidth<=free[0].clientWidth+1&&oneColumn&&fields.length===3&&fields.toArray().every(el=>el.labels.length===1)
                &&centered&&close.left>=label.right-2&&secondary.offsetWidth>0
                &&detail[0].scrollWidth<=detail[0].clientWidth+1&&modal[0].scrollWidth<=width+1
                &&box[0].scrollWidth<=box[0].clientWidth+1;
            return valid?true:{width,oneColumn,centered,close:close.left-label.right,modal:modal[0].scrollWidth,
                detail:detail[0].scrollWidth-detail[0].clientWidth,box:box[0].scrollWidth-box[0].clientWidth};
        });
        document.title=good&&widths.every(x=>x===true)?'PASS':JSON.stringify({colors,widths});
        </script>`);
    const html=execFileSync(process.env.CHROME_BIN||'google-chrome',['--headless','--disable-gpu',
        '--user-data-dir='+path.join(tmp,'profile'),'--dump-dom','file://'+file],{encoding:'utf8',timeout:30000});
    if(!html.includes('<title>PASS</title>'))throw Error('USOC layout '+html.match(/<title>.*?<\/title>/)?.[0]);
    console.log('USOC form widths 320, 480, 900, manual split and corporate colors PASS');
}finally{fs.rmSync(tmp,{recursive:true,force:true});}
