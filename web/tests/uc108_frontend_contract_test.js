"use strict";

// UC-108: contracte estàtic client ↔ endpoints. No executa el navegador ni la BD.
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const root = path.resolve(__dirname, "..");
const read = (filename) => fs.readFileSync(path.join(root, "js1619773569", filename), "utf8");
const tests = [];
const check = (name, fn) => tests.push([name, fn]);

const form = read("mostrarInscripcionsTastets.min.js");
const confirmation = read("mostrarConfirmacioInscripcioTastetAutomatic.min.js");
const payConfirmation = fs.readFileSync(
  path.join(root, "..", "sif", "checkout-legacy", "js1619773569", "mostrarConfirmacioInscripcioTastetAutomatic.min.js"), "utf8"
);
const payConfirmationHandler = fs.readFileSync(
  path.join(root, "..", "sif", "checkout-legacy", "ajax", "mostrar_confirmacio_inscripcio_tastet_automatic.php"), "utf8"
);
const submit = form.match(/url:\s*path\s*\+\s*"ajax\/enviarInscripcioTastet\.php"\s*,\s*data:\s*\{([\s\S]*?)\}\s*,\s*method:\s*"POST"/);
const confirmCall = confirmation.match(/url:\s*path\s*\+\s*"ajax\/mostrar_confirmacio_inscripcio_tastet_automatic\.php"\s*,\s*cache:\s*false\s*,\s*type:\s*"POST"\s*,\s*data:\s*\{([\s\S]*?)\}/);

check("P-TAS-03 POST contracte identificat", () => assert.ok(submit));
check("POST incorpora confirmació del correu", () => assert.match(submit[1], /\bemail_conf:\s*emailConf\b/));
check("POST incorpora tipus de document", () => assert.match(submit[1], /\btipus_doc:\s*tipusDoc\b/));
check("POST conserva origen i codi per a contrast del servidor", () => {
  assert.match(submit[1], /\bcodiCurs:\s*codiCurs\b/);
  assert.match(submit[1], /\burl:\s*urlPagina\b/);
});
check("P-TAS-03 transforma la URL de pàgina a /tastets/slug abans del POST", () => {
  assert.ok(form.includes('urlPagina = "/" + vectUrlPagina[2] + "/" + vectUrlPagina[3];'));
  const parts = "/inscripcions/tastets/tastet-neuro".split("/");
  assert.equal("/" + parts[2] + "/" + parts[3], "/tastets/tastet-neuro");
});
check("P-TAS-03 no transfereix dades personals per GET", () => {
  assert.doesNotMatch(form, /url:\s*path\s*\+\s*"ajax\/enviarInscripcioTastet\.php\?[^"]*(?:dni|email|nom)/);
});
check("P-TAS-04 POST contracte identificat", () => assert.ok(confirmCall));
check("P-TAS-04 envia token i ruta exclusivament al cos", () => {
  assert.match(confirmCall[1], /\bkeyEncr:\s*keyEncr\b/);
  assert.match(confirmCall[1], /\burlTastet:\s*urlTastetConfirmacio\b/);
});
check("P-TAS-04 elimina token de query string AJAX", () => {
  assert.doesNotMatch(confirmation, /ajax\/mostrar_confirmacio_inscripcio_tastet_automatic\.php\?keyEncr/);
});

check("AJAX d'inscripció same-origin i confirmació directa a PAY", () => {
  assert.match(form, /path\s*=\s*window\.location\.origin\s*\+\s*'\/'/);
  assert.match(form, /var urlConf\s*=\s*PrismaPay\.url\("\/tastets\/confirmacio\/"\)/);
  assert.doesNotMatch(form, /url:\s*"https:\/\/www\.prisma\.cat\/ajax\//);
});
check("PAY UC-108 manté el mateix POST segur que la versió web contrastada", () => {
  assert.equal(payConfirmation, confirmation);
});
check("PAY UC-108 rep keyEncr al cos POST, mai en GET", () => {
  assert.equal(payConfirmationHandler.includes("$_POST['keyEncr']"), true);
  assert.equal(payConfirmationHandler.includes("$_GET['keyEncr']"), false);
  assert.match(payConfirmationHandler, /REQUEST_METHOD/);
});
check("Confirmació fa servir same-origin", () => {
  assert.match(confirmation, /path\s*=\s*window\.location\.origin\s*\+\s*'\/'/);
});

let errors = 0;
for (const [label, fn] of tests) {
  try { fn(); process.stdout.write("PASS " + label + "\n"); }
  catch (e) { errors++; process.stderr.write("FAIL " + label + ": " + e.message + "\n"); }
}
process.stdout.write("UC-108 frontend: " + (tests.length - errors) + "/" + tests.length + " checks OK\n");
if (errors) process.exitCode = 1;
