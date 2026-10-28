'use strict';

/**
 * Read-only repository model inventory (NO database access, NO SQL execution).
 * Usage:
 *   node scripts/migration/build_model_schema_matrix.cjs --output-dir=/private/reports
 *   node scripts/migration/build_model_schema_matrix.cjs --summary
 *
 * Matrix is model-as-coded only. Every physical column, index, constraint,
 * charset and DEFAULT remains UNVERIFIED until the information_schema
 * exports are checked. Does not infer data completeness from DDL presence.
 */
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const ROOT = path.resolve(__dirname, '../..');
const BTC = String.fromCharCode(96);
const ROOTS = Object.freeze([
  {db: 'sif_dev', base: null, migrationDir: 'sif/database/migrations'},
  {db: 'web_dev', base: 'web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql',
    migrationDir: 'web/database/migrations'},
  {db: 'gestio_dev', base: 'gestio/database/schema-candidates/gestio_dev_admin_historic_candidate_2026-10-11.sql',
    migrationDir: 'gestio/database/migrations'}
]);
const FINANCIAL = /factura|fiscal|aeat|payment|redsys|credit|refund|fund|balance|invoice|receipt|charge|rectifica|sequence|chain|reconciliation/i;

function withoutComments(text) {
  // Replace comments without deleting strings or changing offsets.
  let out = '', quoted = null, mode = null;
  for (let i = 0; i < text.length; i++) {
    const c = text[i], n = text[i + 1];
    if (mode === 'line') {
      if (c === '\n') { out += c; mode = null; } else out += ' ';
      continue;
    }
    if (mode === 'block') {
      if (c === '*' && n === '/') { out += '  '; i++; mode = null; }
      else out += c === '\n' ? '\n' : ' ';
      continue;
    }
    if (quoted) {
      out += c;
      if (c === '\\' && n) { out += n; i++; }
      else if (c === quoted && n === quoted) { out += n; i++; }
      else if (c === quoted) quoted = null;
      continue;
    }
    if (c === "'" || c === '"' || c === BTC) { quoted = c; out += c; continue; }
    if (c === '/' && n === '*') { mode = 'block'; out += '  '; i++; continue; }
    if ((c === '-' && n === '-' && (!n || /\s/.test(text[i + 2] || ' '))) || c === '#') {
      mode = 'line'; out += c === '#' ? ' ' : '  '; if (c === '-') i++;
      continue;
    }
    out += c;
  }
  return out;
}
function untilBalanced(text, index) {
  if (text[index] !== '(') return null;
  let depth = 0, quoted = null;
  for (let i = index; i < text.length; i++) {
    const c = text[i], n = text[i + 1];
    if (quoted) {
      if (c === '\\' && n) { i++; continue; }
      if (c === quoted && n === quoted) { i++; continue; }
      if (c === quoted) quoted = null;
      continue;
    }
    if (c === "'" || c === '"' || c === BTC) { quoted = c; continue; }
    if (c === '(') depth++;
    if (c === ')' && --depth === 0) return {body: text.slice(index + 1, i), next: i + 1};
    if (c !== ')') depth += 0; // leave count unchanged on other tokens
  }
  return null;
}
function splitTopLevel(text, delimiter) {
  let out = [], start = 0, depth = 0, quoted = null;
  for (let i = 0; i < text.length; i++) {
    const c = text[i], n = text[i + 1];
    if (quoted) {
      if (c === '\\' && n) { i++; continue; }
      if (c === quoted && n === quoted) { i++; continue; }
      if (c === quoted) quoted = null;
      continue;
    }
    if (c === "'" || c === '"' || c === BTC) { quoted = c; continue; }
    if (c === '(') depth++;
    else if (c === ')') depth--;
    else if (c === delimiter && depth === 0) {
      out.push(text.slice(start, i)); start = i + 1;
    }
  }
  out.push(text.slice(start));
  return out;
}
function columnFromPiece(piece) {
  piece = piece.trim();
  if (/^(?:PRIMARY|KEY|INDEX|UNIQUE|FOREIGN|CONSTRAINT|CHECK|FULLTEXT|SPATIAL|PARTITION)\b/i.test(piece)) return null;
  const identifier = /^(\x60([^\x60]+)\x60|([A-Za-z_][\w$]*))\s+([\s\S]+)$/.exec(piece);
  if (!identifier) return null;
  const def = identifier[4].trim();
  const typeMatch = /^([A-Za-z_]+(?:\s*\([^)]*\))?(?:\s+UNSIGNED)?)/i.exec(def);
  if (!typeMatch) return null;
  const defaultMatch = /\bDEFAULT\s+(NULL|CURRENT_TIMESTAMP(?:\(\d*\))?|'(?:''|[^'])*'|[-+]?\d+(?:\.\d+)?|[A-Z_]+)/i.exec(def);
  const nullable = /\bNOT\s+NULL\b/i.test(def) || /\bPRIMARY\s+KEY\b/i.test(def)
    ? 'NO' : 'INFERRED_NULLABLE_RECHECK';
  return {
    column: identifier[2] || identifier[3],
    sql_type: typeMatch[1].replace(/\s+/g, ' '),
    nullable, default: defaultMatch ? defaultMatch[1] : 'NOT_DECLARED',
    charset: (/\bCHARACTER\s+SET\s+(\w+)/i.exec(def) || [])[1] || '',
    collation: (/\bCOLLATE\s+(\w+)/i.exec(def) || [])[1] || '',
    primary_or_unique: 'UNKNOWN',
    foreign_key: 'UNKNOWN'
  };
}
function extractKeyNames(piece) {
  const p = /\(([^)]+)\)/.exec(piece);
  if (!p) return [];
  return splitTopLevel(p[1], ',').map(s => s.trim().replace(/^\x60|\x60$/g, '').split('(')[0].trim()).filter(Boolean);
}
function ensureTable(model, table, firstDdl) {
  if (!model.has(table)) model.set(table, {first_ddl: firstDdl, fields: new Map(), unique: new Set(), fk: new Set(), duplicate_creates: []});
  return model.get(table);
}
function recordKeyPieces(entry, pieces) {
  for (const p of pieces) {
    if (/^(?:PRIMARY\s+KEY|UNIQUE\b)/i.test(p.trim())) extractKeyNames(p).forEach(k => entry.unique.add(k));
    if (/FOREIGN\s+KEY\s*\(/i.test(p)) {
      const m = /FOREIGN\s+KEY\s*\(([^)]+)\)/i.exec(p);
      if (m) splitTopLevel(m[1], ',').map(s => s.trim().replace(/^\x60|\x60$/g, '')).forEach(k => entry.fk.add(k));
    }
  }
}
function parseDdl(model, relPath, content, diagnostics) {
  const text = withoutComments(content);
  if (/\bSET\s+@ddl\b/i.test(text) || /\bPREPARE\s+\w+\s+FROM\b/i.test(text))
    diagnostics.push('DYNAMIC_SQL_MANUAL_REVIEW:' + relPath);
  // Literal SQL constructed inside strings is only a code-model candidate.
  // It can appear in the ALTER regex but is never proof of physical DDL.
  let m;
  const create = /\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:\x60?\w+\x60?\s*\.\s*)?\x60?([A-Za-z_]\w*)\x60?\s*\(/ig;
  while ((m = create.exec(text)) !== null) {
    const opening = text.indexOf('(', m.index);
    const block = untilBalanced(text, opening);
    if (!block) { diagnostics.push('UNBALANCED_CREATE:' + relPath + ':' + m[1]); continue; }
    if (model.has(m[1])) {
      model.get(m[1]).duplicate_creates.push(relPath);
      diagnostics.push('DUPLICATE_CREATE_REVIEW:' + m[1] + ':' + relPath);
    } else {
      const entry = ensureTable(model, m[1], relPath);
      const pieces = splitTopLevel(block.body, ',');
      for (const piece of pieces) {
        const col = columnFromPiece(piece);
        if (col) entry.fields.set(col.column, {...col, first_ddl: relPath, latest_ddl: relPath});
      }
      recordKeyPieces(entry, pieces);
    }
    create.lastIndex = block.next;
  }
  const alter = /\bALTER\s+TABLE\s+(?:IF\s+EXISTS\s+)?(?:\x60?\w+\x60?\s*\.\s*)?\x60?([A-Za-z_]\w*)\x60?\s+([\s\S]*?);/ig;
  while ((m = alter.exec(text)) !== null) {
    const entry = ensureTable(model, m[1], 'ALTER_WITHOUT_CREATE:' + relPath);
    const parts = splitTopLevel(m[2], ',');
    for (const part of parts) {
      const add = /^\s*ADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?([\s\S]*)/i.exec(part);
      const modify = /^\s*MODIFY\s+(?:COLUMN\s+)?([\s\S]*)/i.exec(part);
      const change = /^\s*CHANGE\s+(?:COLUMN\s+)?(?:\x60[^\x60]+\x60|\w+)\s+([\s\S]*)/i.exec(part);
      const body = add?.[1] || modify?.[1] || change?.[1];
      if (body) {
        const col = columnFromPiece(body);
        if (col) {
          const previous = entry.fields.get(col.column);
          entry.fields.set(col.column, {
            ...col, first_ddl: previous?.first_ddl || relPath, latest_ddl: relPath
          });
          continue;
        }
      }
      recordKeyPieces(entry, [part.replace(/^\s*ADD\s+/i, '').trim()]);
      if (/^\s*(?:DROP|RENAME)\b/i.test(part)) diagnostics.push('ALTER_NON_ADDITIVE_REVIEW:' + relPath + ':' + m[1]);
    }
  }
}
function walkPHP(relDir, files) {
  const base = path.join(ROOT, relDir);
  if (!fs.existsSync(base)) return;
  for (const item of fs.readdirSync(base, {withFileTypes: true})) {
    if (item.isSymbolicLink() || ['vendor','node_modules','.git','original','codi-drive','tests'].includes(item.name)) continue;
    const full = path.join(base, item.name), rel = path.relative(ROOT, full).replace(/\\/g,'/');
    if (item.isDirectory()) walkPHP(rel, files);
    else if (item.isFile() && (item.name.endsWith('.php') || item.name.endsWith('.sql'))) files.push(rel);
  }
}
function consumers(model, scopes) {
  const files = [];
  scopes.forEach(scope => walkPHP(scope, files));
  const names = [...model.keys()].sort((a,b) => b.length-a.length);
  if (!names.length) return new Map();
  const escape = s => s.replace(/[.*+?^$|()[\]{}\\]/g, '\\$&');
  const rx = new RegExp('(^|[^A-Za-z_0-9])(' + names.map(escape).join('|') + ')(?=$|[^A-Za-z_0-9])','gi');
  const byLower = new Map(names.map(n => [n.toLowerCase(),n]));
  const hits = new Map();
  for (const rel of files) {
    const st = fs.statSync(path.join(ROOT,rel));
    if (st.size > 3000000) continue;
    const body = fs.readFileSync(path.join(ROOT,rel),'utf8');
    rx.lastIndex = 0;
    const found = new Set(); let hit;
    while ((hit = rx.exec(body))) found.add(byLower.get(hit[2].toLowerCase()));
    for (const key of found) { if (!hits.has(key)) hits.set(key,[]);hits.get(key).push(rel); }
  }
  return hits;
}
function backfillClass(db, table) {
  if (db === 'sif_dev' && table === 'historical_invoice_legacy_coverage')
    return 'GUARDED_UC011_CLAIMS_AFTER_SNAPSHOT_WITH_SOURCE_PROOF';
  if (db === 'web_dev' && table === 'idpag_sequence')
    return 'GUARDED_MONOTONE_POSTCOPY_RECONCILIATION';
  if (db === 'web_dev' && table === 'fact_rels')
    return 'RUNTIME_SIF_TO_WEB_BRIDGE_NOT_HISTORICAL_BACKFILL';
  if (FINANCIAL.test(table)) return 'NO_AUTOMATIC_FISCAL_OR_MONEY_BACKFILL';
  return 'REVIEW_SOURCE_EVIDENCE_NO_SYNTHETIC_SNAPSHOTS';
}
function csv(rows) {
  return rows.map(row => row.map(cell => {
    const s = String(cell ?? '');
    return /[",;\r\n]/.test(s) ? '"' + s.replace(/"/g,'""') + '"' : s;
  }).join(',')).join('\n') + '\n';
}
function run(outDir) {
  const matrices = [], summary = {code_only: true, database_inspected: false, scopes:[], warnings:[]};
  for (const scope of ROOTS) {
    const files = [];
    if (scope.base) files.push(scope.base);
    const fullDir = path.join(ROOT, scope.migrationDir);
    const migrations = fs.readdirSync(fullDir).filter(x => x.endsWith('.sql')).sort();
    files.push(...migrations.map(name => scope.migrationDir + '/' + name));
    const model = new Map(), diagnostics = [];
    for (const rel of files) parseDdl(model,rel,fs.readFileSync(path.join(ROOT,rel),'utf8'),diagnostics);
    const hitMap = consumers(model, scope.db === 'sif_dev'
      ? ['sif/src','sif/scripts'] : scope.db === 'web_dev'
        ? ['web'] : ['gestio']);
    const fields = [], metadata = [];
    for (const [table,entry] of [...model.entries()].sort((a,b)=>a[0].localeCompare(b[0]))) {
      const hits = hitMap.get(table) || [];
      const candidate = hits.slice(0,12).join('; ');
      metadata.push([scope.db,table,entry.fields.size,entry.first_ddl,backfillClass(scope.db,table),hits.length,candidate,
        entry.duplicate_creates.join('; '),'NOT_VERIFIED_PHYSICALLY']);
      for (const [name,c] of entry.fields) {
        fields.push([scope.db,table,name,c.sql_type,c.nullable,c.default,c.charset,c.collation,
          entry.unique.has(name)?'YES_IN_DDL':'CHECK_COMPOSITE_INDEX',
          entry.fk.has(name)?'YES_IN_DDL':'CHECK_FK_METADATA',
          c.first_ddl,c.latest_ddl,candidate,
          '13OCT_SNAPSHOT_POPULATED_NOT_FIELD_PROOF',
          'PHYSICAL_INFORMATION_SCHEMA_DIFF_REQUIRED',
          backfillClass(scope.db,table),
          FINANCIAL.test(table)?'HIGH':'REVIEW',
          'UNVERIFIED_PHYSICAL_SCHEMA']);
      }
    }
    summary.scopes.push({
      destination:scope.db, migration_files:migrations.length, model_tables:model.size,
      model_fields:fields.length, diagnostics_count:diagnostics.length,
      diagnostics:diagnostics.slice(0,100)
    });
    summary.warnings.push(...diagnostics.slice(0,100).map(d => scope.db + ':' + d));
    matrices.push({db:scope.db,fields,metadata});
  }
  if (outDir) {
    const out = path.resolve(outDir);
    if (out === ROOT || out.startsWith(ROOT + path.sep))
      throw new Error('OUTPUT_MUST_BE_OUTSIDE_GIT_REPOSITORY');
    fs.mkdirSync(out, {recursive:true});
    const fieldHeaders = ['dest_db','table_name','column_name','model_type','model_nullability',
      'model_default','explicit_charset','explicit_collation','unique_or_pk_hint',
      'foreign_key_hint','first_ddl_file','latest_ddl_file','php_sql_textual_consumers_not_proof',
      'initial_snapshot_status','schema_delta_action','backfill_class','collision_risk','physical_status'];
    const tableHeaders = ['dest_db','table_name','model_fields','first_ddl_file',
      'data_backfill_policy','consumer_hint_count','consumer_hint_paths',
      'repeated_create_caveats','physical_status'];
    for (const item of matrices) {
      const name = item.db.replace('_dev','');
      fs.writeFileSync(path.join(out,name + '_model_fields.csv'),csv([fieldHeaders,...item.fields]),{flag:'wx'});
      fs.writeFileSync(path.join(out,name + '_model_tables.csv'),csv([tableHeaders,...item.metadata]),{flag:'wx'});
    }
    fs.writeFileSync(path.join(out,'model_summary.json'),JSON.stringify(summary,null,2)+'\n',{flag:'wx'});
  }
  return summary;
}
if (require.main === module) {
  const args = process.argv.slice(2), outputs = args.filter(a => a.startsWith('--output-dir='));
  if (args.length > 1 || (args.length && outputs.length !== 1 && args[0] !== '--summary'))
    throw new Error('Usage: build_model_schema_matrix.cjs [--summary|--output-dir=/private/path]');
  console.log(JSON.stringify(run(outputs[0]?.slice('--output-dir='.length)),null,2));
}
module.exports = {withoutComments,untilBalanced,splitTopLevel,columnFromPiece,parseDdl,run};
