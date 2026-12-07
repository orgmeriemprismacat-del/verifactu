'use strict';

// Actual Chromium, with synthetic transport. No DB, SIF, documents or identities from PrisMa.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const source = fs.readFileSync(path.join(__dirname, '../js/invoice-treatment-review.js'), 'utf8');
const A = '11111111-1111-4111-8111-111111111111';
const B = '22222222-2222-4222-8222-222222222222';
const ROOT = 'http://treatment-documents.test';
const markup = '<main><a id="back" href="/alumnes/factura/">Consulta</a>' +
    '<form id="treatment-search"><input id="treatment-uuid"><button type="submit">Consultar</button></form>' +
    '<p id="treatment-status"></p><section id="treatment-result"></section></main>';
function row(id = '17', extra = {}) {
    return {id, invoice_uuid: A, type: 'PDF', state: 'READY', created_at: '2026-10-25', ...extra};
}
function view(uuid = A, extra = {}) {
    return {ok: true, invoice: {uuid, number: 'A/1', billing: {}, total: '10.00', pdf_status: 'READY'},
        documents: {availability: 'ROWS_EXPOSED', rows: [row('17', {invoice_uuid: uuid})]}, ...extra};
}
(async () => {
    let browser;
    let passed = 0;
    const pass = label => { passed++; process.stdout.write('PASS ' + label + '\n'); };
    try {
        browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium',
            headless: true, args: ['--no-sandbox']});
        const context = await browser.newContext({acceptDownloads: true, serviceWorkers: 'block'});
        const page = await context.newPage();
        let responseView = view();
        const requests = [];
        const docRequests = [];
        const downloads = [];
        page.on('download', download => downloads.push(download));
        let documentHandler = route => route.fulfill({status: 200, contentType: 'application/pdf',
            headers: {'Content-Disposition': 'attachment; filename="../../malicious.html"'}, body: '%PDF-synthetic'});
        await page.route('**/*', async route => {
            const request = route.request();
            if (request.url() === ROOT + '/') return route.fulfill({status: 200, contentType: 'text/html', body: markup});
            if (request.url().startsWith(ROOT + '/alumnes/factura/')) {
                return route.fulfill({status: 200, contentType: 'text/html', body: '<p id="destination">Consulta de factures</p>'});
            }
            if (request.url() === ROOT + '/ajax/alumnes/sifTractamentFactura.php') {
                requests.push(request.postDataJSON());
                return route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(responseView)});
            }
            if (request.url() === ROOT + '/ajax/alumnes/sifDocument.php') {
                docRequests.push({body: request.postDataJSON(), headers: request.headers(), method: request.method(), url: request.url()});
                return documentHandler(route);
            }
            return route.abort();
        });
        async function reset(extra = {}) {
            if (await page.locator('#treatment-facts').count()) {
                await page.locator('#treatment-facts').fill('');
                await page.locator('#treatment-operation').fill('');
            }
            responseView = view(A, extra);
            await page.goto(ROOT + '/');
            await page.addScriptTag({content: source});
            await page.locator('#treatment-uuid').fill(A);
            await page.locator('#treatment-search').evaluate(form => form.requestSubmit());
            await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'ready');
        }
        async function clickDocument(id = '17') {
            await page.locator('.treatment-document-download[data-document-id="' + id + '"]').first().click();
        }
        async function documentState(state) {
            await page.waitForFunction(wanted => document.querySelector('#treatment-document-status').dataset.state === wanted, state);
        }

        await reset({invoice: {...view().invoice, pdf_status: '<img src=x onerror="window.documentXss=1">'},
            documents: {availability: 'ROWS_EXPOSED', rows: [
                row('17'), row('18', {type: 'XML'}), row('19', {type: 'QR'}), row('20', {state: 'CREATED'}),
                row('21', {state: 'ARCHIVED'}), row('22', {type: '<script>window.documentXss=2</script>'}),
                row('23', {created_at: '<img src=x onerror="window.documentXss=3">', PATH_FITXER: 'PRIVATE_PATH', HASH_FITXER: 'PRIVATE_HASH'}),
                row('17')
            ]}});
        assert.equal(await page.locator('#treatment-documents tbody tr').count(), 8);
        assert.equal(await page.locator('#treatment-documents .treatment-document-download').count(), 4);
        assert.equal(await page.locator('[data-document-id="18"], [data-document-id="19"], [data-document-id="20"], [data-document-id="22"]').count(), 0);
        assert.equal(await page.locator('#treatment-documents img, #treatment-documents script').count(), 0);
        assert.equal(await page.evaluate(() => window.documentXss), undefined);
        assert.ok((await page.locator('#treatment-documents').textContent()).includes('<script>'));
        assert.ok(!(await page.locator('#treatment-documents').textContent()).includes('PRIVATE_'));
        assert.equal(docRequests.length, 0);
        pass('document rows preserve duplicates and hostile text; only READY/ARCHIVED PDF has a read control, without prefetch');

        for (const documents of [undefined, {availability: 'NOT_EXPOSED', rows: []}, {availability: 'EMPTY_PROJECTION', rows: []},
            {availability: 'ROWS_EXPOSED', rows: [row('17', {invoice_uuid: B})]},
            {availability: 'ROWS_EXPOSED', rows: [row('2147483648')]},
            {availability: 'ROWS_EXPOSED', rows: [row(17)]}]) {
            await reset({documents});
            assert.equal(await page.locator('.treatment-document-download').count(), 0);
            assert.ok(!(await page.locator('#treatment-documents').textContent()).includes('No existeixen'));
        }
        assert.equal(docRequests.length, 0);
        pass('redacted, absent, malformed or foreign document metadata never creates a download target or inferred absence');

        await reset();
        let dialogCount = 0;
        const rejectDialog = async dialog => { dialogCount++; await dialog.dismiss(); };
        page.on('dialog', rejectDialog);
        await page.locator('#treatment-operation').fill('PRIVATE OPERATION');
        await page.locator('#treatment-facts').fill('PRIVATE FACTS');
        const [download] = await Promise.all([page.waitForEvent('download'), clickDocument()]);
        await documentState('ready');
        assert.equal(download.suggestedFilename(), 'factura-document-17.pdf');
        const file = await download.path();
        assert.equal(fs.readFileSync(file, 'utf8'), '%PDF-synthetic');
        assert.equal(await page.locator('#treatment-facts').inputValue(), 'PRIVATE FACTS');
        assert.equal(dialogCount, 0);
        assert.deepEqual(docRequests.at(-1).body, {document_id: '17'});
        assert.equal(docRequests.at(-1).method, 'POST');
        assert.equal(docRequests.at(-1).headers['x-requested-with'], 'XMLHttpRequest');
        assert.equal(docRequests.at(-1).headers['accept'], 'application/pdf');
        assert.ok(!JSON.stringify(docRequests).includes('PRIVATE'));
        assert.equal(page.url(), ROOT + '/');
        assert.deepEqual(await page.evaluate(() => [localStorage.length, sessionStorage.length]), [0, 0]);
        page.off('dialog', rejectDialog);
        pass('PDF download uses fixed POST, ID alone and a deterministic attachment name; draft, history and storage stay unchanged');

        documentHandler = route => route.fulfill({status: 403, contentType: 'application/json', body: '{"error":"SECRET SQL and upstream path"}'});
        const beforeDenied = downloads.length;
        await clickDocument();
        await documentState('error');
        assert.ok((await page.locator('#treatment-document-status').textContent()).includes('autorització'));
        assert.ok(!(await page.locator('#treatment-result').textContent()).includes('SECRET'));
        assert.equal(await page.locator('#treatment-facts').inputValue(), 'PRIVATE FACTS');
        assert.equal(downloads.length, beforeDenied);
        assert.ok(await page.locator('[data-document-id="17"]').isEnabled());
        pass('revoked document permission produces a local status, no download or leaked backend error, and preserves the draft');

        for (const status of [401, 404, 409, 503, 500]) {
            documentHandler = route => route.fulfill({status, contentType: 'application/json', body: '{"error":"SECRET"}'});
            await clickDocument();
            await documentState('error');
            assert.ok(!(await page.locator('#treatment-document-status').textContent()).includes('SECRET'));
        }
        assert.equal(downloads.length, beforeDenied);
        pass('authentication, missing document, integrity and service failures use fixed messages and never publish files');

        for (const media of ['text/html', 'application/json', 'application/xml', 'image/png', 'application/octet-stream']) {
            documentHandler = route => route.fulfill({status: 200, contentType: media, body: 'SECRET wrong format'});
            await clickDocument();
            await documentState('error');
            assert.ok(!(await page.locator('#treatment-document-status').textContent()).includes('SECRET'));
        }
        assert.equal(downloads.length, beforeDenied);
        pass('success status with HTML, JSON, XML, PNG or generic binary MIME cannot masquerade as a PDF');

        documentHandler = route => route.fulfill({status: 200, contentType: 'application/pdf', body: ''});
        await clickDocument();
        await documentState('error');
        assert.equal(downloads.length, beforeDenied);
        pass('an empty PDF body cannot be delivered');

        await reset();
        // Remount in a fresh fixture with a deferred injected transport.
        await page.goto(ROOT + '/');
        await page.evaluate(() => {
            const original = window.fetch;
            window.documentFetches = [];
            window.fetch = (url, options) => url.endsWith('/sifDocument.php')
                ? new Promise(resolve => window.documentFetches.push({url, options, resolve})) : original(url, options);
        });
        await page.addScriptTag({content: source});
        await page.locator('#treatment-uuid').fill(A);
        await page.locator('#treatment-search').evaluate(form => form.requestSubmit());
        await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'ready');
        await clickDocument();
        await page.locator('[data-document-id="17"]').evaluate(button => { window.oldDocumentButton = button; button.click(); button.click(); });
        assert.equal(await page.evaluate(() => window.documentFetches.length), 1);
        assert.ok(await page.locator('[data-document-id="17"]').isDisabled());
        await page.locator('#treatment-clear').click();
        assert.equal(await page.evaluate(() => window.documentFetches[0].options.signal.aborted), true);
        await page.evaluate(() => {
            window.oldDocumentButton.click();
            window.documentFetches[0].resolve({ok: true, headers: new Headers({'Content-Type': 'application/pdf'}),
                blob: () => Promise.resolve(new Blob(['%PDF-OLD'], {type: 'application/pdf'}))});
        });
        await page.waitForTimeout(25);
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        assert.equal(downloads.length, beforeDenied);
        assert.equal(await page.evaluate(() => window.documentFetches.length), 1);
        pass('double click is serialized, clear aborts delivery, and detached or stale buttons cannot start a download');

        responseView = view();
        await page.locator('#treatment-uuid').fill(A);
        await page.locator('#treatment-search').evaluate(form => form.requestSubmit());
        await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'ready');
        await clickDocument();
        await page.evaluate(() => {
            window.resolveDocumentBlob = null;
            window.documentFetches[1].resolve({ok: true, headers: new Headers({'Content-Type': 'application/pdf'}),
                blob: () => new Promise(resolve => { window.resolveDocumentBlob = resolve; })});
        });
        await page.waitForFunction(() => typeof window.resolveDocumentBlob === 'function');
        responseView = view(B);
        await page.locator('#treatment-uuid').fill(B);
        await page.locator('#treatment-search').evaluate(form => form.requestSubmit());
        await page.waitForFunction(() => document.querySelector('#treatment-result').textContent.includes('22222222'));
        await page.evaluate(() => window.resolveDocumentBlob(new Blob(['%PDF-STALE'], {type: 'application/pdf'})));
        await page.waitForTimeout(25);
        assert.equal(downloads.length, beforeDenied);
        assert.equal(await page.locator('#treatment-document-status').textContent(), '');
        assert.equal(await page.evaluate(() => window.documentFetches[1].options.signal.aborted), true);
        pass('invoice changes cancel pending response bodies and suppress a late download even when transport ignores abort');

        await clickDocument();
        await page.locator('#treatment-clear').click();
        await page.evaluate(() => window.documentFetches[2].resolve({ok: false, status: 403}));
        await page.waitForTimeout(25);
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        assert.equal(await page.locator('#treatment-status').getAttribute('data-state'), 'idle');
        pass('a late denied response after clear cannot recreate document status or alter the fresh invoice state');

        await page.goto(ROOT + '/');
        await page.evaluate(() => {
            const original = window.fetch;
            window.testDocumentResponse = null;
            window.fetch = (url, options) => url.endsWith('/sifDocument.php')
                ? Promise.resolve(window.testDocumentResponse) : original(url, options);
        });
        responseView = view();
        await page.addScriptTag({content: source});
        await page.locator('#treatment-uuid').fill(A);
        await page.locator('#treatment-search').evaluate(form => form.requestSubmit());
        await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'ready');
        for (const length of ['0', '20971521', '-1', '1.5', '9'.repeat(100)]) {
            await page.evaluate(length => {
                window.documentBodyReads = 0;
                window.testDocumentResponse = {ok: true, headers: new Headers({'Content-Type': 'application/pdf', 'Content-Length': length}),
                    blob: () => { window.documentBodyReads++; return Promise.resolve(new Blob(['%PDF'])); }};
            }, length);
            await clickDocument();
            await documentState('error');
            assert.equal(await page.evaluate(() => window.documentBodyReads), 0);
        }
        await page.evaluate(() => {
            window.testDocumentResponse = {ok: true, headers: new Headers({'Content-Type': 'application/pdf'}),
                blob: () => Promise.resolve(new Blob([new Uint8Array(20971521)], {type: 'application/pdf'}))};
        });
        await clickDocument();
        await documentState('error');
        assert.equal(downloads.length, beforeDenied);
        pass('invalid or oversized declared lengths fail before body read, and an oversized body without a length cannot be delivered');

        await reset();
        // Capture URL lifecycle to prove the consumer releases its temporary attachment URL.
        await page.evaluate(() => {
            window.blobUrls = [];
            const create = URL.createObjectURL.bind(URL);
            const revoke = URL.revokeObjectURL.bind(URL);
            URL.createObjectURL = blob => { const url = create(blob); window.blobUrls.push({url, revoked: false}); return url; };
            URL.revokeObjectURL = url => { const row = window.blobUrls.find(row => row.url === url); if (row) row.revoked = true; revoke(url); };
        });
        documentHandler = route => route.fulfill({status: 200, contentType: 'application/pdf; charset=binary', body: '%PDF-clean'});
        await Promise.all([page.waitForEvent('download'), clickDocument()]);
        await documentState('ready');
        await page.waitForFunction(() => window.blobUrls.length === 1 && window.blobUrls[0].revoked === true);
        pass('successful attachment URLs are temporary and revoked after delivery');

        for (const target of ['#treatment-query-link', '#back']) {
            await reset();
            await page.locator('#treatment-facts').fill('KEEP UNSENT DRAFT');
            let count = 0;
            const decline = async dialog => { assert.equal(dialog.type(), 'beforeunload'); count++; await dialog.dismiss(); };
            page.once('dialog', decline);
            await page.locator(target).click();
            assert.equal(page.url(), ROOT + '/');
            assert.equal(await page.locator('#treatment-facts').inputValue(), 'KEEP UNSENT DRAFT');
            assert.equal(count, 1);
            page.once('dialog', async dialog => { assert.equal(dialog.type(), 'beforeunload'); count++; await dialog.accept(); });
            await Promise.all([page.waitForURL(ROOT + '/alumnes/factura/**'), page.locator(target).click()]);
            assert.equal(count, 2);
            assert.equal(await page.locator('#destination').count(), 1);
        }
        pass('query and return links each use one native unload warning; declining preserves the draft and accepting navigates');

        await reset();
        assert.equal(await page.evaluate(() => {
            const event = new Event('beforeunload', {cancelable: true});
            window.dispatchEvent(event); return event.defaultPrevented;
        }), false);
        await page.locator('#treatment-operation').fill('DIRTY');
        assert.equal(await page.evaluate(() => {
            const event = new Event('beforeunload', {cancelable: true});
            window.dispatchEvent(event); return event.defaultPrevented;
        }), true);
        page.once('dialog', dialog => dialog.accept());
        await page.locator('#treatment-discard').click();
        assert.equal(await page.evaluate(() => {
            const event = new Event('beforeunload', {cancelable: true});
            window.dispatchEvent(event); return event.defaultPrevented;
        }), false);
        pass('unload warnings are installed only for an actual unsent draft and removed on discard');
        await context.close();
        process.stdout.write(passed + ' PASS / 0 FAIL; real Chromium, synthetic HTTP only\n');
    } finally {
        if (browser) await browser.close();
    }
})().catch(error => { process.stderr.write(String(error.stack || error) + '\n'); process.exitCode = 1; });
