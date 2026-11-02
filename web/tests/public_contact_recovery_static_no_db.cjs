#!/usr/bin/env node
'use strict';
// Source-only release checks; does not assert live PHP/MySQL/SMTP/browser behavior.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = name => fs.readFileSync(path.join(root, name), 'utf8');
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const files = new Set([...manifest.webFiles, ...manifest.webRuntimeFiles]);
const source = read('web/app/inc/PublicContactPage.php');
const sender = read('web/app/inc/PublicContactSubmission.php');
const css = read('web/public/css1619773569/contacte-recovery.css');
const entry = read('web/public/pagina_contacte.php');
const htaccess = read('web/public/.htaccess');

for (const file of [
  'css1619773569/contacte.min.css',
  'css1619773569/contacte-recovery.css',
  'inc/PublicContactSubmission.php',
  'inc/PublicContactPage.php',
  'pagina_contacte.php'
]) {
  assert.ok(files.has(file), 'Release manifest must include ' + file);
}
for (const file of [
  'web/public/css1619773569/contacte.min.css',
  'web/public/css1619773569/contacte-recovery.css',
  'web/public/css1619773569/estructura.min.css',
  'web/public/css1619773569/header.min.css',
  'web/public/css1619773569/header_wind.min.css',
  'web/public/css1619773569/header_mbl.min.css',
  'web/public/css1619773569/footer.min.css',
  'web/public/css1619773569/font-awesome-prisma.min.css',
  'web/public/img/logo-prisma-light.png'
]) assert.ok(fs.statSync(path.join(root, file)).isFile(), 'Missing PUBLIC asset ' + file);
assert.match(htaccess, /RewriteRule \^contacte \/pagina_contacte\.php/);
assert.match(entry, /PublicContactPage::render\(\)/);
assert.match(source, /css1619773569\/contacte.min.css/);
assert.match(source, /css1619773569\/contacte-recovery.css/);
assert.match(source, /class="prisma-site-header"/);
assert.match(source, /action="\/contacte" method="post"/);
assert.match(source, /'csrf_token'/);
assert.match(source, /hash_equals/);
assert.match(source, /WEB_CONTACT_READ_ONLY_ENABLED/);
assert.match(sender, /WEB_CONTACT_FORM_ENABLED/);
assert.match(sender, /WEB_DEV_SMTP_MODE/);
assert.match(sender, /MOCK_NOT_SENT/);
assert.match(sender, /MailSMTPComvive/);
assert.doesNotMatch(source, /mostrarContacte\.min\.js|\/ajax\/enviarConsulta\.php|https:\/\/www\.prisma\.cat/);
assert.doesNotMatch(sender, /(?:\$_GET\b|mb_send_mail|mail\()/);
assert.ok(css.length > 500);
console.log('Public contact restoration static release check PASS (no DB/HTTP/SMTP)');
