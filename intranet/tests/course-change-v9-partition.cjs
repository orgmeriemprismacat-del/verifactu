'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const source=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-canvi-curs.js'),'utf8');
const anchor='root.PrismaCourseChange={mount};';
assert.equal(source.split(anchor).length,2);
const scope={window:{}};
vm.runInNewContext(source.replace(anchor,'root.PrismaCourseChange={mount,partition};'),scope);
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
