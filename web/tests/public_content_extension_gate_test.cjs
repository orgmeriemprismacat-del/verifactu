#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname,'..');
const php = process.env.PHP_BINARY || 'php';
let count = 0;
for (const [page,uri,flag,response] of [
  ['pagina_cursos_nomes_edicions_estiu.php','/cursos-exclusius-estiu','WEB_SUMMER_CATALOG_READ_ONLY_ENABLED','WEB_SUMMER_CATALOG_NOT_READY'],
  ['pagina_cursos_escola_estiu.php','/cursos-estiu','WEB_SUMMER_CATALOG_READ_ONLY_ENABLED','WEB_SUMMER_CATALOG_NOT_READY'],
  ['pagina_sortejos.php','/sortejos','WEB_CONTESTS_READ_ONLY_ENABLED','WEB_CONTESTS_NOT_READY']
]) {
  const variants=[
    {env:'development',host:'web-dev.prisma.cat',value:'0',method:'GET',uri,want:response},
    {env:'preproduction',host:'web-pre.prisma.cat',value:'1',method:'GET',uri,want:response},
    {env:'production',host:'www.prisma.cat',value:'1',method:'GET',uri,want:response},
    {env:'development',host:'www.prisma.cat',value:'1',method:'GET',uri,want:response},
    {env:'development',host:'web-dev.prisma.cat',value:'1',method:'POST',uri,want:'METHOD_NOT_ALLOWED'},
    {env:'development',host:'web-dev.prisma.cat',value:'1',method:'GET',uri:uri+'?token=1',want:'PAGE_NOT_FOUND'},
    {env:'development',host:'web-dev.prisma.cat',value:'1',method:'GET',uri:uri+'/extra',want:'PAGE_NOT_FOUND'}
  ];
  for(const test of variants) {
    const run=spawnSync(php,['-d','display_errors=1','-r',
      '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
      test.method,test.host,test.uri,sourcePath(path.join(root,page))],{
        encoding:'utf8',timeout:7000,
        env:{...process.env,SIF_ENV:test.env,[flag]:test.value}
      });
    if(run.error) throw run.error;
    assert.equal(run.status,0,'PHP exit: '+page);
    assert.equal(run.stderr.trim(),'','PHP warnings: '+page);
    assert.equal(run.stdout.trim(),test.want,page+': '+test.uri);
    count++;
  }
}
console.log('Summer and contests DEV-only gates: '+count+' PASS (no DB)');
