#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const entry = sourcePath(path.resolve(__dirname, '../pagina_contacte.php'));
const php = process.env.PHP_BINARY || 'php';
for (const item of [
  {env:'development',host:'web-dev.prisma.cat',flag:'0',method:'GET',uri:'/contacte',result:'WEB_CONTACT_NOT_READY'},
  {env:'preproduction',host:'web-pre.prisma.cat',flag:'1',method:'GET',uri:'/contacte',result:'WEB_CONTACT_NOT_READY'},
  {env:'production',host:'www.prisma.cat',flag:'1',method:'GET',uri:'/contacte',result:'WEB_CONTACT_NOT_READY'},
  {env:'development',host:'www.prisma.cat',flag:'1',method:'GET',uri:'/contacte',result:'WEB_CONTACT_NOT_READY'},
  {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'POST',uri:'/contacte',result:'METHOD_NOT_ALLOWED'},
  {env:'development',host:'web-dev.prisma.cat',flag:'0',method:'GET',uri:'/contacte?utm_source=newsletter',result:'WEB_CONTACT_NOT_READY'},
  {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:'/contacte?token=abc',result:'PAGE_NOT_FOUND'},
  {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:'/pagament',result:'PAGE_NOT_FOUND'}
]) {
 const run = spawnSync(php,['-d','display_errors=1','-r',
   '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
   item.method,item.host,item.uri,entry],{
   encoding:'utf8',timeout:7000,
   env:{...process.env,SIF_ENV:item.env,WEB_CONTACT_READ_ONLY_ENABLED:item.flag,WEB_CONTACT_FORM_ENABLED:'0'}
 });
 if(run.error) throw run.error;
 assert.equal(run.status,0,'PHP process exit');
 assert.equal(run.stderr.trim(),'','no warnings');
 assert.equal(run.stdout.trim(),item.result,'fail-closed ' + item.uri);
}
console.log('Public contact gates PASS (8 cases, no DB)');
