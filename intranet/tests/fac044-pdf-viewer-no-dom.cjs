// Presentation and object URL lifecycle contract only. No HTTP, DB or document fixture.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync(__dirname+'/../public/js/gestio-devolucions.js','utf8');
const css=fs.readFileSync(__dirname+'/../public/css/gestio-devolucions.css','utf8');
const shell=fs.readFileSync(__dirname+'/../app/IntranetDevAccess.php','utf8');
const urls=[];
const context={URL:{revokeObjectURL:url=>urls.push(url)}};
vm.runInNewContext(source.slice(source.indexOf('function invoiceReadinessMessage('),source.indexOf('function invoiceAccessMessage('))+
    source.slice(source.indexOf('let caseInvoicePdfUrl='),source.indexOf('function bindInvoiceDocuments('))+
    ';globalThis.api={invoiceReadinessMessage,releaseCaseInvoicePdf,remember:url=>caseInvoicePdfUrl=url};',context);
const {invoiceReadinessMessage,releaseCaseInvoicePdf,remember}=context.api;
assert.match(invoiceReadinessMessage('READ_GATE_BOOTSTRAP_MISMATCH'),/pin de sessió no coincideix/);
assert.match(invoiceReadinessMessage('READ_GATE_CONTEXT_MISMATCH'),/pin del context de factures no coincideix/);
assert.equal(invoiceReadinessMessage('anything else'),'àmbit no disponible');
releaseCaseInvoicePdf();assert.deepEqual(urls,[]);
remember('blob:unit-test-only');releaseCaseInvoicePdf();releaseCaseInvoicePdf();
assert.deepEqual(urls,['blob:unit-test-only']);
const viewer=source.slice(source.indexOf('function bindInvoiceDocuments('),source.indexOf('function openCase('));
assert.match(viewer,/id="caseInvoicePdf">Veure PDF<\/button>/);
assert.match(viewer,/response\.ok\|\|!\/\^application/);
assert.match(viewer,/!current\(n\)\|\|!blob\.size\|\|blob\.size>20971520/);
assert.match(viewer,/createElement\('iframe'\)/);
assert.match(viewer,/frame\.src=url/);
assert.match(viewer,/link\.download='factura-'/);
assert.match(viewer,/open\.rel='noopener noreferrer'/);
assert.match(source,/onclose=\(\)=>\{ if\(!\$\('modal'\)\.open\)\{releaseCaseInvoicePdf\(\)/);
assert.match(css,/\.case-invoice-pdf-frame\{display:block;width:100%/);
const portal=shell.slice(shell.indexOf('function renderPendingRefundPortal('),shell.indexOf('function renderUc004Portal('));
assert.match(portal,/frame-src blob:; object-src 'none';/);
console.log('PASS FAC044 PDF presentation, fixed pin diagnostics, lifecycle and scoped CSP');
