'use strict';

// Source-only deployment boundary. No PHP, SQL, database or subscriber data.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const uncomment = sql => sql.replace(/--[^\n]*/g, '');
let checks = 0;
const check = (condition, message) => { assert.ok(condition, message); checks++; };

const preflight = uncomment(read('web/database/diagnostics/UC125_NEWSLETTER_SCHEMA_PREFLIGHT_READ_ONLY.sql'));
const candidateSource = read('web/database/schema-candidates/uc125_subscription_request_ledger_mysql8_candidate.sql');
const candidate = uncomment(candidateSource);
check(!/\b(?:ALTER|INSERT|UPDATE|DELETE|REPLACE|CREATE|DROP|TRUNCATE|CALL|EXECUTE|PREPARE|SET|USE)\b/i.test(preflight), 'preflight is read-only');
const preflightTables = [...preflight.matchAll(/\bFROM\s+([a-z_]+\.[a-z_]+)/gi)].map(match => match[1].toLowerCase());
check(preflightTables.length === 5 && preflightTables.every(table => table.startsWith('information_schema.')), 'preflight reads metadata only');
check(!/\bFROM\s+`?(?:subscriptors|mailing)`?\b/i.test(preflight), 'preflight never reads request/subscription rows');
check(['TABLE_TYPE', 'ENGINE', 'COLUMN_TYPE', 'IS_NULLABLE', 'COLUMN_DEFAULT', 'CHARACTER_MAXIMUM_LENGTH', 'EXTRA', 'NON_UNIQUE'].every(field => preflight.includes(field)), 'preflight exposes INSERT compatibility and uniqueness metadata');
check(/CANDIDATE \/ PROPOSED \/ NOT EXECUTED/.test(candidateSource) && /No checked-in DDL establishes/.test(candidateSource), 'inferred storage is explicitly a proposal');
check(/DATABASE\(\) IN \('web_dev','web_pre'\)/.test(candidate), 'candidate excludes production and unidentified databases');
check(/NOT EXISTS\s*\(\s*SELECT 1 FROM information_schema\.TABLES\s*WHERE TABLE_SCHEMA=DATABASE\(\) AND TABLE_NAME='subscriptors'\s*\)/.test(candidate), 'candidate refuses every existing ledger object');
check(/TABLE_NAME='mailing' AND TABLE_TYPE='BASE TABLE'/.test(candidate) && /CHARACTER_MAXIMUM_LENGTH>=100/.test(candidate), 'candidate requires compatible existing WEB mailing capacity');
const creates = [...candidate.matchAll(/CREATE TABLE `([^`]+)`/g)].map(match => match[1]);
check(creates.length === 1 && creates[0] === 'subscriptors', 'only the missing original request ledger can be created');
check(/`CORREU` VARCHAR\(100\) NOT NULL, `DATA` DATE NOT NULL\)/.test(candidate), 'candidate has only the two original request fields');
check(!/\b(?:ALTER|INSERT|UPDATE|DELETE|REPLACE|DROP|TRUNCATE|USE|GRANT)\b/i.test(candidate), 'candidate contains no baseline changes or subscriber DML');
check(!/\bUNIQUE\b|\bPRIMARY\s+KEY\b|\bTRIGGER\b|\bPROCEDURE\b/i.test(candidate), 'no inferred uniqueness, new identity or executable schema hooks');
check(/ELSE 'UC125_REQUEST_LEDGER_CANDIDATE_ABORTED_RUN_PREFLIGHT'/.test(candidate), 'unsupported schema is an invalid-SQL abort before DDL');

for (const [directory, suffix, expected] of [
  ['bootstrap', '_2026-10-10.sql', 80],
  ['schema-next', '_greenfield_2026-10-10.sql', 81],
  ['schema-candidates', '_separated_candidate_2026-10-11.sql', 66],
]) {
  for (const environment of ['dev', 'pre']) {
    const filename = `web/database/${directory}/web_${environment}${suffix}`;
    const sql = read(filename);
    const tables = [...sql.matchAll(/^CREATE TABLE `([^`]+)`/gm)].map(match => match[1]);
    check(tables.length === expected && tables.includes('mailing') && !tables.includes('subscriptors'), filename + ': historical baseline set retained');
    const mailing = sql.match(/CREATE TABLE `mailing` \(([\s\S]*?)\) ENGINE=([^;]+);/);
    check(mailing && /`mail` varchar\(100\)[^\n]*NOT NULL/i.test(mailing[1]), filename + ': known confirmation capacity is100');
    const mailingIndexes = [...sql.matchAll(/ALTER TABLE `mailing`\s+([\s\S]*?);/g)].map(match => match[1]).join('\n');
    check(/PRIMARY KEY \(`id`\)/.test(mailingIndexes) && /`id` int NOT NULL AUTO_INCREMENT/.test(mailingIndexes) && !/\bUNIQUE\b/.test(mailingIndexes), filename + ': no invented email uniqueness');
  }
}

console.log(JSON.stringify({scope: 'UC125_NEWSLETTER_SCHEMA_ASSETS_STATIC', checks, passed: true, sqlOrDatabaseOrSubscriberDataRead: false}));
