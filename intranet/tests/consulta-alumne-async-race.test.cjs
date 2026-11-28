'use strict';
// Synthetic AJAX ordering regression test; no session, HTTP, real DOM or DB.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const code = fs.readFileSync(
    path.resolve(__dirname, '../public/js/alumnes-mostrar-alumne.js'),
    'utf8'
);
const values = new Map();
const handlers = new Map();
const pending = [];
const navigations = [];
const document = {};
const window = { location: { hash: '', pathname: '/alumnes/mostrar-alumne/', search: '', assign: url => navigations.push(url) }, bootstrap: { Modal: {getOrCreateInstance: () => ({ show() {}, hide() {} })} }, confirm: () => true };
const history = {
    replaceState(_state, _title, url) {
        // Real history.replaceState clears the hash when given a pathname.
        window.location.hash = url.startsWith('#') ? url : (url.includes('#') ? url.slice(url.indexOf('#')) : '');
    }
};

class Deferred {
    constructor(name) {
        this.name = name;
        this.readyState = 1;
        this.success = [];
        this.errors = [];
        this.finalizers = [];
        this.aborted = false;
    }
    done(fn) { this.success.push(fn); return this; }
    fail(fn) { this.errors.push(fn); return this; }
    always(fn) { this.finalizers.push(fn); return this; }
    resolve(payload) {
        this.readyState = 4;
        for (const fn of this.success) fn(payload);
        for (const fn of this.finalizers) fn();
        return this;
    }
    abort() {
        this.aborted = true;
        this.readyState = 4;
        for (const fn of this.errors) fn({}, 'abort');
        for (const fn of this.finalizers) fn();
    }
}
function $(key) {
    if (typeof key === 'function') { key(); return; }
    if (typeof key === 'object' && key !== document) {
        return {
            attr(name) { return name === 'id' ? key.mockid : (name === 'data-tipus' ? key.dataTipus : ''); },
            hasClass(name) { return (key.classes || []).includes(name); },
            prop() { return this; },
            closest() { return $(key); },
            text() { return ''; }
        };
    }
    const name = key === document ? 'document' : String(key);
    const element = {
        length: values.get(name + ':length') ?? (/\.prisma-gift-(consumed-verified|web-only)$/.test(name) ? 0 : 1),
        on(event, selector, handler) {
            if (typeof selector === 'function') { handler = selector; selector = ''; }
            handlers.set(name + ':' + event + ':' + selector, handler);
            return element;
        },
        html(value) {
            if (value === undefined) return values.get(name + ':html') || '';
            values.set(name + ':html', value);
            return element;
        },
        val(value) {
            if (value === undefined) return values.get(name + ':val') || '';
            values.set(name + ':val', value);
            return element;
        },
        text(value) {
            if (value === undefined) return values.get(name + ':text') || '';
            values.set(name + ':text', value);
            return element;
        },
        is() { return values.get(name + ':visible') === true; },
        empty() { values.set(name + ':html', ''); return element; },
        hide() { return element; },
        show() { return element; },
        prepend() { return element; },
        remove() { return element; },
        toggle() { return element; },
        toggleClass() { return element; },
        addClass() { return element; },
        removeClass() { return element; },
        append() { return element; },
        after() { return element; },
        stop() { return element; },
        find(selector) { return $(name + ' ' + selector); },
        filter() { return element; },
        prop() { return element; },
        attr(attribute, value) {
            if (name === 'meta[name="csrf-token-alumne-consulta"]' && attribute === 'content')
                return 'a'.repeat(64);
            if (value === undefined) return values.get(name + ':attr:' + attribute);
            values.set(name + ':attr:' + attribute, value);
            return element;
        },
        removeAttr(attribute) { values.delete(name + ':attr:' + attribute); return element; },
        hasClass() { return false; },
        trigger() { return element; },
        first() { return element; }
    };
    return element;
}
$.extend = (a, b) => Object.assign(a, b);
$.each = (object, fn) => {
    for (const [key, value] of Object.entries(object)) fn(key, value);
};
$.ajax = options => {
    if (options.url === '/ajax/menu.php') {
        // Exercise the writable certificate path with a synthetic authorized role.
        return { done(fn) { fn('2'); return this; }, fail() { return this; } };
    }
    if (options.data?.action === 'page') {
        return { done(fn) { fn('<div>PAGE</div>'); return this; }, fail() { return this; } };
    }
    const action = options.data?.action
        || (/\?action=([a-z_]+)/.exec(options.url)?.[1] || options.url);
    const request = new Deferred(action);
    request.options = options;
    pending.push(request);
    return request;
};

vm.runInNewContext(code, {jQuery: $, document, window, history});
function click(selector, id) {
    const handler = handlers.get('.mainpanel:click:' + selector);
    assert.equal(typeof handler, 'function', 'event handler ' + selector);
    handler.call(typeof id === 'object' ? id : {mockid: id || ''},
        { preventDefault() {}, stopPropagation() {} });
}
const result = () => values.get('#resultats-cerca:html');

values.set('#mostrar-alumne #dni:val', 'DNI-A');
click('#cercar-alumne');
const searchA = pending.at(-1);
values.set('#mostrar-alumne #dni:val', 'DNI-B');
click('#cercar-alumne');
const searchB = pending.at(-1);
assert.equal(searchB.name, 'search');
assert.equal(searchB.options.url, '/ajax/alumnes/consulta.php?action=search');
assert.equal(searchB.options.method, 'POST', 'search criteria must not be in URL');
assert.equal(searchB.options.headers['X-CSRF-Token'], 'a'.repeat(64));
assert.deepEqual(JSON.parse(searchB.options.data), {filters: {dni: 'DNI-B'}},
    'search filters are carried in JSON body only');
assert.equal(searchA.aborted, true, 'new search aborts older search');
searchB.resolve({ids: ['DNI-B']});
const studentB = pending.at(-1);
assert.equal(studentB.name, 'student');
assert.equal(studentB.options.url, '/ajax/alumnes/consulta.php?action=student');
assert.equal(studentB.options.method, 'POST');
assert.equal(studentB.options.headers['X-CSRF-Token'], 'a'.repeat(64));
assert.deepEqual(JSON.parse(studentB.options.data),
    {dni: 'DNI-B', cercaPer: 'RESULTATS DE LA CERCA PER DNI «DNI-B»'},
    'student DNI and query label are in the body, not the URL');
assert.equal(result(), '', 'old student details hidden as soon as B is requested');
studentB.resolve('<div>B STUDENT</div>');
assert.equal(result(), '<div>B STUDENT</div>');
searchA.resolve({ids: ['DNI-A']});
assert.equal(result(), '<div>B STUDENT</div>', 'late search may not show A');

click('#resultats-cerca .seleccionar', 'DNI-A');
const studentA = pending.at(-1);
assert.equal(result(), '', 'old B data cannot remain actionable while A loads');
assert.equal(window.location.hash, '', 'old DNI deep-link cleared during A loading');
click('#resultats-cerca .seleccionar', 'DNI-C');
const studentC = pending.at(-1);
assert.equal(studentA.aborted, true, 'new student aborts old student read');
studentC.resolve('<div>C STUDENT</div>');
studentA.resolve('<div>A STUDENT</div>');
assert.equal(result(), '<div>C STUDENT</div>', 'late student may not show A');
assert.equal(window.location.hash, '#/DNI-C', 'deep-link only set for loaded student C');

// General and enrollment personal editors use distinct row scopes.
values.set('#dades-personals #id-cercat:text', '16');
click('.prisma-edit-general');
const personal16 = pending.at(-1);
assert.equal(personal16.name, 'personal_fields');
assert.equal(personal16.options.method, 'POST');
assert.equal(personal16.options.dataType, 'json');
assert.equal(personal16.options.headers['X-CSRF-Token'], 'a'.repeat(64));
assert.deepEqual(JSON.parse(personal16.options.data), {scope: 'general', id: '16', dni: 'DNI-C'});
personal16.resolve({ok: true, id: '16', scope: 'general', fields: [
    {key:'nom', label:'Nom', value:'Nom anterior', max:50, editable:true, required:true},
    {key:'cognoms', label:'Cognoms', value:'Cognoms anteriors', max:50, editable:true, required:true},
]});
values.set('#prisma-personal-nom:val', 'Nom nou');
values.set('#prisma-personal-cognoms:val', 'Cognoms anteriors');
const savePersonal = handlers.get('document:click:#prisma-personal-save');
const cancelPersonal = handlers.get('document:click:#prisma-personal-cancel');
assert.equal(typeof savePersonal, 'function');
assert.equal(typeof cancelPersonal, 'function');
savePersonal();
const personalWrite = pending.at(-1);
assert.equal(personalWrite.name, 'personal_save');
assert.equal(personalWrite.options.method, 'POST');
assert.deepEqual(JSON.parse(personalWrite.options.data), {
    scope:'general', id:'16', dni:'DNI-C', changes:{nom:{old:'Nom anterior',value:'Nom nou'}}
}, 'Only the changed name is sent; surname stays separate');
const beforeRepeatPersonal = pending.length;
savePersonal();
assert.equal(pending.length, beforeRepeatPersonal, 'Double click cannot repeat personal save');
personalWrite.resolve({ok:true});
const afterPersonal = pending.at(-1);
assert.equal(afterPersonal.name, 'student');
afterPersonal.resolve('<div>C STUDENT REFRESHED</div>');
assert.equal(result(), '<div>C STUDENT REFRESHED</div>', 'Successful save re-reads same student');
click('.prisma-edit-general');
const canceledPersonal = pending.at(-1);
cancelPersonal();
assert.equal(canceledPersonal.aborted, true, 'Cancel aborts pending snapshot');
canceledPersonal.resolve({ok:true,id:'16',scope:'general',fields:[]});
const beforeCanceledSave = pending.length;
savePersonal();
assert.equal(pending.length,beforeCanceledSave,'Canceled snapshot cannot initiate a write');

// Academic modal uses a distinct READ-only POST, with student membership.
click('#resultats-cerca .cns-academic-enrollment', 'info-academic-17');
const detail17 = pending.at(-1);
assert.equal(detail17.name, 'enrollment_academic');
assert.equal(detail17.options.method, 'POST');
assert.equal(detail17.options.url, '/ajax/alumnes/consulta.php?action=enrollment_academic');
assert.equal(detail17.options.headers['X-CSRF-Token'], 'a'.repeat(64));
assert.deepEqual(JSON.parse(detail17.options.data), {id: '17', dni: 'DNI-C'});
click('#resultats-cerca .cns-academic-enrollment', 'info-academic-18');
const detail18 = pending.at(-1);
assert.equal(detail17.aborted, true, 'opening another enrollment aborts older detail');
detail18.resolve('<div>ACADEMIC 18</div>');
detail17.resolve('<div>STALE ACADEMIC 17</div>');
const academicBody = '#prisma-modal-academic-enrollment .modal-body:html';
assert.equal(values.get(academicBody), '<div>ACADEMIC 18</div>', 'late detail cannot replace current enrollment');
const editEnrollment = handlers.get('document:click:.prisma-edit-enrollment');
assert.equal(typeof editEnrollment, 'function');
editEnrollment();
const edit18 = pending.at(-1);
assert.equal(edit18.name, 'personal_fields');
assert.deepEqual(JSON.parse(edit18.options.data), {scope:'enrollment',id:'18',dni:'DNI-C'});
click('#resultats-cerca .cns-academic-enrollment', 'info-academic-19');
const detail19 = pending.at(-1);
assert.equal(edit18.aborted, true, 'New academic modal cancels older personal snapshot');
edit18.resolve({ok:true,id:'18',scope:'enrollment',fields:[]});
const beforeStalePersonal = pending.length;
savePersonal();
assert.equal(pending.length,beforeStalePersonal,'Stale academic editor cannot save');
const hideAcademic = handlers.get('document:hide.bs.modal:#prisma-modal-academic-enrollment');
assert.equal(typeof hideAcademic, 'function');
hideAcademic();
assert.equal(detail19.aborted, true, 'closing modal aborts detail');
detail19.resolve('<div>CLOSED ACADEMIC 19</div>');
assert.equal(values.get(academicBody), '', 'closed modal never receives late data');
click('#resultats-cerca .cns-academic-enrollment', 'info-academic-2147483648');
assert.equal(pending.at(-1), detail19, 'invalid ID does not trigger read');
// Correction editor: read/write membership, stale snapshots and uncertain writes.
const correctionEdit = handlers.get('document:click:.prisma-edit-academic-correction');
const correctionSave = handlers.get('document:click:#prisma-academic-correction-save');
assert.equal(typeof correctionEdit, 'function');
assert.equal(typeof correctionSave, 'function');
click('#resultats-cerca .cns-academic-enrollment', 'info-academic-301');
pending.at(-1).resolve('<div>ACADEMIC 301</div>');
correctionEdit();
const correction301 = pending.at(-1);
assert.equal(correction301.name, 'academic_correction_fields');
assert.equal(correction301.options.dataType, 'json');
assert.equal(correction301.options.method, 'POST');
assert.equal(correction301.options.headers['X-CSRF-Token'], 'a'.repeat(64));
assert.deepEqual(JSON.parse(correction301.options.data), {id:'301',dni:'DNI-C'});
click('#resultats-cerca .cns-academic-enrollment', 'info-academic-302');
pending.at(-1).resolve('<div>ACADEMIC 302</div>');
assert.equal(correction301.aborted, true);
const expectedCorrection = {state:'C',date:'2026-10-12 11:10:00',reason:'Original',who:'actor-test'};
correction301.resolve({ok:true,id:'301',expected:expectedCorrection});
const beforeStaleCorrection = pending.length;
correctionSave();
assert.equal(pending.length,beforeStaleCorrection);
correctionEdit();
pending.at(-1).resolve({ok:true,id:'302',expected:expectedCorrection});
assert.equal(values.get('#prisma-academic-correction-current:text'),'Original');
values.set('#prisma-academic-correction-note:val','Text corregit');
correctionSave();
const correctionWrite = pending.at(-1);
assert.equal(correctionWrite.name,'academic_correction_save');
assert.equal(correctionWrite.options.headers['X-CSRF-Token'],'a'.repeat(64));
assert.deepEqual(JSON.parse(correctionWrite.options.data),{id:'302',dni:'DNI-C',expected:expectedCorrection,note:'Text corregit'});
const beforeRepeatCorrection = pending.length;
correctionSave();
assert.equal(pending.length,beforeRepeatCorrection,'Duplicate click cannot repeat append');
// Simulate a lost response: error and finalizer run, no retry allowed.
correctionWrite.readyState = 4;
for (const fn of correctionWrite.errors) fn({status:503}, 'error');
for (const fn of correctionWrite.finalizers) fn();
correctionSave();
assert.equal(pending.length,beforeRepeatCorrection,'Unknown result requires a fresh snapshot');
cancelPersonal();
hideAcademic();
// Operator review: only a fresh, matching and explicitly attested intent.
const reviewEdit = handlers.get('document:click:.prisma-review-academic-correction');
const reviewSave = handlers.get('document:click:#prisma-academic-review-save');
assert.equal(typeof reviewEdit, 'function');
assert.equal(typeof reviewSave, 'function');
const op2024 = 'a'.repeat(32);
click('#resultats-cerca .cns-academic-enrollment', 'info-academic-401');
pending.at(-1).resolve('<div>ACADEMIC 401</div>');
reviewEdit();
const review401 = pending.at(-1);
assert.equal(review401.name, 'academic_correction_pending');
assert.equal(review401.options.dataType, 'json');
assert.equal(review401.options.headers['X-CSRF-Token'],'a'.repeat(64));
assert.deepEqual(JSON.parse(review401.options.data),{id:'401',dni:'DNI-C'});
click('#resultats-cerca .cns-academic-enrollment', 'info-academic-402');
pending.at(-1).resolve('<div>ACADEMIC 402</div>');
assert.equal(review401.aborted,true);
review401.resolve({ok:true,id:'401',pending:{operation:op2024,evidence:'MATCH_NEW'}});
let reviewCount = pending.length;
reviewSave();
assert.equal(pending.length,reviewCount,'Stale review cannot write');
reviewEdit();
pending.at(-1).resolve({ok:true,id:'402',pending:{operation:op2024,evidence:'DIVERGED'}});
reviewCount = pending.length;
reviewSave();
assert.equal(pending.length,reviewCount,'Diverged intent must remain pending');
cancelPersonal();
reviewEdit();
pending.at(-1).resolve({ok:true,id:'402',pending:{operation:op2024,evidence:'MATCH_OLD'}});
values.set('#prisma-academic-review-reference:val','bad reference');
reviewCount = pending.length;
reviewSave();
assert.equal(pending.length,reviewCount,'Invalid reference does not write');
values.set('#prisma-academic-review-reference:val','CASE-2024-01');
reviewSave();
const reviewWrite = pending.at(-1);
assert.equal(reviewWrite.name,'academic_correction_review');
assert.equal(reviewWrite.options.method,'POST');
assert.equal(reviewWrite.options.headers['X-CSRF-Token'],'a'.repeat(64));
assert.deepEqual(JSON.parse(reviewWrite.options.data),{id:'402',dni:'DNI-C',operation:op2024,evidence:'MATCH_OLD',reference:'CASE-2024-01'});
reviewCount = pending.length;
reviewSave();
assert.equal(pending.length,reviewCount,'Duplicate review click cannot write twice');
reviewWrite.readyState = 4;
for (const fn of reviewWrite.errors) fn({status:503}, 'error');
for (const fn of reviewWrite.finalizers) fn();
reviewSave();
assert.equal(pending.length,reviewCount,'Unknown review result cannot be repeated from old evidence');
cancelPersonal();
hideAcademic();
click('#resultats-cerca .cns-academic-enrollment', 'info-academic-20');
const detail20 = pending.at(-1);
// The type icon sends the selected enrollment ID, never IDPAG/type/gift code.
click('#resultats-cerca .prisma-enrollment-kind', 'enrollment-kind-21');
const kind21 = pending.at(-1);
assert.equal(detail20.aborted, true, 'Opening kind summary invalidates academic request');
assert.equal(kind21.name, 'enrollment_kind');
assert.equal(kind21.options.method, 'POST');
assert.equal(kind21.options.headers['X-CSRF-Token'], 'a'.repeat(64));
assert.deepEqual(JSON.parse(kind21.options.data), {id:'21',dni:'DNI-C'});
detail20.resolve('<div>ACADEMIC STALE 20</div>');
kind21.resolve('<div>KIND 21</div>');
assert.equal(values.get(academicBody), '<div>KIND 21</div>');
const beforeKindEdit = pending.length;
editEnrollment();
assert.equal(pending.length,beforeKindEdit,'Type summary cannot initiate personal edit');
click('#resultats-cerca .prisma-enrollment-kind', 'enrollment-kind-22');
const kind22 = pending.at(-1);
// The note-mutation test below navigates from C to D; kind22 must be invalidated.

// A completed POST for a former student must not update the current student's UI.
values.set('#consulta-alumne-note-text:val', 'Observació de C');
click('#consulta-alumne-note-save');
const writeC = pending.at(-1);
assert.equal(writeC.name, 'add_note');
assert.equal(writeC.options.url, '/ajax/alumnes/consulta.php?action=add_note');
const pendingBeforeRepeatNote = pending.length;
click('#consulta-alumne-note-save');
assert.equal(pending.length, pendingBeforeRepeatNote, 'double-click cannot duplicate an observation INSERT');
click('#resultats-cerca .seleccionar', 'DNI-D');
pending.at(-1).resolve('<div>D STUDENT</div>');
assert.equal(kind22.aborted, true, 'student navigation aborts type detail');
kind22.resolve('<div>C KIND STALE</div>');
assert.equal(values.get(academicBody), '', 'previous student detail cannot appear on D');
const countBeforeOldPost = pending.length;
writeC.resolve({ok: true});
assert.equal(pending.length, countBeforeOldPost, 'old note POST must not refresh D');

// A note GET started for D must be discarded after navigating to E.
values.set('#consulta-alumne-note-text:val', 'Observació de D');
click('#consulta-alumne-note-save');
pending.at(-1).resolve({ok: true});
const notesD = pending.at(-1);
assert.equal(notesD.name, 'notes');
assert.equal(notesD.options.method, 'POST', 'notes read uses protected POST');
assert.equal(notesD.options.url, '/ajax/alumnes/consulta.php?action=notes');
assert.equal(notesD.options.headers['X-CSRF-Token'], 'a'.repeat(64));
assert.deepEqual(JSON.parse(notesD.options.data), {dni: 'DNI-D'},
    'notes DNI must be in the body, not the URL');
click('#resultats-cerca .seleccionar', 'DNI-E');
pending.at(-1).resolve('<div>E STUDENT</div>');
assert.equal(notesD.aborted, true);
notesD.resolve('<div>PRIVATE NOTES D</div>');
assert.notEqual(values.get('#observacions-generals:html'), '<div>PRIVATE NOTES D</div>',
    'late notes may not appear in another student view');
assert.equal(result(), '<div>E STUDENT</div>');

click('#resultats-cerca .seleccionar', 'DNI-Q');
pending.at(-1).resolve('<div>Q STUDENT</div>');

// A second hide click while the first mutation is in flight must not
// issue a second UPDATE. Completion unlocks the next legitimate action.
click('#observacions-generals .amagar-observacio', 'amagar-101');
const hideFirst = pending.at(-1);
assert.equal(hideFirst.name, 'hide_note');
const hidePendingCount = pending.length;
click('#observacions-generals .amagar-observacio', 'amagar-101');
assert.equal(pending.length, hidePendingCount, 'double-click cannot duplicate a hide request');
hideFirst.resolve({ok: true});
click('#observacions-generals .amagar-observacio', 'amagar-102');
assert.equal(pending.length, hidePendingCount + 2,
    'after first hide, a new hide request and a notes refresh can proceed');
pending.at(-1).resolve({ok: true});

// Resetting filters must invalidate a pending search, not resurrect results.
values.set('#mostrar-alumne #dni:val', 'DNI-F');
click('#cercar-alumne');
const clearingSearch = pending.at(-1);
click('#eliminar-filtres');
assert.equal(clearingSearch.aborted, true, 'clearing filters aborts pending search');
clearingSearch.resolve({ids: ['DNI-F']});
assert.equal(result(), '', 'cleared result stays empty after obsolete response');

// An empty search must invalidate the previous response, too.
values.set('#mostrar-alumne #dni:val', 'DNI-G');
click('#cercar-alumne');
const searchG = pending.at(-1);
values.set('#mostrar-alumne #dni:val', '');
const beforeEmptySearch = pending.length;
click('#cercar-alumne');
assert.equal(pending.length, beforeEmptySearch, 'empty search cannot call the server');
assert.equal(searchG.aborted, true, 'empty search invalidates an earlier request');
searchG.resolve({ids: ['DNI-G']});
assert.equal(result(), '', 'obsolete empty-search result cannot reappear');

// A multiple-result list must not keep the old student's URL hash.
click('#resultats-cerca .seleccionar', 'DNI-Z');
pending.at(-1).resolve('<div>Z STUDENT</div>');
assert.equal(window.location.hash, '#/DNI-Z');
values.set('#mostrar-alumne #dni:val', 'DNI-MULTI');
click('#cercar-alumne');
pending.at(-1).resolve({ids: ['DNI-X', 'DNI-Y']});
const listPending = pending.at(-1);
assert.equal(listPending.name, 'list');
assert.equal(listPending.options.method, 'POST', 'list must be a read-only POST');
assert.equal(listPending.options.url, '/ajax/alumnes/consulta.php?action=list',
    'no document IDs in the URL');
assert.equal(listPending.options.headers['X-CSRF-Token'], 'a'.repeat(64),
    'list POST includes the scoped session CSRF');
assert.deepEqual(JSON.parse(listPending.options.data), {
    ids: ['DNI-X', 'DNI-Y'], orderBy: 'cog', asc: 1
}, 'the list payload carries identifiers in JSON request body');
assert.equal(window.location.hash, '', 'multi-student list cannot retain prior DNI hash');
listPending.resolve('<table>LIST</table>');
assert.equal(result(), '<table>LIST</table>');

// A valid combined search may have a longer human-readable label than the
// endpoint allows. Never truncate the real search filters.
values.set('#amaga-cerca-avancada:visible', true);
const longValue = 'à'.repeat(100);
for (const field of ['dni', 'email', 'nom', 'cog', 'obs']) {
    values.set('#mostrar-alumne #' + field + ':val', longValue);
}
click('#cercar-alumne');
const longSearch = pending.at(-1);
assert.deepEqual(JSON.parse(longSearch.options.data).filters,
    {dni: longValue, email: longValue, nom: longValue, cog: longValue, obs: longValue});
longSearch.resolve({ids: ['DNI-Z']});
const longStudent = JSON.parse(pending.at(-1).options.data);
assert.equal(Array.from(longStudent.cercaPer).length, 400);
assert.equal(longStudent.cercaPer.endsWith('…'), true);
pending.at(-1).resolve('<div>Z STUDENT</div>');
for (const field of ['dni', 'email', 'nom', 'cog', 'obs']) {
    values.set('#mostrar-alumne #' + field + ':val', '');
}
values.set('#amaga-cerca-avancada:visible', false);

// UC007 uses a fragment, not a GET query containing enrollment information.
const invoiceSelector = '#resultats-cerca .cns-factura';
click(invoiceSelector, 'factura-3000037');
assert.deepEqual(navigations, ['/alumnes/factura/#/enrollment/3000037']);
click(invoiceSelector, 'factura-2147483648');
click(invoiceSelector, 'factura-1/2');
click(invoiceSelector, {mockid: 'factura-123', classes: ['no-disponible']});
values.set('#uc007-invoice-entry:length', 0);
click(invoiceSelector, 'factura-3000042');
assert.equal(navigations.length, 1, 'invalid IDs, disabled controls and disabled UC007 never navigate');
values.delete('#uc007-invoice-entry:length');

// The certificate modal must also use private read-only POST and ignore
// previews from an earlier format selection.
const certSelector = '#resultats-cerca .cns-certificat, #resultats-cerca .cns-certificat-inscrit';
const beforeCertificate = pending.length;
click(certSelector, 'certificat-3000037');
const digitalPreview = pending.at(-1);
assert.equal(pending.length, beforeCertificate + 1);
assert.equal(digitalPreview.name, 'preview');
assert.equal(digitalPreview.options.url, '/ajax/alumnes/certificat.php?action=preview');
assert.equal(digitalPreview.options.method, 'POST');
assert.equal(digitalPreview.options.headers['X-CSRF-Token'], 'a'.repeat(64));
assert.deepEqual(JSON.parse(digitalPreview.options.data),
    {id_insc: '3000037', tipus: 'DIGITAL'});
click('#modalConsultaCertificat .boto-certificat', {dataTipus: 'PAPER'});
const paperPreview = pending.at(-1);
assert.equal(digitalPreview.aborted, true, 'switching format aborts old preview');
assert.equal(paperPreview.options.url, '/ajax/alumnes/certificat.php?action=preview');
assert.deepEqual(JSON.parse(paperPreview.options.data),
    {id_insc: '3000037', tipus: 'PAPER'});
paperPreview.resolve('<div>PAPER PREVIEW</div>');
const beforeInscrit = pending.length;
click(certSelector, 'certificat-3000040');
assert.equal(pending.at(-1).name, 'preview');
click('#resultats-cerca .cns-certificat, #resultats-cerca .cns-certificat-inscrit',
    'certificat-3000037');
assert.equal(beforeInscrit + 2, pending.length);

// Regression: a delayed download must not unlock overlapping writes or
// show its error in a different certificate modal.
(async () => {
    const downloads = [];
    const getStatus = () => values.get('#modalConsultaCertificat #prisma-certificate-status:text') || '';
    window.fetch = (url, options) => new Promise((resolve, reject) => {
        downloads.push({url, options, resolve, reject});
    });
    const downloadButton = '#modalConsultaCertificat .download-certificat';
    click(downloadButton);
    click(downloadButton);
    await Promise.resolve();
    assert.equal(downloads.length, 1, 'duplicate click cannot start a second PDF POST');
    assert.equal(downloads[0].url, '/ajax/alumnes/certificat.php?action=download');
    assert.equal(downloads[0].options.method, 'POST');
    assert.equal(downloads[0].options.headers['X-CSRF-Token'], 'a'.repeat(64));
    assert.deepEqual(JSON.parse(downloads[0].options.body),
        {id_insc: '3000037', tipus: 'DIGITAL'});

    click('#modalConsultaCertificat .boto-certificat', {dataTipus: 'PAPER'});
    pending.at(-1).resolve('<div>PAPER</div>');
    assert.equal(getStatus(), '', 'new format preview status is reset');
    click('#modalConsultaCertificat .boto-certificat', {dataTipus: 'DIGITAL'});
    pending.at(-1).resolve('<div>NEW DIGITAL PREVIEW</div>');
    assert.equal(getStatus(), '', 'format changed back before old download finishes');
    click(downloadButton);
    await Promise.resolve();
    assert.equal(downloads.length, 1, 'changing format cannot overlap PDF downloads');

    downloads[0].reject(new Error('Old digital request failed'));
    for (let i = 0; i < 12; ++i) await Promise.resolve();
    assert.equal(getStatus(), '', 'old PDF error cannot overwrite a newly selected same-type preview');

    click(downloadButton);
    await Promise.resolve();
    assert.equal(downloads.length, 2, 'PDF button re-enabled after previous request finishes');
    assert.deepEqual(JSON.parse(downloads[1].options.body),
        {id_insc: '3000037', tipus: 'DIGITAL'});

    click(certSelector, 'certificat-3000042');
    pending.at(-1).resolve('<div>NEW CERTIFICATE</div>');
    assert.equal(getStatus(), '', 'new certificate has no old status');
    downloads[1].reject(new Error('Old paper request failed'));
    for (let i = 0; i < 12; ++i) await Promise.resolve();
    assert.equal(getStatus(), '', 'old PDF error cannot leak into another certificate');

    // A search/navigation invalidates an old preview even when no hidden.bs
    // modal event was triggered before the student DOM was replaced.
    const obsoletePreview = pending.at(-1);
    click('#eliminar-filtres');
    assert.equal(obsoletePreview.aborted, false, 'already completed previews are not aborted');
    click(certSelector, 'certificat-3000043');
    const activePreview = pending.at(-1);
    values.set('#mostrar-alumne #dni:val', 'DNI-NEW');
    click('#cercar-alumne');
    assert.equal(activePreview.aborted, true, 'student navigation cancels old certificate preview');
    activePreview.resolve('<div>OLD CERTIFICATE</div>');
    assert.notEqual(values.get('#modalConsultaCertificat #prisma-certificate-preview:html'),
        '<div>OLD CERTIFICATE</div>', 'obsolete certificate HTML must not be rendered');

    console.log('Consulta alumne async race fixture: PASS (navigation, notes, preview and download locking)');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
