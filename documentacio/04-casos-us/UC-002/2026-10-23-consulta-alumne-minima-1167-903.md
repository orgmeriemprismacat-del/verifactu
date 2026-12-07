# UC-002 · Consolidador mínim de Consulta alumne (#1167 + #903)

**23/10/2026 · Base:** `main@c93dc4a40ee109f51be5fca9a50ab543662e6cc3`. **Estat:** candidata independent, NO-GO d'entorn i de cobrament. Decisió `DEC-UC002-CONSULTA-ALUMNE-MINIMA-2026-10-23-01` al registre canònic.

## Abast selectiu i propietat

- **Cerca d'alumnes intacta.** `intranet/alumnes-mostrar-alumne.php` continua referenciant el mateix `/js/alumnes-mostrar-alumne.js`; ni el cercador ni altres apartats canvien. Aquest JS, però, encara és absent a `main`: #1130 en conté la promoció com a candidata DRAFT, amb dependències legacy no resoltes; aquesta PR **no restaura** el monòlit ni `Intranet.php`.
- **#1167, bytes d'origen exactes:** `uc002-legacy-modal-guard.js` i el test associat. Un listener de captura talla els controls econòmics i submit amb Enter/requestSubmit abans del codi llegat. Els antics dos endpoints `guardarDadesPagament_ConsultaInformacio.php` i `guardarEnviarDadesPagament_ConsultaInformacio.php` ja són HTTP 410 a main i **no s'han modificat**.
- **#903, consumidor adaptat:** `uc002-legacy-modal-consumer.js` conserva validadors estrictes de resposta SIF, POST només lectura, CSRF i cap ruta de cobrament. El canvi limitat és muntar el panell **dins la modal ja carregada** a `shown.bs.modal`, amb ID llegit de `#id-insc`, sense crear cercador de nom/cognoms alternatiu. Ofereix `Consultar SIF` i enllaç separat `/alumnes/pagaments/`. No llegeix imports antics del DOM.
- **#903, gate backend intacte:** `Uc002LegacyModalPageTag.php` és opt-in (`SIF_UC002_LEGACY_MODAL_READ_ENABLED` OFF per defecte); `uc002ModalConsulta.php` manté 503 predispatch. El workspace `/alumnes/pagaments/` també manté 503. **No afirmar consultes reals o pagaments possibles** encara.
- No inclou cap classe de persistència, `efectuarPagament.php`, outbox, SIF writer, WEB writer, factura, correu, SQL/DDL ni `original/` / `codi-drive/`.

## Comportament esperat i proves

1. La cerca preexistent roman sense modificacions i el modal s'emplena amb el seu flux quan #1130 estigui integrat de forma segura.
2. `editar`/`save`/`send`, recordatori i submits econòmics: cancel·lació abans d'Ajax; servidor 410 com a segona barrera.
3. Un modal amb `#id-insc` vàlid podrà prémer `Consultar SIF` via POST + CSRF (en aquest tall rep **503 intencional**), o seguir l'enllaç al workspace (destí ara **503**).
4. Una resposta SIF incompleta, duplicada, mutable o d'una altra matrícula es rebutja; cap reintent automàtic, escriptura, reserva de cobrament o notificació.

**Evidència a executar a la branca:** `node --check` dels dos JS; `node intranet/tests/uc002-legacy-modal-guard.test.cjs`; `node intranet/tests/uc002-legacy-modal-ui.test.cjs`; `php -l` dels PHP nous i pàgina. **Pendent:** navegador real amb cerca/modal #1130, sessió+permisos+CSRF+HMAC, tests MySQL8, GET HTTP 410, POST HTTP 503, navegació i comprovar zero writes en WEB/SIF. No activar flags, no integrar #903/#1130 sencers, no fer merge o desplegament com a resultat d'aquest dossier.


## Evidència local reproduïda sobre els blobs publicats (23/10/2026)

- **12/12 PASS** de l'script original `intranet/tests/uc002-legacy-modal-ui.test.cjs` (codi #903 adaptat: validacions de lectura i bloqueig legacy); **guard #1167 PASS** amb totes les seves assertions, incloent click, submit/Enter, pantalla aliena i absència de transport.
- **13/13 assertions PASS** al simulador V8 del modal: registre de captura, absència de cercador competidor, panell dins la modal, identificador de matrícula, enllaç workspace, reobertura idempotent, POST de lectura amb CSRF, gestió explícita del 503, desbloqueig del botó i bloqueig dels antics controls. Prova pròpia `intranet/tests/uc002-consulta-alumne-minimal-bridge.test.cjs` **executada amb emulació de `node:fs`, `node:vm` i `assert` sobre bytes GitHub exactes: PASS**.
- Els tests indicats s'han executat en **V8 aïllat amb mòduls Node simulats**, no sota el procés binari `node`. El PHP no s'ha sotmès a `php -l` en aquest tall. No declarar això com a navegador real, navegador amb jQuery, HTTP, MySQL, permisos, CSRF de sessió, HMAC, E2E o CI.
- **Blobs comprovats**: guard `03cb55cc08bf` (#1167); consumidor `ce106b0f4969` (adaptació de #903); pàgina `8fff08694f4c`; endpoint 503 `91be85be7ee1`. Els dos GET antics són 410 a `main` sense edició en aquesta branca.

**NO-GO funcional pendent:** integrar amb garanties el cercador i el modal de #1130, verificar el JS original en navegador real, mantenir la retallada de funcions de l'Intranet i l'endpoint SIF/workspace 503. Cap prova anterior autoritza la retirada dels 503, la modificació de cobraments ni el merge a main.


## Continuació 23/10 — cerca existent de matrícula i reobertura segura

**NOVA IMPLEMENTACIÓ EN AQUESTA CANDIDATA; flag OFF; cap efecte monetari.**

1. La cerca completa original de nom, cognoms, DNI i filtres avançats de #1130 **NO es pot executar a main**: falta `intranet/js/alumnes-mostrar-alumne.js`, `ajax/mostrarMain_v5.php` i `ajax/alumnes/mostraModalConsultaInformacio.php` en el checkout canònic; `intranet/Intranet.php` està buit. No es promocionen 3.081 línies JS ni el PHP llegat que deserialitza la sessió per ressuscitar la cerca. Aquesta limitació és independent del lector UC002.
2. La cerca segura **ja existent en main** `uc1120-discount-document-form` → `ajax/alumnes/uc116ResumDescompte.php` (acció `search_document`) → `UC116DiscountSummaryReader::searchDocument` proporciona matrícules per document exacte només als actors autoritzats per UC116 **i** Consulta alumne. No es canvia ni el SQL, ni el formulari, ni els camps, ni les regles d'autorització. Aquesta cerca **no equival** al cercador complet de #1130 ni està disponible als altres rols.
3. Únicament quan el flag `SIF_UC002_LEGACY_MODAL_READ_ENABLED=1` *i* l'autorització UC116 de la pàgina es compleixen, la pàgina presenta un botó additiu que reutilitza l'ID seleccionat per aquest cercador (o introduït en el mateix camp de matrícula). `uc002-legacy-modal-consumer.js` crea un `<dialog>` natiu amb identificador propi `uc002-consulta-readonly-dialog`; no duplica ni depèn de `#modalConsultaInformacio` original. La consulta usa el mateix POST de lectura amb CSRF a `uc002ModalConsulta.php` (segueix HTTP 503 incondicional); també ofereix una navegació ordinària a `/alumnes/pagaments/` (segueix 503). Sense dades de pagament del navegador, mutació, correu, factura ni canvi de deute.
4. Correcció necessària al modal original de #903: revalidar `#id-insc` **a cada obertura**, substituir la subfitxa quan varia l'ID i bloquejar formularis tancats i respostes asíncrones del context anterior. Això evita que una resposta de matrícula A s'imprimeixi en una consulta de matrícula B. La reobertura amb el mateix ID no duplica la fitxa.

**Regressions executades amb V8 i host `fs/path/vm` simulat sobre blobs GitHub publicats:** `uc002-legacy-modal-guard.test.cjs` PASS, `uc002-legacy-modal-ui.test.cjs` **12/12 PASS**, `uc002-consulta-alumne-minimal-bridge.test.cjs` PASS (inclou intercanvi 12→13→14 i resposta pendent), `uc002-existing-search-shortcut.test.cjs` PASS (selecció invàlida, obertura de dialog, POST CSRF, canvi 12→13, tancament del formulari anterior, enllaç workspace). **140 assertions executades entre les quatre suites** en l'emulació; no s'afirma que s'hagin executat sota binari Node/DOM/jQuery real ni que hi hagi evidència HTTP/BD.

**Barreres inalterades:** dos mutadors GET econòmics 410 a main, endpoint SIF de consulta 503, pàgina workspace 503, cap emissió fiscal ni backend de pagament nou. **No activar el flag per les proves sintètiques**. Aquest increment només prepara UI segura per al futur cutover i manté la PR #1231 DRAFT/NO-GO fins a proves de PHP, servidor real, DB/ACL/CSRF/HMAC i autorització de desplegament. Les funcionalitats originals de cerca completa, modal general i edicions no estan restituïdes.
