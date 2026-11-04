'use strict';
// Synthetic DOM and HTTP doubles; never talks to SIF, WEB, session or SMTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../public/js/uc002-legacy-note-editor.js'), 'utf8');
class Element {
    constructor(tag) {
        this.tag = tag; this.id = ''; this.children = []; this.listeners = {};
        this.attributes = {}; this.textContent = ''; this.value = ''; this.disabled = false;
    }
    appendChild(child) { this.children.push(child); return child; }
    setAttribute(k, v) { this.attributes[k] = v; }
    getAttribute(k) { return this.attributes[k] ?? null; }
    addEventListener(k, cb) { this.listeners[k] = cb; }
    querySelector(selector) {
        if (!selector.startsWith('#')) return null;
        for (const child of this.children) {
            if (child.id === selector.slice(1)) return child;
            const found = child.querySelector(selector);
            if (found) return found;
        }
        return null;
    }
}
const checks = [];
function check(label, condition) { assert.ok(condition, label); checks.push(label); }
function fixture(id, responseMode = 'OK', sharedJournal = null) {
    const journal = sharedJournal || new Map();
    const sessionStorage = {
        getItem: key => {
            if (responseMode === 'NO_STORAGE_READ') throw new Error('unavailable');
            return journal.has(key) ? journal.get(key) : null;
        },
        setItem: (key, value) => {
            if (responseMode === 'NO_STORAGE_WRITE') throw new Error('quota');
            journal.set(key, value);
        },
        removeItem: key => {
            if (responseMode === 'NO_STORAGE_CLEAR') throw new Error('quota');
            journal.delete(key);
        }
    };
    const document = {
        createElement: name => new Element(name),
        querySelector: selector => selector === 'meta[name="csrf-token-uc002-notes"]'
            ? {getAttribute: () => 'a'.repeat(64)} : null
    };
    const modal = new Element('div');
    const selected = new Element('span'); selected.id = 'id-insc'; selected.textContent = String(id);
    const panel = new Element('section'); panel.id = 'uc002-legacy-modal-panel';
    modal.appendChild(selected); modal.appendChild(panel);
    const command = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    const requests = [];
    let releaseSave = null;
    const window = {
        sessionStorage: responseMode === 'NO_STORAGE' ? null : sessionStorage,
        crypto: {randomUUID: () => command},
        fetch: async (url, options) => {
            const body = JSON.parse(options.body);
            requests.push({url, body, options});
            if (responseMode.startsWith('503') && responseMode !== '503_PREVIEW'
                && body.action === 'SAVE') return {ok: false, status: 503};
            if (body.action === 'INSPECT_SAVE') {
                if (responseMode === '503_INSPECT_FAIL') return {ok: false, status: 503};
                const status = responseMode === '503_UNKNOWN' ? 'UNCONFIRMED'
                    : responseMode === '503_SUPERSEDED' ? 'PERSISTED_SUPERSEDED'
                    : 'PERSISTED_CURRENT';
                return {ok: true, json: async () => ({
                    ok: true, id_insc: responseMode === '503_FOREIGN' ? id + 1 : id,
                    command_id: command, status,
                    persisted: status !== 'UNCONFIRMED', retry_allowed: false,
                    mutation_performed: false, economic_mutation_performed: false,
                    notification_queued: false, mail_sent: false
                })};
            }
            if (responseMode === '503_PREVIEW') return {ok: false, status: 503};
            if (responseMode === 'DEFERRED_SAVE' && body.action === 'SAVE') {
                await new Promise(resolve => { releaseSave = resolve; });
            }
            return {ok: true, json: async () => body.action === 'PREVIEW'
                ? {ok: true, id_insc: id, mutation_performed: false,
                    pagobs: 'Anterior', comfraccio: 'Transferència',
                    expected_notes_sha256: 'b'.repeat(64)}
                : {ok: true, id_insc: id, command_id: command, persisted: true,
                    idempotency_reused: false, notes_sha256: 'c'.repeat(64),
                    notification_intent_saved: false, notification_status: null,
                    notification_queued: false, mail_sent: false,
                    economic_mutation_performed: false}
            };
        }
    };
    vm.runInNewContext(source, {window, document});
    const api = window.Uc002LegacyNoteEditor;
    api.mount(panel, modal, id);
    const section = panel.querySelector('#uc002-notes-editor');
    const [preview, save, inspect] = section.children.filter(x => x.tag === 'button');
    return {api, panel, modal, selected, section, preview, save, inspect, requests, command,
        journal, storageKey: 'uc002-notes-save-v1:' + id,
        releaseSave: () => { if (releaseSave) releaseSave(); }};
}
(async () => {
    const f = fixture(42);
    check('no pre-PREVIEW save', f.save.disabled);
    check('inspect unavailable before an uncertain SAVE', f.inspect.disabled);
    check('notes locked until preview',
        f.section.querySelector('#uc002-notes-pagobs').disabled &&
        f.section.querySelector('#uc002-notes-comfraccio').disabled);
    await f.preview.listeners.click();
    check('PREVIEW POST exact id', f.requests.length === 1 &&
        f.requests[0].url === '/intranet-dev/ajax/alumnes/uc002ObservacionsPagament.php' &&
        f.requests[0].body.action === 'PREVIEW' && f.requests[0].body.id_insc === 42);
    check('preview cannot edit money', f.requests[0].options.method === 'POST' &&
        !Object.keys(f.requests[0].body).includes('amount'));
    check('preview unlocks note-only SAVE', f.save.disabled === false);
    check('preview unlocks both note textareas',
        !f.section.querySelector('#uc002-notes-pagobs').disabled &&
        !f.section.querySelector('#uc002-notes-comfraccio').disabled);
    const textarea = f.section.querySelector('#uc002-notes-pagobs');
    textarea.value = 'Nova nota';
    await f.save.listeners.click();
    check('SAVE has frozen version/command', f.requests[1].body.action === 'SAVE' &&
        f.requests[1].body.command_id === f.command &&
        f.requests[1].body.expected_notes_sha256 === 'b'.repeat(64));
    check('SAVE excludes money, SEND and recipient', !Object.keys(f.requests[1].body)
        .some(x => ['amount','pagament','apagar','factura','fraccio','email','to'].includes(x)));
    check('confirmed result means notes only', f.section.children.at(-1).textContent.includes('No s’ha enviat cap correu'));
    check('confirmed SAVE keeps inputs frozen until new preview',
        textarea.disabled && f.section.querySelector('#uc002-notes-comfraccio').disabled);
    await f.save.listeners.click();
    check('confirmed SAVE not duplicated', f.requests.length === 2);
    await f.preview.listeners.click();
    check('new server PREVIEW allows another edit', f.requests.length === 3 && !f.save.disabled
        && !textarea.disabled && !f.section.querySelector('#uc002-notes-comfraccio').disabled);
    f.selected.textContent = '43';
    await f.save.listeners.click();
    check('stale enrollment blocked', f.requests.length === 3);
    const unavailable = fixture(88, '503_PREVIEW');
    await unavailable.preview.listeners.click();
    check('503 never unlocks SAVE', unavailable.save.disabled && unavailable.requests.length === 1
        && unavailable.section.querySelector('#uc002-notes-pagobs').disabled);
    const ambiguous = fixture(99, '503');
    await ambiguous.preview.listeners.click();
    await ambiguous.save.listeners.click();
    await ambiguous.save.listeners.click();
    await ambiguous.preview.listeners.click();
    check('ambiguous dispatched SAVE never retried automatically', ambiguous.requests.length === 2 &&
        ambiguous.section.children.at(-1).textContent.includes('no acreditat'));
    check('ambiguous SAVE exposes read-only inspect', !ambiguous.inspect.disabled);
    check('ambiguous SAVE keeps note editor locked',
        ambiguous.section.querySelector('#uc002-notes-pagobs').disabled &&
        ambiguous.section.querySelector('#uc002-notes-comfraccio').disabled);
    await ambiguous.inspect.listeners.click();
    check('lost ACK recovery calls read-only INSPECT_SAVE with same UUID', ambiguous.requests.length === 3
        && ambiguous.requests[2].body.action === 'INSPECT_SAVE'
        && ambiguous.requests[2].body.id_insc === 99
        && ambiguous.requests[2].body.command_id === ambiguous.command);
    check('confirmed inspection enables fresh PREVIEW but never another SAVE', !ambiguous.preview.disabled
        && ambiguous.inspect.disabled && ambiguous.save.disabled
        && ambiguous.section.children.at(-1).textContent.includes('Desament confirmat'));
    await ambiguous.save.listeners.click();
    check('confirmed inspection never replays the original SAVE', ambiguous.requests.length === 3);
    await ambiguous.preview.listeners.click();
    check('after inspection a NEW preview is required before editing', ambiguous.requests.length === 4
        && !ambiguous.save.disabled
        && !ambiguous.section.querySelector('#uc002-notes-pagobs').disabled);

    const unknown = fixture(101, '503_UNKNOWN');
    await unknown.preview.listeners.click();
    await unknown.save.listeners.click();
    await unknown.inspect.listeners.click();
    check('unknown inspection stays blocked and never authorizes replay', unknown.requests.length === 3
        && unknown.inspect.disabled === false && unknown.preview.disabled === true
        && unknown.save.disabled && unknown.section.children.at(-1).textContent.includes('no acreditat'));
    const changed = fixture(102, '503_SUPERSEDED');
    await changed.preview.listeners.click();
    await changed.save.listeners.click();
    await changed.inspect.listeners.click();
    check('superseded committed note requires fresh preview', !changed.preview.disabled
        && changed.save.disabled && changed.section.children.at(-1).textContent.includes('han canviat'));
    const foreign = fixture(103, '503_FOREIGN');
    await foreign.preview.listeners.click();
    await foreign.save.listeners.click();
    await foreign.inspect.listeners.click();
    check('foreign inspection cannot clear uncertain SAVE', foreign.preview.disabled
        && !foreign.inspect.disabled && foreign.save.disabled);
    const inspectFail = fixture(104, '503_INSPECT_FAIL');
    await inspectFail.preview.listeners.click();
    await inspectFail.save.listeners.click();
    await inspectFail.inspect.listeners.click();
    check('inspection transport error cannot clear uncertain SAVE', inspectFail.preview.disabled
        && !inspectFail.inspect.disabled && inspectFail.save.disabled);
    check('contradictory inspection ACK fails closed',
        !f.api.inspectValid({ok:true,id_insc:42,command_id:f.command,
            status:'PERSISTED_CURRENT',persisted:false,retry_allowed:false,
            mutation_performed:false,economic_mutation_performed:false,
            notification_queued:false,mail_sent:false},42,f.command));

    const pending = fixture(100, 'DEFERRED_SAVE');
    await pending.preview.listeners.click();
    const pendingOp = pending.save.listeners.click();
    check('in-flight SAVE freezes both note fields before HTTP ACK',
        pending.preview.disabled && pending.save.disabled &&
        pending.section.querySelector('#uc002-notes-pagobs').disabled &&
        pending.section.querySelector('#uc002-notes-comfraccio').disabled);
    pending.releaseSave();
    await pendingOp;
    check('deferred SAVE success stays frozen until fresh preview',
        pending.section.querySelector('#uc002-notes-pagobs').disabled);
    const utf8 = fixture(123);
    await utf8.preview.listeners.click();
    const utf8Note = utf8.section.querySelector('#uc002-notes-pagobs');
    utf8Note.value = 'à'.repeat(2500); // 5000 bytes, fewer than 4000 JS code units.
    await utf8.save.listeners.click();
    check('UTF-8 byte overflow is rejected before sending SAVE', utf8.requests.length === 1);
    utf8Note.value = '\uD800'; // Lone surrogate cannot become valid PHP UTF-8.
    await utf8.save.listeners.click();
    check('unpaired surrogate is rejected before SAVE', utf8.requests.length === 1);
    utf8Note.value = 'bad\u0000note'; // PHP forbids embedded NUL/control chars.
    await utf8.save.listeners.click();
    check('forbidden control char is rejected before SAVE', utf8.requests.length === 1);
    utf8Note.value = 'à'.repeat(1800); // 3600 UTF-8 bytes are allowed.
    await utf8.save.listeners.click();
    check('valid accented note uses one SAVE and freezes editor', utf8.requests.length === 2
        && utf8.requests[1].body.action === 'SAVE' && utf8Note.disabled);
    check('PREVIEW rejects too many UTF-8 bytes', !utf8.api.previewValid({
        ok: true, id_insc: 123, mutation_performed: false,
        pagobs: 'à'.repeat(2500), comfraccio: '',
        expected_notes_sha256: 'a'.repeat(64)
    }, 123));
    check('PREVIEW rejects invalid UTF-16 surrogate', !utf8.api.previewValid({
        ok: true, id_insc: 123, mutation_performed: false,
        pagobs: '\uD800', comfraccio: '',
        expected_notes_sha256: 'a'.repeat(64)
    }, 123));
    check('foreign ACK rejected', !f.api.saveValid({ok:true,persisted:true}, 42, f.command));
    check('foreign preview rejected', !f.api.previewValid({ok:true,id_insc:99,
        mutation_performed:false,pagobs:'',comfraccio:'',expected_notes_sha256:'b'.repeat(64)},42));
    check('no legacy write URL in note consumer', !/guardar(?:Enviar)?DadesPagament_ConsultaInformacio\.php|efectuarPagament\.php/.test(source));
    // Persistent same-tab journal and fail-closed recovery boundaries.
    const journalCase = fixture(301, '503');
    await journalCase.preview.listeners.click();
    await journalCase.save.listeners.click();
    check('uncertain SAVE UUID remains in session journal',
        JSON.parse(journalCase.journal.get(journalCase.storageKey)).command_id === journalCase.command);
    const reopened = fixture(301, '503', journalCase.journal);
    await reopened.preview.listeners.click();
    await reopened.save.listeners.click();
    check('reopened modal blocks new SAVE and PREVIEW',
        reopened.requests.length === 0 && reopened.preview.disabled && !reopened.inspect.disabled);
    await reopened.inspect.listeners.click();
    check('reopened modal checks exact old UUID without replay',
        reopened.requests.length === 1 && reopened.requests[0].body.action === 'INSPECT_SAVE' &&
        reopened.requests[0].body.command_id === journalCase.command);
    check('confirmed inspect clears journal but leaves editing locked until preview',
        !journalCase.journal.has(journalCase.storageKey) && reopened.save.disabled && !reopened.preview.disabled);
    const stillUnknown = fixture(302, '503_UNKNOWN');
    await stillUnknown.preview.listeners.click();
    await stillUnknown.save.listeners.click();
    await stillUnknown.inspect.listeners.click();
    const unknownAgain = fixture(302, '503_UNKNOWN', stillUnknown.journal);
    check('unconfirmed inspection cannot unlock after reload',
        stillUnknown.journal.has(stillUnknown.storageKey) && unknownAgain.preview.disabled &&
        unknownAgain.save.disabled && !unknownAgain.inspect.disabled);
    const broken = fixture(303, 'OK', new Map([['uc002-notes-save-v1:303', '{bad']]));
    await broken.preview.listeners.click();
    check('invalid stored record blocks all requests', broken.requests.length === 0 &&
        broken.preview.disabled && broken.save.disabled && broken.inspect.disabled);
    const absentStore = fixture(304, 'NO_STORAGE');
    await absentStore.preview.listeners.click();
    check('missing sessionStorage blocks client requests', absentStore.requests.length === 0 &&
        absentStore.preview.disabled && absentStore.save.disabled);
    const readFailure = fixture(308, 'NO_STORAGE_READ');
    await readFailure.preview.listeners.click();
    check('sessionStorage read error blocks operations before HTTP', readFailure.requests.length === 0 &&
        readFailure.preview.disabled && readFailure.save.disabled && readFailure.inspect.disabled);
    const cannotWrite = fixture(305, 'NO_STORAGE_WRITE');
    await cannotWrite.preview.listeners.click();
    await cannotWrite.save.listeners.click();
    check('storage write fails before SAVE POST', cannotWrite.requests.length === 1 &&
        cannotWrite.preview.disabled && cannotWrite.save.disabled);
    const cannotClear = fixture(306, 'NO_STORAGE_CLEAR');
    await cannotClear.preview.listeners.click();
    await cannotClear.save.listeners.click();
    check('ACK with failed journal clear stays locked', cannotClear.requests.length === 2 &&
        cannotClear.journal.has(cannotClear.storageKey) && !cannotClear.inspect.disabled);
    await cannotClear.inspect.listeners.click();
    check('failed clear after inspection cannot unlock a second SAVE',
        cannotClear.requests.length === 3 && cannotClear.journal.has(cannotClear.storageKey) &&
        cannotClear.preview.disabled && cannotClear.save.disabled);
    const interrupted = fixture(307, 'DEFERRED_SAVE');
    await interrupted.preview.listeners.click();
    const outstanding = interrupted.save.listeners.click();
    const reload = fixture(307, 'OK', interrupted.journal);
    await reload.preview.listeners.click();
    check('in-flight SAVE reserved before ACK blocks reloaded form',
        interrupted.journal.has(interrupted.storageKey) && reload.requests.length === 0 &&
        reload.preview.disabled && !reload.inspect.disabled);
    interrupted.releaseSave();
    await outstanding;
    check('confirmed original ACK releases journal',
        !interrupted.journal.has(interrupted.storageKey));
    console.log('UC002 staged note-only modal: ' + checks.length + '/' + checks.length + ' PASS');
})().catch(error => { console.error(error); process.exitCode = 1; });
