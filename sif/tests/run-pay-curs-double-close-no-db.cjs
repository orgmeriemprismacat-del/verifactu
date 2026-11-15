'use strict';
/**
 * UC-016 / UC-015: no-open-edition Curs constructor must not close a
 * mysqli statement twice. Source-only, no credentials, network or DB.
 *
 * node sif/tests/run-pay-curs-double-close-no-db.cjs
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {createHash} = require('node:crypto');

const root = path.resolve(__dirname, '../..');
const web = fs.readFileSync(path.join(root, 'web/app/Curs.php'), 'utf8');
const pay = fs.readFileSync(path.join(root, 'sif/private/checkout-release/Curs.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(
  path.join(root, 'sif/private/checkout-release/release-manifest.json'), 'utf8'
));
let passed = 0;
const check = (value, message) => { assert.ok(value, message); passed++; };

check(web === pay, 'canonical WEB/PAY private Curs sources match byte-for-byte');
const entries = manifest.files.filter(entry => entry.path === 'Curs.php');
check(entries.length === 1, 'one private release entry for Curs.php');
check(entries[0].sha256 === createHash('sha256').update(pay, 'utf8').digest('hex'),
  'private manifest checksum matches the real Curs source');

const constructor = web.slice(web.indexOf('public function __construct('),
  web.indexOf('/*********************************** FUNCIONS CONSULTAR ATRIBUTS'));
check(constructor.includes('if ( $stmtHoresPreu->num_rows > 0 )'),
  'primary edition lookup is still present');
const lastFallbackQuery = constructor.indexOf('DATAI+?>CURRENT_DATE');
const fallbackClosed = constructor.indexOf('$connexio->closeStmt();', lastFallbackQuery);
const editionDecision = constructor.indexOf('if ( $this->estat==1)', fallbackClosed);
check(lastFallbackQuery >= 0 && fallbackClosed > lastFallbackQuery
  && editionDecision > fallbackClosed,
  'fallback mysqli statement is closed once before course status branching');

const noOpenEdition = /else\s*\{\s*\$this->estat=0;\s*\/\/ The fallback statement was already closed above; do not close it twice\.\s*\}\s*\}\s*else\s*\{\s*\$this->estat=0;\s*\$connexio->closeStmt\(\);\s*\}/m;
check(noOpenEdition.test(constructor),
  'no-edition branch skips duplicate close but missing-course branch still closes');
const tail = constructor.slice(editionDecision, constructor.indexOf('$connexio->desconectarBD();', editionDecision));
check(!/\$this->estat=0;\s*\$connexio->closeStmt\(\);\s*\}\s*\}\s*else/.test(tail),
  'obsolete duplicate-close sequence is absent');
check(constructor.includes('$this->estat=0;'),
  'missing eligible edition still remains non-open, not implicitly payable');

console.log('PAY UC-016 Curs double-close: '+passed+' PASS / 0 FAIL (source-only; no DB/HTTP)');
