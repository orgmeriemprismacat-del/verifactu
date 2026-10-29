'use strict';
// Exercise the PHP token parser against a synthetic two-host bundle. No
// application bootstraps, database, network, payments or server mutation.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const php = process.env.PHP_BINARY || 'php';
const inspector = path.join(__dirname,'../scripts/inspect-staged-php-syntax.php');
const work = fs.mkdtempSync(path.join(os.tmpdir(),'prisma-staged-php-'));
let cases=0;
const write = (relative,body) => {
  const target=path.join(work,relative);
  fs.mkdirSync(path.dirname(target),{recursive:true});
  fs.writeFileSync(target,body);
};
function inspect(expected) {
  const r=spawnSync(php,[inspector,work],{encoding:'utf8',timeout:30000});
  assert.equal(r.status===0,expected,'exit='+r.status+' '+r.stdout+' '+r.stderr);
  const result=JSON.parse(r.stdout);
  cases++;
  return result;
}
try {
  write('web-dev/htdocs/index.php','<?php declare(strict_types=1); echo "WEB";');
  write('pay-dev/htdocs/public/index.php','<?php declare(strict_types=1); echo "PAY";');
  write('pay-dev/htdocs/private/checkout-release/extra.php','<?php class C {}');
  let result=inspect(true);
  assert.equal(result.checked_php,3);
  assert.equal(result.counts_by_host['web-dev'],1);
  assert.equal(result.counts_by_host['pay-dev'],2);
  assert.equal(result.readyToActivate,false);
  assert.equal(result.scope,'ALL_STAGED_PHP_PARSE_ONLY_NOT_APPLICATION_EXECUTION');

  write('pay-dev/htdocs/private/checkout-release/extra.php','<?php function bad( {');
  result=inspect(false);
  assert.equal(result.syntax_errors.length,1);
  assert.match(result.syntax_errors[0].file,/extra\.php$/);
  fs.unlinkSync(path.join(work,'pay-dev/htdocs/private/checkout-release/extra.php'));
  fs.unlinkSync(path.join(work,'pay-dev/htdocs/public/index.php'));
  result=inspect(false);
  assert.equal(result.counts_by_host['pay-dev'],0);
  if (process.platform!=='win32') {
    fs.symlinkSync(path.join(work,'web-dev/htdocs/index.php'),
      path.join(work,'pay-dev/htdocs/public/external.php'));
    result=inspect(false);
    assert.equal(result.unsafe_files.length,1);
  }
  console.log(JSON.stringify({ok:true,cases,scope:'OFFLINE_PHP_PARSE_ONLY'}));
} finally {fs.rmSync(work,{recursive:true,force:true});}
