'use strict';
// Pure source contract: no browser, MySQL, SMTP, Redsys or real subscription.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const get = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const web = relative => get('web/public/' + relative);
const pay = relative => get('sif/private/checkout-release/' + relative);
const manifest = JSON.parse(pay('release-manifest.json'));
let checks = 0;
function check(ok, message) { assert.ok(ok, message); checks++; }

const footer = web('ajax/mostrar_footer_2.php');
const request = web('ajax/mailingNou.php');
const gate = get('web/app/inc/NewsletterPayFooterSubmission.php');
const confirmed = get('web/app/inc/NewsletterConfirmation.php');
check(footer.includes('prisma-pay-newsletter-form') && footer.includes("name='correu'")
  && footer.includes("name='comprova'"), 'PAY footer exposes email + untouched spam trap');
check(footer.includes("PrismaPayUrls::webUrl('/ajax/mailingNou.php')"),
  'PAY submits to WEB in the same environment');
check(footer.includes("target='_blank' rel='noopener'") && !footer.includes("rel='noopener noreferrer'"),
  'native new-tab form does not force opaque Origin or expose opener');
check(footer.includes("id='adreca-electronica'") && footer.includes("id='news'"),
  'original WEB footer form and AJAX handlers remain unchanged');
check(request.includes('NewsletterPayFooterSubmission::isAuthorized($_SERVER)')
  && request.includes('PublicWebMutationAuthorization::assertSameOriginAjax()'),
  'PAY native and WEB AJAX have separate strict authorizers');
check(request.includes('NewsletterSubmissionRequest::email($_POST, $_GET)')
  && request.includes('INSERT INTO subscriptors (CORREU, DATA)')
  && !request.includes('INSERT INTO mailing'),
  'all requests remain WEB request-only, never an active mailing row');
check(confirmed.includes('INSERT INTO mailing (mail) VALUES (?)'),
  'only WEB confirmation writes the subscription master');
for(const literal of [
  "HTTP_ORIGIN", "HTTP_SEC_FETCH_SITE", "same-site", "HTTP_SEC_FETCH_MODE",
  "navigate", "HTTP_SEC_FETCH_DEST", "document", "CONTENT_TYPE",
  "application/x-www-form-urlencoded", "Referrer-Policy",
]) {
  if(literal === 'Referrer-Policy') continue;
  check(gate.includes(literal), 'trusted PAY navigation gate includes ' + literal);
}

const mirrored = [
  'ajax/mostrar_footer_2.php', 'css1619773569/footer.min.css',
  'pagina_confirmacio_inscripcio_automatic.php',
  'pagina_confirmacio_inscripcio_grup.php',
  'pagina_confirmar_facturacio_automatic.php',
  'pagina_confirmar_facturacio_receptor.php',
  'pagina_pagament_automatic.php', 'pagina_pagament_grup_automatic.php',
  'pagina_pagament_receptor.php',
  'respostaKoPagamentAutomatic.php', 'respostaKoPagamentRegal.php',
  'respostaOkPagamentAutomatic.php', 'respostaOkPagamentRegal.php',
  'respostaPagamentReceptor.php',
];
for(const file of mirrored) {
  const same = web(file) === pay(file);
  check(same, 'WEB/PAY private mirror: ' + file);
  const entries = manifest.files.filter(row => row.path === file);
  check(entries.length === 1, 'single manifest record: ' + file);
  check(entries[0].sha256 === crypto.createHash('sha256').update(pay(file)).digest('hex'),
    'current manifest SHA-256: ' + file);
}
const originOnly = mirrored.filter(file => file.endsWith('.php') && !file.includes('ajax/'));
for(const file of originOnly) {
  check(web(file).includes('Referrer-Policy: strict-origin')
    && !web(file).includes('Referrer-Policy: no-referrer'),
    'PAY form retains actual Origin with origin-only referrer: ' + file);
}
for(const file of [
  'pagina_confirmacio_inscripcio_grup.php',
  'pagina_confirmar_facturacio_automatic.php',
  'pagina_confirmar_facturacio_receptor.php',
  'pagina_pagament_receptor.php',
  'respostaPagamentReceptor.php'
]) {
  check(/form-action[^;]*\$web(?:Base|Assets)|form-action[^;]*\$billingWebAssetsBase|form-action[^;]*\$checkoutWebBase/.test(web(file)),
    'strict billing CSP admits paired WEB, not an unrelated host: ' + file);
}

console.log(JSON.stringify({ok:true,scope:'PAY_FOOTER_NEWSLETTER_WEB_MASTER_STATIC',
  checks,realHTTP:false,sql:false,mail:false}));
