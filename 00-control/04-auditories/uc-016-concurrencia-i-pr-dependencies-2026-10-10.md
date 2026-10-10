# UC-016 — Revalidació de concurrència, imports zero i dependències entre PR (10/10/2026)

**Tall immutable d'aquesta revisió:** `main@a99f2941a322a78eb00292abce2a0afb5cdb9fe3`. **Abast:** contrast estàtic de blobs GitHub i de PR obertes. **Estat:** DOCUMENTAT / COMPROVAT ESTÀTICAMENT, sense prova PHP/MySQL nova, sense producció verificada. **NO-GO** de cutover.

Aquest és un **delta de l'auditoria**, no una segona fitxa ni una duplicació dels UML. Fitxa/UML principals: [#394](https://github.com/orgmeriemprismacat-del/verifactu/pull/394). Planificador pur amb proves prèvies: [#407](https://github.com/orgmeriemprismacat-del/verifactu/pull/407). Base F-118 incorporada a main: [#247](https://github.com/orgmeriemprismacat-del/verifactu/pull/247).

## 1. Estat de reconciliació consultat

| Peça | Estat GitHub consultat | Acció d'aquesta revisió |
|---|---|---|
| #247 — F-118: una factura/IDPAG i cobraments parcials | MERGED, codi a main | Reutilitzar, no copiar #232 |
| #394 — fitxa, comparativa, UML P01–P11, gates | MERGED a main (squash `3cae9e97580c25700bf74fac7b9973e6b81c4fe0`); quatre documents vigents de traçabilitat/UML encara amb gates de QA oberts | Reutilitzar documents incorporats a main, no replicar-los aquí |
| #407 — `GroupPaymentAllocationPlanner` i 14 proves declarades/executades a l'avanç anterior | OPEN/DRAFT, 3 fitxers nous; també divergent de main | No integrar al worker ni al ledger sense acord comercial i transaccional |
| #215 — UC-002, `PaymentEnrollmentFundAllocationService`, `EnrollmentFundMovementRepository`, `PaymentService` | OPEN/DRAFT | Contracte i persistència comuns: primer reconciliar-los |
| #234 — UC-016A/B i el seu allocator antic | OPEN/DRAFT, apilada sobre #210 | No merge massiu: allocator antic exigeix payment = factura |
| #271 — accés gp2 i navegador PACK/GRUP | OPEN/DRAFT | Coordinar rutes web, sessió, cookies, tokens i JS sense duplicar pantalles |
| #293 — cursa idempotència DS_ORDER UC-063 | OPEN/DRAFT | Gate d'unicitat de l'intent amb concurrent requests |
| #340 — worker UC-003 amb fencing | OPEN/DRAFT | Gate del processament/replay de notificacions |
| #399 — sintaxi PHP/càrrega de suites compartides | OPEN/DRAFT | No interpretar tests no iniciats com a validació funcional |

**Col·lisions a evitar:** #215 i #234 afecten `EnrollmentFundMovementRepository`; #340/#210 afecten worker de cua; #271 modifica superfícies web conjuntes PACK/GRUP; #240 és alternativa que solapa intents i checkout F-118. Aquest delta NO modifica cap d'aquests fitxers.

## 2. Nova evidència C-016-01 — lectura legacy fora de transacció SIF

**Comprovació estàtica: PASS (ordre confirmat); garantia de concurrència de punta a punta: NO VERIFICADA.**

- `sif/src/Service/RedsysGroupPaymentIntentService.php:32-50`, blob `076aed24d37909bbee7f45f0259615c1637c643d`: `create()` recupera `LegacyGroupSnapshotRepository::loadByIdpag()` i prepara la factura.
- **Després**, a `:68-71`, inicia `$sifDb->beginTransaction()`. A `:96-100` consulta `commercial_operation` amb lock i a `:114-122` contrasta el saldo SIF i legacy quan existeix factura.
- `sif/src/Repository/LegacyGroupSnapshotRepository.php:49-63`, blob `d864120d3389c01780b12a59e333dade6f890158`: la consulta de les inscripcions de grup no declara `FOR UPDATE`.
- Això **no prova** una duplicitat efectiva: cal comprovar les garanties de `CommercialOperationRepository`, índexs únics i l'estat del callback; sí identifica una finestra entre lectura legacy i blocatge SIF que exigeix prova de concurrència i semàntica de snapshot.

**Gate reproduïble pendent:** dos clients simultanis amb el mateix IDPAG i imports iguals/diferents; modificar `PAGAMENT`/composició de grup en una transacció legacy mentre s'obre la intenció; verificar un sol estat canònic i resposta determinista de conflicte/reintent. Persistir traces DS_ORDER, UUID_INTENT, UUID_FACTURA, imports i hash de snapshot. No usar la BD de producció.

## 3. Nova evidència C-016-02 — participant amb import de línia zero

**Comprovació estàtica: PASS (contractes diferents); incidència funcional real: NO VERIFICADA.**

| Component | Observació comprovada |
|---|---|
| `LegacyGroupInvoicePayloadBuilder::lineAmounts()`, `sif/src/Service/LegacyGroupInvoicePayloadBuilder.php:151-176,272-291`, blob `b7e01963387bf44e6a3c8a8701a56909e2ca2672` | L'import `A_PAGAR/TOTAL` passa per `money()`, que comprova valor numèric però **no** impedeix explícitament `0.00` |
| `GroupInvoiceCommercialStager::ensureParticipantAndLine()`, `sif/src/Service/GroupInvoiceCommercialStager.php:446-476,649-657`, blob `52325e893fe5d7950b2d434cbed865c3abbe1205` | Exigeix `positiveMoney()` per import net de participant; el zero no és admissible |
| `LegacySyncService::syncGroupPaymentProjection()`, `sif/src/Service/LegacySyncService.php:67-93`, blob `a8f323bf0cf33d29dcdb07662e061d46092898a1` | Valida `due < 0`, no `due <= 0`; una inscripció a zero pot ser representada al càlcul de projecció |
| `GroupPaymentAllocationPlanner::plan()`, `sif/src/Service/GroupPaymentAllocationPlanner.php:46-53`, blob candidat #407 `f68b507afe64b0cf991944999ed808514d5600b1` | Rebutja explícitament imports de línia `<= 0` |

**Pregunta de política, no solució assumida:** poden existir participants bonificats al 100 %, línies gratuïtes o una obligació total positiva amb alguna línia `0.00`? Si sí, establir si la línia gratuïta roman a la factura per traçabilitat però sense moviment monetari; revisar l'entrada comercial, builder, staging, planner i tests abans de canviar-los. Si no es permeten, documentar un invariant únic i verificar el bloqueig en el punt d'entrada correcte. **No modificar ingressos, fiscalitat o atribucions sense validació.**

## 4. Evidència C-016-03 — import fraccionat sense ledger persistent a main

- `sif/src/Service/RedsysGroupInvoiceService.php:121-193`, blob `9e9b58d747de0c310900f050162f7bd9370cbbcf`: `registerFollowUpPayment()` utilitza `PaymentService` per al segon cobrament i la mateixa factura; no crida `GroupEnrollmentFundAllocationService`.
- `sif/src/Service/LegacySyncService.php:26-39,67-103`: distribueix `paid_total` per `ID_INSC` ascendent **a la projecció legacy**, no acredita `EXTERNAL_ALLOCATION` persistent per `UUID_PAYMENT`.
- #407 planifica el **delta** monetari sense E/S. L'allocator de #210/#234 exigeix un pagament igual al total, incompatible amb el flux 80+120/200 de main.
- Abans del wiring: congelar línies d'una sola `UUID_FACTURA`, origen fiscal i cobrament SIF; establir qui és el **creditor real** de cada import; reservar moviment idempotent per `UUID_PAYMENT + UUID_FACTURA + ID_INSC`, amb compatibilitat UC-002, UC-027/072 i refunds.

## 5. Comparativa i decisions de reorganització

| Estat/família | Evidència / decisió |
|---|---|
| ORIGINAL | `original/` només font de contrast; **sense modificacions en aquesta branca**. No implica versió desplegada |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**: manca SHA desplegat, configuració real del cutover, logs i evidència de drain |
| DESENVOLUPAT | F-118 és a `main`; #394/#407/#215/#234/#271/#293/#340/#399 són propostes separades amb dependències |
| FINAL | 1 obligació fiscal/IDPAG, 1 factura N línies, N cobraments idempotents, atribució traçable per participant, permisos i postemissió coordinats |
| `sif/` | Conservar al lloc; no copiar allocator antic ni reescriure worker compartit |
| `codi-drive/` | Mantenir còpies; `codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php` conté lògica tant de PACK com de GRUP, i #271 ja modifica el navegador; cap moviment automàtic a `web/` |
| `documentacio/04-casos-us/UC-016/` | El paquet principal és #394 i l'increment monetari és #407; evitar duplicats aquí |
| `documentacio-pendent-validacio/` | Conservar històric sense alteracions |

## 6. Proves, estat i portes d'acceptació

**Executat en aquesta represa:** lectura via connector GitHub dels sis blobs enumerats i comprovacions booleanes sobre ordre de snapshot/transacció, guarda de saldo SIF/legacy, valor zero, prioritat per ID_INSC, referència al ledger i la naturalesa pura del planificador: **totes les comprovacions textuals definides han retornat true**. Addicionalment, s'han **reexecutat localment** el 10/10 les 14 proves PHP pures de #407 amb blobs byte-idèntics, amb **14 PASS / 0 FAIL**, i dues comprovacions dirigides de línia zero amb rebuig 422. **MySQL, GitHub Actions, E2E i desplegament no executats**; els tests purs no acrediten el ledger.

| Gate | Acció exigida | Estat |
|---|---|---|
| C1 | Test transaccional concurrent legacy + SIF, mateix/diferent import | PENDENT |
| C2 | Decisió sobre línies a `0.00` i test de grup mixt 0 + import positiu | PENDENT |
| C3 | Contrastar política de creditor/refund amb #215 i #234 | PENDENT |
| C4 | MySQL: 200 = 80+120; factura única, 2 CHARGE, registre fiscal únic, ledger íntegre | PENDENT |
| C5 | Replay, lock, DS_ORDER i worker amb #293/#340 | PENDENT |
| C6 | Navegador i RBAC gp2 amb #271, incloent autorització de factura global | PENDENT |
| C7 | Validació documental dels 11 Mermaid de #394 contra executables reals | PENDENT |
| C8 | QA/suite #399, CI, preproducció, SHA desplegat i drain | PENDENT |

**Decisió d'integració:** aquesta PR és **DOCUMENTAL/DRAFT** i pot revisar-se separadament. No autoritza cap merge del codi funcional en esborrany, cap cutover ni cap desplegament. Revalidar `main` immediatament abans d'un eventual merge. Les troballes C-016-01/02 són riscos/contractes a provar, no errors confirmats en producció.

## 7. Reexecució PHP independent del planificador #407 (10/10/2026)

**Aquesta secció amplia l'evidència després de crear la PR; no afegeix cap wiring ni fitxer PHP al repositori.** Reconstrucció local des dels fitxers de GitHub, amb comparació exacta del *Git blob* (no una reimplementació aproximada):

| Fitxer | Git blob local = GitHub |
|---|---|
| `sif/src/Service/GroupPaymentAllocationPlanner.php` (#407) | `f68b507afe64b0cf991944999ed808514d5600b1` |
| `sif/tests/run-uc016-group-allocation-planner-tests.php` (#407) | `4445c4dc726eeff68d749105cdb1bf8add1431f5` |
| `sif/src/autoload.php` (main) | `90a706911186688d3f4e81cdcd3ef137dddadbd8` |
| `sif/src/Exception/SifException.php` (main) | `666b776e462322f5112b52908a178e9a026cc979` |

**PHP CLI 8.4.24.** `php -l` de planificador i runner: **2/2 PASS**. `php sif/tests/run-uc016-group-allocation-planner-tests.php`: **14 PASS / 0 FAIL / exit 0**, amb SHA-256 del text de sortida `76d6dcd5ad8199d1f4be1fcec717cbf725de84c65cee4267b3bd5da9222e04da`.

**Dos casos nous dirigits (mateix blob):** planificar 5 EUR pagats sobre línies [0,00; 10,00] i [10,00; 0,00] retorna en ambdós casos `SifException(422, 'Group invoice line amount must be positive')`. Això **confirma el comportament del planificador** amb línies mixtes; no confirma que els participants gratuïts hagin de ser admesos comercialment.

**Límit de l'evidència:** el runner és pur; no conté PDO ni MySQL; cap crida a `enrollment_fund_movement`, PaymentService ni worker Redsys; **no** acredita ni emissió fiscal real ni ledger persistent. Proves d'integració, preproducció, permisos i cutover continuen pendents.
