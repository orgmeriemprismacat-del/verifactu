'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');

const source=fs.readFileSync(path.resolve(__dirname,'../src/Service/RedsysCoursePaymentIntentService.php'),'utf8');
let passed=0;
const check=(condition,label)=>{assert.ok(condition,label);passed++;};
check(source.includes("findUnnotifiedBySource($sifDb, 'CURS', $sourceId, true)"),
    'CURS pending-intent SELECT retains row lock from current main');
check(source.includes("findUnnotifiedBySource($sifDb, 'USOC_ALUMNE', $sourceId, true)"),
    'USOC pending-intent SELECT retains row lock from current main');
check(source.includes("$rawOrder = $input['ds_order'] ?? '';"),
    'use raw DS_ORDER from caller without silent trimming');
check(source.includes("if (!is_string($rawOrder) && !is_int($rawOrder))"),
    'DS_ORDER input type stays strict');
check(source.includes("$requestedDsOrder = (string) $rawOrder;"),
    'DS_ORDER bytes are preserved');
check(source.includes("$this->dsOrder($requestedDsOrder);"),
    'canonical DS_ORDER validated before staging');
check(!source.includes("$requestedDsOrder = trim((string) ($input['ds_order'] ?? ''));"),
    'legacy cast-and-trim of DS_ORDER is not restored');
check(source.includes('$this->assertDocumentaryDiscountPayable($inscription);'),
    'UC116 documentary discount gate remains in the service');
check(source.includes('UsocDeniedOfferCheckoutProof()'),
    'UC019 denial must use authoritative WEB/SIF source');
check(source.includes('UsocDeniedPrismaStudentDecisionPolicy::fromProof('),
    'UC019 denied AP retains frozen replacement price proof');
check(source.includes('UsocDeniedOrdinaryPricePolicy::fromProof('),
    'UC019 ordinary denial retains frozen full price proof');
check(source.indexOf('UsocDeniedOrdinaryPricePolicy::fromProof(')
      < source.indexOf('$createdBy = trim((string) ($input['+"'created_by'"+']'),
    'ordinary offer is checked before staging');
console.log('UC019/116 owner main regression contract: '+passed+' PASS / 0 FAIL (static, no DB)');
