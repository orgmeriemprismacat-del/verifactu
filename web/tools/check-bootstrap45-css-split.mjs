#!/usr/bin/env node
/**
 * Prerequisit: Node.js >= 18. Zero dependències npm.
 * Comprova el CSS de Bootstrap 4 oficial, la traçabilitat i l'extracció
 * dels canvis de PrisMa. NO substitueix la comparació visual al navegador.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const here = dirname(fileURLToPath(import.meta.url));
const base = join(here, '../public/css1619773569');
const read = name => readFileSync(join(base, name), 'utf8');
const gitBlob = value => {
  const bytes = Buffer.from(value, 'utf8');
  return createHash('sha1').update(Buffer.from('blob ' + bytes.length + '\0')).update(bytes).digest('hex');
};

const official = read('vendor/bootstrap-4.5.0.min.css');
const legacy = read('bootstrap4-prisma-legacy.min.css');
const own = read('prisma-estructura.css');
const patches = read('prisma-bootstrap-4.5-overrides.css');
const stable = read('estructura.min.css');
const preview = read('estructura-bootstrap45-preview.css');

assert.equal(gitBlob(official), '7d2a868f578fb6f9d8febb6b2d3f3ff84a1b1086', 'Bootstrap oficial ha estat modificat!');
assert.equal(gitBlob(legacy), 'cd90e2a984bbc3bab27f3e33a9845ee68ec77e02', 'El CSS històric no coincideix amb la base auditada');
assert.equal(gitBlob(own), 'e04e0d335cdd6fb6ba2cc3a88faccd871d8e48c0', 'El bloc d’estructura s’ha modificat: actualitzar baseline i provar');
assert.match(official, /Bootstrap v4\.5\.0/);
assert.equal(legacy.length, 108490);
assert.equal(own.length, 7075);
assert.match(stable, /@import url\(bootstrap4-prisma-legacy\.min\.css\?ver=1\.0\);/);
assert.match(stable, /@import url\(prisma-estructura\.css\?ver=1\.0\);/);
assert.match(preview, /@import url\(vendor\/bootstrap-4\.5\.0\.min\.css\?ver=4\.5\.0\);/);
assert.match(preview, /@import url\(prisma-bootstrap-4\.5-overrides\.css\?ver=1\.0\);/);
assert.match(preview, /@import url\(prisma-estructura\.css\?ver=1\.0\);/);
assert.ok(!stable.includes('vendor/bootstrap-4.5.0'), 'El CSS experimental no es pot activar per defecte');

const splitSelector = s => {
  const out = []; let start = 0, par = 0, bracket = 0, quote = '';
  for (let i = 0; i < s.length; i++) {
    const c = s[i];
    if (quote) { if (c === quote && s[i - 1] !== '\\') quote = ''; continue; }
    if (c === '"' || c === "'") { quote = c; continue; }
    if (c === '(') par++;
    else if (c === ')') par--;
    else if (c === '[') bracket++;
    else if (c === ']') bracket--;
    else if (c === ',' && !par && !bracket) { out.push(s.slice(start, i).trim()); start = i + 1; }
  }
  out.push(s.slice(start).trim());
  return out;
};
const nextDelimiter = (s, start) => {
  let quote = '', par = 0, bracket = 0;
  for (let i = start; i < s.length; i++) {
    const c = s[i];
    if (quote) { if (c === quote && s[i - 1] !== '\\') quote = ''; continue; }
    if (c === '"' || c === "'") { quote = c; continue; }
    if (c === '(') par++;
    else if (c === ')') par--;
    else if (c === '[') bracket++;
    else if (c === ']') bracket--;
    if (!par && !bracket && '{};'.includes(c)) return i;
  }
  return s.length;
};
const braceEnd = (s, start) => {
  let depth = 1, quote = '';
  for (let i = start + 1; i < s.length; i++) {
    const c = s[i];
    if (quote) { if (c === quote && s[i - 1] !== '\\') quote = ''; continue; }
    if (c === '"' || c === "'") { quote = c; continue; }
    if (c === '{') depth++;
    else if (c === '}' && --depth === 0) return i;
  }
  throw new Error('CSS amb claus no equilibrades: ' + start);
};
const normalize = s => s
  .replace(/\[\s*([\w-]+)\s*=\s*"([^"]+)"\s*\]/g, '[$1=$2]')
  .replace(/\[\s*([\w-]+)\s*=\s*'([^']+)'\s*\]/g, '[$1=$2]')
  .replace(/\s*([>+~])\s*/g, '$1').replace(/\s+/g, ' ').trim();

function cssMap(source) {
  const css = source.replace(/\/\*[\s\S]*?\*\//g, '');
  const result = new Map();
  const rec = (body, parents = []) => {
    let i = 0;
    while (i < body.length) {
      while (i < body.length && /\s/.test(body[i])) i++;
      if (i >= body.length) break;
      const j = nextDelimiter(body, i);
      if (body[j] === ';') { i = j + 1; continue; }
      if (body[j] !== '{') break;
      const title = body.slice(i, j).trim();
      const close = braceEnd(body, j);
      const inner = body.slice(j + 1, close);
      if (/^@(media|supports|container)\s/.test(title)) rec(inner, [...parents, title]);
      else if (!title.startsWith('@')) {
        for (const selector of splitSelector(title)) {
          const key = parents.join('~') + '|' + normalize(selector);
          if (!result.has(key)) result.set(key, new Map());
          for (const part of inner.split(';')) {
            const n = part.indexOf(':');
            if (n > 0) result.get(key).set(part.slice(0, n).trim(), part.slice(n + 1).trim());
          }
        }
      }
      i = close + 1;
    }
  };
  rec(css);
  return result;
}
const a = cssMap(legacy);
const b = cssMap(official);
const c = cssMap(patches);
let checked = 0, missing = [];
for (const [key, props] of a) {
  const upstream = b.get(key);
  const override = c.get(key);
  for (const [property, value] of props) {
    if (!upstream || upstream.get(property) !== value) {
      checked++;
      if (!override || override.get(property) !== value) {
        missing.push(key + ' {' + property + ':' + value + '}');
      }
    }
  }
}
assert.deepEqual(missing, [], 'Hi ha diferències de PrisMa que no es preserven als overrides');
const vars = read('variables.min.css');
assert.match(vars, /--prisma-color-primary:#496BAA/);
assert.match(vars, /--text-blue-link:var\(--prisma-color-primary\)/);
console.log(JSON.stringify({status:'PASS',official:'4.5.0',historicalOverridesVerified:checked,legacySelectors:a.size,officialSelectors:b.size,overrideSelectors:c.size,visualParity:'PENDING'}, null, 2));
