#!/usr/bin/env node
'use strict';

// Real PHP early exits: no database, HTTP server, Redsys or merchant secrets.
const assert = require('node:assert/strict');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const endpoint = path.resolve(__dirname, '../pagina_efectuar_pagament_taller_automatic.php');
const script = String.raw`$_SERVER['REQUEST_METHOD']=$argv[1];require $argv[2];`;
const cases = [
  {method:'GET', cutover:'0', drained:'0', contains:'Mètode no permès'},
  {method:'POST', cutover:'0', drained:'0', contains:'no està disponible'},
  {method:'POST', cutover:'1', drained:'0', contains:'no està disponible'},
  {method:'POST', cutover:'0', drained:'1', contains:'no està disponible'},
];
for (const tc of cases) {
  const run = spawnSync(process.env.PHP_BINARY || 'php',
    ['-d','display_errors=0','-r',script,tc.method,endpoint], {
      encoding:'utf8', timeout:5000,
      env:{
        ...process.env,
        SIF_REDSYS_TALLER_CUTOVER_ENABLED:tc.cutover,
        SIF_REDSYS_TALLER_LEGACY_DRAIN_CONFIRMED:tc.drained
      }
    });
  if (run.error) throw run.error;
  assert.equal(run.status,0,JSON.stringify(tc));
  assert.equal(run.stderr.trim(),'','unexpected PHP diagnostics');
  assert.ok(run.stdout.includes(tc.contains),'unexpected early response: '+run.stdout);
  assert.doesNotMatch(run.stdout,/Ds_Signature|DS_ORDER|UUID_PAYMENT/);
}
console.log('UC-014a canonical-only PHP early gates: PASS (no payment/E2E)');
