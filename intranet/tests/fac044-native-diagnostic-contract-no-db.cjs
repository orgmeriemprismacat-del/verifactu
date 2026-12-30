// Static transport contract; this does not execute PHP, MySQL or DEV.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const read=p=>fs.readFileSync(__dirname+'/'+p,'utf8');
const producer=read('../../sif/src/Service/EnrollmentCancellationApprovalProducer.php');
const pay=read('../../sif/public/api/enrollment-cancellations/manage.php');
const intra=read('../app/IntranetCancellationCommand.php');
const browser=read('../public/js/baixa-curs.js');
const fixedCodes=s=>[...new Set([...s.matchAll(/'(FAC044_OPERATOR_[A-Z_]+)'/g)].map(m=>m[1]))].sort();
const codes=fixedCodes(producer);
assert.equal(codes.length,7);
const payBranch=pay.slice(pay.indexOf("} elseif (($action??null)==='apply_operator'"),pay.indexOf("} elseif(($action??null)==='apply_operator_course'"));
assert.deepEqual(fixedCodes(payBranch),codes);
assert.match(payBranch,/\$exception instanceof \\DomainException/);
assert.match(payBranch,/!\(\$hasCur010Context\?\?false\)/);
assert.match(payBranch,/JsonResponse::send\(\['ok'=>false,'error'=>\$reason,'reference'=>\$reference\],409\)/);
const intraBranch=intra.slice(intra.indexOf("if ($native && ($reply['_http_status']??null)===409"),intra.indexOf("self::ensure(($reply['_http_status']??null)===200 && ($reply['ok']??null)===true\n                && ($reply['request_id']??null)===$request"));
assert.deepEqual(fixedCodes(intraBranch),codes);
assert.match(intraBranch,/default=>null/);
assert.match(intraBranch,/self::ensure\(false,\$message,\$reply\['error'\]\)/);
assert.match(browser,/result\.textContent=applicationFailure\(xhr\)/);
// The ordinary return prerequisite is still a real fiscal decision.
assert.match(producer,/self::guard\(\$intent\['choice'\]==='KEEP'&&\$want===0,'FAC044_OPERATOR_RECTIFICATION_REQUIRED'\)/);
assert.match(producer,/self::guard\(count\(\$events\)===1,'FAC044_OPERATOR_CLASSIFICATION_REQUIRED'\)/);
console.log('PASS FAC044 closed native diagnostics, fiscal prerequisites and recovery transport (static)');
