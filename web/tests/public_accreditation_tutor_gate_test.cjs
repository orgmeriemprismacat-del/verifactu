#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert=require('node:assert/strict');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'..');
let count=0;
for(const [page,uri,flag,response] of [
 ['pagina_curs_cdd.php','/competencia-digital/curs-digital','WEB_ACCREDITATION_DETAIL_ENABLED','WEB_ACCREDITATION_DETAIL_NOT_READY'],
 ['pagina_perfil.php','/perfils-professionals/curs-perfil','WEB_ACCREDITATION_DETAIL_ENABLED','WEB_ACCREDITATION_DETAIL_NOT_READY'],
 ['pagina_tutor.php','/docents/laia-gomez','WEB_TUTOR_DETAIL_READ_ONLY_ENABLED','WEB_TUTOR_DETAIL_NOT_READY']
]){
 for(const test of [
  {env:'development',host:'web-dev.prisma.cat',value:'0',method:'GET',uri,want:response},
  {env:'preproduction',host:'web-pre.prisma.cat',value:'1',method:'GET',uri,want:response},
  {env:'production',host:'www.prisma.cat',value:'1',method:'GET',uri,want:response},
  {env:'development',host:'www.prisma.cat',value:'1',method:'GET',uri,want:response},
  {env:'development',host:'web-dev.prisma.cat',value:'1',method:'POST',uri,want:'METHOD_NOT_ALLOWED'},
  {env:'development',host:'web-dev.prisma.cat',value:'1',method:'GET',uri:uri+'?t=1',want:'PAGE_NOT_FOUND'},
  {env:'development',host:'web-dev.prisma.cat',value:'1',method:'GET',uri:uri+'/extra',want:'PAGE_NOT_FOUND'}
 ]){
  const run=spawnSync(process.env.PHP_BINARY||'php',['-d','display_errors=1','-r',
   '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
   test.method,test.host,test.uri,sourcePath(path.join(root,page))],{
    encoding:'utf8',timeout:7000,env:{...process.env,SIF_ENV:test.env,[flag]:test.value,
     WEB_PROFILES_READ_ONLY_ENABLED:'0'}});
  if(run.error)throw run.error;
  assert.equal(run.status,0,page+' exit');
  assert.equal(run.stderr.trim(),'','PHP warnings');
  assert.equal(run.stdout.trim(),test.want,page+test.uri);
  count++;
 }
}
console.log('Accreditation/tutor DEV-only gates: '+count+' PASS (no DB)');
