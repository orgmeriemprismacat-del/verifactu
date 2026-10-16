# Adaptacions de la intranet principal

## Control de vigència de l'esquema INTRANET — 14/10/2026

**Aquest apartat preval sobre els recomptes històrics datats de 10–11/10 que es conserven més avall.** No són quatre revisions que s'hagin d'importar en cadena, sinó *variants de composició i data*. El nombre de taules, per si sol, no certifica el seu DDL, desplegament ni migracions aplicades.

| Variant | Total | Composició / motor | Funció |
| --- | ---: | --- | --- |
| **Bootstrap legacy** | **14** | Export històric de `intranet_prisma`, MyISAM | Reproducció estricta de l'esquema antic; **no** barrejar amb el greenfield. |
| **Greenfield base** | **15** | **11** taules històriques conservades + **4** de nova arquitectura, InnoDB/utf8mb4 | Model nou de referència, sense les dues taules de notificacions. |
| **Variant intermèdia** | **16** | Conserva `model_calendaris` del model antic, exclosa del greenfield vigent | Compatible amb un import anterior; **no** fer `DROP` ni tornar a importar sense inspecció. |
| **Model nou ampliat** | **17** | **15** del greenfield + `notificacions` + `notificacions_usuaris` | Ampliació separada per al circuit de notificacions SIF→INTRANET. |

**Baselines conegudes, sense inspecció live en aquesta revisió:**
- `intra_dev`: l'export DDL del tall **11/10/2026** descriu **17 taules**, incloses les dues de notificacions. És evidència d'aquell tall, **no** una revalidació de l'estat desplegat avui ni del funcionament del writer/consumer.
- `intra_pre`: **baseline físic pendent de contrast** (taules, motors, claus, índexs, migracions, dades i permisos); no extrapolar-li ni el recompte de DEV ni la declaració anterior de BD buida.
- `intranet_prisma` (PROD): el dump **10/10/2026** descriu **14 taules MyISAM**. És la referència històrica, no una consulta actual a producció, i **no s'ha modificat**.
- No hi ha una BD TEST d'INTRANET independent confirmada. Els recomptes de scripts SQL no són un inventari de les bases físiques.

**Regla d'importació:** inventariar la baseline de cada entorn i confrontar-la amb els SQL per taula i per migració, sense repetir cap bootstrap ni aplicar a cegues migracions additives que ja estiguin incorporades. El preflight ha de distingir, com a mínim, 15/16/17 taules, presència de `model_calendaris`, taules de notificacions, motors, codificació, FKs, índexs i estat dels permisos. Conservar la taula antiga fins a decidir-ne la retirada amb dades i consumidors verificats. Registrar resultat, data i procedència de cada import real.

**Permisos:** les taules `intra_user_role`, `intra_role_permission` i `intra_apartat_permission` no activen per si soles l'autorització nova. Mapar els ACL legacy (`usuaris.ROLS`, `funcionalitats.ROLS`, `apartats.ROLS_*`), preparar backfill verificable, provar accessos per rol i revocacions, fer el tall de lectura/escriptura amb control de regressió i rollback, i només després retirar els controls antics.

**Frontera fiscal:** mantenir `motiu_canvi` com a traça **administrativa** del canvi de curs i vincular-la, en els esdeveniments nous, amb `course_change_event` del **SIF**, autoritat econòmica/fiscal. La presència d'estructura i de lectors no acredita un writer INTRANET idempotent ni el circuit E2E.

**Límit d'aquesta revisió:** s'han contrastat fitxers i exports versionats; **no s'ha consultat ni modificat cap base de dades live**. No se'n deriva cap obligació de redisseny general de la BD.

Referències: [arquitectura objectiu](../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md), [auditoria de traça i migracions](../documentacio/05-bases-de-dades/AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md), [notificacions SIF→INTRANET](../documentacio/05-bases-de-dades/IMPLEMENTACIO-TRES-CIRCUITS-DEV-2026-10-11.md) i [mapa físic del tall 11/10](../documentacio/05-bases-de-dades/MAPA-RELACIONS-4-BD-DEV-2026-10-11.md).

---

**UC-001, cercadors i històric (12/10/2026):** [lectors selectius WEB/GESTIO amb política FULL](../documentacio/04-casos-us/UC-001/32-cercadors-i-historic-separat-2026-10-12.md). Tres adapters POST, sense objecte Intranet serialitzat ni escriptures. 128 comprovacions HTTP/MySQL locals, 185 assertions de quatre regressions i10 lints PASS. `ConnexioGestio` exigeix configuració externa i només DEV/TEST; cap fallback cap a WEB o PROD. Resten5/42 dependències i proves del canal complet. Fixture SQL només per a test sintètic. Part del lot ja observada al commit4a828, nous deltes locals per pujada manual; no desplegat.

**UC-001, increment de formulari (12/10/2026):** [adaptador GET restringit, renderer i errors genèrics](../documentacio/04-casos-us/UC-001/30-continuacio-formulari-i-precisio-2026-10-12.md). Sense dispatch Intranet legacy, amb sessió/rol/origen/flags/pins. Canal local 63/63 PASS; 8/39 prerequisits absents, pàgina completa encara bloquejada. Nous canvis locals per revisió i pujada manual; cap activació. La nota següent és la fotografia del lot anterior.

**UC-001, continuació local 12/10/2026:** [dossier de sessió/canal/dependències](../documentacio/04-casos-us/UC-001/24-canal-sessio-i-dependencies-2026-10-12.md). Els connectors mínims de lectura no substitueixen les classes legacy d'escriptura. Els proxies nous només es preparen per DEV/TEST amb flags i pins explícits; PRE/PROD bloquejats. 10/38 dependències de pantalla absents; no és un paquet desplegable. Canvis locals pendents de revisió/publicació manual.

**Decisió actual (11/10/2026):** `motiu_canvi` es manté per traçabilitat del motiu de canvi de curs i es prepara el vincle únic amb `course_change_event` del SIF. `model_calendaris` queda exclosa del nou greenfield. **15 taules** per instal·lació nova; les importacions antigues amb la taula obsoleta poden quedar en **16** i no s'han d'esborrar automàticament. [Auditoria i procediment actual](../documentacio/05-bases-de-dades/AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md).


**Model recomanat per INTRANET nova (10/10/2026):** [15 taules greenfield InnoDB/utf8mb4, amb rols/permisos i journal SIF](../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md). Els scripts de `intranet/database/bootstrap/` segueixen sent una alternativa de reproducció estricta legacy (14 taules MyISAM). **No executar totes dues variants** a `intra_dev`/`intra_pre`. La BD productiva `intranet_prisma` no es modifica.


**Pla històric de bootstrap (10/10/2026; superat com a fotografia de `intra_dev`):** `intra_dev` i `intra_pre` es van comunicar inicialment com a buides. Els [dos imports structure-only des de `intranet_prisma`](../documentacio/05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md) proposaven 14 taules per destí; no eren el model greenfield. La nota d'aquell dia deia que no s'havia executat l'import, però l'export posterior de DEV descriu 17 taules. No extrapolar l'estat de DEV a PRE.



> **Bases de dades (confirmació 10/10/2026):** [Noms de les bases de dades i separació d'entorns](../documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen una BD TEST independent confirmada**. La nomenclatura no acredita connexions ni migracions desplegades.

**ESTAT: migració parcial; no és una aplicació completa ni un paquet autoritzat per desplegar.**

Aquesta carpeta recull només codi **modificat o nou** de la intranet quan se n'ha contrastat el diferencial respecte d'`original/intranet/` i `codi-drive/intranet-actual/`. `original/` queda immutable; `codi-drive/` continua essent una còpia de comparació, i `sif/` no es trasllada ni es modifica per reorganitzar canals.

## Primer bloc: UC-002 — retirades de dos mutadors GET

Els fitxers següents són `HTTP 410 Gone` autònoms que **no requereixen cap classe, BD, sessió ni include**:

- `ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php`
- `ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php`

Cada fitxer és còpia bit a bit (mateix SHA de blob) del **canvi desenvolupat** a la branca `fix/uc-002-payment-workspace-cutover-2026-10-08` / PR #242. A la còpia de `main` els mateixos noms encara són mutadors legacy per `GET`. **No** s'ha alterat aquella còpia ni l'original.

Els endpoints no substitueixen per si sols el workspace de pagaments; faltaria integrar la pantalla, JS, token CSRF, autorització i contracte SIF, així com confirmar els consumidors dels endpoints antics.

## Bloqueig de cutover identificat (UC-002)

**NO_GO de desplegament** mentre no s'hagi substituït el consumidor `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` (referenciat per `alumnes-mostrar-alumne.php`) que fa `GET` als dos endpoints des del modal, amb operacions `save` i `save-send`. També hi ha còpies `.min.js` i `-prova.js` que requereixen delimitació d'ús.

[Traçabilitat exacta de pàgina, funcions i línies](../documentacio/04-casos-us/UC-002/01-consumidors-get-pagaments-2026-10-09.md). No n'hi ha prou amb mostrar 410: cal garantir la substitució del flux i que la notificació legítima no desapareix ni es duplica.

## Prova local reproduïble

```bash
bash intranet/tests/run-uc002-tombstones.sh
```

Fa `php -l` sobre tots dos fitxers i els invoca amb mètodes GET/POST simulats en PHP CLI, comprovant `http_response_code() = 410`, resposta JSON amb `ok=false`, `mutation_performed=false` i ruta del nou workspace. No executa SQL, correus ni pagaments.

**Límit:** una prova CLI no certifica la configuració Apache/nginx, rewrites, permisos, consumidors JS ni funcionalitat E2E amb BD i SIF. No publicar aquests fitxers en un servidor sense planificació del cutover i proves de regressió.

## Referència de procedència i estat

- [Matriu de procedència, SHA, proves i bloquejos](../00-control/03-inventaris/uc002-tombstones-intranet-2026-10-09.md).
- [Auditoria documental UC-002](../documentacio/04-casos-us/UC-002/00-auditoria-baseline-cobrament-2026-10-09.md).
- [PR original de la correcció #242](https://github.com/orgmeriemprismacat-del/verifactu/pull/242).

Aquests fitxers són **IMPLEMENTATS A BRANCA / VALIDATS EN PROVA LOCAL AÏLLADA**. L'estat de producció és **PENDENT**; `main` no acredita el desplegament real. Cap usuari final els hauria d'utilitzar com a prova que ja s'ha retirat la mutació legacy.

## Segon bloc compartit: UC-001 — frontera SIF de factures

S'han incorporat a `intranet/` `LegacyInvoiceMutationAuthorization.php` (PR #281), `SifAuthenticatedActor.php`, `SifInternalApiClient.php` i `SifLegacyInvoiceMutationGuard.php`. Són components compartits i **no tenen encara endpoints migrats que els consumeixin**. Les classes d'actor i client són còpies bit a bit del desenvolupament de `codi-drive/`; el guard nou exigeix contracte de resposta SIF `ok=true` per no permetre una mutació llegada amb una resposta ambigua. **No desplegar aquesta carpeta com una intranet funcional.**

Tests locals acotats:

```bash
bash intranet/tests/run-uc001-boundary.sh
```

**Evidència i límit:** [lot 2 UC-001](../documentacio/04-casos-us/UC-001/05-frontera-compartida-intranet-sif-2026-10-09.md). 36 proves unitàries locals (amb fake de client SIF), sense HTTP, MySQL ni validació del client real; cal executar-les en còpia completa abans d'activar-los. El cutover dels AJAX de factures i dels clients UC-005/007 segueix **NO-GO**.

## Tercer bloc preparatori: UC-001 — CSRF de sessió (encara sense endpoints)

`IntranetMutationCsrf.php` afegeix tokens de 32 bytes per sessió i àmbit amb TTL 7200 s, validació de `POST` i `X-CSRF-Token` i comparació constant-time. `intranet/tests/test-uc001-intranet-mutation-csrf.php`: 16/16 proves CLI PHP 8.4.24 locals, SHA Git del blob nou comprovat. Runner `intranet/tests/run-uc001-boundary.sh` ampliat, però la suite completa i CI del head **no** s'han executat. **Cap endpoint l'utilitza encara**; sense promocionar JS, `original/`, `codi-drive/` o `sif/`. [Traça i gate del lot 4](../documentacio/04-casos-us/UC-001/07-csrf-preparacio-i-integracio-2026-10-09.md). Control de concurrència, sessió/rol i UC-005/007 segueixen pendents. Producció **NO VERIFICAT**; NO-GO de cutover.

## UC-001 · Enduriment posterior del guard SIF (lot 6, 09/10)

`SifLegacyInvoiceMutationGuard` **ja no és un bypass silenciós** quan `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` no està activada: `assertLegacyMutationAllowed`, `assertLegacyEnrollmentAllowed` i `assertLegacyRelationAllowed` retornen error **503**. Si la protecció està activada però UC-007 no, també 503; si SIF demostra cobertura, 409. És un canvi del **codi preparat**, no dels servidors desplegats. `test-uc001-sif-boundary.php` actualitzat: **28/28 casos locals PHP 8.4.24 amb client stub**, SHA PHP exactes comprovats, sense HTTP ni MySQL. El canvi altera intencionadament la semàntica de la flag 0 per a futurs consumidors: revisar regressions UC-002/005/007 abans de cutover. [Detall, UML i limitacions](../documentacio/04-casos-us/UC-001/09-guard-configuracio-fail-closed-2026-10-09.md).

## UC-001 · Lot 7: resposta de cerca SIF incompleta no autoritza mutació

El guard compartit ara requereix els quatre camps reals `ok`, `results`, `count`, `has_more` després de rebre HTTP 2xx: `count` enter igual al nombre de resultats i `has_more` booleà explícit. La manca de metadades o inconsistències provoca 503; una factura coberta continua en 409. El test `test-uc001-sif-boundary.php` incorpora 10 casos dirigits nous i actualitza les fixtures de cobertura. **Encara no s'ha executat en aquest lot la suite completa ni s'ha desplegat**; la consulta per si sola no fa transaccional el writer llegat. [Dossier 10](../documentacio/04-casos-us/UC-001/10-g013-contracte-resposta-sif-2026-10-09.md).

## UC-001 · Lot 8: retirada preparada dels dos AJAX de factura, sense deploy

`ajax/alumnes/guardarDadesFactura_Factures.php` i `ajax/alumnes/anularFactura_Factures.php` són **noves versions 410** que no inclouen `Intranet.php`, no contacten MySQL/SIF i no executen cap writer. La protecció bloqueja l'operació obsoleta si els fitxers substitueixen les rutes realment; **NO s'han desplegat ni s'ha substituït el consumidor**. Contracte `ok=false`, `error_code=LEGACY_INVOICE_MUTATION_RETIRED`, `action`, `mutation_performed=false`. Tests `bash intranet/tests/run-uc001-legacy-tombstones.sh` amb **6/6 PASS en PHP CLI local** (GET/POST/PUT cadascun), SHA Git comprovats; no HTTP real ni MySQL.

**PROHIBIT DESPLEGAR EL LOT AÏLLAT:** les crides residuals dels JS d'`alumnes-factura.php` i `alumnes-mostrar-alumne.php`, el flux de rectificació UC-005/UC-074 i consultes UC-007 necessiten tall coordinat. El 410 pot impedir accions operatives legítimes si no s'ha habilitat el nou flux. [Dossier/porta d'acceptació](../documentacio/04-casos-us/UC-001/11-tall-endpoints-legacy-http410-2026-10-09.md). Es confirma ara `original/intranet/Intranet.php` existent (blob `1d7ff...`), sense modificar-lo.

## UC-001 · Lot 9: bloqueig verificable dels consumidors JS encara llegats

`intranet/tests/Uc001LegacyConsumerCutoverGate.php` i `check-uc001-consumer-cutover.php` inspeccionen originals, JS desenvolupats, pàgina i dos tombstones del lot 8 sense fer cap mutació. El CLI, executat en un **checkout complet**, retorna JSON (camins/SHA/línies) i exit **2** si observa residus, **3** si està estàticament net però exigeix E2E. No pot retornar exit 0. `test-uc001-consumer-cutover-gate.php` està al runner UC-001: **22/22 PASS locals PHP 8.4.24**, blobs verificats.

Segons blobs Git reals, el JS desenvolupat encara conté la crida a l'endpoint d'anul·lació a :1053, el modal residual a :1029 i un missatge d'èxit antic a :1067. **No promoure el fitxer complet de `codi-drive/`** ni desplegar els tombstones del lot 8 sense adaptar la interfície, provar UC-005/007 i preparar el tractament de factures històriques. [Dossier lot 9](../documentacio/04-casos-us/UC-001/12-consumidors-js-gate-no-go-2026-10-09.md).

## UC-001 · Lot 10: JavaScript de factures staged, encara sense pàgina integrada

`js/alumnes-factura.js` és còpia del candidat `codi-drive/intranet-actual/js/alumnes-factura.js` blob `967395873d063b2b6564c331878c4b9e6a7a02bf` **només amb el modal i POST d'anul·lació llegada eliminats** (bloc de 100 línies). El resultat SHA `38787edc91fa63657fc6f551d97f86b452448188` manté exactament el prefix/sufix i tots els fluxos UC-005/007 existents; no s'ha copiat cap fitxer de `sif/` o dels altres portals. No hi ha `intranet/alumnes-factura.php` migrat que l'invoqui: **no desplegar aquest JS aïlladament**.

`tests/Uc001StagedInvoiceJsAudit.php` i `check-uc001-staged-invoice-js.php` validen la SHA origen, l'única regió retirada, els marcadors de facturació/consulta i el bloqueig de les rutes llegades; sempre NO-GO (exit 2 bloquejos, exit 3 fonts mancants o E2E pendent). Test de fixtures `tests/test-uc001-staged-invoice-js.php`: **25/25 PASS locals PHP 8.4.24**; runner UC-001 ampliat. El navegador, Node per a tot el JS, la pàgina, UC-005/007, MySQL i preproducció encara no estan verificats. [Dossier lot 10](../documentacio/04-casos-us/UC-001/13-js-staging-sense-anullacio-legacy-2026-10-10.md).

## UC-001 · Lot 11: pàgina de factures amb preflight de seguretat, encara NO-GO

`alumnes-factura.php` està preparada però **retorna per defecte HTTP 503 JSON** sense consultar sessió ni mostrar la pantalla o un token. `Uc001InvoicePageCutoverGate.php` exigeix *simultàniament* `SIF_UC001_INVOICE_PAGE_ENABLED=1`, `SIF_UC007_QUERY_ENABLED=1`, `SIF_UC005_RECTIFICATION_UI_ENABLED=1` i `SIF_UC001_APPROVED_JS_BLOB=38787edc91fa63657fc6f551d97f86b452448188`; també requereix 26 fitxers no buits i verifica SHA Git del JS staged i dels dos mutadors 410. Cap flag ni path es configura aquí o a producció.

Quan les dependències siguin presents, la pàgina encara haurà de passar `LegacyInvoiceReadContext::open` (sessió + autorització de lectura) i `SifRectificationAccess::resolve` (rol UC-005 d'edició) abans d'obtenir un CSRF; les fallades retornen 401/403/503 sense filtrar dades internes. **Això és codi preparatori, no una autorització per activar el flag.** Falten 9 endpoints AJAX de consulta/rectificació/document al directori `intranet/ajax/alumnes/`, més dependències compartides de UC-005/007; no copiar-les sense coordinació.

Proves: `php intranet/tests/test-uc001-invoice-page-cutover.php` (fixtures temporals), `bash intranet/tests/run-uc001-invoice-page-disabled.sh` (GET/POST/PUT 503), `php intranet/tests/check-uc001-invoice-page-cutover.php` (JSON release gate **exit 2 o 3, mai 0**). El smoke equivalent sobre codi byte-idèntic PHP 8.4.24 ha passat **3/3**, lint d'ambdós PASS; fixture complet, HTTP real, navegador, MySQL, SIF i PREPROD pendents. [Dossier lot 11](../documentacio/04-casos-us/UC-001/14-pagina-cutover-fail-closed-2026-10-10.md).

## UC-001 · Lot 12: consulta per a lectors i control separat de UC-005

L'edició/rectificació no és una condició per consultar la pàgina: amb preflight complet i `LegacyInvoiceReadContext::open` autoritzat, un **403 únicament d'edició UC-005** es converteix en mode lectura (`enabled=false`, CSRF buit). `Uc001InvoicePageActorMode.php` genera CSRF només quan UC-005 valida l'actor; 401/5xx i errors imprevistos continuen fail-closed. La pàgina **revalida lectura UC-007 després de refrescar rols**. Quan el gate passa, només GET és permès: POST/PUT/HEAD retornen 405 sense sessió ni token.

Nou gate de **27 dependències**, inclòs el helper lector, sense activar cap flag. Prova de política PHP local amb fitxers byte-idèntics a GitHub: **21/21 PASS**. Test nou de runtime simulat amb còpia de la pàgina i stubs **escrit però pendent d'execució completa**; cap MySQL/SIF/HTTP servidor/PREPROD. [Dossier lot 12](../documentacio/04-casos-us/UC-001/16-rol-lector-vs-editor-i-get-only-2026-10-10.md). **No desplegar encara**.

## UC-001 · Lot 13: flags de consulta UC-007 independents de la rectificació UC-005

La pàgina staged necessita `SIF_UC001_INVOICE_PAGE_ENABLED=1` i `SIF_UC007_QUERY_ENABLED=1` per consultar. **No** necessita `SIF_UC005_RECTIFICATION_UI_ENABLED=1`: absent/buit/0 significa lectura, sense exigir el servei ni l'endpoint UC-005 (preflight de **25** fitxers, pins del JS i dos 410 inclosos). Només `SIF_UC005_RECTIFICATION_UI_ENABLED=1` habilita comprovar l'accés secundari d'edició i augmenta el preflight a **27** fitxers. Valors ambigus del flag (true, yes, ON, 1 amb espais) es rebutgen per evitar desalineament amb el proxy UC-005. Amb flag 0, la pàgina **no fa include** de `SifRectificationAccess.php` ni demana CSRF, encara que l'operador tingui rol d'edició.

Continua `safe_to_deploy=false`: en l'arbre disponible queden **16 dependències absents de lectura**, no executades ni promovudes; cap flag s'ha activat. Els tests de preflight i runtime mock s'han ampliat per comprovar 25/27 dependències, flags invàlids i UC-005 absent. [Dossier lot 13](../documentacio/04-casos-us/UC-001/16-flags-uc007-uc005-independent-2026-10-10.md). Ni els tests estàtics ni el merge de preparació equivalen a un GO de PREPROD/PROD.

## UC-001 · Lot 14: recursos de navegador ara formen part del preflight

El gate d'entrada `Uc001InvoicePageCutoverGate.php` verifica, a més dels controladors fiscals, **`ajax/mostrarMain.php`, `js/general.js` i sis CSS locals** que la pàgina carrega efectivament. Sense algun d'aquests recursos es bloqueja el rendering amb el mateix 503 fail-closed; no es carreguen HTML/CSRF. Recompte revisat: **33 prerequisits en mode només consulta, 35 amb UC-005**. Al `main` inspeccionat del lot hi ha **24 absents** en mode consulta (9 presents), incloent-hi els 8 nous; no canvia cap flag ni endpoint de consulta.

`tests/test-uc001-page-browser-assets.php` comprova el contracte entre les referències de pàgina/JS i la llista del gate, més comportament de fitxers absents/buits; incorporat al runner. **35/35 PASS locals amb PHP 8.4.24**, gate i test byte-idèntics a la branca, amb JS d'assaig reduït i marcador del JS real contrastat a GitHub. No equival a E2E ni a un checkout complet. [Dossier lot 14](../documentacio/04-casos-us/UC-001/16-gate-assets-navegador-2026-10-10.md). **NO-GO, no activar**.

## UC-001 · Lot 16: pin de versió i aprovació per a la frontera de sessió

El preflight de `alumnes-factura.php` NO accepta simplement una còpia no buida de `inc/comprovarSessio.php` o `LegacyInvoiceReadContext.php`: requereix **dos valors de SHA Git blob revisats explícitament** a `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB` i `SIF_UC001_APPROVED_READ_CONTEXT_BLOB`. Sense els dos valors, amb format incorrecte o quan els bytes instal·lats no coincideixen: `NO_GO_INCOMPLETE_PAGE` / HTTP 503 i `safe_to_deploy=false`. No s'ha configurat cap pin operatiu ni es considera aprovada la PR draft #409/#417 d'UC-007. Aquest pin detecta canvis de versió però **no demostra la seguretat del codi, autenticació criptogràfica o l'autorització real**; Git SHA-1 no és una prova criptogràfica de confiança davant actors adversaris.

`tests/test-uc001-session-approval-pins.php` conté **28 comprovacions PHP reals, totes PASS** en PHP 8.4.24 local amb gate i test exactament byte-idèntics als fitxers GitHub; el runner UC-001 l'executa. El test ampliat de preflight també comprova aprovar/denegar els dos components amb fixtures, però no s'ha executat íntegrament sobre checkout real. Encara faltaven 24 dependències en mode lector al lot 14; no s'han promogut els endpoints UC-007/005. [Dossier lot 16](../documentacio/04-casos-us/UC-001/18-pins-sessio-context-read-2026-10-10.md). **NO-GO.**

## UC-008 · Candidata sobre main amb entrades desactivades

La consolidació de #315 conserva client signat sense redireccions, token de launch, pàgina, dos AJAX, CSS/JS i proves. `SifIncidentPanelRuntimeGate` retorna **503 abans de carregar sessió** amb flag absent/0 o fora de DEV; flag exacta 1 i bootstrap present són requisits tècnics, no aprovació per activar. **Preparació desactivada; NO-GO d'activació/desplegament**. Lint de 7 PHP i runner aïllat: 44 PASS / 0 FAIL en PHP 8.3.6; blobs comprovats. JavaScript syntax passa; sessió/HTTP/E2E pendents. [Procedència, gate i bloquejos](../00-control/04-auditories/2026-10-12-pr-315-overlay-disabled.md).
