#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert=require('node:assert/strict');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'..');
let n=0;
for(const [f,uri] of [['pagina_jornades.php','/jornades'],['pagina_jornada.php','/jornades/jornada-digital']]){
 for(const [env,host,on,method,url,want] of [
  ['development','web-dev.prisma.cat','0','GET',uri,'WEB_JORNADES_NOT_READY'],
  ['preproduction','web-pre.prisma.cat','1','GET',uri,'WEB_JORNADES_NOT_READY'],
  ['production','www.prisma.cat','1','GET',uri,'WEB_JORNADES_NOT_READY'],
  ['development','www.prisma.cat','1','GET',uri,'WEB_JORNADES_NOT_READY'],
  ['development','web-dev.prisma.cat','1','POST',uri,'METHOD_NOT_ALLOWED'],
  ['development','web-dev.prisma.cat','1','GET',uri+'?token=1','PAGE_NOT_FOUND'],
  ['development','web-dev.prisma.cat','1','GET',uri+'/other','PAGE_NOT_FOUND']
 ]){
  const r=spawnSync(process.env.PHP_BINARY||'php',['-d','display_errors=1','-r',
    '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
    method,host,url,sourcePath(path.join(root,f))],{encoding:'utf8',timeout:7000,
    env:{...process.env,SIF_ENV:env,WEB_JORNADES_READ_ONLY_ENABLED:on}});
  if(r.error)throw r.error;
  assert.equal(r.status,0,'php exit');assert.equal(r.stderr.trim(),'','php warnings');assert.equal(r.stdout.trim(),want,'gate '+uri);
  n+=3;
 }
}
console.log('Jornades PHP gate assertions '+n+' PASS (no DB)');
