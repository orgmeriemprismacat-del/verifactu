'use strict';
/* UC088 defensive references to real SIF fiscal parties; no DB/native PHP. */
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..');
const read=x=>fs.readFileSync(path.join(root,x),'utf8');
const guard=read('sif/src/Service/PackRecipientCommercialPartyReferenceGuard.php');
const reader=read('sif/src/Repository/PackRecipientCommercialPartyLockedPreviewRepository.php');
const pure=read('sif/tests/run-uc088-pack-party-reference-integrity-no-db.php');
const fake=read('sif/tests/run-uc088-party-locked-preview-integrity-no-db.php');
const mut=read('sif/src/Service/PackRecipientCommercialPartyMutationGuard.php');
let passed=0;
const check=(why,assertion)=>{assert.ok(assertion,why);passed++;console.log('PASS UC088 party reference: '+why);};
check('entire party family fetched under same transaction',reader.includes("FROM commercial_operation_party")&&reader.includes('ORDER BY PARTY_KEY, PARTY_ROLE FOR UPDATE'));
check('whole SIF parties read rather than browser map',reader.includes('$allParties = $this->read($db,'));
check('complete guard called before collision preview',reader.indexOf('PackRecipientCommercialPartyReferenceGuard::assertComplete(')<reader.indexOf('PackRecipientCommercialPartyMutationGuard::inspect('));
check('all existing lines checked, not just selected',reader.includes('foreach ($lines as $line)'));
check('operation identity matches for every fiscal party',guard.includes('$operation !== $uuidOperation'));
check('only PAYER and BILLING_RECIPIENT accepted',guard.includes("['PAYER', 'BILLING_RECIPIENT']"));
check('legacy payer keys must be canonical SHA256',guard.includes('legacy-nif-sha256:[a-f0-9]{64}'));
check('PAYER key hash verified against normalized actual stored NIF',
  guard.includes("hash('sha256', $canonicalNif)") &&
  guard.includes("$key !== 'legacy-nif-sha256:'"));
check('PAYER NIF normalization matches stager punctuation rule',
  guard.includes("preg_replace('/[\\\\s.\\\\-]+/u'"));
check('PAYER invalid UTF8 fails closed',
  guard.includes("$canonicalNif === ''") && pure.includes('invalid UTF-8 PAYER identifier'));
check('spoofed historical PAYER rejected',
  pure.includes('spoofed PAYER NIF does not match frozen legacy hash'));
check('equivalent punctuation allowed for same legacy hash',
  pure.includes('historical PAYER displayed punctuation normalized before SHA comparison'));
check('fiscal key SHA256 must match stored NIF',guard.includes("hash('sha256', 'NIF:' . $nif)"));
check('fiscal NIF must be 9 ASCII',guard.includes("preg_match('/^[A-Z0-9]{9}$/D', $nif)"));
check('fiscal XML name guarded',guard.includes('FiscalTextXmlGuard::hasMeaningfulXmlCharacters'));
check('missing historical PAYER cannot silently pass',guard.includes('UC088 legacy PAYER document differs from frozen key'));
check('party key cannot carry contradictory roles',guard.includes('party key has conflicting roles'));
check('duplicated party role rejected',guard.includes('duplicated or foreign SIF fiscal party'));
check('two or more lines required',guard.includes('count($lines) < 2'));
check('all line UUIDs uniquely checked',guard.includes('isset($seenLines[$lineUuid])'));
check('all line keys require matching role',guard.includes('line references missing or wrong-role fiscal party'));
check('pure helper has no SQL or payment/invoice writers',!/->prepare\(|INSERT INTO|UPDATE commercial_operation|curl_exec\(|issueInvoice\(/.test(guard));
check('read-only preview has no INSERT/UPDATE',!/INSERT INTO|UPDATE commercial_operation|->commit\(|curl_exec\(/.test(reader));
check('existing canonical collision guard still consulted',mut.includes('Fiscal binding membership is not canonical'));
check('native pure test includes orphan PAYER',pure.includes('orphan historical PAYER'));
check('native pure test includes foreign operation',pure.includes('party linked to foreign operation'));
check('native pure test includes role and NIF mismatches',pure.includes('legacy key cannot use fiscal recipient role')&&pure.includes('fiscal hashed party key does not match NIF'));
check('native fake PDO test exercises actual repository',fake.includes('new PackRecipientCommercialPartyLockedPreviewRepository()'));
check('fake PDO only accepts locked SELECTs',fake.includes('Unsafe or unlocked UC088 query'));
check('fake PDO detects invalid historical bank exposure',fake.includes('in-flight bank intent before fiscal preview'));
console.log('UC088 locked fiscal party reference static: '+passed+'/'+passed+' PASS (no native PHP/MySQL).');
