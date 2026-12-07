'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const js = fs.readFileSync(
  path.join(__dirname, '../public/js1619773569/mostrarInscripcions.min.js'), 'utf8'
);
const found = js.match(/function uc107CursErrorMessage\(jqXHR\) \{[\s\S]*?\n\}/);
assert.ok(found, 'CURS client failure helper missing');
const context = {};
vm.runInNewContext(found[0], context);
const display = context.uc107CursErrorMessage;
assert.equal(typeof display, 'function');

function xhr(code, ref, status=409, responseText='') {
  return {
    status,
    responseText,
    getResponseHeader(key) {
      return key === 'X-Prisma-Enrollment-Error' ? code
        : key === 'X-Prisma-Enrollment-Incident' ? ref : '';
    }
  };
}

const reference = 'a1b2c3d4e5f60718';
const pending = display(xhr('CURS_PENDING_REVIEW', reference));
assert.match(pending, /pendent de revisió/);
assert.match(pending, /CURS_PENDING_REVIEW/);
assert.match(pending, /a1b2c3d4e5f60718/);
const sql = display(xhr('CURS_SQL_INSERT', reference));
assert.match(sql, /incidència de registre/);
assert.match(sql, /CURS_SQL_INSERT/);
const cursorBusy = display(xhr('CURS_SQL_COMMANDS_OUT_OF_SYNC', reference));
assert.match(cursorBusy, /incidència tècnica/);
assert.match(cursorBusy, /CURS_SQL_COMMANDS_OUT_OF_SYNC/);
const smtp = display(xhr('CURS_SMTP_UNCONFIRMED', reference));
assert.match(smtp, /notificació/);
const committed = display(xhr('CURS_POSTCOMMIT_UNCERTAIN', reference));
assert.match(committed, /pot estar registrada/);
const invalidDocument = display(xhr('', '', 422));
assert.match(invalidDocument, /país emissor/);
const hostile = display(xhr(
  'CURS_SQL_INSERT<script>alert(1)</script>',
  '" onmouseover=alert(1)',
  409,
  '<img src=x onerror=alert(1)>'
));
assert.doesNotMatch(hostile, /script|onmouseover|<img|onerror/);
assert.doesNotMatch(hostile, /Codi: |Referència:/);
assert.match(js, /sendInscr\.fail\(function\(jqXHRMailing/);
assert.match(js, /mostrarModalError\(uc107CursErrorMessage\(jqXHRMailing\)\)/);
assert.doesNotMatch(js.match(/sendInscr\.fail\(function[\s\S]*?\n\s*\}\);/)[0], /responseText/);
console.log('UC107 CURS UI typed error: 17 checks PASS (no DOM / HTTP)');
