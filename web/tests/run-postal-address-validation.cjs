const assert = require('node:assert/strict');
const validator = require('../public/js1619773569/prisma-postal-address.js');
const cases = require('./postal-address-cases.json');
for (const [country, postal, city, expected] of cases) {
    let actual;
    try { const result = validator.validate(country, postal, city); actual = [result.country, result.postal, result.city]; }
    catch (error) { actual = error.message; }
    assert.deepEqual(actual, expected);
}
assert.equal(validator.usesSpanishCatalog('ES', '08001'), true);
assert.equal(validator.usesSpanishCatalog('FR', '75001'), false);
console.log(cases.length + ' cases passed');
