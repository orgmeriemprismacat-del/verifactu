'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync(require('node:path').join(__dirname,'../public/js/curs-mostrar-curs-dev.js'),'utf8');
function run(pathname,search,hash) {
    let result=null;
    vm.runInNewContext(source,{URLSearchParams,location:{pathname,search,hash,replace(value){result=value}}});
    return result;
}
assert.equal(run('/curs/mostrar-curs/','','#/2026C0111A'),'/curs/mostrar-curs/?codi=2026C0111A#/2026C0111A');
assert.equal(run('/curs/mostrar-curs/','?codi=2026C0111A','#/2026C0111A'),null);
assert.equal(run('/curs/mostrar-curs/','','#/https://evil.test'),null);
assert.equal(run('/other/','','#/2026C0111A'),null);
assert.equal(run('/curs/mostrar-curs/','','#/2026C0111A?x'),null);
console.log('COURSE_DETAIL_DEEP_LINK: 5 PASS (no browser or HTTP)');
