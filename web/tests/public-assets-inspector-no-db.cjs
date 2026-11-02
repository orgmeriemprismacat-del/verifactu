'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {inspect} = require('../tools/inspect-public-assets.cjs');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-public-assets-'));
let passed = 0;
function check(name, callback) { callback(); passed++; }
function write(relative, bytes) {
  const full = path.join(temp, relative);
  fs.mkdirSync(path.dirname(full), {recursive:true});
  fs.writeFileSync(full, bytes);
}
try {
  fs.mkdirSync(path.join(temp, 'app'));
  write('public/index.php', '<?php echo "/img/logo.png"; ?>');
  check('Missing literal makes presence gate incomplete', () => {
    const result = inspect(temp);
    assert.equal(result.ok, true);
    assert.equal(result.complete, false);
    assert.deepEqual(result.missingPaths, ['img/logo.png']);
    assert.equal(result.literalAssets[0].references[0].line, 1);
  });
  write('public/img/logo.png', Buffer.from('89504e470d0a1a0a', 'hex'));
  check('Present literal is pinned by bytes', () => {
    const result = inspect(temp);
    assert.equal(result.complete, true);
    assert.match(result.literalAssets[0].sha256, /^[a-f0-9]{64}$/);
  });
  write('public/index.php', '<?php echo "/img/logo.png"; echo "/img/".$image; ?>');
  check('Dynamic resources remain separately unverified', () => {
    const result = inspect(temp);
    assert.equal(result.complete, true);
    assert.equal(result.dynamicAssetsVerified, false);
    assert.ok(result.dynamicPrefixes.some(x => x.prefix === 'img/'));
  });
  write('app/External.php', '<?php echo "https://cdn.example.test/img/remote.png"; ?>');
  check('Third-party assets never become missing same-site files', () => {
    const result = inspect(temp);
    assert.equal(result.complete, true);
    assert.equal(result.externalAssets[0].url, 'https://cdn.example.test/img/remote.png');
  });
  write('public/css1619773569/fonts.css', '@font-face{src:url(/fonts/Exact.ttf)}');
  check('CSS font dependency is included', () => {
    assert.deepEqual(inspect(temp).missingPaths, ['fonts/Exact.ttf']);
  });
  write('public/fonts/Exact.ttf', Buffer.from('00010000', 'hex'));
  check('Font is fingerprinted and source files have provenance', () => {
    const result = inspect(temp);
    assert.equal(result.complete, true);
    assert.ok(result.sources.some(x => x.source === 'public/css1619773569/fonts.css'));
  });
  write('app/Unsafe.php', '<?php echo "/img/../private/secrets.png"; ?>');
  check('Traversal cannot be declared a public dependency', () => {
    const result = inspect(temp);
    assert.equal(result.ok, false);
    assert.equal(result.complete, false);
  });
  fs.unlinkSync(path.join(temp, 'app/Unsafe.php'));
  fs.symlinkSync(path.join(temp, 'app'), path.join(temp, 'public/symlink'));
  check('Source-tree symlinks are rejected', () => assert.throws(() => inspect(temp), /symlink/));
  fs.unlinkSync(path.join(temp, 'public/symlink'));
  fs.unlinkSync(path.join(temp, 'public/fonts/Exact.ttf'));
  fs.symlinkSync(path.join(temp, 'public/img/logo.png'), path.join(temp, 'public/fonts/Exact.ttf'));
  check('Binary asset symlinks cannot satisfy the gate', () => assert.throws(() => inspect(temp), /symlink/));
  console.log(JSON.stringify({ok:true, scope:'PUBLIC_LITERAL_ASSET_INSPECTOR_NO_DB', passed,
    note:'Presence/hash fixtures, not valid-image rendering or hosting tests.'}));
} finally { fs.rmSync(temp, {recursive:true, force:true}); }
