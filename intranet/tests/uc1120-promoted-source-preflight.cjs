'use strict';

// Read-only source promotion gate for the Intranet Consulta/Modifica alumne.
// This tool deliberately NEVER returns a production GO signal.
// It detects missing canonical dependencies and withdrawn legacy GET writers.
// Deferred execution: node intranet/tests/uc1120-promoted-source-preflight.cjs
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const code = (p) => fs.readFileSync(path.join(root, p), 'utf8');
const has = (p) => fs.existsSync(path.join(root, p));
const page = code('alumnes-mostrar-alumne.php');
const general = code('js/general_v5.js');
const student = code('js/alumnes-mostrar-alumne.js');
const modal = code('ajax/alumnes/mostraModalConsultaInformacio.php');

const blockers = [];
const required = [
    'js/general_v5.js',
    'js/alumnes-mostrar-alumne.js',
    'ajax/alumnes/mostraModalConsultaInformacio.php',
    'ajax/mostrarMain_v5.php',
    ...[
        'mostrarSideBar.php', 'mostrarSideBarUser.php',
        'actualitzarDesplegableMenu.php', 'mostrarSideBarMenu_v5.php',
        'consultaMenuLateralDesplegat.php', 'consultaRolsEdicio.php',
        'consultaRolsUsuari.php'
    ].map(p => 'ajax/' + p),
    ...[
        'mostrarTaulaUsuaris.php', 'mostrarInformacioUsuari.php',
        'mostrarModalInfoPag.php', 'guardarDadesPersonals_ConsultaInformacio.php',
        'mostrarModalCanviCurs.php', 'mostraModalDonarBaixa.php',
        'mostraModalConsultaFactura.php', 'mostraModalConsultaCertificat.php',
    ].map(p => 'ajax/alumnes/' + p)
];
for (const p of required) {
    if (!has(p)) blockers.push('CANONICAL_DEPENDENCY_MISSING:' + p);
}
if (!page.includes('/js/general_v5.js') || !page.includes('/js/alumnes-mostrar-alumne.js')) {
    blockers.push('PAGE_WIRING_DIFFERS_FROM_PROMOTION_SOURCE');
}
const retired = ['guardarDadesPagament_ConsultaInformacio', 'guardarEnviarDadesPagament_ConsultaInformacio'];
for (const name of retired) {
    if (student.includes(name)) blockers.push('RETIRED_GET_WRITER_CONSUMER:' + name);
}
if (/function\s+guardarResultatPagamentInfo\s*\(/.test(student)) {
    blockers.push('LEGACY_PAYMENT_MUTATOR_HANDLER_NOT_CUT_OVER');
}
if (modal.includes('unserialize(') || modal.includes('modalConsultaInformacio_resultatCerca')) {
    blockers.push('LEGACY_SERIALIZED_INTRANET_MODAL_UNRECONCILED');
}
if (!has('Intranet.php') || code('Intranet.php').trim() === '') {
    blockers.push('CANONICAL_INTRANET_RUNTIME_NOT_PROMOTED');
}
if (!general.includes('mostrarSideBar.php')) blockers.push('GENERAL_MENU_ORIGIN_UNRECOGNIZED');

process.stdout.write(JSON.stringify({
    scope: 'intranet Consulta/Modifica alumne',
    state: blockers.length ? 'NO_GO_CUTOVER' : 'STATIC_ONLY_RUNTIME_REQUIRED',
    verified_production: false,
    migration_or_deploy_performed: false,
    source_files_present: [
        'js/general_v5.js','js/alumnes-mostrar-alumne.js',
        'ajax/alumnes/mostraModalConsultaInformacio.php'
    ].every(has),
    blockers
}, null, 2) + '\n');
process.exitCode = blockers.length ? 2 : 3;
