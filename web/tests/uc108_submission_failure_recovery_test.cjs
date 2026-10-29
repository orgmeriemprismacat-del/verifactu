"use strict";

// UC-108: execute the actual canonical submit function in a synthetic DOM/AJAX
// boundary. No HTTP, MySQL, SMTP or user data. Recheck after changing the JS.
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const source = fs.readFileSync(
  path.join(__dirname, "../js1619773569/mostrarInscripcionsTastets.min.js"),
  "utf8"
);
const begin = source.indexOf("function enviarInscripcio() {");
const end = source.indexOf("\nfunction validacioCampBuit(", begin);
assert.ok(begin >= 0 && end > begin, "canonical submit function must exist");
const functionBody = source.slice(begin, end);
const script = new vm.Script(functionBody, {filename: "mostrarInscripcionsTastets.min.js"});

function simulateFailure(status, reason) {
  const events = [];
  const messages = [];
  let count = 0;
  let navigations = 0;
  let fail;
  function $(selector) {
    return {
      html() { return "test"; },
      val() { return "synthetic"; },
      prop(name, value) {
        events.push({selector, kind: "prop", name, value});
        return this;
      },
      modal(action) {
        events.push({selector, kind: "modal", action});
        return this;
      }
    };
  }
  $.ajax = function (options) {
    count++;
    assert.match(options.url, /ajax\/enviarInscripcioTastet\.php$/);
    assert.equal(options.method, "POST");
    return {
      done(fn) { assert.equal(typeof fn, "function"); return this; },
      fail(fn) { fail = fn; return this; }
    };
  };

  const ctx = {
    $,
    path: "https://web-dev.prisma.cat/",
    documentacio: "SYNTHETIC-DOC",
    mailing: "yes",
    codiCurs: "SAMPLE",
    urlPagina: "/tastets/sample",
    urlPart2: "sample",
    PrismaPay: {url() {return "https://pay-dev.prisma.cat/tastets/confirmacio/";}},
    window: {location: {replace() {navigations++;}}},
    mostrarModalError(value) {messages.push(value);}
  };
  vm.createContext(ctx);
  script.runInContext(ctx);
  ctx.enviarInscripcio();

  assert.equal(count, 1, "submit must issue exactly one request");
  assert.equal(typeof fail, "function", "submit must attach a failure handler");
  assert.equal(events.filter(e => e.selector === "#form_enviar_dades" && e.value === true).length,
    1, "submit must disable click before AJAX settles");

  fail({status, responseText: "<script>SYNTHETIC_REMOTE_CONTENT</script>"},
    reason || "error", "SYNTHETIC_REMOTE_ERROR");
  assert.equal(count, 1, "failure must not retrigger POST");
  assert.equal(navigations, 0, "failure must not navigate to confirmation");
  const button = events.filter(e => e.selector === "#form_enviar_dades" && e.kind === "prop");
  assert.equal(button.at(-1).value, true, "a failed POST must remain disabled");
  assert.ok(events.some(e => e.selector === "#modalLoading" && e.action === "hide"));
  assert.ok(events.some(e => e.selector === "#modalInscripcioDuplicada" && e.action === "hide"));
  assert.equal(messages.length, 1, "show one actionable recovery message");
  assert.match(messages[0], /No tornis a enviar/);
  assert.match(messages[0], /secretaria@prisma\.cat/);
  assert.doesNotMatch(messages[0], /SYNTHETIC_REMOTE_CONTENT|SYNTHETIC_REMOTE_ERROR|SYNTHETIC-DOC/);
}

const cases = [
  [0, "error"],      // connection loss / ambiguous response
  [400, "error"],    // bad request, still no blind retry
  [409, "error"],    // conflict
  [500, "error"],    // internal error
  [503, "error"],    // current UC108_BACKEND_NOT_RELEASED
  [504, "timeout"],  // may have committed before timeout
];
for (const [status, reason] of cases) {
  simulateFailure(status, reason);
  process.stdout.write("PASS UC108 POST failure " + status + " (" + reason + ")\n");
}
process.stdout.write("UC108 POST recovery: " + cases.length + "/" + cases.length + " scenarios PASS\n");
