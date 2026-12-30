#!/usr/bin/env node
'use strict';
// Static-only checks: never connect to a DB or import production data.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../../../..');
const read = file => fs.readFileSync(path.join(root,file),'utf8');
const copier = read('sif/private/migration/copy_web_production_to_development.php');
const web = read('web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql');
const gestio = read('gestio/database/schema-candidates/gestio_dev_admin_historic_candidate_2026-10-11.sql');
const webDiag = read('web/database/diagnostics/2026_10_11_web_domain_split_66_postflight_readonly.sql');
const gestioDiag = read('gestio/database/diagnostics/2026_10_11_gestio_dev_14_tables_pre_postflight_readonly.sql');
const quick = read('sif/private/migration/2026_10_12_dev_pre_split_quick_preflight_readonly.sql');
const manifest = JSON.parse(read('sif/private/migration/web_prod_to_dev_tables_2026-10-11.json'));
const createTables = text => [...text.matchAll(/^CREATE TABLE `([^`]+)`/gm)].map(x=>x[1]);

assert.equal(createTables(web).length,66,'WEB target DDL must have 66 tables');
assert.equal(createTables(gestio).length,14,'GESTIO business target DDL must have 14 tables');
assert.equal((web.match(/\) ENGINE=InnoDB /g)||[]).length,66,'WEB all tables transactional');
assert.equal((gestio.match(/\) ENGINE=InnoDB /g)||[]).length,14,'GESTIO all tables transactional');
assert.equal((web.match(/REFERENCES `/g)||[]).length,0,'WEB target has no physical foreign-key dependency');
assert.equal((gestio.match(/REFERENCES `/g)||[]).length,0,'GESTIO target has no physical foreign-key dependency');

assert.match(copier,/function requireInnoDb\(PDO \$connection, string \$schema, string \$table, string \$errorCode\)/);
assert.match(copier,/SELECT ENGINE FROM information_schema\.TABLES/);
assert.match(copier,/requireInnoDb\(\$source, \$sourceSchema, \$from, 'SOURCE_ENGINE_NOT_TRANSACTIONAL'\)/);
assert.match(copier,/requireInnoDb\(\$db, \$destSchema, \$to, 'DESTINATION_ENGINE_NOT_TRANSACTIONAL'\)/);
assert.match(copier,/requireInnoDb\(\$web, 'web_dev', 'fact_rels', 'NEW_WEB_BRIDGE_ENGINE_NOT_TRANSACTIONAL'\)/);
assert.match(copier,/if \(\$targetCount !== 0\)/);
assert.match(copier,/function tableCopyShape\(PDO \$connection, string \$schema, string \$table\)/);
assert.match(copier,/COLUMN_TYPE_OR_NULLABILITY_DRIFT/);
assert.match(copier,/tableCopyShape\(\$source, \$sourceSchema, \$from\)/);
assert.match(copier,/tableCopyShape\(\$db, \$destSchema, \$to\)/);
assert.match(copier,/function enforceSafeCopySqlMode\(PDO \$connection\)/);
assert.match(copier,/STRICT_ALL_TABLES/);
assert.match(copier,/NO_AUTO_VALUE_ON_ZERO/);
assert.match(copier,/enforceSafeCopySqlMode\(\$web\)/);
assert.match(copier,/enforceSafeCopySqlMode\(\$gestio\)/);

assert.match(copier,/PRISMA_COPY_DEV_ISOLATED/);
assert.match(copier,/COPY_PROD_WEB_TO_DEV/);
assert.match(copier,/--privacy-approval=APPROVED|--privacy-approval=' \./);

assert.equal(manifest.target_schemas.web_dev.length,65,'65 WEB source tables copied');
assert.equal(manifest.target_schemas.gestio_dev.length,14,'14 GESTIO source tables copied');
assert.equal(manifest.staging.source_table,'facts_rels');
assert.equal(manifest.staging.target_table,'legacy_facts_rels_snapshot');
assert.deepEqual(manifest.created_only_target_tables.web_dev,['fact_rels']);
assert.equal(manifest.sif_dev.data_copy,false);

assert.equal((webDiag.match(/JSON_TABLE\(/g)||[]).length,3);
assert.equal((webDiag.match(/'\$\[\*\]' COLUMNS/g)||[]).length,3,
 'All three WEB JSON_TABLE lists require $[*] paths');
assert.match(gestioDiag,/"dates_cobraments","estat","factures"/);
assert.match(gestioDiag,/legacy_facts_rels_snapshot/);
assert.match(gestioDiag,/business_tables/);
assert.match(quick,/SIF DEV IS ALREADY INITIALIZED/);
const sql = quick.split(/\r?\n/).filter(l => !/^\s*--/.test(l)).join('\n');
assert.doesNotMatch(sql,/^\s*(?:INSERT|UPDATE|DELETE|DROP|TRUNCATE|REPLACE|ALTER|CREATE)\b/mi);

console.log('WEB/GESTIO DEV separation: STATIC PASS (InnoDB guards, 66+14 candidate tables, source mapping, read-only diagnostics; NO MySQL/FTP)');
