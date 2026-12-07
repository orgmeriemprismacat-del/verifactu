#!/usr/bin/env node
'use strict';

// UC-107 integration guard. Static, read-only; never connects to a DB, starts
// a writer, sends mail or declares an environment safe for payment/deployment.
const fs = require('node:fs');
const path = require('node:path');
const { createHash } = require('node:crypto');

const root = path.resolve(process.argv[2] || path.join(__dirname, '..', '..'));
const entries = [
  {
    id: 'UC107-BASE-ANONYMOUS-ORACLE-RETIRED', kind: 'integrated',
    path: 'web/ajax/inscripcioDuplicada.php',
    all: ['http_response_code(410)', 'Cache-Control: no-store'],
    none: ['SELECT ID FROM inscripcions', 'SELECT * FROM inscripcions'],
  },
  ...[
    ['CURS', 'web/ajax/enviarInscripcio.php'],
    ['USOC', 'web/ajax/enviarInscripcioAfiliat.php'],
    ['TALLER', 'web/ajax/enviarInscripcioTaller.php'],
  ].map(([name, file]) => ({
    id: 'UC107-BASE-' + name + '-ENROLLMENT', kind: 'integrated', path: file,
    all: ['Uc107EnrollmentWriteScope::acquire', 'new Uc107EnrollmentReceipt',
      '->begin(', '->start()', '->recordIdpag(', '->complete(', '->confirmPersisted('],
  })),
  {
    id: 'UC107-BASE-PACK-ENROLLMENT', kind: 'integrated',
    path: 'web/ajax/enviarInscripcioPack.php',
    all: ['Uc107EnrollmentBatchScope::begin', '->startReceipts(',
      '->recordIdpag(', '->completeReceipt(', '->confirmPersisted('],
  },
  {
    id: 'UC107-BASE-GRUP-ENROLLMENT', kind: 'integrated',
    path: 'web/DescompteGrup.php',
    all: ['Uc107EnrollmentBatchScope::begin', '->startReceipts(',
      '->recordIdpag(', '->completeReceipt(', '->confirmPersisted('],
  },
  {
    id: 'UC107-BASE-BATCH-CONNECTION', kind: 'integrated',
    path: 'web/inc/Uc107EnrollmentBatchScope.php',
    all: ['Uc107EnrollmentConnectionBoundStore', 'assertSameConnection($db)',
      'UC107_WRITE_CONNECTION_PROOF_REQUIRED'],
  },
  {
    id: 'UC107-BASE-V2-AUTHENTICATED', kind: 'integrated',
    path: 'web/inc/Uc107ConfirmationTokenV2.php',
    all: ["PREFIX = 'uc107v2.'", "CIPHER = 'aes-256-gcm'",
      "hash_hkdf('sha256'", "associatedData($scope)",
      'UC107_SECURE_CONFIRMATION_REQUIRED'],
  },
  {
    id: 'UC107-BASE-PRIVATE-RECOVERY', kind: 'integrated',
    path: 'web/ajax/uc107ConfirmationRecoveryInternal.php',
    all: ['Uc107RecoverySignedProtocol::verify(',
      'Uc107ConfirmationRecovery::forStudent(',
      'Uc107ConfirmationRecovery::forSecretary(',
      'UC107_CONFIRMATION_RECOVERY_ENABLED'],
  },
  {
    id: 'UC107-BASE-MOODLE-VERIFIED', kind: 'integrated',
    path: 'intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php',
    all: ['CampusPaymentSession::principal()',
      'Uc106VerifiedCampusAccess::assertBoundEnrollment(',
      'Uc107RecoveryPrivateClient::portal(', 'confirm_sesskey('],
  },
  {
    id: 'UC107-BASE-SECRETARIA-AUTH', kind: 'integrated',
    path: 'intranet/confirmacio-matricula.php',
    all: ['SifAuthenticatedActor::fromUser(',
      'IntranetMutationCsrf::assertValid(',
      'Uc107RecoveryPrivateClient::secretary('],
  },
  {
    id: 'UC107-BASE-REPLAY-CAPABILITY', kind: 'integrated',
    path: 'web/js1619773569/uc107-request.js',
    all: ['crypto.getRandomValues(', "crypto.subtle.digest('SHA-256'", 'requestToken: token'],
  },
  // Historically owned by PRs #1054/#1055/#1056 (now merged into main).
  // Only OBSERVE these paths: absent requirements now mean regression.
  {
    id: 'UC107-OWNER-1056-RECEIPT-IDENTITY', kind: 'required_dependency', owner: 1056,
    path: 'web/inc/Uc107EnrollmentReceipt.php',
    all: ['private function assertExactEnrollment(',
      '$this->assertExactEnrollment($idpag, $id)',
      'UC107_RECEIPT_ENROLLMENT_MISMATCH', '$this->matching(null)'],
  },
  {
    id: 'UC107-OWNER-1056-BATCH-ACK', kind: 'required_dependency', owner: 1056,
    path: 'web/inc/Uc107EnrollmentBatchScope.php',
    all: ['array_unique($ids, SORT_NUMERIC)', '$this->completed[$name] = $id',
      '!== $lastId'],
  },
  {
    id: 'UC107-OWNER-1056-ALLOCATOR-PREFLIGHT', kind: 'required_dependency', owner: 1056,
    path: 'web/inc/Uc107EnrollmentReceipt.php',
    all: ["'idpag_sequence'", 'UC107_IDPAG_SEQUENCE_NOT_INITIALIZED'],
  },
  {
    id: 'UC107-OWNER-1055-MOODLE-INNODB', kind: 'required_dependency', owner: 1055,
    path: 'web/inc/Uc107ConfirmationRecovery.php',
    all: ['self::assertInnoDb($db,$principal!==null)',
      "'uc106_campus_enrollment_binding'", 'if ($portal)'],
  },
  {
    id: 'UC107-OWNER-1054-MOODLE-BUTTON', kind: 'required_dependency', owner: 1054,
    path: 'intranet-alumne/pagaments-cursos.php',
    all: ['$canConfirm = $recoveryEnabled', 'data-uc107-confirmation'],
    none: ["=== $principal['username']"],
  },
];

function readWithinRoot(file, directory) {
  const candidate = path.resolve(directory, file);
  if (!candidate.startsWith(directory + path.sep)) throw new Error('PATH_OUTSIDE_ROOT');
  const resolved = fs.realpathSync(candidate);
  if (!resolved.startsWith(fs.realpathSync(directory) + path.sep)) {
    throw new Error('SYMLINK_OUTSIDE_ROOT');
  }
  return fs.readFileSync(resolved);
}

function inspect(directory = root) {
  const checks = entries.map(item => {
    const { id, kind, owner, path: file, all = [], none = [] } = item;
    let blob = null;
    let missing = [];
    let unexpected = [];
    let unavailable = false;
    try {
      const bytes = readWithinRoot(file, directory);
      const source = bytes.toString('utf8');
      blob = createHash('sha1').update('blob ' + bytes.length + '\0').update(bytes).digest('hex');
      missing = all.filter(needle => !source.includes(needle));
      unexpected = none.filter(needle => source.includes(needle));
    } catch (error) {
      missing = ['SOURCE_UNAVAILABLE'];
      unavailable = true;
    }
    const satisfied = missing.length === 0 && unexpected.length === 0;
    return {
      id, kind, ...(owner ? { owner_pr: owner } : {}), path: file, blob,
      status: unavailable ? 'SOURCE_UNAVAILABLE' :
        satisfied ? 'STATIC_MATCH' : kind === 'required_dependency' ? 'DEPENDENCY_REGRESSION' : 'STATIC_FAIL',
      missing, unexpected,
    };
  });

  const blockers = checks.filter(c => c.status !== 'STATIC_MATCH');
  return {
    uc: 'UC-107', mode: 'STATIC_READ_ONLY', target: 'working_tree',
    // A green static report is never an environment, final-test or deployment GO.
    environment_verified: false, final_tests_executed: false,
    migration_applied: false, flags_activated: false, deployment_authorized: false,
    static_gate: blockers.length === 0 ? 'NO_STATIC_BLOCKERS_OBSERVED' : 'BLOCKED',
    counts: {
      checks: checks.length,
      matched: checks.length - blockers.length,
      dependency_regression: blockers.filter(c => c.status === 'DEPENDENCY_REGRESSION').length,
      static_fail: blockers.filter(c => c.status === 'STATIC_FAIL').length,
      unavailable: blockers.filter(c => c.status === 'SOURCE_UNAVAILABLE').length,
    },
    checks,
  };
}

if (require.main === module) {
  const result = inspect();
  process.stdout.write(JSON.stringify(result, null, 2) + '\n');
  if (result.static_gate === 'BLOCKED') process.exitCode = 2;
}
module.exports = { entries, inspect };
