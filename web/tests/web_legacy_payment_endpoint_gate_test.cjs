#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// Executes only early exit paths in the REAL SIF PHP endpoint. No DB/network,
// secret material, session or payment status is configured by this test.
const assert = require('node:assert/strict');
const path = require('node:path');
const {spawnSync} = require('node:child_process');

const root = path.resolve(__dirname, '../..');
const file = sourcePath(path.join(root, 'sif/public/api/payments/legacy-recovery-preview.php'));
const php = process.env.PHP_BINARY || 'php';
const cases = [
 {method:'GET', env:'development',flag:'0',expected:'pay-dev.prisma.cat',host:'pay-dev.prisma.cat',status:405,error:'Method not allowed'},
 {method:'POST',env:'development',flag:'0',expected:'pay-dev.prisma.cat',host:'pay-dev.prisma.cat',status:503,error:'Recovery unavailable'},
 {method:'POST',env:'production',flag:'1',expected:'pay-dev.prisma.cat',host:'pay-dev.prisma.cat',status:503,error:'Recovery unavailable'},
 {method:'POST',env:'preproduction',flag:'1',expected:'pay-dev.prisma.cat',host:'pay-dev.prisma.cat',status:503,error:'Recovery unavailable'},
 {method:'POST',env:'development',flag:'1',expected:'pay-dev.prisma.cat',host:'pay.prisma.cat',status:503,error:'Recovery unavailable'},
 {method:'POST',env:'development',flag:'1',expected:'pay-dev.prisma.cat',host:'pay-pre.prisma.cat',status:503,error:'Recovery unavailable'},
 {method:'POST',env:'development',flag:'1',expected:'pay-dev.prisma.cat',host:'evil.example',status:503,error:'Recovery unavailable'},
 {method:'POST',env:'development',flag:'1',expected:'pay-dev.prisma.cat',host:'pay-dev.prisma.cat:443',status:503,error:'Recovery unavailable'},
 {method:'POST',env:'development',flag:'1',expected:'pay.prisma.cat',host:'pay.prisma.cat',status:503,error:'Recovery unavailable'},
 {method:'POST',env:'development',flag:'1',expected:'',host:'pay-dev.prisma.cat',status:503,error:'Recovery unavailable'},
 {method:'POST',env:'development',flag:'1',expected:'pay-dev.prisma.cat',host:'pay-dev.prisma.cat',status:400,error:'Invalid request'}
];
let checks=0;
for (const item of cases) {
 const code=String.raw`$_SERVER['REQUEST_METHOD']=$argv[1];$_SERVER['HTTP_HOST']=$argv[2];require $argv[3];`;
 const r=spawnSync(php,['-d','display_errors=0','-r',code,item.method,item.host,file],{
  encoding:'utf8',timeout:7000,
  env:{
   ...process.env,
   SIF_ENV:item.env,
   SIF_LEGACY_RECOVERY_PREVIEW_ENABLED:item.flag,
   SIF_LEGACY_RECOVERY_EXPECTED_HOST:item.expected,
   SIF_INTERNAL_API_SECRET:'',
   SIF_DB_DSN:''
  }
 });
 if(r.error)throw r.error;
 assert.equal(r.status,0,'PHP early exit '+JSON.stringify(item));
 assert.equal(r.stderr.trim(),'','PHP warnings/errors must not leak');
 let json;
 try { json=JSON.parse(r.stdout); }catch(e){throw new Error('Non-JSON early gate response: '+r.stdout.slice(0,300));}
 assert.equal(json.ok,false,'no success under gate validation');
 assert.equal(json.error,item.error,'correct rejection');
 assert.doesNotMatch(r.stdout,/DNI|DS_ORDER|UUID_PAYMENT|SIF_DB_|SIF_INTERNAL_API_SECRET/i);
 checks+=4;
}
console.log('PASS: signed DEV-only V1 inspector early HTTP gates: '+checks+' CLI assertions (no MySQL/network)');
