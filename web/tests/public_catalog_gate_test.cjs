#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname,'..');
const php = process.env.PHP_BINARY || 'php';
for (const [page,uri] of [
  ['pagina_cdd.php','/competencia-digital'],
  ['pagina_cursos_subvencionats.php','/cursos-subvencionats']
]) {
  const entry = sourcePath(path.join(root,page));
  for (const c of [
    {env:'development',host:'web-dev.prisma.cat',flag:'0',method:'GET',uri,result:'WEB_CATALOG_NOT_READY'},
    {env:'preproduction',host:'web-pre.prisma.cat',flag:'1',method:'GET',uri,result:'WEB_CATALOG_NOT_READY'},
    {env:'production',host:'www.prisma.cat',flag:'1',method:'GET',uri,result:'WEB_CATALOG_NOT_READY'},
    {env:'development',host:'www.prisma.cat',flag:'1',method:'GET',uri,result:'WEB_CATALOG_NOT_READY'},
    {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'POST',uri,result:'METHOD_NOT_ALLOWED'},
    {env:'development',host:'web-dev.prisma.cat',flag:'1',method:'GET',uri:uri+'?token=x',result:'PAGE_NOT_FOUND'}
  ]) {
    const a = spawnSync(php,['-d','display_errors=1','-r',
      '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
      c.method,c.host,c.uri,entry], {
        encoding:'utf8',timeout:7000,
        env:{...process.env,SIF_ENV:c.env,WEB_CATALOG_READ_ONLY_ENABLED:c.flag}
      });
    if(a.error) throw a.error;
    assert.equal(a.status,0,'PHP gate exit');
    assert.equal(a.stderr.trim(),'','PHP gate no warnings');
    assert.equal(a.stdout.trim(),c.result,page+' '+c.uri+' '+c.env);
  }
}
console.log('Public catalog gates PASS: 12 PHP executions, no DB/network');
