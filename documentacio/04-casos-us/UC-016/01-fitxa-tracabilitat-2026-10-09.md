# UC-016 — Fitxa funcional i matriu de traçabilitat contrastada

**Revisió de vigència:** 2026-10-14. **Abast:** reconciliació documental de la regla general de factura única per GRUP; no és una nova decisió fiscal ni una reauditoria del runtime.

## Regla vigent — cobertura fiscal, no factura única per IDPAG

**Font vinculant:** [DEC-INT-PACK-GRUP-2026-10-12-01 — Cobertura fiscal de packs i grups](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md#decisió), acordada per Meriem el 12/10/2026 com a extensió de [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md). La decisió declara expressament: **«La regla de factura única de la PR #240 queda SUPERADA com a model general del grup.»**

La mateixa inscripció o `IDPAG` pot quedar vinculada a diverses factures i cobraments. El nombre de factures no es dedueix del nombre de grups, rebuts, participants o pagadors, sinó de la cobertura fiscal vàlida i dels destinataris fiscals que corresponguin.

- **Cobertura fiscal prèvia suficient:** el cobrament s'assigna al saldo pendent de les factures vàlidament emeses; no s'emet una altra factura pel mateix import.
- **Sense cobertura:** un cobrament realment confirmat dona lloc a facturació només per l'import cobrat encara no cobert, quan correspon emetre-la. No s'emet automàticament el total del grup en cobrar la primera fracció.
- **Rebut mixt:** s'imputa la part coberta a les factures existents i només es factura el romanent cobrat descobert. La liquidació ha de ser atòmica; no s'accepta un resultat parcial presentat com a cobrament complet.
- **Un únic `CHARGE` per rebut confirmat**, amb les `payment_allocation` que corresponguin i atribucions traçables per factura, línia, inscripció i titular dels fons. Diversos rebuts reals poden generar diversos `CHARGE`; un replay del mateix rebut no en crea un altre.
- **Factura comuna possible, no obligatòria:** es manté com a variant amb cobertura legítima i un únic destinatari fiscal real. Si el mateix rebut inclou diversos destinataris fiscals, cal particionar els documents segons la cobertura de cadascun. Mentre no existeixi un connector segur i acreditat per a aquesta variant, el recorregut ha de fallar tancat a `REVIEW`; aquest límit tècnic no aprova una prohibició comercial general dels grups multi-receptor.
- **Identitats separades:** pagador declarat, destinatari fiscal, responsable del grup, participant i titular dels diners no s'equiparen automàticament. Es conserva el detall identificable per inscripció, el preu original i els descomptes separats, sense perdre ni duplicar cèntims.

Les factures emeses continuen sent immutables. Una nova fracció legítima no s'ha de bloquejar només perquè existeixi `UUID_FACTURA`, però tampoc autoritza a refacturar imports ja coberts. Les incompatibilitats de destinatari, obligacions de facturació prèvia i dades històriques no conciliades mantenen els controls i la **PENDENT VALIDACIÓ FISCAL** que recull la decisió.

Aquest criteri és de **GRUP ordinari**. No es confon amb l'assumpció posterior del deute/pagador per una escola, ni amb altes o baixes de participants d'UC-016A/B. Els pendents d'aquests processos no invaliden automàticament tota compra ordinària de GRUP.

## Antecedent i substitució expressa

**Regla anterior conservada:** «una factura per obligació encara que arribin diversos cobraments Redsys», emissió de la factura completa en el primer callback vàlid i postcondició «una sola `commercial_operation` i `UUID_FACTURA` per IDPAG».

**Estat: SUPERADA PER [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md#decisió), sobre la base de DEC-FRAC-2026-10-11-01.** Motiu: la regla general antiga impedeix fraccions amb nova cobertura legítima, rebuts mixtos i partició per destinatari fiscal; confon obligació comercial, cobrament i document fiscal.

La substitució afecta l'abast, el pas P06, les excepcions que rebutjaven tota cobertura parcial/múltiple, les postcondicions i l'acceptació fiscal del tall antic reproduït més avall. **No elimina** els requisits compatibles d'immutabilitat, autorització, validació servidor, idempotència, traçabilitat per participant, conservació de fons i recuperació després del commit. L'exemple de dos cobraments sobre una factura prèvia completa continua sent una variant vàlida, no la regla de tots els grups.

L'antecedent complet es conserva al bloc desplegable, amb la data, el SHA base, les rutes, les taules i els resultats originals. Les mencions «a main», «ABSENT MAIN», «NO MAIN», PR candidates i proves no executades **descriuen exclusivament el tall del 09/10/2026**; no constitueixen un inventari actualitzat al 14/10/2026.

## Criteris d'acceptació reconciliats — escenaris, no proves executades

| Variant | Resultat exigible |
|---|---|
| Factura prèvia completa de 200 EUR; cobraments posteriors de 80 i 120 EUR | Es reutilitza la cobertura existent: dos rebuts reals, dos `CHARGE`, cap factura nova pels mateixos imports. |
| Sense factura prèvia; fraccions confirmades de 50 i 40 EUR | Es pot generar cobertura nova de 50 i 40 EUR respectivament, sense facturar per defecte tot el grup ni bloquejar la segona fracció per l'existència de la primera factura. Subjecte a elegibilitat fiscal. |
| Factura de 50 EUR amb 20 EUR cobrats; rebut nou de 50 EUR | 30 EUR a la factura existent i 20 EUR de cobertura nova; un únic `CHARGE` pel nou rebut i quadratura de totes les assignacions. |
| Rebut amb diversos destinataris fiscals | Documents particionats segons destinatari i cobertura; mai una factura global imposada. Sense connector segur acreditat: `REVIEW`, no una venda declarada completada ni una exclusió comercial aprovada. |
| Replay o concurrència del mateix rebut | Es reutilitzen el resultat i tots els vincles compatibles; cap factura, `CHARGE` o atribució duplicada. Les discrepàncies es detecten com a conflicte. |
| Fallada de projecció WEB després del commit SIF | Recuperació/reintent de la projecció a partir dels UUIDs persistits, sense repetir el cobrament ni crear una segona factura. |

Per tots els escenaris, les sumes han de quadrar en cèntims exactes entre rebut, factures, `payment_allocation` i atribucions per inscripció; es preserven la procedència dels fons, les línies de preu/descompte i els permisos sobre documents compartits. No hi ha un criteri general d'«exactament un `UUID_FACTURA` per IDPAG».

## Estat i traçabilitat d'aquesta revisió

**DOCUMENTAT:** regla vigent, antecedent superat i acceptació reconciliats en aquesta fitxa. **IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT:** no requalificats per aquesta correcció documental; no s'han modificat codi, dades, migracions ni flags, ni s'han executat proves PHP/MySQL, Redsys o E2E. Cap GO a PRE/PROD ni aprovació fiscal nova.

Per a l'estat tècnic separat per variant, consultar la [matriu canònica P1 WEB–PAY–SIF del 14/10/2026](../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md). La [continuació de cobrament mixt PACK/GRUP](../UC-015-016/2026-10-12-ordered-mixed-receipt-sif.md) aporta la traça de la liquidació; els seus estats també s'han de llegir amb la data corresponent, no com a acceptació integral de totes les variants.

## Antecedent íntegre — tall del 09/10/2026

<details>
<summary>Mostrar la fitxa i la matriu originals. Regla general de factura única SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01.</summary>

**Versió:** 2026-10-09 · **Font base:** `main@a3f576f8cd0b55eb55b566a14543aaab14440860` · **Estat:** DOCUMENTAT PARCIAL / IMPLEMENTAT PARCIAL / PROVAT NO ACREDITAT / PROD NO VERIFICAT.

## 1. Identitat i abast funcional

**UC-016 — Facturar i cobrar un grup de N participants**. El grup té una única obligació comercial `GRUP_INVOICE / IDPAG`; el responsable fiscal pot ser una escola, una empresa o una persona particular. **N línies fiscals** identificables per inscripció; una factura per obligació encara que arribin diversos cobraments Redsys. Les fraccions són esdeveniments `GRUP / IDPAG:<id>|PAID_BEFORE:<cèntims>` i tenen DS_ORDER únic/reutilitzable segons l'estat pendent. No equival a crear N factures o a modificar una factura ja emesa.

**Actors:**
- **Responsable pagador/receptor**: consulta i confirma import proposat; és la identitat fiscal determinada pel servidor, no pel POST del client.
- **Participants**: titulars de les inscripcions; no tenen per aquest fet accés a la factura global.
- **Redsys**: signa i envia la notificació al callback.
- **Worker SIF**: processa només notificacions validades; aplica emissió/cobrament i sincronització.
- **Secretaria/operador**: tractament manual, conciliació de conflictes i, en els futurs UC-016A/B, aprovació de l'impacte fiscal.
- **UC-007/UC-003/UC-002/UC-004/UC-027/UC-072**: serveis i controls transversals, no propietaris independents del mateix cobrament.

**Precondicions comprovables a main**: `IDPAG` existent; responsable i participants recuperables; import positiu i no superior al pendent; credencial HMAC/rol `PAYMENT_CHANNEL`; `SIF_REDSYS_GROUP_CUTOVER_ENABLED` actiu únicament a l'entorn deliberadament habilitat; sense pagaments legacy previs a una primera factura SIF no conciliada; cobertura UC-004 completa i congruent si hi ha factura anterior; replay compatible. **Precondicions encara sense prova integral**: vigència de descompte `descomptes_grup`, places/estat acadèmic, drets d'accés de l'usuari que arriba a la vista.

**Flux principal per cobrament**:
1. P01–P02 mostren i envien la selecció de grup; qualsevol import de navegador és una dada no fiable.
2. P03 reidentifica `TIPUS_INSC=G` i crida el client HMAC `SifRedsysGroupIntentClient::create()`; el SIF reconstrueix el snapshot llegat a partir d'IDPAG.
3. `RedsysGroupPaymentIntentService::create()` valida import vs pendent, bloqueja històrics inconsistents, reutilitza o crea l'intent per l'estat `PAID_BEFORE`, retorna `DS_ORDER`, import i receptor autoritatius.
4. P04 construeix el formulari cap a Redsys amb callback SIF.
5. P05 `sif/public/api/redsys/callback.php` valida/encua per UC-003; el callback llegat només ha de completar les operacions antigues durant el drain.
6. P06 el worker enruta GRUP. `RedsysGroupInvoiceService::issueOrRegisterPayment()` crea la factura completa en el **primer** callback vàlid o registra un segon `PaymentService::registerPayment()` sobre el mateix `UUID_FACTURA`.
7. P08 projecta `paid_total` net al llegat després del SIF; els reintents no tornen a sumar l'última fracció. **No confondre aquesta projecció amb el ledger per participant de P07, que falta a main.**

**Fluxos alternatius i excepcions**:
- Grup pagat, import superior al pendent, absència de responsable, conjunt de participants invàlid: bloqueig; no construir ordre bancària vàlida.
- Un sol estat pendent amb intenció existent: reutilitzar `DS_ORDER`; import o terminal divergents: conflicte.
- Notificació validada però llegat encara no projectat: conflicte fins reconciliació; no obrir una segona intenció.
- Cobraments llegats > 0 sense primera factura SIF: reconciliació manual; no emetre factura doble.
- Factura emesa abans de cobrar (UC-004) amb cobertura completa i única: reutilitzar-la, següent cobrament via UC-002.
- Cobertura parcial/múltiple/divergent o projecció SIF/legacy desajustada: conflicte, no pagament.
- Fallada de sync legacy després de SIF: tramitar retry/incidència amb `UUID_FACTURA` i `DS_ORDER`; mai crear una segona factura per resoldre un error d'escriptura a la BD llegada.
- UC-016A: alta després d'emissió → nova decisió fiscal, mai alterar factura original; implementació només candidata #234.
- UC-016B: baixa després d'emissió → decisió fiscal/fons propietari real i pont UC-027/072; cap reemborsament sobre fons d'altres membres; confirm no disponible a main.

**Postcondicions exigibles (no acreditades en runtime):** una sola `commercial_operation` i `UUID_FACTURA` per IDPAG; un `PAYER` + N `PARTICIPANT`; N línies fiscals i relacions exactes; registre fiscal únic; un `payment_transaction` per cobrament vàlid; suma pagada ≤ factura; estat PARTIAL o PAID correcte; sincronització legacy idempotent; traça `DS_ORDER`, UUIDs i moviments econòmics.

## 2. Inventari de pàgines, mètodes, accions, dades i evidència

| ID | Pàgina/acció i font | Dades principals | Prova definida i estat de revisió |
|---|---|---|---|
| P01 | `original/web/PagamentGrupAutomatic.php` (vista històrica, contingut d'aquesta pàgina pendent de revisió línia a línia) i `original/web/pagina_efectuar_pagament_grup_automatic.php:69-109` | `inscripcions`, `respGrups`, `IDPAG`, totals; POST ocult NO FIABLE | Pantalla i navegador NO VERIFICATS en execució |
| P02 | `mostrarPagamentGrupAutomatic.min.js` (indicada a la documentació històrica #234; codi minificat no contrastat individualment) | Interacció/formulari | NO VERIFICAT |
| P03 | `codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php:132-203`, anàleg pay; `SifRedsysGroupIntentClient::create():5-138`; `sif/public/api/redsys/group-intent.php:19-92` | `idPag`, `requested_amount`, terminal; headers HMAC, rols, flags | `RedsysGroupCheckoutBoundaryTest` declarat; no executat |
| P04 | Construcció de formulari Redsys i `DS_ORDER` canònic dins les pàgines P03, `mostrarEfectuarPagamentGrupAutomatic.min.js` històric | `DS_MERCHANT_ORDER/AMOUNT/MERCHANTURL` | Prova real HTTP/JS/CSP pendent |
| P05 | `original/web/realitzaPagamentGrupAutomatic.php:156-395`; `codi-drive/web-actual/realitzaPagamentGrupAutomatic.php:1-13`; `sif/public/api/redsys/callback.php` + `RedsysCallbackService` | Notificacions, intencions, signatures, cua | Proves de replay definides; callback real i drain no verificats |
| P06a | `LegacyGroupSnapshotRepository::loadByIdpag():9-47` | `inscripcions`, `respGrups`, `cursos` i estat pendent | Integració amb BD llegat pendent |
| P06b | `GroupInvoiceCommercialStager::stageAndEnrich():38-164`, `reuseBeforePaymentInvoiceIfCovered():165-387`, `ensureParticipantAndLine():446-569` | `commercial_operation`, `commercial_operation_party`, `commercial_operation_line`, `invoice_before_payment_coverage`, `operation_line_invoice_link` | `RedsysGroupPaymentIntentServiceTest` (coverage UC-004) declarat |
| P06c | `RedsysGroupPaymentIntentService::create():32-243` | `redsys_payment_intent`, `DS_ORDER`, estat `PAID_BEFORE` | Test de retry, import diferent, paid_before i 80+120 definit |
| P06d | `LegacyGroupInvoicePayloadBuilder::build():16-66`, `RedsysGroupInvoiceService::issueOrRegisterPayment():71-119`, `registerFollowUpPayment():121-193` | `factura`, `factura_linia`, `fact_rels`, `payment_transaction`, `payment_allocation`, `fiscal_sequence`, `factura_registres` | `RedsysGroupInvoiceServiceTest` definit |
| P07 | `GroupEnrollmentFundAllocationService` a #210/#234, **ABSENT MAIN** | `enrollment_fund_movement` + procedència per ID_INSC | Bloqueig P0; no testejar com implementat main |
| P08 | `RedsysLegacySyncingProcessor::process():18-121`, `LegacySyncService::syncGroupPaymentProjection():14-115`, `LegacySyncRepository::groupPaymentState():56-69` i `syncGroupPaymentTarget():70-93` | `inscripcions.PAGAMENT`, `A_PAGAR`, `DATA PAG`, morositat | `LegacyGroupPaymentProjectionTest` i `RedsysGroupWorkerEndToEndTest` definits |
| P09 | `ManualGroupInvoiceService::issueFromLegacyGroupPayment():17-32`; `sif/scripts/process-manual-group.php` (pendent contrast directe) | Invoice + payment manual vs factura abans pagar UC-004 | Validar l'operativa i autorització |
| P10 | UC-016A: `GroupParticipantAdditionPreviewService`, `DecisionService`, `Coordinator` a **#234, NO MAIN** | Alta inscripció, tram `descomptes_grup`, nova factura/impacte fiscal | Tests a #234 no acreditats main |
| P11 | UC-016B: `GroupParticipantRemovalPreviewService`, `CanonicalBridge`, `Coordinator` a **#234, NO MAIN** | Baixa, rectificativa, saldo, REFUND, NO_RETURN, UC-027/072 | Tests a #234 no acreditats main |

**Altres dependències compartides**: `InvoiceService::issueInvoice()` (numeració i factura), `PaymentService::registerPayment()` (fraccions UC-002), UC-003 `RedsysCallbackWorker`, UC-004 `InvoiceBeforePaymentCoverageRepository`, UC-007 per autorització de documents; UC-091 per descomptes; UC-027/072 per cancel·lació. No duplicar aquestes implementacions.

## 3. Matriu de traçabilitat i estats auditables

`D` = documentat en aquesta revisió; `I` = codi a main; `T` = test concret executat; `V` = resultat verificat; `DEP` = desplegat conegut. **T/V/DEP = NO** en totes les files fins obtenir evidències externes, malgrat que existeixin fitxers de tests.

| Element | D | I main | T | V | DEP | Tipus de prova/evidència exigible |
|---|---|---|---|---|---|---|
| Checkout SIF i flag a dues superfícies | Sí | Còpia a codi-drive + API SIF, sense integració a `web/` | NO | NO | NO | HTTP signat, dos hostnames reals, ordre canònic, flag 0/1 |
| Snapshot responsable/grup | Sí | Sí | NO | NO | NO | N participants, import i identitat fiscal reconstruïts des de BD |
| Cobertura UC-004 i no duplicació | Sí | Sí | NO | NO | NO | Coverage 0/tot/parcial/ambigua i bloqueig de concurrència |
| Primer callback emet una sola factura | Sí | Sí | NO | NO | NO | Recompte a taules fiscals i línies, hash/registre |
| Segon cobrament mateixa factura | Sí | Sí | NO | NO | NO | 80 € + 120 € / 200 €, 2 CHARGE, 1 factura, 1 seqüència |
| Replay DS_ORDER / worker | Sí | Sí | NO | NO | NO | Callback repetit/diferent import/concurrència |
| Projecció legacy acumulada | Sí | Sí | NO | NO | NO | 80 → 80 → 200, M→1 només al 100% |
| Atribució real al ledger per ID_INSC | Sí (manca) | **NO** | NO | NO | NO | Cada fracció i reversió traçable al mateix UUID_PAYMENT |
| Factura abans de cobrar/manual | Parcial | Parcial | NO | NO | NO | Cobertura UC-004, transferència i absència de pagament inventat |
| Afegir participant UC-016A | Parcial | **NO** | NO | NO | NO | Repricing, permisos, E2E acadèmic, factura complementària |
| Retirar participant UC-016B | Parcial | **NO** | NO | NO | NO | Pont canònic UC-027/072, creditor, reversions, confirm segur |
| Factura i dades dels altres participants | Parcial | Flag `visible_alumne=0`; RBAC UC-007 pendent | NO | NO | NO | prova d'autorització backend negativa |
| Seguretat/CSRF a les superfícies web | Parcial | HMAC API; no equival a CSRF de navegador | NO | NO | NO | CSRF, sessió, POST, rols i anti-replay per canal |
| Preproducció/cutover | Parcial | Gates/preflight presents | NO | NO | NO | CI runner real, E2E, observabilitat, drain signat |

## 4. Criteris d'acceptació de la UC

1. **Fiscal:** existeix exactament un `UUID_FACTURA` per obligació fiscal grup, N línies i relacions verificades; numeració i cadena fiscal sense duplicats en retries/carreres.
2. **Monetari:** cada cobrament parcial s'identifica per `DS_ORDER`, import i snapshot; ledger de cada ID_INSC recuperable sense atribuir diners aliens; `payment_allocation` i ledger coincideixen.
3. **Comercial:** el responsable, els participants, el tram de descompte, la política de preus i el conjunt de cobertures UC-004 són comprovats contra origen servidor; canvis després emissió no editen factura immutable.
4. **Seguretat:** rol HMAC, flags fail-closed, autorització real del receptor, cap llistat transversal exposat a alumnes i controls CSRF/accés dels formularis.
5. **Recuperació:** notificacions duplicades, callbacks simultanis, sync entre bases fallit, retry, ordres antics en vol i preflight resulten sense doble càrrec/factura.
6. **Evidències:** PHP lint i suites en entorn PHP/MySQL controlat, fixtures fiscals, prova navegador, proves Redsys/preproducció i export SHA/commit/resultats. Configuració prod només amb validació i autorització externa; mai es desplega des d'aquesta auditoria.

## 5. Proves localitzades però no executades en aquest tall

- `sif/tests/Integration/RedsysGroupCheckoutBoundaryTest.php` blob `d3b615646ff404c6f553e0510d3f5313a9a6d93a`: signatura i callback canònic, escaping, flags, endpoint, 410.
- `sif/tests/Integration/RedsysGroupPaymentIntentServiceTest.php` blob `840fca5e34fb18d767922a85ce2863e4b213cbaf`: retry, conflicte import, notificació validada, factures UC-004, 80+120.
- `sif/tests/Integration/RedsysGroupInvoiceServiceTest.php` blob `3e5d87605094fcc57469d728008d85bbd60cdf85`: emissió, no segona factura, notificació no validada.
- `sif/tests/Integration/LegacyGroupPaymentProjectionTest.php` blob `b5c66eceb61c48ff01ef9e3f99984709c1acf54c`: retry acumulat, legacy avançat.
- `sif/tests/Integration/RedsysGroupWorkerEndToEndTest.php` blob `eee9d9614f17680e3bfd7f3f4c87ad2f20589821`: replay del worker, fixtures/simulacions PDO; no substitueix prova Redsys real.

**Execució en aquest tall:** comprovacions estàtiques de símbols sobre blobs de GitHub (rol/cutover, reús d'intent, reús factura, projecció legacy i retirada 410). No és execució PHP/MySQL ni prova de seguretat final. Totes les proves d'integració continuen **NO PROVADES aquí**. 

</details>
