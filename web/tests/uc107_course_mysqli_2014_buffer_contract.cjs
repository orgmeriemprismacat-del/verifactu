'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const writer = fs.readFileSync(path.join(__dirname, '../public/ajax/enviarInscripcio.php'), 'utf8');
const mutex = fs.readFileSync(path.join(__dirname, '../app/inc/Uc107MysqliEnrollmentMutexStore.php'), 'utf8');

// Existing PACK / GRUP / other writers must retain default (= unmodified) behavior.
assert.match(mutex, /private bool \$bufferCourseProofs = false/);
assert.match(writer, /new Uc107MysqliEnrollmentMutexStore\(\$connexio->connexio, \$uc087Student, \[\], true\)/);
assert.match(mutex, /if \(\$this->bufferCourseProofs && !\$statement->store_result\(\)\)/);
assert.match(mutex, /UC107_COURSE_PROOF_BUFFER_FAILED/);
assert.equal((mutex.match(/\$this->bufferCourseProof\(\$stmt\);/g) || []).length, 5);

for (const item of [
    ['$titol, $tipusCursServidor', 'COURSE_INFO_RESULT_BUFFER_FAILED'],
    ['$keyEncr', 'COURSE_ENCRYPTION_KEY_RESULT_BUFFER_FAILED'],
    ['$idCursServidor, $datai', 'COURSE_DATES_RESULT_BUFFER_FAILED'],
    ['$titolReal', 'COURSE_PREVIOUS_TITLE_RESULT_BUFFER_FAILED']
]) {
    const read = writer.indexOf('bind_result(' + item[0]);
    assert.ok(read !== -1, 'missing ' + item[0]);
    const before = writer.slice(Math.max(0, read - 150), read);
    assert.ok(before.includes('store_result()') && before.includes(item[1]),
        'SELECT not explicitly buffered: ' + item[0]);
}

const insert = writer.indexOf('INSERT INTO inscripcions (');
const afterInsert = writer.slice(insert, writer.indexOf("$uc107SqlStage = 'POST_INSERT_SNAPSHOTS'", insert));
assert.match(afterInsert, /\$stmt->execute\(\)/);
assert.doesNotMatch(afterInsert, /\$stmt->fetch\(\)/);
assert.match(afterInsert, /\$connexio->closeStmt\(\)/);

// No modifications to fiscal, charging, pricing or idempotence rules.
assert.match(writer, /\$uc107Scope->assertOwned\(\)/);
assert.match(writer, /\$uc107Attempt->complete\(\(int\) \$idPag/);
assert.match(writer, /\$connexio->commitTransaction\(\)/);
assert.match(writer, /UC107_SQL_FAILURE stage=/);

class SimulatedMysqlndLink {
    constructor() { this.busy = false; }
    select() { if (this.busy) throw Error('2014 Commands out of sync'); this.busy = true; }
    buffer() { this.busy = false; }
    insert() { if (this.busy) throw Error('2014 Commands out of sync'); return true; }
}
const buggy = new SimulatedMysqlndLink();
buggy.select();
assert.throws(() => buggy.insert(), /2014/);
const fixed = new SimulatedMysqlndLink();
fixed.select();
fixed.buffer();
assert.equal(fixed.insert(), true);

console.log('UC107 CURS mysqli 2014 source contract PASS (no DB / HTTP / SMTP)');
