'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
let pass = 0;
const check = (condition, label) => {assert.ok(condition, label); console.log(`PASS ${label}`); pass++;};
class Element {
  constructor() {this.children = []; this.listeners = {}; this.dataset = {}; this.disabled = false; this.hidden = false; this.textContent = '';}
  addEventListener(type, fn) {this.listeners[type] = fn;}
  append(child) {this.children.push(child);}
  replaceChildren(...children) {this.children = children;}
  querySelectorAll() {return this.children.flatMap(child => [child, ...child.querySelectorAll()]);}
  async emit(type) {if (this.listeners[type]) await this.listeners[type]({preventDefault(){}});}
}
const flush = async () => {for(let i=0;i<10;i++) await new Promise(resolve => setImmediate(resolve));};
async function setup(manage = true) {
  const nodes = Object.fromEntries(['reconciliation-app','comparison','message','compare','preview','runs','items','refresh','recovery','retry-command'].map(name => [name,new Element()]));
  const root = nodes['reconciliation-app'];
  root.dataset = {csrf:'trusted-token', canManage:manage?'1':'0'};
  root.children = Object.entries(nodes).filter(([key])=>key!=='reconciliation-app').map(([,value])=>value);
  nodes.comparison.elements = {ids:{value:'1,2'},reason:{value:'MANUAL_RECONCILIATION'}};
  const store = new Map();
  const requests = [];
  let uncertain = false;
  const fetch = async (url, options) => {
    const request = JSON.parse(options.body); requests.push({request,options});
    let body;
    switch (request.action) {
      case 'list': body={ok:true,runs:[]}; break;
      case 'preview': body={ok:true,preview:true,input_hash:'a'.repeat(64),snapshot:{enrollments:[{differences:['SYNC_PENDING']}]}}; break;
      case 'compare': body={ok:true,uuid_run:'run-1'}; break;
      case 'view': body={ok:true,items:[{UUID_ITEM:'item-1', SOURCE_REFERENCE:'INSCRIPCIO:1',DIFFERENCE_CODE:'SYNC_PENDING',RESOLUTION_STATUS:'PENDING'}]}; break;
      case 'resolve': if (uncertain) {uncertain=false;throw new Error('Connection lost');} body={ok:true,status:'RESOLVED'}; break;
      default: throw new Error('Unexpected request');
    }
    return {ok:true,json:async()=>body};
  };
  let sequence=0;
  const context={document:{querySelector:selector=>nodes[selector.slice(1)],createElement:()=>new Element()},
    fetch,crypto:{randomUUID:()=>`command-${++sequence}`},
    sessionStorage:{getItem:key=>store.get(key)||null,setItem:(key,value)=>store.set(key,value),removeItem:key=>store.delete(key)}};
  vm.runInNewContext(fs.readFileSync(__dirname+'/../public/sif/reconciliacio/app.js','utf8'),context);
  await flush();
  return {nodes,requests,store,uncertain:()=>{uncertain=true;}};
}
(async () => {
  const app = await setup();
  check(app.requests[0].request.action==='list','panel loads current runs');
  check(app.nodes.compare.disabled,'comparison requires a preview');
  await app.nodes.comparison.emit('submit'); await flush();
  check(!app.nodes.compare.disabled && app.nodes.preview.textContent.includes('1 causes'),'preview enables confirmation and shows differences');
  check(app.requests.every(row=>row.options.headers['X-CSRF-Token']==='trusted-token'),'all actions send trusted CSRF token');
  await app.nodes.compare.emit('click'); await flush();
  const compare = app.requests.find(row=>row.request.action==='compare').request;
  check(compare.expected_hash==='a'.repeat(64) && compare.enrollment_ids.join(',')==='1,2','confirmation sends the exact preview fingerprint and scope');
  check(app.nodes.compare.disabled,'completed comparison invalidates old preview');
  check(app.nodes.items.children.length===1,'run view displays pending divergence');
  const repair = app.nodes.items.children[0].children.find(child=>child.textContent==='Reparar resum i verificar');
  app.uncertain(); await repair.emit('click'); await flush();
  const pending=JSON.parse(app.store.get('uc082-command'));
  check(pending.resolution==='SYNC_SUMMARY' && !app.nodes.recovery.hidden,'uncertain repair preserves the command and displays recovery');
  await app.nodes['retry-command'].emit('click'); await flush();
  const resolutions=app.requests.filter(row=>row.request.action==='resolve');
  check(resolutions.length===2 && resolutions[0].request.command_key===resolutions[1].request.command_key,'recovery retries exactly the same command');
  check(!app.store.has('uc082-command') && app.nodes.recovery.hidden,'acknowledged resolution clears local recovery state');
  await app.nodes.comparison.emit('submit'); await flush();
  await app.nodes.comparison.emit('input');
  check(app.nodes.compare.disabled,'editing scope invalidates the preview');
  const reader=await setup(false);
  await reader.nodes.comparison.emit('submit'); await flush();
  check(reader.nodes.compare.disabled,'read-only actor cannot confirm from the panel');
  const before=reader.requests.length;
  reader.nodes.comparison.elements.ids.value='0,not-an-id';
  await reader.nodes.comparison.emit('submit'); await flush();
  check(reader.requests.length===before,'invalid scope is rejected before fetch');
  console.log(`UC082 panel: ${pass} PASS`);
})().catch(error=>{console.error(error);process.exitCode=1;});
