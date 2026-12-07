'use strict';
/** PACK card and transfer concept contract; no HTTP/DB/bank traffic. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {createHash} = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
let checks = 0;
function check(x, message) { assert.ok(x, message); checks++; }
const mirrorPairs = [
 ['app/PagamentGrupAutomatic.php','PagamentGrupAutomatic.php'],
 ['app/templates/vistes/paginaPagaments/pack.php','templates/vistes/paginaPagaments/pack.php'],
 ['app/templates/dades/pagaments/textManeresPagarVersioWebTransferencia.php','templates/dades/pagaments/textManeresPagarVersioWebTransferencia.php'],
 ['public/css1619773569/pagamentGrup.min.css','css1619773569/pagamentGrup.min.css'],
 ['public/js1619773569/mostrarPagamentGrupAutomatic.min.js','js1619773569/mostrarPagamentGrupAutomatic.min.js'],
 ['public/pagina_pagament_grup_automatic.php','pagina_pagament_grup_automatic.php']
];
for (const [webPath,payPath] of mirrorPairs) {
 const web = read('web/'+webPath), pay = read('sif/private/checkout-release/'+payPath);
 const entries = manifest.files.filter(row => row.path === payPath);
 check(web === pay,'mirror parity: '+payPath);
 check(entries.length === 1,'manifest unique: '+payPath);
 check(entries[0].sha256 === createHash('sha256').update(pay).digest('hex'),'manifest SHA: '+payPath);
}
const group = read('web/app/PagamentGrupAutomatic.php');
const pack = read('web/app/templates/vistes/paginaPagaments/pack.php');
const transfer = read('web/app/templates/dades/pagaments/textManeresPagarVersioWebTransferencia.php');
const js = read('web/public/js1619773569/mostrarPagamentGrupAutomatic.min.js');
const css = read('web/public/css1619773569/pagamentGrup.min.css');
const page = read('web/public/pagina_pagament_grup_automatic.php');
const original = read('original/web/templates/dades/pagaments/missatgeTextManeresPagar2.php');
check(group.includes('SELECT TITOL, CODI FROM info_pack WHERE ID_PACK = ?'),'CODE from info_pack');
check(group.includes('bind_result($titolPack, $codiPack)'),'bind title and CODE');
check(group.includes('$this->codi = new Text(trim($codiPack))'),'pack catalog metadata remains available');
check(!group.includes('$this->codi = new Text((string) $idPack)'),'catalogue CODE remains distinct from ID_PACK');
check(group.includes('$this->idPack = $idPack;'), 'verified PACK ID is preserved for bank transfer');
check(group.includes('packIdFromLegacyObservations'),'keep internal enrollment reference');
check(transfer.includes("else if ( $type == 'P' )") &&
 transfer.includes("[ID_PACK]</span> + el número del teu NIF/NIE/Passaport"),'transfer references numeric ID_PACK plus document');
check(!transfer.includes('[IDPAG]</span>'), 'PACK transfer must not print IDPAG');
check(group.includes("PACK_TRANSFER_ID_PACK_INVALID") &&
 group.includes("(string) $this->idPack") &&
 group.includes('"[ID_PACK]"'),'pack transfer uses the verified ID_PACK, not IDPAG');
check(original.includes('[CODI]+ el número'),'historical mail template preserved; numeric ID_PACK is substituted in PACK callers');
for (const file of ['web/public/ajax/enviarInscripcioPack.php',
                    'sif/private/checkout-release/ajax/enviarInscripcioPack.php']) {
 const mail = read(file);
 check(mail.includes('SELECT TITOL, ID_PREU, ID_PACK FROM info_pack') &&
   mail.includes('$idPack = (int) $idPackDb'), 'PACK bank reference resolved from catalogue: '+file);
 check(mail.includes('$titolPack, (string) $idPack, "pack"'), 'PACK email uses ID_PACK: '+file);
 check(!mail.includes('$titolPack, (string) $idPag, "pack"'), 'PACK email never uses IDPAG: '+file);
}
check(pack.includes('Preu del pack') && pack.includes('[PREU_PAGAT]') &&
 pack.includes('[FALTA_PAGAR]') && pack.includes('[PERCENT_PAID]'),'three figures and progress');
check(group.includes('(100 - $packPercent)'),'server progress');
check(group.includes('prisma-pack-card') && css.includes('.form-dades.prisma-pack-card'),'PACK-only form');
check(js.includes('[10, 20, 40]') && js.includes('n < pending'),'bounded shortcuts');
check(js.includes("$('#group_checkout_token, #pack_checkout_token').length"),'browser keeps existing document validators');
check(group.includes("NIF/NIE o document de la matrícula") &&
  js.includes("Document de la matrícula") && js.includes("NIF/NIE de la matrícula"),
  'PACK identity label matches the enrolled document gate');
check(group.includes('packFractionUiEnabled()') &&
  group.includes("getenv('SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED') === '1'") &&
  group.includes("getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED') === '1'"),
  'PACK UI does not offer unsupported installments');
check(js.includes('Number.isFinite(pendent)'),'amount validation');
check(group.includes('PackCheckoutToken::issue') &&
 group.includes("'/confirmarFacturacioPack/'"),'existing protected fiscal confirmation');
check(!js.includes('/sollicitarCodiPagament/') && !group.includes('prisma-pay-otp'),'no unsupported PACK OTP');
check(page.includes('5.2-uc015-pack-wide-20261116b') &&
 page.includes('pay-uc015-pack-wide-20261116b'),'new cache versions');
check(pack.includes('uc015-pack-20261116b'),'PACK markup is versioned');
check(css.includes('.form-dades.prisma-pack-card #frm{width:100%;max-width:1140px') &&
 css.includes('.form-dades.prisma-pack-card>h3,.form-dades.prisma-pack-card>p{box-sizing:border-box;width:100%;max-width:1140px') &&
 css.includes('.form-dades.prisma-pack-card .prisma-installment-amount{box-sizing:border-box;width:100%;max-width:1140px'),
 'PACK intro, card and installments fill the PrisMa checkout column');
check(css.includes('#doc.select::after') &&
 css.includes('#doc.select>svg{display:none!important}'),
 'NIF/NIE dropdown uses a stable icon');
check(css.includes('.prisma-pack-checkout>div>.form-dades:not(.prisma-pack-card)'),
 'PACK transfer section remains separate from card form');
check(js.includes("document.title = 'Pagament del pack · PrisMa'") &&
 js.includes("aria-expanded', 'false'"),
 'PACK header matches shared route and dropdown announces state');
console.log('UC015 PACK UI/transfer: '+checks+' PASS / 0 FAIL (source-only)');
