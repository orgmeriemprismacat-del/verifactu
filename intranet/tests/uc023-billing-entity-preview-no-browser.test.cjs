'use strict';
const assert = require('node:assert/strict');
const reader = require('../public/js/uc023-billing-entity-preview.js');

function el(value = '') {
    const obj = {
        value, textContent: '', hidden: false, checked: false, children: [],
        handlers: {},
        addEventListener(type, cb) { this.handlers[type] = cb; },
        async fire(type) { if (!this.handlers[type]) throw new Error('Missing '+type); return this.handlers[type](); },
        appendChild(child) { this.children.push(child); if (this.value === '') this.value = child.value || ''; },
        removeChild(child) { this.children.splice(this.children.indexOf(child), 1); },
        get firstChild() { return this.children[0] || null; }
    };
    return obj;
}
const names = ['entity-search','entity-search-button','entity-status','saved-entity',
    'entity-preview','entity-fields','entity-missing','fiscal-confirmation','billing-mode'];
const nodes = Object.fromEntries(names.map(n => ['[data-uc023-'+n+']', el()]));
const get = key => nodes['[data-uc023-'+key+']'];
get('billing-mode').value = 'SAVED_ENTITY';
const host = {querySelector(selector) { return nodes[selector] || null; }};
const fakeDocument = {createElement() {return el();}};
const requests = [];
let handler = async body => {
    if (body.action === 'SEARCH') return {
        ok: true, read_only: true, fiscal_snapshot_confirmed: false,
        entities: [{id:17,name:'Entitat Sintètica',nif:'B00000000'}]
    };
    return {
        ok: true, read_only: true, fiscal_snapshot_confirmed: false,
        proposal: {
            entity_id: 17, status:'READ_ONLY_FISCAL_PROPOSAL',
            sif_snapshot_confirmed:false,can_issue_invoice:false,read_only:true,
            billing:{name:'Entitat Sintètica',nif:'B00000000',address:'Carrer 1',
                cp:'08000',city:'Barcelona',province:null,country:'ES'},
            missing_fields:['province']
        }
    };
};
const csrf='a'.repeat(64);
const client = reader.mount(host,csrf,async (url,opts) => {
    assert.equal(url,'/ajax/alumnes/uc023BillingEntityPreview.php');
    assert.equal(opts.method,'POST');
    assert.equal(opts.credentials,'same-origin');
    assert.equal(opts.headers['X-CSRF-Token'],csrf);
    const body=JSON.parse(opts.body);
    requests.push(body);
    return {status:200,json:async ()=>handler(body)};
},fakeDocument);
(async ()=>{
    get('entity-search').value = 'Entitat';
    await client.searchEntities();
    assert.equal(get('saved-entity').children.length,2);
    assert.equal(get('saved-entity').children[1].value,'17');
    get('saved-entity').value='17';
    await client.selectedEntity('17');
    assert.equal(get('entity-preview').hidden,false);
    assert.match(get('entity-fields').children[1].textContent,/Sintètica/);
    assert.equal(get('fiscal-confirmation').checked,false);
    assert.match(get('entity-missing').textContent,/province/);
    assert.equal(requests[0].action,'SEARCH');
    assert.equal(requests[1].action,'DETAIL');
    assert.deepEqual(Object.keys(requests[1]),['action','entity_id']);
    // A stale response to a prior entity cannot validate a newer selection.
    get('saved-entity').value='99';
    await client.selectedEntity('17');
    assert.equal(get('entity-preview').hidden,true);
    handler=async ()=>({
        ok:true,read_only:true,fiscal_snapshot_confirmed:true,
        proposal:{entity_id:17}
    });
    get('saved-entity').value='17';
    await client.selectedEntity('17');
    assert.equal(get('entity-preview').hidden,true);
    assert.match(get('entity-status').textContent,/No s’han pogut validar/);
    get('entity-search').value = 'x';
    await client.searchEntities();
    assert.match(get('entity-status').textContent,/2 i 80/);
    assert.equal(get('fiscal-confirmation').checked,false);
    console.log('UC023 entity browser fake: PASS (read-only, stale/forged preview rejected)');
})().catch(e=>{console.error(e);process.exitCode=1;});
