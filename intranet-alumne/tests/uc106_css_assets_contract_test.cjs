'use strict';
// UC-106: reviewed, selective promotion of the original Meus cursos CSS set.
// Native Node/crypto only; no browser, CSS fetch, Moodle session or HTTP.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const assert = require('node:assert/strict');

const root = path.resolve(__dirname, '../..');
const read = pathRelative => fs.readFileSync(path.join(root, pathRelative));
const gitBlob = bytes => crypto.createHash('sha1')
  .update(Buffer.from('blob ' + bytes.length + '\0'))
  .update(bytes).digest('hex');
let pass = 0;
function check(condition, label) { assert.ok(condition, label); ++pass; }
const page = read('intranet-alumne/meus-cursos.php').toString('utf8');
const exact = new Map([
  ['variables.css','a72d81c0176c962611eece0029aedc89cc8a8362'],
  ['forms.css','f29713d368daf8aec84d2c683d9aec14818784af'],
  ['table.css','66c7851513c20285fe261ae87eca5e468eab259f'],
  ['table-responsive.css','b872fdecafa69916c889538b01a6572dbcb6cb99'],
  ['alerts.css','ade18863fc69fbf1eca2945fee64e657316b7afc'],
  ['modals.css','df189f84a9d7955f89e3d660fb46fdab9569dbfd'],
  ['meus-cursos.css','8c1020713ae656b55b9f762d5fecbe2ee586b5ce'],
]);
const styles = new Map();
for (const [name, expectedHash] of exact) {
  const prior = read('original/intranet-alumne/css/' + name);
  const promoted = read('intranet-alumne/css/' + name);
  check(gitBlob(prior) === expectedHash, 'Pinned legacy CSS provenance: ' + name);
  check(gitBlob(promoted) === expectedHash, 'Canonical CSS untouched: ' + name);
  check(prior.equals(promoted), 'Byte-identical CSS: ' + name);
  styles.set(name, promoted.toString('utf8'));
}
const originalGeneral = read('original/intranet-alumne/css/general.css').toString('utf8');
const currentGeneral = read('intranet-alumne/css/general.css').toString('utf8');
check(gitBlob(Buffer.from(originalGeneral)) === '114bd5ac4a8cf97e75037f90691a70ac96626a4b',
  'Legacy general.css SHA pinned');
const prodImage = 'url(https://campus.prisma.cat/intranet/img/sidebar.jpg)';
const localImage = "url('/intranet-alumnes/img/sidebar.jpg')";
check(originalGeneral.split(prodImage).length === 2, 'Single original PROD sidebar reference');
check(currentGeneral === originalGeneral.replace(prodImage, localImage),
  'general.css includes exactly one reviewed change: local sidebar URL');
check(gitBlob(Buffer.from(currentGeneral)) === 'e66868424c06f208567c12bb63a4cd66e8ef0653',
  'General CSS adapted blob pinned');
styles.set('general.css', currentGeneral);
check(currentGeneral.includes('@import url(variables.css);'),
  'General CSS imports its canonical variables CSS');
const visibleStyles=['general.css','forms.css','table.css','table-responsive.css',
  'alerts.css','modals.css','meus-cursos.css'];
for (const name of visibleStyles) {
  check(page.includes('href="/intranet-alumnes/css/'+name+'?'),
    'Original canonical page declares same-origin CSS: ' + name);
}
for (const [name, source] of styles) {
  check(!/https?:\/\/(?:www\.|campus\.)?prisma\.cat\b/i.test(source),
    'No production PrisMa subresource in canonical CSS: '+name);
  check(!/javascript\s*:|expression\s*\(/i.test(source),
    'No executable CSS resource reference: '+name);
  const refs = [...source.matchAll(/url\(\s*(['"]?)(.*?)\1\s*\)/gi)].map(m=>m[2]);
  for (const resource of refs) {
    check(resource==='variables.css' || resource==='/intranet-alumnes/img/sidebar.jpg'
      || resource.startsWith('https://fonts.gstatic.com/'),
    'Reviewed stylesheet dependency only: '+name+' → '+resource);
  }
}
const originalImage=read('original/intranet-alumne/img/sidebar.jpg');
const image=read('intranet-alumne/img/sidebar.jpg');
check(image.length === 189310, 'Reviewed sidebar file size');
check(image.subarray(0, 3).equals(Buffer.from([0xff,0xd8,0xff])),
  'Original sidebar is a JPEG');
check(image.equals(originalImage), 'Sidebar photo promoted byte-identically');
check(gitBlob(image)==='6c8e6aebbe89a85bbbf701085e70d1267c19d733',
  'Promoted photo uses pinned Git blob without transformation');
console.log('UC106 reviewed Meus cursos CSS/images: '+pass+
  ' PASS / 0 FAIL (real files + crypto; no Moodle/HTTP)');
