'use strict';
// Static + executable filter regression. Optional Chromium fixture below uses
// the real jQuery, DOM nodes and scoped stylesheet, with invented test records only.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync(path.join(__dirname,'..',f),'utf8');
const js=read('public/js/alumnes-mostrar-alumne.js'),css=read('public/css/alumnes-mostrar-alumne.css');
const collect=js.slice(js.indexOf('function collectFilters('),js.indexOf('function searchedText('));
const values={dni:'TEST',email:'',cog:'Example',tel:'600000000',nom:'Noelle'};
for(const advanced of [false,true]) {
    const context={
        basicFields:{dni:'dni',email:'email',cog:'cog',tel:'tel'},
        advancedFields:{nom:'nom'},advancedSelects:{any:'any'},
        val:s=>values[s]||'',selected:()=>'', $:Object.assign(()=>({is:()=>advanced}),{
            each:(o,f)=>Object.entries(o).forEach(([k,v])=>f(k,v))
        })
    };
    const result=vm.runInNewContext(collect+'; JSON.stringify(collectFilters())',context);
    assert.deepEqual(JSON.parse(result),advanced?{dni:'TEST',cog:'Example',nom:'Noelle'}:{dni:'TEST',cog:'Example',tel:'600000000'});
}
assert(js.includes("$('#consulta-alumne-status, #consulta-alumne-search-warning').insertAfter(card)"));
assert(js.includes('v12-back-to-results')&&js.includes('showList(currentIds, listOrder, listAscending)'));
assert(css.includes('.regCursos[hidden]')&&css.includes('.v12-native-field[hidden]'));
assert(css.includes('font-size:23px!important')&&css.includes('font-size:15px!important'));
for(const k of ['lightBlue','lightPurple','lightOrange','lightGreen','v3-amber']) assert(css.includes(k));
assert(js.includes("!grouped.find('.alert-warning').length"));
// Real browser-independent contract for exact current list membership:
// duplicates, redirected/malformed responses and foreign identities never
// become actionable after an otherwise successful HTTP response.
const eligibility=js.slice(js.indexOf('function selectableIdentity('),js.indexOf('function showStudent('));
const ctx=vm.createContext({});
vm.runInContext(eligibility,ctx);
for(const id of ['TEST-1','test-1','00123','A/1.2']) assert.equal(ctx.selectableIdentity(id),true);
for(const id of [' TEST-1','TEST-1 ','TEST@1',123,'', 'A'.repeat(33)]) assert.equal(ctx.selectableIdentity(id),false);
assert.equal(ctx.verifiedListIds(['A','B'],['B'],'1'),true);
assert.equal(ctx.verifiedListIds(['A','B'],[],'0'),true);
for(const [actual,reported] of [[['A','A'],'2'],[['a'],'1'],[['C'],'1'],[['A'],'2'],[['A'],undefined]])
    assert.equal(ctx.verifiedListIds(['A','B'],actual,reported),false);
assert(js.includes("viewReadFailed('student', errorMessage")&&js.includes("viewReadFailed('list', errorMessage"));
assert(js.includes("notice(successMessage || '', false)"));
assert(js.includes('response.unselectable_identity_count')&&js.includes('v12-retry-results'));
assert(css.includes('.v12-view-recovery')&&css.includes('.v12-recovery-enrollment-table'));
console.log('V12 main screen: normal/advanced filter behavior and source contracts PASS');
if (!process.env.PRISMA_JQUERY || !process.env.PRISMA_CHROMIUM) {
    console.log('V12 main screen: browser fixture not executed; requires PRISMA_JQUERY and PRISMA_CHROMIUM');
} else {
    const {chromium}=require('playwright');
    const functions=js.slice(js.indexOf('function decorateStudent()'),js.indexOf('// One scoped summary per student.'));
    const row=(id,type,state,flag='')=>'<tr class="'+flag+'"><td><button class="prisma-enrollment-kind '+type+'"><i>person</i></button></td><td>2026</td><td>12</td><td>EX</td><td><span>'+state+'</span></td><td>Curs de prova</td><td><button class="cns-academic-enrollment" id="info-academic-'+id+'">info</button><i class="canvi-curs-hide" title="Canvi no disponible"></i><i class="donar-baixa-hide" title="Baixa no disponible"></i><i class="cns-factura-hide" id="factura-'+id+'"></i><i class="cns-certificat-hide" id="certificat-'+id+'"></i></td><td class="d-none">I</td></tr>';
    const r1=row(41,'lightBlue','INSCRIT'),r2=row(42,'lightPurple','NO INSCRIT','text-danger'),r3=row(43,'lightOrange','BAIXA');
    const group=(id,title,rows)=>'<div id="'+id+'" class="regCursos d-flex">'+(rows?'<p class="titol-apartat">'+title+'</p><div><table><thead><tr>'+['Tipus','Any','Mes','Curs','Inscrit','Títol','Accions'].map(s=>'<th>'+s+'</th>').join('')+'</tr></thead><tbody>'+rows+'</tbody></table></div>':'')+'</div>';
    (async()=>{
        const browser=await chromium.launch({executablePath:process.env.PRISMA_CHROMIUM,headless:true,args:['--no-sandbox']});
        try {
            const page=await browser.newPage({viewport:{width:1440,height:900}});
            await page.setContent('<body data-consulta-alumne-shell="1"><div id="consulta-alumne-content"><div id="resultats-cerca"><button id="mostra-tots-registres"></button>'+
                group('tots-cursos','Totes',r1+r2+r3)+group('cursos-pendents','Pendents',r2)+group('cursos-actius','Actives',r1)+group('cursos-acabats','Acabades','')+group('cursos-congelats','Congelades','')+'</div></div></body>');
            await page.addStyleTag({content:'.d-flex{display:flex!important}.d-none{display:none!important}'+css});
            await page.addScriptTag({path:process.env.PRISMA_JQUERY});
            await page.addScriptTag({content:'function decorateProfileSections(){} function navigationAllowed(){return true;} function openAcademicDetail(){} '+functions});
            await page.evaluate(()=>{decorateStudent();$('#mostra-tots-registres').on('click',toggleEnrollmentGroups);});
            assert.equal(await page.locator('#cursos-altres tbody tr').count(),1);
            assert.equal(await page.locator('#cursos-altres .v3-state').textContent(),'BAIXA');
            assert.equal(await page.locator('#cursos-actius .v3-green').count(),1);
            assert.equal(await page.locator('#cursos-pendents .v3-amber').count(),1);
            assert.equal(await page.locator('#cursos-pendents .v12-row-danger').count(),4);
            assert.equal(await page.locator('#cursos-altres .v12-action-strip button').count(),6);
            assert.equal(await page.locator('#cursos-altres .canvi-curs-hide').isDisabled(),true);
            assert.equal(await page.locator('#cursos-altres .cns-factura').isDisabled(),true);
            assert.equal(await page.locator('#tots-cursos').isVisible(),false);
            assert.equal(await page.locator('#cursos-acabats').isVisible(),false);
            await page.locator('#mostra-tots-registres').click();
            assert.equal(await page.locator('#tots-cursos').isVisible(),true);
            assert.equal(await page.locator('#cursos-actius').isVisible(),false);
            await page.locator('#mostra-tots-registres').click();
            assert.equal(await page.locator('#tots-cursos').isVisible(),false);
            assert.equal(await page.locator('#cursos-acabats').isVisible(),false);
            assert.equal(await page.locator('#cursos-altres').isVisible(),true);
            await page.setViewportSize({width:390,height:844});
            const sizes=await page.locator('#cursos-altres .v3-rows').evaluate(el=>({view:el.clientWidth,scroll:el.scrollWidth}));
            assert(sizes.scroll>sizes.view,'Narrow tables scroll inside their own card');
            console.log('V12 main screen browser fixture PASS (canonical grouped rows, disabled actions, table scroll)');
        } finally {await browser.close();}
    })().catch(e=>{console.error(e);process.exitCode=1;});
}
