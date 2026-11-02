#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert=require('node:assert/strict');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const target=sourcePath(path.resolve(__dirname,'../pagina_autor.php'));
for(const t of [
 {env:'development',host:'web-dev.prisma.cat',flag:'0',method:'GET',uri:'/autors/anna-vidal',want:'WEB_AUTHOR_DETAIL_NOT_READY'},
 {env:'preproduction',host:'web-pre.prisma.cat',flag:'1',method:'GET',uri:'/autors/anna-vidal',want:'WEB_AUTHOR_DETAIL_NOT_READY'},
 {env:'production',host:'www.prisma.cat',flag:'1',method:'GET',uri:'/autors/anna-vidal',want:'WEB_AUTHOR_DETAIL_NOT_READY'},
 {env:'development',host:'www.prisma.cat',flag:'1',method:'GET',uri:'/autors/anna-vidal',want:'WEB_AUTHOR_DETAIL_NOT_READY'},
 {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'POST',uri:'/autors/anna-vidal',want:'METHOD_NOT_ALLOWED'},
 {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:'/autors/anna-vidal?token=x',want:'PAGE_NOT_FOUND'},
 {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:'/autors/anna-vidal/other',want:'PAGE_NOT_FOUND'}
]){
 const r=spawnSync(process.env.PHP_BINARY||'php',['-d','display_errors=1','-r',
  '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
  t.method,t.host,t.uri,target],{encoding:'utf8',timeout:7000,
  env:{...process.env,SIF_ENV:t.env,WEB_AUTHOR_DETAIL_READ_ONLY_ENABLED:t.flag}});
 if(r.error)throw r.error;
 assert.equal(r.status,0,'PHP exit');
 assert.equal(r.stderr.trim(),'','PHP warnings');
 assert.equal(r.stdout.trim(),t.want,t.host+t.uri);
}
console.log('WEB author DEV gate: 7 cases PASS (no DB)');
