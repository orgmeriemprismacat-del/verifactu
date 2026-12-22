const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const service=n=>read('sif/src/Service/'+n+'.php');
const later=service('ManualWorkspaceLaterInstallmentCommand');
const guard=service('ManualWorkspaceLaterInstallmentGuard');
const gate=service('ManualFirstFractionTrustedReceiptGate');
const handoff=service('ManualFirstFractionAtomicHandoff');
const writer=service('ManualFirstFractionCanonicalIssuer');
const u4=service('ManualWorkspaceUc004Command');
const terminal=read('sif/public/api/payments/uc023-first-manual-settlement.php');
assert.match(later,/TERMINAL_RELEASED=false/);
assert.match(later,/SIF_UC023_LATER_MANUAL_ATOMIC_ENABLED/);
assert(later.indexOf('->reserve($db')<later.indexOf('->executeHumanReviewed($db'));
assert(guard.indexOf('->lockInscription($db')<guard.indexOf('->prepare($db'));
assert(guard.indexOf('::journal($db')<guard.indexOf('->stageManualLater($db'));
assert(guard.indexOf('->stageManualLater($db')<guard.indexOf('->recordFiscalApproval($db'));
assert(guard.indexOf('->recordFiscalApproval($db')<guard.indexOf('->recordLaterInTransaction($db'));
assert.match(guard,/->assertNoPending/);
assert.match(guard,/commercial_snapshot_sha256/);
assert.match(guard,/earlier coverage changed/);
assert.doesNotMatch(guard,/->commit\(|->rollBack\(/);
assert.match(gate,/if \(!\$later && \(\$issuedCoverage !== \[\]/);
assert.match(gate,/->buildLater\(/);
assert.match(gate,/\$guard->coverage\(/);
assert(handoff.indexOf('->beforeIssue(')<handoff.indexOf('->prepareApprovedLater('));
assert(handoff.indexOf('->assertPersisted(')<handoff.indexOf('->beforeCommit('));
assert(handoff.indexOf('->beforeCommit(')<handoff.indexOf('if (!$db->commit())'));
assert.match(writer,/UC023 later event cannot use first issuer path/);
assert.match(writer,/\$workspaceGuard->assertPayload\(/);
assert(terminal.indexOf('http_response_code(503)')<terminal.indexOf('CONFIRM_WORKSPACE_LATER_MANUAL'));
assert(u4.indexOf('->reserve($sif')<u4.indexOf('->issueBeforePayment('));
assert.match(u4,/CONFIRM_FISCAL_SNAPSHOT/);
assert.match(u4,/BINARY a.ACTOR_ID=BINARY/);
assert.match(u4,/payment_registered'=>false/);
for(const [file,flag] of [['sif/config/manual-invoice.runtime.example.ini','SIF_UC023_LATER_MANUAL_ATOMIC_ENABLED'],
  ['sif/config/manual-invoice.runtime.example.ini','SIF_MANUAL_UC004_WORKSPACE_WRITE_ENABLED'],
  ['intranet/config/manual-invoice.runtime.example.ini','INTRA_MANUAL_UC004_WORKSPACE_DEV_ENABLED']])
  assert(read(file).includes(flag+'="0"'));
console.log('manual later and UC004 atomic command boundaries: PASS');
