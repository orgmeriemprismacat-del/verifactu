'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const home = fs.readFileSync(path.join(root,'web/index.php'),'utf8');
const old = fs.readFileSync(path.join(root,'codi-drive/web-actual/index.php'),'utf8');
const kit = 'https://kit.fontawesome.com/4243633f4a.js';
const kitMatches = [...home.matchAll(/kit\.fontawesome\.com\/[a-z0-9]+\.js/ig)];
assert.equal(kitMatches.length,1,'One official Font Awesome kit per WWW document');
assert.ok(home.includes(kit),'Use exactly the existing PrisMa Kit, shared with PAY');
assert.match(home, /<script\s+defer\s+src="https:\/\/kit\.fontawesome\.com\//,'Kit script should not block HTML parsing');
assert.ok(!home.includes('font-awesome-prisma.min.css'), 'No internal FA 4/5 CSS in canonical WWW index');
assert.ok(old.includes('font-awesome-prisma.min.css'),'Legacy source stays intact until controlled cutover');
assert.ok(home.includes('jquery/3.5.1/jquery.min.js'), 'Existing AJAX depends on full jQuery');
assert.ok(home.includes('bootstrap/4.5.0/js/bootstrap.min.js'), 'Existing modals and collapse depend on Bootstrap 4');
assert.ok(home.includes('jquery.touchswipe/1.6.4/jquery.touchSwipe.min.js'), 'Do not drop homepage swipe interactions');

const webDir=path.join(root,'web');
const wwwPages=fs.readdirSync(webDir).filter(n=>/^pagina_.*\\.php$/.test(n));
assert.equal(wwwPages.length,7,'Seven canonical WWW enrollment pages');
for(const name of wwwPages){
  const html=fs.readFileSync(path.join(webDir,name),'utf8');
  assert.equal([...html.matchAll(/kit\\.fontawesome\\.com\\/[a-z0-9]+\\.js/g)].length,1,name);
  assert.ok(html.includes(kit),name);
  assert.ok(!html.includes('font-awesome-prisma.min.css'),name);
  assert.ok(html.includes('jquery/3.5.1/jquery.min.js'),name);
  assert.ok(html.includes('bootstrap/4.5.0/js/bootstrap.min.js'),name);
}
const pay = path.join(root,'sif/checkout-legacy');
const pages = fs.readdirSync(pay).filter(n => /^pagina_(confirmacio|pagament|efectuar_pagament)_.*\.php$|^resposta(?:Ok|Ko).*\.php$/.test(n));
assert.equal(pages.length,18);
for(const name of pages) {
  const html = fs.readFileSync(path.join(pay,name),'utf8');
  assert.equal([...html.matchAll(/kit\.fontawesome\.com\/[a-z0-9]+\.js/g)].length,1,name);
  assert.ok(html.includes(kit),name);
  assert.ok(!html.includes('font-awesome-prisma.min.css'),name);
  assert.ok(html.includes('jquery/3.5.1/jquery.min.js'),name);
  assert.ok(html.includes('bootstrap/4.5.0/js/bootstrap.min.js'),name);
}
const r = spawnSync(process.execPath,[path.join(__dirname,'www_fontawesome_inventory.cjs'),'--json'],{encoding:'utf8',timeout:30000});
assert.equal(r.status,0,r.stderr);
const report = JSON.parse(r.stdout);
assert.ok(report.scanned_files >= 18);
assert.ok(report.unique_names >= 10);
assert.ok(report.icons.some(x=>x.types.includes('legacy-pseudo-selector')), 'Legacy CSS pseudo-icons need migration review');
console.log('Font Awesome: canonical WWW home + 7 enrollment pages and 18 PAY pages share one official Kit; jQuery/Bootstrap kept; inventory generated PASS');
