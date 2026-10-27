'use strict';

// Static QA contract for the composed INTRANET -> PAY PDF-only recipient
// channel, not a functional browser/HTTP/MySQL test. No external I/O.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..', '..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const proxy = read('intranet/ajax/alumnes/sifDocument.php');
const ui = read('intranet/js/alumnes-factura.js');
const client = read('intranet/SifInternalDocumentClient.php');
const policy = read('sif/src/Service/ResolvedDocumentAuthorizationPolicy.php');
const endpoint = read('sif/public/api/documents/download.php');
let count = 0;
function assert(ok, label) {
  if (!ok) throw new Error('UC078/080 recipient PDF source contract: ' + label);
  ++count;
  console.log('[PASS] ' + label);
}
const before = (s,a,b) => s.indexOf(a) >= 0 && s.indexOf(b) >= 0 && s.indexOf(a) < s.indexOf(b);
assert(before(proxy, "getenv('SIF_UC080_DOCUMENT_ENABLED') === '1'", "require_once $root"),
  'off-by-default proxy guard before loading privileged clients');
assert(proxy.includes("!== 'POST'") && proxy.includes('http_response_code(405)'),
  'recipient download requires POST');
assert(proxy.includes("SifInvoiceReadContext::authenticate()") && proxy.includes("SifInternalDocumentClient())->download("),
  'authenticated context uses internal signed document client');
assert(proxy.includes('131073') && proxy.includes('131072'),
  'proxy rejects oversized request before forwarding');
assert(proxy.includes("!== 'application/pdf'") && proxy.includes("strtoupper($documentType) !== 'PDF'"),
  'proxy rejects XML, QR and unknown MIME/types');
assert(proxy.includes("(string) $returnedId !== (string) $documentId"),
  'proxy validates upstream document identity');
assert(before(proxy,"$contentType !== 'application/pdf'","echo $bytes;"),
  'PDF validation happens before any attachment bytes leave proxy');
assert(client.includes("'Accept: application/pdf',") &&
  !client.includes('Accept: application/octet-stream, application/pdf, application/xml, image/png'),
  'signed INTRANET client accepts fiscal PDF only');
assert(proxy.includes("'factura-document-' . $documentId . '.pdf'") &&
  proxy.includes('\\.pdf$') && !proxy.includes("'.xml'"),
  'attachment fallback and upstream filename are constrained to PDF');
assert(proxy.includes('no-store') && proxy.includes('nosniff') && proxy.includes('20971520'),
  'private proxy does not cache response and caps document body');
assert(ui.includes("typeof doc.TIPUS === 'string'") &&
  ui.includes("doc.TIPUS.toUpperCase() === 'PDF'") &&
  ui.includes("['READY', 'ARCHIVED'].indexOf(documentState) !== -1"),
  'UI marks only READY/ARCHIVED fiscal PDFs as downloadable');
assert(before(ui,"var fiscalPdf = typeof doc.TIPUS", "if (downloadable && validId)"),
  'UI PDF and READY gate precedes creation of download action');
assert(ui.includes("2147483647") && ui.includes('validId'),
  'UI retains strict positive bounded document ID');
assert(policy.includes("strtoupper($type) !== 'PDF'") &&
  policy.includes('strtolower($invoiceUuid) !== strtolower($documentUuid)'),
  'SIF policy independently enforces PDF-only and invoice ownership');
assert(before(endpoint,'->authenticate(', 'DocumentDownloadId::fromJson'),
  'PAY signed endpoint authenticates before parsing document ID');
assert(endpoint.includes("header('Cache-Control: private, no-store") &&
  endpoint.includes("header('X-Content-Type-Options: nosniff')"),
  'PAY signed endpoint also prohibits cache and sniffing');
console.log('UC-078/080 recipient PDF-only static composition: ' + count + ' PASS, 0 FAIL');
