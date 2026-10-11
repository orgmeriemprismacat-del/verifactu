'use strict';
// Real local PHP process, canonical source tree, no DB, secrets, web or Redsys.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const crypto = require('node:crypto');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const script = path.join(root, 'sif/scripts/stage-pay-checkout.php');
const preflight = path.join(root, 'sif/scripts/preflight-pay-domain.php');
const audit = path.join(root, 'sif/scripts/audit-pay-runtime-includes.php');
const php = process.env.PHP_BINARY || 'php';
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-private-pay-test-'));
const stage = path.join(temp, 'private-checkout');
const run = (file,args=[],env={}) => spawnSync(php,[file,...args],{
  cwd:root, encoding:'utf8', env:{...process.env,...env},
  timeout:20000,windowsHide:true
});
try {
  let result = run(script,['--check']);
  assert.equal(result.status,0,result.stderr);
  assert.equal(JSON.parse(result.stdout).deploy_ready,false);

  result = run(script,['--output='+stage]);
  assert.equal(result.status,0,result.stderr);
  assert.ok(fs.existsSync(stage));
  const manifest = JSON.parse(fs.readFileSync(path.join(stage,'.pay-stage-manifest.json'),'utf8'));
  assert.equal(manifest.schema,'prisma-pay-checkout-stage-v1');
  assert.equal(manifest.deploy_ready,false);
  assert.equal(Object.keys(manifest.files).length,134);
  for (const asset of ['lazysizes.min.js', 'obrirTancar.min.js']) {
    const target = 'js1619773569/' + asset;
    assert.ok(fs.existsSync(path.join(stage, target)),target);
    assert.ok(manifest.files[target],target);
  }
  assert.match(fs.readFileSync(path.join(stage, 'js1619773569/lazysizes.min.js'), 'utf8'),
    /lazySizes/, 'lazysizes must contain its own library, not prisma-pay.js');
  assert.match(fs.readFileSync(path.join(stage, 'js1619773569/obrirTancar.min.js'), 'utf8'),
    /canviarEstat/, 'obrirTancar must contain the accordion handler');

  for(const [name,info] of Object.entries(manifest.files)){
    assert.ok(!name.includes('..') && !path.isAbsolute(name),name);
    assert.ok(!info.source.includes('codi-drive/'),name);
    const hash = crypto.createHash('sha256').update(fs.readFileSync(path.join(stage,name))).digest('hex');
    assert.equal(hash,info.sha256,name);
  }
  // Browser Redsys returns use local JS, not WWW.
  for(const js of ['mostrarRespostaOkPagamentAutomatic.min.js',
    'mostrarRespostaKoPagamentAutomatic.min.js','mostrarRespostaPagamentRegal.min.js']){
    const key = 'js1619773569/' + js;
    assert.ok(manifest.files[key],key);
    assert.ok(fs.existsSync(path.join(stage,key)),key);
  }
  // The two routes for group discounts share a single handler.
  assert.ok(fs.existsSync(path.join(stage,'pagina_confirmacio_descompte_grup.php')));

  result = run(script,['--output='+stage]);
  assert.notEqual(result.status,0,'Must never overwrite an existing staged release');

  result = run(audit,[stage]);
  assert.ok([0,1].includes(result.status),result.stderr);
  const deps = JSON.parse(result.stdout);
  assert.ok(Array.isArray(deps.missing));
  assert.ok(typeof deps.dynamic_includes_pending === 'number');

  result = run(preflight,[],{
    SIF_ENV:'test',SIF_PAY_WEB_ROOT:stage,
    SIF_REDSYS_CALLBACK_URL:'https://pay-test.prisma.cat/api/redsys/callback.php',
    SIF_RUNTIME_SECRETS_FILE:path.join(temp,'absent.ini')
  });
  assert.equal(result.status,1,'An overlay without private DB configuration cannot be GO');
  const status = JSON.parse(result.stdout);
  assert.equal(status.ok,false);
  assert.equal(status.checks.legacy_db_config_private,false);
  assert.equal(status.checks.stage_manifest_sha256,true);
  assert.equal(status.checks.runtime_file_inventory,true);
  assert.equal(status.checks.approved_frontend_scripts,true,
    'jQuery + Bootstrap legacy and the exact Font Awesome Kit are permitted');
  assert.equal(status.external_js_audit.blocked_dependency_count,0);
  assert.equal(status.external_js_audit.kit_issues.length,0);
  assert.equal(status.checks.fontawesome_v7_kit_confirmed,false,
    'Kit v7.2 must be verified outside GitHub before GO');

  const unexpected = path.join(stage, 'unreviewed.php');
  fs.writeFileSync(unexpected, '<?php echo "unreviewed";');
  result = run(preflight,[],{
    SIF_ENV:'test',SIF_PAY_WEB_ROOT:stage,
    SIF_REDSYS_CALLBACK_URL:'https://pay-test.prisma.cat/api/redsys/callback.php',
    SIF_RUNTIME_SECRETS_FILE:path.join(temp,'absent.ini')
  });
  assert.equal(result.status,1);
  const dirty = JSON.parse(result.stdout);
  assert.equal(dirty.checks.stage_manifest_sha256,true);
  assert.equal(dirty.checks.runtime_file_inventory,false);
  assert.ok(dirty.unexpected_runtime_files.includes('unreviewed.php'));
  fs.unlinkSync(unexpected);

  assert.equal(status.production_authorized,false);
  console.log('PAY staging: real PHP stage, 134 SHA-256, alias, no-overwrite, audit, fail-closed preflight PASS');
} finally {
  fs.rmSync(temp,{recursive:true,force:true});
}
