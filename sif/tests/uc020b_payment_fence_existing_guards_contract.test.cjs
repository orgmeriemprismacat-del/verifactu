'use strict';
// Existing payment barriers are not by themselves a verified ALL-channel fence.
// Protect the main WEB/PAY/SIF gates while the UC020b private policy is OFF.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const web=fs.readFileSync(path.join(root,'../web/inc/JasomNovicePaymentGate.php'),'utf8');
const redsys=fs.readFileSync(path.join(root,'src/Service/RedsysCoursePaymentIntentService.php'),'utf8');
const provenance=fs.readFileSync(path.join(root,'src/Service/DiscountEvidenceCheckoutProvenanceGuard.php'),'utf8');
const factory=fs.readFileSync(path.join(root,'src/Service/SensitiveDiscountProjectionServiceFactory.php'),'utf8');
const writer=fs.readFileSync(path.join(root,'src/Service/SensitiveDiscountWebProjectionWriter.php'),'utf8');
const finalizer=fs.readFileSync(path.join(root,'src/Service/SensitiveDiscountProjectionFinalizer.php'),'utf8');
const checks=[
 ['WEB only explicitly approved documentary types 5-8', web.includes('in_array($discountType, [5, 6, 7, 8], true)')
     && web.includes("!in_array($enrollment['discount_status'] ?? null, [1, '1'], true)")],
 ['WEB avoids payment for pending case', web.includes("throw new RuntimeException('PAYMENT_NOT_AVAILABLE')")],
 ['SIF requires documentary approval',redsys.includes('function assertDocumentaryDiscountPayable(')
     && redsys.includes("['VALID_DESC'] ?? null, [1, '1']")],
 ['SIF checkout revalidates documentary origin', redsys.split('new DiscountEvidenceCheckoutProvenanceGuard()').length>=3],
 ['SIF checks origin before DS_ORDER',redsys.indexOf('new DiscountEvidenceCheckoutProvenanceGuard()')<redsys.indexOf('$totalCents =')],
 ['SIF provenance class exists and rejects unknown lineage',provenance.includes('class DiscountEvidenceCheckoutProvenanceGuard')
     && provenance.includes('SifException::conflict')],
 ['UC020b factory requires a provider payment fence',factory.includes("'payment_fence'") && factory.includes("instanceof \\Closure")],
 ['UC020b factory wires supplied fence',factory.includes("($hooks['payment_fence'])(")],
 ['UC020b WEB CAS writer receives fence',writer.includes('private \\Closure $paymentFence')
     || writer.includes('$this->paymentFence')],
 ['UC020b finalizer requires fence',finalizer.includes('$this->paymentFence')],
 ['no runtime flags activated by code contract',!factory.includes("putenv(")],
];
for(const [name,ok] of checks)assert.ok(ok,name);
console.log('UC020b current guarded payment paths: '+checks.length+' static PASS; all-channel proof remains pending');
