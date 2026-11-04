#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert=require('node:assert/strict');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const target=sourcePath(path.resolve(__dirname,'../pagina_tallers.php'));
const cases=[
 ['development','web-dev.prisma.cat','0','GET','/tallers','WEB_WORKSHOPS_NOT_READY'],
 ['preproduction','web-pre.prisma.cat','1','GET','/tallers','WEB_WORKSHOPS_NOT_READY'],
 ['production','www.prisma.cat','1','GET','/tallers','WEB_WORKSHOPS_NOT_READY'],
 ['development','www.prisma.cat','1','GET','/tallers','WEB_WORKSHOPS_NOT_READY'],
 ['development','web-dev.prisma.cat','1','POST','/tallers','METHOD_NOT_ALLOWED'],
 ['development','web-dev.prisma.cat','1','GET','/tallers?token=secret','PAGE_NOT_FOUND'],
 ['development','web-dev.prisma.cat','1','GET','/tallers/a','PAGE_NOT_FOUND']
];
for(const [env,host,flag,method,uri,expected] of cases){
 const r=spawnSync(process.env.PHP_BINARY||'php',['-d','display_errors=1','-r',
   '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
   method,host,uri,target],{encoding:'utf8',timeout:7000,
   env:{...process.env,SIF_ENV:env,WEB_WORKSHOPS_READ_ONLY_ENABLED:flag}});
 if(r.error)throw r.error;
 assert.equal(r.status,0,'PHP exit');
 assert.equal(r.stderr.trim(),'','PHP warnings');
 assert.equal(r.stdout.trim(),expected,host+uri);
}
console.log('WEB workshops DEV-only gate: 7 cases PASS (no DB/network)');
