'use strict';
// UC-020c documentation verification PROVENANCE, not a Mermaid renderer.
// The native Mermaid parse was executed locally on the source identified in
// evidence JSON. This test prevents edits silently retaining the old PASS.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const docPath = 'documentacio/04-casos-us/UC-020/uc-020c-uml-integrat-main-2026-10-17.md';
const evidencePath =
  'documentacio/05-proves-i-evidencies/UC-020/2026-10-18-uc020c-uml-parser-local.json';
const src = fs.readFileSync(path.join(root, docPath), 'utf8');
const evidence = JSON.parse(fs.readFileSync(path.join(root, evidencePath), 'utf8'));
let checks = 0;
const check = (condition, label) => { assert.ok(condition, label); checks++; };
const sha = crypto.createHash('sha1')
  .update('blob ' + Buffer.byteLength(src, 'utf8') + '\0')
  .update(src).digest('hex');
check(evidence.document === docPath && evidence.document_git_blob_sha === sha,
  'UML source matches reviewed Git blob exactly');
const blocks = [...src.matchAll(/^```(plantuml|mermaid)\s*\n([\s\S]*?)^```\s*$/gm)]
  .map((m, index) => ({ index: index + 1, language: m[1], source: m[2] }));
check(blocks.length === 11 && evidence.diagrams.length === 11,
  'all eleven UML blocks and proof entries exist');
const fingerprint = text => {
  let hash = 2166136261;
  for (const ch of text.trimEnd()) {
    hash = Math.imul(hash ^ ch.codePointAt(0), 16777619) >>> 0;
  }
  return hash.toString(16).padStart(8, '0');
};
for (const [i, block] of blocks.entries()) {
  const recorded = evidence.diagrams[i];
  check(recorded.index === block.index && recorded.language === block.language,
    'UML block #'+(i+1)+' ordinal and language');
  check(recorded.character_count === block.source.trimEnd().length &&
    recorded.fnv1a32_unicode === fingerprint(block.source),
    'UML block #'+(i+1)+' has exactly the reviewed contents');
}
const types = blocks.map(x => x.language);
check(types[0] === 'plantuml' &&
  types.filter(x=>x === 'mermaid').length === 10,
  'one formal PlantUML and ten exact Mermaid diagrams');
const plant = blocks[0].source;
const actors = [...plant.matchAll(/^actor "[^"]+" as (\w+)$/gm)].map(x=>x[1]);
const cases = [...plant.matchAll(/^\s*usecase "(?:[^"\\]|\\.)*" as (\w+)$/gm)]
  .map(x=>x[1]);
const edges = [...plant.matchAll(/^(\w+) (?:-->|\.\.>) (\w+)/gm)]
  .flatMap(x=>[x[1],x[2]]);
check(plant.trim().startsWith('@startuml') && plant.trim().endsWith('@enduml'),
  'PlantUML delimiters');
check(actors.length === 2 && cases.length === 8,
  'two actors and eight declared use cases');
check((plant.match(/^rectangle /gm)||[]).length === 2 &&
  (plant.match(/^\}$/gm)||[]).length === 2,
  'PlantUML container braces');
check(edges.length === 16 && edges.every(x=>[...actors,...cases].includes(x)),
  'all eight PlantUML associations reference a declared alias');
check((plant.match(/<<include>>/g)||[]).length === 4 &&
  (plant.match(/<<extend>>/g)||[]).length === 2,
  'include and extend semantics');
check(edges.includes('Buyer') && edges.includes('Pay'),
  'both external actors connected');
const results=evidence.outcomes;
check(results.mermaid_native_parser.passed === 10 &&
  results.mermaid_native_parser.total === 10 &&
  results.mermaid_native_parser.status === 'PASS',
  'native parser results are from ten reviewed diagrams');
check(results.plantuml_structural.passed === 7 &&
  results.plantuml_structural.total === 7,
  'PlantUML checks are structural, not native compilation');
check(results.mermaid_svg_render.status === 'NOT_EXECUTED' &&
  results.plantuml_native_render.status === 'NOT_EXECUTED',
  'proof must not falsely claim visual rendering');
check(results.environment_e2e.status === 'DEFERRED_BY_USER',
  'deployment and real environment tests remain independent');
console.log('UC020cUmlEvidence: '+checks+
  ' PASS (reviewed source provenance and structural consistency only)');
