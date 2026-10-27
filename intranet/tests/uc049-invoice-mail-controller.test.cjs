'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { MailController, RequestError, validPreview, validDelivery, mount, newCommandId } = require('../js/uc049-invoice-mail.js');

const COMMAND = '12345678-1234-4234-8234-123456789012';
const NEXT_COMMAND = 'abcdefab-abcd-4abc-8abc-abcdefabcdef';
const NOTIFICATION = '11111111-2222-4333-8444-555555555555';
const SCOPE = 'a'.repeat(64);
const QA = 'DEV_QA_REDIRECT_ONLY';
const FISCAL = 'CONFIRMED_FISCAL_CONTACT';
const preview = {
    ok: true, status: 'REVIEW_REQUIRED', delivery_scope: QA,
    document_integrity_verified: true, recipient_authorization: 'NOT_PROVEN',
    send_allowed: false, outbox_queued: false,
    subject_preview: '[QA] Factura de prova', text_preview: 'La factura està emesa.\nProva interna.',
    attachment_name: 'factura-dev-qa.pdf'
};
const fiscalPreview = { ...preview, delivery_scope: FISCAL, recipient_authorization: FISCAL,
    send_allowed: true, subject_preview: 'Factura de prova', attachment_name: 'factura.pdf' };
function delivery(status, action = 'status', extras = {}) {
    const row = { ok: true, status, uuid_notification: NOTIFICATION,
        real_recipient_authorized: false,
        [action === 'send' ? 'delivery_scope' : 'recipient_scope']: QA };
    if (action !== 'cancel') row.smtp_accepted = status === 'SENT';
    if (action !== 'status') row.idempotency_reused = false;
    return { ...row, ...extras };
}
function fiscalDelivery(status, action = 'status', extras = {}) {
    return delivery(status, action, { real_recipient_authorized: true,
        [action === 'send' ? 'delivery_scope' : 'recipient_scope']: FISCAL, ...extras });
}
class MemoryStorage {
    constructor() { this.rows = new Map(); this.fail = false; }
    getItem(key) { return this.rows.get(key) ?? null; }
    setItem(key, value) { if (this.fail) throw new Error('Quota'); this.rows.set(key, value); }
    removeItem(key) { this.rows.delete(key); }
}
function harness(handler = () => delivery('PENDING', 'send'), options = {}) {
    const calls = [];
    const storage = options.storage || new MemoryStorage();
    let generated = 0;
    const controller = new MailController({
        documentId: 7, storageScope: SCOPE, storage,
        createCommandId: () => { ++generated; return generated === 1 ? COMMAND : NEXT_COMMAND; },
        request: async (action, payload) => {
            calls.push({ action, payload });
            return action === 'preview'
                ? (options.deliveryScope === FISCAL ? fiscalPreview : preview)
                : handler(action, payload, storage, controller);
        }, ...options
    });
    return { controller, calls, storage, generated: () => generated };
}

test('preview does not queue and send requires explicit confirmation', async () => {
    const h = harness();
    assert.equal(await h.controller.send(true), false);
    assert.equal(await h.controller.preview(), true);
    assert.equal(await h.controller.send(false), false);
    assert.deepEqual(h.calls.map(c => c.action), ['preview']);
    assert.equal(h.generated(), 0);
});

test('first confirmed send durably stores identity before calling the gateway', async () => {
    const h = harness((action, payload, storage, controller) => {
        assert.equal(action, 'send');
        const record = JSON.parse(storage.getItem(controller.key));
        assert.equal(record.command_id, payload.command_id);
        assert.equal(record.document_id, 7);
        return delivery('SENT', 'send');
    });
    await h.controller.preview();
    assert.equal(await h.controller.send(true), true);
    assert.equal(h.controller.snapshot().status, 'SENT');
    assert.equal(h.generated(), 1);
    assert.deepEqual(h.calls[1].payload, { document_id: 7, command_id: COMMAND, confirmation: 'SEND_DEV_TEST_ONLY' });
    const saved = JSON.parse(h.storage.getItem(h.controller.key));
    assert.deepEqual(Object.keys(saved).sort(), ['command_id', 'document_id', 'uuid_notification', 'version']);
    assert.equal(saved.uuid_notification, NOTIFICATION);
});

test('storage failure prevents any submit and does not erase a journal', async () => {
    const h = harness();
    await h.controller.preview();
    h.storage.fail = true;
    assert.equal(await h.controller.send(true), false);
    assert.equal(h.controller.snapshot().storageBlocked, true);
    assert.deepEqual(h.calls.map(c => c.action), ['preview']);
});

test('lost submit blocks send until read, then replays the exact same command', async () => {
    let submits = 0;
    const h = harness(action => {
        if (action === 'status') return delivery('PENDING');
        if (++submits === 1) throw new RequestError(0);
        return delivery('SENT', 'send', { idempotency_reused: true });
    });
    await h.controller.preview();
    await h.controller.send(true);
    assert.equal(h.controller.snapshot().status, 'UNKNOWN');
    const before = h.calls.length;
    assert.equal(await h.controller.send(true), false);
    assert.equal(h.calls.length, before);
    await h.controller.recover();
    assert.equal(h.controller.snapshot().status, 'PENDING');
    await h.controller.send(true);
    assert.equal(h.controller.snapshot().status, 'SENT');
    assert.equal(h.generated(), 1);
    assert.deepEqual(h.calls.filter(c => c.action === 'send').map(c => c.payload.command_id), [COMMAND, COMMAND]);
    assert.deepEqual(h.calls.map(c => c.action), ['preview', 'send', 'status', 'status', 'send']);
});

test('reloaded tab never trusts cached delivery state or makes another key', async () => {
    const initial = harness(() => delivery('PENDING', 'send'));
    await initial.controller.preview();
    await initial.controller.send(true);
    const h = harness(action => delivery('SENT', action), { storage: initial.storage });
    assert.equal(h.controller.snapshot().status, 'UNKNOWN');
    assert.equal(h.controller.snapshot().hasCommand, true);
    await h.controller.preview();
    assert.equal(await h.controller.send(true), false);
    await h.controller.recover();
    assert.equal(h.controller.snapshot().status, 'SENT');
    assert.equal(await h.controller.send(true), false);
    assert.equal(h.generated(), 0);
    assert.deepEqual(h.calls.map(c => c.action), ['preview', 'status']);
});

test('status race completing before replay prevents any second submit', async () => {
    const h = harness(action => action === 'status' ? delivery('SENT') : delivery('PENDING', 'send'));
    await h.controller.preview();
    await h.controller.send(true);
    await h.controller.send(true);
    assert.equal(h.controller.snapshot().status, 'SENT');
    assert.equal(h.calls.filter(c => c.action === 'send').length, 1);
});

test('unknown, ambiguous and failed deliveries cannot be resent, cancelled or reset', async () => {
    for (const status of ['AMBIGUOUS_REVIEW', 'FAILED_REVIEW']) {
        const h = harness(() => delivery(status, 'send'));
        await h.controller.preview(); await h.controller.send(true);
        const before = h.calls.length;
        assert.equal(await h.controller.send(true), false);
        assert.equal(await h.controller.cancel(true), false);
        assert.equal(await h.controller.startNew(), false);
        assert.equal(h.calls.length, before);
        assert.equal(h.generated(), 1);
    }
});

test('404 after lost submit preserves the original key for a safe replay', async () => {
    let submits = 0;
    const h = harness(action => {
        if (action === 'status') throw new RequestError(404);
        if (++submits === 1) throw new RequestError(0);
        return delivery('PENDING', 'send');
    });
    await h.controller.preview(); await h.controller.send(true);
    await h.controller.recover();
    assert.equal(h.controller.snapshot().status, 'NOT_REGISTERED');
    await h.controller.send(true);
    assert.equal(h.generated(), 1);
    assert.deepEqual(h.calls.filter(c => c.action === 'send').map(c => c.payload.command_id), [COMMAND, COMMAND]);
});

test('404 cannot erase a previously acknowledged notification', async () => {
    const h = harness(action => {
        if (action === 'status') throw new RequestError(404);
        return delivery('PENDING', 'send');
    });
    await h.controller.preview(); await h.controller.send(true);
    await h.controller.recover();
    assert.equal(h.controller.snapshot().status, 'UNKNOWN');
    assert.equal(h.controller.snapshot().canSend, false);
    assert.equal(h.controller.record.uuid_notification, NOTIFICATION);
});

test('SENT requires explicit SMTP acceptance and an unchanged notification identity', async () => {
    assert.equal(validDelivery(delivery('SENT', 'send', { smtp_accepted: false }), 'send'), false);
    assert.equal(validDelivery(delivery('PENDING', 'send', { smtp_accepted: true }), 'send'), false);
    assert.equal(validDelivery(delivery('PENDING', 'send', { idempotency_reused: 'false' }), 'send'), false);
    assert.equal(validDelivery(delivery('SENT', 'send', { uuid_notification: [NOTIFICATION] }), 'send'), false);
    const h = harness(action => action === 'status'
        ? delivery('SENT', 'status', { uuid_notification: 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee' })
        : delivery('PENDING', 'send'));
    await h.controller.preview(); await h.controller.send(true); await h.controller.recover();
    assert.equal(h.controller.snapshot().status, 'UNKNOWN');
    assert.equal(h.controller.record.uuid_notification, NOTIFICATION);
});

test('malformed successful submit remains recoverable and is never shown as sent', async () => {
    const h = harness(() => delivery('SENT', 'send', { smtp_accepted: undefined }));
    await h.controller.preview(); await h.controller.send(true);
    assert.equal(h.controller.snapshot().status, 'UNKNOWN');
    assert.equal(h.controller.record.command_id, COMMAND);
});

test('cancellation requires explicit confirmation and freshly pending state', async () => {
    const h = harness(action => action === 'status' ? delivery('PENDING')
        : action === 'cancel' ? delivery('CANCELLED', 'cancel') : delivery('PENDING', 'send'));
    await h.controller.preview(); await h.controller.send(true);
    assert.equal(await h.controller.cancel(false), false);
    assert.equal(await h.controller.cancel(true), true);
    assert.deepEqual(h.calls.map(c => c.action), ['preview', 'send', 'status', 'cancel']);
    assert.equal(h.controller.snapshot().status, 'CANCELLED');
    assert.equal(h.calls.at(-1).payload.command_id, COMMAND);
});

test('cancellation cannot run after a worker has accepted the queued message', async () => {
    const h = harness(action => action === 'status' ? delivery('SENT') : delivery('PENDING', 'send'));
    await h.controller.preview(); await h.controller.send(true);
    assert.equal(await h.controller.cancel(true), false);
    assert.equal(h.controller.snapshot().status, 'SENT');
    assert.equal(h.calls.filter(c => c.action === 'cancel').length, 0);
});

test('an explicit new test is possible only after a refreshed safe terminal', async () => {
    const h = harness(action => delivery('SENT', action));
    await h.controller.preview(); await h.controller.send(true);
    assert.equal(h.generated(), 1);
    assert.equal(await h.controller.startNew(), true);
    assert.equal(h.controller.snapshot().status, 'NEW');
    assert.equal(h.controller.snapshot().preview, null);
    assert.equal(h.storage.getItem(h.controller.key), null);
    assert.equal(await h.controller.send(true), false);
    await h.controller.preview(); await h.controller.send(true);
    assert.equal(h.generated(), 2);
    assert.deepEqual(h.calls.filter(c => c.action === 'send').map(c => c.payload.command_id), [COMMAND, NEXT_COMMAND]);
});

test('double click while request is in flight cannot create a second command', async () => {
    let resolveSubmit;
    const h = harness(() => new Promise(resolve => { resolveSubmit = resolve; }));
    await h.controller.preview();
    const first = h.controller.send(true);
    assert.equal(await h.controller.send(true), false);
    assert.equal(h.generated(), 1);
    resolveSubmit(delivery('PENDING', 'send'));
    await first;
    assert.equal(h.calls.filter(c => c.action === 'send').length, 1);
});

test('corrupt journal is retained and blocks a new send', async () => {
    const storage = new MemoryStorage();
    storage.setItem('uc049.qa.v1.' + SCOPE + '.7', '{"command_id":"broken"}');
    const h = harness(undefined, { storage });
    await h.controller.preview();
    assert.equal(await h.controller.send(true), false);
    assert.equal(h.controller.snapshot().storageBlocked, true);
    assert.equal(storage.getItem(h.controller.key), '{"command_id":"broken"}');
    assert.equal(h.generated(), 0);
});

test('actor namespaces and document IDs cannot adopt each other’s command', async () => {
    const h = harness(); await h.controller.preview(); await h.controller.send(true);
    const otherActor = harness(undefined, { storage: h.storage, storageScope: 'b'.repeat(64) });
    const otherDocument = harness(undefined, { storage: h.storage, documentId: 8 });
    assert.equal(otherActor.controller.snapshot().hasCommand, false);
    assert.equal(otherDocument.controller.snapshot().hasCommand, false);
});

test('cryptographic UUID fallback has correct UUIDv4 version and variant', () => {
    const id = newCommandId({ getRandomValues(bytes) { bytes.fill(255); } });
    assert.match(id, /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/);
});

test('disabled page configuration does not even inspect or alter invoice DOM', () => {
    let inspected = false;
    mount({ sifUc049InvoiceMailConfig: { enabled: false },
        document: { getElementById() { inspected = true; throw new Error('Unexpected DOM access'); } } });
    assert.equal(inspected, false);
});

test('fiscal scope accepts only confirmed fiscal contact preview and delivery', () => {
    assert.equal(validPreview(fiscalPreview, FISCAL), true);
    assert.equal(validPreview(preview, FISCAL), false);
    assert.equal(validPreview(fiscalPreview, QA), false);
    assert.equal(validPreview({ ...fiscalPreview, send_allowed: false }, FISCAL), false);
    assert.equal(validDelivery(fiscalDelivery('SENT', 'send'), 'send', FISCAL), true);
    assert.equal(validDelivery(delivery('SENT', 'send'), 'send', FISCAL), false);
    assert.equal(validDelivery(fiscalDelivery('SENT', 'send'), 'send', QA), false);
});

test('fiscal send and cancel use fixed confirmations without recipient input', async () => {
    const h = harness(action => action === 'status' ? fiscalDelivery('PENDING')
        : action === 'cancel' ? fiscalDelivery('CANCELLED', 'cancel') : fiscalDelivery('PENDING', 'send'),
    { deliveryScope: FISCAL });
    await h.controller.preview();
    assert.equal(h.controller.snapshot().preview.attachment, 'factura.pdf');
    await h.controller.send(true); await h.controller.cancel(true);
    assert.deepEqual(h.calls.find(c => c.action === 'send').payload,
        { document_id: 7, command_id: COMMAND, confirmation: 'SEND_CONFIRMED_FISCAL_CONTACT' });
    assert.deepEqual(h.calls.find(c => c.action === 'cancel').payload,
        { command_id: COMMAND, confirmation: 'CANCEL_UNSENT_FISCAL_INVOICE' });
    assert.equal(h.controller.snapshot().status, 'CANCELLED');
});

test('QA and fiscal commands cannot adopt each other’s journal for the same actor/document', async () => {
    const qa = harness(); await qa.controller.preview(); await qa.controller.send(true);
    const fiscal = harness(action => fiscalDelivery('SENT', action),
        { storage: qa.storage, deliveryScope: FISCAL });
    assert.notEqual(fiscal.controller.key, qa.controller.key);
    assert.equal(fiscal.controller.snapshot().hasCommand, false);
    await fiscal.controller.preview(); await fiscal.controller.send(true);
    assert.equal(qa.storage.rows.size, 2);
    assert.equal(qa.controller.snapshot().status, 'PENDING');
    assert.equal(fiscal.controller.snapshot().status, 'SENT');
});

test('fiscal timeout recovery keeps its own command and cannot switch to QA delivery', async () => {
    let submits = 0;
    const h = harness(action => {
        if (action === 'status') return fiscalDelivery('PENDING');
        if (++submits === 1) throw new RequestError(0);
        return fiscalDelivery('SENT', 'send', { idempotency_reused: true });
    }, { deliveryScope: FISCAL });
    await h.controller.preview(); await h.controller.send(true); await h.controller.recover();
    await h.controller.send(true);
    assert.equal(h.controller.snapshot().status, 'SENT');
    assert.equal(h.generated(), 1);
    assert.deepEqual(h.calls.filter(c => c.action === 'send').map(c => c.payload.command_id), [COMMAND, COMMAND]);
    assert.equal(h.controller.record.command_id, COMMAND);
});

test('fiscal conflict asks to review document and confirm billing data without enabling send', async () => {
    const h = harness(undefined, { deliveryScope: FISCAL,
        request: async () => { throw new RequestError(409); } });
    await h.controller.preview();
    assert.match(h.controller.snapshot().error, /confirma les dades de facturació/);
    assert.equal(h.controller.snapshot().canSend, false);
    assert.equal(h.generated(), 0);
});

test('fiscal DEV presentation states the actual QA destination; other environments state fiscal contact', async () => {
    const dev = harness(action => fiscalDelivery('SENT', action), { deliveryScope: FISCAL, development: true });
    const standard = harness(action => fiscalDelivery('SENT', action), { deliveryScope: FISCAL });
    await dev.controller.preview(); await dev.controller.send(true);
    await standard.controller.preview(); await standard.controller.send(true);
    assert.match(dev.controller.snapshot().message, /bústia de proves/);
    assert.match(standard.controller.snapshot().message, /contacte fiscal confirmat/);
});

test('arbitrary scopes are not accepted as a new mail channel', () => {
    assert.throws(() => harness(undefined, { deliveryScope: 'TO_ANY_ADDRESS' }), /Invalid UC049 delivery scope/);
    assert.equal(validDelivery(fiscalDelivery('SENT'), 'status', 'TO_ANY_ADDRESS'), false);
});

// Small DOM fixture exercises the actual mounting/event code. This is not a
// browser rendering test and does not replace the deferred hosting check.
class DomElement {
    constructor(tag) {
        this.tagName = tag; this.children = []; this.dataset = {}; this.listeners = new Map();
        this.attributes = new Map(); this.className = ''; this.textContent = ''; this.parent = null;
        this.disabled = false; this.hidden = false; this.root = false;
    }
    get isConnected() { return this.root || !!this.parent?.isConnected; }
    append(...children) { for (const child of children) { child.parent = this; this.children.push(child); } }
    setAttribute(name, value) { this.attributes.set(name, value); }
    getAttribute(name) { return this.attributes.get(name) ?? null; }
    addEventListener(name, callback) { this.listeners.set(name, callback); }
    fire(name) { return this.listeners.get(name)?.(); }
    focus() {}
    insertAdjacentElement(position, other) {
        assert.equal(position, 'afterend');
        other.parent = this.parent;
        this.parent.children.splice(this.parent.children.indexOf(this) + 1, 0, other);
    }
    descendants() { return this.children.flatMap(child => [child, ...child.descendants()]); }
    querySelectorAll(selector) {
        assert.equal(selector, '.uc007-sif-document-download[data-document-id]');
        return this.descendants().filter(node => node.className === 'uc007-sif-document-download'
            && node.getAttribute('data-document-id') !== null);
    }
    set innerHTML(_) { throw new Error('Mail content must never be interpreted as HTML'); }
}
function domHarness(development) {
    const modal = new DomElement('div'); modal.root = true;
    const line = new DomElement('li'); modal.append(line);
    const download = new DomElement('button');
    download.className = 'uc007-sif-document-download'; download.setAttribute('data-document-id', '7');
    line.append(download);
    const calls = [];
    const win = {
        sifUc049InvoiceMailConfig: { enabled: true, qa_enabled: development, development,
            csrf: 'b'.repeat(64), storage_scope: SCOPE },
        document: {
            getElementById: name => name === 'modalConsultaInformacio' ? modal : null,
            createElement: tag => new DomElement(tag),
            createTextNode: text => { const n = new DomElement('#text'); n.textContent = text; return n; }
        },
        sessionStorage: new MemoryStorage(), crypto: require('node:crypto').webcrypto,
        MutationObserver: class { constructor(callback) { this.callback = callback; } observe() {} },
        AbortController, setTimeout, clearTimeout,
        fetch: async (url, options) => {
            calls.push({ url, options });
            const fiscal = url.includes('Invoice');
            const p = fiscal ? fiscalPreview : preview;
            const response = url.includes('Preview')
                ? { ...p, text_preview: '<strong>Text literal del missatge</strong>' }
                : fiscal ? fiscalDelivery('SENT', 'send') : delivery('SENT', 'send');
            return { ok: true, status: 200, text: async () => JSON.stringify(response) };
        }
    };
    mount(win);
    return { modal, win, calls, panels: modal.descendants().filter(n => n.tagName === 'details') };
}
const flush = () => new Promise(resolve => setImmediate(resolve));

test('DOM fixture mounts both DEV modes and sends through the corresponding fixed gateways', async () => {
    const h = domHarness(true);
    assert.deepEqual(h.panels.map(p => p.dataset.uc049Scope), [FISCAL, QA]);
    assert.deepEqual(h.panels.map(p => p.children[0].textContent), ['Enviar factura per correu', 'Prova de correu']);
    for (const panel of h.panels) {
        panel.open = true; panel.fire('toggle'); await flush();
        const nodes = panel.descendants();
        const text = nodes.find(n => n.tagName === 'pre');
        assert.equal(text.textContent, '<strong>Text literal del missatge</strong>');
        const checkbox = nodes.find(n => n.tagName === 'input');
        const send = nodes.find(n => n.dataset.uc049Action === 'send');
        assert.equal(send.disabled, true);
        checkbox.checked = true; checkbox.fire('change');
        assert.equal(send.disabled, false);
        send.fire('click'); await flush();
        assert.match(nodes.find(n => n.className === 'uc049-mail-status').textContent, /bústia de proves/);
    }
    assert.deepEqual(h.calls.map(c => c.url), [
        '/ajax/alumnes/sifUc049InvoicePreview.php', '/ajax/alumnes/sifUc049InvoiceSend.php',
        '/ajax/alumnes/sifUc049QaPreview.php', '/ajax/alumnes/sifUc049QaSend.php'
    ]);
    for (const call of h.calls) {
        assert.equal(call.options.method, 'POST');
        assert.equal(call.options.credentials, 'same-origin');
        assert.equal(call.options.headers['X-CSRF-Token'], 'b'.repeat(64));
        assert.equal(call.options.headers['X-Requested-With'], 'XMLHttpRequest');
    }
    assert.equal(h.win.sessionStorage.rows.size, 2);
});

test('DOM fixture outside DEV exposes fiscal action only', () => {
    const h = domHarness(false);
    assert.equal(h.panels.length, 1);
    assert.equal(h.panels[0].dataset.uc049Scope, FISCAL);
    assert.equal(h.calls.length, 0);
});
