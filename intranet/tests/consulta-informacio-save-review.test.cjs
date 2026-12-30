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
    const events=[],props={},calls=[],messages=[];
    const $=selector=>({length:1,val:()=>selector==='#consulta-alumne-note-text'?'':'new value',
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
    return {editor,c,events,props,calls,messages,save:()=>c.savePersonalEdit(),cancel:()=>c.cancelEdit(),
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
    f.save();assert.equal(f.calls.length,2);f.resolve({ok:true});assert.deepEqual(f.events[1],['open','17',false,'payment']);
    f=fixture('enrollment');f.save();f.stale();f.reject({status:503});assert.equal(f.editor.saveNeedsReview,undefined);
    assert.equal(f.events.length,0);
    f=fixture('general');f.save();f.reject({status:503});assert.equal(f.editor.saveReviewUncertain,true);
    assert.equal(f.props['#prisma-personal-save:disabled'],true);f.save();assert.equal(f.calls.length,1);
    f.cancel();assert.equal(f.events[0],'clear');assert.equal(f.events[1][0],'student');
    assert.equal(f.events[1][1],'TEST');assert.equal(f.events[1][4].review,true);
});
test('timeout is bounded for all personal administrative saves and other operations are unchanged',()=>{
    const write=vm.runInNewContext('('+fragment('function write(','function val(')+')',{api:'',csrf:'', $:{ajax:opts=>opts}});
    for(const scope of ['payment','enrollment','general']){
        const data={scope,id:'17',changes:{}};
        const opt=write('personal_save',data);
        assert.equal(opt.timeout,45000);assert.equal(opt.method,'POST');assert.deepEqual(JSON.parse(opt.data),data);
    }
    assert.equal(write('terms_confirm',{scope:'payment'}).timeout,0);
    assert.equal(write('identity_save',{scope:'enrollment'}).timeout,0);
});
test('unverified modal results guard navigation, tab switching, dismissal and the money workspace',()=>{
    const f=fixture('payment');f.save();f.reject({status:503});
    vm.runInContext(fragment('function navigationAllowed(','function trackModalMutation('),f.c);
    assert.equal(f.c.navigationAllowed(),false);
    assert.match(js,/!personalEditor\.saveNeedsReview && personalContextCurrent\(personalEditor\)/);
    assert.match(js,/personalEditor && personalEditor\.saveNeedsReview \? personalEditor\.saveNeedsReview/);
    assert.match(js,/personalEditor\.termsUncertain \|\| personalEditor\.saveNeedsReview/);
});
