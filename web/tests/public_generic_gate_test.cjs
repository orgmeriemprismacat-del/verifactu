#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const path = require('node:path');
const {spawnSync} = require('node:child_process');

const root = path.resolve(__dirname, '../..');
const php = process.env.PHP_BINARY || 'php';
const entry = sourcePath(path.join(root, 'web/pagina.php'));
const cases = [
  {name:'DEV flag off',env:'development',host:'web-dev.prisma.cat',enabled:'0',method:'GET',uri:'/qui-som',expected:'WEB_GENERIC_PAGE_NOT_READY'},
  {name:'PRE never enabled',env:'preproduction',host:'web-pre.prisma.cat',enabled:'1',method:'GET',uri:'/qui-som',expected:'WEB_GENERIC_PAGE_NOT_READY'},
  {name:'PROD never enabled',env:'production',host:'www.prisma.cat',enabled:'1',method:'GET',uri:'/qui-som',expected:'WEB_GENERIC_PAGE_NOT_READY'},
  {name:'wrong host denied',env:'development',host:'www.prisma.cat',enabled:'1',method:'GET',uri:'/qui-som',expected:'WEB_GENERIC_PAGE_NOT_READY'},
  {name:'POST denied',env:'development',host:'web-dev.prisma.cat',enabled:'0',method:'POST',uri:'/qui-som',expected:'METHOD_NOT_ALLOWED'},
  {name:'unlisted route denied',env:'development',host:'web-dev.prisma.cat',enabled:'1',method:'GET',uri:'/pay',expected:'PAGE_NOT_FOUND'},
  {name:'embedded app unavailable',env:'development',host:'web-dev.prisma.cat',enabled:'1',method:'GET',uri:'/app/reglets-cuisenaire',expected:'WEB_PAGE_DYNAMIC_DEPENDENCIES_NOT_READY'},
];
for (const item of cases) {
  const run = spawnSync(php, ['-d', 'display_errors=1', '-r',
    '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_HOST"]=$argv[2];' +
    '$_SERVER["REQUEST_URI"]=$argv[3];require $argv[4];',
    item.method, item.host, item.uri, entry], {
    cwd:root,encoding:'utf8',timeout:7000,env:{...process.env,
      SIF_ENV:item.env,WEB_GENERIC_PAGES_ENABLED:item.enabled,
      WEB_DB_NAME:'web_dev',WEB_DB_HOST:'127.0.0.1'},
  });
  if (run.error) throw run.error;
  assert.equal(run.status,0,item.name + ' process exit');
  assert.equal(run.stderr.trim(),'',item.name + ' no PHP warnings');
  assert.equal(run.stdout.trim(),item.expected,item.name + ' fails closed');
}
console.log('Generic WEB route gates: ' + cases.length + ' isolated PHP cases PASS (no DB/network)');
