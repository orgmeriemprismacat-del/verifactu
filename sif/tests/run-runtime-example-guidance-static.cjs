'use strict';
// Configuration-template documentation contract; no secrets, DB, SMTP or HTTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');

for (const env of ['development', 'test', 'preproduction', 'production']) {
  const sample = fs.readFileSync(path.join(root,
    'sif/config/environments/' + env + '.runtime-secrets.example.ini'), 'utf8');
  for (const name of [
    'SIF_SMTP_HOST', 'SIF_SMTP_PORT', 'SIF_SMTP_USERNAME',
    'SIF_SMTP_PASSWORD', 'SIF_SMTP_ENCRYPTION',
    'SIF_SMTP_FROM_EMAIL', 'SIF_SMTP_FROM_NAME', 'SIF_SMTP_REPLY_TO',
    'SIF_AEAT_WSDL', 'SIF_AEAT_XSD_PATH'
  ]) {
    assert.doesNotMatch(sample, new RegExp('^' + name + '=', 'm'),
      env + ': optional/diagnostic value must not be marked as configured');
    assert.ok(sample.includes('; ' + name + '='),
      env + ': optional setting still needs a clear commented example');
  }
  assert.ok(sample.includes('SIF_AEAT_ENDPOINT='),
    env + ': real AEAT endpoint configuration stays documented');
  assert.ok(sample.includes('UN sol perfil SMTP'),
    env + ': workers currently share a single SMTP identity');
}

const dev = fs.readFileSync(path.join(root,
  'sif/config/environments/development.runtime-secrets.example.ini'), 'utf8');
assert.ok(dev.includes('SIF_NOTIFICATION_SMTP_ENABLED=1'),
  'DEV comment must warn that QA recipient activates the loader flag');
assert.ok(dev.includes('YYYY-MM-DD'), 'legacy token end date format documented');
assert.ok(dev.includes('SHA-256'), 'only verified hashes allowed for legacy token drain');
assert.ok(dev.includes('WEB_UC020B_SIF_STAGE_ROLES s\'ha RETIRAT'),
  'removed UC020B role variable must be documented as removed');
assert.ok(dev.includes('secretaria,administrador,developer,superadmin'),
  'approved UC107 role names must be available as a commented sample');
assert.match(dev, /^SIF_LEGACY_RECOVERY_READ_ROLES=""$/m,
  'legacy-recovery preview roles must stay empty by default');
assert.match(dev, /^SIF_LEGACY_RECOVERY_PREVIEW_ENABLED="0"$/m,
  'legacy-recovery preview stays disabled');

const preflight = fs.readFileSync(path.join(root, 'sif/src/Service/AeatPreflight.php'), 'utf8');
for (const diagnostic of ["'wsdl_https'", "'xsd_readable'"]) {
  assert.ok(preflight.includes(diagnostic),
    'AEAT optional diagnostics need to remain explicit in preflight');
}
console.log('SIF runtime examples distinguish optional SMTP, AEAT, UC020B, UC107 and legacy recovery: PASS');
