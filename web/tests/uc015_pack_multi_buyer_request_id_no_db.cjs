'use strict';
// UC015: distinct buyers of the same PACK in one browser tab must not
// reuse an ACKed requestId. Uncertain writes must never mint a new RID.
// Pure Node/VM tests: no HTTP, DB, SMTP, tokens or personal data.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');
const source = fs.readFileSync(sourcePath(path.join(__dirname, '..',
  'js1619773569', 'mostrarInscripcioPack.min.js')), 'utf8');
const php = fs.readFileSync(sourcePath(path.join(__dirname, '..',
  'ajax', 'enviarInscripcioPack.php')), 'utf8');
const page = fs.readFileSync(sourcePath(path.join(__dirname, '..',
  'pagina_inscripcio_pack.php')), 'utf8');

const start = source.indexOf('function generarRequestIdPack() {');
const end = source.indexOf('// Transport shape only:', start);
assert.ok(start > 0 && end > start, 'request ID functions isolated');
const functions = source.slice(start, end);
let count = 0;
function check(value, message) { assert.ok(value, message); ++count; }
new vm.Script(source);
new vm.Script(functions);
check(true, 'whole PACK JS and helper functions parse');

const state = {};
const memory = {
  getItem(key) {return Object.prototype.hasOwnProperty.call(state,key) ? state[key] : null;},
  setItem(key,value) {state[key]=String(value);},
  removeItem(key) {delete state[key];}
};
let issued = 0;
function makeContext() {
  const context = {
    idPack:'synthetic-pack-42',
    inscripcioPackRequestId:null,
    sessionStorage: memory,
    window:{crypto:{randomUUID() {
      issued++;
      return '00000000-0000-4000-8000-' + String(issued).padStart(12,'0');
    }}}
  };
  vm.runInNewContext(functions, context);
  return context;
}
const ctx = makeContext();
const first = {dni:'synthetic-A',email:'a@example.test',idPack:'synthetic-pack-42'};
const other = {dni:'synthetic-B',email:'b@example.test',idPack:'synthetic-pack-42'};
const firstRid = ctx.prepararRequestIdPerDadesPack(first);
check(firstRid === ctx.prepararRequestIdPerDadesPack(other),
  'before a proven ACK, a changed form must reuse RID (uncertain result)');
ctx.registrarConfirmacioRequestPack(first, firstRid);
check(ctx.prepararRequestIdPerDadesPack(first) === firstRid,
  'same confirmed payload replays its original RID');
const secondRid = ctx.prepararRequestIdPerDadesPack(other);
check(secondRid !== firstRid,
  'different buyer AFTER ACK must get a distinct RID');
check(ctx.prepararRequestIdPerDadesPack(other) === secondRid,
  'unacknowledged second request remains idempotent');
ctx.registrarConfirmacioRequestPack(other, secondRid);
check(ctx.prepararRequestIdPerDadesPack(other) === secondRid,
  'second ACK also remains replayable for the same payload');
check(!JSON.stringify(state).includes('synthetic-A')
  && !JSON.stringify(state).includes('a@example.test'),
  'no document/email/raw payload persisted in sessionStorage');

// A previous successful session may predate the new JS and lack a
// confirmation marker. A proven *server* conflict safely recovers it.
const oldStorage = {};
const oldRid = '11111111-1111-4111-8111-111111111111';
oldStorage['uc015_pack_request_id_synthetic-pack-42'] = oldRid;
for(const k of Object.keys(state)) delete state[k];
Object.assign(state,oldStorage);
const restored = makeContext();
check(restored.prepararRequestIdPerDadesPack(other) === oldRid,
  'legacy session preserves RID until the server proves prior completion');
restored.registrarRequestAnteriorPackCompletat(oldRid);
check(restored.prepararRequestIdPerDadesPack(other) !== oldRid,
  'after verified previous-committed RID, next click gets a new RID');

// New/old full reload after confirmation has no in-memory personal snapshot;
// it cannot silently treat a changed form as the exact old payload.
const afterReload = makeContext();
const ridBeforeReload = afterReload.prepararRequestIdPerDadesPack(first);
afterReload.registrarConfirmacioRequestPack(first, ridBeforeReload);
const reload = makeContext();
check(reload.prepararRequestIdPerDadesPack(first) !== ridBeforeReload,
  'full reload begins a new attempt; UC107 blocks duplicate enrollment');

// Server only flags a committed prior RID after checking complete ordinals.
const ordinalCheck=php.indexOf('sort($existingOrdinals);');
const marker=php.indexOf("X-Prisma-Enrollment-Result: PREVIOUS_COMPLETED_REQUEST");
const conflict=php.indexOf("if ($existingHash === null || !hash_equals($existingHash, $requestHash))");
check(ordinalCheck > 0 && ordinalCheck < conflict && conflict < marker,
  'prior complete snapshot established before structured conflict signal');
check(php.includes('http_response_code(409);') && php.includes('PREVIOUS_COMPLETED_REQUEST'),
  'safe conflict remains HTTP 409, never a 200 or automatic POST');
check(page.includes('safe-retry-20261105-path-multi-buyer-1'),
  'cache bust reaches the new request-ID semantics');

// Simulate the actual jQuery failure handler without any network.
const m=source.match(/sendInscr\.fail\((function\(jqXHRMailing, textStatusMailing, errorThrownMailing\) \{[\s\S]*?\n\t\})\);/);
check(!!m, 'real PACK AJAX failure callback found');
function testFailure(status, marker) {
  const env=makeContext();
  env.inscripcioPackRequestId='22222222-2222-4222-8222-222222222222';
  const ui={messages:[],disabled:null};
  Object.assign(env, {
    dadesInscripcioPack:{dni:'synthetic-B',idPack:'synthetic-pack-42',requestId:env.inscripcioPackRequestId},
    inscripcioPackEnviant:true,
    bloquejarReintentPack(message){ui.messages.push(message);},
    mostrarModalError(message){ui.messages.push(message);},
    $(selector){return {prop(name,value){if(name==='disabled')ui.disabled=value;return this;},modal(){return this;}};}
  });
  const callback=vm.runInNewContext('(' + m[1] + ')', env);
  callback({status, getResponseHeader(name){return name==='X-Prisma-Enrollment-Result' ? marker : null;}},'error','');
  return {env,ui};
}
const previous = testFailure(409,'PREVIOUS_COMPLETED_REQUEST');
check(previous.ui.messages[0].includes('Les dades actuals no s’han inscrit')
  || previous.ui.messages[0].includes('Les dades actuals no s\'han inscrit'),
  'proven previous RID explicitly says current new buyer was NOT enrolled');
check(previous.env.inscripcioPackEnviant===false && previous.ui.disabled===false,
  'confirmed previous-RID conflict permits one NEW deliberate click');
const pending=testFailure(409,null);
check(pending.ui.messages[0].includes('No s\'ha pogut confirmar')
  && pending.env.inscripcioPackEnviant===true,
  'unclassified HTTP 409 stays blocked against unsafe retries');
const unavailable=testFailure(503,'PREVIOUS_COMPLETED_REQUEST');
check(unavailable.env.inscripcioPackEnviant===true,
  '503 never permits new RID even if a misleading header is present');

console.log('UC015 multi-buyer RID / replay boundaries: '+count+' PASS / 0 FAIL (no DB/HTTP)');
