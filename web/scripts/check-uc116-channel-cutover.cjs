'use strict';

/**
 * UC-116 WEB/INTRANET cutover barrier: static and read-only.
 * Complements (does not replace) the SIF manifest guard in PR #1086.
 * This is NOT an HTTP, database, authentication or deployment validation.
 */
const fs = require('node:fs');
const path = require('node:path');

const REQUIRED = Object.freeze([
  'web/ajax/enviarImatgeCarnetInscripcio.php',
  'web/ajax/carnets/.htaccess',
  'web/js1619773569/mostrarInscripcions.min.js',
  'web/js1619773569/uc116-upload.js',
  'web/ajax/uc116-submeter-justificant.php',
  'web/inc/Uc116SifDocumentClient.php',
  'web/ajax/uc116-acceptar-oferta.php',
  'web/inc/Uc116DocumentaryAcceptanceService.php',
  'web/uc116-acceptar-oferta.php',
  'intranet/uc116-justificants.php',
  'intranet/ajax/uc116-justificants.php',
  'intranet/UC116SecretaryAccess.php',
]);

/** @param {(path: string) => string|null} read Returns UTF-8 file content or null. */
function inspect(read) {
  if (typeof read !== 'function') throw new TypeError('read must be a function');
  const files = new Map();
  const findings = [];
  for (const filename of REQUIRED) {
    const contents = read(filename);
    if (typeof contents !== 'string' || contents.length === 0) {
      findings.push('MISSING:' + filename);
    } else {
      files.set(filename, contents);
    }
  }
  const check = (filename, condition, code) => {
    if (files.has(filename) && !condition(files.get(filename))) findings.push(code);
  };
  const legacy = 'web/ajax/enviarImatgeCarnetInscripcio.php';
  check(legacy, s => /http_response_code\(\s*503\s*\)/.test(s)
    && s.includes('DISCOUNT_EVIDENCE_UPLOAD_UNAVAILABLE')
    && !/move_uploaded_file\s*\(|MailSMTP|carnets\//i.test(s), 'LEGACY_UPLOAD_NOT_CLOSED');
  const deny = 'web/ajax/carnets/.htaccess';
  check(deny, s => /Require\s+all\s+denied/i.test(s)
    && /Deny\s+from\s+all/i.test(s), 'PUBLIC_EVIDENCE_DIRECTORY_NOT_DENIED');
  const registration = 'web/js1619773569/mostrarInscripcions.min.js';
  check(registration, s => !/enviarImatgeCarnetInscripcio\.php/i.test(s), 'REGISTRATION_STILL_CALLS_PUBLIC_UPLOAD');
  check(registration, s => s.includes('uc107v2'), 'REGISTRATION_LOST_UC107_V2');
  check(registration, s => /submitDocumentaryEvidence|uc116-upload\.js/.test(s), 'REGISTRATION_UC116_ADAPTER_NOT_WIRED');
  const upload = 'web/js1619773569/uc116-upload.js';
  check(upload, s => s.includes('uc116-submeter-justificant.php')
    && s.includes('receipt_token') && s.includes('request_token'), 'PRIVATE_UPLOAD_ADAPTER_CONTRACT_MISSING');
  check('web/ajax/uc116-submeter-justificant.php', s =>
    s.includes('Uc107ConfirmationTokenV2') && s.includes('Uc116SifDocumentClient')
    && !/move_uploaded_file\s*\(/i.test(s), 'PRIVATE_UPLOAD_ENDPOINT_CONTRACT_MISSING');
  for (const p of ['intranet/uc116-justificants.php', 'intranet/ajax/uc116-justificants.php']) {
    check(p, s => !/https?:\/\/[^\s"']+\/ajax\/carnets\//i.test(s), 'SECRETARY_PUBLIC_DOCUMENT_REFERENCE:' + p);
  }
  return {ok: findings.length === 0, required_path_count: REQUIRED.length, findings};
}

function inspectDirectory(root) {
  const absolute = path.resolve(root);
  return inspect(filename => {
    try { return fs.readFileSync(path.join(absolute, filename), 'utf8'); }
    catch (e) { if (e && e.code === 'ENOENT') return null; throw e; }
  });
}

if (require.main === module) {
  if (process.argv.length !== 2) {
    process.stderr.write('Usage: node web/scripts/check-uc116-channel-cutover.cjs\n');
    process.exit(64);
  }
  try {
    const result = inspectDirectory(path.resolve(__dirname, '../..'));
    process.stdout.write(JSON.stringify(result) + '\n');
    process.exit(result.ok ? 0 : 1);
  } catch (_error) {
    // No filesystem details or environment secrets in the output.
    process.stderr.write('UC116 static channel cutover inspection unavailable.\n');
    process.exit(2);
  }
}

module.exports = {REQUIRED, inspect, inspectDirectory};
