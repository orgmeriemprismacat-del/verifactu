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

// The historical Font Awesome CSS is served locally, but its icon glyphs use
// remote @font-face URLs. Every remote host must be explicitly allowed by the
// page CSP; do not use a blanket font-src * or enable third-party scripts.
const faStylesheet = read('web/public/css1619773569/font-awesome-prisma.min.css');
const policy = source.match(/header\("Content-Security-Policy: ([^"]+)"\);/);
assert.ok(policy, 'contact page must declare an explicit Content Security Policy');
const directives = new Map(policy[1].split(';').map(x => x.trim()).filter(Boolean)
  .map(x => { const words = x.split(/\s+/); return [words.shift(), words]; }));
assert.deepEqual(directives.get('default-src'), ["'none'"], 'no default remote resources');
assert.deepEqual(directives.get('style-src'), ["'self'"], 'local stylesheet only');
assert.ok(!directives.has('script-src'), 'scripts stay denied by default-src none');
const fontOrigins = [...new Set([...faStylesheet.matchAll(
    /url\(\s*['"]?(https:\/\/[^'")\s]+)/g
  )].map(match => new URL(match[1]).origin))].sort();
assert.deepEqual(fontOrigins, ['https://cdnjs.cloudflare.com', 'https://use.fontawesome.com'],
  'stylesheet has only the reviewed external Font Awesome font origins');
assert.deepEqual([...new Set((directives.get('font-src') || []).filter(x => x.startsWith('https://')))].sort(),
  fontOrigins, 'CSP must allow exactly the font hosts used by Font Awesome CSS');
assert.ok(directives.get('font-src')?.includes("'self'"), 'preserve local font access');
for (const icon of ['fa-user-clock', 'fa-phone', 'fa-whatsapp']) {
  assert.ok(faStylesheet.includes('.' + icon + ':before'),
    'Font Awesome CSS must define contact icon ' + icon);
}
console.log('Public contact restoration static release check PASS (no DB/HTTP/SMTP)');
