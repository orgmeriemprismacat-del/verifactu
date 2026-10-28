'use strict';
// Synthetic offline acceptance/negative tests for the FTP integrity verifier.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');
const {spawnSync} = require('node:child_process');
const verifier = path.join(__dirname, '../scripts/verify-web-pay-ftp-bundle.cjs');
const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'web-pay-ftp-integrity-'));
const digest = bytes => crypto.createHash('sha256').update(bytes).digest('hex');
function put(file, value) {
  const target = path.join(dir,file); fs.mkdirSync(path.dirname(target), {recursive:true});
  fs.writeFileSync(target, value);
}
function json(file, value) { put(file, JSON.stringify(value,null,2)+'\n'); }
function run(expectOk, scenario) {
  const result=spawnSync(process.execPath,[verifier,dir],{encoding:'utf8'});
  if ((result.status === 0) !== expectOk) {
    throw new Error(scenario + ': ' + result.stdout + result.stderr);
  }
}
try {
  const web='web-dev/htdocs/index.php', pay='pay-dev/htdocs/public/index.php';
  const entries=[web,pay];
  for (const f of entries) put(f,'<?php echo "dev";');
  const releaseFiles=entries.map(f=>({source:f.startsWith('web-dev')?'web/index.php':'sif/public/index.php',destination:f,sha256:digest(fs.readFileSync(path.join(dir,f)))}));
  json('manifest.json',{sourceCommit:'deadbeef',sourceWorkingTreeModified:false,codeDependenciesComplete:true,
    missingRuntimeDependencies:[],readyToActivate:false,files:releaseFiles});
  json('dependency-report.json',{code_dependencies_complete:true});
  json('sif-code-report.json',{code_dependencies_complete:true});
  for (const p of ['INSTAL-LACIO-FTP.md','inventory/routes.json','inventory/connections.json',
    'inventory/migrations.json','inventory/physical-validation.json']) put(p,'{}');
  function refresh() {
    const files=[];
    function walk(dirPart) {
      for (const item of fs.readdirSync(path.join(dir,dirPart),{withFileTypes:true})) {
        const relative=path.posix.join(dirPart,item.name);
        if(item.isDirectory()) walk(relative);
        else if(relative !== 'bundle-integrity.json') {
          files.push({path:relative,sha256:digest(fs.readFileSync(path.join(dir,relative)))});
        }
      }
    }
    walk('');
    json('bundle-integrity.json',{sourceCommit:'deadbeef',readyToActivate:false,files});
  }
  refresh(); run(true,'valid fixture');
  put(web,'tampered'); run(false,'tampered payload');
  put(web,'<?php echo "dev";'); put('pay-dev/htdocs/public/extraneous.php','unsafe');
  run(false,'unlisted file');
  fs.unlinkSync(path.join(dir,'pay-dev/htdocs/public/extraneous.php'));
  put('pay-dev/htdocs/public/secret.key','secret');refresh();
  run(false,'public private key detection');
  console.log('PASS: valid package, tamper, unexpected file, private-public boundary');
} finally { fs.rmSync(dir,{recursive:true,force:true}); }
