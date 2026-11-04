#!/usr/bin/env node
'use strict';
// Static contract for WEB group display labels (not a DB, HTTP or checkout test).
// NUM_ALUMN_MIN is INCLUSIVE; open upper bound must be presented as >= MIN.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = f => fs.readFileSync(sourcePath(path.join(root, f)), 'utf8');
const source = read('web/app/DescompteGrup.php');
const guard = read('web/app/inc/Uc118GroupCurrentPriceGuard.php');

const initialStart = source.indexOf('public function __obtenirContingutInici(');
const initialEnd = source.indexOf('public function mostraCursos(', initialStart);
const step2Start = source.indexOf('public function mostraFormulariInscripcionsGrup(');
const step2End = source.indexOf('public function mostraFormulariDadesContacte(', step2Start);
assert.ok(initialStart >= 0 && initialEnd > initialStart);
assert.ok(step2Start >= 0 && step2End > step2Start);
const initial = source.slice(initialStart, initialEnd);
const step2 = source.slice(step2Start, step2End);

// '&ge;' renders as '≥' in HTML and includes the minimum participant.
// Never revive the historical '>MIN' convention: it contradicted the DB.
assert.ok(initial.includes('$trTrams .= "&ge; ".$numeroParticipants[$i][0];'),
  'general group information must render ≥ MIN for open-ended tiers');
assert.ok(step2.includes('$interval = $maxim === null ? "&ge; ".$minim : $minim."-".$maxim;'),
  'selected course must render ≥ MIN for open-ended tiers');
assert.ok(!initial.includes('$trTrams .= ">".$numeroParticipants[$i][0];'),
  'general group table must never render > MIN');
assert.ok(!step2.includes('$interval = $maxim === null ? ">".$minim'),
  'selected course table must never render > MIN');
assert.match(initial, /\$numeroParticipants\[\$i\]\[0\]\."-"\.\$numeroParticipants\[\$i\]\[1\]/,
  'bounded rows preserve the inclusive min-max presentation');
assert.match(step2, /\$minim\."-"\.\$maxim/,
  'bounded selected-course rows preserve the inclusive min-max presentation');
// The guard (not the label) remains authoritative and rejects tier overlaps.
assert.match(guard, /\$min <= \$tier\[1\]/);
assert.match(guard, /UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS/);
console.log('UC118 group open tier labels: static contract PASS; no PHP/HTTP/MySQL.');
