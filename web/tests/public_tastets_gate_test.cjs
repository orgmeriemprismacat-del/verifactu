#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert=require('node:assert/strict');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'..');
let count=0;
for(const [page,uri] of [
 ['pagina_tastets.php','/tastets'],
 ['pagina_tastet.php','/tastets/tastet-digital']
]){
 for(const test of [
  {env:'development',host:'web-dev.prisma.cat',flag:'0',method:'GET',uri,want:'WEB_TASTETS_NOT_READY'},
  {env:'preproduction',host:'web-pre.prisma.cat',flag:'1',method:'GET',uri,want:'WEB_TASTETS_NOT_READY'},
  {env:'production',host:'www.prisma.cat',flag:'1',method:'GET',uri,want:'WEB_TASTETS_NOT_READY'},
  {env:'development',host:'www.prisma.cat',flag:'1',method:'GET',uri,want:'WEB_TASTETS_NOT_READY'},
  {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'POST',uri,want:'METHOD_NOT_ALLOWED'},
  {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:uri+'?token=x',want:'PAGE_NOT_FOUND'},
  {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:uri+'/extra',want:'PAGE_NOT_FOUND'}
 ]){
  const r=spawnSync(process.env.PHP_BINARY||'php',['-d','display_errors=1','-r',
    '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
    test.method,test.host,test.uri,sourcePath(path.join(root,page))],{encoding:'utf8',timeout:7000,
    env:{...process.env,SIF_ENV:test.env,WEB_TASTETS_READ_ONLY_ENABLED:test.flag}});
  if(r.error)throw r.error;
  assert.equal(r.status,0,'PHP exit: '+page);
  assert.equal(r.stderr.trim(),'','PHP warnings');
  assert.equal(r.stdout.trim(),test.want,page+' '+test.uri);
  count++;
 }
}
console.log('Tastets DEV-only gates: '+count+' PASS (no DB)');
