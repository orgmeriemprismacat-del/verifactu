'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-genera-factura-abans-pagar.js'),'utf8');
const ctx=vm.createContext({$:()=>{},window:{addEventListener(){}},document:{}});
vm.runInContext(src,ctx);
const fp='a'.repeat(64);
const reply={fingerprint:fp,fiscal_confirmation_hash:fp,fingerprint_verified:true,payment_registered:false,
    uuid_factura:'11111111-1111-4111-8111-111111111111',num_visible:'A2026/1',billing:{entity_id:7},selection:{count:2,ids:[11,22]}};
test('only the exact committed response may enter step 5',()=>{
    assert.equal(ctx.uc004IssuedMatches(reply,fp,7,[22,11]),true);
    for(const delta of [{fingerprint:'b'.repeat(64)},{fiscal_confirmation_hash:'b'.repeat(64)},{fingerprint_verified:false},
        {payment_registered:true},{uuid_factura:''},{num_visible:''},{billing:{entity_id:8}},{selection:{count:2,ids:[11,33]}}]){
        assert.equal(ctx.uc004IssuedMatches({...reply,...delta},fp,7,[11,22]),false);
    }
});
test('readiness errors show actionable, safe status without raw exceptions',()=>{
    assert.doesNotMatch(ctx.uc004IssueReadinessMessage({code:'UC004_ISSUE_ISSUER_IDENTITY_BLOCKED',setting:'SIF_ISSUER_ADDRESS'}),/SIF_ISSUER_ADDRESS/);
    ctx.document.getElementById=()=>({dataset:{uc004Developer:'1'}});
    assert.match(ctx.uc004IssueReadinessMessage({code:'UC004_ISSUE_ISSUER_IDENTITY_BLOCKED',setting:'SIF_ISSUER_ADDRESS',reference:'0123456789abcdef'}),/SIF_ISSUER_ADDRESS.*0123456789abcdef/);
    assert.match(ctx.uc004IssueReadinessMessage({code:'UC004_ISSUE_REDSYS_INTENT_BLOCKED'}),/Redsys/);
    assert.match(ctx.uc004IssueReadinessMessage({code:'UC004_ISSUE_GROUP_QUOTE_BLOCKED'}),/UC091/);
    assert.match(ctx.uc004IssueReadinessMessage({code:'UC004_ISSUE_GROUP_TRANSACTION_UNAVAILABLE'}),/REPEATABLE READ/);
    assert.doesNotMatch(ctx.uc004IssueReadinessMessage({code:'UC004_ISSUE_PAYLOAD_UNAVAILABLE',setting:'<script>',reference:'password'}),/script|password/);
    assert.match(ctx.uc004IssueReadinessMessage({code:'UC004_ISSUE_DATABASE_PERMISSION_UNAVAILABLE',phase:'WEB_GROUP_QUOTE',mysql_errno:1142}),/permisos.*WEB_GROUP_QUOTE.*1142/);
    assert.match(ctx.uc004IssueReadinessMessage({code:'UC004_ISSUE_DATABASE_SQL_UNAVAILABLE',mysql_errno:1064}),/consulta SQL incompatible.*1064/);
    assert.doesNotMatch(ctx.uc004IssueReadinessMessage({code:'UC004_ISSUE_DATABASE_SQL_UNAVAILABLE',phase:'<script>',mysql_errno:'password'}),/script|password/);
    assert.match(src,/prop\('disabled', fiscalPreviewIncomplete \|\| !uc004PreviewCanIssue\(response\) \|\|/);
    assert.match(src,/if \(!uc004PreviewCanIssue\(uc004Preview\) \|\|[^\n]*\{\s*refreshUc004Preview\(true\);/);
});
test('PDF is owned by central fiscal transaction and exact retry precedes mutable reads',()=>{
    const route=fs.readFileSync(path.join(__dirname,'../../sif/public/api/factures/before-payment.php'),'utf8');
    assert.ok(route.indexOf("stage='RECOVERY'")<route.indexOf("stage='WEB_DB'"));
    assert.equal((route.match(/InvoiceBeforePaymentCommandService::resumeRecoveredLink/g)||[]).length,2);
    const recovery=route.slice(route.indexOf("stage='RECOVERY'"),route.indexOf("stage='WEB_DB'"));
    assert.ok(recovery.indexOf('->find(')<recovery.indexOf('::resumeRecoveredLink('));
    assert.match(recovery,/static fn\(\) => ConnectionFactory\.makeLegacy|static fn\(\) => ConnectionFactory::makeLegacy/);
    assert.doesNotMatch(route,/new InvoiceBeforePaymentDocumentQueueService/);
    assert.match(route,/documentGeneratorVersion: \$documentGeneratorVersion/);
    const preview=route.slice(route.indexOf("if ((\$validated['action']??null)==='preview')"),route.indexOf("$stage='ISSUER'"));
    assert.doesNotMatch(preview,/new InvoiceService|new FiscalSequenceRepository/);
    assert.match(preview,/new InvoiceBeforePaymentIssueReadiness/);
    assert.match(preview,/ManualWorkspaceDraftPdf::fields/);
    assert.match(src,/response\.draft_pdf_available===true/);
    assert.match(src,/raw\.startsWith\('%PDF-'\)/);
    assert.match(src,/URL\.revokeObjectURL/);
});


test('consultation uses remaining balance only after SIF authorization and accepts canonical checkout URL',()=>{
    const detail=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-factura.js'),'utf8');
    assert.match(detail,/r\.state === 'SETTLED' && r\.eligible && \(gift \|\| \(Number\.isSafeInteger\(r\.remaining_pending_cents\) && r\.remaining_pending_cents > 0\)\)/);
    assert.match(detail,/request\('ROTATE'\)/);
    const matcher=detail.match(/(\/\^https:[^\n]+?\$\/)\.test\(r\.url\)/);
    assert.ok(matcher);
    const regex=new RegExp(matcher[1].slice(1,-1));
    const token='ip1.'+'a'.repeat(32)+'.2.'+'b'.repeat(64);
    assert.ok(regex.test('https://pay-dev.prisma.cat/factura/#'+token));
    assert.ok(!regex.test('https://example.com/factura/#'+token));
    assert.ok(!regex.test('https://pay-dev.prisma.cat/factura/#ip1.test'));
});

test('edition admission uses the WEB authority with the SIF edition owner, and actual draft PDF has session-scoped read access',()=>{
    const root=path.join(__dirname,'../..');
    const fence=fs.readFileSync(path.join(root,'sif/src/Service/CourseCancellationIngressFence.php'),'utf8');
    const scope=fs.readFileSync(path.join(root,'sif/src/Service/Cur010ProjectionScope.php'),'utf8');
    const readiness=fs.readFileSync(path.join(root,'sif/src/Service/InvoiceBeforePaymentIssueReadiness.php'),'utf8');
    const endpoint=fs.readFileSync(path.join(root,'intranet/app/ajax/alumnes/sifFacturaAbansPagar.php'),'utf8');
    assert.match(fence,/self::authority\(\$web,'web_dev'\)/);
    assert.match(fence,/self::query\(\$reader,'SELECT REQUEST_ID FROM web_dev\.intra_cur010_edition_admission/);
    assert.match(fence,/self::query\(\$web,'SELECT IS_USED_LOCK\(\?\)'/);
    assert.match(scope,/self::pair\(\$sif,\$web\)===\$pair,\$web\)/);
    assert.match(readiness,/TransitionalProjectionIngress::runOrdinaryScope\(\$db,\$web,\$plan\['lease_ids'\]/);
    assert.match(endpoint,/\$draftPdfRead[\s\S]*?devUser\(true\)[\s\S]*?hash_equals[\s\S]*?Content-Type: application\/pdf/);
    assert.doesNotMatch(src,/uc004-pdf-frame/);
    assert.match(src,/uc004-pdf-actions[\s\S]*?Obre el PDF[\s\S]*?Descarrega el PDF/);
    assert.match(src,/'role':'tablist'/);
    assert.match(src,/renderUc004MailPreview\(response, mailPanel\)/);
    assert.match(src,/if\(uc004Developer\(\)\) diagnostic.append/);
});

test('409 is actionable, correlated, and never automatically retries',()=>{
    const handler=src.slice(src.indexOf('if (jqXHR.status === 409)'),src.indexOf('if (jqXHR.status === 401 || jqXHR.status === 403)',src.indexOf('if (jqXHR.status === 409)')));
    assert.doesNotMatch(handler,/refreshUc004Preview|secureUc004Request/);
    assert.match(handler,/if\(!uc004ConfirmUncertain\) invalidateUc004Preview/);
    assert.match(ctx.uc004ConflictMessage({code:'UC004_CONFLICT_EXISTING_COVERAGE',reference:'a'.repeat(16)}),/factura existent.*aaaaaaaaaaaaaaaa/);
    assert.doesNotMatch(ctx.uc004ConflictMessage({code:'other',reference:'password',error:'private data'}),/password|private data/);
    assert.equal(ctx.uc004DraftPdfAvailable({draft_pdf_available:true,draft_pdf_base64:'JVBERi0xLjQ='}),true);
    assert.equal(ctx.uc004DraftPdfAvailable({draft_pdf_available:true,draft_pdf_base64:'bad'}),false);
});

test('known graph owner conflict is explicit and preview fallback does not imply issuance',()=>{
    assert.match(ctx.uc004ConflictMessage({code:'UC004_CONFLICT_ISSUE_OWNER',reference:'a'.repeat(16)}),/acreditar el circuit d’emissió/);
    const preview=ctx.uc004ConflictMessage({code:'UC004_CONFLICT_UNCLASSIFIED',reference:'a'.repeat(16)},true);
    assert.match(preview,/previsualització/);
    assert.doesNotMatch(preview,/completar l’emissió/);
    assert.match(src,/jqXHR\.status===409\?uc004ConflictMessage\(jqXHR\.responseJSON\|\|\{\},true\)/);
});
