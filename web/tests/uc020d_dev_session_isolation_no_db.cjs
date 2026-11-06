'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const writer = fs.readFileSync(path.join(root, 'public/ajax/enviarInscripcio.php'), 'utf8');
const guard = fs.readFileSync(path.join(root, 'app/inc/CourseRegistrationPromotionGuard.php'), 'utf8');

const connectedAt = writer.indexOf('$connexio->connectarBD();');
const isolationAt = writer.indexOf('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
const academicLockAt = writer.indexOf('$uc107Scope = Uc107EnrollmentWriteScope::acquire(');
const txAt = writer.indexOf('$connexio->beginTransaction();');

assert(connectedAt >= 0 && isolationAt > connectedAt, 'session setup follows connection');
assert(academicLockAt > isolationAt && txAt > isolationAt,
    'session setup precedes academic lock, receipt and business transaction');
assert.match(writer, /\(\$promocioAplicada !== '' \|\| \$promocioATrobadaplicada !== ''\)/,
    'only a submitted coupon triggers isolation setup');
assert.match(writer, /getenv\('SIF_ENV'\) === 'development'[\s\S]{0,100}\$connexio->nomBD === 'web_dev'/,
    'session setup is restricted to genuine development DB context');
assert(!/SET GLOBAL TRANSACTION ISOLATION LEVEL/i.test(writer),
    'never modify the server-global database isolation');
assert.match(guard, /\['REPEATABLE-READ', 'SERIALIZABLE'\]/,
    'promotion guard retains required strong isolation');
assert.match(guard, /COURSE_PROMOTION_REQUIRES_INNODB/,
    'promotion guard retains transactional-table check');
assert.match(writer, /PROMOTION_SESSION_ISOLATION_SETUP_FAILED[\s\S]{0,250}http_response_code\(503\)/,
    'isolation setup failure remains a safe HTTP 503');
console.log('UC020d DEV coupon isolation: 8/8 static checks PASS (no DB, HTTP or MySQL test).');
