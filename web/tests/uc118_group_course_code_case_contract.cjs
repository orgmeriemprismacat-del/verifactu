'use strict';
/** Source-only: this script never opens a database, initiates payment or SMTP. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');
const transport = read('web/app/inc/Uc118GroupFormTransport.php');
const summary = read('web/public/ajax/mostrar_resum_dades_descompte_grup.php');
const browser = read('web/public/js1619773569/mostrarDescompteGrup.min.js');
const webPage = read('web/public/pagina_descompte_grup.php');
const enrollment = read('web/app/DescompteGrup.php');
const reader = read('web/app/inc/GroupEnrollmentConfirmation.php');
const transportPrivate = read('sif/private/checkout-release/inc/Uc118GroupFormTransport.php');
const summaryPrivate = read('sif/private/checkout-release/ajax/mostrar_resum_dades_descompte_grup.php');
const payBrowser = read('sif/private/checkout-release/js1619773569/mostrarDescompteGrup.min.js');
const payPage = read('sif/private/checkout-release/pagina_descompte_grup.php');
const readerPrivate = read('sif/private/checkout-release/inc/GroupEnrollmentConfirmation.php');
let count = 0;
function check(ok, label) { assert.ok(ok, label); ++count; }

check(transport.includes('public static function canonicalCourseCode(string $raw)')
    && transport.includes('return strtoupper($raw);')
    && transport.includes("'UC118_GROUP_COURSE_CODE_INVALID'"),
    'uppercase canonicalization occurs at validated code boundary');
check(transport.includes("$payload['codi'] = self::canonicalCourseCode($payload['codi']);")
    && transport.indexOf('self::validPayload(') < transport.indexOf("$payload['codi'] = self::canonicalCourseCode("),
    'POST validates CSRF/origin before canonical code enters session');
check(summary.includes("canonicalCourseCode($_GET['codi'])")
    && summary.includes("$canonicalCourse, $_GET['numAlumnes']"),
    'GET commercial quote uses same canonical course ID as POST');
check(browser.includes('function codiCursDeTargeta(id)')
    && browser.includes('id.slice(prefix.length)')
    && !browser.includes(".attr('id').split('-')[2]"),
    'card selection preserves codes containing hyphens');
check(browser.includes('codiCurs = codi.toUpperCase();')
    && browser.includes('codiCurs = canonical;')
    && browser.includes('curs.toUpperCase()'),
    'both browser entry routes uppercase course before quoting');
check(enrollment.includes("hash_equals($acceptedEdition['course_code'], (string) $codiCurs)")
    && enrollment.includes('Do not uppercase the legacy Text object here'),
    'the final enrollment keeps signed code identity unchanged');
check(reader.includes('$courseCode = strtoupper($academic[0]);'),
    'old lowercase records are normalized for presentation only');
check(transport === transportPrivate && summary === summaryPrivate
    && reader === readerPrivate, 'modified PHP readers and previews mirrored byte-for-byte');
check(payBrowser.includes('function codiCursDeTargeta(id)')
    && payBrowser.includes('codiCurs = canonical;')
    && payBrowser.includes('codiCurs = codi.toUpperCase();'),
    'legacy PAY asset retains the same course-code fix');
check(webPage.includes('-uc118-uppercase-code-20261118')
    && payPage.includes('-uc118-uppercase-code-20261118'),
    'both group entry pages bust browser JS caches');
console.log('UC118 uppercase course code contract PASS '+count+'/'+count);
