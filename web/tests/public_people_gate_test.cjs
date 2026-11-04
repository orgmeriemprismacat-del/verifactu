#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const php = process.env.PHP_BINARY || 'php';
const root = path.resolve(__dirname,'..');
let count=0;
for (const [page,uri] of [
 ['pagina_docents.php','/docents'],
 ['pagina_autors.php','/autors'],
]) {
 for(const x of [
  {environment:'development',host:'web-dev.prisma.cat',flag:'0',method:'GET',uri,response:'WEB_PEOPLE_LIST_NOT_READY'},
  {environment:'preproduction',host:'web-pre.prisma.cat',flag:'1',method:'GET',uri,response:'WEB_PEOPLE_LIST_NOT_READY'},
  {environment:'production',host:'www.prisma.cat',flag:'1',method:'GET',uri,response:'WEB_PEOPLE_LIST_NOT_READY'},
  {environment:'development',host:'www.prisma.cat',flag:'1',method:'GET',uri,response:'WEB_PEOPLE_LIST_NOT_READY'},
  {environment:'development',host:'web-dev.prisma.cat',flag:'1',method:'POST',uri,response:'METHOD_NOT_ALLOWED'},
  {environment:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:uri+'?token=x',response:'PAGE_NOT_FOUND'},
  {environment:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:uri+'/extra',response:'PAGE_NOT_FOUND'},
 ]) {
   const run=spawnSync(php,['-d','display_errors=1','-r',
     '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
     x.method,x.host,x.uri,sourcePath(path.join(root,page))],{
       encoding:'utf8',timeout:7000,
       env:{...process.env,SIF_ENV:x.environment,WEB_PEOPLE_LIST_ENABLED:x.flag}
     });
   if(run.error) throw run.error;
   assert.equal(run.status,0,'PHP exit for '+page);
   assert.equal(run.stderr.trim(),'','PHP warnings forbidden');
   assert.equal(run.stdout.trim(),x.response,page+': '+x.uri);
   count++;
 }
}
console.log('People DEV-only gate checks: '+count+' cases PASS (no DB)');
