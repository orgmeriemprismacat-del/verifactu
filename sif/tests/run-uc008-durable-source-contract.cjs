'use strict';

// UC-008 DEV-only prototype: static contract gate, no DB/HTTP/flags.
// Designed to fail when a required fail-closed path is removed.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '..');
const source = p => fs.readFileSync(path.join(root,p), 'utf8');
const ledger = source('src/Service/IncidentCommandPreparation.php');
const errorGuard = source('src/Http/IncidentDurableRequestGuard.php');
const errorTests = source('tests/run-uc008-durable-error-guard-no-db.php');
const endpoint = source('public/sif/incidencies/actions.php');
const page = source('public/sif/incidencies/index.php');
const app = source('public/sif/incidencies/app.js');
const tests = source('tests/run-uc008-durable-prepare-no-db.php');
const browserTests = source('tests/run-uc008-durable-browser-contract.cjs');
const inspection = source('database/diagnostics/2026_10_21_uc008_durable_prepare_schema_readonly.sql');
const statements = inspection.split('\n').filter(line => !line.trim().startsWith('--'))
    .join('\n').split(';').map(line => line.trim()).filter(Boolean);
const decision = fs.readFileSync(path.join(root,'../00-control/01-governanca/DEC-UC008-DURABLE-PREPSUBMIT-PENDENT-2026-10-21.md'),'utf8');
const checks = [
    ['explicit flag is disabled unless exact 1', ledger.includes("getenv('SIF_UC008_DURABLE_PREPARE_ENABLED') === '1'")],
    ['only development and dev allowed', ledger.includes("['dev', 'development']")],
    ['DEV flag alone cannot authorize a production PDO connection', ledger.includes("hash_equals('sif_dev', $schema)") && ledger.includes("$db->query('SELECT DATABASE()')")],
    ['all three ledger entrypoints check effective database schema', (ledger.match(/\$this->assertDevelopmentDatabase\(\$db\);/g)||[]).length === 3],
    ['negative misrouted schema tests are present', tests.includes('non-DEV schema blocks preparation before persistence') && tests.includes('non-DEV schema blocks status before opening a transaction') && tests.includes('non-DEV schema blocks mutation even with an earlier valid prepared row')],
    ['management roles checked server side', ledger.includes('array_intersect($actual, $allowed)')],
    ['exact case and byte identity compared', ledger.includes('hash_equals($expected, $row[$field])')],
    ['prepared command hash includes original JSON', ledger.includes("hash('sha256', $serialized)")],
    ['command never stored as JSON payload in SQL', !ledger.includes('INSERT INTO sif_incident_command_prepare (COMMAND_JSON')],
    ['unique conflicts are not converted into new commands', ledger.includes("SifException::conflict('Another command requires reconciliation')")],
    ['INSERT cannot acknowledge a failed or zero-row PDO write',
        ledger.includes('if ($stmt === false || $stmt->execute($params) !== true || $stmt->rowCount() !== 1)')
        && tests.includes('prepare rejects nonthrowing INSERT failure without acknowledgement')
        && tests.includes('prepare rejects successful INSERT with zero rows affected')
        && tests.includes('prepare rejects PDO prepare returning false')],
    ['prepare acknowledgement requires autocommit and no enclosing transaction',
        ledger.includes("Cannot prepare command inside another transaction")
        && tests.includes('prepare requires autocommit and no outer transaction')],
    ['status failed PDO read cannot return READY',
        ledger.includes("$query === false || $query->execute([$actorId]) !== true")
        && tests.includes('status execute=false cannot report READY and rolls back')
        && tests.includes('status PDO prepare=false cannot report READY')],
    ['journal and key lookup failures are errors, not absent rows',
        ledger.includes('Durable incident journal lookup unavailable')
        && ledger.includes('Durable incident identity lookup unavailable')
        && tests.includes('failed journal SELECT returns 503, never proves absence')
        && tests.includes('failed key lookup cannot permit dispatch or duplicate replay')],
    ['single active actor locked on status', ledger.includes('COMPLETED_AT IS NULL') && ledger.includes('FOR UPDATE')],
    ['bounded two-row active status scan', ledger.includes('LIMIT 2 FOR UPDATE') && tests.includes('multiple active actor reservations fail closed with bounded locking read')],
    ['missing ledger status rolls back', tests.includes('failed journal/schema SELECT inside status rolls back') && ledger.includes('$db->rollBack()')],
    ['nonthrowing transaction begin/commit are denied', ledger.includes('if ($db->beginTransaction() !== true)') && (ledger.match(/if \(\$db->commit\(\) !== true\)/g)||[]).length === 2 && tests.includes('status transaction begin false never reports READY') && tests.includes('status transaction commit false never reports READY')],

    ['durable action and ENV gates run before connecting to MySQL',
        endpoint.indexOf("$action = strtolower(trim((string) ($payload['action'] ?? '')))") >= 0
        && endpoint.indexOf("$action = strtolower(trim((string) ($payload['action'] ?? '')))") < endpoint.indexOf('$db = ConnectionFactory::make($config)')
        && endpoint.indexOf("throw SifException::unavailable('Durable incident command preparation is disabled')") < endpoint.indexOf('$db = ConnectionFactory::make($config)')],
    ['durable errors from connection and lifecycle are sanitized in final boundary',
        endpoint.includes('IncidentDurableRequestGuard::isGuarded((string) ($action ?? \'\'))')
        && endpoint.includes('IncidentDurableRequestGuard::sanitize($exception)')
        && errorGuard.includes("getenv('SIF_UC008_DURABLE_PREPARE_ENABLED') === '1'")
        && errorGuard.includes("SifException::unavailable('Durable incident command service unavailable')")],
    ['read-only panel actions always sanitize failed SQL even with durable flag OFF',
        errorGuard.includes("private const READS = ['recover', 'view', 'summary', 'list']")
        && errorGuard.includes('return in_array($action, self::READS, true)')
        && errorTests.includes('read-only UC-008 panel failures are redacted regardless of durable flag')
        && endpoint.includes('IncidentDurableRequestGuard::isGuarded((string) ($action ?? \'\'))')],
    ['error boundary preserves known functional denials, not raw 5xx',
        errorGuard.includes('[400, 401, 403, 404, 409, 422]')
        && errorTests.includes('sanitize confidential ')
        && errorTests.includes('preserve functional SIF denial')],
    ['controller redacts PDO failures in both durable paths', (endpoint.match(/catch \(\\PDOException\)/g)||[]).length === 2 && endpoint.includes("throw SifException::unavailable('Durable incident command service unavailable')")],

    ['server status checks original journal', ledger.includes('FROM sif_incident_action WHERE INCIDENT_ID = ?')],
    ['server journal identity is byte-exact', ledger.includes('hash_equals($stored[$field], $journal[$field])')],
    ['ledger never authorizes retry', (ledger.match(/'retry_authorized' => false/g)||[]).length >= 3],
    ['no identity-only completion until shared payload proof exists',
        ledger.includes("'payload_provenance_confirmed' => false")
        && ledger.includes("'journal_identity_confirmed' => $journalIdentityConfirmed")
        && !ledger.includes('UPDATE sif_incident_command_prepare SET COMPLETED_AT')
        && tests.includes('matching journal identity does not prove prepared HTTP payload')
        && tests.includes('matching journal cannot be used to bypass payload-proof guard with another body')],
    ['single-use dispatch claim replaces read-only preflight on all mutations',
        endpoint.includes('->claimDispatch($db, $actor')
        && !endpoint.includes('->assertPrepared($db, $actor')
        && ledger.includes('public function claimDispatch(')
        && ledger.includes('SET DISPATCH_CLAIMED_AT = CURRENT_TIMESTAMP(6)')
        && ledger.includes('AND DISPATCH_CLAIMED_AT IS NULL')],
    ['dispatch claim checks live MySQL session autocommit before UPDATE',
        ledger.includes("db->query('SELECT @@SESSION.autocommit')")
        && ledger.includes('$this->assertClaimAutocommit($db);')
        && ledger.indexOf('$this->assertClaimAutocommit($db);')
            < ledger.indexOf('SET DISPATCH_CLAIMED_AT = CURRENT_TIMESTAMP(6)')
        && tests.includes('autocommit OFF refuses claim without consuming prepared slot')
        && tests.includes('unknown autocommit refuses claim')
        && tests.includes('autocommit query failure refuses claim without leaking diagnostics')],
    ['dispatch CAS enforces exactly one row changed',
        ledger.includes("$statement->rowCount() !== 1")
        && ledger.includes("Incident command already dispatched or requires review")
        && tests.includes('first exact dispatch claim succeeds and duplicate fails closed')],
    ['claim rejects foreign actor, altered body and nonthrowing DB failure',
        tests.includes('other actor cannot consume dispatch claim')
        && tests.includes('payload mismatch cannot consume prepared dispatch')
        && tests.includes('nonthrowing SQL claim failure remains unavailable')],
    ['claim failures cannot authorize automatic retry or journal change',
        tests.includes('claimed command remains REVIEW_REQUIRED even with no journal')
        && ledger.includes('retry_authorized')],
    ['server has both bounded new entry actions', endpoint.includes("$action === 'prepare'") && endpoint.includes("$action === 'prepared_status'")],
    ['explicit cross-environment opt-in fails closed', endpoint.includes("getenv('SIF_UC008_DURABLE_PREPARE_ENABLED') === '1' && !$durablePrepare")],
    ['panel capability derives from same PHP class', page.includes('IncidentCommandPreparation::enabled()')],
    ['browser calls prepare before original transport', app.includes("await rawCall({action: 'prepare', command: payload})") && app.includes('return rawCall(payload);')],
    ['duplicate prepared receipts cannot authorize a second HTTP mutation',
        app.includes('receipt.reused !== false')
        && browserTests.includes('reused identical durable reservation is NOT a permit to send the mutation')
        && browserTests.includes('missing or malformed reused field fails closed before the mutation')
        && browserTests.includes('duplicate prepare holds the original local marker through the full mutation handler')],
    ['browser checks server status before read refresh', app.indexOf("rawCall({action: 'prepared_status'})") < app.indexOf('await Promise.all([loadSummary(), loadList()])')],
    ['obsolete server status cannot reset newer review result',
        app.includes('let durableStatusSerial = 0;')
        && app.includes('statusSerial = ++durableStatusSerial;')
        && app.includes('if (statusSerial !== durableStatusSerial) return false;')
        && browserTests.includes('stale READY cannot clear a newer REVIEW_REQUIRED server lock')
        && browserTests.includes('obsolete status transport failure cannot overwrite latest READY')],
    ['browser starts with independent server review gate', app.includes('let durableServerBlocked = durablePrepare && canManage;') && app.includes('let mutationNeedsReview = durableServerBlocked;')],
    ['local receipt never clears server lock', app.includes('mutationNeedsReview = durableServerBlocked;') && app.includes('mutationNeedsReview = owned !== null || durableServerBlocked;')],
    ['server failure re-locks before request', app.includes('durableServerBlocked = true;') && app.indexOf('durableServerBlocked = true;') < app.indexOf("rawCall({action: 'prepared_status'})")],
    ['server review cannot falsely succeed after local receipt', app.includes("if (durableServerBlocked) {\n                    throw new Error('El journal confirma")],
    ['combined local and server review regressions exist', browserTests.includes('confirmed local journal cannot release distinct unresolved server reservation') && browserTests.includes('prior-session recovered marker cannot cancel a distinct server lock')],
    ['browser never erases durable marker after 4xx', app.includes('if (definiteDenial && pendingOperation && !durablePrepare)')],
    ['synthetic missing table remains an error', tests.includes('missing table fails closed before mutation')],
    ['decision is explicitly pending', decision.includes('PENDENT DE DECISIÓ') && decision.includes('NO APROVADA')],
    ['schema inspector has only SELECT statements', statements.length === 3 && statements.every(stmt => /^SELECT\s/i.test(stmt))],
    ['schema inspector only reads metadata', inspection.includes('information_schema.TABLES') && inspection.includes('information_schema.COLUMNS') && inspection.includes('information_schema.STATISTICS')],
    ['no SQL applied by source contract', !ledger.includes('CREATE TABLE') && !endpoint.includes('CREATE TABLE')],
];
let failed=0;
for(const [name,passed] of checks){
    console.log((passed?'PASS':'FAIL')+' '+name);
    if(!passed)failed++;
}
console.log((checks.length-failed)+' PASS / '+failed+' FAIL / '+checks.length);
process.exitCode=failed?1:0;
