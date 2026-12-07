const {sourcePath} = require('./support/source-tree.cjs');
const fs = require('fs');
const path = require('path');
const assert = require('assert');

const root = path.resolve(__dirname, '..');
const differentiated = fs.readFileSync(sourcePath(path.join(root, 'ajax/enviarInscripcioAfiliat.php')), 'utf8');
const normal = fs.readFileSync(sourcePath(path.join(root, 'ajax/enviarInscripcio.php')), 'utf8');
const migration = fs.readFileSync(sourcePath(path.join(root, 'database/migrations/2026_10_15_usoc_payment_model.sql')), 'utf8');

assert.match(differentiated, /\$entitatBD\s*=\s*'USOC'/);
assert.match(differentiated, /\$usocPaymentModel\s*=\s*'ENTITY_FINANCING'/);
assert.match(differentiated, /ENTITAT,\s*USOC_PAYMENT_MODEL/);
assert.match(normal, /\$usocPaymentModel\s*=\s*\$tipusDescompte\s*==\s*4\s*\?\s*'AFFILIATE_DISCOUNT'\s*:\s*null/);
assert.match(normal, /USOC_PAYMENT_MODEL/);
assert.doesNotMatch(normal, /\$entitatBD\s*=\s*'USOC'/);
assert.match(migration, /ADD COLUMN USOC_PAYMENT_MODEL VARCHAR\(32\) NULL AFTER ENTITAT/);
assert.match(migration, /AFFILIATE_DISCOUNT/);
assert.match(migration, /ENTITY_FINANCING/);

console.log('PASS WEB USOC payment-model boundary');
