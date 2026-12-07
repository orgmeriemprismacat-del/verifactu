'use strict';

// UC-036: deployment manifest must contain the HTTP entrypoint and the class
// it autoloads. This is a read-only contract test: no deployment or DB access.
const fs = require('node:fs');
const path = require('node:path');

const manifestPath = path.join(__dirname, '..', 'config', 'pay-domain-deployment.json');
const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
if (!Array.isArray(manifest.sifFiles)) {
  throw new Error('Invalid PAY deployment manifest: missing sifFiles');
}

const required = [
  'public/api/documents/download.php',
  'src/Service/DocumentDownloadId.php',
];
const missing = required.filter((entry) => !manifest.sifFiles.includes(entry));
if (missing.length > 0) {
  console.error('[FAIL] UC-036 PAY package missing runtime dependencies: ' + missing.join(', '));
  process.exit(1);
}

console.log('[PASS] UC-036 PAY package includes document endpoint and ID validator');
