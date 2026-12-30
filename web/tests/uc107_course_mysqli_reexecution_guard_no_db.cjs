'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/ajax/enviarInscripcio.php'), 'utf8');

// Read the current centralized MailConfig path, not the superseded raw
// params re-execution. Check both WEB and PAY's separately deployed mirror.
const sources = [source, fs.readFileSync(path.join(__dirname,
    '../../sif/private/checkout-release/ajax/enviarInscripcio.php'), 'utf8')];
for (const writer of sources) {
    const preBegin = writer.indexOf('$readEnrollmentMail = static function');
    const preEnd = writer.indexOf("$uc107SqlStage = 'UC107_START_RECEIPT';", preBegin);
    const pre = writer.slice(preBegin, preEnd);
    assert.ok(preBegin > 0 && preEnd > preBegin);
    assert.match(pre, /MailConfig::requireParameterProfile/);
    assert.match(pre, /\$stmt->store_result\(\)/);
    assert.match(pre, /finally \{ \$connexio->closeStmt\(\); \}/);
    assert.ok(pre.includes("$readEnrollmentMail('autentificacioInscripcioCopiaInscripcionsFormacio')"));
    assert.ok(pre.includes("$readEnrollmentMail('autentificacioInscripcio')"));
    const feusoc = pre.slice(pre.indexOf("$feusocParam = 'dadesMailFEUSOC'"));
    assert.match(feusoc, /\$feusocStmt->store_result\(\)/);
    assert.match(feusoc, /\$feusocStmt->num_rows !== 1/);
    assert.match(feusoc, /\$feusocStmt->fetch\(\) !== true/);
    assert.match(feusoc, /finally \{ \$connexio->closeStmt\(\); \}/);
    const commit = writer.indexOf('$connexio->commitTransaction();');
    const postEnd = writer.indexOf("$uc107SqlStage = 'POSTCOMMIT_SMTP_STUDENT';", commit);
    assert.ok(commit > preEnd && postEnd > commit);
    const post = writer.slice(commit, postEnd);
    assert.ok(post.includes('$mailFeusoc = $dadesMailFEUSOC[0]'));
    assert.doesNotMatch(post, /\$stmt->(?:fetch|free_result)\(/);
    assert.doesNotMatch(post, /dadesMailFEUSOC'/);
    for (const table of ['mailing', 'poblacions_validar']) {
        const insert = post.indexOf('INSERT INTO ' + table);
        assert.ok(insert >= 0);
        const tail = post.slice(insert, post.indexOf('$connexio->closeStmt();', insert));
        assert.match(tail, /if \(!\$stmt->execute\(\)\)/);
        assert.doesNotMatch(tail, /->fetch\(/);
    }
    const lastAuxClose = post.lastIndexOf('$connexio->closeStmt();');
    assert.ok(lastAuxClose < post.indexOf('$mailFeusoc ='));
}
assert.ok(source.includes("$uc107SqlStage = 'UC107_RECEIPT_COMPLETION';"));
// A silent legacy include must not force 200 before the catch sets 409.
assert.match(source, /^<\?php\n\/\/ Keep HTTP status mutable[\s\S]*?ob_start\(static function \(string \$body\): string \{ return trim\(\$body\); \}\);\nrequire_once /);
assert.ok(source.indexOf('ob_start(static function') < source.indexOf("header('Cache-Control: no-store, private')"));
assert.ok(source.indexOf('ob_start(static function') < source.indexOf("include PrismaWebLayout::path('MailSMTPFile.php')"));
assert.ok(source.includes('$connexio->commitTransaction();'));
assert.ok(source.includes('UC107_SQL_FAILURE stage='));

// Model why an unbuffered SELECT with unfinished results needs draining.
// This model does not connect to MySQL or prove the production errno.
class PendingSelect {
    constructor() { this.pending = false; }
    execute() {
        if (this.pending) throw new Error('Commands out of sync');
        this.pending = true;
    }
    store_result() { this.pending = false; }
    free_result() { this.pending = false; }
}
const before = new PendingSelect();
before.execute();
assert.throws(() => before.execute(), /out of sync/);
const after = new PendingSelect();
after.execute();
after.store_result();
after.free_result();
assert.doesNotThrow(() => after.execute());
after.store_result();
assert.equal(after.pending, false);
console.log('UC107 CURS mysqli result lifecycle: contract/model PASS (no MySQL/HTTP/SMTP)');
