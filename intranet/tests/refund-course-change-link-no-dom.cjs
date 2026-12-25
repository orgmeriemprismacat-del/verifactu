const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync(__dirname+'/../public/js/alumnes-mostrar-alumne.js','utf8');
const uuid='11111111-1111-4111-8111-111111111111';
const context={pendingCourseChange:null,editPermissionResolved:false,canEdit:false,navigationVersion:1,currentDni:'12345678Z',
    calls:[],openCourseChangeContext(id,caseId){context.calls.push([id,caseId]);},notice(msg){context.calls.push(msg);}};
vm.runInNewContext(source.slice(source.indexOf('    function parsePendingCourseChange('),source.indexOf('    var basicFields ='))+
    ';globalThis.parse=parsePendingCourseChange;globalThis.open=maybeOpenPendingCourseChange;', context);
const hash='#/canvi-devolucio/'+uuid+'/42/12345678Z';
const link=context.parse(hash);
assert.equal(link.id,'42');assert.equal(link.caseId,uuid);assert.equal(link.dni,'12345678Z');
for(const invalid of ['#/12345678Z',hash+'/other',hash.replace('/42/','/0/'),hash.replace('/42/','/2147483648/'),
    hash.replace(uuid,'bad'),hash.replace('12345678Z','%ZZ'),hash.replace('12345678Z','%3Cscript%3E')]) assert.equal(context.parse(invalid),null);
const restore=()=>context.pendingCourseChange={...link,loaded:true,version:1};
restore();context.open();assert.equal(context.calls.length,0);
context.editPermissionResolved=true;context.canEdit=true;context.open();context.open();
assert.deepEqual(context.calls,[['42',uuid]]);
restore();context.pendingCourseChange.loaded=false;context.open();assert.equal(context.calls.length,1);
context.pendingCourseChange.loaded=true;context.navigationVersion=2;context.open();assert.equal(context.calls.length,1);
restore();context.navigationVersion=1;context.currentDni='OTHER';context.open();assert.equal(context.calls.length,1);
restore();context.currentDni=link.dni;context.canEdit=false;context.open();assert.match(context.calls[1],/permís/);
assert(source.includes('payload.refund_case_id = refundCaseId'));
assert(source.includes('contextPayload.refund_case_id = refundCaseId'));
console.log('FAC044 course-change contextual navigation OK');
