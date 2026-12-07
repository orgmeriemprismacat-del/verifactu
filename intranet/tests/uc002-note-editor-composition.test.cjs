'use strict';
// Read-only source/composition gate. This is NOT an HTTP, ACL or SMTP test.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const file = p => fs.readFileSync(path.join(root, p), 'utf8');
const pageTag = file('app/Uc002LegacyModalPageTag.php');
const noteTag = file('app/Uc002LegacyNotePageTag.php');
const reader = file('public/js/uc002-legacy-modal-consumer.js');
const editor = file('public/js/uc002-legacy-note-editor.js');
const endpoint = file('app/ajax/alumnes/uc002ObservacionsPagament.php');
const page = file('app/pages/alumnes-mostrar-alumne.php');
const oldGet = ['app/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php',
    'app/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php'];
let pass = 0;
function check(label, condition) { assert.ok(condition, label); ++pass; }
check('notes UI is OFF unless explicit independent flag',
    pageTag.includes("getenv('SIF_UC002_NOTE_MODAL_EDITOR_ENABLED') === '1'"));
check('reader flag gate remains separate',
    pageTag.includes("getenv('SIF_UC002_LEGACY_MODAL_READ_ENABLED') !== '1'"));
check('read-only bootstrap keeps edit-tag optional',
    pageTag.indexOf("getenv('SIF_UC002_NOTE_MODAL_EDITOR_ENABLED')") <
    pageTag.indexOf("require_once __DIR__ . '/Uc002LegacyNotePageTag.php'"));
check('note-tag checks effective edit ACL',
    noteTag.includes('Uc002PaymentAccess::open(true)'));
check('note-tag uses payment-scoped CSRF and no browser address',
    noteTag.includes('IntranetMutationCsrf::token(Uc002PaymentAccess::CSRF_SCOPE)') &&
    !noteTag.includes('$_GET'));
check('standalone note editor loaded only by note tag',
    noteTag.includes('uc002-legacy-note-editor.js') &&
    !page.includes('uc002-legacy-note-editor.js'));
check('consumer can mount optional note editor',
    reader.includes('Uc002LegacyNoteEditor.mount(section, modal, id)'));
check('note editor has one SAVE command and never SAVE_SEND',
    editor.includes("action: 'SAVE'") && !editor.includes("action: 'SAVE_SEND'") &&
    !editor.includes("action: 'REGISTER_PAYMENT'"));
check('notes endpoint remains blocked before private dependencies',
    endpoint.indexOf('http_response_code(503);') >= 0 &&
    endpoint.indexOf('return;') < endpoint.indexOf("require_once $root"));
check('notes endpoint declares no dispatch or mail when closed',
    endpoint.includes("'notification_queued' => false") &&
    endpoint.includes("'mail_sent' => false"));
for (const p of oldGet) {
    const legacy = file(p);
    check(p + ' 410', legacy.indexOf('http_response_code(410);') <
        legacy.indexOf('echo json_encode('));
}
check('reader script never calls obsolete GET or CHARGE',
    !/guardar(?:Enviar)?DadesPagament_ConsultaInformacio\.php|efectuarPagament\.php/.test(reader));
console.log('UC002 notes modal composition: ' + pass + '/' + pass + ' PASS (static)');
