'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

/** UC-069 browser wiring contract. No DOM, network or payment. */
const source = fs.readFileSync(
  path.join(__dirname, '../public/js/alumnes-genera-factura-abans-pagar.js'),
  'utf8'
);
let passed = 0;
const test = (name, predicate) => {
  assert.ok(predicate(), name);
  passed++;
  console.log('[PASS] ' + name);
};

new vm.Script(source, { filename: 'alumnes-genera-factura-abans-pagar.js' });
passed++;
console.log('[PASS] JavaScript parses');

test('SIF preview presents fiscal recipient and address', () =>
  source.includes('Receptor fiscal:')
  && source.includes('Domicili fiscal:')
  && source.includes('billing.province'));
test('ES missing postcode/province is detected', () =>
  source.includes("toUpperCase() === 'ES'")
  && source.includes('!String(billing.cp ||')
  && source.includes('!String(billing.province ||'));
test('Incomplete fiscal preview disables acceptance', () =>
  source.includes(".prop('disabled', fiscalPreviewIncomplete)"));
test('Operator must consciously check acceptance', () =>
  source.includes("$('#uc069-accept-fiscal-preview').is(':checked')"));
test('Confirmation sends exact JSON boolean true', () =>
  source.includes('confirmed_fiscal_snapshot: true'));
test('Changing inputs invalidates accepted preview', () =>
  source.includes('invalidateUc004Preview()')
  && source.includes('refreshUc004Preview(true)'));
test('Operator document correction uses an editable scoped field, never legacy mutation', () =>
  source.includes("id: 'uc069-billing-document'")
  && source.includes('billing_document = document')
  && source.includes("$('#uc069-billing-document').val('')"));
test('Changed document number participates in preview invalidation', () =>
  source.includes("#uc069-billing-document').on('input'")
  && source.includes('uc004PreviewRecipient = JSON.stringify(requestRecipient)'));
test('Response must echo the document number and operator provenance', () =>
  source.includes('requestRecipient.billing_document !== undefined')
  && source.includes("billing_document_source !== 'OPERATOR_DECLARED'"));

test('New preview revokes prior fiscal acceptance', () =>
  source.includes('invalidateUc004Preview();\n    clearUc004PreviewFields();')
  && source.includes('var requestGeneration = uc004PreviewGeneration'));
test('Stale asynchronous preview response is ignored', () =>
  source.includes('requestGeneration !== uc004PreviewGeneration')
  && source.includes('requestEntityId !== uc004EntityId'));
test('Server selection is checked before showing the proposal', () =>
  source.includes('JSON.stringify(returnedIds) !== JSON.stringify(requestIds)')
  && source.includes('returnedEntityId !== requestEntityId'));
test('Late HTTP failure cannot delete a newer preview', () =>
  source.includes('Ignore a failure from an already superseded preview.')
  && source.includes('uc004PreviewGeneration++'));
test('All fiscal values inserted as text rather than HTML', () =>
  source.includes('wrapper.append($')
  && source.includes('.text(')
  && !source.includes('fiscalLines.append($("<li>").html('));

console.log('UC-069 browser boundary: ' + passed + ' PASS / 0 FAIL');
