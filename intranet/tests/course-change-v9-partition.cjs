'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const source=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-canvi-curs.js'),'utf8');
const anchor='root.PrismaCourseChange={mount};';
assert.equal(source.split(anchor).length,2);
const scope={window:{}};
vm.runInNewContext(source.replace(anchor,'root.PrismaCourseChange={mount,partition,feePlan,adjustmentFlags,fiscalPlan,courseFirst,unpaidFiscalWork,paidFiscalWork};'),scope);
const partition=scope.window.PrismaCourseChange.partition;
let n=0;
for (const paid of [0,3000,6000,8000]) {
    for (const price of [2000,3000,4000,6000,9000]) {
        for (const fee of [0,1500]) {
            const due=price+fee-paid, excess=Math.max(0,-due);
            const choices=excess>0?['KEEP','REFUND_ALL','DECIDE_LATER','REFUND_PART']:['KEEP'];
            for (const choice of choices) {
                const part=choice==='REFUND_PART'?Math.floor(excess/2):0;
                const actual=partition(paid,price+fee,choice,part);
                const reserved=choice==='DECIDE_LATER'||choice==='REFUND_ALL'?excess:part;
                assert.equal(actual.due,due);
                assert.equal(actual.excess,excess);
                assert.equal(actual.pending,Math.max(0,due));
                assert.equal(actual.reserved_at_origin,reserved);
                assert.equal(actual.destination_paid+reserved,paid);
                assert.equal(actual.kept_at_destination,excess-reserved);
                if (choice==='REFUND_PART') {
                    for (const invalid of [-1,0,excess,excess+1]) assert.equal(partition(paid,price+fee,choice,invalid),null);
                }
                n++;
            }
        }
    }
}
console.log('PASS '+n+' private UI estimate partitions (no DOM/DB)');

const feePlan=scope.window.PrismaCourseChange.feePlan;
let fees=0;
for(const prior of [0,1500,2500]) {
    for(const increment of [0,1000,1500]) {
        const plan=feePlan(prior,increment);
        assert.equal(plan.fee_prior,prior);
        assert.equal(plan.fee_increment,increment);
        assert.equal(plan.fee,prior+increment);
        for(const price of [8000,10000,13000]) {
            for(const paid of [0,6000,11500,12500]) {
                const due=price+prior+increment-paid;
                const actual=partition(paid,price+plan.fee,due<0?'REFUND_ALL':'NONE',0);
                assert.equal(actual.due,due);
                assert.equal(actual.pending,Math.max(0,due));
                assert.equal(actual.refund,Math.max(0,-due));
                assert.equal(actual.destination_paid+actual.reserved_at_origin,paid);
                fees++;
            }
        }
    }
}
for(const [prior,increment] of [[-1,0],[1500,-1],[0,null],[1.5,0],[9999999999,1]]) {
    assert.equal(feePlan(prior,increment),null);
}
assert.equal(partition(11500,10000+feePlan(1500,1000).fee,'NONE',0).pending,1000);
assert.equal(partition(11500,10000+feePlan(1500,0).fee,'NONE',0).pending,0);
console.log('PASS '+fees+' successive-change fee estimates (no DOM/DB)');

const {adjustmentFlags,fiscalPlan}=scope.window.PrismaCourseChange;
for (const [price,fee,why,expected] of [
    [10000,2500,'',true],[10000,3000,'',false],[10000,1500,' ',false],
    [10000,1500,'Excepció',true],[10000,3000,'Ajust',true],
    [9900,2500,'',false],[9900,3000,'Justificació conjunta',true]
]) assert.equal(adjustmentFlags(price,10000,fee,2500,why).valid,expected);
const commercial={origin_price_cents:11500,origin_accumulated_fee_cents:1500};
assert.match(fiscalPlan({status:'NO_DOCUMENTS',incomplete:false,rows:[]},commercial,
    {price:9000,fee:2500,paid:0},'PAY_OPEN').text,/Sense factura prèvia.*classificació fiscal/);
assert.match(fiscalPlan({rows:[{}]},commercial,{price:9000,fee:2500,paid:0},'REVIEW').text,/desglossament/);
assert.doesNotMatch(fiscalPlan({rows:[{}]},commercial,{price:10000,fee:1500,paid:0},'REVIEW').text,/desglossament/);
console.log('PASS 7 adjustment and 3 fiscal-preview checks');

const courseFirst=scope.window.PrismaCourseChange.courseFirst;
let componentChecks=0;
for(const price of [0,8000,10000,13000])
    for(const fee of [0,1500,2500])
        for(const paid of [0,6000,8000,10000,11500,12500,15000]) {
            const c=courseFirst(price,fee,paid);
            assert.equal(c.course_paid+c.fee_paid+c.excess,paid);
            assert.equal(c.course_pending+c.fee_pending,Math.max(0,price+fee-paid));
            assert.equal(c.course_paid+c.course_pending,price);
            assert.equal(c.fee_paid+c.fee_pending,fee);
            if(c.fee_paid>0)assert.equal(c.course_pending,0);
            componentChecks++;
        }
for(const [price,fee,paid] of [[-1,0,0],[0,-1,0],[0,0,-1],[1.5,0,0],[9999999999,1,0]]) {
    assert.equal(courseFirst(price,fee,paid),null);componentChecks++;
}
assert.equal(courseFirst(10000,2500,0).fee_pending,2500);
assert.equal(courseFirst(10000,2500,11200).fee_pending,1300);
console.log('PASS '+(componentChecks+2)+' course-first fee projections (no DOM/DB)');

const {unpaidFiscalWork}=scope.window.PrismaCourseChange;
const fiscalWork={origin_id:7,destination_id:12,rectification_required:false,course_cents:8000,fee_cents:1500,total_cents:9500};
const staged={status:'PAID_DESTINATION_STAGED',target_id:12,manual_fiscal_review:true,unpaid_fiscal_work:fiscalWork};
assert.equal(unpaidFiscalWork(staged,7),fiscalWork);
assert.equal(unpaidFiscalWork({...staged,unpaid_fiscal_work:{...fiscalWork,rectification_required:true}},7).rectification_required,true);
assert.equal(unpaidFiscalWork({...staged,status:'COMPLETE'},7),null);
assert.equal(unpaidFiscalWork({...staged,manual_fiscal_review:false},7),null);
assert.equal(unpaidFiscalWork(staged,8),null);
assert.equal(unpaidFiscalWork({...staged,target_id:13},7),null);
for(const [k,v] of [['rectification_required','false'],['course_cents',8001],['fee_cents',0],['total_cents',9499],['origin_id',12],['destination_id',7]])
    assert.equal(unpaidFiscalWork({...staged,unpaid_fiscal_work:{...fiscalWork,[k]:v}},7),null);
for(const price of [6000,8000,10000]) {
    const w={...fiscalWork,rectification_required:true,course_cents:price,fee_cents:0,total_cents:price};
    const c={...staged,unpaid_fiscal_work:w};
    assert.equal(unpaidFiscalWork(c,7),w);
    assert.equal(unpaidFiscalWork({...c,unpaid_fiscal_work:{...w,rectification_required:false}},7),null);
    assert.equal(unpaidFiscalWork({...c,unpaid_fiscal_work:{...w,total_cents:price+1}},7),null);
}
const multiWork={...fiscalWork,rectification_required:true,rectification_count:2};
assert.equal(unpaidFiscalWork({...staged,unpaid_fiscal_work:multiWork},7),multiWork);
for(const v of [0,1,17,2.5,'2',null]) assert.equal(unpaidFiscalWork({...staged,unpaid_fiscal_work:{...multiWork,rectification_count:v}},7),null);
assert.equal(unpaidFiscalWork({...staged,unpaid_fiscal_work:{...multiWork,rectification_required:false}},7),null);
console.log('PASS 29 staged fiscal-work scope checks (no DOM/DB)');

const {paidFiscalWork}=scope.window.PrismaCourseChange;
let paidWorkChecks=0;
for(const course of [6000,8000,10000]) for(const fee of [0,1500]) for(const paid of [3000,6000,9500,12000]) {
    const total=course+fee,transfer=Math.min(paid,total);
    const paidWork={origin_id:7,destination_id:12,course_cents:course,fee_cents:fee,total_cents:total,
        paid_cents:paid,transfer_cents:transfer,pending_cents:total-transfer,reserved_at_origin_cents:paid-transfer};
    const c={status:'PAID_DESTINATION_STAGED',target_id:12,manual_fiscal_review:true,paid_fiscal_work:paidWork};
    assert.equal(paidFiscalWork(c,7),paidWork);paidWorkChecks++;
    for(const [k,v] of [['transfer_cents',transfer+1],['pending_cents',total-transfer+1],['reserved_at_origin_cents',paid-transfer+1],
        ['paid_cents',0],['fee_cents',-1],['total_cents',total+1],['destination_id',7]]) {
        assert.equal(paidFiscalWork({...c,paid_fiscal_work:{...paidWork,[k]:v}},7),null);paidWorkChecks++;
    }
    assert.equal(paidFiscalWork({...c,status:'COMPLETE'},7),null);paidWorkChecks++;
    assert.equal(paidFiscalWork({...c,manual_fiscal_review:false},7),null);paidWorkChecks++;
    assert.equal(paidFiscalWork(c,8),null);paidWorkChecks++;
}
console.log('PASS '+paidWorkChecks+' staged paid fiscal-work checks (no DOM/DB)');

for(const part of [1,600,1499]){
    const split=partition(12000,10500,'REFUND_PART_HOLD',part);
    assert.equal(split.refund,part);
    assert.equal(split.reserved_at_origin,1500);
    assert.equal(split.destination_paid,10500);
    assert.equal(split.kept_at_destination,0);
}
for(const part of [-1,0,1.2,1500,1501])assert.equal(partition(12000,10500,'REFUND_PART_HOLD',part),null);
console.log('PASS partial refund proposal with full FAC044 hold');

const linkedHold=partition(12000,10500,'LINK_HOLD',0);
assert.equal(linkedHold.refund,0);
assert.equal(linkedHold.destination_paid,10500);
assert.equal(linkedHold.reserved_at_origin,1500);
assert.equal(linkedHold.kept_at_destination,0);
console.log('PASS linked hold without invoice overpayment');
const multiPaidWork={origin_id:7,destination_id:12,course_cents:6000,fee_cents:500,total_cents:6500,paid_cents:5000,
    transfer_cents:5000,pending_cents:1500,reserved_at_origin_cents:0,rectification_count:2};
const multiPaidStatus={status:'PAID_DESTINATION_STAGED',target_id:12,manual_fiscal_review:true,paid_fiscal_work:multiPaidWork};
assert.equal(paidFiscalWork(multiPaidStatus,7),multiPaidWork);
for(const n of [0,1,17,2.1,'2'])assert.equal(paidFiscalWork({...multiPaidStatus,paid_fiscal_work:{...multiPaidWork,rectification_count:n}},7),null);
console.log('PASS partial multi-first-fee staged fiscal instructions');
const mixedPaidWork={...multiPaidWork,unfunded_count:1};
assert.deepEqual(paidFiscalWork({...multiPaidStatus,paid_fiscal_work:mixedPaidWork},7),mixedPaidWork);
for(const n of [0,2,-1,1.5,'1',null])assert.equal(paidFiscalWork({...multiPaidStatus,paid_fiscal_work:{...mixedPaidWork,unfunded_count:n}},7),null);
console.log('PASS mixed paid/unpaid exact staged counts');
