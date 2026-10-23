'use strict';
// Synthetic DOM and HTTP doubles; never talks to SIF, WEB, session or SMTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../js/uc002-legacy-note-editor.js'), 'utf8');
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
function fixture(id, responseMode = 'OK') {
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
        crypto: {randomUUID: () => command},
        fetch: async (url, options) => {
            const body = JSON.parse(options.body);
            requests.push({url, body, options});
            if (responseMode === '503' && body.action === 'SAVE') return {ok: false, status: 503};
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
    const [preview, save] = section.children.filter(x => x.tag === 'button');
    return {api, panel, modal, selected, section, preview, save, requests, command,
        releaseSave: () => { if (releaseSave) releaseSave(); }};
}
(async () => {
    const f = fixture(42);
    check('no pre-PREVIEW save', f.save.disabled);
    check('notes locked until preview',
        f.section.querySelector('#uc002-notes-pagobs').disabled &&
        f.section.querySelector('#uc002-notes-comfraccio').disabled);
    await f.preview.listeners.click();
    check('PREVIEW POST exact id', f.requests.length === 1 &&
        f.requests[0].url === '/ajax/alumnes/uc002ObservacionsPagament.php' &&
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
    check('ambiguous SAVE keeps note editor locked',
        ambiguous.section.querySelector('#uc002-notes-pagobs').disabled &&
        ambiguous.section.querySelector('#uc002-notes-comfraccio').disabled);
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
    console.log('UC002 staged note-only modal: ' + checks.length + '/' + checks.length + ' PASS');
})().catch(error => { console.error(error); process.exitCode = 1; });
