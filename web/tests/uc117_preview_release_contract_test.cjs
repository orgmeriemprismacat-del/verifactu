/* Offline release contract; run after combining the owning preview branches.
 * node web/tests/uc117_preview_release_contract_test.cjs [checkout-root]
 * It intentionally fails while the candidate is incomplete. No package/FTP.
 */
const fs = require('node:fs');
const path = require('node:path');
const root = process.argv[2] || path.resolve(__dirname, '../..');
const manifest = JSON.parse(fs.readFileSync(path.join(root, 'sif/config/pay-domain-deployment.json'), 'utf8'));
const deploymentFiles = [...manifest.webFiles, ...(manifest.webRuntimeFiles || [])];
const dependencies = new Set(deploymentFiles);
let passed = 0, failed = 0;
for (const [endpoint, helper] of [
  ['ajax/obtenirCodisPromo.php', 'inc/MeetingPromotionPreview.php'],
  ['ajax/obtenirDadesPromo.php', 'inc/PersonalPromotionPreview.php'],
]) {
  for (const [label, ok] of [
    [helper + ' source exists', fs.existsSync(path.join(root, 'web', helper))],
    [endpoint + ' requires helper', fs.existsSync(path.join(root, 'web', endpoint))
      && fs.readFileSync(path.join(root, 'web', endpoint), 'utf8').includes(path.basename(helper))],
    [helper + ' deployed exactly once', dependencies.has(helper)
      && deploymentFiles.filter(file => file === helper).length === 1],
  ]) {
    if (ok) { passed++; console.log('PASS ' + label); }
    else { failed++; console.log('FAIL ' + label); }
  }
}
console.log(`UC117 preview release: ${passed} passed, ${failed} failed`);
process.exitCode = failed ? 1 : 0;
