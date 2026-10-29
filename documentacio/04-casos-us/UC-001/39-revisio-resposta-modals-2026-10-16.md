# UC-001 · Contraprovació de la resposta HTML dels modals històrics

**16/10/2026 — candidat #939, no desplegat.**

## Defecte real

El Javascript staged `intranet/js/alumnes-factura.js` acceptava un HTTP 200 del modal si la resposta **no contenia** la cadena `error`. Això no és un contracte: un receptor, una raó social o un curs poden contenir la paraula «Error» i la consulta legítima era tractada com a fallida. Una resposta HTML inesperada sense aquesta paraula es podia mostrar com si fos detall fiscal.

## Correcció executable i contracte de procedència

- Funcions `mostrarModalConsultaInformacio( id )` i `mostrarModalPrevisualitzaFactura( id )`: el resultat ara s'accepta únicament si és `string` i conté l'arrel `class="uc001-historical-readonly"` que produeix el lector autoritzat. Les respostes HTTP amb codi d'error continuen anant al callback `fail()`.
- `cercarUSuari(dniUser)` exigeix el contenidor de llistat `id="totes-factures" class="regCursos"`, que ja genera el lector `Uc001LegacyInvoiceLookup::renderInvoices`, en lloc de rebutjar l'HTML perquè un curs/empresa contingui «Error». Aquest renderitzador inclou ara els botons **Detall** i **Resum**, vinculats a l'ID històric validat i sense enllaç PDF ni accions mutables.
- `cercarFacturesLlegat` valida el tipus de la resposta abans del `split('#')` i reconeix el prefix d'error `Error:` exactament; no busca la paraula «error» en qualsevol posició del DNI.
- El bloc anterior de cancel·lació de factura continua retirat. Cap canvi a `original/`, `codi-drive/`, SIF worker, numeració o fiscalitat.
- El nou blob Git del JS staged és **`80f805aecb14823ff73788acb8626c626d9ab8ec`**, fixat tant a `Uc001InvoicePageCutoverGate::INVOICE_JS_BLOB` com a la versió de l'asset carregat a `alumnes-factura.php`.
- `intranet/tests/Uc001StagedInvoiceJsAudit.php` només admet una transformació exacta sobre el JS base original: retirada del bloc de cancel·lació **més** les cinc substitucions explícites revisades (tipus abans del split, prefix d'error, contenidor de llistat i dos modals); qualsevol altre canvi continua bloquejat. Conserva les comprovacions d'absència dels endpoints de mutació i la separació UC-005/UC-007. Els fixtures sintètics sense callbacks no reben transformacions que no existeixen en la seva font.
- `intranet/tests/test-uc001-staged-invoice-js.php` cobreix l'acceptació de la revisió exacta, el rebuig del predicat antic i una tercera modificació no aprovada. `intranet/tests/uc001_historic_modal_response_test.cjs` extreu les expressions **reals del fitxer JS de la candidata** i comprova 14 combinacions, incloent una factura vàlida amb «Error» al nom del curs i HTML no autoritzat.
- `intranet/tests/uc001_legacy_search_response_test.cjs` executa 12 casos sintètics addicionals dels predicats exactes del llistat i la cerca. `intranet/tests/test-uc001-history-list-no-db.php` prova el renderitzador real amb una font GESTIO simulada, controls d'ID i escapament de contingut; es manté NO EXECUTAT en checkout íntegre en aquest tall.
- Els dos runners no-DB invoquen els nous tests Node, més sintaxi del JS i test del llistat.

## Verificació i límits

**Contrast de contingut executat contra GitHub:** comparació literal del JS staged amb el resultat de promoure l'antic codi, eliminar exclusivament la cancel·lació i aplicar només les cinc substitucions acotades: **coincidència byte a byte**. El blob nou també queda pinat al gate. Aquest contrast no és un test de navegador.

**Per executar les regressions des d'un checkout complet:**
```sh
php intranet/tests/test-uc001-staged-invoice-js.php
node --check intranet/js/alumnes-factura.js
node intranet/tests/uc001_historic_modal_response_test.cjs
node intranet/tests/uc001_legacy_search_response_test.cjs
php intranet/tests/test-uc001-history-list-no-db.php
php intranet/tests/test-uc001-invoice-page-cutover.php
bash sif/tests/run-uc001-integrated-no-db.sh
```

**No acreditat en aquest lot:** navegador real amb sessió, MySQL GESTIO, HTML 200 de servidor, revocació de permisos, descàrrega PDF històrica, suite completa/CI amb runner assignat, PRE/PROD. El gate conserva `safe_to_deploy=false`. Sense merge a main, flags, FTP ni migració.
