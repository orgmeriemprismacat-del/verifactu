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
// DOM contract stub for the known synthetic fragments; not an HTML parser.
function fragmentOf(html) {
    const node = (textContent, attrs = {}) => ({textContent, getAttribute: name => attrs[name] ?? null});
    const ids = selector => {
        const name = selector.slice(1);
        return [...html.matchAll(new RegExp('<(?:div|section|dd) id="' + name + '"([^>]*)>([^<]*)','g'))].map(m =>
            Object.assign(node(m[2], {'data-v12-anchor-id':/data-v12-anchor-id="([^"]+)"/.exec(m[1])?.[1]}), {querySelectorAll: select}));
    };
    function select(selector) {
        if (selector === '.v12-note-list') return [...html.matchAll(/class="v12-note-list w-100"([^>]*)/g)].map(m =>
            node('', {'data-v12-notes-state':/data-v12-notes-state="([^"]+)"/.exec(m[1])?.[1]}));
        return ids(selector);
    }
    return {querySelectorAll:select,querySelector:()=>/<(?:script|iframe|object|embed|form)\b/i.test(html)?{}:null};
}
function profile(dni,label,state='ready') {
    return '<div id="dades-personals"><div id="dni-cercat">'+dni+'</div><div id="id-cercat">16</div></div>' +
        '<section id="observacions-generals"><div class="v12-note-list w-100" data-v12-notes-state="'+state+'"></div></section><div>'+label+'</div>';
}
const document = {body:{appendChild(){}},createElement(tag){
    if(tag==='template') return {set innerHTML(html){this.content=fragmentOf(html);}};
    return {click(){filesDownloaded++;},remove(){}};
}};
let filesDownloaded=0;

const window = { location: { hash: '', pathname: '/alumnes/mostrar-alumne/', search: '', assign: url => navigations.push(url) }, bootstrap: { Modal: {getOrCreateInstance: () => ({ show() {}, hide() {} })} }, scrollTo() {}, confirm: () => true };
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
    reject(xhr = {}, status = 'error') {
        this.readyState = 4;
        for (const fn of this.errors) fn(xhr, status);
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
            attr(name) { return name === 'id' ? key.mockid : (name === 'data-tipus' ? key.dataTipus : name === 'data-v12-invoice-linked' ? key.invoiceLinked : ''); },
            hasClass(name) { return (key.classes || []).includes(name); },
            prop(name) { return name === 'disabled' ? !!key.disabled : undefined; },
            closest() { return $(key); },
            text() { return ''; }
        };
    }
    const name = key === document ? 'document' : String(key);
    const element = {
        length: values.get(name + ':length') ?? (/payer-v2|prisma-identity-projection|v3-preview-source|prisma-refund-summary|tots-cursos table|v3-tabs button|cns-academic-enrollment|regCursos|prisma-academic-course/.test(name) ? 0 : 1),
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
        appendTo() { return element; },
        remove() { return element; },
        toggle() { return element; },
        toggleClass() { return element; },
        addClass() { return element; },
        removeClass() { return element; },
        removeAttr() { return element; },
        data(key, value) {
            if (value === undefined) return values.get(name + ':data:' + key);
            values.set(name + ':data:' + key, value); return element;
        },
        removeData(key) { values.delete(name + ':data:' + key); return element; },
        append() { return element; },
        after() { return element; },
        insertAfter() { return element; },
        insertBefore() { return element; },
        not() { return element; },
        css() { return element; },
        stop() { return element; },
        children(selector) { return $(name + ' ' + selector); },
        each(fn) {
            if (name === '#resultats-cerca .table-order .seleccionar') {
                for (const id of values.get(name + ':ids') || []) fn.call({id});
            }
            return element;
        },
        one() { return element; },
        hasClass() { return false; },
        find(selector) { return $(name + ' ' + selector); },
        filter() { return element; },
        prop() { return element; },
        attr(attribute) {
            if (attribute === 'data-info-tab') return values.get(name+':'+attribute);
            if (attribute === 'data-v12-result-count') return values.get(name+':'+attribute);
            if (attribute === "data-gift-original-title") return "";
            if (attribute === 'data-academic-revision' || attribute === 'data-academic-context') return values.get(name+':'+attribute);
            if (name === 'meta[name="csrf-token-alumne-consulta"]' && attribute === 'content')
                return 'a'.repeat(64);
            if (name.startsWith('meta[') && attribute==='content') return values.get(name+':content');
            return element;
        },
        trigger() { return element; },
        first() { return element; }
    };
    if (name.startsWith('<section class="v3-economic-history')) element[0]={isConnected:true};
    return element;
}
$.Event = () => ({isDefaultPrevented: () => false});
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

vm.runInNewContext(code, {jQuery: $, document, window, history, Blob});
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
assert.equal(studentB.options.timeout, 25000);
assert.equal(studentB.options.headers['X-CSRF-Token'], 'a'.repeat(64));
assert.deepEqual(JSON.parse(studentB.options.data),
    {dni: 'DNI-B', cercaPer: 'RESULTATS DE LA CERCA PER DNI «DNI-B»'},
    'student DNI and query label are in the body, not the URL');
assert.equal(result(), '', 'old student details hidden as soon as B is requested');
studentB.resolve(profile('DNI-B','B STUDENT'));
assert.equal(result(), profile('DNI-B','B STUDENT'));
searchA.resolve({ids: ['DNI-A']});
assert.equal(result(), profile('DNI-B','B STUDENT'), 'late search may not show A');

click('#resultats-cerca .seleccionar', 'DNI-A');
const studentA = pending.at(-1);
assert.equal(result(), '', 'old B data cannot remain actionable while A loads');
assert.equal(window.location.hash, '', 'old DNI deep-link cleared during A loading');
click('#resultats-cerca .seleccionar', 'DNI-C');
const studentC = pending.at(-1);
assert.equal(studentA.aborted, true, 'new student aborts old student read');
studentC.resolve(profile('DNI-C','C STUDENT'));
studentA.resolve(profile('DNI-A','A STUDENT'));
assert.equal(result(), profile('DNI-C','C STUDENT'), 'late student may not show A');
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
afterPersonal.resolve(profile('DNI-C','C STUDENT REFRESHED'));
assert.equal(result(), profile('DNI-C','C STUDENT REFRESHED'), 'Successful save re-reads same student');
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
detail18.resolve('<div>ACADEMIC 18</div><!--info-enrollment-18-end-->');
detail17.resolve('<div>STALE ACADEMIC 17</div><!--info-enrollment-17-end-->');
const academicBody = '#prisma-modal-academic-enrollment .modal-body:html';
assert.equal(values.get(academicBody), '<div>ACADEMIC 18</div><!--info-enrollment-18-end-->', 'late detail cannot replace current enrollment');
const editEnrollment = handlers.get('document:click:.prisma-edit-enrollment');
assert.equal(typeof editEnrollment, 'function');
values.set('#prisma-academic-enrollment:data-info-tab','1');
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
hideAcademic.call('#prisma-modal-academic-enrollment', {preventDefault() {}});
assert.equal(detail19.aborted, true, 'closing modal aborts detail');
detail19.resolve('<div>CLOSED ACADEMIC 19</div><!--info-enrollment-19-end-->');
assert.equal(values.get(academicBody), '', 'closed modal never receives late data');
click('#resultats-cerca .cns-academic-enrollment', 'info-academic-2147483648');
assert.equal(pending.at(-1), detail19, 'invalid ID does not trigger read');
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
assert.equal(pending.length, pendingBeforeRepeatNote, 'student switch is blocked during note mutation');
click('#eliminar-filtres');
assert.equal(pending.length, pendingBeforeRepeatNote, 'clearing filters cannot abandon mutation');
writeC.resolve({ok: true});
assert.equal(pending.at(-1).name, 'notes', 'confirmed write reads current notes');
click('#resultats-cerca .seleccionar', 'DNI-D');
pending.at(-1).resolve(profile('DNI-D','D STUDENT'));
assert.equal(kind22.aborted, true, 'student navigation aborts type detail after mutation finishes');
kind22.resolve('<div>C KIND STALE</div>');
assert.equal(values.get(academicBody), '', 'previous student detail cannot appear on D');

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
pending.at(-1).resolve(profile('DNI-E','E STUDENT'));
assert.equal(notesD.aborted, true);
notesD.resolve('<div>PRIVATE NOTES D</div>');
assert.notEqual(values.get('#observacions-generals:html'), '<div>PRIVATE NOTES D</div>',
    'late notes may not appear in another student view');
assert.equal(result(), profile('DNI-E','E STUDENT'));

click('#resultats-cerca .seleccionar', 'DNI-Q');
pending.at(-1).resolve(profile('DNI-Q','Q STUDENT'));
values.set('#consulta-alumne-note-text:val','');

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
assert.equal(pending.length, hidePendingCount + 1,
    'a second hide waits for the current notes refresh');
pending.at(-1).resolve('<div class="v12-note-list w-100" data-v12-notes-state="ready">Q NOTES</div>');
click('#observacions-generals .amagar-observacio', 'amagar-102');
assert.equal(pending.length,hidePendingCount+2);
pending.at(-1).resolve({ok:true});
pending.at(-1).resolve('<div class="v12-note-list w-100" data-v12-notes-state="ready">Q NOTES UPDATED</div>');
// An unconfirmed insert cannot be sent again; explicit read-only recovery unlocks it.
values.set('#consulta-alumne-note-text:val','Observació incerta');
click('#consulta-alumne-note-save');
const lost=pending.at(-1);
lost.resolve({ok:false});
const beforeRecovery=pending.length;
click('#consulta-alumne-note-save');
assert.equal(pending.length,beforeRecovery);
click('#observacions-generals .v12-retry-notes');
assert.equal(pending.at(-1).name,'notes');
click('#consulta-alumne-note-save');
assert.equal(pending.length,beforeRecovery+1);
pending.at(-1).resolve('<div>Unexpected authentication page</div>');
click('#consulta-alumne-note-save');
assert.equal(pending.length,beforeRecovery+1,'invalid response cannot unlock the note');
click('#observacions-generals .v12-retry-notes');
pending.at(-1).resolve('<div class="v12-note-list w-100" data-v12-notes-state="limit">Històric massa extens.</div>');
const beforeLimit=pending.length;
click('#consulta-alumne-note-save');
assert.equal(pending.length,beforeLimit,'limited history must not unlock an uncertain write');
click('#observacions-generals .v12-retry-notes');
pending.at(-1).resolve('<div class="v12-note-list w-100" data-v12-notes-state="ready">Q VERIFIED NOTES</div>');
values.set('#consulta-alumne-note-text:val','');

// A partial profile may recover its exact journal but never becomes editable.
click('#resultats-cerca .seleccionar','DNI-R');
const recoveredProfile = '<section id="prisma-recovered-profile" data-v12-anchor-id="16"><dd id="v12-recovered-dni">DNI-R</dd></section>' +
    '<section id="observacions-generals"><div class="v12-note-list w-100" data-v12-notes-state="unavailable"></div></section>';
pending.at(-1).resolve(recoveredProfile);
assert.equal(result(),recoveredProfile);
assert.equal(window.location.hash,'#/DNI-R');
const beforeReadOnly=pending.length;
click('#observacions-generals .amagar-observacio','amagar-101');
assert.equal(pending.length,beforeReadOnly);
click('#observacions-generals .v12-retry-notes');
pending.at(-1).resolve('<div class="v12-note-list w-100" data-v12-notes-state="ready">R NOTES</div>');
click('#observacions-generals .amagar-observacio','amagar-101');
assert.equal(pending.length,beforeReadOnly+1,'read-only recovery stays non-editable even after valid refresh');
// Normal profile, initial journal unavailable: retry it without reloading the student.
click('#resultats-cerca .seleccionar','DNI-N');
pending.at(-1).resolve(profile('DNI-N','N STUDENT','unavailable'));
const beforeInitialRetry=pending.length;
click('#observacions-generals .amagar-observacio','amagar-101');
assert.equal(pending.length,beforeInitialRetry);
click('#observacions-generals .v12-retry-notes');
assert.equal(pending.at(-1).name,'notes');
pending.at(-1).resolve('<div class="v12-note-list w-100" data-v12-notes-state="limit">Limit</div>');
click('#observacions-generals .amagar-observacio','amagar-101');
assert.equal(pending.length,beforeInitialRetry+1);
click('#observacions-generals .v12-retry-notes');
pending.at(-1).resolve('<div class="v12-note-list w-100" data-v12-notes-state="ready">N NOTES</div>');
assert.equal(result(),profile('DNI-N','N STUDENT','unavailable'),'retry does not replace the rest of the profile');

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
pending.at(-1).resolve(profile('DNI-Z','Z STUDENT'));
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
values.set('#resultats-cerca .table-order:data-v12-result-count','2');
values.set('#resultats-cerca .table-order .seleccionar:ids',['DNI-X','DNI-Y']);
listPending.resolve('<table class="table-order" data-v12-result-count="2">LIST</table>');
assert.equal(result(), '<table class="table-order" data-v12-result-count="2">LIST</table>');
// A failed profile read must permit returning to the same filtered list or
// retrying the selected identity without reusing stale student content.
click('#resultats-cerca .seleccionar','DNI-X');
const unavailableProfile=pending.at(-1);
unavailableProfile.reject({responseJSON:{message:'Fitxa no disponible'}});
assert.equal(result(),'');
click('#resultats-cerca .v12-retry-profile');
const profileRetry=pending.at(-1);
assert.equal(profileRetry.name,'student');
assert.equal(JSON.parse(profileRetry.options.data).dni,'DNI-X');
profileRetry.resolve(profile('DNI-Y','WRONG STUDENT'));
assert.equal(result(),'','successful HTTP with wrong identity must not mount');
assert.equal(window.location.hash,'');
click('#resultats-cerca .v12-retry-profile');
pending.at(-1).resolve('<form>Sign in</form>');
assert.equal(result(),'','authentication page must not mount');
click('#resultats-cerca .v12-back-to-results');
const resultsRetry=pending.at(-1);
assert.equal(resultsRetry.name,'list');
assert.deepEqual(JSON.parse(resultsRetry.options.data).ids,['DNI-X','DNI-Y']);
values.set('#resultats-cerca .table-order .seleccionar:ids',['DNI-Z','DNI-Y']);
resultsRetry.resolve('<table>INCOHERENT LIST</table>');
assert.equal(result(),'','only exact requested identities can remain visible');
click('#resultats-cerca .v12-retry-results');
const listRecovered=pending.at(-1);
assert.equal(listRecovered.name,'list');
values.set('#resultats-cerca .table-order:data-v12-result-count','1');
values.set('#resultats-cerca .table-order .seleccionar:ids',['DNI-Y']);
listRecovered.resolve('<table>RECOVERED LIST</table>');
assert.equal(result(),'<table>RECOVERED LIST</table>');
assert.equal(values.get('#consulta-alumne-status:text'),'1 alumne trobat. Alguns resultats han canviat des de la cerca.');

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
pending.at(-1).resolve(profile('DNI-Z','Z STUDENT'));
for (const field of ['dni', 'email', 'nom', 'cog', 'obs']) {
    values.set('#mostrar-alumne #' + field + ':val', '');
}
values.set('#amaga-cerca-avancada:visible', false);

// The clicked row opens the contextual modal. Only its explicit full-page
// button navigates to UC007; exact selected enrollment and no GET data.
const invoiceSelector = '#resultats-cerca .cns-factura';
const queryMeta='meta[name="prisma-uc007-query"]:content';
const fullMeta='meta[name="prisma-uc007-invoice-entry"]:length';
values.set(queryMeta,'1');
const beforeInvoice=pending.length;
click(invoiceSelector, {mockid: 'factura-3000037', invoiceLinked: '1'});
assert.equal(pending.length,beforeInvoice+1);
const invoiceRequest=pending.at(-1);
assert.deepEqual(JSON.parse(invoiceRequest.options.data),{id:'3000037',dni:'DNI-Z',offset:0});
assert.deepEqual(navigations,[]);
const fullButton='<button type="button" class="btn btn-outline-primary btn-sm v12-invoice-secondary">Cerca i detall complet de factures</button>';
const navigateFull=handlers.get(fullButton+':click:');
assert.equal(typeof navigateFull,'function');
navigateFull();
assert.deepEqual(navigations,['/alumnes/factura/#/enrollment/3000037']);
click(invoiceSelector, {mockid:'factura-2147483648', invoiceLinked:'1'});
click(invoiceSelector, {mockid:'factura-1/2', invoiceLinked:'1'});
click(invoiceSelector, {mockid: 'factura-123', invoiceLinked:'1', classes: ['no-disponible']});
click(invoiceSelector, {mockid: 'factura-123', invoiceLinked:'0'});
click(invoiceSelector, {mockid: 'factura-123', invoiceLinked:'1', disabled:true});
values.set(fullMeta,0);values.delete(queryMeta);
click(invoiceSelector, {mockid:'factura-3000042',invoiceLinked:'1'});
assert.equal(pending.length,beforeInvoice+1,'invalid IDs, disabled controls and no authorized read gate never query');
assert.equal(navigations.length,1,'row never navigates directly');
values.delete(fullMeta);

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
    {id_insc: '3000037', tipus: 'DIGITAL', dni: 'DNI-Z'});
click('#modalConsultaCertificat .boto-certificat', {dataTipus: 'PAPER'});
const paperPreview = pending.at(-1);
assert.equal(digitalPreview.aborted, true, 'switching format aborts old preview');
assert.equal(paperPreview.options.url, '/ajax/alumnes/certificat.php?action=preview');
assert.deepEqual(JSON.parse(paperPreview.options.data),
    {id_insc: '3000037', tipus: 'PAPER', dni: 'DNI-Z'});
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
    window.URL={createObjectURL:()=> 'blob:synthetic',revokeObjectURL(){}};
    window.setTimeout=()=>0;
    window.fetch = (url, options) => new Promise((resolve, reject) => {
        downloads.push({url, options, resolve, reject});
    });
    const downloadButton = '#modalConsultaCertificat .download-certificat';
    const journalKey='#modalConsultaCertificat .prisma-certificate-journal';
    const verifiedLegacyPreview = request => {
        values.set(journalKey+':data-academic-revision','0');
        values.set(journalKey+':data-academic-context','a'.repeat(64));
        request.resolve('<div>VERIFIED LEGACY PREVIEW</div>');
    };
    // No PDF or OBS CERT mutation before a current successful preview.
    click(downloadButton);
    await Promise.resolve();
    assert.equal(downloads.length,0,'download unavailable while preview is pending');
    pending.at(-1).resolve('<div>UNBOUND LEGACY PREVIEW</div>');
    click(downloadButton); await Promise.resolve();
    assert.equal(downloads.length,0,'legacy context is mandatory even with no projection flag');
    click('#modalConsultaCertificat .boto-certificat', {dataTipus:'DIGITAL'});
    verifiedLegacyPreview(pending.at(-1));
    click(downloadButton);
    click(downloadButton);
    await Promise.resolve();
    assert.equal(downloads.length, 1, 'duplicate click cannot start a second PDF POST');
    assert.equal(downloads[0].url, '/ajax/alumnes/certificat.php?action=download');
    assert.equal(downloads[0].options.method, 'POST');
    assert.equal(downloads[0].options.headers['X-CSRF-Token'], 'a'.repeat(64));
    assert.deepEqual(JSON.parse(downloads[0].options.body),
        {id_insc: '3000037', tipus: 'DIGITAL', dni: 'DNI-Z',projection_revision:0,projection_context:'a'.repeat(64)});
    const beforeBlockedNavigation=pending.length;
    click('#modalConsultaCertificat .boto-certificat', {dataTipus: 'PAPER'});
    click(certSelector, 'certificat-3000042');
    click('#eliminar-filtres');
    assert.equal(pending.length,beforeBlockedNavigation,'format and student navigation blocked during audited PDF');
    click(downloadButton);
    await Promise.resolve();
    assert.equal(downloads.length,1);
    downloads[0].reject(new Error('Digital request failed'));
    for (let i=0;i<12;++i) await Promise.resolve();
    assert.match(getStatus(),/Digital request failed.*observacions/,'current request error and journal recheck remain visible');
    click(downloadButton);
    await Promise.resolve();
    assert.equal(downloads.length,1,'no repeat after uncertain response before fresh journal read');
    click('#modalConsultaCertificat .boto-certificat', {dataTipus: 'PAPER'});
    const switched=pending.at(-1);
    assert.deepEqual(JSON.parse(switched.options.data),{id_insc:'3000037',tipus:'PAPER',dni:'DNI-Z'});
    click(downloadButton);
    await Promise.resolve();
    assert.equal(downloads.length,1,'new format must also finish preview');
    verifiedLegacyPreview(switched);
    click(downloadButton);
    await Promise.resolve();
    assert.equal(downloads.length,2,'PDF enabled only after new preview success');
    downloads[1].resolve({ok:true,headers:{get:()=> 'application/pdf'},arrayBuffer:()=>Promise.resolve(Uint8Array.from([37,80,68,70,45,49,46,55]).buffer)});
    for(let i=0;i<24;++i) await Promise.resolve();
    assert.equal(filesDownloaded,1,'one PDF download after a valid response');
    const refreshedJournal=pending.at(-1);
    assert.equal(refreshedJournal.name,'preview','successful PDF reloads the same certification journal');
    assert.deepEqual(JSON.parse(refreshedJournal.options.data),{id_insc:'3000037',tipus:'PAPER',dni:'DNI-Z'});
    verifiedLegacyPreview(refreshedJournal);
    click(certSelector,'certificat-3000042');
    const newCertificate=pending.at(-1);
    verifiedLegacyPreview(newCertificate);
    assert.equal(getStatus(),'','new certificate has no old status');

    // When the projection read gate is present a preview must provide both
    // authoritative revision and exact context before the download can run.
    values.set('meta[name="prisma-identity-projection-read"]:length',1);
    values.delete(journalKey+':data-academic-context');
    values.delete(journalKey+':data-academic-revision');
    click('#modalConsultaCertificat .boto-certificat', {dataTipus:'PAPER'});
    pending.at(-1).resolve('<div>INCOMPLETE PROJECTION PREVIEW</div>');
    click(downloadButton); await Promise.resolve();
    assert.equal(downloads.length,2,'missing projection context cannot download');
    click('#modalConsultaCertificat .boto-certificat', {dataTipus:'DIGITAL'});
    values.set(journalKey+':data-academic-revision','7');
    values.set(journalKey+':data-academic-context','b'.repeat(64));
    pending.at(-1).resolve('<div>VERIFIED PROJECTION PREVIEW</div>');
    click(downloadButton); await Promise.resolve();
    assert.equal(downloads.length,3,'verified academic revision allows download');
    assert.deepEqual(JSON.parse(downloads[2].options.body),{id_insc:'3000042',tipus:'DIGITAL',dni:'DNI-Z',
        projection_revision:7,projection_context:'b'.repeat(64)});
    downloads[2].reject(new Error('Projection changed'));
    for(let i=0;i<24;++i) await Promise.resolve();
    values.set('meta[name="prisma-identity-projection-read"]:length',0);
    pending.at(-1).resolve('<div>JOURNAL RECHECK</div>');
    
    // A search/navigation invalidates an old preview even when no hidden.bs
    // modal event was triggered before the student DOM was replaced.
    const obsoletePreview = pending.at(-1);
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


