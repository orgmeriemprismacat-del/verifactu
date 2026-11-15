# UC-002 — Auditoria documental, fiscal, tècnica i de traçabilitat (29/10/2026)

> **Abast:** «Registrar pagament sobre factura existent» i les seves fronteres Consulta alumne, UC-023 (primera F1/fraccions), UC-047 (projecció WEB), UC-058 (rebut), notes `SAVE/SAVE_SEND`. **Tipus:** auditoria documental **sense mutació funcional**, ni activació, migració, SMTP o deploy. **Veredicte de la documentació integrada en el SHA auditat: PARCIAL.**
>
> **Baseline immutable:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (28/10/2026 15:19:19 UTC), [commit](https://github.com/orgmeriemprismacat-del/verifactu/commit/6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7). Una PR posterior no canvia la fotografia de l'auditoria. **NO s'han executat** PHP/Node/MySQL/HTTP/AEAT en aquesta auditoria.

## 1. Regles de lectura i fonts

- [AGENTS.md](../../../AGENTS.md), [índex documental](../../README.md), [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [fraccionament](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) i [decisió conjunta](../../../00-control/01-governanca/DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md).
- [Dossier UC-002](README.md) i [UML ACTUAL/FINAL datat del 09/10](02-contraste-semantic-modal-i-uml-2026-10-09.md) **històrics** respecte als deltes posteriors. [UML del codi real a aquest SHA](2026-10-29-uml-operativa-main.md) complementa l'antic sense substituir l'històric.
- [Governança documental de compliment](../../00-governanca-documental/02-compliment-fiscal.md), [dossier AEAT compartit](../../06-compliment-aeat/README.md) i [entorns](../../../sif/config/ENVIRONMENTS.md).
- **PR fusionades contrastades:** [#1231](https://github.com/orgmeriemprismacat-del/verifactu/pull/1231), [#1240](https://github.com/orgmeriemprismacat-del/verifactu/pull/1240), [#1241](https://github.com/orgmeriemprismacat-del/verifactu/pull/1241), [#1242](https://github.com/orgmeriemprismacat-del/verifactu/pull/1242), [#1244](https://github.com/orgmeriemprismacat-del/verifactu/pull/1244), [#1245](https://github.com/orgmeriemprismacat-del/verifactu/pull/1245), [#1246](https://github.com/orgmeriemprismacat-del/verifactu/pull/1246), [#1247](https://github.com/orgmeriemprismacat-del/verifactu/pull/1247), [#1248](https://github.com/orgmeriemprismacat-del/verifactu/pull/1248), [#1250](https://github.com/orgmeriemprismacat-del/verifactu/pull/1250), [#1251](https://github.com/orgmeriemprismacat-del/verifactu/pull/1251), [#1253](https://github.com/orgmeriemprismacat-del/verifactu/pull/1253), [#1254](https://github.com/orgmeriemprismacat-del/verifactu/pull/1254), [#1262](https://github.com/orgmeriemprismacat-del/verifactu/pull/1262), [#1263](https://github.com/orgmeriemprismacat-del/verifactu/pull/1263), [#1274](https://github.com/orgmeriemprismacat-del/verifactu/pull/1274), [#1276](https://github.com/orgmeriemprismacat-del/verifactu/pull/1276), [#1278](https://github.com/orgmeriemprismacat-del/verifactu/pull/1278) i **[#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), fusionada el 27/10/2026**.
- **No fusionades:** [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218) OPEN/DRAFT, [#1243](https://github.com/orgmeriemprismacat-del/verifactu/pull/1243) OPEN/DRAFT, [#1261](https://github.com/orgmeriemprismacat-del/verifactu/pull/1261) OPEN. [#215](https://github.com/orgmeriemprismacat-del/verifactu/pull/215) CLOSED **sense merge**, no és prova d'integració.
- Incidències obertes: [#1237 SAVE_SEND](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237), [#1239 acceptació ajornada](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). Les dates, SHA i estats d'aquesta secció són la consulta puntual de GitHub del 29/10, no una regla per a futurs HEAD.

## 2. Estat funcional observat a `main`

**Actors:** operador autoritzat d'Intranet, adaptador HTTP d'Intranet, SIF/PAY com a autoritat de cobrament, BD SIF, projector WEB, UC-047 per a resum/journal, UC-058 per a outbox, supervisor bancari (UC-023). **AEAT no intervé en el simple CHARGE sobre factura vàlidament emesa.**

**Precondicions del subflux ordinari preparat:** factura SIF existent `F1`/sèrie `A`/`ISSUED`; inscripció CURS inequívoca; rol i HMAC vàlids; `INTRANET` amb `MANUAL` o `TRANSFERENCIA`, moviment `CHARGE`; rebut real verificable (referència estable i banc quan és transferència), UUID de comanda i imports exactes; sense casos especials o assignacions ambigües. El pilot exigeix `SIF_UC002_ORDINARY_CORE_ENABLED=1` i entorn no productiu. **Això no habilita la pàgina:** el 503 és independent del flag.

**Flux *dissenyat i cablejat* després del futur cutover:** operador consulta context SIF → valida factura i origen en servidor → comprova rebut i duplicitat → `PaymentActionGateway` / `PaymentService::registerPaymentInTransaction` → atribució de cobrament i `enrollment_fund_movement` sota transacció SIF → COMMIT → projector WEB només si flag separat → resum UC-047 després d'ACK WEB exacte → outbox UC-058 amb rebut original. Errors postcommit generen `PENDING/REVIEW` i `retry_payment=false`, mai segon CHARGE.

**Flux accessible actual:** `intranet/alumnes-pagaments.php` i `intranet/ajax/alumnes/{efectuarPagament.php,mostrarModalInfoPag.php,uc002ModalConsulta.php,uc002ObservacionsPagament.php}` tornen **503 abans del dispatch**. Els `guardarDadesPagament_ConsultaInformacio.php` i `guardarEnviarDadesPagament_ConsultaInformacio.php` antics tornen **410**. `SAVE_SEND` no és un CHARGE; política 403/HOLD sense SMTP. `sif/public/api/payments/manual-notice.php` té 503 propi. **No confondre handlers escrits amb servei ofert.**

**Alternatives i errors:** factura aliena/rectificada/no F1-A, PACK/GRUP/USOC/REGAL/empresa, reclamació/compensació/devolució, referència contradictòria, saldo insuficient, assignacions múltiples o ambigües → rebuig/flux propietari, sense diners nous. `ISSUE_AND_PAY` remet a UC-023 i guard propi; un guard absent falla tancat. ACK perdut exigeix relectura d'identitat original; fallada WEB o UC-047/058 després del COMMIT no desfà el cobrament ni autoritza un replay monetari nou.

## 3. Inventari i contrast de codi

| Àrea | Fitxer / evidència ancorada al SHA | Estat documental | Observació/acció |
| --- | --- | --- | --- |
| Dossier | `documentacio/04-casos-us/UC-002/README.md` | DESACTUALITZAT | Addendes de #1331 encara diuen «en branca» tot i la fusió; tall principal 23/10; actualitzar navegació i estat sense esborrar històric. |
| Històric/UML | `02-contraste-semantic-modal-i-uml-2026-10-09.md` | DESACTUALITZAT | Diagrames ACTUAL/FINAL del 09/10 útils com a antecedent, no com a model del codi 29/10. |
| Governança | `AGENTS.md`, `DECISIONS-FRACCIONAMENT-2026-10-11.md`, `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md` | COMPLET I ACTUALITZAT per al criteri de separació d'estats | Reutilitzar, no duplicar ADR. |
| Registre SIF | `sif/public/api/payments/register.php` blob `7841f996a6a3893f3498df3c2d3391d3aa3ee823`; `PaymentService.php` blob `82f5f2d907b9352d0319b299b635b3eb6e36afa5` | PARCIAL | Documentar contracte signat, resposta i codis per variant; la ruta SIF comparteix altres canals. |
| Frontera factura | `Uc002ManualInvoiceScopeGuard.php` blob `f19f36d49b6e402d3cb234d8ce1a4fd024076d43`; `OrderedEnrollmentPaymentPlan.php` | PARCIAL | Locks `FOR UPDATE`, F1/A/ISSUED i saldo/assignació; provar MySQL. |
| Rebut / procedència | `PaymentEnrollmentFundAllocationService.php`, `PaymentRepository.php`, `EnrollmentFundMovementRepository.php` | PARCIAL | Contracte per `UUID_PAYMENT`, `UUID_FACTURA`, inscripció i lot. |
| Projecció WEB | `Uc002WebPaymentProjectionRuntime.php` blob `a0ccb476e141bf03f0cb005ae0144a6870a88388`; `recover-uc002-web-payment.php` | PARCIAL | Postcommit i represa sense re-CHARGE; controlar flags/ACKs. |
| Resum/avís | `Uc002OrdinaryManualReceiptPostcommitRuntime.php` blob `8285a47f446a510bb5d1f3686d946c470a77f9e9` | DESACTUALITZAT al README | Ja és a main per #1331; requereix quatre flags independents OFF i no envia SMTP inline. |
| Intranet | `alumnes-pagaments.php`, `ajax/alumnes/efectuarPagament.php`, `SifPaymentWorkspace.php` | PARCIAL | Fitxers preparats, però 503 incondicional; no es pot qualificar com a UI disponible. |
| Notes i correus | `uc002ObservacionsPagament.php`, `web/database/migrations/2026_10_18_uc002_payment_note_command_outbox.sql`; decisions SAVE_SEND | PARCIAL | DDL només versionada; no acreditar aplicada. SAVE_SEND/Secretaria (#1237) no està acabat. |
| SQL i preflight | `sif/database/diagnostics/UC002_SIF_PROJECTION_PREFLIGHT_READ_ONLY.sql`; `web/database/diagnostics/UC002_WEB_PROJECTION_PREFLIGHT_READ_ONLY.sql` | PARCIAL | Scripts SELECT-only existents, execució/resultats d'entorn NO VERIFICABLE. |
| Proves | `sif/tests/run-uc002-acceptance-gate.php`; `documentacio/04-casos-us/UC-002/2026-10-23-gate-24-suites-selectiu.md`; #1239 | PARCIAL | 13 PHP + 11 Node versionats; cap execució conjunta acreditada al SHA. No usar la mera presència de tests com a PASS. |
| SIF general | `documentacio/06-compliment-aeat/README.md`, `documentacio/00-governanca-documental/02-compliment-fiscal.md` | PARCIAL | Documents compartits amb tall antic, revisió global/versió efectiva pendent. |
| Declaració SIF | `documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md` segons índex fiscal | NO VERIFICABLE com a declaració aprovada | L'índex la qualifica explícitament **esborrany**. No n'exigir una per UC ni donar per acreditada la declaració de la versió efectiva. |

## 4. Cobertura funcional i traçabilitat

Aquesta és una **matriu de requisits**, no una certificació E2E. Les etiquetes de codi «existent» fan referència a main, no a desplegament.

| Requisit | Documentació | Diagrama | Codi a main | Prova | Estat |
| --- | --- | --- | --- | --- | --- |
| UC/actor/abast i exclusió de casos especials | README, DEC conjunta, decisió fraccions | UML activitat/seqüència 29/10 | `SifPaymentWorkspace::decide`, `Uc002ManualInvoiceScopeGuard` | `uc002-special-family-ui.test.cjs` present | PARCIAL (acceptació pendent) |
| F1/A existent, no doble factura | DEC-FRAC-01 i `2026-10-23-sif-core-selective-pilot-off.md` | ER/seqüència 29/10 | `Uc002ManualInvoiceScopeGuard`, `OrderedEnrollmentPaymentPlan` | `run-uc002-ordinary-invoice-charge-scope-offline.php` present | PARCIAL |
| CHARGE únic, idempotència i claims | `09-index-rebuts-i-atomicitat-2026-10-10.md`, README | estats/seqüència 29/10 | `PaymentService`, `PaymentRepository`, `register.php` | `run-uc002-manual-replay-identity-offline.php` present | PARCIAL |
| Fons per inscripció, assignació exacta | DEC-FRAC-05, dossier de nucli | ER/seqüència 29/10 | `PaymentEnrollmentFundAllocationService` | `run-uc002-reconciled-receipts-mysql.php` present, **no executat** | PARCIAL |
| Seguretat HTTP, ACL, CSRF/HMAC | `2026-10-24-consolidacio-gates-estatics.md`, README | activitat 29/10 | controllers 503; SIF autenticat | `uc002-composed-release-fences.test.cjs` present | PARCIAL |
| Consulta alumne i modal de notes | `2026-10-23-consulta-alumne-minima-1167-903.md`, DEC SAVE_SEND | component/activitat 29/10 | lector + POST 503, GET 410 | UI Node versionades | PARCIAL |
| Projecció SIF→WEB després de COMMIT | dossier de nucli i recuperació | seqüència/estats 29/10 | `Uc002WebPaymentProjectionRuntime`; CLI | `run-uc002-web-projection-cli-offline.php` | PARCIAL |
| UC-047 resum i UC-058 outbox | README **desfasat**, dossier UC-058 | seqüència 29/10 | `Uc002OrdinaryManualReceiptPostcommitRuntime` a main | `run-uc002-ordinary-postcommit-notice-no-db.php` | DESACTUALITZAT en dossier, codi integrat |
| Primera F1/CHARGE manual | DEC conjunta i dossier UC-023 | relació UC-023 29/10 | ruta propietària integrada però 503 | #1239, proves UC-023 separades | PARCIAL |
| SAVE_SEND alumne + Secretaria | DEC de 23/10; #1237 | activitat/modal 29/10 | 403/HOLD, cap lliurament autoritzat | proves de notes versionades | PARCIAL |
| Alta/encadenament/QR/AEAT només si s'emet factura | dossier SIF compartit | enllaç arquitectura compartida | `InvoiceService` i serveis SIF globals, **no** `register.php` per CHARGE ordinari | evidència fiscal E2E no acreditada aquí | NO VERIFICABLE com a conformitat global |

### Cobertura documental (criteri estricte, snapshot de main abans d'aquesta PR)

Es compten **9 paquets documentals requerits** i es considera complet només si contingut, vigència, codi i navegació són coherents, no pel nombre de fitxers. Resultat: **1/9 = 11,1% complet sense reserves** (governança); 8/9 parcials o desactualitzats (fitxa funcional, contracte API, arquitectura/transacció, dades/migració, fiscal SIF, UML operatiu vigent, matriu de proves executades, traça actualitzada). **No és 11,1% de codi implementat**, ni significa absència de la resta: hi ha cobertura documental històrica/preparatòria considerable. Amb aquesta PR s'han preparat **fitxa funcional, contractes API i d'arquitectura, persistència/migracions, matriu de proves, traçabilitat fiscal, contracte del modal i notes, matriu transversal de PR/blobs, auditoria i UML**, tots enllaçats al README UC-002. **No estan integrats a main** fins a una fusió posterior; això no converteix els resultats de proves pendents en PASS.

## 5. Abast VeriFactu i font normativa

**Classificació UC-002 ordinària: impacte fiscal INDIRECTE**: atribueix un cobrament ja confirmat a una F1/A ja emesa; conserva relacions, import/estat, procedència i traça, **no emet per si sola una segona factura ni un nou registre d'alta AEAT**. **Subflux UC-023 primera F1:** impacte fiscal DIRECTE, però en el propietari UC-023 i serveis globals `InvoiceService` / registres de factura; no imputar aquesta emissió a `UC-002/register.php`.

- **Obligacions normatives del SIF que no s'han de duplicar per UC:** RD 1007/2023, registres d'alta/anul·lació, integritat/encadenament i conservació, QR en factura; Ordre HAC/1177/2024, XML/format/empremta/especificacions i modalitat. El registre d'esdeveniments reglamentari específic és exigible als sistemes **no VERI*FACTU**, no indistintament a tots dos modes. L'auditoria interna d'accions econòmiques segueix sent una bona decisió de traçabilitat independent d'aquesta exigència.
- **Declaració responsable:** per producte/versió SIF del productor, no per UC; l'índex del repositori encara remet a un **esborrany pendent**. Distingir document aprovat de servei que el persisteix (`sif/src/Repository/SifDeclarationRepository.php`).
- **Només si hi ha emissió de factura:** numeració fiscal, identificació emissor/receptor, data, exempció quan pertoqui, registre/hash, PDF/QR, custòdia, AEAT i rectificacions són responsabilitat dels serveis SIF compartits. `REFUND`, rectificativa i anul·lació fiscal no són sinònims, ni es generen automàticament per registrar un cobrament ordinari.
- **Pendents de verificació global:** mode efectiu VERI*FACTU/no VERI*FACTU, versió real instal·lada, AEAT TEST/PRE/PROD, conservació, evidència de PDF/QR i cadena, política de reintents, declaració aprovada de versió, prova del tractament d'exempció i receptor en cada variant. No elevar aquests pendents globals a «defectes demostrats d'UC-002».

Fonts oficials consultades el 29/10/2026:
[RD 1007/2023 consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840),
[Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138),
[AEAT — FAQ SIF/VERI*FACTU](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes.html),
[AEAT — declaració responsable](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/certificacion-sistemas-informaticos-declaracion-responsable.html),
[AEAT — registre d'esdeveniments](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html).
El BOE consolidat de RD 1007/2023 mostra darrera actualització publicada **03/12/2025** a data de consulta. Els anuncis d'ajornament de 2028 **no substitueixen un canvi publicat al BOE**.

## 6. Cobertura UML

Vegeu [diagrames operatius del SHA auditat](2026-10-29-uml-operativa-main.md): **6 diagrames específics** (casos d'ús i límits, activitat, seqüència, estats, components, ER lògic) nous, conscients de les barreres 503/410, la primera F1 UC-023 i el postcommit de #1331. El diagrama de casos d'ús/actors del 09/10 continua com a **històric**; el nou diagrama explicita el límit i els actors sense atribuir disponibilitat als endpoints. Un desplegament específic UC-002 **NO APLICABLE**: reutilitza la topologia comuna WEB/INTRANET/PAY documentada a `sif/config/ENVIRONMENTS.md`. Les 6 peces noves són **NOMÉS EN PR** fins a integrar aquesta PR; no comptar-les com a cobertura de `main`.

## 7. Contradiccions i deutes concrets

1. **README #1331 desfasat:** ara fusionada; revisar les tres frases «candidata/en branca» i el tall canònic 23/10. Els fitxers `register.php`, `recover-uc002-web-payment.php` i `Uc002OrdinaryManualReceiptPostcommitRuntime.php` existeixen al SHA auditat.
2. **Dossier `2026-10-26-recuperacio-postcommit-uc023-047-058.md`:** manté la cronologia #1218/#1331 «candidata» i diu que el helper/CLI de recuperació UC-023 només són a #1218. Al SHA auditat, **els dos blobs són ja a main**; preservar l'històric i reclassificar-los amb la [matriu de PR/blobs actuals](2026-10-29-contrastos-transversals-i-procedencia.md). #1218 continua OPEN/DRAFT, sense merge global.
3. **UML 09/10:** «ACTUAL» llavors incloïa GET monetaris legacy; al SHA actual els GET canònics són 410 i els POST preparats són 503, no un canal econòmic navegable. Marcar la temporalitat, no esborrar.
4. **Evidències:** la porta 24 suites existeix; els 17/17 tests pures de política i inspeccions estructurals pertanyen a un tall i a un subconjunt concret, no proven l'HEAD complet ni validen el hosting.
5. **Migració notes:** DDL WEB versionada, resultat d'aplicació no acreditat; no confondre taula prevista amb taula física disponible.
6. **Declaració responsable SIF:** hi ha un esborrany de paquet global segons índex, però cap aprovació/versió efectiva verificada aquí; no signar ni publicar.
7. **Riscos de credencials i dades:** revisar segregació SIF/WEB, `getauthSecretaria()`, correu de matrícula, retorns HTTP i privadesa abans d'activar notes/SMTP. Sense assumir font de dades a partir de DOM.
8. **PR no fusionades:** no convertir el contingut de #1218/#1243/#1261 en codi de main per l'existència del mateix nom funcional en una altra PR.

9. **Índex UC-047:** el seu `README.md` afirma que #946 no s'ha integrat, però GitHub confirma la PR **MERGED** i `Uc047PostcommitInvoiceSummaryRuntime.php` és present a main; **correspon al front UC-047** actualitzar el seu índex, no a aquest front UC-002.
10. **Revisió dels diagrames de responsabilitat:** a `register.php`, el gateway invoca `PaymentService` i el controlador invoca separadament l'assignació de fons dins la mateixa transacció; el diagrama ara reflecteix aquesta crida real, sense atribuir-la directament a `PaymentService`.
11. **No equivalència entre pilot OFF i API SIF tancada:** `Uc002OrdinaryPilotPolicy::enabled=false` desactiva la derivació específica i el postcommit pilot, però l'endpoint HMAC `register.php` és compartit i manté la seva via genèrica de registre per altres casos autoritzats. **Risc de perímetre a provar, no defecte explotable demostrat**: [contracte tècnic](2026-10-29-contractes-api-i-arquitectura.md) i [F-15b](2026-10-29-matriu-proves-i-evidencies.md), amb prova futura controlada a #1239. Mantenir el 503 d'Intranet i no assumir una denegació universal per flag.

## 7 bis. Evidència estàtica de navegació i proves a GitHub (29/10)

**Navegació:** s'han inspeccionat els enllaços Markdown locals del README i dels nou annexos documentals de la PR. El conjunt contenia **33 rutes locals diferents**; cadascuna s'ha resolt mitjançant `fetch_file` de GitHub a la branca de la PR, sense rutes absents. Això acredita **existència de destinacions i coherència sintàctica dels paths**, no la vigència o completitud del text de cada destí ni renderització al navegador.

**Tests:** les **13 suites PHP i 11 Node** que el runner oficial `sif/tests/run-uc002-acceptance-gate.php` enumera a `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` s'han contrastat individualment i existeixen **24/24**. [Matriu exacta de fitxer + blob SHA](2026-10-29-matriu-proves-i-evidencies.md). No s'ha executat el runner `--offline`, `--mysql-test`, HTTP ni una prova destructiva. Un blob existent = **font present**, no PASS.

**Normativa reconsultada:** [BOE RD 1007/2023](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), [Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138) i [AEAT modalitats](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html) / [esdeveniments](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html); els esdeveniments reglamentaris addicionals corresponen a **NO VERI*FACTU**. La verificació no acredita la modalitat efectiva del SIF al hosting.

## 8. Pla de tancament documental (no funcional)

1. **P0 documental — PREPARAT EN AQUESTA PR:** auditoria + fitxa funcional + API + persistència + matriu proves + matriu fiscal + contracte modal/notes + estat transversal PR/blobs + UML; README amb navegació i aclariment #1331, **sense alterar el relat històric** del 23/10.
2. **P1 — CONTRACTE PREPARAT, VALIDACIÓ PENDENT:** [contracte HTTP/ACK](2026-10-29-contractes-api-i-arquitectura.md) del controlador inaccessible, amb casos 503/403/410; quan s'autoritzi el cutover, cal provar realment permisos, HMAC i codis de resposta.
3. **P1:** adjuntar resultats reals de 24 suites, prova MySQL8/dues sessions i HTTP/CSRF/HMAC/ACK/recuperació a #1239, **només** en fase d'acceptació autoritzada.
4. **P1 — PENDENT:** tancar la funcionalitat de notes/SMTP i els detalls encara no resolts de #1237 amb la pantalla propietària; mantenir distinció respecte a rebut UC-058.
5. **P2:** actualitzar matriu fiscal del **SIF global**, la versió real, la declaració responsable del producte i evidències AEAT/PDF/QR sense crear certificació UC-002 independent.
6. Revisar conflictes de PR actives abans de merge. **Aquesta PR documental no retira barreres ni modifica cap comportament de facturació.**

**Veredicte al SHA auditat:** **DOCUMENTACIÓ PARCIAL** (no «completa»); **desenvolupament:** codi ordinari i postcommit parcialment integrat a main, però pantalla i activació tancades; **validació:** ajornada; **deploy:** no acreditat. **Després d'aquesta PR:** documentació complementària **PREPARADA** a la branca, no encara completa a main.
