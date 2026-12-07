# UC-014 · Matriu de traçabilitat, inventari de fitxers, proves i decisions

> **CONTROL DE VIGÈNCIA (17/10/2026):** aquesta matriu es manté com a inventari/hashes del `main` del 09/10, **no** com a evidència de mancances actuals. El checkout WEB/PAY, el worker, la consulta d'estat, les fraccions (#959), les validacions de cURL (#947) i outbox/estat terminal (#951/#952) tenen codi integrat en el tall reconsultat. **Matriu vigent:** [19-matriu-documental-i-proves-2026-10-17.md](19-matriu-documental-i-proves-2026-10-17.md). Cal continuar distingint integració, proves i desplegament.


**Base de contrast:** `main@a3f576f8cd0b55eb55b566a14543aaab14440860`, 2026-10-09. Evidència de codi per **Git blob SHA** (no és un certificat de producció ni el SHA del darrer canvi individual). Tots els fitxers `original/` i `codi-drive/` es mantenen sense cap mutació.

## 1. Matriu funcional i de dades

| Acció | Pantalla/endpoint | Funció / implementació existent | Dades principals | UML | Prova disponible | Estat del tall |
|---|---|---|---|---|---|---|
| A01 Confirmar inscripció | P-CUR-01 `pagina_confirmacio_inscripcio_automatic.php`, `ajax/mostrar_confirmacio_inscripcio_automatic.php` | `PagamentCursAutomatic::mostrarPaginaConfirmacio()` i JS `mostrarConfirmacioInscripcioAutomatic.min.js` | `inscripcions`, `curs`; camps d'identitat/descompte | §2, §6 | Històric inventari 02/10, prova runtime no executada | ORIGINAL/CÒPIA contrast; producció NO VERIFICADA |
| A02 Calcular pendent/fraccionament | P-CUR-02 `pagina_pagament_automatic.php`, AJAX i JS | `PagamentCursAutomatic::mostrar()` | `A_PAGAR,PAGAMENT,FRACCIONAT,IDPAG` | §2, §6 | tests boundary i payload; no execució nova | Codi llegat localitzat; canonical `web/` PENDENT |
| A03 Protegir checkout i signar intent | P-CUR-03 `pagina_efectuar_pagament_automatic.php`, `sif/public/api/redsys/course-intent.php` | `InternalApiAuthenticator::authenticate()`; `RedsysCoursePaymentIntentService::create()` | `commercial_operation`, party, line, `redsys_payment_intent`; `DS_ORDER` | §3–6 | `RedsysCoursePaymentIntentServiceTest.php`; token test només #227 | SIF MAIN implementat; token P1 #227, MySQL pendent |
| A04 Validar Redsys, persistir notificació | P-CUR-04 `realitzaPagamentAutomatic.php` (llegat), callback SIF | `RedsysCallbackService::receiveCallback/receiveAuthorizedCallback()` | `redsys_notifications`, `redsys_callback_queue` | §3–6 | `RedsysCallbackTest.php` | SIF MAIN implementat; late-callback #227 pendent |
| A05 Processar job, factura/CHARGE | P-CUR-06 worker | `RedsysCallbackWorker::runOne()`, `RedsysCourseInvoiceService::issueFromValidatedNotification()`, `InvoiceService::issueInvoice()` | `factura`, `factura_linia`, `payment_transaction`, queue | §3–6 | `RedsysCallbackWorkerTest.php`, `RedsysCourseInvoiceServiceTest.php` | MAIN implementat; fencing P1 #227 pendent |
| A06 Assignar import a inscripció | P-CUR-06 posterior al commit | `CourseEnrollmentFundAllocationService::allocate()` | `enrollment_fund_movement`: `EXTERNAL_ALLOCATION`, `ID_INSC`, `DS_ORDER` | §3, §5 | `CourseEnrollmentFundAllocationServiceTest.php`, E2E simulat | MAIN implementat; prova de regressió actual pendent |
| A07 Projectar al llegat i notificar | P-CUR-06 postprocessament | `CourseLegacyPaymentSyncService::sync()`, `CoursePaymentNotificationService::enqueue()` | `inscripcions.PAGAMENT`, `FRACCIO`, `notification_outbox` | §3, §5 | tests de sync i E2E històrics | MAIN implementat; transport UC-058 no acreditat |
| A08 Consultar retorn autoritatiu | P-CUR-05 OK/KO; `sif/public/api/redsys/course-status.php` | `RedsysCoursePaymentStatusService::status()` | `redsys_payment_intent`, `redsys_notifications`, job, 2 UUID | §3, §5–7 | `RedsysCoursePaymentStatusServiceTest.php` | MAIN implementat; runtime NO VERIFICAT |
| A09 Operar DRAIN/CUTOVER | P-CUR-03/04, scripts preflight | `sif/scripts/preflight-redsys-course.php`, guards pont llegat | config hosts, `SIF_REDSYS_COURSE_CUTOVER_ENABLED`, `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED` | §5–6 | `RedsysCourseCutoverBoundaryTest.php`, `RedsysCoursePreproductionBoundaryTest.php` | Desenvolupat; acceptació operativa PENDENT |

La numeració fiscal, `factura_registres` i integració AEAT són propietat del nucli SIF i les UC fiscals compartides; **no** es dupliquen a UC-014. Cap fila acredita per si sola l'estat desplegat. Els documents UML esmentats són `02-uml-actual-final.md`.

## 2. Inventari comparat de fitxers clau — hashes inspeccionats

| Ruta i referència | Blob SHA en el tall | Decisió |
|---|---|---|
| `original/web/pagina_efectuar_pagament_automatic.php` | `8f3487a2ecd45ba5852d6b84c693a486262fbbd0` | **CONSERVAR IMMUTABLE**. MerchantURL original a lín. 131 |
| `original/web/realitzaPagamentAutomatic.php` | `16400aaf2cd450391629a27af55cbbd1011a5bed` | **PRESERVAR** (drift d'immutabilitat anterior detectat, commit `d8f38d6`; [dossier 05](./05-delta-procedencia-original-worker-2026-10-10.md)). INSERT llegat `factures` lín. 247 i UPDATE `inscripcions` lín. 267+ |
| `original/web/ajax/mostrar_confirmacio_inscripcio_automatic.php` | `9aa1b11ac8fadbb0afe4a72e0559f5bb0fea4f27` | **CONSERVAR**; inicialització original diferent de còpia web-actual |
| `codi-drive/web-actual/pagina_efectuar_pagament_automatic.php` | `9b291ea049abafcb4764ed295bb214669ff202b4` | **CANDIDAT**, no moure sencer: política DRAIN/merchantdata i fragments compartits |
| `codi-drive/web-actual/realitzaPagamentAutomatic.php` | `ac648c72925675afa451a1c80a940a9ce0329171` | **CANDIDAT**, contrastar amb pay-prisma, original i #227 abans de derivar a `web/` |
| `codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php` | `ac472b2073243441d1a74fcc7b7eb26e115da42d` | **CANDIDAT DIFERENT** de còpia web-actual; no sobreescriure sense diffs |
| `sif/src/Service/RedsysCoursePaymentIntentService.php` | `516eb8f2274af7a7452ed66914bca4b853343960` | **CONSERVAR SIF**. MAIN crea stage+intent lín. 139-218 |
| `sif/src/Service/CoursePaymentCommercialStager.php` | `6a19b027e3e8c8adbd2a1078d35841676b1fae91` | **CONSERVAR SIF**. Clau `UC014|CURS_PAYMENT` lín. 50-55 |
| `sif/src/Service/RedsysCallbackService.php` | `da9412e7657d9c635b8d9e4104d8e209602bd225` | **CONSERVAR SIF**. Validar intent i encolar lín. 30-63 |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `8f0f0b7547dad76947835e39b402b35f0eceac8c` | **CONSERVAR MAIN fins validar**; preferir worker compartit [#340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340), blob candidat `b39cbb620dad69b94e4cc71b6b4f9106659599a5`; no duplicar #227 |
| `sif/src/Service/RedsysCallbackWorker.php` | `122f305eec4303619ad53d0a647b07c201e9b409` | **CONSERVAR MAIN fins validar**; preferir [#340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340), blob candidat `3c74bfda34425b5874e526620eaf3102c223824e` |
| `sif/src/Service/RedsysCoursePaymentStatusService.php` | `3c0777719b170d5e3104215b56da5f1b89b9664e` | **CONSERVAR SIF**. `CONFIRMED` exigeix 2 UUID lín. 62-77 |
| `sif/src/Service/CourseLegacyPaymentSyncService.php` | `b16940395ffb339d15d6bce92b5c10e4e0fed9ca` | **CONSERVAR SIF**. Projecció autoritativa lín. 21-80 |
| `sif/src/Service/CoursePaymentNotificationService.php` | `287ae527545d55c940886b233ec4660668d4485c` | **CONSERVAR SIF**. Clau outbox `NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:` lín. 105-106 |
| `.github/workflows/uc014-sif-checks.yml` | `832b3507adce417ecfead5b6d9c2b77f4b76a308` | **CONSERVAR**. PR #273 incorporada; paths canònics i històrics presents |
| `sif/tests/run-uc014-tests.php` | `dd4b2cfa137a36c14e1b6a0b6ab93520a61c4e18` | **CONSERVAR**. Runner exigeix MySQL/PDO, inclou 29 fitxers de tests |

**Regla de reorganització:** no modificar `original/` ni `documentacio-pendent-validacio/`; `codi-drive/` és evidència de procedència, no carpeta de desplegament. `sif/` resta al seu lloc. `web/` rebrà només helpers/pàgines modificats després de comparació textual i consumidors verificats, evitant duplicar-los en UC-063/UC-111. `intranet/`, `intranet-alumne/` i `intranet-tutor/` **sense trasllats UC-014 justificats** en aquest tall.

## 3. Dependències de les PR i controls de concurrència

- **#118**, **#172**, **#245**, **#273**: fusionades; no tornar a portar-les.
- **#227**: draft, 68 fitxers. `main...head` divergit al tall (197 commits ahead / 307 behind reportats pel comparador), **no merge directe**. Inclou helpers de token, protecció de notificació tardana, host binding i fencing; també modifica `codi-drive/` i ubicacions documentals històriques. Reconstruir en PR acotades sobre `main` vigent, sense renombrar/cercar globalment tots els fitxers.
- **#293 (UC-063)**: draft, tracta DS_ORDER, recuperació del `23000/1062` i col·lació. Reutilitzar la solució UC-063, no editar `RedsysPaymentIntentService.php` des d'UC-014.
- **UC-004**: factura abans del cobrament; comprovar reús de `UUID_FACTURA` i exclusivament CHARGE, no reemetre.
- **UC-058**: transport/reintents/notificació final; no equiparar productor durable d'outbox amb correu real lliurat.
- **UC-111**: validació JASOM i promoció; preservar la frontera de descompte en cada moviment del pont.
- **UC-001**: cobertura comercial pre-seqüència i vinculació línia/operació.
- **UC-003/UC-051/UC-052**: callback, incidències i cua compartida, evitar portar a cegues el worker de #227.

## 4. Proves: executades vs disponibles

| Evidència | Resultat | A què és aplicable |
|---|---|---|
| Històric PR #95 | 841 PASS / 0 FAIL en suite SIF MySQL (registrat a PR i fitxa anterior) | **Només** SHA de PR #95, no `main` 09/10 |
| Històric PR #119 | 125 PASS / 0 FAIL de gate UC-014 (fitxa anterior) | **Només** SHA de PR #119 |
| Workflow del HEAD #227 | Jobs en `failure`; l'operació anterior reporta runs sense steps de tests executats | **Cap prova funcional PASS actual** |
| `php sif/tests/run-uc014-tests.php` | Script localitzat i inspeccionat; **NO EXECUTAT** en aquest tall | Necessita PHP CLI + PDO/MySQL, DB aïllada i credencials |
| `RedsysCourseEndToEndSimulatedTest.php` i tests de seguretat #227 | Codi de prova present; **NO EXECUTAT** en aquest tall | Cal executar sobre el SHA final de la PR |
| Preproducció Redsys i desplegament | **NO VERIFICAT** | No autoritzats/desplegats en aquesta auditoria |

**Proves d'acceptació obligatòries:** linter PHP i JS, test de token absent/modificat/expirat/cross-purpose, prova de reintents i doble submit, `DS_ORDER` amb dues connexions MySQL inclosa col·lació, callback duplicat/tardà, claim caducat A vs claim nou B, `PROCESSED` sense identitats, factura prèvia UC-004, parcial 50+70 i sumatori 120, factura/CHARGE únics, outbox idempotent, UC-058, hosts/preflight, 503 DRAIN, 410 CUTOVER i rastre `IDPAG`↔`UUID_INTENT`↔`UUID_FACTURA`↔`UUID_PAYMENT`.

## 5. Gates de lliurament

- **G1 Funcional:** A01–A09 revisades per pàgina, formulari, endpoint, variants i permisos.
- **G2 Tècnic:** PHP/JS SIF + web amb diffs i dependencies; correccions P1 reconciliades amb `main`.
- **G3 Dades:** MySQL i migracions realment aplicades/provades; lock i idempotència comprovats.
- **G4 Documental:** fitxa, classes/seqüències/activitats/estats, inventari i matriu traçables; render PlantUML pendent.
- **G5 Proves:** evidència de tests de HEAD, no comptar històrics com a verds actuals.
- **G6 Operació:** Redsys real en preproducció, configuració/rotació, drain, rollback i UC-058; sense desplegament automatitzat per aquesta tasca.

**RESULTAT actual:** la UC-014 és **parcialment revalidada**; no preparada per certificar desplegament o tancament operatiu.


## 6. Reconciliació de propietat del fencing — 10/10/2026

La candidata integrada **UC-003 #340** treballa el control `LOCKED_BY+ATTEMPTS` del worker i l'exigència de `ok=true,uuid_factura,uuid_payment`. Evitar duplicar aquest bloc des de #227. **#340 continua DRAFT** amb 7/7 unitats PASS documentades però MySQL/E2E pendents. [Matriu de regressions i contracte CURS/UC-003](./04-contracte-worker-redsys-i-gates-2026-10-10.md). Aquest apunt preval sobre les candidatures històriques de §3, sense canviar l'estat de cap funcionalitat a VERIFICAT.

### Delta contrastat de procedència i blobs — 10/10/2026

El [dossier 05](./05-delta-procedencia-original-worker-2026-10-10.md) fixa `main@a99f2941...` i PR #340@`73f8b956...`, el canvi constatat a `original/` i els nous blobs/línies del worker. La matriu anterior conserva la traçabilitat per acció, però **no** és un certificat de producció: #340 continua DRAFT amb proves MySQL pendents, i els SHA aquí consignats són específics del tall.
