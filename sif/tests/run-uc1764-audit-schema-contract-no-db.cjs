'use strict';

// UC-1764: contracte offline per la traça de denegacions + esquema. Sense BD ni SMTP.
// Executar: node sif/tests/run-uc1764-audit-schema-contract-no-db.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = (p) => fs.readFileSync(path.join(root, p), 'utf8');

const service = read('sif/src/Service/PaymentAccessOtpService.php');
const ddl = read('sif/database/migrations/2026_11_14_0001764_payment_access_otp.sql');
const diagnostic = read('sif/database/diagnostics/2026_11_16_uc1764_payment_access_schema_readonly.sql');
const dictionary = read('documentacio/05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md');
let passed = 0;
const check = (condition, label) => { assert.ok(condition, label); passed += 1; };

check(service.includes("'OTP_REQUEST_RATE_LIMITED'") && service.includes("'PAYMENT_OTP_RATE_LIMITED'"),
      'Audit de rate limit amb event fix');
check(/OTP_REQUEST_RATE_LIMITED[\s\S]{0,260}\$this->sif->commit\(\)[\s\S]{0,100}PAYMENT_OTP_RATE_LIMITED/.test(service),
      'L event de rate limit es confirma abans del throw/rollback');
check(service.includes("'OTP_CODE_REJECTED'") && service.includes("'OTP_ATTEMPTS_EXHAUSTED'"),
      'Auditoria de codis erronis i cinquè intent');
check(/OTP_CODE_REJECTED[\s\S]{0,430}OTP_ATTEMPTS_EXHAUSTED[\s\S]{0,450}\$this->sif->commit\(\)/.test(service),
      'Audit de verificació fallida dins la mateixa transacció que els intents');
check(service.includes("'OTP_CODE_EXPIRED'") && service.includes("STATUS='INVALIDATED'"),
      'Caducitat registrada i challenge invalidat');
check(service.includes("'OTP_SMTP_UNCERTAIN'") && service.includes('$uncertain->rowCount() === 1'),
      'SMTP incert només s audita si el challenge ha canviat a UNCERTAIN');
check(!/INSERT INTO payment_access_audit[\s\S]{0,240}\b(?:OTP_HASH|RECIPIENT_EMAIL_SNAPSHOT|SMTP_DESTINATION_EMAIL|PAYER_EMAIL)\b/.test(service),
      'Audit append-only sense valors de correu ni codi');

const tables = ['payment_access_contact', 'payment_access_challenge', 'payment_access_audit'];
let fields = [];
for (const t of tables) {
  const part = ddl.split('CREATE TABLE IF NOT EXISTS ' + t + ' (')[1]?.split(') ENGINE=')[0];
  check(typeof part === 'string', 'Migració CREATE de ' + t);
  const names = Array.from(part.matchAll(/^\s{4}([A-Z_][A-Z0-9_]*)\s+(?:CHAR|VARCHAR|BIGINT|TINYINT|DATETIME)\b/gm),
                           (m) => m[1]);
  fields.push(...names.map((name) => [t, name]));
}
check(fields.length === 46, '46 columnes de la migració versionada');
check(fields.every(([, name]) => dictionary.includes('`' + name + '`')),
      'Diccionari complet per als 46 camps');
check(fields.every(([t, name]) => diagnostic.includes("SELECT '" + t + "' AS table_name, '" + name + "' AS column_name")),
      'Diagnòstic SQL inclou tots els camps');
check(diagnostic.includes('SMTP_DESTINATION_EMAIL'), 'Preflight comprova destinació SMTP real');
check(diagnostic.includes('uq_payment_access_active_source') && diagnostic.includes('NOT_UNIQUE'),
      'Preflight valida que el contacte ACTIVE sigui realment unic');
check((diagnostic.match(/ AS constraint_name/g) || []).length === 9,
      'Preflight verifica les 9 restriccions CHECK del DDL');

const sql = diagnostic.split('\n').filter((line) => !line.trimStart().startsWith('--')).join('\n');
check(!/\b(?:INSERT|UPDATE|DELETE|ALTER|DROP|CREATE|TRUNCATE|REPLACE|GRANT|REVOKE)\b/i.test(sql),
      'Preflight només consultes SQL de lectura');
check(service.includes('SIF_PAYMENT_ACCESS_OTP_SECRET') && service.includes('UC014_COURSE_CHECKOUT_HMAC_SECRET'),
      'Secrets OTP i HMAC checkout separats');
console.log('UC1764 AUDIT + SCHEMA STATIC: ' + passed + ' PASS / 0 FAIL (no DB)');
