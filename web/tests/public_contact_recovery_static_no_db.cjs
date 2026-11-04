#!/usr/bin/env node
'use strict';
// Static, checkout-only parity gate. No DB, SMTP, browser or HTTP is claimed.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = name => fs.readFileSync(path.join(root, name), 'utf8');
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const declared = [...manifest.webFiles, ...manifest.webRuntimeFiles];
const files = new Set(declared);
const source = read('web/app/inc/PublicContactPage.php');
const sender = read('web/app/inc/PublicContactSubmission.php');
const css = read('web/public/css1619773569/contacte-recovery.css');
const originalCss = read('web/public/css1619773569/contacte.min.css');
const originalArchiveCss = read('codi-drive/web-actual/css1619773569/contacte.min.css');
const formJs = read('web/public/js1619773569/contacte-form.js');
const shell = read('web/app/inc/PublicPrismaShell.php');
const shellJs = read('web/public/js1619773569/public-prisma-shell.js');
const original = read('codi-drive/web-actual/Contacte.php');
const entry = read('web/public/pagina_contacte.php');
const htaccess = read('web/public/.htaccess');
const originalHeader = read('web/public/ajax/mostrar_header_2.php');
const originalFooter = read('web/public/ajax/mostrar_footer_2.php');
const fontAwesome = read('web/public/css1619773569/font-awesome-prisma.min.css');

assert.equal(declared.length, files.size, 'release files unique');
for (const file of [
  'pagina_contacte.php',
  'inc/PublicContactPage.php',
  'inc/PublicContactSubmission.php',
  'inc/PublicContactSmtpCredentials.php',
  'inc/PublicPrismaShell.php',
  'css1619773569/contacte.min.css',
  'css1619773569/contacte-recovery.css',
  'js1619773569/contacte-form.js',
  'js1619773569/public-prisma-shell.js',
  'ajax/mostrar_header_2.php',
  'ajax/mostrar_footer_2.php'
]) assert.ok(files.has(file), 'manifest must include ' + file);
for (const file of [
  'web/public/css1619773569/contacte.min.css',
  'web/public/css1619773569/contacte-recovery.css',
  'web/public/js1619773569/contacte-form.js',
  'web/public/js1619773569/public-prisma-shell.js',
  'web/public/css1619773569/font-awesome-prisma.min.css',
  'web/public/img/logo-prisma-light.png'
]) assert.ok(fs.statSync(path.join(root, file)).isFile(), 'required WEB public file ' + file);

assert.equal(originalCss, originalArchiveCss, 'original contact stylesheet not changed');
assert.match(htaccess, /RewriteRule \^contacte \/pagina_contacte\.php/);
assert.match(entry, /PublicContactPage::render\(\)/);
assert.match(source, /PublicPrismaShell::decorate\(\$html\)/);
assert.match(source, /PublicPrismaShell::csp\(true\)/);
// Referrer-Policy:no-referrer transforms HTML form POST Origin into "null" in
// modern browsers, which the intentionally strict same-origin guard rejects.
// The same-origin policy preserves the origin for local forms while keeping
// outbound WhatsApp and other external sites free of Referer information.
assert.match(source, /header\('Referrer-Policy: same-origin'\)/,
    'native POST must retain a non-null same-origin Origin header');
assert.doesNotMatch(source, /header\('Referrer-Policy: no-referrer'\)/,
    'do not reintroduce Origin:null on HTML form POST');
assert.match(source, /\$_SERVER\['HTTP_ORIGIN'\]\s*!==\s*'https:\/\/web-dev\.prisma\.cat'/,
    'retain exact WEB-DEV same-origin validation');
assert.match(source, /\$_SERVER\['HTTP_SEC_FETCH_SITE'\]/,
    'retain browser fetch metadata validation');

assert.match(shell, /PrismaWebLayout::path\('ajax\/mostrar_header_2\.php'\)/);
assert.match(shellJs, /fetch\('\/ajax\/mostrar_footer_2\.php'/);
assert.match(originalHeader, /id='navBarPrisma'/);
assert.match(originalFooter, /prisma-footer-content/);

const originalCopy = 'Si tens qualsevol pregunta sobre els cursos o serveis de PrisMa, no dubtis a visitar-nos o a contactar amb';
assert.ok(original.includes(originalCopy.slice(0, 55)), 'archive source present');
assert.match(source, /no dubtis a visitar-nos o a contactar amb nosaltres per telèfon/);
assert.match(source, /o mitjançant el nostre formulari/);
assert.match(source, /Deixa&#39;ns la teva consulta/);
assert.match(source, /class="fas fa-user-clock"/);
assert.equal((source.match(/fa fa-phone contact-phone-icon/g) || []).length, 1,
    'render one phone glyph, never one hidden by responsive CSS');
assert.match(source, /contact-phone-call-link/);
assert.match(css, /contact-phone-call-link\s*\{\s*display:\s*block/);
assert.doesNotMatch(css, /contact-phone-mobile-link|\.icones > \.contact-phone-icon/,
    'do not hide a second icon using CSS');
assert.match(originalHeader, /class='closebtn position-absolute'[^>]*style='display:none'/,
    'shared mobile header must hide its close icon before any script runs');
assert.match(source, /\$renderFormEnabled = \$enabled && \$method === 'GET'/,
    'HEAD must not inherit GET-only CSRF requirement');
assert.match(source, /renderContent\(\$record, \$renderFormEnabled, \$csrf, \$flash\)/);
assert.match(source, /class="fab fa-whatsapp contact-whatsapp-icon"/);
assert.match(css, /contact-phone-icon\s*\{\s*transform:\s*rotate\(90deg\)/);
assert.match(css, /contact-whatsapp-icon\s*\{\s*font-size:\s*4\.3rem;\s*margin-top:\s*13px;/);
assert.match(source, /class="prisma-contact border-radius-2 p-4 mt-4"/);
assert.match(source, /action="\/contacte"/);
assert.match(source, /method="post"/);
assert.match(source, /'csrf_token'/);
assert.match(source, /hash_equals/);
assert.match(source, /WEB_CONTACT_READ_ONLY_ENABLED/);
assert.match(sender, /WEB_CONTACT_FORM_ENABLED/);
assert.match(sender, /WEB_DEV_SMTP_MODE/);
assert.match(sender, /MOCK_NOT_SENT/);
const credentialsReader = read('web/app/inc/PublicContactSmtpCredentials.php');
assert.match(sender, /PrismaWebLayout::path\('MailSMTPComvive\.php'\)/,
    'contact uses the existing Comvive SMTP transport');
assert.match(sender, /new MailSMTPComvive\(/,
    'transport receives message-specific identities');
assert.match(sender, /PublicContactSmtpCredentials::read\(/,
    'contact reads credentials through a scoped params reader');
assert.match(credentialsReader, /'authNoReplyFormacio'/,
    'configured account must be the approved params key');
assert.match(credentialsReader, /WHERE TIPUS = \?/,
    'SMTP credential lookup uses a bound, exact params type');
assert.match(credentialsReader, /LIMIT 2/,
    'duplicate active params rows must be rejected');
assert.match(sender, /\['mock', 'sink', 'redirect'\]/,
    'Contacte restores the shared safe DEV SMTP modes');
assert.doesNotMatch(sender, /PrismaWebLayout::path\('Mail\.php'\)|->sendMessage\(/,
    'Contacte no longer uses the native mail transport');
assert.doesNotMatch(sender, /WEB_SMTP_USERNAME|WEB_SMTP_PASSWORD/,
    'do not read unrelated global SMTP credentials');
assert.match(sender, /'fromEmail' => 'no-reply@formacio\.prisma\.cat'/,
    'visitor confirmation uses the explicitly approved formacio.prisma.cat From');
assert.doesNotMatch(sender, /'fromEmail' => 'no-reply@prisma\.cat'/,
    'historical no-reply sender must not be used for Contacte confirmation');
assert.equal((sender.match(/'fromEmail' => 'no-reply@formacio\\.prisma\\.cat'/g) || []).length, 2,
    'both contact messages send as the same authenticated no-reply identity');
assert.doesNotMatch(sender, /'fromEmail' => 'secretaria@prisma\\.cat'/,
    'Secretaria is the internal destination, not a spoofed sender');
assert.match(sender, /'toEmail' => 'secretaria@prisma\\.cat'/,
    'Secretaria still receives the internal notice');
assert.match(sender, /'replyEmail' => \$data\['email'\]/,
    'visitor address belongs in Reply-To, not authenticated From');
assert.doesNotMatch(sender, /getenv\('WEB_SMTP_FROM_EMAIL'\)|getenv\('WEB_SMTP_FROM_NAME'\)|getenv\('WEB_CONTACT_TO_EMAIL'\)/,
    'contact identity must not use a site-wide From/To setting');
assert.match(sender, /getenv\('WEB_DEV_SMTP_TEST_RECIPIENT'\)/,
    'redirect still requires a QA recipient');
const originalMail = read('web/app/Mail.php');
assert.match(originalMail, /return mb_send_mail\(\$to, \$subject, \$missatge, \$headers\)/,
    'native Mail.php preserves original PHP mail transport and returns result');
assert.doesNotMatch(source, /L’enviament del formulari està pendent/);
assert.doesNotMatch(source, /pots contactar amb nosaltres per telèfon o deixar-nos/);
assert.doesNotMatch(source, /class="prisma-site-header"/);
assert.doesNotMatch(source, /Les dades facilitades s’utilitzaran/);
assert.doesNotMatch(source, /https:\/\/www\.prisma\.cat|ajax\/enviarConsulta\.php/);
assert.doesNotMatch(formJs, /\/ajax\/enviarConsulta\.php|[?&]apartats=|gtag\(/);
assert.doesNotMatch(sender, /(?:\$_GET\b|mb_send_mail|\bmail\()/);
assert.match(formJs, /addEventListener\('submit', onSubmit\)/);
assert.match(formJs, /await fetch\(form\.action/);
assert.match(formJs, /method: 'POST'/);
assert.match(formJs, /'X-Requested-With': 'XMLHttpRequest'/);
assert.match(formJs, /'Accept': 'application\/json'/);
assert.match(formJs, /redirect: 'error'/);
assert.match(formJs, /event\.preventDefault\(\)/);
assert.match(formJs, /showSuccess\(result\)/);
assert.match(formJs, /hidden\.bs\.modal/);
assert.match(formJs, /resetAfterSuccessPending = true/);
assert.match(formJs, /if \(csrf\) csrf\.value = currentToken/);
assert.match(formJs, /function bindFieldValidations\(form\)/);
assert.match(formJs, /control\.addEventListener\('blur'/);
assert.match(formJs, /control\.addEventListener\('change'/);
assert.match(formJs, /control\.addEventListener\('focus'/);
assert.match(formJs, /message\.textContent = reason\.message/);
assert.match(formJs, /message\.classList\.add\('erroni', 'text-center', 'text-white'\)/);
for (const copy of ['Camp obligatori', 'Correu electrònic no vàlid',
    'Llargada incorrecta', 'Caràcters no permesos']) {
  assert.ok(formJs.includes(copy), 'Missing historical reason ' + copy);
}
assert.match(source, /contacte-form\.js\?ver=20261102close1/);
assert.match(source, /contacte-recovery\.css\?ver=20261102d/,
    'mobile contact CSS must invalidate earlier browser cache');

assert.match(formJs, /refreshCsrf\(form, result\)/);
assert.doesNotMatch(formJs, /window\.location|location\.reload|form\.submit\(\)/);
assert.match(source, /private static function expectsAjax\(\): bool/);
assert.match(source, /self::respondJson\(200,/);
assert.match(source, /session_write_close\(\)/);
assert.match(source, /header\('Location: \/contacte', true, 303\)/);
assert.match(source, /Content-Type: application\/json/);
assert.match(source, /'csrf_token' => \$nextToken/);

assert.ok(css.length < 1500, 'no visually divergent contact-only redesign');

const remoteHosts = [...new Set([...fontAwesome.matchAll(
  /url\(\s*['"]?(https:\/\/[^'")\s]+)/g
)].map(match => new URL(match[1]).origin))].sort();
assert.deepEqual(remoteHosts, ['https://cdnjs.cloudflare.com', 'https://use.fontawesome.com'],
    'keep same Font Awesome font providers');
for (const host of remoteHosts) assert.ok(shell.includes(host), 'shell CSP permits ' + host);
for (const glyph of ['fa-user-clock', 'fa-phone', 'fa-whatsapp'])
  assert.ok(fontAwesome.includes('.' + glyph + ':before'), 'original glyph class ' + glyph);

console.log('WEB contact original parity / same-origin shell source gate PASS (no DB/HTTP/SMTP)');
