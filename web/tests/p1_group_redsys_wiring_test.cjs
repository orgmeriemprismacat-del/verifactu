'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const root = path.resolve(__dirname, '..');
const page = fs.readFileSync(sourcePath(path.join(root, 'pagina_efectuar_pagament_grup_automatic.php')), 'utf8');
const group = fs.readFileSync(sourcePath(path.join(root, 'PagamentGrupAutomatic.php')), 'utf8');
const money = fs.readFileSync(sourcePath(path.join(root, 'inc/RedsysExactMoney.php')), 'utf8');

assert.match(page, /require_once __DIR__ \. '\/inc\/RedsysExactMoney\.php'/);
assert.match(page, /RedsysExactMoney::canonicalizeRequest\(/);
assert.match(page, /RedsysExactMoney::cents\(\$importPagare\)/);
assert.match(page, /GROUP_INTENT_CONTRACT_MISMATCH/);
assert.match(page, /DS_MERCHANT_AMOUNT",\$amount/);
assert.doesNotMatch(page, /\(float\)|number_format\(|\$importPagare\s*\*\s*100/);
assert.doesNotMatch(group, /throw new Exception\('',\s*x{2,4}\);/);
assert.match(money, /final class RedsysExactMoney/);
const dependencies = JSON.parse(fs.readFileSync(sourcePath(path.join(root, '../sif/config/pay-web-dependencies.json')), 'utf8'));
const deployment = JSON.parse(fs.readFileSync(sourcePath(path.join(root, '../sif/config/pay-domain-deployment.json')), 'utf8'));
assert.ok(dependencies.includes('inc/RedsysExactMoney.php'), 'missing PAY dependency');
assert.ok(deployment.webFiles.includes('inc/RedsysExactMoney.php'), 'missing DEV runtime file');
console.log('PASS group/pack exact-cent checkout wiring and legacy exception codes (static; no HTTP)');
