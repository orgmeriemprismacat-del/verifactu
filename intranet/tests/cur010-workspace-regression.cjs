const fs=require('node:fs');const vm=require('node:vm');const assert=require('node:assert/strict');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/cursos-previ-inici-cursos-estat-cursos.js'),'utf8');
// Execute actual pure response validators, not the AJAX or write endpoints.
const section=(a,b)=>src.slice(src.indexOf(a),src.indexOf(b));
const {validSummary,describeResult}=vm.runInNewContext(section('    const courseCodeKey =','    const pendingReferences =')+section('    const count =','    const element =')+
    "const labels={'1':'ACTIU','P':'PENDENT','0':'ANUL·LAT'};"+section('    const describeResult =','    // Native dialogs')+
    '\n({validSummary,describeResult})');
const original={to:'ANUL·LAT',request_id:'a'.repeat(32),edition:{any:'2027',mes:'01',curs:'ACO'}};
const summary={version:1,request_id:original.request_id,edition_id:'2027:01:ACO',
    academic:{edition_commit:'COMMITTED',enrollments_total:2,enrollments_withdrawn:2},
    money:{linked_cases:3,reserved_enrollments:1,pending_decision_cases:3,initial_reserved_cents:4500,children_to_review:0},
    communications:{state:'STAGED',groups:{students:{accepted:0,qa:2,pending:0,review:0},tutors:{accepted:0,qa:1,pending:0,review:0},archives:{accepted:0,qa:1,pending:0,review:0},internal:{accepted:0,qa:0,pending:0,review:0}}}};
assert.equal(validSummary(summary,{...original,edition:{...original.edition,curs:'aco'}}),true,'original root summary matches case alias only with same request');
assert.equal(validSummary(summary,original),true,'USOC 2 cases and REGAL 1 entitlement do not invalidate summary');
assert.equal(validSummary({...summary,money:{...summary.money,pending_decision_cases:4}},original),false);
assert.equal(validSummary({...summary,request_id:'different'},original),false);
const result={status:'ACADEMIC_COMPLETED_TEST_NOTICES',request_id:original.request_id,academic:'COMMITTED',communications:'STAGED',economic:'SEPARATE_DECISIONS',children_total:2,children_verified:2,notice_counts:{qa:4,accepted:0,pending:0,review:0}};
assert.equal(describeResult(result,{to:'0'},original.request_id).done,true);
assert.equal(describeResult({...result,notice_counts:{...result.notice_counts,pending:1}},{to:'0'},original.request_id).done,false);
assert.equal(describeResult({...result,request_id:'wrong'},{to:'0'},original.request_id).done,false);
assert.match(src,/if \(notStarted \|\| blockedBeforeRoot\) \{forgetReference\(key\)/);
assert.doesNotMatch(src,/course-status-simulation/);
assert.equal(describeResult(result,{to:'0'},original.request_id).testOnly,true);
const storage=new Map();
const scope='f'.repeat(64);
const ctx={sessionStorage:{setItem:(k,v)=>storage.set(k,v),getItem:k=>storage.get(k)},root:{querySelector:()=>({dataset:{courseRecoveryScope:scope}})}};
const refs=()=>vm.runInNewContext("const edition=JSON.stringify(['2027','01']);const uncertain=new Map();const proposals=new Map();const canCancel=()=>false;"+section('    const courseCodeKey =','    const markCancellationBlocked =')+section('    const proposalBlocked =','    const updateSaveButton =')+'\n({normalizeReference,referenceKey,rememberReference,forgetReference,readReferences,pendingReferences,uncertain,proposalBlocked,proposals})',{...ctx});
const request={...original,from:'ACTIU',state:'UNCERTAIN',csrf:'must not persist',money:42,reason:'must not persist'};
const a=refs(),key=a.referenceKey(request);
assert.equal(a.referenceKey({...request,edition:{...request.edition,curs:'aco'}}),key,'browser alias has same exclusion key');
assert.equal(a.normalizeReference({...request,request_id:'invalid'}),null);
assert.equal(a.normalizeReference({...request,edition:{...request.edition,mes:'13'}}),null);
assert.equal(a.normalizeReference({...request,state:'QA_STAGED',to:'PENDENT'}),null);
a.rememberReference(key,request,'QA_STAGED');
const stored=storage.get('cur010-pending:'+scope);
assert.ok(stored.includes(request.request_id));assert.ok(!stored.includes('must not persist')&&!stored.includes('money'));
const b=refs();b.readReferences();
assert.equal(b.pendingReferences.get(key).state,'QA_STAGED');assert.equal(b.uncertain.get(key),request.request_id);
b.proposals.set('ACO',{from:'1',to:'P'});assert.equal(b.proposalBlocked(),true);
b.forgetReference(key);assert.equal(b.proposalBlocked(),false);
b.proposals.set('ACO',{from:'1',to:'0'});assert.equal(b.proposalBlocked(),true);
assert.doesNotMatch(src,/course-status-row-impact|courseImpactRead|consultOnly/);
assert.match(src,/const canRecover = \(\) => canCancel\(\) && saveButton\(\)\?\.dataset\.courseStatusRecoveryReady === '1'/);
assert.match(src,/const change = proposals\.get\(code\);/);
assert.match(src,/if \(retry && canRecover\(\)\)/);
assert.match(src,/if\(conflicting && rootProven\) rememberReference\(key,original\)/);
assert.match(src,/if\(uncertain.get\(key\)===original.request_id\) forgetReference\(key\)/);
assert.doesNotMatch(src,/manual && uncertain.has\(key\) && uncertain.get\(key\)!==original.request_id\)\) return/);
const diagnostic={reference:'a'.repeat(16),stage:'OWNER_STEP',reason:'CUR010_UC006_PAYMENT_UNVERIFIED',action:'OWNER_PREPARE_CANONICAL_HANDOFF',source:'IntranetCancellationCommand.php:773',enrollment_id:101};
const rendered=[];
const diagnosticFn=vm.runInNewContext(section('    const appendDeveloperDiagnostic =','    const operationResult =')+'\nappendDeveloperDiagnostic',{
    canDiagnose:()=>true,element:(tag,css,text)=>text});
diagnosticFn({append:x=>rendered.push(x)},{developer_diagnostic:diagnostic});
assert.equal(rendered.length,1);assert.match(rendered[0],/CUR010_UC006_PAYMENT_UNVERIFIED/);assert.match(rendered[0],/Matrícula: 101/);
diagnosticFn({append:x=>rendered.push(x)},{developer_diagnostic:{...diagnostic,reason:'raw SQL or private data'}});
assert.equal(rendered.length,1);
const ordinaryFn=vm.runInNewContext(section('    const appendDeveloperDiagnostic =','    const operationResult =')+'\nappendDeveloperDiagnostic',{canDiagnose:()=>false});
ordinaryFn({append:x=>rendered.push(x)},{developer_diagnostic:diagnostic});assert.equal(rendered.length,1);
console.log('CUR010 workspace response, recovery, qualification checks PASS');
assert.equal(validSummary({...summary,academic:{...summary.academic,web_states:{withdrawn:2,active:0,unverified:0},moodle:{revoked:1,not_enrolled:1,not_applicable:0,unverified:0}}},original),true);
assert.equal(validSummary({...summary,academic:{...summary.academic,web_states:{withdrawn:3,active:0,unverified:0}}},original),false);
assert.equal(validSummary({...summary,academic:{...summary.academic,moodle:{revoked:1,not_enrolled:0,not_applicable:0,unverified:0}}},original),false);
console.log('PASS independent WEB and Moodle count validation');
const another={...diagnostic,reference:'b'.repeat(16),enrollment_id:102};
const multiple=[];
diagnosticFn({append:x=>multiple.push(x)},{developer_diagnostic:diagnostic,developer_diagnostics:[diagnostic,another]});
assert.equal(multiple.length,2,'show both child diagnostics once');
ordinaryFn({append:x=>multiple.push(x)},{developer_diagnostic:diagnostic,developer_diagnostics:[another]});
assert.equal(multiple.length,2,'do not leak developer diagnostics');
