'use strict';
// UC-020d: actual browser preview arithmetic and source wiring in isolation.
// Not an HTTP request, DB read, authenticated promo, or tax/payment test.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');

const ui = read('web/js1619773569/mostrarInscripcions.min.js');
const preview = read('web/inc/PersonalPromotionPreview.php');
const endpoint = read('web/ajax/obtenirDadesPromo.php');
const price = read('web/inc/CourseRegistrationPriceGuard.php');
const coupon = read('web/inc/CourseRegistrationPromotionGuard.php');
let checks = 0;
function check(ok, label) { assert.ok(ok, label); checks++; }

function functionSource(source, name) {
  const start = source.indexOf('function ' + name + '(');
  assert.ok(start >= 0, 'Source function exists: ' + name);
  let level = 0;
  const begin = source.indexOf('{', start);
  for (let i = begin; i < source.length; i++) {
    if (source[i] === '{') level++;
    if (source[i] === '}' && --level === 0) return source.slice(start, i + 1);
    // Inline expression braces are absent from these two pure helpers.
  }
  throw new Error('Unclosed function: ' + name);
}
const pct = new Function(functionSource(ui, 'preuPromoPercentatgeCentims')
    + '; return preuPromoPercentatgeCentims;')();
const amount = new Function(functionSource(ui, 'preuPromoImportFixCentims')
    + '; return preuPromoImportFixCentims;')();
check(pct(100, 10) === 90, 'ACUM0 percent uses gross 100');
check(pct(80, 10) === 72, 'ACUM1 percent uses original temporal net 80');
check(pct(9.95, 10) === 8.95, 'percentage uses half-up rounding in cents');
check(amount(80, 5, false) === 75, 'ACUM1 amount discount of 5 EUR');
check(amount(80, 70, true) === 70, 'fixed final 70 does not raise net');
check((() => { try { amount(80, 90, true); return false; } catch { return true; } })(),
  'a fixed final price above previous net is refused');
check(ui.includes("if (dadesPromo.split('|')[10] === '1')")
  && ui.includes('calcularPreuAcumulableUC020d(dadesPromo, uc020RequestVersion)'),
  'ACUM1 is routed through existing authoritative discount preview');
check(ui.includes('ajax/calcularPreu.php')
  && ui.includes('if (!esCalculPreuVigentUC020(uc020RequestVersion)) return;'),
  'asynchronous price preview cannot overwrite a newer request');
check(ui.includes('previousType !== 15')
  && ui.includes('previousType >= 11 && previousType <= 99'),
  'unqualified discounts and TYPE15 cannot stack in preview');
check(ui.includes('aplicarPreuCodiPromocions(dadesPromo, previousNet, previousType)'),
  'selected previous net and type, not browser cached net, reach calculator');
check(ui.includes("var basis = preuCurs;")
  && ui.includes("if (acum === '1')")
  && ui.includes('basis = Number(netPrevi);'),
  'ACUM0 replaces base; ACUM1 uses selected previous net');
check(ui.includes("tipusPreuAplicat = acum === '1' ? tipusPrevi : 0;"),
  'ACUM1 retains original temporal type for fiscal snapshot matching');
check(preview.includes("getenv('WEB_COURSE_STACKED_PROMOTION_ENABLED') !== '1'")
  && preview.includes("getenv('WEB_COURSE_TEMPORAL_PROMOTION_ENABLED') !== '1'")
  && preview.includes("getenv('WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED') !== '1'"),
  'personal preview ACUM1 requires all three explicit WEB flags');
check(preview.includes('(string) $acum])')
  && preview.includes("'', $month, $scope"),
  'response slot 10 carries ACUM while slot 3 never exposes holder ID');
check(endpoint.includes('PersonalPromotionPreview::render(')
  && endpoint.includes("header('Cache-Control: no-store, private')"),
  'privacy-safe endpoint still has noncacheable request-specific preview');
check(price.includes('CourseTemporalPromotionEnrollment::selectedProof(')
  && coupon.includes('CourseTemporalStackedCheckoutPlan::quote('),
  'checkout independently verifies the original and code rule');
console.log('UC020dStackedBrowserPreview: ' + checks
  + ' pure/structural PASS; browser, HTTP, DB and checkout not executed');
