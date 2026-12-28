'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-genera-factura-abans-pagar.js'),'utf8');

// Exercise the actual render and change handlers, without performing AJAX or fiscal actions.
function harness(){
    const nodes=[];
    class Element {
        constructor(markup){this.markup=markup;this.attrs={};this.props={};this.children=[];this.handlers={};nodes.push(this);}
        attr(key,value){if(typeof key==='object')Object.assign(this.attrs,key);else this.attrs[key]=value;return this;}
        prop(key,value){this.props[key]=value;return this;}
        addClass(value){this.className=value;return this;}
        append(...children){this.children.push(...children);return this;}
        text(value){this.label=value;return this;}
        val(value){if(arguments.length){this.value=value;return this;}return this.value;}
        on(event,callback){this.handlers[event]=callback;return this;}
        empty(){this.children=[];return this;}
        trigger(event){this.handlers[event]?.();return this;}
    }
    // Minimal inert DOM fixture for the canonical review renderer. Actual
    // browser rendering and CSP verification are separate DEV checks.
    const element=(tag,attrs={},children=[])=>({nodeType:1,tagName:tag.toUpperCase(),attrs,childNodes:children,
        getAttribute(k){return this.attrs[k]??null;},setAttribute(k,v){this.attrs[k]=v;},appendChild(n){this.childNodes.push(n);}});
    const textNode=v=>({nodeType:3,textContent:v});
    const document={createTextNode:textNode,createElement(tag){
        const el=element(tag);
        if(tag==='template')Object.defineProperty(el,'innerHTML',{set(html){el.content={childNodes:[
            element('div',{style:'background:#edf1f5;padding:16px 8px;font:14px/1.6 Arial,Helvetica,sans-serif;color:#293747'},[textNode(html.includes('Mostra')?'Mostra del SIF':'Text')]),
            element('script',{},[textNode('bad')]),element('a',{href:'https://example.invalid/',onclick:'bad',style:'position:fixed'},[textNode('Enllaç')])
        ]};}});
        return el;
    }};
    const context=vm.createContext({$:value=>typeof value==='function'?undefined:new Element(value),window:{addEventListener(){}},document});
    vm.runInContext(src,context);
    return {nodes,context,render(response){const wrapper=new Element('<div>');context.renderUc004MailPreview(response,wrapper);
        return nodes.find(x=>x.attrs.id==='uc004-mail-destination');},choice(){return JSON.parse(JSON.stringify(vm.runInContext('uc004MailChoice',context)));}};
}
const hash='a'.repeat(64), none={fingerprint:'b'.repeat(64)};
const mail={fingerprint:hash,to:'contact@example.invalid',subject:'Factura',copy:'archive@example.invalid',html:'<p>Mostra del SIF</p>',text:'Mostra'};
test('direct review rebuilds inert styled canonical mail and binds the chosen fingerprint',()=>{
    const h=harness();const select=h.render({mail_delivery_available:true,mail_previews:{CONTACT:mail,NONE:none}});
    assert.equal(h.choice(),null);
    select.val('CONTACT').trigger('change');
    assert.deepEqual(h.choice(),{destination:'CONTACT',fingerprint:hash});
    const frame=h.nodes.find(x=>x.markup?.className==='uc004-mail-frame uc004-mail-html').markup;
    assert.match(frame.childNodes[0].className,/uc004-mail-style-/);
    assert.equal(frame.childNodes[0].childNodes[0].textContent,'Mostra del SIF');
    assert.deepEqual(frame.childNodes.map(n=>n.tagName),['DIV','SPAN']);
    assert.equal(frame.childNodes[1].attrs.href,undefined);
    assert.equal(frame.childNodes[1].attrs.onclick,undefined);
    assert.equal(frame.childNodes[1].className,undefined);
    select.val('NONE').trigger('change');
    assert.deepEqual(h.choice(),{destination:'NONE',fingerprint:none.fingerprint});
    select.val('').trigger('change');assert.equal(h.choice(),null);
});
test('delivery disabled: no automatic opt-out and no actionable email destination',()=>{
    const h=harness();const select=h.render({mail_delivery_available:false,mail_previews:{CONTACT:mail,NONE:none}});
    assert.equal(h.choice(),null);
    assert.deepEqual(select.children.map(x=>x.value),['','NONE']);
    assert.ok(h.nodes.find(x=>x.markup?.className==='uc004-mail-frame uc004-mail-html'));
    select.val('CONTACT').trigger('change');assert.equal(h.choice(),null);
    select.val('NONE').trigger('change');assert.equal(h.choice().destination,'NONE');
});
test('missing HTML or signature cannot be accepted and an explicit NONE remains available',()=>{
    const h=harness();const select=h.render({mail_delivery_available:true,mail_previews:{CONTACT:{...mail,html:''},GESTIO:{...mail,fingerprint:'invalid'},NONE:none}});
    assert.deepEqual(select.children.map(x=>x.value),['','NONE']);
    select.val('CONTACT').trigger('change');assert.equal(h.choice(),null);
    select.val('NONE').trigger('change');assert.equal(h.choice().destination,'NONE');
});
test('postcommit feedback distinguishes reservation, explicit no-mail and unknown result',()=>{
    const {context:c}=harness();
    assert.match(c.uc004IssuedMailStatus({status:'QUEUED'}),/reservat/);
    assert.match(c.uc004IssuedMailStatus({status:'NOT_REQUESTED',destination:'NONE'}),/decisió confirmada/);
    assert.match(c.uc004IssuedMailStatus({status:'REVIEW_REQUIRED'}),/revisar/);
    assert.match(c.uc004IssuedMailStatus(undefined),/no acreditat/);
    assert.match(c.uc004IssuedLinkStatus({state:'ACTIVE'}),/publicat/);
    assert.match(c.uc004IssuedLinkStatus({state:'REVIEW_REQUIRED'}),/revisar/);
    assert.match(c.uc004IssuedLinkStatus({state:'REVOKED'}),/revocat/);
    assert.match(c.uc004IssuedLinkStatus({state:'PENDING'}),/conciliació/);
    assert.match(c.uc004IssuedLinkStatus({state:'SETTLED'}),/liquidat/);
    assert.match(c.uc004IssuedLinkStatus(undefined),/no acreditat/);
    assert.doesNotMatch(c.uc004IssuedLinkStatus({state:'ACTIVE',url:'https://example.invalid/#token'}),/token|https/);
});

