'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..');const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const guard=read('sif/src/Service/PackRecipientCommercialPartyReferenceGuard.php');
const test=read('sif/tests/run-uc088-pack-party-reference-integrity-no-db.php');
const fiscal=read('sif/src/Service/CourseBillingConfirmationPolicy.php');
let checks=0;function ok(n,x){assert.ok(x,n);checks++;console.log('PASS UC087/088: '+n);}
ok('fiscal confirmation has 2..120 Unicode limit',fiscal.includes("'name' => [2, 120]"));
ok('frozen recipient XML guard retained',guard.includes('FiscalTextXmlGuard::hasMeaningfulXmlCharacters('));
ok('frozen recipient rejects below 2 chars',guard.includes("preg_match_all('/./us', $party['NOM_RAO']) < 2"));
ok('frozen recipient rejects above 120 chars',guard.includes("preg_match_all('/./us', $party['NOM_RAO']) > 120"));
ok('invalid XML test retained',test.includes('invalid Unicode format in fiscal name'));
ok('121 Unicode name rejected',test.includes('frozen fiscal name beyond AEAT 120 Unicode'));
ok('one Unicode name rejected',test.includes('frozen fiscal recipient name shorter than 2 Unicode'));
ok('never rewrites fiscal name',!/UPDATE commercial_operation|INSERT INTO|->prepare\(/.test(guard));
console.log('UC087/088 fiscal frozen name parity: '+checks+'/'+checks+' PASS (static only).');
