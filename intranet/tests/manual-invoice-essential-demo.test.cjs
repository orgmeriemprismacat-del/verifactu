'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../..');
const read=f=>fs.readFileSync(path.join(root,f),'utf8');
const api=read('sif/public/api/factures/manual-workspace.php');
const client=read('intranet/app/SifInternalApiClient.php');
const factory=read('sif/src/Database/ConnectionFactory.php');
// DEV reads must retain the existing authenticated, verified read-only session.
assert.match(api,/if\(\$dev\)return ConnectionFactory::makeManualWorkspaceObservationReader\(\$config,\$kind,\$actor\)/);
assert.match(factory,/\$config\['shared_dev_owner'\]\?\?null\)!=='MANUAL_WORKSPACE'/);
assert.match(factory,/SET SESSION TRANSACTION READ ONLY/);
assert.match(api,/ManualWorkspaceSectionAcl::configure[\s\S]*\$observeLegacy=static function/);
for(const service of ['ManualWorkspaceUc023Command','ManualWorkspaceSharedFiscalDraft','ManualWorkspaceSharedCollection']){
    assert.match(api,new RegExp(service+'\\(\\)\\)->preview\\(\\s*\\$sif,\\$observeLegacy\\(\'web\'\\)'));
}
assert.match(api,/service->execute\(\$sif,ConnectionFactory::makeLegacy\(\$config\)/);
assert.match(api,/service->preview\(\$sif,\$observeLegacy\('web'\)/);
assert.match(api,/\['PREVIEW','LOOKUP_RECEIPT'\],true\)\s*\? \$observeLegacy\('intranet'\) : ConnectionFactory::makeLegacyIntranet/);
assert.match(api,/ManualLinkedRuntime::begin\(\$config,\$sif,\$actor,\$route\[0\],true\)/);
// Operational diagnostics contain correlation IDs, no request body or PDO text.
assert.match(api,/SIF_MANUAL_WORKSPACE_FAILURE ref=%s action=%s phase=%s http=%d type=%s mysql_errno=%d source=%s:%d origin=%s:%d/);
assert.match(api,/\$status=\$cause instanceof \\PDOException\?503:500/);
assert.match(client,/INTRA_MANUAL_WORKSPACE_REPLY action=%s http=%d pay_ref=%s/);
assert.match(client,/preg_match\('\/\^\[a-f0-9\]\{16\}\$\/D',\$ref\)/);
console.log('PASS essential manual invoice DEV read/write separation and diagnostics');
