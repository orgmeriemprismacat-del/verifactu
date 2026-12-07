#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert=require('node:assert/strict');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'..');
let count=0;
for(const [phpFile,uri] of [
 ['pagina_trobades.php','/trobades-en-linia'],
 ['pagina_trobada.php','/trobades-en-linia/trobada-digital']
]){
 for(const test of [
  {env:'development',host:'web-dev.prisma.cat',flag:'0',method:'GET',uri,want:'WEB_MEETINGS_NOT_READY'},
  {env:'preproduction',host:'web-pre.prisma.cat',flag:'1',method:'GET',uri,want:'WEB_MEETINGS_NOT_READY'},
  {env:'production',host:'www.prisma.cat',flag:'1',method:'GET',uri,want:'WEB_MEETINGS_NOT_READY'},
  {env:'development',host:'www.prisma.cat',flag:'1',method:'GET',uri,want:'WEB_MEETINGS_NOT_READY'},
  {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'POST',uri,want:'METHOD_NOT_ALLOWED'},
  {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:uri+'?token=1',want:'PAGE_NOT_FOUND'},
  {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:uri+'/extra',want:'PAGE_NOT_FOUND'}
 ]){
  const r=spawnSync(process.env.PHP_BINARY||'php',['-d','display_errors=1','-r',
    '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
    test.method,test.host,test.uri,sourcePath(path.join(root,phpFile))],{encoding:'utf8',timeout:7000,
    env:{...process.env,SIF_ENV:test.env,WEB_MEETINGS_READ_ONLY_ENABLED:test.flag}});
  if(r.error)throw r.error;
  assert.equal(r.status,0,phpFile+' exit');
  assert.equal(r.stderr.trim(),'','PHP warnings');
  assert.equal(r.stdout.trim(),test.want,phpFile+test.uri);
  count++;
 }
}
console.log('WEB meetings DEV-only gates: '+count+' PASS (no DB)');
