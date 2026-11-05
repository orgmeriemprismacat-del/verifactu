'use strict';

// Deferred static regression gate for UC-116 / issue #1120.
// Does not contact HTTP, MySQL, SIF or a real browser.
// Execute during the jointly scheduled validation campaign:
// node intranet/tests/uc1120-safe-readonly-modal.test.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const page = fs.readFileSync(path.join(root, 'alumnes-mostrar-alumne.php'), 'utf8');
const js = fs.readFileSync(path.join(root, 'public/js/uc116-descompte-consulta.js'), 'utf8');
const api = fs.readFileSync(path.join(root, 'ajax/alumnes/uc116ResumDescompte.php'), 'utf8');
const gate = fs.readFileSync(path.join(root, 'UC116DiscountSummaryAccess.php'), 'utf8');
const reader = fs.readFileSync(path.join(root, 'UC116DiscountSummaryReader.php'), 'utf8');
let count = 0;
function check(yes, label) {
    assert.ok(yes, label);
    count += 1;
}
check(page.includes('if ($uc116DiscountSummaryAuthorized): ?>') &&
    page.includes('id="uc116-discount-readonly-dialog"'), 'Read-only dialog must require UC116 page authorization');
check(page.includes('id="uc116-discount-readonly-detail"'), 'Dedicated result region exists');
check(page.includes('<form method="dialog">'), 'Dialog closes without a network mutation');
check(!page.includes('id="modalConsultaInformacio"'), 'No reconstructed legacy payment modal');
check(!page.includes('id="id-insc"'), 'UC106 must not attach payment-link behaviour to UC116 dialog');
check(js.includes("document.getElementById('uc116-discount-readonly-dialog')"), 'Client targets only new dialog');
check(js.includes("typeof readOnlyDialog.showModal === 'function'"), 'Graceful fallback for unsupported native dialog');
check(js.includes('readOnlyDialog.showModal()'), 'Authorized lookup may open the detail');
check(js.includes('if (version !== directVersion) return;'), 'Stale request cannot populate or reopen modal');
check(js.includes('readOnlyDetail?.replaceChildren()'), 'Old details cleared on close and new search');
check(js.includes('content(result.entry)'), 'Existing authorized response reused');
check(js.includes('node.textContent = text'), 'Read model values inserted as text, not HTML');
check(api.includes("UC116DiscountSummaryAccess::actor(") && api.includes("UC116DiscountSummaryAccess::assertCsrf("),
    'Backend revalidates session/role and CSRF');
check(api.includes("'detail'") && api.includes("UC116DiscountSummaryReader"), 'Backend uses existing read model');
check(reader.includes('FROM inscripcions WHERE ID=?'), 'Read model filters exact enrollment');
check(reader.includes('WHERE TIPUS_DESC IN (5,6,7,8)'), 'Historical 5–8 preserved');
check(gate.includes("'SECRETARIA', 'GESTIO', 'FACTURACIO'"), 'Read metadata roles exact');
check(!js.includes('guardarDadesPagament_ConsultaInformacio.php') &&
    !js.includes('guardarEnviarDadesPagament_ConsultaInformacio.php'),
    'Dialog does not restore withdrawn legacy money GET callers');
check(!page.includes('<script src="/js/alumnes-mostrar-alumne.min.js'), 'No legacy minified writer promoted');
check(!api.includes('UPDATE inscripcions') && !api.includes('INSERT INTO') &&
    !api.includes('DELETE FROM'), 'Detail endpoint makes no mutations');
check(page.includes('id="uc1120-discount-document-form"') &&
    page.includes('autocomplete="off"'), 'Exact-document administrative form is not a public search');
check(page.includes('/js/uc116-descompte-consulta.js?ver=uc116-4-uc087'), 'Asset version matches new scoped client');
check(js.includes("request('search_document'") &&
    js.includes('documentInput.value.trim() !== documentValue'), 'Search input binds to latest response');
check(js.includes('directForm.requestSubmit()'), 'Search selection reuses canonical per-ID reader');
check(api.includes("LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/mostrar-alumne/')"),
    'Broad lookup requires the existing Consulta alumne page permission');
check(api.includes("UC116DiscountSummaryAccess::assertCsrf(") && api.includes("UC116DiscountSummaryAccess::actor("),
    'Search does not bypass metadata-role and CSRF checks');
check(reader.includes('WHERE DNI=? ORDER BY ID DESC LIMIT 21'), 'Exact prepared lookup with bounded results');
check(reader.includes(" 'id_insc' =>") && !reader.includes(" 'dni' =>"),
    'Lookup response contains only enrollment selectors, not document identifier');
check(page.includes('minlength="3" maxlength="30"') &&
    page.includes('pattern="[A-Za-z0-9 .\\/\\-]{3,30}"'), 'Academic 3–30 document syntax reaches HTML');
check(js.includes('/^[A-Za-z0-9 .\\/-]{3,30}$/'), 'Browser lookup permits academic separators without stripping them');
check(api.includes('UC116DiscountSummaryReader::documentQuery(') &&
    reader.includes('$document = self::documentQuery($document);'), 'API and direct reader share academic query validation');
check((reader.match(/!\$stmt->execute\(\) \|\| !\$stmt->store_result\(\)/g) || []).length === 3,
    'Every read rejects failed execution or result storage');
check(reader.includes('while (($fetched = $stmt->fetch()) !== null)') &&
    reader.includes('$fetched !== true || $seen >= $expected'), 'False fetch is not a successful end of data');
check(reader.includes('if ($seen !== $expected)') &&
    reader.includes("'UC116_WEB_READ_INCOMPLETE', 503"), 'Truncated stored result rejects the whole read');
check(reader.includes('if ($stmt->errno !== 0)'), 'Terminal driver error cannot masquerade as normal EOF');
check(reader.includes('if (count($rows) < $limit)') && reader.includes('++$seen;'),
    'Look-ahead row is verified without expanding the visible result');
console.log(`UC1120 static contract: ${count} PASS / 0 FAIL`);
