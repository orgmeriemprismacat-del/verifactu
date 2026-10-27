'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '..', 'DescompteGrup.php'), 'utf8');
const formStart = source.indexOf('public function mostraFormulariDadesCursIGrup(');
const formEnd = source.indexOf('private function __buscarEdicions()', formStart);
const summaryStart = source.indexOf('public function mostraResumDades(');
const summaryEnd = source.indexOf('\n\t/**\n\t* @brief Envia les dades', summaryStart);
assert.ok(formStart >= 0 && formEnd > formStart && summaryStart >= 0 && summaryEnd > summaryStart);
const form = source.slice(formStart, formEnd);
const summary = source.slice(summaryStart, summaryEnd);

assert.match(form, /require_once __DIR__ \. '\/inc\/Uc118GroupSummaryHtml\.php'/);
assert.match(form, /Uc118GroupSummaryHtml::escape\(\$this->obtenirNomCurs\(\)->obtenirText\(\)\)/);
assert.match(form, /\$this->renderGroupParticipants\(\)/);
assert.match(summary, /require_once __DIR__ \. '\/inc\/Uc118GroupSummaryHtml\.php'/);
assert.match(summary, /array_map\(\[Uc118GroupSummaryHtml::class, 'escape'\], \$this->dadesContacte\[0\]\)/);
assert.match(summary, /\$nomCursVisual/);
assert.match(summary, /\$this->renderGroupParticipants\(\)/);
assert.equal((summary.match(/\$contacteVisuals\[[^\]]+\]/g) || []).length, 11);
assert.doesNotMatch(summary, /\$this->dadesContacte\[0\]\[[^\]]+\]/);
assert.doesNotMatch(form, /"\.\$this->dadesGrup\[\$i\]\[\$j\]\."<\/td>/);
assert.doesNotMatch(summary, /"\.\$this->dadesGrup\[\$i\]\[\$j\]\."<\/td>/);
assert.ok(summary.indexOf('$this->groupQuotedSnapshotHash = $this->groupQuoteFingerprint();')
    < summary.indexOf("array_map([Uc118GroupSummaryHtml::class, 'escape']"));
assert.match(summary, /group_enrollment_csrf/);
// The UC-016 main renderer owns the shared, fixed-width participant table.
// UC-118 still escapes all other commercial/contact output; no hidden typed
// identity fields may become table columns when a group member is extended.
const rendererStart = source.indexOf('private function renderGroupParticipants(');
assert.ok(rendererStart > 0);
const renderer = source.slice(rendererStart);
// Both canonical main variants retain exactly eight public columns, and
// neither allows document type/issuer or other internal metadata to leak.
// The newer renderer uses a bounded foreach with an explicit empty fallback.
const oldEight = /\$j < 8/.test(renderer)
  && /self::groupHtml\(\$this->dadesGrup\[\$i\]\[\$j\]\)/.test(renderer);
const currentEight = /\$column < 8/.test(renderer)
  && /self::groupHtml\(\$participant\[\$column\] \?\? ''\)/.test(renderer);
assert.ok(oldEight || currentEight, 'UC016 fixed eight-column escaped group renderer');
assert.match(source, /ENT_QUOTES \| ENT_SUBSTITUTE/);
assert.doesNotMatch(form, /count\(\$this->dadesGrup\[\$i\]\)-3/);
assert.doesNotMatch(summary, /count\(\$this->dadesGrup\[\$i\]\)-3/);


console.log('UC118 HTML rendering structural contract: 19 PASS / 0 FAIL');
