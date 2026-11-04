'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC118/087 reconciled view boundary. Source contract, not HTTP validation.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'DescompteGrup.php')), 'utf8');
let checks = 0;
function check(value, message) { assert.ok(value, message); checks++; }
function block(start, end) {
  const a = source.indexOf(start), b = source.indexOf(end, a + start.length);
  check(a >= 0 && b > a, 'source block: ' + start);
  return source.slice(a, b);
}
const form = block('public function mostraFormulariDadesCursIGrup(', 'private function __buscarEdicions()');
const summary = block('public function mostraResumDades(', '\n\t/**\n\t* @brief Envia les dades');
const renderer = block('private function renderGroupParticipants()', 'public function mostraFormulariDadesCursIGrup(');
const contact = block('public function mostraFormulariDadesContacte(', 'public function afegirDadesAlumne(');
check(form.includes("require_once __DIR__ . '/inc/Uc118GroupSummaryHtml.php'"), 'form escape helper');
check(form.includes('Uc118GroupSummaryHtml::escape($this->obtenirNomCurs()->obtenirText())'), 'course title escaped');
check(form.includes('$this->renderGroupParticipants()'), 'form uses shared participant renderer');
check(summary.includes('$this->renderGroupParticipants()'), 'summary uses the same renderer');
check(renderer.includes('$column < 8'), 'exactly eight public columns; no academic metadata leakage');
check(renderer.includes("self::groupHtml($participant[$column] ?? '')"), 'every participant cell escaped');
check(source.includes("ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'"), 'safe UTF-8 HTML boundary');
check(contact.includes('static fn($value) => self::groupHtml($value)'), 'contact edit values escaped without mutating session');
check(summary.includes("array_map([Uc118GroupSummaryHtml::class, 'escape'], $this->dadesContacte[0])"), 'contact summary escaped');
check(summary.includes('$nomCursVisual'), 'escaped course summary');
check((summary.match(/\$contacteVisuals\[[^\]]+\]/g) || []).length === 11, 'all eleven contact displays use escaped locals');
check(!/\$this->dadesContacte\[0\]\[[^\]]+\]/.test(summary), 'no raw contact values rendered');
check(!/"\.\$this->dadesGrup\[\$i\]\[\$j\]\."<\/td>/.test(form + summary), 'no legacy raw participant loop');
check(summary.indexOf('$this->groupQuotedSnapshotHash = $this->groupQuoteFingerprint();') <
  summary.indexOf("array_map([Uc118GroupSummaryHtml::class, 'escape']"), 'display escaping does not change commercial hash');
check(summary.includes('group_enrollment_csrf'), 'CSRF preserved');
check(form.includes("groupParticipantCountMarker('staged')"), 'server participant count preserved');
console.log('UC118/087 HTML rendering source contract: ' + checks + ' PASS / 0 FAIL; not HTTP validation');
