'use strict';
// Browser regression with local jQuery and Chromium. Run with:
// PRISMA_JQUERY=/usr/share/javascript/jquery/jquery.min.js PRISMA_CHROMIUM=/usr/bin/chromium node intranet/tests/consulta-alumne-v12-paritat.test.cjs
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync(path.join(__dirname,'..',f),'utf8');
const js=read('public/js/alumnes-mostrar-alumne.js');
const legacy=read('app/Intranet.php');
const academic=read('app/IntranetEnrollmentAcademicReader.php');
const cert=read('app/IntranetAcademicCertificateService.php');
assert(legacy.includes("$readOnly = !$descarrega || $returnPrintHtmlOnly;"));
assert(legacy.includes("$conWeb2 = $readOnly ? new ConnexioWeb() : new LegacyConnexioWeb();"));
assert(cert.split('public static function assertEligible')[1].split('public static function')[0].includes('new ConnexioWeb()'));
assert(cert.includes("new LegacyConnexioWeb('CERTIFICATE')"));
assert(cert.includes('$db->prepareIndependent($sql)'));
assert(!academic.includes('/private/config/parametres-connexio-moodle.php'));
assert(legacy.includes("class='d-none'>"));
assert(!js.includes('cells.length !== 7'));
assert(js.includes("var actions = info.closest('td')"));
if (!process.env.PRISMA_JQUERY || !process.env.PRISMA_CHROMIUM) {
    console.log('V12 parity: static contracts PASS; browser fixture skipped (set PRISMA_JQUERY and PRISMA_CHROMIUM)');
} else {
    const {chromium}=require('playwright');
    const functions=js.slice(js.indexOf('function setV12OutlineIcon('),js.indexOf('// One scoped summary per student.'));
    const money=js.slice(js.indexOf('function moneyView('),js.indexOf('function academicTabs('));
    const row=(id)=>'<tr><td>I</td><td>2026</td><td>12</td><td>101</td><td><span>INSCRIT</span></td><td>Curs</td><td><button class="cns-academic-enrollment" id="info-academic-'+id+'">info</button><i class="cns-factura-hide" id="factura-'+id+'"></i></td><td class="d-none">I</td></tr>';
    const table=id=>'<div><table><tbody>'+row(id)+'</tbody></table></div>';
    (async()=>{
        const browser=await chromium.launch({executablePath:process.env.PRISMA_CHROMIUM,headless:true,args:['--no-sandbox']});
        try {
            const page=await browser.newPage();
            await page.setContent('<meta name="prisma-uc007-invoice-entry"><div id="resultats-cerca"><button id="mostra-tots-registres"></button><div class="regCursos" id="tots-cursos"><p class="titol-apartat">Registres</p>'+table(42)+table(43)+'</div></div><div id="prisma-academic-title"></div><div id="body"><nav></nav><div id="prisma-academic-course"><p class="titol-apartat">Curs</p></div><div id="payment"><p class="titol-apartat">Pagament</p></div></div>');
            await page.addScriptTag({path:process.env.PRISMA_JQUERY});
            await page.addScriptTag({content:`var calls=[], academicEnrollmentId='42', personalEditor=null, personalSaveInFlight=false;
            function mutationBusy(){return false;} function decorateProfileSections(){} function navigationAllowed(){return true;}
            function openAcademicDetail(...a){calls.push(a);} function closeAcademicDetail(){calls.push('close');}
            function economicHistoryPanel(payment){return {panel:$('<section id="history"></section>').appendTo(payment),load:()=>calls.push('history')};}
            function renderRefunds(){ $('.v3-refund-panel').text('Expedient verificat'); }
            `+functions+money});
            await page.evaluate(()=>decorateStudent());
            assert.equal(await page.locator('#mostra-tots-registres').textContent(),'Mostra tots els registres (2)');
            assert.equal(await page.locator('td.v3-actions .v3-wallet').count(),2);
            assert.equal(await page.locator('td.v3-actions button.cns-factura:not([disabled])').count(),2);
            assert.equal(await page.locator('td.d-none .v3-wallet').count(),0);
            assert.equal(await page.locator('#tots-cursos').getAttribute('hidden'),'');
            await page.evaluate(()=>toggleEnrollmentGroups.call(document.getElementById('mostra-tots-registres')));
            await page.locator('td.v3-actions .v3-wallet').nth(1).click();
            assert.deepEqual(await page.evaluate(()=>calls[0]),['43',false,'money']);
            await page.locator('.v3-fold').click();
            assert.equal(await page.locator('.v3-rows').getAttribute('hidden'),'');
            await page.evaluate(()=>moneyView($('#body'),$('#body nav'),$('#payment'),true));
            assert.equal(await page.locator('.v3-money').count(),1);
            assert.equal(await page.locator('.v3-money .v3-refund-panel').textContent(),'Expedient verificat');
            assert.equal(await page.locator('.v3-money #history').count(),1);
            assert.equal(await page.locator('[data-wallet-action]').count(),6);
            assert.match(await page.locator('.v3-money .alert-warning').textContent(),/WEB de pagament no està disponible/);
            await page.getByText('Tornar a Consulta alumne',{exact:true}).click();
            assert.deepEqual(await page.evaluate(()=>calls.slice(1)),['history','close']);
            console.log('V12 parity: real Chromium DOM fixture PASS (legacy eighth cell, groups, exact IDs, partial money view)');
        } finally { await browser.close(); }
    })().catch(e=>{console.error(e);process.exitCode=1;});
}
