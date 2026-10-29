'use strict';
/** Pure, non-destructive package inventory test; Node only, no hosting access. */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..', '..');
const manifest = JSON.parse(fs.readFileSync(path.join(root, 'sif/config/pay-domain-deployment.json'), 'utf8'));
const count = new Set(manifest.sifFiles);
assert.equal(count.size, manifest.sifFiles.length, 'Duplicate SIF release entry');
const web = new Set([...manifest.webFiles, ...manifest.webRuntimeFiles]);
function list(rel) {
  const base = path.join(root, 'sif', rel);
  const found = [];
  function crawl(dir) {
    for (const ent of fs.readdirSync(dir, {withFileTypes:true})) {
      const file = path.join(dir, ent.name);
      if (ent.isDirectory()) crawl(file);
      else if (ent.isFile()) found.push(path.relative(path.join(root, 'sif'), file).split(path.sep).join('/'));
    }
  }
  crawl(base);
  return found;
}
const requiredSif = [
  ...list('src').filter(x => x.endsWith('.php')),
  ...list('public/api').filter(x => x.endsWith('.php')),
  ...list('database/migrations').filter(x => x.endsWith('.sql'))
];
const missing = requiredSif.filter(x => !count.has(x));
assert.deepEqual(missing, [], 'Release manifest misses SIF PHP/SQL runtime: ' + missing.join(', '));
const mustBeShipped = [
  'scripts/process-course-notification-outbox.php',
  'scripts/preflight-uc014-dev.php',
  'public/api/dev-course-preflight.php',
];
for(const file of mustBeShipped)assert.ok(count.has(file), 'Missing SIF DEV runtime: ' + file);
for(const file of [
  'inc/CourseRegistrationPriceGuard.php',
  'inc/CourseRegistrationPromotionGuard.php',
  'inc/CourseRedsysGatewayGuard.php',
  'ajax/dev-course-preflight.php',
  'scripts/preflight-course-dev.php',
  'vendor/phpmailer/LICENSE',
  'vendor/phpmailer/src/Exception.php',
  'vendor/phpmailer/src/PHPMailer.php',
  'vendor/phpmailer/src/SMTP.php'
])assert.ok(web.has(file), 'Missing WEB/PAY private dependency: ' + file);
for(const file of manifest.sifFiles)assert.ok(
  fs.existsSync(path.join(root, 'sif', file)), 'Declared missing SIF file: ' + file
);
for(const file of web)assert.ok(
  fs.existsSync(path.join(root, 'web', file)), 'Declared missing WEB file: ' + file
);
const worker=fs.readFileSync(path.join(root,'sif/scripts/process-course-notification-outbox.php'),'utf8');
const phpmailer = [
  'LICENSE',
  'src/Exception.php',
  'src/OAuthTokenProvider.php',
  'src/PHPMailer.php',
  'src/SMTP.php',
];
for (const part of phpmailer) {
  const name = 'vendor/phpmailer/' + part;
  assert.ok(count.has(name), 'PAY SIF manifest must include its own PHPMailer dependency: ' + name);
  assert.deepEqual(
    fs.readFileSync(path.join(root, 'sif', name)),
    fs.readFileSync(path.join(root, 'web', name)),
    'SIF and WEB PHPMailer copies must be byte-for-byte identical: ' + name
  );
}
assert.ok(worker.includes("dirname(__DIR__) . '/vendor/phpmailer/src'"),
  'PAY deployed course SMTP must use SIF local vendor under htdocs/vendor/phpmailer');
assert.ok(!worker.includes('private/checkout-release/vendor/phpmailer/src')
  && !worker.includes('/web/vendor/phpmailer/src'),
  'SIF course worker must not depend on WEB release or source tree');
assert.ok(worker.includes("COURSE_NOTIFICATION_PHPMAILER_NOT_DEPLOYED"),
  'Missing mailer must fail with clear code');
const preflight=fs.readFileSync(path.join(root,'sif/scripts/preflight-uc014-dev.php'),'utf8');
assert.ok(preflight.includes("sif_course_mailer_ftp_dependencies_present")
  && preflight.includes("'/vendor/phpmailer/src'"),
  'SIF browser preflight must verify own non-public PHPMailer files');
assert.ok(preflight.includes("foreach ($requiredSifTables as $table)"),
  'SIF gate cannot pass vacuously with zero listed tables');
console.log('FTP UC-014 inventory PASS: '+requiredSif.length+' executable SIF PHP/SQL files listed, '+web.size+' WEB dependencies listed; no missing files.');
