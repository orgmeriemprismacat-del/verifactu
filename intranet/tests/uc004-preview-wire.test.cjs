'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const php=process.env.UC004_PHP||'php';
const probe=spawnSync(php,['--version'],{encoding:'utf8'});
const available=!probe.error&&probe.status===0;
const ctx=vm.createContext({$:()=>{},window:{addEventListener(){}},document:{}});
vm.runInContext(fs.readFileSync(path.join(__dirname,'../public/js/alumnes-genera-factura-abans-pagar.js'),'utf8'),ctx);
function realDrafts(){
    const result=spawnSync(php,[path.join(__dirname,'../../sif/tests/uc004-preview-wire-fixture.php')],{encoding:'utf8',maxBuffer:4*1024*1024});
    assert.equal(result.status,0,result.stderr||result.stdout);
    return JSON.parse(result.stdout);
}
let drafts;
test('PHP actual prepared draft and JS preview match across ordinary commercial families', {skip:!available&&'PHP CLI not available'},()=>{
    drafts=realDrafts();
    for(const [name,{response,expected}] of Object.entries(drafts)){
        assert.equal(ctx.uc004PreviewMismatch(response,expected),null,name);
        assert.equal(ctx.uc004PreviewCanIssue(response),false,name);
    }
    const group=drafts.GRUP.response;
    assert.equal(group.lines[0].unit_price,'180.00');
    assert.equal(group.lines[0].discount_amount,'26.00');
    assert.equal(group.totals.total,'154.00');
    assert.equal(drafts.GRUP_WITHOUT_QUOTE.response.context.group_original_pricing,undefined);
    assert.equal(drafts.GRUP_EXTRA.response.totals.total,'168.20');
});
test('exact read-only review does not grant authorization; stale or missing owner cannot issue',{skip:!available&&'PHP CLI not available'},()=>{
    drafts??=realDrafts();
    const {response,expected}=drafts.GRUP;
    const unqualified={...response,issuance_ready:true};
    assert.equal(ctx.uc004PreviewMismatch(unqualified,expected),null);
    assert.equal(ctx.uc004PreviewCanIssue(unqualified),false);
    assert.equal(ctx.uc004PreviewCanIssue({...unqualified,initial_issue_owner:'QUALIFIED_V7'}),true);
    assert.equal(ctx.uc004PreviewCanIssue({...unqualified,initial_issue_owner:'QUALIFIED_V7',fiscal_confirmation_ready:false}),false);
    assert.equal(ctx.uc004PreviewCanIssue({...unqualified,initial_issue_owner:'QUALIFIED_V7',issuance_error:{code:'ERROR'}}),false);
    assert.equal(ctx.uc004PreviewCanIssue({...unqualified,initial_issue_owner:'QUALIFIED_V7',issuance_ready:undefined}),false);
});
test('the preview identifies the actual mismatch rather than rejecting every case as selection',{skip:!available&&'PHP CLI not available'},()=>{
    drafts??=realDrafts();
    const {response,expected}=drafts.GRUP;
    const mismatches=[
        ['SELECTION',{selection:{ids:[11,33],count:2}}],
        ['SELECTION',{selection:{ids:[11,11],count:2}}],
        ['ENTITY',{billing:{...response.billing,entity_id:8}}],
        ['CONTRACT',{contract_version:'UC004-V5'}],
        ['FLAGS',{e_fact:1}],
        ['LINE_SCHEMA',{context:{...response.context,line_schema:'UC004_GROUPED_COURSE_V1'}}],
        ['DETAIL',{context:{...response.context,additional_detail:'Altres detalls'}}],
        ['MULTILINE',{lines:[{...response.lines[0],discount_amount:'0.00'}]}],
        ['AMOUNTS',{totals:{...response.totals,total:'155.00'}}],
        ['FINGERPRINT',{fingerprint:'invalid'}],
    ];
    for(const [reason,change] of mismatches) assert.equal(ctx.uc004PreviewMismatch({...response,...change},expected),reason);
    assert.equal(ctx.uc004PreviewMismatch({...response,selection:{ids:[22,11],count:2}},expected),null);
    assert.match(ctx.uc004PreviewMismatchMessage('CONTRACT',{preview_reference:'0123456789abcdef'}),/UC004_PREVIEW_CONTRACT.*0123456789abcdef/);
    assert.doesNotMatch(ctx.uc004PreviewMismatchMessage('<script>',{preview_reference:'private data'}),/script|private data/);
});

test('edited group wire renders two original units and a separate discount, tampering rejected',{skip:!available&&'PHP CLI not available'},()=>{
    drafts??=realDrafts();
    const {response,expected}=drafts.GRUP_EDITED;
    assert.equal(response.display_lines.length,2);
    assert.equal(response.display_lines[0].quantity,'2.00');
    assert.equal(response.display_lines[0].unit_price,'90.00');
    assert.equal(response.display_lines[0].total,'180.00');
    assert.equal(response.display_lines[1].total,'-26.00');
    assert.equal(response.totals.taxable_base,'154.00');
    assert.equal(ctx.uc004PreviewMismatch({...response,display_lines:[{...response.display_lines[0],unit_price:'77.00'},response.display_lines[1]]},expected),'MULTILINE');
});

test('edited group discount V2 is a single negative display line and matches the real PHP contract',{skip:!available&&'PHP CLI not available'},()=>{
    drafts??=realDrafts();
    const {response,expected}=drafts.GRUP_DISCOUNT_V2;
    assert.equal(response.display_lines.length,2);
    assert.equal(response.display_lines[1].concept,'Descompte de grup aplicat');
    assert.equal(response.display_lines[1].total,'-36.00');
    assert.equal(response.totals.total,'144.00');
    assert.equal(ctx.uc004PreviewMismatch(response,expected),null);
    assert.equal(ctx.uc004PreviewMismatch({...response,display_lines:[response.display_lines[0],{...response.display_lines[1],total:'-26.00'}]},expected),'MULTILINE');
});
