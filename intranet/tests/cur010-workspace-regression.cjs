const fs=require('node:fs');const vm=require('node:vm');const assert=require('node:assert/strict');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/cursos-previ-inici-cursos-estat-cursos.js'),'utf8');
// Execute actual pure response validators, not the AJAX or write endpoints.
const section=(a,b)=>src.slice(src.indexOf(a),src.indexOf(b));
const {validSummary,describeResult}=vm.runInNewContext(section('    const count =','    const element =')+
    "const labels={'1':'ACTIU','P':'PENDENT','0':'ANUL·LAT'};"+section('    const describeResult =','    const recoverCancellation =')+
    '\n({validSummary,describeResult})');
const original={to:'ANUL·LAT',request_id:'a'.repeat(32),edition:{any:'2027',mes:'01',curs:'ACO'}};
const summary={version:1,request_id:original.request_id,edition_id:'2027:01:ACO',
    academic:{edition_commit:'COMMITTED',enrollments_total:2,enrollments_withdrawn:2},
    money:{linked_cases:3,reserved_enrollments:1,pending_decision_cases:3,initial_reserved_cents:4500,children_to_review:0},
    communications:{state:'STAGED',groups:{students:{accepted:0,qa:2,pending:0,review:0},tutors:{accepted:0,qa:1,pending:0,review:0},archives:{accepted:0,qa:1,pending:0,review:0},internal:{accepted:0,qa:0,pending:0,review:0}}}};
assert.equal(validSummary(summary,original),true,'USOC 2 cases and REGAL 1 entitlement do not invalidate summary');
assert.equal(validSummary({...summary,money:{...summary.money,pending_decision_cases:4}},original),false);
assert.equal(validSummary({...summary,request_id:'different'},original),false);
const result={status:'ACADEMIC_COMPLETED_TEST_NOTICES',request_id:original.request_id,academic:'COMMITTED',communications:'STAGED',economic:'SEPARATE_DECISIONS',children_total:2,children_verified:2,notice_counts:{qa:4,accepted:0,pending:0,review:0}};
assert.equal(describeResult(result,{to:'0'},original.request_id).done,true);
assert.equal(describeResult({...result,notice_counts:{...result.notice_counts,pending:1}},{to:'0'},original.request_id).done,false);
assert.equal(describeResult({...result,request_id:'wrong'},{to:'0'},original.request_id).done,false);
assert.match(src,/if \(blockedBeforeRoot\) \{uncertain.delete\(key\)/);
assert.doesNotMatch(src,/course-status-simulation/);
console.log('CUR010 workspace regression: 8 checks PASS');
