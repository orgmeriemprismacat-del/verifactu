# UC-002 — Fitxa funcional vigent: cobrar sobre factura existent

**Tall verificat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`, 29/10/2026. **Estat de desenvolupament:** nucli ordinari preparat a `main`, amb pilot OFF; **UI/POST Intranet 503 predispatch, no disponible**. **Proves conjuntes:** ajornades a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). **Fonts:** [auditoria](2026-10-29-auditoria-documental-main.md), [UML](2026-10-29-uml-operativa-main.md), [decisions de fraccionament](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [decisió d'integració conjunta](../../../00-control/01-governanca/DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md).

## 1. Identitat, propòsit i límit

| Camp | Definició |
| --- | --- |
| Identificador | **UC-002** |
| Nom | **Registrar un cobrament verificat sobre una factura fiscal existent** |
| Objectiu | Registrar **una única vegada** el cobrament real i vincular-lo a la factura SIF i a les matrícules/fons autoritzats, sense emetre una segona factura pels mateixos imports. |
| Actor principal | Operador amb permisos de pagaments a Intranet (client HMAC intern davant PAY/SIF). |
| Participants | Intranet (UI, ACL i consulta), SIF (autoritat monetària), BD SIF (cobrament i assignació), WEB (projecció de resultat), UC-047 (resum), UC-058 (avís de rebut). |
| Tipus fiscal | Impacte **indirecte** quan s'assigna a F1/A existent; **no emet una F1 nova**. Primera F1 manual i fraccions especials, UC-023. |
| Abast pilot ordinari | CURS, F1/sèrie A, `ISSUED`, origen `INTRANET`, `CHARGE` i mètode `MANUAL`/`TRANSFERENCIA`, assignació inequívoca i referència original. |
| Fora d'abast | Emissió primera F1, Redsys/TPV en `register.php` ordinari, PACK/GRUP/REGAL/USOC/empresa, reassignació complexa, reclamacions, baixa, devolucions, compensacions, nota i avís `SAVE_SEND`. |

**Distinció de realitats:** (a) funcionalitat dissenyada i codi integrat sota guardes, (b) endpoints Intranet **no accessibles** per 503, (c) tests versionats **no executats conjuntament**, (d) despliegament i comprovació de migracions **no acreditats**. L'existència d'una classe no autoritza activar el servei.

## 2. Preconditions i postcondicions

### Precondicions del *subflux ordinari preparat*, no del servei actualment obert

1. Factura i línies provenen del SIF autoritatiu, amb UUID vàlid; `Uc002ManualInvoiceScopeGuard` revalida sota `SELECT ... FOR UPDATE` que `ESTAT_FACTURA=ISSUED`, `TIPUS_FACTURA=F1` i `TIPUS_SERIE=A`, amb origen fiscal `INSCRIPCIO`/`CURS`/`COURSE`. Una selecció de navegador no prova titularitat.
2. Rebut bancari/manual **realment confirmat** i no una anotació; referència externa estable i, per transferència Intranet, banc; data i import positius verificats.
3. Operador/sessió/permís/CSRF, client intern signat HMAC i rol `payments.write_roles` validats als respectius límits. No s'ha de confiar en imports ni distribucions aportades només pel navegador.
4. La lectura econòmica és íntegra (`read_integrity=true`) i la factura no pertany a família rectificada ni a variants especials; import no excedeix pendent real excepte replay original comprovable.
5. Clau d'idempotència construïda amb `command_id` UUIDv4; verificació independent de la identitat externa del rebut. Pilot només amb `SIF_UC002_ORDINARY_CORE_ENABLED=1` i entorn `development/test/preproduction`. **Això no anul·la el 503 de la UI.**

### Postcondicions acceptables després d'un COMMIT SIF legítim

- `CREATED`: un `payment_transaction` nou, assignació `payment_allocation` de l'import exacte i procedència de fons de la inscripció quan pertoqui; audit trail SIF.
- `REUSED`: es torna la identitat immutable **del mateix** `UUID_PAYMENT` i es contrasten rebut extern, payload i assignacions; no hi ha segon CHARGE.
- `CONFLICT`, `ERROR` o `PENDING_RETRY`: no afirmar mai que «cap cobrament s'ha fet» si existeix un dispatch de resultat ambigu. Reconsulta i conciliació abans de reintentar.
- Projecció WEB només després del COMMIT SIF, sota flag propi; `PENDING` de WEB/UC-047/UC-058 no anul·la el CHARGE i **no permet repetir-lo**. `QUEUED_OR_REUSED` indica cua, **no correu enviat**.
- En aquest SHA, el **resultat real d'obrir la UI** és un 503 sense mutació, no cap de les postcondicions monetàries anteriors.

## 3. Flux principal lògic, condicional al futur cutover

1. L'operador consulta la matrícula i factura existent; el lector server-side obté un snapshot complet del SIF. Mentre el 503 segueixi actiu, el flux acaba aquí amb `UNAVAILABLE`.
2. La UI preparada consulta `SifPaymentWorkspace::projectInvoiceView()` i `decide()`, que classifiquen l'acció com `REGISTER_PAYMENT` o la desvien sense mutació.
3. L'adaptador prepara `command_id` UUIDv4, `reference`/banc, data, import exacte, `uuid_factura` i lot d'inscripció derivat del SIF, no arbitrari.
4. Intranet envia POST al contracte signat SIF. Aquest valida credencials, rol, tipus de moviment, rebut i elegibilitat ordinària.
5. `PaymentActionGateway` delimita la transacció i auditoria; el guard fiscal bloqueja F1/A i família, `OrderedEnrollmentPaymentPlan` deriva l'atribució si correspon; `PaymentService` aplica idempotència/claim extern i els serveis de fons assignen import.
6. El COMMIT SIF preserva `UUID_PAYMENT` original; només llavors el productor intenta la projecció WEB, resum UC-047 i outbox UC-058 sota flags separats OFF per defecte.
7. Si WEB/UC-047/058 fallen, el cobrament roman confirmat a SIF i el treball posterior es marca pendent de conciliació/recuperació, sense reemetre factura ni CHARGE.

## 4. Alternatives, excepcions i regles de negoci

| Situació | Comportament verificat/preparat | Propietari / acció |
| --- | --- | --- |
| Una mateixa ordre repetida, dades coherents | Reutilitzar mateix `UUID_PAYMENT`; revalidar assignació | UC-002 / SIF |
| Dues ordres amb el mateix rebut extern | Confrontar claims i referències; conflicte si no designen mateix pagament | UC-002, conciliació |
| F1/A ja coberta o import superior al pendent | Bloquejar excés; no inventar saldo ni factura | UC-104 o revisió |
| Snapshot SIF parcial/inconsistent | `REVIEW_SIF_SNAPSHOT`; cap write | UC-002/UC-025 |
| Factura rectificada | `ROUTE_FISCAL_FAMILY`; no cobrar la família antiga sense resolució | UC-005 / gestor fiscal |
| Primera F1 que cal emetre | `ISSUE_AND_PAY` de UC-023, ruta/emissor propi i atòmic; el guard absent falla tancat | UC-023 |
| Fracció prèvia ja emesa, següent pagament | Assignar a factures vàlides existents segons cobertura; import no cobert exigeix emissió fiscal pel subflux que correspongui, mai per `register.php` ordinari | UC-023 / fiscal |
| PACK, GRUP, REGAL, USOC, empresa | Rebutjar el writer ordinari i derivar a contracte de pagador/receptor específic | UC-015/016/USOC/altres |
| TPV / Redsys | Conciliació externa autoritzada; no registrar-lo com a manual genèric | UC-025 / UC-003 |
| Reclamació | `ROUTE_CLAIM_PAYMENT` | UC-024 |
| `REALLOCATE`/`SPLIT`/`UNALLOCATE` | `ROUTE_UC105`; conservar rebut i procedència | UC-105 |
| `COMPENSACIO`, `REFUND` | Prohibits a `register.php` genèric; fer servir flux específic | UC-006 i saldo |
| Timeout després del dispatch / ACK incomplet | `recovery_required=true`; consultar identitat original SIF abans de fer cap altre intent | UC-002 / recuperació |
| Error WEB/UC-047/058 després de COMMIT | `PENDING`/`REVIEW` en treball posterior; `retry_payment=false` | UC-047/058 |
| `SAVE` d'observacions o `SAVE_SEND` | No són cobrament; GET antics 410, POST notes 503, `SAVE_SEND` prohibit 403/HOLD | #1237 i propietari Intranet |

Les regles de cobertura parcial, fraccionament, exempció educativa i caixa continuen a [DEC-FRAC](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): **no reescriure** aquestes decisions aquí. Són regles funcionals acordades, no dictamen fiscal ni proves del resultat E2E.

## 5. Dades d'entrada i sortida

**Entrada funcional:** actor autoritzat, factura fiscal real, matrícula/s i vinculació autoritativa, rebut extern, mètode, import, data, referència, banc (per transferència), UUID de comanda, opcions d'assignació derivades del SIF. **Sortida:** `uuid_payment`, `idempotency_reused`, `outcome` `CREATED/REUSED/CONFLICT/PENDING_RETRY/ERROR`; estat separat de projecció WEB, resum i notificació. **La pantalla bloquejada retorna 503 i no genera aquests camps de confirmació.**

Formats i codis exactes, inclosos obligatoris/condicionals: [contracte tècnic i API](2026-10-29-contractes-api-i-arquitectura.md). Taules i migracions: [matriu de persistència](2026-10-29-persistencia-migracions-preflight.md).

## 6. Dependències i estats

**Dependències obligatòries d'operació:** UC-001 consulta econòmica, UC-023 primera factura/fracció si escau, UC-047 projecció/resum, UC-058 rebuts, UC-024 reclamacions, UC-025 conciliació, UC-006 devolucions, UC-105 redistribució, UC-104 excés, UC-005 família fiscal rectificada. Les crides entre UCs no impliquen que tota la implementació d'aquests casos sigui a main o desplegada.

**Estats d'identitat del cobrament:** no confondre `payment_transaction.ESTAT` (`CONFIRMED`, etc.) amb `outcome` API (`CREATED`/`REUSED`) o amb resultats postcommit (`PENDING`, `PROJECTED`, `VERIFIED`, `QUEUED_OR_REUSED`). [Diagrama d'estats conceptual](2026-10-29-uml-operativa-main.md).

## 7. Criteris d'acceptació funcional

- CA-01: cap HTTP d'Intranet ha de saltar 503 amb paràmetres/configuració abans del cutover aprovat; GET monetaris antics continuen 410.
- CA-02: una F1/A existent i un CHARGE real vàlid generen exactament un pagament confirmat i una atribució sense duplicats.
- CA-03: replay mateixa clau i rebut, mateixa identitat; replay contradictori, conflict sense nou moviment.
- CA-04: dos processos concurrents no excedeixen import pendent ni creen claims alternatius.
- CA-05: import exacte, línia fiscal i lot de matrícula coincideixen; PACK/GRUP/USOC/empresa i derivacions ambigües no passen per la ruta ordinària.
- CA-06: després de COMMIT, qualsevol fallada o ACK perdut té recuperació per UUID original, `retry_payment=false`; mai segon cobrament.
- CA-07: notes `SAVE/SAVE_SEND` no alteren diners i `SAVE_SEND` no envia res fins a decisió i proves pròpies.
- CA-08: resultats de proves MySQL8, HTTP/HMAC/CSRF, navegador i recuperació queden vinculats al SHA i entorn; no basta la presència del test.
- CA-09: relació factura/registre fiscal/PDF/QR es conserva com a responsabilitat global SIF; el CHARGE sobre F1/A existent **no crea nova factura**.
- CA-10: els blockers documentals #1237/#1239 i les PR obertes continuen visibles, sense declarar UC-002 completa individualment.

**Evidències i matriu de casos detallats:** [acceptació i registres de prova](2026-10-29-matriu-proves-i-evidencies.md).

## 8. Fitxers d'implementació i historial

Codi principal: `intranet/alumnes-pagaments.php`, `intranet/ajax/alumnes/efectuarPagament.php`, `intranet/SifPaymentWorkspace.php`, `sif/public/api/payments/register.php`, `sif/src/Service/{Uc002OrdinaryPilotPolicy,Uc002ManualInvoiceScopeGuard,OrderedEnrollmentPaymentPlan,PaymentService,PaymentEnrollmentFundAllocationService,Uc002WebPaymentProjectionRuntime,Uc002OrdinaryManualReceiptPostcommitRuntime}.php`, `sif/scripts/recover-uc002-web-payment.php`. Els components són a main al SHA auditat, però **les rutes UI principals continuen inaccessibles**.

Documentació històrica conservada a `UC-002/` (09–26/10) i altres fronts; consultar [auditoria d'integracions](2026-10-29-auditoria-documental-main.md). La PR #1331 és MERGED; #1218 continua OPEN/DRAFT. **Veredicte:** fitxa **PREPARADA EN PR**, implementació/validació de UC-002 global **PARCIAL / NO-GO**.