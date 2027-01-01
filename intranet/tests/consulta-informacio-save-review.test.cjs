const test = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const vm = require('node:vm');
const js = readFileSync(join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
const fragment = (start,end) => {
    const a=js.indexOf(start), b=js.indexOf(end,a);
    assert.ok(a>=0 && b>a, `${start}..${end}`);
    return js.slice(a,b).trim();
};
function fixture(scope,infoTab='1') {
    let finishes,success,failure, current=true;
    const events=[],props={},calls=[],messages=[],values={},validity={};
    const $=selector=>({length:1,0:{validity:{valid:validity[selector]!==false}},val:()=>selector==='#consulta-alumne-note-text'?'':(Object.hasOwn(values,selector)?values[selector]:'new value'),
        prop(key,value){selector.split(',').forEach(part=>props[part.trim()+':'+key]=value);return this;},
        text(value){props[selector+':text']=value;return this;}});
    const editor={scope,infoTab,id:'17',dni:'TEST',section:{find:$},fields:[{key:'obs',old:'old',multiline:false}]};
    if(scope==='enrollment')editor.editToken='a'.repeat(64);
    const c=vm.createContext({$,personalEditor:editor,personalSaveInFlight:false,noteMutationInFlight:false,
        canEdit:true,mutationBusy:()=>false,academicModal:()=>({find:()=>({length:0})}),noteUncertain:false,window:{confirm:()=>true},personalContextCurrent:ctx=>current&&c.personalEditor===ctx,
        personalStatus:(message,error)=>messages.push({message,error}),
        clearPersonalEditor(){events.push('clear');c.personalEditor=null;},
        enableVisibleEditors(){},syncNoteControls(){},refreshOnClose:false,
        notice:(...args)=>events.push(['notice',...args]),
        showStudent:(...args)=>events.push(['student',...args]),
        openAcademicDetail:(...args)=>events.push(['open',...args]),
        write(action,payload){calls.push([action,payload]);return {done(fn){success=fn;return this;},
            fail(fn){failure=fn;return this;},always(fn){finishes=fn;return this;}};}
    });
    // Execute the actual runtime functions and delegated Cancel·la handler.
    vm.runInContext(fragment('function errorMessage(','function request(')+'\n'+
        fragment(js.includes('function markModalPersonalSaveReview(')?'function markModalPersonalSaveReview(':'function savePersonalEdit(','function academicModal('),c);
    const cancelStart="$(document).on('click', '#prisma-personal-cancel', function () {";
    const cancel=fragment(cancelStart,"$('.mainpanel').on('click', '#resultats-cerca .v12-scoped-info'");
    vm.runInContext('var cancelEdit = '+cancel.slice(cancel.indexOf('function ()'),cancel.lastIndexOf('});')+1)+';',c);
    return {editor,c,events,props,calls,messages,values,validity,save:()=>c.savePersonalEdit(),cancel:()=>c.cancelEdit(),
        resolve(reply){success(reply);finishes();},reject(xhr){failure(xhr);finishes();},stale(){current=false;}};
}
test('lost or malformed modal write response locks the draft and never replays the POST',()=>{
    const scenarios=[f=>f.reject({status:0}),f=>f.reject({status:200}),f=>f.reject({status:503,responseJSON:{message:'Ref. TEST'}}),
        f=>f.resolve(null),f=>f.resolve({ok:false})];
    for(const scope of ['payment','enrollment'])for(const respond of scenarios) {
        const f=fixture(scope,'2');f.save();assert.equal(f.calls.length,1);
        assert.equal(f.c.personalSaveInFlight,true);f.cancel();assert.equal(f.events.length,0);
        respond(f);assert.equal(f.c.personalSaveInFlight,false);assert.equal(f.editor.saveReviewUncertain,true);
        assert.equal(f.props['#prisma-personal-save:disabled'],true);
        assert.equal(f.props['.prisma-personal-control:disabled'],true);
        assert.equal(f.props['#prisma-personal-cancel:disabled'],false);
        assert.equal(f.props['#prisma-personal-cancel:text'],'Torna a consultar');
        assert.match(f.messages.at(-1).message,/Resultat de l’edició no confirmat/);
        f.save();assert.equal(f.calls.length,1);f.cancel();assert.equal(f.calls.length,1);
        assert.equal(f.c.refreshOnClose,true);assert.equal(f.events[0],'clear');
        const [action,id,kind,tab,receipt]=f.events[1];
        assert.deepEqual([action,id,kind,tab],['open','17',false,scope==='payment'?'payment':'enrollment']);
        assert.equal(receipt.review,true);assert.match(receipt.text,/no confirmat/);
    }
});
test('409 refreshes the same tab, retains the server reference, and never shows the stale snapshot',()=>{
    for(const [scope,tab] of [['payment','payment'],['enrollment','identity']]){
        const f=fixture(scope);f.save();f.reject({status:409,responseJSON:{message:'Ref. TEST'}});
        assert.equal(f.editor.saveReviewUncertain,false);assert.match(f.messages.at(-1).message,/Ref\. TEST/);
        f.cancel();assert.equal(f.events[1][3],tab);assert.equal(f.calls.length,1);
        assert.match(f.events[1][4].text,/ha canviat/);
    }
});
test('known validation rejection stays editable; stale callbacks and successful saves retain their existing contract',()=>{
    let f=fixture('payment');f.save();f.reject({status:422,responseJSON:{message:'Revisa el format'}});
    assert.equal(f.editor.saveNeedsReview,undefined);assert.equal(f.props['#prisma-personal-save:disabled'],false);
    assert.equal(f.props['.prisma-personal-control:disabled'],false);assert.equal(f.messages.at(-1).message,'Revisa el format');
    f.save();assert.equal(f.calls.length,2);f.resolve({ok:true});assert.deepEqual(f.events[1].slice(0,4),['open','17',false,'payment']);
    assert.equal(f.events[1][4].review,false);assert.match(f.events[1][4].text,/desades correctament/);
    f=fixture('enrollment');f.save();f.stale();f.reject({status:503});assert.equal(f.editor.saveNeedsReview,undefined);
    assert.equal(f.events.length,0);
    f=fixture('general');f.save();f.reject({status:503});assert.equal(f.editor.saveReviewUncertain,true);
    assert.equal(f.props['#prisma-personal-save:disabled'],true);f.save();assert.equal(f.calls.length,1);
    f.cancel();assert.equal(f.events[0],'clear');assert.equal(f.events[1][0],'student');
    assert.equal(f.events[1][1],'TEST');assert.equal(f.events[1][4].review,true);
});
test('administrative, identity and PAY requests have bounded waits',()=>{
    const write=vm.runInNewContext('('+fragment('function write(','function val(')+')',{api:'',csrf:'', $:{ajax:opts=>opts}});
    for(const scope of ['payment','enrollment','general']){
        const data={scope,id:'17',changes:{}};
        const opt=write('personal_save',data);
        assert.equal(opt.timeout,45000);assert.equal(opt.method,'POST');assert.deepEqual(JSON.parse(opt.data),data);
    }
    assert.equal(write('terms_preview',{id:'17',command:{}}).timeout,25000);
    assert.equal(write('terms_confirm',{id:'17',command:{},ticket:'same.key'}).timeout,45000);
    const read=vm.runInNewContext('('+fragment('function read(action,','function readList(')+')',{api:'',csrf:'', $:{ajax:opts=>opts}});
    for(const prefix of ['identity_','identity_projection_']){
        for(const scope of ['general','enrollment']){
            assert.equal(write(prefix+'save',{scope}).timeout,45000);
            for(const step of ['fields','preview'])assert.equal(read(prefix+step,{scope}).timeout,25000);
        }
    }
    assert.equal(write('payer_v2',{scope:'enrollment'}).timeout,0);
    for(const op of ['open','preview','link','withdraw_preview','entity_detail','search','fiscal_page'])
        assert.equal(write('payer_v2',{op}).timeout,25000);
    assert.equal(write('payer_v2',{op:'confirm',ticket:'original'}).timeout,45000);
});
test('unverified modal results guard navigation, tab switching, dismissal and the money workspace',()=>{
    const f=fixture('payment');f.save();f.reject({status:503});
    vm.runInContext(fragment('function navigationAllowed(','function trackModalMutation('),f.c);
    assert.equal(f.c.navigationAllowed(),false);
    assert.match(js,/!personalEditor\.saveNeedsReview && personalContextCurrent\(personalEditor\)/);
    assert.match(js,/personalEditor && personalEditor\.saveNeedsReview \? personalEditor\.saveNeedsReview/);
    assert.match(js,/personalEditor\.termsUncertain \|\| personalEditor\.saveNeedsReview/);
});


test('acknowledged modal saves re-read the exact same enrollment tab with an in-modal receipt',()=>{
    for (const [scope,infoTab,tab] of [['enrollment','1','identity'],['enrollment','2','enrollment'],['payment','3','payment']]) {
        const f=fixture(scope,infoTab);f.save();assert.equal(f.calls.length,1);
        f.resolve({ok:true});
        assert.equal(f.c.personalSaveInFlight,false);assert.equal(f.c.refreshOnClose,true);
        assert.equal(f.events[0],'clear');assert.deepEqual(f.events[1].slice(0,4),['open','17',false,tab]);
        assert.equal(f.events[1][4].review,false);assert.match(f.events[1][4].text,/desades correctament/);
        assert.equal(f.events.some(e=>Array.isArray(e)&&e[0]==='student'),false);
        assert.equal(f.calls.length,1);
    }
});
test('native reclamation datetime preserves seconds, empty intent and unchanged WEB bytes',()=>{
    const selector='#prisma-personal-data_reclamacio';
    const f=fixture('payment');f.editor.fields=[{key:'data_reclamacio',old:'2026-12-30 14:35:00',multiline:false}];
    f.values[selector]='2026-12-30T14:35';f.save();assert.equal(f.calls.length,0);assert.match(f.messages.at(-1).message,/No hi ha canvis/);
    f.values[selector]='2026-12-31T02:05:19';f.save();assert.equal(f.calls.length,1);
    assert.equal(f.calls[0][1].changes.data_reclamacio.old,'2026-12-30 14:35:00');
    assert.equal(f.calls[0][1].changes.data_reclamacio.value,'2026-12-31 02:05:19');
    const clear=fixture('payment');clear.editor.fields=f.editor.fields;clear.values[selector]='';clear.save();
    assert.equal(clear.calls[0][1].changes.data_reclamacio.value,'');
    const absent=fixture('payment');absent.editor.fields=[{key:'data_reclamacio',old:null,multiline:false}];absent.values[selector]='';absent.save();assert.equal(absent.calls.length,0);
    const invalid=fixture('payment');invalid.editor.fields.push(...f.editor.fields);invalid.values[selector]='';invalid.validity[selector]=false;
    invalid.save();assert.equal(invalid.calls.length,0);assert.match(invalid.messages.at(-1).message,/data i hora/);
    invalid.validity[selector]=true;invalid.values[selector]='2026-12-31T02:';invalid.save();assert.equal(invalid.calls.length,0);
    assert.match(js,/type:'datetime-local',step:'1'/);
    assert.match(js,/var value = personalDraftValue\(f, \$\('#prisma-personal-' \+ f.key\)\)/);
});
test('eligible PAY proposal is not suppressed just because all administrative fields are read-only',()=>{
    const editor=fragment('function startPersonalEdit(','function markModalPersonalSaveReview(');
    assert.ok(editor.includes("if (scope === 'payment' && window.PrismaPaymentPreview)"));
    assert.ok(editor.includes("$('#prisma-personal-save').prop('disabled', !context.fields.length)"));
    assert.ok(editor.indexOf('PrismaPaymentPreview.mount')>editor.indexOf('response.fields.forEach'));
    assert.match(fragment('function arrangeInfoPayment(','function infoEditorAllowsTab('),/\[data-terms="1"\]/);
});
test('payment proposal stays frozen during administrative save and uncertain outcome',()=>{
    const key='.v3-proposal :input:enabled:disabled';
    for (const status of [422,409,503]) {
        const f=fixture('payment');
        f.save();
        assert.equal(f.props[key],true);
        f.reject({status});
        assert.equal(f.props[key],status!==422);
    }
    const other=fixture('enrollment');
    other.save();
    assert.equal(other.props[key],undefined);
});

test('identity return accepts the exact standard or recovery row and rejects mismatches',()=>{
    const matches=vm.runInNewContext('('+fragment('function matchesInfoResume(','function showStudent(')+')');
    const row=(name,id,data,disabled=false)=>({id,disabled,classList:{contains:n=>n===name},
        getAttribute:key=>key==='data-enrollment-id'?data:null});
    assert.equal(matches(row('cns-academic-enrollment','info-academic-17'),'17'),true);
    assert.equal(matches(row('v12-scoped-info','scope-info-17','17'),'17'),true);
    assert.equal(matches(row('v12-scoped-info','scope-info-17','18'),'17'),false);
    assert.equal(matches(row('v12-scoped-info','scope-info-18','17'),'17'),false);
    assert.equal(matches(row('v12-scoped-info','scope-info-17','17',true),'17'),false);
    assert.equal(matches(row('cns-academic-enrollment','info-academic-0'),'0'),false);
    assert.match(js,/matchesInfoResume\(this, resume.id\)/);
});
