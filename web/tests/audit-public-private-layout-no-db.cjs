'use strict';
/** Offline regression for a proposed WEB-DEV file layout. No source moves/FTP. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {classify,inspect} = require('../tools/audit-public-private-layout.cjs');

const examples = [
  ['inc/Uc107ConfirmationRecovery.php', 'PRIVATE_APP', 'app/inc/Uc107ConfirmationRecovery.php'],
  ['inc/uc087/SifException.php', 'PRIVATE_APP', 'app/inc/uc087/SifException.php'],
  ['checkout-support/PayPackEditionSummary.php', 'PRIVATE_APP',
    'app/checkout-support/PayPackEditionSummary.php'],
  ['regal/dompdf/autoload.inc.php', 'PRIVATE_VENDOR', 'vendor/dompdf/autoload.inc.php'],
  ['regal/dompdf/vendor/dompdf/dompdf/src/Dompdf.php', 'PRIVATE_VENDOR',
    'vendor/dompdf/vendor/dompdf/dompdf/src/Dompdf.php'],
  ['tools/uc108_schema_inventory.php', 'REPOSITORY_ONLY', null],
  ['config/full-web-route-dispositions.json', 'REPOSITORY_ONLY', null],
  ['database/migrations/example.sql', 'REPOSITORY_ONLY', null],
  ['tests/test.cjs', 'REPOSITORY_ONLY', null],
  ['errors/404.html', 'PUBLIC_STATIC_REVIEW', 'public/errors/404.html'],
  ['ajax/enviarInscripcio.php', 'PUBLIC_HTTP_REVIEW', 'public/ajax/enviarInscripcio.php'],
  ['js1619773569/prisma-pay.js', 'PUBLIC_ASSET', 'public/js1619773569/prisma-pay.js'],
  ['css1619773569/fonts/foo.woff2', 'PUBLIC_ASSET', 'public/css1619773569/fonts/foo.woff2'],
  ['vendor/phpmailer/src/PHPMailer.php', 'PRIVATE_VENDOR', 'vendor/phpmailer/src/PHPMailer.php'],
  ['templates/vistes/paginaPagamentError.php', 'PRIVATE_APP', 'app/templates/vistes/paginaPagamentError.php'],
  ['scripts/preflight-course-dev.php', 'PRIVATE_SCRIPT_REVIEW', 'app/scripts/preflight-course-dev.php'],
  ['scripts/check-uc116-channel-cutover.cjs', 'REPOSITORY_ONLY', null],
  ['index.php', 'PUBLIC_HTTP_REVIEW', 'public/index.php'],
  ['pagina_curs.php', 'PUBLIC_HTTP_REVIEW', 'public/pagina_curs.php'],
  ['respostaOkPagamentAutomatic.php', 'PUBLIC_HTTP_REVIEW', 'public/respostaOkPagamentAutomatic.php'],
  ['Uc108ConfirmationToken.php', 'PRIVATE_APP_REVIEW', 'app/Uc108ConfirmationToken.php'],
  ['Curs.php', 'PRIVATE_APP_REVIEW', 'app/Curs.php'],
  ['ajax/carnets/.htaccess', 'PUBLIC_SECURITY_CONFIG', 'public/ajax/carnets/.htaccess'],
  ['public/_web-entrypoint.php', 'REPOSITORY_ONLY', null],
  ['.htaccess', 'REPOSITORY_ONLY', null],
  ['public/.htaccess', 'PUBLIC_SERVER_CONFIG_REVIEW', 'public/.htaccess'],
  ['pay-redirects.htaccess', 'REPOSITORY_ONLY', null],
  ['regal/unknown.php', 'UNCLASSIFIED', null],
  ['sensitive-secret.ini', 'UNCLASSIFIED', null],
];
let checks = 0;
for (const [source, kind, target] of examples) {
  const actual = classify(source);
  assert.equal(actual.kind, kind, source + ': role');
  assert.equal(actual.target, target, source + ': destination');
  assert.equal(actual.source, 'web/' + source);
  checks++;
}
for(const bad of ['../bad', 'inc/../config/secret.ini', '/etc/passwd', 'inc//bad.php',
  'inc\\bad.php', 'inc/./bad.php', '', 'inc/']) {
  assert.throws(()=>classify(bad), /Invalid relative WEB path/, bad);
  checks++;
}
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'prisma-web-layout-'));
try {
  for (const file of ['inc/Test.php', 'errors/404.html', 'ajax/send.php',
    'tools/check.cjs', 'regal/dompdf/autoload.inc.php']) {
    const full=path.join(tmp,file);
    fs.mkdirSync(path.dirname(full),{recursive:true});
    fs.writeFileSync(full,'fixture', 'utf8');
  }
  const report=inspect(tmp);
  assert.equal(report.totalFiles,5);
  assert.equal(report.deploymentAuthorized,false);
  assert.equal(report.decisionApproved,true);
  assert.equal(report.dompdfDirectory,'htdocs/vendor/dompdf');
  assert.equal(report.runtimePathsAdapted,false);
  assert.equal(report.documentRootProposed,'htdocs/public');
  assert.equal(report.webDocumentRoot,'htdocs/public');
  assert.equal(report.records.length,5);
  assert.ok(report.records.some(x=>x.kind==='REPOSITORY_ONLY'));
  checks+=7;
} finally {
  fs.rmSync(tmp,{recursive:true,force:true});
}
const real=inspect(path.resolve(__dirname,'..'));
assert.ok(real.totalFiles>=examples.length);
assert.equal(real.deploymentAuthorized,false);
assert.equal(real.decisionApproved,true);
assert.ok(real.records.some(x=>x.source==='web/public/.htaccess'));
checks+=2;
assert.ok(real.records.some(x=>x.source==='web/inc/Uc107ConfirmationRecovery.php'));
assert.ok(real.records.some(x=>x.source==='web/checkout-support/PayPackEditionSummary.php'));
assert.ok(real.records.some(x=>x.source==='web/regal/dompdf/autoload.inc.php'));
assert.ok(real.records.some(x=>x.source==='web/config/full-web-route-dispositions.json'));
assert.ok(real.records.some(x=>x.source==='web/errors/404.html'));
assert.ok(real.records.some(x=>x.source==='web/tools/uc108_schema_inventory.php'));
checks+=8;
console.log('WEB layout proposal: '+checks+' offline assertions PASS; source files='+real.totalFiles+
  ', manual review='+real.reviewRequired+
  '; no source moved, no deployment authorized.');
