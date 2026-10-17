'use strict';
// PENDENT FINAL. Pure read-only source contract; no CLI operator execution,
// no database access, no DDL and absolutely no --commit-abort invocation.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const src = fs.readFileSync(
    path.join(__dirname,'../scripts/reconcile-uc107-receipt.php'), 'utf8'
);
let checks = 0;
const has = (label, value) => { assert.ok(src.includes(value), label); ++checks; };
const order = (label, ...values) => {
    let last = -1;
    for (const item of values) {
        const at = src.indexOf(item, last + 1);
        assert.ok(at > last, label + ': ' + item);
        last = at;
    }
    ++checks;
};
has('CLI only', "PHP_SAPI !== 'cli'");
has('explicit --read-only / --commit-abort mutually exclusive', "($commit && isset($options['read-only']))");
has('DEV/PRE only', "['development'=>'web_dev','preproduction'=>'web_pre']");
has('no persistent MySQL operator session', "str_starts_with($config['host'], 'p:')");
has('invalid persistent session denied', "UC107_OPERATOR_PERSISTENT_CONNECTION_FORBIDDEN");
has('named academic mutex acquisition', '$store->acquire($lock, 0)');
has('under lock, exact receipt, no raw bearer, and channel',
    'SELECT ACADEMIC_KEY,CHANNEL,PAYLOAD_HASH,STATUS,IDPAG,ID_INSC,(RETURN_TOKEN IS NULL) AS TOKEN_ABSENT');
has('locked receipt has same academic key', 'hash_equals($lock, $lockedAcademic)');
has('only tentative receipt states', "$status === 'STARTED'");
has('reserved state must have valid IDPAG', "$status === 'ID_RESERVED' && $idpagValid");
has('no ID_INSC on operator abort', '$id === null');
has('token absence required before abort', '(int)$tokenAbsent === 1');
has('no raw bearer bound into PHP', '$stmt->bind_result($lockedAcademic,$channel,$payloadHash,$status,$idpag,$id,$tokenAbsent)');
has('recognized academic product channel required', "in_array($channel, ['CURS','USOC','TALLER','PACK','GRUP'], true)");
has('receipt fingerprint must be valid', "preg_match('/^[a-f0-9]{64}$/D', $payloadHash)");
has('abort UPDATE also guards unchanged academic key and IDPAG', 'AND ACADEMIC_KEY=? AND IDPAG <=> ?');
has('abort uses null-safe original locked payment id', "$stmt->bind_param('ssss',$resolution,$hash,$lock,$idpag)");
has('only zero original IDPAG enrollment count', '(int)$count === 0');
has('probe sibling receipt under same academic lock', 'r.ACADEMIC_KEY=? AND r.REQUEST_HASH<>?');
has('sibling receipt linked to actual original IDPAG', 'JOIN inscripcions i ON i.IDPAG=r.IDPAG');
has('sibling active status 0', "i.`INSC CURS`='0'");
has('sibling active status 1', "i.`INSC CURS`='1'");
has('no sibling active enrollment before abort', '$eligible = $eligible && (int)$otherActive === 0');
has('aggregate-only response includes sibling evidence', "'enrollment_present'=>(int)$count>0 || (int)$otherActive>0");
has('actor and reason attestation remains mandatory', "if (!$eligible || $actor === '' || $reason === ''");
has('UPDATE requires no bearer', 'AND RETURN_TOKEN IS NULL');
has('same academic mutex rechecked before COMMIT', '$store->assertOwned($lock);');
has('no PII/token in operator response', "'eligible_for_operator_abort'=>$eligible");
order('academic lock / transaction / row lock / checks / optional mutation',
    '$store->acquire($lock, 0)',
    '$db->begin_transaction()',
    'FROM uc107_enrollment_receipt WHERE REQUEST_HASH=? FOR UPDATE',
    'hash_equals($lock, $lockedAcademic)',
    'JOIN inscripcions i ON i.IDPAG=r.IDPAG',
    'if ($commit)',
    "SET STATUS='RECONCILED_ABORTED'");
assert.doesNotMatch(src,/\b(?:file_put_contents|curl_exec|sendMail|issueInvoice|registerPayment)\s*\(/i);
++checks;
console.log('UC107 CLI operator guard: '+checks+
    ' structural checks PASS (no PHP/Node native or DB execution)');
