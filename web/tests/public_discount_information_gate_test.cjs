#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '..');
let count = 0;
for (const [file, uri] of [
 ['pagina_descomptes.php','/descomptes'],
 ['pagina_descomptes_usoc.php','/descomptes-usoc']
]) {
 for (const t of [
   {env:'development',host:'web-dev.prisma.cat',flag:'0',method:'GET',uri,want:'WEB_DISCOUNT_INFO_NOT_READY'},
   {env:'preproduction',host:'web-pre.prisma.cat',flag:'1',method:'GET',uri,want:'WEB_DISCOUNT_INFO_NOT_READY'},
   {env:'production',host:'www.prisma.cat',flag:'1',method:'GET',uri,want:'WEB_DISCOUNT_INFO_NOT_READY'},
   {env:'development',host:'www.prisma.cat',flag:'1',method:'GET',uri,want:'WEB_DISCOUNT_INFO_NOT_READY'},
   {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'POST',uri,want:'METHOD_NOT_ALLOWED'},
   {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:uri+'?token=x',want:'WEB_DISCOUNT_PAGE_NOT_FOUND'},
   {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:uri+'/extra',want:'WEB_DISCOUNT_PAGE_NOT_FOUND'}
 ]) {
   const run = spawnSync(process.env.PHP_BINARY || 'php', ['-d','display_errors=1','-r',
      '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
      t.method,t.host,t.uri,sourcePath(path.join(root,file))],{
        encoding:'utf8',timeout:7000,
        env:{...process.env,SIF_ENV:t.env,WEB_DISCOUNT_INFO_ENABLED:t.flag}
   });
   if (run.error) throw run.error;
   assert.equal(run.status,0,'PHP exit '+file);
   assert.equal(run.stderr.trim(),'','PHP stderr '+file);
   assert.equal(run.stdout.trim(),t.want,file+' '+t.uri);
   count++;
 }
}
console.log('Discount DEV-only gates: '+count+' PASS (no DB)');
