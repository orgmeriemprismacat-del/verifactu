'use strict';
// Source-only regression: no MySQL connection, no triggers installed here.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const base = fs.readFileSync(path.join(root,
    'web/database/migrations/2026_10_16_course_enrollment_temporal_snapshot.sql'), 'utf8');
const ddl = fs.readFileSync(path.join(root,
    'web/database/migrations/2026_10_17_course_enrollment_temporal_immutability.sql'), 'utf8');
const diagnostics = fs.readFileSync(path.join(root,
    'web/database/diagnostics/2026_10_17_uc020c_type15_precedence_readonly.sql'), 'utf8');
let checks = 0;
const verify = (value, label) => { assert.ok(value, label); checks++; };
verify(base.includes('PRIMARY KEY (ID_INSC)'), 'one immutable record per enrollment');
verify(base.includes('RULE_FINGERPRINT CHAR(64)'), 'commercial fingerprint column');
for (const [event, name, failure] of [
    ['UPDATE', 'trg_uc020c_temporal_no_update', 'IMMUTABLE_UPDATE'],
    ['DELETE', 'trg_uc020c_temporal_no_delete', 'IMMUTABLE_DELETE'],
]) {
    const begin = ddl.indexOf('CREATE TRIGGER ' + name);
    const end = ddl.indexOf(';', begin);
    const triggerBody = begin < 0 || end < 0 ? '' : ddl.slice(begin, end);
    verify(triggerBody.includes('BEFORE ' + event + ' ON course_enrollment_temporal_snapshot')
        && triggerBody.includes("SIGNAL SQLSTATE '45000'")
        && triggerBody.includes('UC020C_TEMPORAL_SNAPSHOT_' + failure),
        'write-once trigger: ' + event);
}
verify(!ddl.includes('DROP TRIGGER'), 'never auto-replace trigger');
verify(ddl.includes('information_schema.TRIGGERS'), 'DBA postflight provided');
verify(ddl.includes('SELECT/INSERT') && ddl.includes('never UPDATE/DELETE/ALTER/TRIGGER/DROP'),
    'separate minimum privilege review documented');
verify(ddl.includes('TRUNCATE and DROP TABLE') && ddl.includes('do NOT fire DELETE'),
    'DBA warned of DDL bypass against row triggers');
verify(ddl.includes('metadata is DBA-only') && ddl.includes('MUST NOT receive'),
    'runtime must not receive privilege to inspect triggers');
verify(diagnostics.includes('FROM descomptes'), 'type-15 review reads only catalogue');
verify(!/^\s*(?:UPDATE|DELETE|INSERT|ALTER)\s+/im.test(diagnostics),
    'type-15 preflight contains no write statements');
console.log('UC-020c immutable WEB DDL contracts: ' + checks + ' PASS (static, no DB)');
