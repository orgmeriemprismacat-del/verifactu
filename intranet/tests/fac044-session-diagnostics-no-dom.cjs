// Contract only: no login, requests, database, cases, payments or documents.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync(__dirname+'/../public/js/gestio-devolucions.js','utf8');
const page=fs.readFileSync(__dirname+'/../app/pages/gestio-devolucions.php','utf8');
const shell=fs.readFileSync(__dirname+'/../app/IntranetDevAccess.php','utf8');
const context={};
vm.runInNewContext(source.slice(source.indexOf('function refundFailureHint('),source.indexOf('function invoiceScope('))+
    ';globalThis.api={refundFailureHint,refundResponseError};',context);
const {refundFailureHint,refundResponseError}=context.api;
const response=(status,diagnostic)=>({status,headers:{get:key=>key==='X-Prisma-FAC044-Diagnostic'?diagnostic:null}});
assert.equal(refundFailureHint(null),'');
assert.equal(refundFailureHint({status:503}),'');
assert.match(refundFailureHint(response(401,'FAC044_SESSION_REVALIDATION; ref=0123456789abcdef')),/Torna a iniciar sessió.*FAC044_SESSION_REVALIDATION · 0123456789abcdef/);
assert.equal(refundFailureHint(response(409,'FAC044_CASE_INVOICE_READ; ref=fedcba9876543210')),
    ' Diagnòstic: FAC044_CASE_INVOICE_READ · fedcba9876543210.');
for(const bad of ['<script>', 'FAC044_COMMAND; ref=secret','FAC044_COMMAND; ref=0123456789abcdef; username=x','FAC044_COMMAND; ref=0123456789ABCDEF','UNRELATED; ref=0123456789abcdef'])
    assert.equal(refundFailureHint(response(503,bad)),'');
const error=refundResponseError(response(409,'FAC044_CASE_INVOICE_READ; ref=fedcba9876543210'),'CASE_INVOICE_SCOPE');
assert.equal(error.message,'CASE_INVOICE_SCOPE');
assert.match(error.refundHint,/fedcba9876543210/);
// Auth recovery is presentation only: HTTP 401 remains, only GET/session
// failures use it, and POST CSRF rejects before dispatching login or setup.
const recovery=shell.slice(shell.indexOf('public static function renderPendingRefundSessionRequired('),shell.indexOf('public static function renderPendingRefundPortal('));
assert.match(recovery,/http_response_code\(401\)/);
assert.match(recovery,/href="\/"[^>]*>Tornar a l’accés/);
assert.match(recovery,/self::escape\(\$diagnostic\)/);
assert.doesNotMatch(recovery,/portal:\s*true|session_regenerate_id|Location:/);
assert.match(page,/!\$post && \$status === 401 && str_starts_with\(\$stage, 'SESSION_'\)/);
assert.match(page,/IntranetDevAccess::renderPendingRefundSessionRequired\(\$diagnostic\)/);
const serve=shell.slice(shell.indexOf('public static function serve(bool'),shell.indexOf('public static function serveAvatar'));
const guard=serve.slice(serve.indexOf("if ($method === 'POST')",serve.indexOf('$hadToken = self::session()')),serve.indexOf("$stage = $setup ?"));
const csrf=shell.slice(shell.indexOf('private static function csrfFailure('),shell.indexOf('private static function sessionActorName('));
assert.match(guard,/self::csrfFailure\(\$_POST\['csrf'\] \?\? null, \$_SESSION\['dev_csrf'\], \$hadToken\)/);
assert.match(guard,/self::csrfDenied\(\$csrfFailure, \$setup\)/);
assert.match(csrf,/hash_equals\(\$expected, \$submitted\)/);
assert.match(csrf,/!\$hadToken/);
assert.match(csrf,/\$setup \|\| \$action !== null/);
assert.match(csrf,/http_response_code\(403\)/);
assert.match(csrf,/href="\/"/);
assert.match(csrf,/self::fail\('DEV_ACCESS_CSRF_REQUIRED', 403\)/);
assert.doesNotMatch(guard+csrf,/\$_POST\['password'\]|session_regenerate_id|self::login\(/);
assert.match(source,/const r=response.status===409\?await response.json\(\).catch\(\(\)=>null\):null/);
assert.match(source,/endCaseRequest\(request,false\)/);
console.log('PASS FAC044 safe session recovery and bounded HTTP diagnostics (no requests)');
