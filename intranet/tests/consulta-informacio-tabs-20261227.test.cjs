const assert = require('node:assert/strict');
const test = require('node:test');
const read = path => require('node:fs').readFileSync(require('node:path').join(__dirname,'..',path),'utf8');
const js = read('public/js/alumnes-mostrar-alumne.js');
const php = read('app/IntranetEnrollmentAcademicReader.php');
test('Enrollment discount lives only in the registration tab',()=>{
    assert.ok(js.includes("registration.append(discount)"));
    assert.ok(js.includes("discount.toggleClass('v3-off', index !== 2)"));
    assert.ok(js.includes("PrismaDiscountSummary.mountContext(enrollmentContext[0], id, current)"));
    assert.ok(js.includes("#prisma-academic-enrollment .info-discount"));
});
test('Delayed Moodle links check enrollment status and withdrawal too',()=>{
    assert.ok(php.includes("'MOODLE_USERNAME','INSCRIT','DATA_BAIXA'"));
    assert.ok(php.includes('AS MOODLE_USERNAME,`INSC CURS` AS INSCRIT,DATA_BAIXA FROM'));
    assert.ok(php.includes('campusFingerprint($fresh[0])'));
});
test('Each enrollment tab owns its editor while payment keeps its independent owner access',()=>{
    assert.ok(js.includes("['Curs', 'Dades personals', 'Inscripció', 'Pagament']"));
    assert.ok(js.includes("if (!infoEditorAllowsTab(personalEditor, index))"));
    assert.ok(js.includes("moneyView(body, nav, payment, initial === 'money')"));
    assert.ok(js.includes("Edita les dades d’inscripció"));
});

test('Stale Moodle identity requires rereading WEB instead of repeating an obsolete fingerprint',()=>{
    const failure=js.slice(js.indexOf('if (_ && _.status === 409)',js.indexOf('function loadCampus()')));
    assert.match(failure.slice(0,480),/offerReload\(campus, undefined, 'Actualitza la matrícula'\);\s+return;/);
    assert.ok(js.includes('!current() || !region[0].isConnected || mutationBusy()'));
});
test('Payment retry only for partial reads, with no economic command',()=>{
    assert.ok(js.includes("paymentContext.is('#prisma-academic-payment-pending')"));
    assert.ok(js.includes("offerReload(paymentContext, 'payment'"));
    const reload=js.slice(js.indexOf('function offerReload('),js.indexOf('var campus=$body.find'));
    assert.match(reload,/openAcademicDetail\(id, false, tab\)/);
    assert.doesNotMatch(reload,/write\(/);
});
test('Scope resume to the selected enrollment, independent of nested tab bars',()=>{
    assert.ok(js.includes("context.infoTab === '2'"));
    assert.ok(js.includes("buttons[next].attr('aria-pressed') === 'true'"));
});

test('The payment owner fallback keeps its ID and receives the same scoped read retry',()=>{
    assert.ok(php.includes('$paymentHtml===IntranetEnrollmentPaymentReader::unavailable()'));
    assert.ok(php.includes('id="prisma-academic-payment" data-info-payment-unavailable="1"'));
    assert.ok(js.includes("paymentContext.attr('data-info-payment-unavailable') === '1'"));
    assert.equal(js.split("offerReload(paymentContext, 'payment'").length,2);
});
test('Duplicate Moodle courses and users are distinct from absent records',()=>{
    assert.ok(php.includes("if (count($courses)>1) return ['status'=>'ambiguous']"));
    assert.ok(php.includes("if (count($users)>1) $result['user_ambiguous']=true"));
    assert.ok(php.includes('Hi ha més d’un curs') && php.includes('Hi ha més d’un usuari'));
});

test('Only a complete, ordered set of four Moodle slots replaces the course links',()=>{
    const {element,slot,fixture,documentFor}=require('./fixtures/consulta-informacio-campus.cjs');
    const disabled=[0,1,2,3].map(i=>slot(i));
    const ready=[0,1,2,3].map(i=>slot(i,true));
    const course=[slot(0,true),slot(1),slot(2),slot(3,true)];
    const good=[fixture(disabled),fixture(disabled,{retry:true}),fixture(ready),fixture(course)];
    const bad=[fixture([]),fixture([ready[0]]),fixture([ready[0],ready[0],ready[2],ready[3]]),
        fixture([ready[1],ready[0],ready[2],ready[3]]),fixture([...ready,slot(3)]),
        fixture([ready[0],slot(1),slot(2),slot(3)]),fixture([slot(0),ready[1],ready[2],slot(3)]),
        fixture([slot(0,true,{href:'https://example.invalid/user/index.php?id=17'}),...ready.slice(1)]),
        fixture([slot(0,true,{href:'https://campus.prisma.cat/course/view.php?id=17'}),...ready.slice(1)]),
        fixture([element('BUTTON',{'aria-label':'Usuaris inscrits al Moodle',type:'button'}),...disabled.slice(1)]),
        fixture([element('A',{'aria-label':'Usuaris inscrits al Moodle'}),...ready.slice(1)]),
        fixture(ready,{extra:[element('P',{},[slot(3,true)])]}),fixture(ready,{extra:[element('DIV')]})];
    const start=js.indexOf('function validCampusResponse(');
    const valid=require('node:vm').runInNewContext('('+js.slice(start,js.indexOf('req.done(',start)).trim()+')',
        {document:documentFor(...good,...bad)});
    const opening='<div data-info-campus-links="1"';
    const end='<!--info-campus-end-->';
    assert.ok(php.includes(opening) && php.includes(end));
    for (const value of [null,undefined,'','<html>Login</html>',opening+'>',end, ...bad.map(f=>f.html)])
        assert.equal(valid(value),false, String(value));
    for(const f of good) assert.equal(valid(' '+f.html+' '),true);
    assert.match(js,/if \(!validCampusResponse\(links\)\) \{\s*campusFailure\(\);\s*return;\s*\}\s*campus\.html\(links\)/);
});
test('Identity correction is inside the authorized personal editor, not on the read-only profile',()=>{
    const editor=js.slice(js.indexOf('function startPersonalEdit('),js.indexOf('function savePersonalEdit('));
    assert.ok(editor.includes("identityEnabled && (scope==='general' || (scope==='enrollment' && context.infoTab==='1'))"));
    assert.ok(editor.includes(".text('Corregir DNI / correu')"));
    assert.ok(editor.includes("appendTo(section.find('#prisma-personal-editor-actions'))"));
    assert.ok(editor.includes('if (dirty)') && editor.includes('clearPersonalEditor();') && editor.includes('startIdentityPreview(scope,!!projectionRead)'));
    assert.ok(!js.includes('Corregeix identitat acadèmica (històric preservat)'));
    assert.ok(js.includes("editButton.attr('aria-label',index === 2 ? 'Edita les dades d’inscripció'"));
    assert.ok(!js.includes("enrollment.find('.prisma-edit-enrollment').text("));
});

test('The full academic response must end with the selected enrollment marker',()=>{
    const start=js.indexOf('function validEnrollmentResponse(');
    const valid=require('node:vm').runInNewContext('('+js.slice(start,js.indexOf('        if (noteMutationInFlight',start)).trim()+')');
    const marker='<!--info-enrollment-17-end-->';
    assert.equal(valid('<section>Complete</section>'+marker,17),true);
    for(const html of [null,'','<html>Login</html>','<section>Partial', '<section>Other</section><!--info-enrollment-18-end-->',marker+'trailing'])
        assert.equal(valid(html,17),false);
    assert.match(js,/if \(!kindOnly && !cancellationOnly && !validEnrollmentResponse\(html,id\)\) \{\s*showReadFailure\(/);
    const endpoint=read('app/ajax/alumnes/consulta.php');
    const branch=endpoint.slice(endpoint.indexOf("if ($action === 'enrollment_academic')"),endpoint.indexOf("if ($action === 'notes')",endpoint.indexOf("if ($action === 'enrollment_academic')")));
    assert.match(branch,/echo \$html \. '<!--info-enrollment-' \. \$id \. '-end-->'/);
});
test('Academic read is bounded and independent Moodle reads do not block WEB details',()=>{
    assert.match(js,/timeout: background \? 18000 : \([^\n]*'enrollment_academic'\]\.includes\(action\) \? 25000 : 0/);
    assert.match(js,/read\('enrollment_campus',\{id:id,dni:dni,fingerprint:campus.attr\('data-campus-fingerprint'\)\},true\)/);
    assert.match(js,/global: !background/);
});

test('The reference layout keeps the exact selected enrollment identity and Web status in the header',()=>{
    const context=js.slice(js.indexOf('function decorateInfoContext('),js.indexOf('function arrangeInfoPayment('));
    for (const id of ['nom','cognoms','codi_curs','inscrit']) assert.ok(context.includes('#prisma-academic-field-'+id));
    assert.ok(php.includes("'CODI CURS'=>'codi_curs'") && php.includes("'INSCRIPCIÓ'=>'inscrit'"));
    assert.match(context,/\$\('#prisma-academic-context'\)\.text\(context\)/);
    assert.ok(context.includes('Matrícula seleccionada'));
    assert.doesNotMatch(context,/\.html\(|\bread\(|\bwrite\(/);
});
test('Curs and Pagament reuse existing authorized controls, not mock commands',()=>{
    const campus=php.slice(php.indexOf('private static function renderCampus'),php.indexOf('private static function renderCourseLink'));
    assert.ok(campus.includes('info-course-access-list') && campus.includes('self::renderMoodleLinks($campus,$technicalNotices)') && campus.includes('self::renderCourseLink($edition)'));
    const layout=js.slice(js.indexOf('function arrangeInfoPayment('),js.indexOf('function academicTabs('));
    assert.ok(layout.includes("amountGroup.find('.field-wrap').length === 2"));
    assert.ok(layout.includes("payment.children('.prisma-edit-payment')") && layout.includes("append(entries,links)"));
    assert.doesNotMatch(layout,/append\(topActions\)|append\(.*v3-wallet/);
    assert.doesNotMatch(layout,/\.clone\(|\.remove\(|\bread\(|\bwrite\(|\.attr\('href'/);
    assert.match(js,/mountReminder\(payment\);\s*arrangeInfoPayment\(payment\);/);
});
test('Only the information tabs receive the V3 design: reference colors, four-column groups and responsive actions',()=>{
    const css=read('public/css/alumnes-mostrar-alumne.css');
    const info=css.slice(css.indexOf('/* Consulta informació · only this enrollment modal */'),css.indexOf('/* Verified WEB membership'));
    assert.match(info,/\.info-enrollment-tabs button\[aria-pressed=true\]\{background:#e5f1fc;color:#195589;box-shadow:inset 0 -3px #267ab0\}/);
    assert.match(info,/\.info-enrollment-tabs button\{color:#195589;background:white/);
    assert.ok(info.includes('grid-template-columns:repeat(4,minmax(0,1fr))'));
    assert.ok(info.includes('grid-template-columns:repeat(2,minmax(0,1fr))') && info.includes('@media(max-width:420px)'));
    assert.ok(info.includes('.info-payment .info-payment-amount-source {display:none!important}') && info.includes('.info-payment > .v3-wallet'));
    assert.ok(info.includes('.info-course-access-list') && info.includes('border-top:1px solid #dbe5e9'));
});

test('Modificar preu reuses only the existing PAY terms editor and keeps the wallet entry direct',()=>{
    const layout=js.slice(js.indexOf('function arrangeInfoPayment('),js.indexOf('function academicTabs('));
    assert.match(layout,/termsAvailable = canEdit && edit.length === 1/);
    assert.ok(layout.includes('[data-terms="1"]') && layout.includes("startPersonalEdit('payment', true)"));
    assert.ok(js.includes("if (focusTerms) context.section.find('.v3-price-edit input').first().trigger('focus')"));
    assert.match(js,/payment.children\('\.titol-apartat'\)\.after\(opener\)/);
    assert.doesNotMatch(layout,/\.clone\(|\bread\(|\bwrite\(/);
});

test('The enrollment edit screen cannot change tabs before save or cancel',()=>{
    const start=js.indexOf('function infoEditorAllowsTab(');
    const end=js.indexOf('function academicTabs(',start);
    const vm=require('node:vm');
    const functions=vm.runInNewContext(js.slice(start,end)+';({infoEditorAllowsTab,infoEnrollmentFieldOnTab})');
    const allowed=functions.infoEditorAllowsTab;
    for(const index of [0,1,2,3]){
        assert.equal(allowed(null,index),true);
        assert.equal(allowed({scope:'general'},index),true);
        assert.equal(allowed({scope:'enrollment',infoTab:'1'},index),index===1);
        assert.equal(allowed({scope:'enrollment',infoTab:'2'},index),index===2);
        assert.equal(allowed({scope:'enrollment',identityPreview:true,infoTab:'1'},index),index===1);
        assert.equal(allowed({scope:'payment'},index),index===3);
        assert.equal(allowed({scope:'enrollment'},index),false);
    }
    for(const tab of ['1','2',undefined,'0']) for(const group of ['1','2',undefined,'0'])
        assert.equal(functions.infoEnrollmentFieldOnTab(tab,group), ['1','2'].includes(tab)&&tab===group);
});
test('Only controls from the selected enrollment group are created, submitted and restored',()=>{
    const start=js.indexOf('function startPersonalEdit(');
    const end=js.indexOf('function savePersonalEdit(',start);
    const editor=js.slice(start,end);
    assert.ok(editor.includes("context.infoTab = section.attr('data-info-tab')"));
    assert.match(editor,/if \(scope === 'enrollment'\) \{\s*var groupTab = target\.closest\('\.v12-field-group'\)\.attr\('data-tab'\);\s*if \(!infoEnrollmentFieldOnTab\(context.infoTab, groupTab\)\) return;/);
    assert.ok(editor.indexOf('infoEnrollmentFieldOnTab(context.infoTab, groupTab)')<editor.indexOf('context.fields.push'));
    assert.ok(editor.includes('En aquesta pestanya no hi ha camps editables'));
    assert.ok(editor.includes("if (scope === 'enrollment') context.section.find('.prisma-personal-control').first().trigger('focus')"));
    const save=js.slice(end,js.indexOf('function academicModal(',end));
    assert.ok(save.includes('context.fields.forEach'));
    assert.ok(save.includes("context.infoTab === '2' ? 'enrollment' : 'identity'"));
    assert.ok(save.includes("openAcademicDetail(context.id, false, tab, receipt)"));
    assert.ok(js.includes("context.section.attr('data-info-tab') === context.infoTab"));
});

test('The information editor footer follows the reference action order without changing general profile order',()=>{
    assert.ok(js.includes("scope === 'general' ? saveAction + cancelAction : cancelAction + saveAction"));
    const css=read('public/css/alumnes-mostrar-alumne.css');
    const start=css.indexOf('#prisma-modal-academic-enrollment :is(.v3-enrollment,.info-payment) #prisma-personal-editor-actions {');
    assert.notEqual(start,-1);
    assert.ok(css.slice(start, start+240).includes('justify-content:flex-end'));
});

test('The approved reference density is scoped and the tabs retain their real controls',()=>{
    const css=read('public/css/alumnes-mostrar-alumne.css');
    const list=css.slice(css.indexOf('/* V12 main screen:'),css.indexOf('/* Gestió de diners: only'));
    assert.match(list,/max-width:1160px; margin-inline:auto/);
    assert.match(list,/font-size:10px!important; padding:9px 6px!important/);
    assert.match(list,/font-size:13px!important; line-height:1.45; padding:9px 6px!important/);
    assert.doesNotMatch(list,/\.v12-row-danger\s*\{color:/);
    assert.match(list,/font-size:11px!important; font-weight:600; line-height:1.35/);
    assert.ok(css.includes('modal-content:has(.info-enrollment-tabs:not(.v3-off))'));
    assert.ok(css.includes('background:#145680!important;padding:18px 28px!important'));
    assert.ok(css.includes('data-info-columns="2"') && css.includes('data-info-columns="3"'));
    assert.ok(js.includes("infoOutlineIcon(['Book','Contact','Clipboard','Card'][i])"));
    assert.ok(js.includes("month.attr('data-v12-month-number',rawMonth)"));
    assert.ok(js.includes('class="v12-action-unavailable" disabled'));
});
test('Payment metadata displays the actual attributed methods and preserves warnings and explanations',()=>{
    const payment=read('app/IntranetEnrollmentPaymentReader.php');
    assert.match(payment,/if \(\$heading === 'Dades del pagament'\)/);
    assert.ok(payment.includes('v12-field-label">MÈTODE') && payment.includes("($unavailable!==[] ? 'No disponible' : 'Pendent de conciliar') : 'No acreditat') : implode(' · ', $names)"));
    assert.ok(payment.includes('Atribució pendent de conciliar:') && payment.includes('role="status"'));
    assert.ok(payment.includes('Origen dels imports WEB') && payment.includes('Evidència dels mètodes de pagament'));
    assert.ok(js.includes('Number.isSafeInteger(best.pending_cents)&&best.pending_cents>0'));
    assert.ok(js.includes('proof.pending_cents>0&&') && js.includes('otherWalletSources(id,snapshot.ids,snapshot.available,snapshot.scopes).count>0'));
    assert.ok(read('public/css/alumnes-mostrar-alumne.css').includes('.info-payment-pending-pill:empty + .info-payment-other-pill'));
});
