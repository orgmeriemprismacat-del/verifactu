'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const read=p=>fs.readFileSync(path.resolve(__dirname,'../..',p),'utf8');
const js=read('intranet/public/js/facturacio-crear-factura-manual.js');
const html=read('intranet/app/pages/facturacio-crear-factura-manual.php');
const css=read('intranet/public/css/facturacio-crear-factura-manual.css');
const endpoint=read('intranet/app/ajax/facturacio/facturaManual.php');
const readModel=read('intranet/app/ManualInvoiceEnrollmentReadModel.php');
const journal=read('intranet/app/ManualInvoiceEnrollmentSelection.php');
for(const c of ['NAME','SURNAME','DNI','PHONE','IDPAG','SCHOOL'])assert.match(html,new RegExp('value="'+c+'"'));
const form=html.split('id="manual-enrollment-search-form"')[1].split('</form>')[0];
assert.equal((form.match(/type="submit"/g)||[]).length,1,'one search button');
assert.match(form,/id="manual-enrollment-filter"/);
assert.match(form,/value="ALL" selected>Totes les inscripcions/);
assert.match(form,/value="PENDING">Amb pagaments pendents/);
assert.match(form,/value="EXISTING">Amb cobraments existents/);
assert.doesNotMatch(form,/manual-enrollment-historical-btn/);
assert.match(js,/enrollmentFilter.addEventListener\('change',clearEnrollmentSearch\)/);
assert.match(js,/searchEnrollments\(enrollmentFilter.value\)/);
assert.match(css,/manual-enrollment-filter-field\[hidden\]/);
const section=endpoint.split("} elseif (in_array($action,['SEARCH_ENROLLMENTS','SEARCH_HISTORICAL_ENROLLMENTS','SEARCH_TPV_HANDOFF'],true)")[1].split("} elseif ($action==='SEARCH_ENTITY')")[0];
assert.match(section,/ManualInvoiceEnrollmentSelection::remember/);
assert.match(section,/new ConnexioWeb\(\)/);
assert.doesNotMatch(section,/new LegacyConnexioWeb\(\)/);
assert.match(section,/IntranetTpvManualHandoff::resolve/);
assert.match(section,/IntranetSectionAccess::authorize\(true,'\/facturacio\/analitzador-tpv\/'\)/);
assert.match(section,/IntranetTpvManualHandoff::mergeSearches/);
assert.match(section,/IntranetTpvManualHandoff::suggest/);
assert.match(js,/SEARCH_TPV_HANDOFF/);
assert.match(js,/selectEnrollment\(data.suggested_scope_key,true,true\)/);
assert.match(js,/select.value='TPV';sync\(\);reference.value=tpvHandoff.order/);
assert.match(section,/SEARCH_HISTORICAL_ENROLLMENTS/);
assert.match(section,/ManualInvoiceEnrollmentReadModel::filterForRequest\(\$input\)/);
assert.match(section,/->searchFiltered\(\$criterion,\$term,\$filter/);
assert.match(section,/matchesSpecialistFilter\(\$item,\$filter\)/);
assert.match(section,/if\(\$matches===null\)\{\$read\['requires_review'\]\+\+;continue;\}/);
assert.match(section,/\$selection\['historical_search'\]/);
assert.match(js,/callApi\('SEARCH_ENROLLMENTS',\{criterion,term,filter\}\)/);
assert.match(readModel,/\$historical\?'m\.PAGAMENT>0'/);
assert.match(js,/SEARCH_HISTORICAL_ENROLLMENTS/);
assert.match(section,/ManualInvoiceEnrollmentSelection::resolve/);
assert.match(section,/readEnrollmentFamilyHistory/);
assert.match(section,/authorizeManualInvoiceDiscovery/);
assert.doesNotMatch(section,/readEnrollmentDirectChargeMethods/);
assert.match(section,/ManualInvoiceRelatedInvoiceReadModel::read/);
assert.match(section,/array_column\(\$scope\['members'\],'enrollment_id'\)/);
assert.match(js,/Factures relacionades/);
assert.match(js,/cobrar\. Si hi ha import pendent, cal assignar-hi el cobrament/);
assert.match(section,/unset\(\$scope\['members'\],\$scope\['fingerprint'\],\$scope\['root_id'\]\)/);
assert.doesNotMatch(section,/registerPayment\(|issueInvoice\(|INSERT INTO|UPDATE inscripcions/);
assert.match(readModel,/IntranetEnrollmentKindReader::verifiedOrigins/);
assert.match(readModel,/can_issue_invoice'=>false,'can_register_payment'=>false/);
assert.match(journal,/hash_equals/);
assert.match(journal,/self::TTL/);
assert.match(js,/generation!==enrollmentGeneration\|\|detailGeneration!==enrollmentDetailGeneration/);
assert.match(js,/SELECT_ENROLLMENT_SCOPE/);
assert.match(js,/read|consulta/i);
for(const c of ['#fde6e7','#e5b7c2','#353232'])assert(css.includes(c));
new Function(js);
console.log('manual invoice enrollment search static checks: PASS');
const original=read('sif/src/Repository/ManualInvoiceOriginalPricingReader.php');
const economicApi=read('sif/public/api/students/economics.php');
const priceAction=economicApi.split("=== 'manual_invoice_original_pricing'")[1].split("=== 'gift_redemption_evidence'")[0];
assert.match(priceAction,/resolveFull\(\$actor\)/);
assert.match(priceAction,/development/);
assert.match(priceAction,/count\(\$payload\)!==2/);
assert.match(priceAction,/ManualInvoiceOriginalPricingReader/);
assert.doesNotMatch(priceAction,/issueInvoice\(|registerPayment\(/);
assert.match(original,/Uc023ManualCommercialSnapshotProducer::readOriginalPriceContext/);
assert.match(read('sif/src/Service/Uc023ManualCommercialSnapshotProducer.php'),/LegacyCourseSnapshotRepository/);
assert.match(original,/LegacyPackSnapshotRepository/);
assert.match(original,/Uc091FrozenGroupQuoteReader/);
assert.match(original,/assertCanonicalPrices/);
assert.doesNotMatch(original,/INSERT INTO|UPDATE inscripcions|registerPayment\(|issueInvoice\(/);
assert.match(section,/readManualInvoiceOriginalPricing/);
assert.match(section,/scope\['root_id'\]/);
assert.match(js,/Conceptes de la compra original/);
const manifest=JSON.parse(read('sif/config/pay-domain-deployment.json'));
for(const p of ['src/Repository/ManualInvoiceOriginalPricingReader.php','src/Repository/EnrollmentFamilyHistoryEvidenceReader.php','src/Repository/EnrollmentDirectChargeMethodReader.php'])
    assert.equal(manifest.sifFiles.filter(v=>v===p).length,1);
console.log('manual invoice original pricing boundary checks: PASS');

// Exercise the actual handoff search function in an isolated DOM double.
// The remaining manual workspace uses its established scope-selection and
// fiscal verification APIs; no network or economic command in this test.
(async()=>{
    const vm=require('node:vm');
    const start=js.indexOf('  async function searchEnrollments(');
    const end=js.indexOf("  document.getElementById('manual-enrollment-search-form').addEventListener",start);
    assert.ok(start>=0&&end>start);
    class Element {
        constructor(text=''){this.textContent=text;this.children=[];this.dataset={};this.hidden=false;this.value='';}
        append(...x){this.children.push(...x);}
        prepend(...x){this.children.unshift(...x);}
        setAttribute(){}
        addEventListener(){}
        remove(){}
    }
    const ids={};const get=id=>ids[id]??(ids[id]=new Element());
    const calls=[],selected=[],linked=new Element(),list=new Element();
    const scope={key:'I:12',kind:'CURS',subject:'Fixture',courses:['Formació'],idpag:12,can_issue_invoice:false,can_register_payment:false};
    const handoff={holder:'12345678X',concept:'Formació',order:'00001234',date:'2022-04-21',amount:'80.00',method:'TPV'};
    let suggested='I:12';
    const context={linked,issueRecoveryPending:false,issueDispatched:false,issueParked:false,linkedDispatching:false,tpvHandoff:null,suggestedTpvOrder:null,tpvHandoffHint:null,
        enrollmentCriterion:new Element(),enrollmentTerm:new Element(),enrollmentStatus:new Element(),
        enrollmentGeneration:0,enrollmentSearchButton:new Element(),enrollmentFilter:new Element(),enrollmentFilterField:new Element(),enrollmentSearchId:null,enrollmentList:list,
        document:{getElementById:get},node:(tag,text)=>new Element(text),
        clearEnrollmentSearch:()=>{context.enrollmentGeneration++;list.children=[];},
        projectedTotals:()=>new Element(),
        selectEnrollment:async(...args)=>{selected.push(args);},
        callApi:async(action,body)=>{calls.push([action,body]);return {status:'ENROLLMENT_CANDIDATES_READ_ONLY',scopes:[scope],search_id:'fixture',tpv_handoff:handoff,suggested_scope_key:suggested};}
    };
    vm.createContext(context);
    const badgeStart=js.indexOf('  function purchaseKindBadge(');
    const badgeEnd=js.indexOf('  function confirmedScope(',badgeStart);
    assert.ok(badgeStart>=0&&badgeEnd>badgeStart);
    vm.runInContext(js.slice(badgeStart,badgeEnd)+js.slice(start,end),context);
    await context.searchEnrollments('ALL','0123456789abcdef0123456789abcdef');
    assert.equal(calls[0][0],'SEARCH_TPV_HANDOFF');
    assert.equal(Object.keys(calls[0][1]).join(','),'handoff');
    assert.equal(context.enrollmentCriterion.value,'DNI');
    assert.equal(context.enrollmentTerm.value,handoff.holder);
    assert.equal(context.suggestedTpvOrder,handoff.order);
    assert.equal(context.tpvHandoff.amount,'80.00');
    assert.equal(context.tpvHandoff.date,'2022-04-21');
    assert.equal(selected.length,1);
    assert.equal(selected[0].join(','),'I:12,true,true');
    suggested=null;
    await context.searchEnrollments('ALL','0123456789abcdef0123456789abcdef');
    assert.equal(selected.length,1,'ambiguous or missing suggestion never auto-selects');
    assert.equal(list.children.length,1,'candidate remains selectable');
    context.enrollmentTerm.value='Fixture';
    for(const filter of ['ALL','PENDING','EXISTING']){
        context.enrollmentFilter.value=filter;
        await context.searchEnrollments(filter);
        assert.equal(calls.at(-1)[0],'SEARCH_ENROLLMENTS');
        assert.equal(calls.at(-1)[1].filter,filter);
        assert.equal(calls.at(-1)[1].criterion,'DNI');
        assert.equal(context.enrollmentFilter.value,filter);
        assert.equal(list.children.length,1);
    }
    context.enrollmentCriterion.value='INVOICE';
    context.enrollmentTerm.value='A2026/2967';
    await context.searchEnrollments('EXISTING');
    assert.equal(calls.at(-1)[1].filter,'ALL','exact lookup cannot inherit monetary filter');
    assert.equal(context.enrollmentFilter.value,'ALL');
    context.enrollmentCriterion.value='DNI';
    context.enrollmentTerm.value='Fixture';
    const originalApi=context.callApi;
    let resolve;
    context.callApi=()=>new Promise(r=>resolve=r);
    const oldSearch=context.searchEnrollments('PENDING');
    context.enrollmentFilter.value='EXISTING';
    context.clearEnrollmentSearch();
    resolve({status:'ENROLLMENT_CANDIDATES_READ_ONLY',scopes:[scope],search_id:'old'});
    await oldSearch;
    assert.equal(list.children.length,0,'changed filter invalidates stale response');
    context.callApi=originalApi;
    context.issueDispatched=true;context.issueParked=true;
    context.enrollmentTerm.value='Fixture';
    await context.searchEnrollments('ALL');
    assert.equal(calls.at(-1)[0],'SEARCH_ENROLLMENTS','parked case permits a read-only search');
    assert.equal(list.children.length,1);
    const actions=list.children[0].children[0].children[1];
    assert.equal(actions.children[0].hidden,true,'no operation selection while parked');
    assert.equal(actions.children[0].disabled,true);
    const before=calls.length;
    await context.searchEnrollments('ALL','0123456789abcdef0123456789abcdef');
    assert.equal(calls.length,before,'parked case cannot begin a handoff');
    console.log('PASS three filters, exact lookup, stale search invalidated, TPV handoff and parked read-only');
})().catch(error=>{console.error(error);process.exitCode=1;});
