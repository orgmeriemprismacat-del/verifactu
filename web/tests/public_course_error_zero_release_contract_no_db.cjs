'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const manifest = JSON.parse(fs.readFileSync(
  path.join(root, 'sif/config/pay-domain-deployment.json'), 'utf8'
));
const verifier = fs.readFileSync(
  path.join(root, 'web/tools/verify-web-dev-public-staging.cjs'), 'utf8'
);
const required = [
  'LegacyWebErrorLogger.php',
  'PublicCourseRelatedPack.php',
  'PublicCourseEditionLimit.php'
];
for (const file of required) {
  const logical = 'inc/' + file;
  const source = path.join(root, 'web/app/inc', file);
  assert.ok(fs.statSync(source).isFile(), 'Missing required WEB source: ' + logical);
  assert.equal(manifest.webRuntimeFiles.filter(x => x === logical).length, 1,
    'Private course helper must occur exactly once in WEB staging manifest: ' + logical);
  assert.ok(verifier.includes("'app/" + logical + "'"),
    'WEB staging verifier must enforce required private helper: ' + logical);
}
const ajax = fs.readFileSync(path.join(root, 'web/public/ajax/mostrar_curs.php'), 'utf8');
assert.match(ajax, /LegacyWebErrorLogger::recordThrowable\(/);
assert.match(ajax, /WEB_COURSE_RUNTIME_ERROR/);
assert.doesNotMatch(ajax, /echo missatgeError\(\$e->getCode\(\)\)/);

console.log('WEB course error-zero release dependency contract: OK');
