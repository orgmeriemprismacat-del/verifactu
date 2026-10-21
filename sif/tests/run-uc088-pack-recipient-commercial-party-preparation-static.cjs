'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const producer=read('sif/src/Service/PackRecipientCommercialPartyPreparation.php');
const tests=read('sif/tests/run-uc088-pack-recipient-commercial-party-preparation-no-db.php');
const binder=read('sif/src/Service/PackRecipientScopedPaymentConsentPolicy.php');
const planner=read('sif/src/Service/PackRecipientPaymentSlicePlanner.php');
const guard=read('sif/src/Service/FiscalTextXmlGuard.php');
const oldStager=read('sif/src/Service/PackPaymentCommercialStager.php');
let n=0;const chk=(x,v)=>{assert.ok(v,'UC088 party stage: '+x);n++;console.log('PASS UC088 party stage: '+x);};
chk('no new schema required',producer.includes("party_key")&&!producer.includes('CREATE TABLE'));
chk('SIF operation UUID canonical',producer.includes("preg_match('/^[a-f0-9]{8}"));
chk('IDPAG strictly positive',producer.includes('$idpag <= 0'));
chk('only complete 2..500 locked commercial rows',producer.includes('count($commercialLines) < 2 || count($commercialLines) > 500'));
chk('fiscal NIF typed 9 ASCII',producer.includes("preg_match('/^NIF:[A-Z0-9]{9}$/D'"));
chk('recipient fiscal NIF matches canonical billing',producer.includes("($billing['nif'] ?? null) !== substr($key, 4)"));
chk('payer identity separately declared',producer.includes("PAY_CHECKOUT_DECLARED"));
chk('frozen candidate hash recomputed',producer.includes("unset($candidate['snapshot_sha256'])")&&producer.includes('hash_equals($stamp, $recomputed)'));
chk('canonical NIF identification required',producer.includes("($billing['id_type'] ?? 'NIF') !== 'NIF'"));
chk('XML 1.0 and AEAT name limit reused',producer.includes('FiscalTextXmlGuard::hasMeaningfulXmlCharacters($name)')&&producer.includes("preg_match_all('/./us', $name) > 120"));
chk('full commercial lines require INSCRIPCIO',producer.includes("($row['source_type'] ?? null) !== 'INSCRIPCIO'"));
chk('commercial lines cannot repeat UUID or enrollment ID',producer.includes('isset($byLine[$row[\'uuid_line\']])')&&producer.includes('isset($fullIds[$row[\'id_insc\']])'));
chk('requires exact pending amount for every locked enrollment',producer.includes("$row['pending_amount'] ?? null")&&producer.includes('locked enrollment has no exact fiscal pending/commercial amount'));
chk('full net commercial amount is required separately from pending',
  producer.includes("$row['commercial_net_amount'] ?? null") &&
  producer.includes("'commercial_net_amount' => $byLine[$uuidLine]['commercial_net_amount']"));
chk('frozen commercial net cannot be overwritten with partial receipt',
  producer.includes("'receipt_allocation' => $amount") &&
  !producer.includes("'net_amount' => $amount"));
chk('pending fiscal balance may never exceed line NET_AMOUNT',
  producer.includes('pending receipt cannot exceed frozen commercial line net'));
chk('native fixture distinguishes commercial 0.40 from paid 0.20',
  tests.includes("['commercial_net_amount']==='0.40'") &&
  tests.includes("['receipt_allocation']==='0.20'"));
chk('native tests reject missing or excessive commercial net',
  tests.includes('missing commercial net') &&
  tests.includes('pending exceeds commercial net'));
chk('all members equal signed complete pack membership',producer.includes("($full['inscription_ids'] ?? null) !== $expectedFamily"));
chk('selected enrollment subset must be canonical',producer.includes('$sortedSelected !== $selected'));
chk('selected subset may not include foreign enrollment',producer.includes('!isset($fullIds[$id])'));
chk('stable distinct fiscal party key, not legacy payer',producer.includes("'fiscal-inscription-nif:'")&&oldStager.includes("'legacy-nif-sha256:'"));
chk('unselected enrollments deliberately left unresolved',producer.includes("'unselected_inscriptions' => $unselected"));
chk('no allocation may use unselected member',producer.includes("!isset($selectedSet[$id])"));
chk('no allocation may substitute another locked line',producer.includes("($byLine[$uuidLine]['id_insc'] ?? null) !== $id"));
chk('duplicate allocations fail closed',producer.includes('isset($assigned[$id])'));
chk('selected amount limited by per-line SIF pending cap',producer.includes("if ($cents > $maxCents)"));
chk('selected exact aggregate reconciled',producer.includes('$total !== $totalExpected'));
chk('producer envelope retains separate exact receipt total',
  producer.includes("'receipt_amount' => $scope['receipt_amount']") && tests.includes('prepared envelope preserves separate exact payment amount'));

chk('command order deterministic',producer.includes("usort($commands,"));
chk('producer contains no writes or bank effects',!/->prepare\(|->execute\(|curl_exec\(|INSERT INTO|UPDATE commercial_operation|->commit\(|->beginTransaction\(/.test(producer));
chk('real binder still verifies only selected lines',binder.includes('$planner->selectPayment($recipientKey, $receiptAmount, $selectedIds)'));
chk('planner ensures no other-recipient money is consumed',planner.includes("if ($requested > $this->parts[$recipientKey]['cents'])"));
chk('XML guard checks invisible controls',guard.includes("preg_match('/\\p{Cf}/u'"));
chk('pure test covers only selected 702 and unselected 701/703',tests.includes("only selected inscription 702 is staged")&&tests.includes("other enrollments remain unresolved"));
chk('pure test covers fake frozen SHA with recomputed consistency',tests.includes("if ($label !== 'changed immutable hash') $recommit($bad)"));
chk('pure test covers duplicate IDs and pending overdraw',tests.includes("duplicate enrollment")&&tests.includes("selected amount overdrawn"));
console.log('UC088 commercial recipient preparation static: '+n+'/'+n+' PASS (not native PHP).');
