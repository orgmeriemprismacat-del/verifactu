const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const base = path.join(root,'sif/private/checkout-release');
const manifest = JSON.parse(fs.readFileSync(path.join(base,'release-manifest.json'),'utf8'));
const pairs = [
  ...['ConnexioBBDD.php','ConnexioBBDD_PreparedStatment.php','inc/TransitionalCourseLegacyGuard.php','inc/TransitionalLegacyWriterGuard.php','inc/TransitionalDedicatedWebWriter.php'].map(p=>['web/app/'+p,p]),
  ...['realitzaPagamentRegalAutomatic.php','pagina_efectuar_pagament_regal_automatic.php','pagina_efectuar_pagament_taller_automatic.php'].map(p=>['web/public/'+p,p]),
];
for(const [source,relative] of pairs){
  const copy = fs.readFileSync(path.join(base,relative));
  assert.deepEqual(copy,fs.readFileSync(path.join(root,source)),relative);
  assert.equal(manifest.files.filter(x=>x.path===relative).length,1,relative);
  assert.equal(manifest.files.find(x=>x.path===relative).sha256,crypto.createHash('sha256').update(copy).digest('hex'),relative);
}
console.log('PASS 8 private checkout mirrors and manifest hashes');
