const {sourcePath} = require('./support/source-tree.cjs');
// Complete maintained JS must parse, not only extracted functions or regexes.
// Packaging is source-only: this test performs no deployment or activation.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
new vm.Script(fs.readFileSync(sourcePath(path.join(root, 'web/js1619773569/mostrarInscripcions.min.js')), 'utf8'));
const manifest = JSON.parse(fs.readFileSync(sourcePath(path.join(root, 'sif/config/pay-domain-deployment.json')), 'utf8'));
let checks = 1;
for (const [directory, prefix, key] of [
  ['sif/src/Service', 'SensitiveDiscount', 'sifFiles'],
  ['web/inc', 'UC020b', 'webRuntimeFiles'],
]) {
  for (const file of fs.readdirSync(sourcePath(path.join(root, directory)))) {
    if (!file.startsWith(prefix) || !file.endsWith('.php')) continue;
    const full = `${directory}/${file}`;
    const relative = full.substring(full.indexOf('/') + 1);
    assert(manifest[key].includes(relative), `Missing packaged dependency: ${full}`);
    checks++;
  }
}
for (const file of ['intake.php', 'projection.php', 'stage-pending.php']) {
  assert(manifest.sifFiles.includes(`public/api/discount-sensitive/${file}`));
  checks++;
}
for (const key of ['sifFiles', 'webFiles', 'webRuntimeFiles']) {
  assert.equal(new Set(manifest[key]).size, manifest[key].length, `Duplicate ${key} entry`);
  checks++;
}
assert(!JSON.stringify(manifest).includes('private/uc020b-projection-hooks.php'), 'Private policy cannot be packaged from Git');
checks++;
console.log(`UC020 consolidated JS and runtime packaging: ${checks} PASS (no deployment)`);
