'use strict';

// UC088 offline source tripwires: this is NOT a PDO/MySQL execution.
// Run: node sif/tests/run-uc088-locked-first-split-static.cjs
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const adapter = read('sif/src/Repository/PackRecipientLockedUnbilledScopeRepository.php');
const planner = read('sif/src/Service/PackRecipientPaymentSlicePlanner.php');
const test = read('sif/tests/run-uc088-pack-first-split-locked-reader-no-db.php');
let count = 0;
const check = (name, pass) => {
  assert.ok(pass, 'UC088 first split static failed: ' + name);
  count++;
  console.log('PASS UC088 first split static: ' + name);
};
const ahead = (a,b) => adapter.indexOf(a) >= 0 && adapter.indexOf(a) < adapter.indexOf(b);
check('reader requires active SIF transaction', adapter.includes('!$db->inTransaction()'));
check('reader validates UUID operation identity', adapter.includes("($operation['UUID_OPERATION'] ?? null) !== $uuidOperation"));
check('reader validates immutable PACK IDPAG source', adapter.includes("preg_match('/^IDPAG:' . $idpag"));
check('reader rejects issued or pending operation identities', ['UUID_FACTURA', 'UUID_PAYMENT', 'UUID_INTENT'].every(k => adapter.includes("hasIdentifier($operation['" + k + "']")));
check('lock operation before checking payments', ahead('FROM commercial_operation\n','FROM payment_transaction'));
check('reject pending bank intent under same IDPAG before existing CHARGE',
  adapter.includes('FROM redsys_payment_intent')
  && adapter.includes('PACK prior bank intent requires payment reconciliation')
  && ahead('FROM redsys_payment_intent', 'FROM payment_transaction'));
check('reject bank callback before considering first split',
  adapter.includes('FROM redsys_notifications')
  && adapter.includes('PACK prior bank callback requires payment reconciliation')
  && ahead('FROM redsys_notifications', 'FROM payment_transaction'));
check('reject prior IDPAG receipts', adapter.includes('Existing PACK IDPAG receipt requires fiscal reconciliation'));
check('reject prior operation fiscal links', adapter.includes('PACK fiscal links require previous-invoice reconciliation'));
check('reject PACK legacy invoice relations', adapter.includes('PACK legacy fiscal origin requires reconciliation'));
check('strict reader requires explicit BILLING_RECIPIENT for the full family',
  adapter.includes('return $this->lockCompleteScope($db, $uuidOperation, $idpag, null, null);')
  && adapter.includes("$selectedIds === null ? ['BILLING_RECIPIENT'] : ['BILLING_RECIPIENT', 'PAYER'], true)"));
check('reject PAYER/participant guessing', adapter.includes('PACK split cannot infer a recipient from payer or learner'));
check('require full bounded operation membership', adapter.includes('count($lines) < 2 || count($lines) > 500'));
check('enrollment UUID and ordinal canonical', adapter.includes('isset($seenLines[$lineUuid])') && adapter.includes("preg_match('/^[1-9][0-9]*$/D', $line['ORDRE'])"));
check('reconciled exact line discounts and totals', adapter.includes('$gross - $discount !== $net') && adapter.includes('$sum !== $total'));
check('no external invoice per inscription', adapter.includes("FROM factura_linia") && adapter.includes("FROM fact_rels") && adapter.includes("SOURCE_TYPE = 'INSCRIPCIO'"));
check('all invoice and payment reads locked', (adapter.match(/FOR UPDATE/g)||[]).length >= 6);
check('read only SELECT and no bank calls', !/INSERT INTO|UPDATE payment_transaction|->commit\(|->beginTransaction\(|curl_exec\(/.test(adapter));
check('pure output marked locked/reconciled', adapter.includes("'coverage_status' => 'LOCKED_RECONCILED'"));
check('planner cannot choose another receiver balance', planner.includes("if ($requested > $this->parts[$recipientKey]['cents'])"));
check('synthetic tests exercise historical conflicts', ['existing CHARGE','legacy PACK invoice','legacy enrollment invoice','single PAYER historical','duplicate enrollment','in-flight intent'].every(x=>test.includes(x)));
check('fake PDO refuses unlocked or write SQL', test.includes('!str_contains($query, \'FOR UPDATE\')') && test.includes('unsafe or unlocked first-split query'));
check('fake PDO allows SELECT FOR UPDATE without false positive',
  !test.includes(String.raw`preg_match('/\b(UPDATE|DELETE|INSERT|REPLACE)\b/i', $query)`)
  && test.includes(String.raw`preg_match('/;\s*(?:UPDATE|DELETE|INSERT|REPLACE)\b/i', $query)`));
console.log('UC088 first PACK split static: ' + count + '/23 PASS (no native PHP/PDO executed).');
