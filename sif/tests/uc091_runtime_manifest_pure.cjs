'use strict';
const assert = require('node:assert/strict');
const {sifFiles, extend} = require('../config/uc091-runtime-manifest.cjs');
let passed=0;
function test(fn) {fn(); passed++;}
const base={environment:'development',sifFiles:['src/AlreadyReviewed.php'],webFiles:['new-owner.php'],webRuntimeFiles:['inc/LatestOwner.php'],custom:'keep'};
test(()=>assert.equal(sifFiles.length,13));
test(()=>assert.equal(new Set(sifFiles).size,sifFiles.length));
test(()=>assert.ok(sifFiles.includes('config/uc091-runtime-manifest.cjs')));
test(()=>assert.deepEqual(extend(base).webFiles,base.webFiles));
test(()=>assert.deepEqual(extend(base).webRuntimeFiles,base.webRuntimeFiles));
test(()=>assert.equal(extend(base).custom,'keep'));
test(()=>assert.deepEqual(base.sifFiles,['src/AlreadyReviewed.php']));
test(()=>assert.ok(extend(base).sifFiles.includes('src/AlreadyReviewed.php')));
test(()=>assert.deepEqual(extend(extend(base)),extend(base)));
test(()=>assert.ok(sifFiles.every(file=>extend(base).sifFiles.includes(file))));
for(const bad of [null,[],{}, {sifFiles:['a','a']},{sifFiles:['../outside']},{sifFiles:['/absolute']},{sifFiles:[null]},{sifFiles:['dir\\file']}]){
  test(()=>assert.throws(()=>extend(bad)));
}
console.log(JSON.stringify({scope:'UC091_REVIEWED_RUNTIME_MANIFEST',passed,failed:0,mysql:'NOT_EXECUTED',deployment:'NOT_EXECUTED'}));
