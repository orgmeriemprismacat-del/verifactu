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
assert.match(form, /Uc118GroupSummaryHtml::escape\(\$this->dadesGrup\[\$i\]\[\$j\]\)/);
assert.match(summary, /require_once __DIR__ \. '\/inc\/Uc118GroupSummaryHtml\.php'/);
assert.match(summary, /array_map\(\[Uc118GroupSummaryHtml::class, 'escape'\], \$this->dadesContacte\[0\]\)/);
assert.match(summary, /\$nomCursVisual/);
assert.match(summary, /Uc118GroupSummaryHtml::escape\(\$this->dadesGrup\[\$i\]\[\$j\]\)/);
assert.equal((summary.match(/\$contacteVisuals\[[^\]]+\]/g) || []).length, 11);
assert.doesNotMatch(summary, /\$this->dadesContacte\[0\]\[[^\]]+\]/);
assert.doesNotMatch(form, /"\.\$this->dadesGrup\[\$i\]\[\$j\]\."<\/td>/);
assert.doesNotMatch(summary, /"\.\$this->dadesGrup\[\$i\]\[\$j\]\."<\/td>/);
assert.ok(summary.indexOf('$this->groupQuotedSnapshotHash = $this->groupQuoteFingerprint();')
    < summary.indexOf("array_map([Uc118GroupSummaryHtml::class, 'escape']"));
assert.match(summary, /group_enrollment_csrf/);

console.log('UC118 HTML rendering structural contract: 14 PASS / 0 FAIL');
