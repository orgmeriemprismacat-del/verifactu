'use strict';
// Exercise the real editor with synthetic deferred transport; no live student data.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const source=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
const editor=source.slice(source.indexOf('    function startIdentityPreview('),source.indexOf('    function startPersonalEdit('));
const old={dni:'12345678Z',correu:'old@example.test'}, future={dni:'00000000T',correu:'new@example.test'};
function fixture(projection=false){
    const made=[],requests=[],refreshes=[],selectors=new Map();
    class Element{
        constructor(key){this.key=key;this.length=1;this.props={};this.handlers={};this.children=[];this.visible=true;this.value='';made.push(this);}
        val(v){if(v===undefined)return this.value;this.value=v;return this;}
        text(v){if(v===undefined)return this.value;this.value=v;return this;}
        attr(){return this;}
        prop(k,v){if(v===undefined)return this.props[k];this.props[k]=v;return this;}
        on(k,fn){this.handlers[k]=fn;return this;}
        hide(){this.visible=false;return this;}
        show(){this.visible=true;return this;}
        empty(){this.value='';return this;}
        append(...kids){this.children.push(...kids);return this;}
        find(key){
            if(key!=='input')return this;
            const walk=nodes=>nodes.flatMap(n=>[n,...walk(n.children||[])]);
            const els=walk(this.children).filter(n=>n.key.startsWith('<input'));
            return {on(k,fn){els.forEach(e=>e.on(k,fn));return this;},
                prop(k,v){els.forEach(e=>e.prop(k,v));return this;}};
        }
        add(other){const a=this;return {prop(k,v){a.prop(k,v);other.prop(k,v);return this;},add(n){return {prop(k,v){a.prop(k,v);other.prop(k,v);n.prop(k,v);return this;}};}};}
        click(){this.handlers.click?.();}
    }
    function $(key){if(key.startsWith('<'))return new Element(key);if(!selectors.has(key))selectors.set(key,new Element(key));return selectors.get(key);}
    $.extend=Object.assign;
    $('#dades-personals #id-cercat').text('17');
    function defer(action,command){
        const cb={good:[],bad:[],end:[]};
        const d={action,command,done(fn){cb.good.push(fn);return d;},fail(fn){cb.bad.push(fn);return d;},always(fn){cb.end.push(fn);return d;},
            resolve(data){cb.good.forEach(fn=>fn(data));cb.end.forEach(fn=>fn());},
            reject(){cb.bad.forEach(fn=>fn({},'error'));cb.end.forEach(fn=>fn());}};
        requests.push(d);return d;
    }
    const ctx={ $,currentDni:old.dni,canEdit:true,personalEditor:null,personalSaveInFlight:false,navigationVersion:3,academicDetailVersion:2,
        academicDetailActive:true,academicEnrollmentId:'17',personalReadRequest:null,window:{confirm:()=>true},
        mutationBusy:()=>ctx.personalSaveInFlight,notice(){},expandProfileSection(){},
        personalContextCurrent:c=>ctx.personalEditor===c&&ctx.currentDni===c.dni&&ctx.navigationVersion===c.navigation,
        clearPersonalEditor(){ctx.personalEditor=null;},errorMessage:(_,fallback)=>fallback,enableVisibleEditors(){},
        read:defer,write:defer,showStudent(...args){refreshes.push(args);}};
    vm.runInNewContext(editor,ctx);
    const current=projection?{...old,document_type:'DNI',issuer_country:'ES'}:old;
    const target=projection?{...future,document_type:'DNI',issuer_country:'ES'}:future;
    const meta=projection?{mode:'ACADEMIC_PROJECTION',historical_dni:old.dni}:{};
    ctx.startIdentityPreview('general',projection);
    assert.equal(requests[0].action,projection?'identity_projection_fields':'identity_fields');
    const result={...meta,ok:true,id:'17',scope:'general',can_save:false,current,limits:{dni:10,correu:80},document_editable:true};
    requests[0].resolve(result);
    const inputs=made.filter(e=>e.key.startsWith('<input'));
    const control=text=>made.find(e=>e.key.startsWith('<button')&&e.value===text);
    const check=control('Comprova la proposta'),save=control('Desa la correcció'),cancel=control('Tanca la revisió');
    inputs[0].val(future.dni);inputs[1].val(future.correu);inputs[projection?4:2].val('correcció');
    let preview=()=>{check.click();return requests.at(-1);};
    const reply={...meta,ok:true,id:'17',scope:'general',can_save:true,blockers:[],proposed:target,ticket:'opaque'};
    return {ctx,requests,refreshes,check,save,cancel,inputs,preview,reply,status:made.find(e=>e.key.includes('role="status"'))};
}
{
    const f=fixture();
    f.preview().resolve({...f.reply,can_save:false,blockers:['PAY_I_AUDITORIA_PENDENTS']});
    assert.equal(f.save.visible,false);f.save.click();assert.equal(f.requests.length,2);
    f.preview().resolve(f.reply);assert.equal(f.save.visible,true);
    f.inputs[0].handlers.input?.();assert.equal(f.save.visible,false);f.save.click();assert.equal(f.requests.length,3);
    f.preview().resolve(f.reply);f.save.click();assert.equal(f.ctx.personalSaveInFlight,true);
    const write=f.requests.at(-1);assert.equal(write.action,'identity_save');assert.equal(write.command.ticket,'opaque');
    f.save.click();f.cancel.click();assert.equal(f.requests.at(-1),write);assert(f.ctx.personalEditor);
    write.resolve({ok:true,saved:true,id:'17',scope:'general',current:future});
    assert.equal(f.ctx.personalSaveInFlight,false);assert.equal(f.ctx.personalEditor,null);
    assert.equal(f.refreshes[0][0],future.dni);
}
{
    const f=fixture();const p=f.preview();f.ctx.navigationVersion++;
    p.resolve(f.reply);assert.equal(f.save.visible,false);f.save.click();assert.equal(f.requests.length,2);
}
{
    const f=fixture();f.preview().resolve(f.reply);f.save.click();
    f.requests.at(-1).reject();assert(f.ctx.personalEditor.conflict);assert.equal(f.check.props.disabled,true);
    f.save.click();assert.equal(f.requests.length,3);assert.equal(f.refreshes.length,0);f.cancel.click();assert.equal(f.ctx.personalEditor,null);
}
{
    const f=fixture();f.preview().resolve(f.reply);f.save.click();
    f.requests.at(-1).resolve({ok:true,saved:true,id:'18',scope:'general',current:future});
    assert(f.ctx.personalEditor.conflict);assert.equal(f.refreshes.length,0);
}
{
    const f=fixture();f.preview().resolve({...f.reply,pay_contact:'AUTHORIZED',requires_pay_otp:true});
    assert.match(f.status.value,/contacte pagador autoritzat no canvia/);
    f.preview().resolve({...f.reply,pay_contact:'REVOKED',requires_pay_otp:false});
    assert.match(f.status.value,/continua revocat/);
    f.preview().resolve({...f.reply,pay_contact:'ACADEMIC',requires_pay_otp:true});
    assert.match(f.status.value,/tornar a verificar l’accés PAY/);
}
console.log('Identity UI: blocked preview, invalidated review, stale AJAX, single submit, reload/new DNI, uncertain result PASS');

{
    const f=fixture(true);
    const preview=f.preview();
    assert.equal(preview.action,'identity_projection_preview');
    assert.equal(preview.command.proposed.document_type,'DNI');
    preview.resolve(f.reply);
    f.save.click();
    const save=f.requests.at(-1);
    assert.equal(save.action,'identity_projection_save');
    save.resolve({ok:true,saved:true,id:'17',scope:'general',mode:'ACADEMIC_PROJECTION',
        historical_dni:old.dni,current:f.reply.proposed});
    assert.equal(f.refreshes[0][0],old.dni,'projection never routes financial reads by corrected DNI');
}
{
    const f=fixture(true);
    const preview=f.preview();
    f.ctx.navigationVersion++;
    preview.resolve(f.reply);
    assert.equal(f.save.visible,false,'stale academic projection cannot enable save');
}
