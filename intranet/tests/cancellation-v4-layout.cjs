// Use the real PHP markup, academic dialog and stylesheet order in headless Chrome.
const {chromium}=require('playwright-core');
const fs=require('node:fs');
const {execFileSync}=require('node:child_process');
const assert=require('node:assert/strict');
const path=require('node:path');
const root=path.join(__dirname,'..');
const shell=fs.readFileSync(path.join(root,'app/pages/alumnes-mostrar-alumne.php'),'utf8');
const start=shell.indexOf('<div class="modal modal-info" id="prisma-modal-academic-enrollment"');
assert(start>0);
const dialog=shell.slice(start,shell.indexOf('<link',start))
    .replace('Consulta informació','Donar de baixa la inscripció')
    .replace('class="modal modal-info"','class="modal modal-info show" style="display:block"')
    .replace('aria-hidden="true"','aria-hidden="false"');
const markup=execFileSync('php',[path.join(__dirname,'test-cancellation-transitional-draft-render.php'),'--visual'],{encoding:'utf8'});
const styles=['assets/vendor/bootstrap.min.css','assets/css/general.min.css','assets/css/general_v5.min.css','assets/css/inici.min.css','css/intra-dev-access.css','css/intra-environments.css','css/notificacions.css',...Array.from(shell.slice(start).matchAll(/href="\/(css\/[^"?]+\.css)/g),m=>m[1])];
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try {
        const page=await browser.newPage();
        await page.route('**/*',route=>route.abort());
        await page.setContent('<!doctype html><body data-consulta-alumne-shell="1">'+dialog+'</body>');
        for (const file of styles) await page.addStyleTag({path:path.join(root,'public',file)});
        await page.addScriptTag({path:path.join(root,'public/js/baixa-curs.js')});
        await page.evaluate(html=>{
            const body=document.querySelector('.modal-body');
            body.innerHTML=html;
            body.querySelector('.pr-baixa').insertAdjacentHTML('afterend',
                '<details class="pr-baixa-cases"><summary>Gestió de devolucions</summary></details>');
            let resumes=0;
            window.PrismaBaixa.init(body,action=>{
                if (action!=='resume') throw Error('Layout test must not submit');
                return {
                    done(cb){
                        if(++resumes===1)cb({ok:true,phase:'REVIEW',approval_enabled:true,review_stored:true,
                            withdrawal_reference:'CANCEL-'+'a'.repeat(32),ticket:'b'.repeat(64),
                            draft:{paid:9000,refund:3000,keep:6000,hold:0,choice:'REFUND_PARTIAL',
                                reason:'Sol·licitud de l’alumne',notes:'Acord <intern>',skip:true},
                            review:{issues:['CLASSIFY','APPROVAL'],documents:[{role:'ROOT',number:'A2026/2956',total:'90.00'}],
                                pay_clear:true,refund:3000,keep:6000,hold:0,native_fiscal_check:'REQUIRED',fiscal_auto_document:'MANUAL_REVIEW'}});
                        else cb({ok:true,phase:'COMPLETE',expects_case:true,withdrawal_reference:'CANCEL-'+'a'.repeat(32),
                            recorded_decision:{paid:9000,refund:3000,keep:6000,hold:0,choice:'REFUND_PARTIAL',
                                reason:'Sol·licitud de l’alumne',notes:'Acord <intern>',skip:true}});return this;},
                    fail(){return this;},always(cb){cb();}
                };
            });
        },markup);
        await page.locator('[value="REFUND_PARTIAL"]').check();
        await page.locator('[data-student] summary').click();
        assert(await page.locator('[data-preview-warning]').isVisible());
        assert(await page.locator('[data-preview-content]').isHidden());
        await page.locator('#prisma-cancellation-partial').fill('30,00');
        assert(await page.locator('[data-preview-content]').isVisible());
        assert(await page.locator('[data-preview-warning]').isHidden());
        await page.locator('[data-student] summary').click();
        await page.locator('[data-show-refunds]').click();
        assert(await page.locator('.pr-baixa-cases').evaluate(el=>el.open));
        assert.equal(await page.locator('#prisma-cancellation-partial').inputValue(),'30,00');
        assert.match(await page.locator('[data-info]').textContent(),/30,00.*60,00/);
        await page.locator('#prisma-cancellation-reason').fill('Sol·licitud de l’alumne');
        await page.locator('#prisma-cancellation-observations').fill('Acord de devolució parcial.');
        for (const width of [1280,740,390,320]) {
            await page.setViewportSize({width,height:960});
            const sizes=await page.evaluate(()=>{
                const find=s=>document.querySelector(s);
                const style=s=>getComputedStyle(find(s));
                const columns=s=>style(s).gridTemplateColumns.split(' ').length;
                find('.modal-body').scrollTop=0;
                return {
                    footerHeight:find('.modal-footer').getBoundingClientRect().height,
                    width:find('.modal-dialog').getBoundingClientRect().width,
                    metrics:columns('.pr-metrics'),choices:columns('.pr-options'),
                    overflow:['.modal-body','.pr-baixa','.pr-draft','.modal-footer','.pr-withdraw-actions']
                        .filter(s=>find(s).scrollWidth>find(s).clientWidth+1),
                    closeGap:find('.modal-header').getBoundingClientRect().right-find('.modal-header .btn-close').getBoundingClientRect().right,
                    header:style('.modal-header').backgroundColor,
                    choice:style('.pr-baixa input[type=radio]').accentColor,
                    primary:style('[data-prepare]').backgroundColor,
                    secondary:style('.pr-withdraw-actions [data-bs-dismiss]').backgroundColor
                };
            });
            console.log(width,JSON.stringify(sizes));
            await page.screenshot({path:'baixa-v4-'+width+'.png'});
            assert(Math.abs(sizes.width-Math.min(980,width*.96))<2);
            assert(sizes.footerHeight<120);
            assert.equal(sizes.metrics,width<=410?2:width<=740?3:6);
            assert.equal(sizes.choices,width<=720?1:2);
            assert.deepEqual(sizes.overflow,[]);
            assert(sizes.closeGap>=10 && sizes.closeGap<=26);
            assert.equal(sizes.header,'rgb(72, 106, 169)');
            assert.equal(sizes.choice,'rgb(72, 106, 169)');
            assert.equal(sizes.primary,'rgb(72, 106, 169)');
            assert.equal(sizes.secondary,'rgb(240, 248, 255)');
        }
        await page.locator('[data-resume]').click();
        const invoice=page.locator('[data-baixa-review="invoice"]');
        const rectification=page.locator('[data-result] a[href*="#rectify="]');
        assert(await invoice.isVisible() && await rectification.isVisible());
        for (const width of [1280,740,390,320]) {
            await page.setViewportSize({width,height:960});
            assert.equal(await invoice.evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(240, 248, 255)');
            assert.equal(await invoice.evaluate(el=>getComputedStyle(el).color),'rgb(72, 106, 169)');
            assert.equal(await rectification.evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(72, 106, 169)');
            assert.equal(await page.locator('[data-result]').evaluate(el=>el.scrollWidth<=el.clientWidth+1),true);
            assert.equal(await page.locator('.modal-body').evaluate(el=>el.scrollWidth<=el.clientWidth+1),true);
            console.log('REVIEW',width,'PASS secondary/primary and no overflow');
        }
        await page.locator('[data-resume]').click();
        const recorded=page.locator('.pr-recorded');
        assert(await recorded.isVisible());
        assert.match(await recorded.textContent(),/30,00.*60,00.*Acord <intern>.*Desactivat/);
        assert.equal(await recorded.locator('intern').count(),0);
        assert.equal(await page.locator('.pr-withdraw-actions button:visible').count(),1);
        assert(await page.locator('.pr-draft').isHidden());
        assert(await page.locator("[data-baixa-preflight]").isHidden());
        assert.equal(await page.locator(".pr-withdraw-actions [data-bs-dismiss]").evaluate(el=>getComputedStyle(el).backgroundColor),"rgb(72, 106, 169)");
        for (const width of [320,1280]) {
            await page.setViewportSize({width,height:960});
            assert(await page.locator('.modal-body').evaluate(el=>el.scrollWidth<=el.clientWidth+1));
            await page.screenshot({path:'baixa-v4-resum-'+width+'.png'});
        }
        await page.evaluate(()=>document.querySelector('.modal-body').replaceChildren());
        assert.equal(await page.locator('.pr-withdraw-actions').count(),0);
        assert(await page.locator('.modal-footer > button').isVisible());
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
