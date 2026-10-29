# UC-052 — control de qualitat documental, verificació de referències i tancament preparatori

**Data:** 29/10/2026. **Base de codi auditada:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Branca documental:** `docs/auditoria-uc052-documentacio-uml-20261029`; [PR #1418](https://github.com/orgmeriemprismacat-del/verifactu/pull/1418), **DRAFT / NO FUSIONADA** quan es redacta aquesta acta.

**Advertiment metodològic:** aquesta acta acredita revisió de **fonts documentals** i lectura de GitHub, no execució de PHP, SQL, proves MySQL/HTTP/Redsys ni compilació/renderització efectiva dels diagrames. Els tests i l'entorn mantenen la seva pròpia evidència i estats.

## 1. Control verificat en aquesta continuació

| Control | Mètode / punt comprovat | Resultat | Limitació |
| --- | --- | --- | --- |
| SHA i branca | GitHub API, `branches/main`, metadades PR #1418 | `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`; PR oberta/draft | Pot canviar després d'aquesta acta; tornar a fixar abans de merge |
| Navegabilitat de documents nous | Resolució de rutes Markdown relatives dels dossiers 24–29 + consulta dels paths mitjançant `fetch_file(ref=branca)` | **68/68 destins interns únics resolts i comprovats a GitHub**, cap `404` retornat | No inclou comprovació de cada àncora `#heading`, permisos d'usuaris externs ni navegació visual |
| Codi real del worker | Lectura de `RedsysCallbackWorker.php`, `RedsysCallbackQueueRepository.php`, `RedsysSignedCallbackEvidenceRepository.php` | Contrastos de claim/lock/fencing, retry, terminal, journal, guard pre-effect | No prova de concurrència executada |
| Contracts HTTP/CLI | Lectura de callback + quatre CLI + `PaymentCliReportAudit.php` | Semàntica `ok`, diagnòstics, errors sanitzats, límits i traça d'auditoria especificats al [27](27-contractes-api-cli-i-fronteres-2026-10-29.md) | No execució PHP ni proves de versions/roles reals |
| UML d'estats i dades | Inspecció de tres blocs `mermaid` al [25](25-uml-actual-main-2026-10-29.md) i contrast de la sintaxi `PK, FK` amb [manual oficial Mermaid](https://mermaid.js.org/syntax/entityRelationshipDiagram) | Blocs versionables; notació de clau múltiple admesa | **No** s'ha executat compilador/renderizador Mermaid; aparença final no verificada |
| Propietat de casos d'ús | Dossiers [UC-003](../UC-003/README.md) i [UC-051](../UC-051/README.md), i codi receptor | Correcció del diagrama: UC-003 és el nucli d'ingrés asíncron; UC-051 gestiona anomalies/REVIEW | No acredita cobertura comercial de totes les variants |
| Estat normatiu | [RD 1007/2023 consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), [AEAT terminis aprovats](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/nota-informativa-ampliacion-plazo-adaptacion-facturacion.html), [AEAT avís 05/10/2026](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu.html), [Ordre B2B HAC/1028/2026](https://www.boe.es/buscar/act.php?id=BOE-A-2026-20587) | Dates aprovades SIF 2027 al RD actual consultat; ajornament SIF a 2028 anunciat com a **previsió**; data B2B 2028 diferent i aprovada | Abast tributari de l'entitat i norma SIF futura pendents de verificació quan correspongui |
| Declaració responsable | [esborrany SIF global](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md) i [índex de compliment](../../00-governanca-documental/02-compliment-fiscal.md) | Identificat com a **BORRADOR 1.0.0 — NO SIGNABLE**; UC-052 només l'enllaça | No prova versió instal·lada ni declaració signada |

## 2. Rutes documentals revisades

L'inventari actualitzat de **68 destins** és el conjunt de rutes relatives, deduplicades, presents a les sis peces [24](24-auditoria-documental-main-2026-10-29.md), [25](25-uml-actual-main-2026-10-29.md), [26](26-matriu-acceptacio-proves-2026-10-29.md), [27](27-contractes-api-cli-i-fronteres-2026-10-29.md), [28](28-operacio-diagnostics-i-recuperacio-segura-2026-10-29.md) i [29](29-frontera-verifactu-i-matriu-compliment-2026-10-29.md). S'han resolt les rutes amb `..` contra el directori font i consultat cada fitxer sobre el mateix `ref` de branca. Les destinacions inclouen:
- governança `AGENTS.md`, registre de decisions i protocol;
- dossier principal UC-052, UC-003, UC-008, UC-047, UC-051, UC-053, UC-054 i UC-055;
- artefactes històrics explícitament etiquetats `documentacio-pendent-validacio/`, **mai** assumits vigents sense contrast;
- endpoints, classes, quatre CLI, migracions, manifest i workflow del SIF;
- les sis peces noves referenciades entre si i la declaració responsable de caràcter general.

No s'han detectat destins inexistents. **Recompte reconciliat:** la revisió inicial tenia 47 destinacions. S'hi va enllaçar aquesta acta (1), s'hi van afegir 18 rutes de tests i posteriorment la del runner opt-in UC-047 (1) i la de la classe escriptora UC-047 (1), fins a **68 destinacions úniques** a les peces 24–29. Les 19 noves rutes de tests s'han comprovat per inventari i blob SHA real als directoris de GitHub; les anteriors es van recuperar com a fitxers. **No** s'ha comprovat la vigència de tots els enllaços externs ni el resultat del render dels tres diagrames; aquests controls segueixen diferenciats.

## 3. Rectificacions documentals respecte del dossier anterior

1. **Propietat del callback:** el primer diagrama etiquetava ingressar i validar un callback normal com `UC-051`; és massa ampli. Es corregeix a `UC-003` per al flux nominal, i es bifurca explícitament cap a `UC-051` per les anomalies.
2. **Auditoria de la CLI inspect:** `read_only=true` significa no mutar cua/cobrament, **no** que sigui zero escriptures en la BD. L'exportació passa per `PaymentCliReportAudit::start`, que crea una traça `payment_action_event` i pot impedir lliurar el resultat si falla.
3. **Terminologia `health ok`:** un resultat saludable no implica absència de backlog o d'incidències, ni cobrament/factura/AEAT confirmats; la semàntica exacta és al [27](27-contractes-api-cli-i-fronteres-2026-10-29.md).
4. **Terminis fiscals:** distingir clarament l'Ordre HAC/1028/2026 de factura electrònica B2B (terminis efectius des d'octubre de 2026) de la **previsió** d'ajornament del reglament SIF/VERI*FACTU fins a octubre de 2028; no declarar aquest ajornament formalitzat sense norma del BOE.
5. **Històric preservat:** no editar `documentacio-pendent-validacio/07-uml-integrat/uc-052-operar-cua-redsys.md`, els JSON de proves passades ni els paràgrafs datats d'auditories antigues. Els documents nous inclouen `main` SHA i separen les evidències.

### 3.1. Contraprova de la matriu de tests i cobertura de CI (continuació 29/10/2026)

S'ha comprovat directament a GitHub la presència dels **19 fitxers diferents** citats en [26 — matriu CQ-01..CQ-24](26-matriu-acceptacio-proves-2026-10-29.md): **19 existents, 0 absents** al `main` fixat. Les signatures de mètodes de `RedsysCallbackWorkerTest` (20), `RedsysIngressRecoveryTest` (4), `RedsysAsyncFlowTest` (2), `RedsysCourseSettlementHandlerTest` (6), `ReviewedCourseReceiptSettlementTest` (16) i `IncidentOpenJournalAtomicTest` (5) s'han llegit per distingir noms de proves i escenaris concrets. A **CQ-13** s'ha substituït la referència inespecífica per `ReviewedCourseReceiptSettlementTest::testFailureAfterCommitRecoversWithPersistedReceipt`. No s'ha executat cap prova, ni s'ha inspeccionat aquí la BD de test real.

**Buit real delimitat:** [`.github/workflows/uc052-queue-diagnostics-no-db.yml`](../../../.github/workflows/uc052-queue-diagnostics-no-db.yml) només invoca sis runners, i **no** `run-uc052-worker-cli-errors-no-db.php`, existent en main. Aquest fet indica un forat de cablejat **en aquest workflow**, no permet afirmar que no hi hagi altres executors o que el runtime falli. S'ha documentat a la matriu 26 i s'ha de revisar al front de tests/CI corresponent abans de donar per automatitzada aquesta prova. No es modifica el workflow ni el codi de la UC en aquesta PR documental.

**Normativa reconsultada:** el [RD 1007/2023, text consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), a la disposició final quarta, encara mostra les dates **01/01/2027 i 01/07/2027** per als grups normatius corresponents al text consultat. L'[Ordre HAC/1028/2026, BOE-A-2026-20587](https://www.boe.es/eli/es/o/2026/10/02/hac1028/con), regula el sistema **B2B de factura electrònica** i no és la modificació de terminis del RD 1007/2023. Es preserva la qualificació de la previsió 2028 com a no formalitzada al BOE en l'evidència examinada; la comprovació de la norma vigent abans de la posada en producció continua sent transversal.

### 3.2. Orígens/flags que no constaven al primer inventari documental

La lectura de `sif/scripts/process-redsys-callback-queue.php`, `RedsysLegacySyncingProcessor.php` i `Uc047LegacyWebWriterConnection.php` confirma dues vies condicionades i no acreditades com a actives: (a) `WITHDRAWN_COURSE_DEBT` només registrat amb `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED=1`, amb cobrament contra F1 original existent; (b) projecció extra de resums WEB només amb `SIF_UC047_WEB_WRITE_ENABLED=1`, amb compte PDO separat i prohibició expressa de producció. Això exigeix separar proves de **codi integrat** i **flags realment activats**, i s'han afegit CQ-23/24 a [la matriu 26](26-matriu-acceptacio-proves-2026-10-29.md). El runner `run-uc047-redsys-optin-wiring-no-db.php` només prova el cablejat estàtic, no connectivitat ni acceptació funcional. Les conseqüències d'una fallada **després del commit SIF** continuen subjectes a reconciliació idempotent, sense segon CHARGE/F1.

### 3.3. Distinció addicional de fallades de processament

La revisió del [worker actual](../../../sif/src/Service/RedsysCallbackWorker.php) ha detectat un cas límit que quedava massa generalitzat als primers dossiers: `beginAudit` registra `REQUESTED` **després del claim amb commit**, però **abans** del bloc `try` on es fa `GET_LOCK` i es classifiquen errors a `RETRY/INCIDENT`. Si falla aquest registre pre-effect, el handler **no** s'executa, i el job pot romandre a `PROCESSING` per a recuperació posterior amb reaper/fencing, en lloc d'entrar directament a `RETRY`. S'ha aclarit a [27 — contractes](27-contractes-api-cli-i-fronteres-2026-10-29.md), [28 — recuperació](28-operacio-diagnostics-i-recuperacio-segura-2026-10-29.md) i [26 — criteris transversals](26-matriu-acceptacio-proves-2026-10-29.md). **No s'ha executat una prova de fallada d'audit inicial**; la constatació és lectura de flux del codi.

## 4. Matriu final d'estats independents

| Dimensió | Acreditació d'aquesta continuació | Veredicte |
| --- | --- | --- |
| Inventari funcional i tècnic | Dossier 24, contracte 27, runbook 28, més README | **PREPARAT EN BRANCA** |
| UML de manteniment | README compartit + casos d'ús/estats/ER al 25 | **PREPARAT EN BRANCA**, render no provat |
| Matriu de proves | 24 casos CQ-01..CQ-24 al 26; components i proves candidates | **PREPARADA**, resultats físics no executats |
| Matriu de compliment indirecte | Document 29 i declaració global enllaçada | **PREPARADA**, versió SIF no certificada |
| Coherència dels links interns | 68/68 destins recuperables des de GitHub | **VERIFICACIÓ ESTÀTICA FAVORABLE** |
| Implementació dels serveis | Codi llegit a main; no s'ha editat | **INDEPENDENT** del tancament documental |
| Validació real TEST/PRE | [#1135](https://github.com/orgmeriemprismacat-del/verifactu/issues/1135) i [#1085](https://github.com/orgmeriemprismacat-del/verifactu/issues/1085) | **NO EXECUTADA AQUÍ** |
| Replay manual incident | [#1139](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139) | **PENDENT DE DECISIÓ** |
| Dependència de GRUP | [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) | **NO INTEGRADA AL TALL** |
| PR documental | [#1418](https://github.com/orgmeriemprismacat-del/verifactu/pull/1418) | **DRAFT — NO MERGE** |
| Desplegament/configuració física | Cap migració, flag, cron, bundle o FTP executat | **NO VERIFICAT / NO DESPLEGAT PER AQUESTA AUDITORIA** |

## 5. Matriu explícita de cobertura de les 14 unitats documentals

El percentatge històric `7/14 = 50%` és la **fotografia de `main` abans de la PR**, no la cobertura actual de la branca. La cobertura posterior no es pot tractar com a 100% de verificació: un document que descriu proves ajornades és una evidència documental, **no** una prova executada. Les unitats següents es desglossen segons els criteris de l'[auditoria 24](24-auditoria-documental-main-2026-10-29.md):

| Núm. | Unitat documental exigida | Font preparada en PR #1418 | Estat de contingut | Límit independent |
| --- | --- | --- | --- | --- |
| 01 | Identitat, objectiu, actors i abast | [24](24-auditoria-documental-main-2026-10-29.md), README | **DOCUMENTAT I CONTRASTAT** | Versió deploy no verificada |
| 02 | Precondicions, postcondicions i límits | [24](24-auditoria-documental-main-2026-10-29.md), [27](27-contractes-api-cli-i-fronteres-2026-10-29.md) | **DOCUMENTAT I CONTRASTAT** | Dades reals d'entorn no comprovades |
| 03 | Flux principal, origen i resultats | README, [24](24-auditoria-documental-main-2026-10-29.md), [25](25-uml-actual-main-2026-10-29.md) | **DOCUMENTAT I CONTRASTAT** | E2E no executat |
| 04 | Alternatives, errors i casos límit | [24](24-auditoria-documental-main-2026-10-29.md), [26](26-matriu-acceptacio-proves-2026-10-29.md), [28](28-operacio-diagnostics-i-recuperacio-segura-2026-10-29.md) | **DOCUMENTAT I CONTRASTAT** | No equiparar registres a proves |
| 05 | Regles, estats i transicions | [25](25-uml-actual-main-2026-10-29.md), README | **DOCUMENTAT I CONTRASTAT** | No s'ha renderitzat Mermaid efectivament |
| 06 | Entrades, sortides, codis i contractes CLI/HTTP | [27](27-contractes-api-cli-i-fronteres-2026-10-29.md) | **DOCUMENTAT I CONTRASTAT** | Respostes HTTP de cada anomalia no provades |
| 07 | Dependències d'altres UC | [24](24-auditoria-documental-main-2026-10-29.md), [29](29-frontera-verifactu-i-matriu-compliment-2026-10-29.md) | **DOCUMENTAT I CONTRASTAT** | GRUP #976 separat |
| 08 | Components, classes i responsabilitats | README, [27](27-contractes-api-cli-i-fronteres-2026-10-29.md) | **DOCUMENTAT I CONTRASTAT** | No acredita paquet físic |
| 09 | Transaccions, idempotència, locks i recuperació | [27](27-contractes-api-cli-i-fronteres-2026-10-29.md), [28](28-operacio-diagnostics-i-recuperacio-segura-2026-10-29.md) | **DOCUMENTAT I CONTRASTAT** | Concurrència MySQL i crash real pendents |
| 10 | Persistència, migracions, ER | [25](25-uml-actual-main-2026-10-29.md), [27](27-contractes-api-cli-i-fronteres-2026-10-29.md) | **DOCUMENTAT I CONTRASTAT** | Migracions aplicades no acreditades |
| 11 | Seguretat, privadesa, auditoria i observabilitat | [27](27-contractes-api-cli-i-fronteres-2026-10-29.md), [28](28-operacio-diagnostics-i-recuperacio-segura-2026-10-29.md) | **DOCUMENTAT I CONTRASTAT** | Permisos/secretos/hosting no comprovats |
| 12 | Criteris d'acceptació i matriu de proves | [26](26-matriu-acceptacio-proves-2026-10-29.md) | **DOCUMENTAT I CONTRASTAT** | 19 fitxers presents, però cobertura CI parcial |
| 13 | Evidències, resultat d'execució, gates i release | [26](26-matriu-acceptacio-proves-2026-10-29.md), [28](28-operacio-diagnostics-i-recuperacio-segura-2026-10-29.md), aquest [30](30-control-qualitat-documental-i-tancament-2026-10-29.md) | **DOCUMENTAT, VERIFICACIÓ PENDENT** | Proves natives/MySQL/Redsys, bundle i E2E no reexecutats |
| 14 | Frontera VeriFactu/SIF, norma, declaració i riscos | [29](29-frontera-verifactu-i-matriu-compliment-2026-10-29.md) | **DOCUMENTAT, VALIDACIÓ GLOBAL PENDENT** | Declaració SIF esborrany, calendari/entorn i versió global |

**Càlcul de cobertura en branca per unitats de contingut:** 12/14 **documentades i contrastades**, 2/14 **documentades amb validació externa pendent**. En total, les 14 unitats disposen d'una **ubicació i una especificació escrita** a la PR, però només 12 tenen el contrast documental propi tancat sense un gate extern. Això **no** és un 100% de validació del sistema ni autoritza considerar `main` complet fins al merge. Es conserva per separat la fotografia de partida **7/14 a `main`**.

**Pendents no resolubles per documentació addicional:** execució d'E2E i proves de concurrència, control real de migracions/hosting, coherència del release físic, decisió #1139, cobertura CI del runner de CLI i declaració responsable de la versió global SIF. La documentació d'aquestes absències és completa com a inventari, no com a evidència del seu compliment.

## 6. Tancament segur

**Tancament documental proposat:** el paquet de documents versionables cobreix identitat, actors, fluxos, errors, regles, estats, pre/postcondicions, API/CLI, dades, concurrència, arquitectura, dependències, traçabilitat, matriu de proves, UML i impacte fiscal indirecte, amb límits explícits per a allò no provat. La documentació és **PREPARADA**; només es considerarà **COMPLETA INTEGRADA** després de la revisió i fusió de la PR, de la comprovació del nou SHA de `main` i de les contradiccions que puguin haver aparegut.

**Tancament de la UC com a producte/operació:** independent; no declarar `VERIFICAT`, `GO`, compliment fiscal global o `DESPLEGAT` per haver redactat aquest dossier. No es fa merge automàtic.
