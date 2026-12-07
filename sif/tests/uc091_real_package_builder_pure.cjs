'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const sourceRoot = path.resolve(__dirname, '../..');
const runtime = require('../config/uc091-runtime-manifest.cjs');
const temporary = fs.mkdtempSync(path.join(os.tmpdir(), 'uc091-package-fixture-'));
let passed=0;
function check(value) {assert.ok(value); passed++;}
function write(root, file, bytes) {
  const target=path.join(root,file);fs.mkdirSync(path.dirname(target),{recursive:true});fs.writeFileSync(target,bytes);
}
function fixture(name) {
  const root=path.join(temporary,name);fs.mkdirSync(root,{recursive:true});
  for (const directory of ['sif/src','sif/public/api','sif/database/migrations']) fs.mkdirSync(path.join(root,directory),{recursive:true});
  for (const file of runtime.sifFiles) write(root,'sif/'+file, '<?php // synthetic packaging fixture only\n');
  write(root,'sif/config/uc091-runtime-manifest.cjs',fs.readFileSync(path.join(sourceRoot,'sif/config/uc091-runtime-manifest.cjs')));
  write(root,'sif/scripts/build-pay-dev-overlay.cjs',fs.readFileSync(path.join(sourceRoot,'sif/scripts/build-pay-dev-overlay.cjs')));
  write(root,'sif/src/AlreadyReviewed.php','<?php // existing owner code\n');
  write(root,'web/latest-owner.php','<?php // latest WEB owner code\n');
  write(root,'web/inc/LatestOwner.php','<?php // latest WEB owner helper\n');
  const manifest={environment:'development',sifFiles:['src/AlreadyReviewed.php'],webFiles:['latest-owner.php'],webRuntimeFiles:['inc/LatestOwner.php']};
  write(root,'sif/config/pay-domain-deployment.json',JSON.stringify(manifest));
  const dependencies=['inc/PayCourseReturnContext.php','inc/PayCourseStatusClient.php',
    'ajax/consultar_estat_pagament_curs.php','js1619773569/pay-course-return.js',
    'inc/RedsysGroupIntentSourceIdGuard.php','inc/PayGroupReturnContext.php','inc/PayGroupStatusClient.php',
    'ajax/consultar_estat_pagament_grup.php','js1619773569/pay-group-return.js'];
  write(root,'sif/config/pay-web-dependencies.json',JSON.stringify(dependencies));
  for (const file of dependencies) write(root,'web/'+file,'// synthetic reviewed dependency\n');
  write(root,'sif/config/pay-domain.development.runtime-secrets.example.ini','SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED=0\n');
  write(root,'documentacio/07-operacio-i-desplegaments/RELEASE-WEB-PAY-DEV-2026-10-12.md','# Synthetic package test. No activation.\n');
  return {root,manifest};
}
function run(root) {
  return spawnSync(process.execPath,[path.join(root,'sif/scripts/build-pay-dev-overlay.cjs'),path.join(root,'out')],
    {cwd:root,encoding:'utf8',timeout:30000,shell:false,windowsHide:true});
}
try {
  const {root}=fixture('valid');const result=run(root);
  assert.equal(result.status,0,result.stderr);
  passed++;
  const report=JSON.parse(fs.readFileSync(path.join(root,'out/manifest.json'),'utf8'));
  for(const file of runtime.sifFiles) check(fs.existsSync(path.join(root,'out/pay-dev/htdocs',file)));
  check(fs.existsSync(path.join(root,'out/web-dev/htdocs/latest-owner.php')));
  check(fs.existsSync(path.join(root,'out/web-dev/htdocs/inc/LatestOwner.php')));
  check(fs.existsSync(path.join(root,'out/pay-dev/htdocs/src/AlreadyReviewed.php')));
  check(report.readyToActivate===false);
  check(report.codeDependenciesComplete===false);
  check(report.missingRuntimeDependencies.length===0);
  check(report.files.length===new Set(report.files.map(row=>row.destination)).size);
  check(!report.files.some(row=>row.source.includes('/tests/')));
  const missing=fixture('missing');fs.unlinkSync(path.join(missing.root,'sif/src/Service/Uc091GroupCommercialPreflight.php'));
  check(run(missing.root).status!==0);
  const duplicate=fixture('duplicate');duplicate.manifest.sifFiles.push('src/AlreadyReviewed.php');
  write(duplicate.root,'sif/config/pay-domain-deployment.json',JSON.stringify(duplicate.manifest));
  check(run(duplicate.root).status!==0);
  const unknown=fixture('unknown');write(unknown.root,'sif/src/Unreviewed.php','<?php // must not be silently promoted\n');
  check(run(unknown.root).status!==0);
  console.log(JSON.stringify({scope:'UC091_REAL_EXISTING_PACKAGE_BUILDER',passed,failed:0,
    runtime:'synthetic files; actual package builder and manifest module',deployment:'NOT_EXECUTED'}));
} finally {
  fs.rmSync(temporary,{recursive:true,force:true});
}
