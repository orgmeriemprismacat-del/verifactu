# UC-001 — Fitxa funcional i estat canònic contrastat (09/10/2026)

<!-- functional-review-139:2026-10-16 -->
> **Revisió funcional parcial 16/10/2026 · UC-001.** Emissió i reús són responsabilitat del nucli; document, cobrament i acceptació AEAT tenen estats separats. La fitxa no pot presentar la disponibilitat del PDF com a condició equivalent a factura emesa.
> [Contrast, UML, fonts i criteri específic](revisio-funcional-2026-10-16.md). Tall `5693958af0e6f79311f35b75797d9f0b5db231cd`; no certifica totes les afirmacions de la fitxa ni proves/producció. Els estats antics es conserven com a antecedents del seu tall.
<!-- /functional-review-139 -->

> **Àmbit:** emetre o reutilitzar factura. **Tipus de revisió:** inspecció estàtica del repositori privat a `main@3951b6a0d2e4513b7b65e92f855929c87371e8f8`. **Estat d'entrega:** PARCIALMENT VALIDADA — NO-GO de producció. Aquest document NO acredita cap versió desplegada, proves MySQL executades avui ni acceptació AEAT.

## 1. Fonts i jerarquia de confiança

1. **Codi desenvolupat a main, a l'SIF:** `sif/public/api/factures/issue.php`, `sif/src/Service/{InvoiceService,InvoicePayloadValidator,FiscalYearResolver,InternalInvoiceIssuePayloadPolicy}.php`, `sif/src/Repository/{InvoiceRepository,CommercialOperationRepository}.php`, `sif/src/Aeat/{FiscalSnapshotFactory,FiscalMapper,RegistrationSnapshot}.php`.
2. **Mecanismes de comprovació:** `sif/scripts/{preflight-invoice-issue,verify-invoice-issue-preproduction,go-no-go-preproduction}.php` i tests `sif/tests/{Integration,Unit}/`.
3. **Còpies contrastables d'intranet:** `original/intranet/`, `codi-drive/intranet-actual/`. No s'identifiquen amb producció. Alguns PHP d'interfície no consten a `original/` amb la mateixa ruta: **ABSÈNCIA A LA RUTA CONSULTADA**, no prova que no existissin.
4. **Històric preservat:** `documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md` i `documentacio-pendent-validacio/07-uml-integrat/uc-001-*.md`. Són material de consulta, **no la font canònica d'estat**.
5. **PR i commits:** #145, #178, #207 (F-112), #225 (F-114), #226 (F-115), #228 (F-116) i #244 (F-107) consten fusionades. #220 tancada sense fusió; #229 oberta com a draft i divergent (319 commits per davant, 176 per darrere de main al moment de comparar). **No fusionar #229**.

## 2. Objectiu, actors i límits

**Objectiu:** registrar de forma atòmica una factura nova o recuperar la mateixa factura davant d'un reintent idempotent equivalent, conservant numeració fiscal, cadena de hash, registre de control, cua AEAT, relacions, eventual cobrament inicial i traçabilitat.

**Actors:** un servidor/adaptador intern autenticat és l'actor directe de `issue.php`; ecommerce, operador d'intranet, fluxos manuals, UC-004 o worker Redsys actuen mitjançant adaptadors/serveis específics, no com a navegadors amb permisos lliures per emetre. Receptor de factura, estudiant i tutor **no** tenen dret implícit a invocar l'emissor genèric.

**Permisos verificables al codi:** `issue.php:26-83` exigeix POST; `InternalApiAuthenticator::authenticate` signa/verifica petició interna amb anti-replay; `InternalInvoiceIssueScopeResolver::resolve` comprova rols configurats; `InternalInvoiceIssuePayloadPolicy::prepare` atribueix `created_by` a l'actor autenticat, prohibeix AEAT natiu aportat pel client i impedeix fer servir l'endpoint genèric per REDSYS o UC-004. No confondre aquesta frontera HMAC amb una sessió/CSRF de formulari del navegador: el CSRF correspon als adaptadors web/intranet.

## 3. Precondicions

- Configuració d'emissor i identitat SIF suficient a l'entorn qualificat; autenticació, scope i correlació vàlids.
- Payload estructuralment vàlid (idempotència, canal, receptor, línies, totals, moneda i relacions), amb dades fiscals autoritzades i sense `aeat`, `aeat_fields` ni `aeat_header` aportats pel caller.
- Connexió, migracions, seqüència i estat de cadena SIF coherents; `InvoiceService` utilitza una transacció i `InvoiceRepository` crea el graf fiscal dins d'aquesta.
- Si és UC-004, coverage repository i auditoria explícita obligatòries. Si hi ha `uuid_operation_line`, la línia ha de pertànyer a la `uuid_operation` i tenir l'import esperat. Si hi ha cobrament inicial, `movement_date` real i estable obligatòria.
- El generic endpoint no constitueix una via alternativa als controls Redsys, prepagament ni rectificativa.

## 4. Flux principal real del nucli

1. `issue.php` comprova POST, cos cru signat, actor/rol i policy; `InvoicePayloadValidator::validate` rebutja inconsistències abans de mutar.
2. `InvoiceService::createOrReuseInvoice` obre transacció i consulta per clau idempotent amb lock (línies 79–88).
3. Si ja existeix, compara identitat de negoci i revalida el possible payment original; reutilitza sense consumir número nou o falla tancat davant divergències.
4. Si no existeix, `assertCommercialCoverageAvailable` aplica el guard de font comercial **només quan es disposa de `uuid_operation`** (`InvoiceService:138–207`). El guard no és universal en callers sense operació.
5. `FiscalYearResolver` resol l'any des de l'emissió a Europe/Madrid, no des de l'any acadèmic; `FiscalSequenceRepository::next` reserva número i `InvoiceRepository::lockChainState` bloqueja cadena (`InvoiceService:91–96`).
6. `InvoiceRepository::createInvoiceGraph` congela data/número/snapshot fiscal; comprova de nou l'any després de reservar seqüència per detectar creuament del 31/12 i provocar rollback. `RegistrationSnapshot` usa `Aeat\\FiscalMapper` (mapper únic) per al registre fiscal, i persisteix factura, línies, `factura_registres`, `factura_registre_control`, `fiscal_queue` i relacions (`InvoiceRepository:105–162`).
7. Si s'aporta línia comercial, `assertOperationLineMaterialization` exigeix mateixa operació i import (`InvoiceRepository:264–304`); s'enllaça operació→factura. Si s'aporta pagament inicial, `requiredInitialPaymentMovementDate` i `PaymentRepository` el registren de forma coherent.
8. Es projecten estats i s'afegeixen `operational_event` i `sif_audit_event` abans del commit. L'enviament AEAT es resol **després**, amb la seva cua/worker; no equival a acceptació remota automàtica.

## 5. Alternatives, excepcions i postcondicions

| Situació | Resultat esperat | Contrast |
| --- | --- | --- |
| Reintent equivalent mateixa clau | Retorn de factura anterior sense nova numeració | `InvoiceService::existingResultWithPaymentIfPresent` |
| Mateixa clau, payload/economia divergent | CONFLICT, no crear segona factura ni cobrament fictici | `InvoiceService::assertInitialPaymentStillMatches`; validador idempotència |
| Font comercial ja facturada via altra operació | CONFLICT abans de numerar **si** hi ha `uuid_operation` i origen canònic | `InvoiceService::assertCommercialCoverageAvailable`; `CommercialOperationRepository::findBySource` amb `FOR UPDATE` |
| Any fiscal forçat diferent de data d'emissió | 422 abans de reservar seqüència | `FiscalYearResolver::resolveNewInvoiceYear` |
| Canvi d'any mentre es crea graf | Rollback complet de l'operació | `InvoiceRepository::createInvoiceGraph` |
| Línia comercial absent/d'altra operació/import diferent | CONFLICT i rollback | `InvoiceRepository::assertOperationLineMaterialization` |
| Falta `movement_date` del cobrament inicial | Error de validació i rollback | `InvoiceService::requiredInitialPaymentMovementDate` |
| REDSYS o emissió-abans-cobrament al generic | Rebuig per policy i derivació al flux dedicat | `InternalInvoiceIssuePayloadPolicy::prepare` |
| Error intern inesperat | HTTP 500 genèric; no filtrar excepció | `issue.php:76–83` |

**Postcondició d'èxit:** factura/registre/control/cua, cadena, relacions i auditoria transaccionals coherents; possible payment i enllaç comercial coherent. **No** implica XML enviat, QR/PDF generat, entorn validat o desplegament.

## 6. Quatre estats no intercanviables

| Àmbit | ORIGINAL | ACTUAL PRODUCCIÓ | DESENVOLUPAT a main | FINAL |
| --- | --- | --- | --- | --- |
| Emissió SIF central | No és una representació d'un SIF desplegat; buscar only original legacy | **NO VERIFICAT** sense manifest de desplegament | `InvoiceService/InvoiceRepository`, mapper i API existents | Canals autoritatius amb cobertura comercial global i evidència E2E |
| Any fiscal | Rutes originals de facturació llegada; no atribuir-los el model SIF | **NO VERIFICAT** | F-107 #244 fusionada; data servidor Europe/Madrid | Proves d'any creuat i ús universal per flux |
| Coverage comercial | No pressuposa les taules actuals | **NO VERIFICAT** | F-114 #225 fusionada, **condicional a `uuid_operation`** | Origen i línies autoritatius per tots els productes, amb regles d'obligació pròpies |
| Cutover llegat | AJAX de factures originals sense els guards SIF examinats | **NO VERIFICAT** | Guards i F-115 #226; activació real dels flags no acreditada | Bloqueig 409 verificat sobre entorn real, sense canvis al llegat |
| Evidència UC-001 | Cap equivalència presumpta amb PROD | **NO VERIFICAT** | F-116 #228: verificador read-only al SIF | JSON real sobre UUID emès via canal real, CI i acceptació formal |

## 7. Dependències i fronteres

UC-002 cobrament i ledger; UC-003/014/015/016/017/019 Redsys i productes; UC-004 factura abans de pagar; UC-005 rectificatives; UC-007 consulta; UC-008 AEAT; UC-020 persistència comercial; UC-022 reconciliació bancària. Els canvis d'aquests dominis no s'han de fusionar indirectament des d'UC-001.

**Resultat d'aquesta revisió:** DOCUMENTAT nou a `documentacio/`, codi IMPLEMENTAT confirmat per inspecció. **PROVAT en el head actual: NO** (existeixen tests al repositori, però el CI comprovat falla abans d'executar passos). **VERIFICAT en entorn: NO. DESPLEGAT: NO VERIFICAT. PENDENT:** acceptació, cobertura universal, contracte de cada caller i recuperació CI.
