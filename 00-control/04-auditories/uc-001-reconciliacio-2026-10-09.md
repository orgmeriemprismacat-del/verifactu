# UC-001 · Registre de reconciliació i portes de lliurament — 2026-10-09

**Baseline d'inspecció:** `main@3951b6a0d2e4513b7b65e92f855929c87371e8f8`.
**Branca:** `audit/uc-001-canonical-reconcile-2026-10-09`.
**Font canònica en elaboració:** `documentacio/04-casos-us/UC-001/`.
**Classificació:** AUDITORIA DOCUMENTAL ACTUALITZADA / CORE IMPLEMENTAT / TESTS DEL HEAD NO EXECUTATS / PROD NO VERIFICADA / NO-GO DE PRODUCCIÓ.

## Decisions

- `original/` immutable: cap fitxer alterat.
- `codi-drive/` resta contrast/procedència, no és prova de producció i no es promociona indiscriminadament.
- `sif/` es manté al lloc. No duplicar serveis, repositoris ni scripts.
- `web/`, `intranet/`, `intranet-alumne/` i `intranet-tutor/`: no copiar candidats fins diff semàntic, dependències, proves i contractes d'UC compartides.
- `documentacio-pendent-validacio/` és història, no sobreescriure ni interpretar com a estat actual.
- `documentacio/04-casos-us/UC-001/` centralitza fitxa, inventari, matriu de traçabilitat, UML i evidències amb les limitacions expressades.

## PR ja contrastades

| PR | Estat de GitHub verificat | Decisió |
| --- | --- | --- |
| #145, #178 | merged | Nucli i invariants ja integrats; no tornar a implementar |
| #207 (F-112) | merged | Mapper AEAT únic |
| #225 (F-114) | merged | Guard de cobertura parcial quan hi ha `uuid_operation` |
| #226 (F-115) | merged | Gate de cutover; activació real NO VERIFICADA |
| #228 (F-116) | merged | Eina read-only; execució E2E pendent |
| #244 (F-107) | merged | Any fiscal separat de l'acadèmic |
| #220 | closed, not merged | Supersedida per #244 |
| #229 | open, draft i divergent; compare main: ahead 319 / behind 176 | **NO MERGE**, conté molts canvis fora de l'àmbit |

## Evidències i bloquejos

- `InvoiceService::issueInvoice` i els repositoris/mappers inspeccionats a `main@3951b6a`: implementació observable en Git, no runtime de producció.
- `original/intranet/js/alumnes-factura.js` vs `codi-drive/intranet-actual/js/alumnes-factura.js`: SHA diferents, 755 vs 1266 línies; consumidors UC-005/007.
- `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php` i `anularFactura_Factures.php` difereixen de les còpies desenvolupades que afegeixen guards; encara **NO PROMOGUTS** a `intranet/`.
- GitHub Actions: run `37870888932` a main (UC-111) i `37808056050` a #229 (SIF PHP MySQL) fallen amb `steps: []`; no consta execució d'una suite UC-001 al head actual.
- Falten MySQL 8 real, concurrència/lifecycle, rutes i permisos de preproducció, manifest de deploy, evidència d'AEAT i QR/PDF, promoció segura d'UI, i acceptació formal.
- No fer servir una PR documental per autoritzar funcionalitat o desplegament.

## Propera porta per a UC-001

La PR de documentació només és integrable després de revisar que el diff afegeix únicament documentació pròpia, que els enllaços interns resolen, que els diagrames tenen sintaxi/render correcte i que no hi ha conflictes amb main. Aquest gate documental és **separat** del gate de funcionalitat SIF i PREPROD.

**Referència de detall:** `documentacio/04-casos-us/UC-001/README.md`.

## Lot 4 — 09/10/2026, branca CSRF pròpia

- Base `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`, branca `fix/uc-001-session-csrf-preparation-2026-10-09`.
- Nou helper de sessió `intranet/IntranetMutationCsrf.php` i test `intranet/tests/test-uc001-intranet-mutation-csrf.php`; 17/17 **PASS locals** PHP 8.4.24 + `php -l` correcte; blobs Git `6eba1e1...` i `61646c9...` contrastats.
- Runner UC-001 actualitzat; documentació canònica `07-csrf-preparacio-i-integracio-2026-10-09.md`, enllaçada des de matriu/UML/gates.
- **Cap endpoint PHP AJAX ni JS, original, codi-drive o SIF modificat**. La correcció és preparatòria, no activa. G-001/G-002 de punta a punta i G-003 TOCTOU continuen oberts.
- CI observat: run `37875757277` sobre main, job `uc111-tests` amb zero passos, `runner_name` buit i failure; l'origen infra/runner encara no verificat. Test MySQL i E2E sense executar.
- **Decisió:** només PR petita de helper inert; no fusionar #229 ni activar cutover. Revalidar comparació amb main, CI i compatibilitat dels components compartits abans de merge; PROD NO VERIFICADA.

## Lot 5 — G-003, numeració i retorns (09/10/2026)

- Inspecció de `codi-drive/intranet-actual/Intranet.php` íntegre, blob `daf685915414f923cec6becf07a20b127d52ee2f` (editor 15024–15044; anul·lació 15144–15406), i de `ConnexioWeb.php` blob `052103d697b65c2836695a35acfb3344ad756d9f`.
- **NO-GO confirmat per al codi DESENVOLUPAT**: manca de transacció explícita als dos writers, segon `ConnexioWeb` per PACK/GRUP, numeració `SELECT ordre` + 1 i no idempotència durable local; més absència CSRF als dos endpoints. Guards SIF presents; producció **NO VERIFICADA**.
- Nous riscos G-010 (ordre rectificatiu sota cursa) i G-011 (doble anul·lació/doble retorn) com a **riscos**, no incidents observats.
- Fitxers nous `intranet/tests/Uc001LegacyWriterStaticAudit.php`, `check-uc001-legacy-writer-gate.php` i `test-uc001-legacy-writer-static-audit.php`; prova PHP CLI local 15/15 fixtures, gate exit 2 per insegur i exit 3 per aparentment net (mai exit 0). Runner ampliat amb el test unitari, **no** amb gate de release deliberadament fallit.
- Dossier nou [08](../../documentacio/04-casos-us/UC-001/08-writers-concurrencia-i-gate-2026-10-09.md). No canviar `original/`, `codi-drive/`, `sif/`, AJAX, JS, cap altre UC ni producció.

## Lot 6 · G-012, la flag de mutació SIF ja no és un bypass (09/10/2026)

- `intranet/SifLegacyInvoiceMutationGuard.php`: abans `return` amb `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` a 0/absent; ara l'invocació d'una de les tres entrades mutadores activa `assertProtectionEnabled()` i **falla 503**. Abans d'activar qualsevol ruta, cal seguir exigint `SIF_UC007_QUERY_ENABLED=1` i controls reals. Referència a [09 — flag fail-closed](../../documentacio/04-casos-us/UC-001/09-guard-configuracio-fail-closed-2026-10-09.md).
- Tests existents actualitzats: `intranet/tests/test-uc001-sif-boundary.php` 28/28 PASS en PHP 8.4.24 local amb stub HTTP; `php -l` correcte i blob SHA idèntic al GitHub. Cap test MySQL, SIF remot, CI, PREPROD ni desplegament. Atenció a UCs compartides (002/005/007) i a les rutes que no invoquen el guard.
- **NO-GO continua:** G-003/G-010/G-011 de transacció, numeració, doble abonament; endpoints/JS i CSRF encara pendents; producció NO VERIFICADA. No s'han tocat `original/`, `codi-drive/`, `sif/` ni cap endpoint.

## Lot 7 · G-013 completitud de la resposta UC-007 (09/10/2026)

- `SifLegacyInvoiceMutationGuard::hasSifInvoice` ja no pot interpretar `ok=true + results=[]` sense `count` o `has_more` com una consulta de cobertura completa. Exigeix `count` enter i coherent amb `results`, `has_more` booleà explícit, i manté 503 a contractes ambigus i 409 quan s'identifica cobertura.
- Client `SifInternalApiClient.php` i productor `sif/src/Service/InvoiceQueryService.php` contrastats: aquest últim retorna els camps requerits sense cap canvi. Test de frontera ampliat amb 10 casos i tres fixtures de resultats positius rectificades; execució PHP i HTTP/MySQL del HEAD **pendent**.
- Dossier canònic [lot 7](../../documentacio/04-casos-us/UC-001/10-g013-contracte-resposta-sif-2026-10-09.md). G-003/G-010/G-011 continuen oberts, i tampoc hi ha integració d'AJAX/CSRF ni deploy; producció NO VERIFICADA.

## Lot 8 · Retirada preparatòria dels AJAX de mutació llegada (09/10/2026)

- **Procedència ORIGINAL ja disponible:** `original/intranet/Intranet.php` blob `1d7ffcab5eaf13231f262520d7f75ad6979cbf13`, `guardarDadesFactura_Factures` línia 14811, `anularFactura` línia 14931; `ConnexioWeb.php` original blob `62b53e6c00cef453daacee36ad28129ca2bc0eb9`. Corregir les referències de documentació que deien que no existia.
- **Codi nou preparat a `intranet/`:** dos AJAX `guardarDadesFactura_Factures.php` i `anularFactura_Factures.php`, JSON HTTP 410 per qualsevol mètode, `mutation_performed=false`; sense includes/BD/SIF ni escritures. Els PHP tenen blobs Git `20548601e3e226e056567daea0d6f6125ac2d7e2` / `291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6`.
- **Proves:** `intranet/tests/run-uc001-legacy-tombstones.sh` SHA `a7a0cfcabad02e8657806c80c01ce63ce11415a4`, PHP 8.4.24 CLI GET/POST/PUT per cadascun: **6/6 PASS**; lint PHP i bash PASS; bytes locals coincidents. Runner canònic UC-001 ampliat. Sense MySQL, navegador, Apache, CI remota ni deploy.
- **No desplegar aïllat** fins UI/JS/UC-005/007 validats i operació fiscal de substitució demostrada amb evidència PREPROD. No posar `original/` ni `codi-drive/` en les rutes de desplegament. Dossier [lot 8](../../documentacio/04-casos-us/UC-001/11-tall-endpoints-legacy-http410-2026-10-09.md). **G-003/G-010/G-011 NO tancats en producció.**

## Lot 9 · Consumidors JS i bloqueig de cutover (09/10/2026)

- ORIGINAL JS `4bbe64ccd7434c8aa907d04cb26c8a096be58422`: editar :378, anul·lar :558 i event de modal :300. DESENVOLUPAT JS `967395873d063b2b6564c331878c4b9e6a7a02bf`: no hi ha URL literal d'edició, però anul·lar :1053, modal :1029 i missatge d'èxit :1067; UC-005 :37 i botons amagats :920. JS fitxa alumne `e2c11a4db8b19b3783ac859a46fabe1ea91dec95` no conté les dues URLs literals. No inferir producció/reachability.
- Auditor estàtic pur `intranet/tests/Uc001LegacyConsumerCutoverGate.php`, CLI JSON `check-uc001-consumer-cutover.php` que retorna 2 amb blockers, 3 si manquen fonts o E2E; cap GO. Tests fixtures `test-uc001-consumer-cutover-gate.php`: **22/22 PASS locals** PHP 8.4.24, lint correcte, blobs del test i auditor iguals a la branca. Runner canònic UC-001 inclou tests, NO el CLI bloquejador.
- **Tres G-UI oberts**: URL anul·lació residual, funció modal i fals missatge d'èxit de HTML 2xx. La ruta UC-005 i els endpoints 410 preparats no acrediten una substitució funcional. No tocar `original/`, `codi-drive/`, `sif/` ni JS compartits de UC-005/007 sense proves. [Dossier lot 9](../../documentacio/04-casos-us/UC-001/12-consumidors-js-gate-no-go-2026-10-09.md).
- **NO-GO de desplegament/lliurament** fins proves navegador, fallback històric, reconciliació econòmica, MySQL/SIF/PREPROD i manifest dels fitxers servits.

## Lot 10 · JS de factures staged sense anul·lació llegada (10/10/2026)

- `codi-drive/intranet-actual/js/alumnes-factura.js` blob `967395873d063b2b6564c331878c4b9e6a7a02bf` **no tocat**; nou `intranet/js/alumnes-factura.js` blob `38787edc91fa63657fc6f551d97f86b452448188`: mateix prefix/sufix binari i únic bloc de `mostrarModalAnulaFactura` de 100 línies eliminat (inclou POST antic :1053 i fals missatge :1067). Tot el codi UC-005/007 i resta de JS intactes. **No consta pàgina HTML/PHP migrada que el carregui**.
- Auditor `tests/Uc001StagedInvoiceJsAudit.php` i CLI `check-uc001-staged-invoice-js.php` (sempre exits NO_GO 2 o 3). Tests fixtures 25/25 PASS PHP 8.4.24 locals; SHA dels dos fitxers PHP comprovats contra blobs Git. Runner de UC-001 incorpora només el test, no el gate de desplegament. Diff GitHub dels JS comparat exactament; node --check de JS complet i E2E pendents.
- Gate del lot 9 sobre codi-drive continua retornant bloquejos de procedència; el lot 10 comprova **staging**, no revisa història ni acredita producció. Seguiment a [dossier 13](../../documentacio/04-casos-us/UC-001/13-js-staging-sense-anullacio-legacy-2026-10-10.md). No merge de grans PR UC-005/007 ni activació de page o flags. **NO-GO de release.**

## Lot 11 · Pàgina de factura staged amb gate d'accés fail-closed (10/10/2026)

- Nou `intranet/alumnes-factura.php` protegida amb `Uc001InvoicePageCutoverGate::inspect`, flag desactivat per defecte: **503 JSON**, `mutation_performed=false`, sense token/HTML/sessió. Comprovació local exacta PHP 8.4.24 per GET/POST/PUT: **3/3 PASS**, PHP lint i SHA Git local=GitHub del PHP i gate. No afirmar E2E ni producció.
- Gate de flags estrictes UC-001+005+007 i SHA aprovat del JS; 26 dependències no buides, 3 pins JS/410. Si està complet, encara requereix `LegacyInvoiceReadContext` de sessió/consulta i `SifRectificationAccess::resolve` d'edició per emetre token CSRF. Report `safe_to_deploy=false` sempre i CLI NO_GO exit 2/3. Tests PHP fixtures creats, execució completa sobre checkout amb blobs originals encara pendent.
- El JS staged conté 9 URLs AJAX, totes encara absents a `intranet/ajax/alumnes/`; `Intranet.php`, `LegacyInvoiceReadContext.php`, `SifRectificationAccess.php`, bootstrap i dependències UC-005/007 no promocionats. Aquesta és la causa concreta del 503 en el repositori parcial, **no** un defecte de connexió SIF verificat.
- Dossier: [lot 11](../../documentacio/04-casos-us/UC-001/14-pagina-cutover-fail-closed-2026-10-10.md). No `original/`, `codi-drive/`, `sif/`, `web/`, JS UC-005/007 ni endpoints actuals modificats. Riscos G-003/G-010/G-011 pendents en operació, així com navegador/MySQL/AEAT/PREPROD/manifest. **NO-GO**.

## Lot 12 · Rectificar separació de rols read-only / UC-005 (10/10/2026)

- El lot 11 requeria permís UC-005 fins als lectors UC-007. El lot 12 `intranet/Uc001InvoicePageActorMode.php` converteix **només** el 403 de la comprovació secundària d'edició en `enabled=false, csrf=''`, una vegada reconegut el dret a consultar. 401, 422, 5xx i altres fallades continuen bloquejant. La pàgina revalida UC-007 després del possible refresc de rols i rebutja GET no-GET amb 405 abans de sessió/CSRF si el preflight és complet.
- `intranet/Uc001InvoicePageCutoverGate.php` passa a **27 fitxers** obligatoris; l'element addicional és el helper de rols. L'anterior recompte de 18 absents es manté a l'arbre examinat mentre no es promoguin endpoints UC-005/007. `safe_to_deploy=false` i flags off per defecte.
- Prova de política `test-uc001-invoice-page-actor-mode.php`: **21/21 PASS PHP 8.4.24 locals** amb SHA exactes dels blobs Git; prova d'integració CLI mock de la pàgina **escrita, no executada encara sobre checkout complet**. Cap prova de sessió real, MySQL, SIF/AEAT, navegador o PREPROD. [Dossier lot 12](../../documentacio/04-casos-us/UC-001/15-rol-lector-vs-editor-i-get-only-2026-10-10.md). NO-GO runtime, respectar PR #417 UC-007.

## Lot 13 · Desacoblar flags UC-001/007 de UC-005 (10/10/2026)

- El `main` previ exigia UC-005 globalment fins a la consulta sense permisos d'edició. Ara `Uc001InvoicePageCutoverGate` exigeix flags UC-001 i UC-007, pin de JS i 410, i considera UC-005 absent/0/buit una capacitat desactivada, mai un error. Rebutja flags ambigus (true/yes/ON/etc.) per evitar discrepàncies amb el servidor. `required_file_count=25` (consulta) o 27 (rectificació ON); 16 mancances a l'arbre anterior si UC-005 OFF, 18 si ON.
- La pàgina només carrega `SifRectificationAccess.php`, el helper de mode i només demana CSRF quan `rectification_enabled === true`. Continua validant UC-007, revalidant lectura després dels rols i GET-only. La configuració del navegador és `enabled=false,csrf=''` per defecte.
- Proves `test-uc001-invoice-page-cutover.php` ampliades (flags invàlids, 25/27, fitxers UC-005 absents). Mock runtime ampliat (flag 0 amb editor/lector/error o sense classe UC-005). **Execució completa de suites, navegador, SIF/MySQL, CI i PREPROD encara pendent de confirmació**, estat global NO-GO. [Dossier lot 13](../../documentacio/04-casos-us/UC-001/16-flags-uc007-uc005-independent-2026-10-10.md).

## Lot 14 · Verificar asset bootstrap de navegador i pantalla (10/10/2026)

- Detectat que el gate 25/27 del lot 13 **no** comprovava 8 dependències invocades directament per la pàgina: `ajax/mostrarMain.php` (la primera crida del JS staged), `js/general.js` i 6 CSS del template. Ara totes són requerides per a qualsevol renderitzat; nou recompte **33/35** (consulta/consulta+rectificació), **24 absents** en el `main` examinat, versus 16 absents prèviament. Això és hardening de preflight, no funcionalitats inventades.
- Gate `intranet/Uc001InvoicePageCutoverGate.php` blob `aa2ed417e1741d227d4de694713d53efff71b366`. Nou `intranet/tests/test-uc001-page-browser-assets.php` blob `11600d85c9be86f8f3f23fd0c00655a25a54c0d0`: **35/35 PASS PHP local byte-idèntic**, prova marca `mostrarMain` amb JS fixture i contrast literal en JS original de GitHub; el runner canònic executa el nou test. També actualitzat `test-uc001-invoice-page-cutover.php` (8 asserts, 33/35), execució completa encara pendent.
- La PR UC-007 #417 continua DRAFT **NO MERGE**, dependent de #409 de sessió; no s'ha importat ni corregit cap fitxer seu. Sense modificacions `original/`, `codi-drive/`, `sif/`, `intranet/ajax/`, `intranet/js/` o producció. Evidència real navegador/MySQL/SIF/PREPROD **pendent**, `safe_to_deploy=false`, [dossier 17](../../documentacio/04-casos-us/UC-001/17-gate-assets-navegador-2026-10-10.md).

## Lot 15 · Controls explícits de versió del bootstrap i context de lectura (10/10/2026)

- Les PR UC-007 [#409](https://github.com/orgmeriemprismacat-del/verifactu/pull/409) i [#417](https://github.com/orgmeriemprismacat-del/verifactu/pull/417) segueixen com a **DRAFT NO MERGE**. #409 reconeix l'IV no cobert pel HMAC llegat; #417 és un context només per a consultes SIF, no substitució directa dels modals històrics d'UC-001. **Cap branca draft s'ha promocionat.**
- `intranet/Uc001InvoicePageCutoverGate.php` afegeix requeriment explícit de `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB` per `inc/comprovarSessio.php` i `SIF_UC001_APPROVED_READ_CONTEXT_BLOB` per `LegacyInvoiceReadContext.php`. Cada pin exigeix 40 hex minúscules, es contrasta amb Git blob SHA1 dels bytes llegits, publica mancances per `unapproved_security_files` i drift a `mismatched_blobs`. Sense aprovar una versió concreta, no pot passar el gate (503 per defecte). **No** demostrar seguretat del PHP amb un SHA1; exigeix auditoria, E2E i aprovació addicionals.
- `test-uc001-session-approval-pins.php`: **28/28 PASS PHP 8.4.24 local** amb còpies byte-idèntiques del gate `98a6e8d6e3940b11dd68a00456aac4e217fb49f6` i test `c29f7a7f02102d45a97e26d4320fc142283c48e1` (comprovat per `git hash-object`); runner UC-001 actualitzat. Test de preflight existent ampliat, encara sense execució completa en checkout amb JS íntegre. Fitxers requerits continuen 33/35, mancances no resoltes, NO-GO HTTP/browser/MySQL/SIF/AEAT/PREPROD.
- [Dossier del lot 15](../../documentacio/04-casos-us/UC-001/18-pins-sessio-context-read-2026-10-10.md). Ni `original/`, `codi-drive/`, `sif/`, `intranet/ajax/`, `intranet/js/` ni cap endpoint o flag de producció modificats.
