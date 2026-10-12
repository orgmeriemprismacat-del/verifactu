#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const {audit} = require('./web_release_route_coverage.cjs');
const config = JSON.parse(fs.readFileSync(path.join(root, 'web/config/full-web-route-dispositions.json'), 'utf8'));
const deployment = JSON.parse(fs.readFileSync(path.join(root, 'sif/config/pay-domain-deployment.json'), 'utf8'));
const rules = fs.readFileSync(path.join(root, 'web/.htaccess'), 'utf8');
const fallback = fs.readFileSync(path.join(root, 'web/errors/404.html'), 'utf8');
const inventory = audit(root);
assert.equal(config.routes.length, 29, 'one disposition per historical missing route');
assert.equal(new Set(config.routes.map(r => r.file)).size, 29, 'no duplicates');
assert.deepEqual(config.routes.map(r => r.file).sort(), inventory.missingFromWeb.slice().sort(),
 'the inventory must be updated whenever routes are restored/removed');
assert.equal(config.routes.filter(r => r.sourceGitBlob).length, 27);
assert.equal(config.routes.filter(r => !r.sourceGitBlob).length, 2);
assert.equal(config.routes.filter(r => r.action === 'REPLACE_WITH_PAY_COMPAT_OR_EXPLICIT_RETIRE').length, 3);
assert.match(rules, /^ErrorDocument 404 \/errors\/404\.html$/mi);
assert.ok(deployment.webRuntimeFiles.includes('errors/404.html'), '404 asset packaged into WEB release');
assert.match(fallback, /<meta name="robots" content="noindex, nofollow, noarchive">/);
assert.doesNotMatch(fallback, /<script\b|<form\b|https?:\/\/|<\?php/i, '404 must be standalone inert markup');
assert.equal(config.deploymentAuthorized, false);
assert.equal(config.paymentActivationAuthorized, false);
console.log('WEB 29 route plan + independent 404 fallback: STATIC PASS (not runtime E2E)');
if (process.argv.includes('--require-full-web-ready')) process.exitCode = 1;
