'use strict';
const assert = require('node:assert/strict');
const { evaluate, REQUIRED_SIF, REQUIRED_PAY } = require('../scripts/check-uc015-pack-release.cjs');
let checks = 0;
function equal(actual, expected) { assert.deepEqual(actual, expected); checks++; }
function yes(value) { assert.ok(value); checks++; }
yes(REQUIRED_SIF.includes('src/Service/PackReturnFiscalProjectionPolicy.php'));
const withoutProjection = evaluate({ sifFiles: REQUIRED_SIF.filter(
  p => p !== 'src/Service/PackReturnFiscalProjectionPolicy.php') }, [...REQUIRED_PAY]);
equal(withoutProjection.ready, false);
equal(withoutProjection.missingSif, ['src/Service/PackReturnFiscalProjectionPolicy.php']);
const complete = evaluate({ sifFiles: [...REQUIRED_SIF] }, [...REQUIRED_PAY]);
equal(complete.ready, true);
equal(complete.status, 'MANIFEST_COMPLETE');
equal(complete.missingSif, []);
equal(complete.missingPay, []);
const missing = evaluate({ sifFiles: [REQUIRED_SIF[0]] }, [REQUIRED_PAY[0]]);
equal(missing.ready, false);
equal(missing.missingSif, REQUIRED_SIF.slice(1));
equal(missing.missingPay, REQUIRED_PAY.slice(1));
yes(!missing.note.includes('authorizes fiscal activation or deployment') === false);
const duplicates = evaluate({ sifFiles: [...REQUIRED_SIF, REQUIRED_SIF[0]] }, [...REQUIRED_PAY]);
equal(duplicates.ready, false);
equal(duplicates.duplicatesSif, true);
const duplicatePay = evaluate({ sifFiles: [...REQUIRED_SIF] }, [...REQUIRED_PAY, REQUIRED_PAY[0]]);
equal(duplicatePay.ready, false);
equal(duplicatePay.duplicatesPay, true);
equal(evaluate({}, []).status, 'INVALID_MANIFEST');
equal(evaluate({ sifFiles: [] }, null).ready, false);
equal(evaluate({ sifFiles: [null] }, []).status, 'INVALID_MANIFEST');
console.log(`UC015 PACK release preflight (pure): ${checks}/${checks} PASS`);
