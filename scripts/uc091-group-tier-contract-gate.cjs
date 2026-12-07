#!/usr/bin/env node
'use strict';

// UC-091: conservative, read-only contract inventory. Never grants a deployment GO.
// Paths stay in canonical channels; original/ and codi-drive/ are never mutated.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');

const requirements = Object.freeze([
  {
    id: 'UC091-SOURCE-TIER',
    file: 'sif/src/Repository/LegacyGroupSnapshotRepository.php',
    all: ['descomptes_grup', 'ID_PREU', 'pricing'],
    reason: 'Missing authoritative tier/pricing snapshot on the SIF legacy reader'
  },
  {
    id: 'UC091-SOURCE-LINES',
    file: 'sif/src/Repository/LegacyGroupSnapshotRepository.php',
    all: ['IMPORT_BASE', 'DESC_IMPORT'],
    reason: 'Missing gross and discount provenance per enrollment'
  },
  {
    id: 'UC091-GROUP-FREEZE',
    file: 'sif/src/Service/RedsysGroupPaymentIntentService.php',
    all: ['pricing'],
    reason: 'Group intent producer does not explicitly freeze a tier snapshot'
  },
  {
    id: 'UC091-BANK-BOUNDARY',
    file: 'sif/src/Service/RedsysPaymentIntentService.php',
    all: ['GroupIntentSnapshotValidator', "sourceType === 'GRUP'"],
    reason: 'Pure group validator not wired to the authoritative bank-intent boundary'
  },
  {
    id: 'UC091-LINE-INVARIANT',
    file: 'sif/src/Service/LegacyGroupInvoicePayloadBuilder.php',
    any: ['baseCents - discountCents !== netCents', 'baseCents - discountCents !== totalCents'],
    reason: 'Missing explicit gross-minus-discount invariant for each frozen invoice line'
  },
  {
    id: 'UC091-WEB-TIER',
    file: 'web/DescompteGrup.php',
    all: ['descomptes_grup', 'NUM_ALUMN_MIN', 'NUM_ALUMN_MAX'],
    reason: 'The WEB producer no longer exposes the historical group-tier lookup'
  },
  {
    id: 'UC091-WEB-MONEY',
    file: 'web/DescompteGrup.php',
    none: ['floatval($this->preus[$i][2])'],
    reason: 'WEB registration still converts a unit tier price through float'
  }
]);

function inspect(load) {
  return requirements.map((rule) => {
    let source;
    try {
      source = load(rule.file);
      if (typeof source !== 'string' || source.length === 0) throw new Error('empty source');
    } catch (error) {
      return {id: rule.id, file: rule.file, status: 'FAIL', reason: 'Source unavailable: ' + error.message};
    }
    const allOk = (rule.all || []).every((term) => source.includes(term));
    const anyOk = !rule.any || rule.any.some((term) => source.includes(term));
    const noneOk = (rule.none || []).every((term) => !source.includes(term));
    return {id: rule.id, file: rule.file, status: allOk && anyOk && noneOk ? 'STATIC_MATCH' : 'FAIL', reason: rule.reason};
  });
}

function selfTest() {
  const byFile = {};
  for (const rule of requirements) {
    byFile[rule.file] = (byFile[rule.file] || '') + '\n' +
      (rule.all || []).join('\n') + '\n' + ((rule.any || [])[0] || '');
  }
  let checked = 0;
  const assert = (value, message) => {if (!value) throw new Error('Self-test: ' + message); ++checked;};
  const baseline = inspect((file) => byFile[file]);
  assert(baseline.every((r) => r.status === 'STATIC_MATCH'), 'complete synthetic markers');
  for (const rule of requirements) {
    const modified = {...byFile, [rule.file]: rule.none ? byFile[rule.file] + '\n' + rule.none[0] : 'synthetic-missing-dependency'};
    const row = inspect((file) => modified[file]).find((r) => r.id === rule.id);
    assert(row.status === 'FAIL', rule.id + ' must fail closed');
  }
  const empty = inspect(() => '');
  assert(empty.every((r) => r.status === 'FAIL'), 'empty source rejected');
  const missing = inspect(() => {throw new Error('fixture unavailable');});
  assert(missing.every((r) => r.status === 'FAIL'), 'missing files rejected');
  console.log(JSON.stringify({scope:'UC091_STATIC_GATE_SELF_TEST',passed:checked,failed:0,db:'NOT_EXECUTED',redsys:'NOT_EXECUTED'}));
}

if (require.main === module) {
  if (process.argv.includes('--self-test')) {
    try {selfTest();} catch (e) {console.error(e.message); process.exitCode = 1;}
  } else {
    const results = inspect((relative) => fs.readFileSync(path.join(root, relative), 'utf8'));
    const failures = results.filter((r) => r.status === 'FAIL');
    console.log(JSON.stringify({
      scope:'UC091_GROUP_TIER_CONTRACT',review:'STATIC_ONLY',decision:failures.length ? 'NO_GO' : 'MANUAL_REVIEW_REQUIRED',
      results,failures:failures.length,
      note:'STATIC_MATCH is never a functional, fiscal, bank, environment or deployment GO'
    },null,2));
    process.exitCode = failures.length ? 2 : 3;
  }
}

module.exports = {requirements, inspect, selfTest};
