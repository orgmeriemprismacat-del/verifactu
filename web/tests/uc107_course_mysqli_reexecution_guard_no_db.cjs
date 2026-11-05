'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/ajax/enviarInscripcio.php'), 'utf8');

// Review the exact current CURS writer, not the archived original or PACK.
const preBegin = source.indexOf("$tipusParam = 'autentificacioInscripcioCopiaInscripcions';");
const preEnd = source.indexOf('$connexio->closeStmt();', preBegin);
const postBegin = source.indexOf("$uc107SqlStage = 'POSTCOMMIT_AUTH_SELECT';");
const postEnd = source.indexOf('$connexio->closeStmt();', postBegin);
assert.ok(preBegin > 0 && preEnd > preBegin && postBegin > preEnd && postEnd > postBegin);
const pre = source.slice(preBegin, preEnd);
const post = source.slice(postBegin, postEnd);

function ordered(text, fragments, label) {
    let index = 0;
    for (const fragment of fragments) {
        const next = text.indexOf(fragment, index);
        assert.ok(next >= index, label + ': missing/out of order ' + fragment);
        index = next + fragment.length;
    }
}
ordered(pre, [
    "$tipusParam = 'autentificacioInscripcioCopiaInscripcions';",
    '$stmt->execute();',
    '$stmt->store_result();',
    '$stmt->bind_result($valor);',
    '$stmt->fetch();',
    '$stmt->free_result();',
    "$tipusParam = 'autentificacioInscripcio';",
    '$stmt->execute();',
    '$stmt->store_result();',
    '$stmt->bind_result($valor);',
    '$stmt->fetch();'
], 'pre-commit SMTP');
ordered(post, [
    "$tipusParam = 'autentificacioInscripcio';",
    '$stmt->execute();',
    '$stmt->store_result();',
    '$stmt->bind_result($valor);',
    '$stmt->fetch();',
    "if ( $tipusDescompte == 4 ) {",
    '$stmt->free_result();',
    "$tipusParam = 'dadesMailFEUSOC';",
    '$stmt->execute();',
    '$stmt->store_result();',
    '$stmt->bind_result($valor);',
    '$stmt->fetch();'
], 'post-commit optional FEUSOC');
assert.ok(pre.includes('$usernameInsc = $autentificacioInscripcio[0]'));
assert.ok(pre.includes('$username = $autentificacioInscripcio[0]'));
assert.ok(post.includes('$mailFeusoc = $dadesMailFEUSOC[0]'));
assert.ok(source.includes('$uc107SqlStage = \'UC107_RECEIPT_COMPLETION\';'));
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
