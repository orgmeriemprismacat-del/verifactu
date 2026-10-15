# UC-013 / UC-006 — Preflight fiscal-econòmic abans de baixa USOC

**Data:** 2026-10-11 · **Estat actual (11/10/2026):** candidata a `main` a la PR #608 (DRAFT / NO-GO fins executar regressions MySQL i AEAT TEST). PR #545 tancada, amb els 3 fitxers ja presents a `main`; PR #557 tancada i substituïda per #608.

## Objectiu i dependència

USOC pot compartir una `ID_INSC` entre **dues factures i dos pagadors**. Un saldo agregat d'inscripció no autoritza una devolució de l'entitat des dels diners de l'alumne. La PR #545 reforça el **writer** `EnrollmentFundMovementRepository` perquè `REFUND_EXIT` només consumeixi lots `EXTERNAL_ALLOCATION` de la **mateixa factura**, sense assumir autoritzacions d'A→B→C ni titularitat bancària. Aquesta PR afegeix l'orquestració que faltava.

### Seqüència amb checkpoints

1. UC-013 verifica actor, sol·licitud, dues factures i dues decisions fiscals/econòmiques.
2. `UsocCancellationRefundPreflightService::assertReady` agrupa només els pagadors que han sol·licitat `REFUND`.
3. En **una transacció de preflight** reconcilia les assignacions confirmades de la factura de cada pagador al ledger de l'inscripció, usant `EnrollmentCancellationFundReconciliationService`. És materialització d'atribució existent, **no un cobrament nou**.
4. Abans de conciliar el ledger, el preflight valida també el payload econòmic (clau, import, assignació, referència, banc i data estricta) de tots dos pagadors, evitant emetre una R si el segon refund ja era invàlid. Cada devolució ha de trobar, a la **seva pròpia factura**, prou lots `EXTERNAL_ALLOCATION` no revertits, descomptant les arestes `CONSUMES` actives. Si el lot és insuficient, error **abans de la primera nova rectificativa**. El control de preflight no substitueix els locks transaccionals de #545 quan realment s'escriu el `REFUND_EXIT`.
5. `executePayer` envia `source_enrollment_id` i una correlació estable a `ManualRefundService`, que crea `payment_transaction(REFUND)` + `enrollment_fund_movement(REFUND_EXIT)` en una transacció PDO. La font de la devolució es torna a validar al writer.
6. Si falla un pas d'un pagador després d'altres commits, la petició queda `REVIEW_REQUIRED`, amb rol fallit i `payer_progress` per pagador, inclosa la R del **mateix pagador que falla després d'emetre-la**; no es retorna `COMPLETED` ni es repeteix automàticament el primer pas. L'operació requereix una recuperació manual o una futura saga amb etapes per rol.

## Proves incorporades (no executades en MySQL)

* Cas inicial 75€ alumne / 25€ factura entitat amb 10€ cobrats: s'esperen 2 `EXTERNAL_ALLOCATION`, 2 `REFUND_EXIT` i dues arestes `CONSUMES` on factura origen=destí, sense duplicats en reintent.
* A→B després d'usar 10€ dels 75€ de l'alumne: el preflight ha de denegar el refund íntegre d'alumne **abans de generar cap R**; el `CHARGE` continua existint, però el lot disponible ja és menor.
* Si el refund del segon pagador té una referència massa llarga, error 422 abans de cap rectificativa o devolució.
* Si la segona factura té un snapshot fiscal incoherent, **les dues previews UC-005 es comproven abans de la primera R**: cap pagador no pot rebre una nova rectificativa ni un refund. Si la font canvia després del preflight, el confirm torna a validar el fingerprint i un error posterior requeriria recuperació per checkpoints.

## Limitacions explícites

- La transacció de preflight **no abraça les emissions fiscals**: `InvoiceService` obre i confirma transaccions pròpies. Un altre procés podria consumir fons entre preflight i refund; el guard de #545 ha de continuar sent l'autoritat final i obligar a fer rollback de `REFUND` si falla el `REFUND_EXIT`.
- Els pagaments `ESTAT=CONFIRMED` a MySQL **no són evidència bancària independent** de transferència ni de devolució executada. `refund_reference`, data i banc aportats per la intranet tampoc acrediten per si sols que el proveïdor hagi completat l'operació. Cal prova externa i conciliació per afirmar `REFUND_CONFIRMED`.
- El preflight és deliberadament estricte: si els diners procedeixen de `INTERNAL_TRANSFER`, saldo compensat, regal o canvis de titular, **requereix un flux aprovat diferent**; no es consumeixen com a fonts directes USOC.
- Encara falta completar el flux fiscal UC-074/UC-005 abans de declarar suport integral a R1/R4, I/S i correccions R sobre R. Aquesta PR no modifica ni inventa la classificació fiscal de les baixes.
- **Actualització d'integració (11/10):** el text anterior descrivia la situació inicial de #557. La PR #608 trasllada aquest contracte directament sobre `main`, on les modificacions de #545 ja eren presents. La PR #550 continua essent una possible variant històrica a contrastar si es pretén integrar-la.
- No hi ha SQL de migració nou. Cal verificar que `enrollment_fund_movement_provenance` està aplicada a `sif_test` i `sif_pre`. `sif_dev/sif_test/sif_pre` i intranet no han estat modificades.

## Gates de validació

1. PHP lint del codi exacte i tests, runner `sif/tests/run-uc006-tests.php` i test `UsocCancellationExecutionServiceTest` sobre MySQL 8 controlat.
2. Provar reconcilació directa, saldo compartit d'USOC, sobreconsum, reintents, concurrència, rellançament després de fallada del segon pagador.
3. E2E fiscal i conciliació bancària/TPV amb prova externa, inclosa la diferència entre sol·licitud, ordre i devolució confirmada.
4. Evidència d'execució amb SHA i resultat abans d'habilitar qualsevol despliegue.

**Conclusió:** el nou preflight i la propagació d'`ID_INSC` corregeixen la frontera econòmica de l'orquestrador, però el procés complet continua **NO-GO** fins a runtime, conciliació externa i política de recuperació aprovada.

## Incidència de CI del HEAD de la PR

GitHub registra tres workflows fallits per al commit inicial d'aquesta PR (`UC-004 SIF secure flow checks`, `SIF checks`, `SIF PHP MySQL tests`). Les consultes de `job_steps` han retornat llistes buides i la descàrrega de logs un 404 `BlobNotFound`: **no és possible atribuir el resultat al codi nou ni acreditar execució de PHP/MySQL**. No marcar els tests com PASS. Comprovar-ho de nou al SHA final.

## 9. Bloqueig de reintents després d'un crash i inspecció read-only (11/10)

S'ha identificat un cas no cobert per la versió inicial de #557: mort del procés PHP després d'un commit fiscal o econòmic, però abans de retornar el resultat HTTP. `usoc_lifecycle_execution.STATE = REQUESTED` no és evidència que *res* s'hagi executat.

- `UsocLifecycleExecutionRepository::claimForExecution` és un compare-and-set transaccional sobre `RESULT_JSON IS NULL`; desa `phase=CLAIMED`. Només un procés amb un mateix `REQUEST_ID` arriba als side effects. Un `REQUESTED` amb `RESULT_JSON` no nul **no es reexecuta** automàticament.
- `checkpointPayer` persisteix `STARTED`, `FISCAL_REQUESTED`, `FISCAL_COMMITTED`, `ECONOMIC_REQUESTED`, `ECONOMIC_COMMITTED`, `COMPLETED` per cada pagador. El checkpoint s'escriu **abans i després** de les crides amb commit propi. Un tall entre commit i checkpoint pot deixar un estat conservador `*_REQUESTED`; mai implica que l'efecte no existeixi.
- Dues peticions diferents de baixa sobre el mateix `ID_INSC+IDPAG` queden bloquejades mitjançant `SELECT ... FOR UPDATE` de `usoc_financing_case` (clau única existent), abans de crear la segona fila d'execució. Una petició anterior abandonada/rebutjada que ha creat fila pot requerir revisió, no reemissió amb un altre ID.
- En fallades recuperables, `REVIEW_REQUIRED` reté `payer_progress` parcial amb els UUID dels passos confirmats internament; cap compensació fiscal automàtica. Una operació `COMPLETED` segueix reutilitzant el resultat per al mateix identificador i payload.
- `UsocCancellationRecoveryInspector` i `sif/scripts/inspect-usoc-cancellation-recovery.php` són **només de lectura**. Amb `php sif/scripts/inspect-usoc-cancellation-recovery.php --request-id=ID`, el diagnòstic contrasta les claus idempotents dels registres R i REFUND i el REFUND_EXIT, l'enllaç d'inscripció i factura i el total de provenance `CONSUMES` de fonts `EXTERNAL_ALLOCATION` de la mateixa factura. `bank_settlement_verified=false` **sempre**: aquest informe no consulta un banc ni acredita transferència real. Codi de sortida 2 si hi ha evidència pendent o discrepàncies, inclosa **qualsevol devolució encara sense prova bancària independent**; 0 només quan no hi ha discrepàncies ni seguiments pendents. Cap codi equival a autorització GO. CLI restringit a entorns local/development/test i bases `sif_dev*` o `sif_test*`.

### Flux de recuperació manual esperat

1. Localitzar `REQUEST_ID`, `STATE`, `RESULT_JSON` i `payer_progress`.
2. Consultar la diagnosi read-only: buscar `FISCAL_CHECKPOINT_LAG`, `REFUND_CHECKPOINT_LAG`, `REFUND_EXIT_MISSING`, `REFUND_PROVENANCE_INCOMPLETE_OR_WRONG_OWNER` i les operacions absents.
3. Validar al registre fiscal immutable l'alta AEAT, identificador i estat, **sense regenerar la R**.
4. Comprovar a Redsys o conciliació bancària el cobrament/devolució efectiu, beneficiari i titular dels diners; `payment_transaction.ESTAT=CONFIRMED` és evidència interna, no prova independent.
5. Només després d'identificar els passos realment realitzats definir una operació de continuació controlada amb actor, permisos, auditoria i idempotència. **Aquesta PR no automatitza la recuperació**, deliberadament.

### Gates que continuen bloquejant el GO

- **UC-074/UC-005:** La UC-013 ja exigeix una decisió UC-074 específica per factura, validada via `FiscalCorrectionDecisionResolver` (origen immutable, mode, fingerprint, R1/R3/R4 i política), i passa el tipus R resolt al builder; **no usa el R1 per defecte en aquesta ruta**. S'ha incorporat el servei i l'API signada que registra aprovacions UC-074 humanes, i la UC-013 reutilitza el comandament UC-005 preview/confirm. Encara falten les proves E2E MySQL/AEAT, la configuració i el proxy/UX real de la intranet i la política fiscal justificada per causa. El fallback genèric de `ManualRectificationPayloadBuilder` no ha estat eliminat i s'ha d'auditar transversalment.
- Recuperació crash, dues peticions paral·leles amb diferent ID, fases durables i inspector: proves d'integració afegides però no executades en `sif_test`; no afirmar PASS.
- Les 3 execucions Actions inspeccionades del primer HEAD #557 figuren com fallides; la descàrrega de logs ha retornat 404 BlobNotFound i els passos no estan disponibles. El SHA final és diferent: tornar-ne a comprovar els checks abans de fusionar.

### Accés real i comprovació al SHA de la branca

L'inspector CLI no és una funcionalitat accessible des de l'FTP ni de la intranet: sense accés shell/runner autenticat, l'operadora no el podrà executar directament. Per a l'ús diari caldrà un panell intern amb autorització i només consulta, filtratge de dades sensibles i auditoria de lectura; **no** s'ha afegit un endpoint públic.

Al SHA `d2eed81848c780e9f2c66591b342f35fae768f7a` GitHub informava fallada dels workflows `SIF PHP MySQL tests`, `SIF checks` i `UC-004 SIF secure flow checks`, amb passos de job buits. No s'ha pogut separar error d'infraestructura d'error de regressió. Els canvis posteriors del dossier poden variar el SHA del HEAD: consultar el HEAD actual abans de signar evidències. El contenidor local sí disposa de PHP 8.4, però no pot resoldre `github.com` per clonar el repositori privat. **Sense checkout exacte, no certificar PASS dels tests del HEAD.**

## 10. Porta fiscal UC-074 per factura USOC (11/10)

### Contracte nou de sol·licitud

Dins de `input.student` i `input.entity`, quan `fiscal_action = RECTIFY`, s'exigeix:

```json
{"uc74_decision_event_uuid":"UUID d'un sif_audit_event FISCAL_CORRECTION_CLASSIFIED aprovat per aquesta mateixa factura"}
```

Cada pagador requereix el **seu propi UUID** d'esdeveniment. `NO_FISCAL_EFFECT` i `DEFER_FISCAL` no poden portar aquest camp, per evitar atribuir una aprovació a un procés que encara no està autoritzat fiscalment. Els dos esdeveniments s'avaluen abans de crear la primera R.

El servei `UsocCancellationFiscalApprovalService` reutilitza `FiscalCorrectionDecisionResolver` i valida: `RESOURCE_TYPE=FACTURA`, `RESOURCE_ID=UUID_FACTURA`, `ACTION=FISCAL_CORRECTION_CLASSIFIED`, `RESULT=SUCCEEDED`, decisió `RECTIFICATION` de `source_uc=UC-74`, `policy_version`, `reason_code`, `invoice_type=R1/R3/R4`, mode I/S i petjada canònica exacta del payload previst. Com que la baixa USOC només admet **DIFERENCIES** avui, una classificació S no autoritza cap R. El tipus R del caller s'ignora: s'escriu al payload `type` **únicament** el tipus classificat. S'emmagatzemen UUID d'aprovació, política i tipus al `payer_progress`, el resultat de l'orquestració i l'eventual `after_snapshot` operacional.

**No assignar R1 o R4 per la paraula baixa.** Cal avaluar causa fiscal independentment de la devolució i documentar-la amb el classificador UC-074. A les fixtures, R4 per alumne i R1 per entitat són valors deliberadament diferents per comprovar la transmissió del tipus aprovat; **no determinen la política fiscal real**. La UC-013 usa ja `RectificationCommandService::preview/confirm` amb el fingerprint aprovat; el generador manual genèric manté el fallback R1 fora d'aquest circuit, que exigeix auditoria transversal, i falten proves AEAT test.

### Proves noves escrites

- Sense `uc74_decision_event_uuid` de l'entitat: denegar abans de crear cap factura rectificativa ni devolució.
- Esdeveniments aprovat per factura d'un pagador i intercanviats entre alumne i entitat: denegar per `RESOURCE_ID` diferent.
- Import rectificador alterat després de l'aprovació, però encara dins del límit de la factura: denegar per `correction_fingerprint` diferent.
- Cas E2E sintètic: alumne classificat R4, entitat R1; comprovar els tipus escrits realment al SIF, absència de tipus R1 deduït automàticament i les procedències monetàries independents.

### Consulta read-only sense shell

El POST autenticat i signat `/api/usoc/manage.php`, amb rol **USOC manage**, admet ara:

```json
{"action":"cancellation_recovery_inspection","request_id":"ID existent de la baixa USOC"}
```

Abans de consultar, el handler comprova que `ACTOR_ID` del request coincideixi amb l'usuari autenticat. La resposta conté UUID de R, REFUND, REFUND_EXIT, fases i indicadors de provenance, però **cap validació bancària externa** (`bank_settlement_verified=false`). No s'ha exposat un GET públic, no s'han afegit controls al front de la intranet i no s'ha desplegat al servidor.

**No donar GO ni fusionar** fins a MySQL test, prova AEAT, dades bancàries independents i auditoria de la integració real d'UC-074. L'endpoint en la PR és una capacitat de servidor proposada, no publicada.

## 11. Ordre correcte de preflight i no-bloqueig d'entrades invàlides

La primera versió de l'orquestrador persistia `REQUESTED` **abans** de resoldre les proves UC-074 i l'existència de fons per pagador. Amb el nou bloqueig `ID_INSC+IDPAG`, una classificació invàlida podia fer impossible iniciar una petició corregida amb un altre `REQUEST_ID`, tot i no haver emès cap R ni refund.

Nou ordre funcional:

`normalitzar i validar decisions → calcular plan USOC → resoldre les dues decisions UC-074 → reconciliar i comprovar fons per factura → adquirir lock usoc_financing_case i registrar REQUESTED → claim CAS durador → checkpoints per pagador i side effects → escriure events i COMPLETED`.

Una fallada abans de `REQUESTED` no deixa una fila d'execució pendent, encara que el preflight de fons pugui haver materialitzat, idempotentment, `EXTERNAL_ALLOCATION` des d'un `CHARGE` confirmat (no és un nou càrrec). Les fallades després de claim sí que requereixen revisió i no poden repetir cap R automàticament. Els tests d'esdeveniment fiscal creuat, fingerprint modificat i fons ja consumits comproven ara també l'absència de files `usoc_lifecycle_execution`.

**Advertiment:** la prevalidació no bloqueja l'origen dels fons fins al commit del refund; el writer de #545 és obligatori. Cal provar concurrència real i doble petició simultània amb MySQL 8 abans de donar GO.

## 12. Separació estricta entre import fiscal i diners USOC

Els exemples següents són hipòtesis de prova del flux, **no una assignació automàtica de tipus R**; el tipus requereix UC-074 per a cada factura. El format econòmic indica sortida de diners **registrada internament**, no prova que el banc hagi liquidat el reintegrament.

| Situació real | Factura alumne | Factura entitat | Rectificació fiscal | Sortida econòmica |
|---|---:|---:|---|---|
| Baixa completa, 75 € cobrats alumne i 10 € cobrats entitat d'una factura de 25 € | 75 € | 25 € | I -75 € i I -25 €, una R per pagador amb UC-074 propi | REFUND_EXIT 75 € alumne; REFUND_EXIT 10 € entitat; **15 € no cobrats NO es tornen** |
| Entitat té 25 € facturats i 0 € cobrats | 75 € | 25 € | La rectificació fiscal és independent del cobrament si la causa és procedent | 0 € a l'entitat; no inventar sortida de banc |
| Alumne té 75 € cobrats, però 10 € transferits a una altra inscripció | 75 € | 25 € | No emetre cap R de la baixa fins que el preflight de fons i els dos UC-074 passin | Reintegrament íntegre de 75 € **bloquejat** pel lot ja consumit; cal resolució econòmica del traspàs |
| No es pot acreditar el titular d'un crèdit rebut d'un tercer | Variable | Variable | No deduir tipus fiscal a partir d'aquell saldo | No admetre refund directe amb lots d'una altra factura: revisió de propietat i autorització |
| Baixa amb rectificació per substitució `S` | Variable | Variable | **NO SUPORTADA** per la petició USOC actual: l'import existent és un delta signat I, no total fiscal final S | La devolució segueix sent un fet diferent de la rectificació |

**Gates restants:** fer disponible l'aprovació UC-074 al front autenticat de la intranet i acreditar els permisos/CSRF, executar els tests MySQL i AEAT, aprovar la política fiscal per causa i verificar pagaments bancaris de forma independent. La consulta read-only de l'API utilitza el mateix `usoc.manage` role, està signada i no és pública.

## 13. UC-074 aprovació humana i confirmació UC-005 reals (11/10)

**Integració implementada en aquesta branca, no desplegada.** La UC-013 ja no emet R mitjançant la ruta manual sense el comandament fiscal; si una baixa porta `RECTIFY` exigeix: (a) una decisió UC-074 independent per factura, (b) drets de rectificació UC-005 de l'actor, (c) `SIF_UC005_RECTIFICATION_ENABLED=1`, (d) `SIF_RECTIFICATION_WRITE_ROLES` configurats, i (e) els preflights de diners i el control d'errors de la saga. La ruta reutilitza `RectificationCommandService::preview` i `::confirm`, desa la petjada de previsualització abans del commit fiscal i crea les traces de confirmació i les tasques de documents PDF/QR/XML.

### Creació d'una decisió fiscal UC-074

`POST /api/factures/rectify.php` amb signatura d'API interna, `action=approve_classification`, activat només amb `SIF_UC074_CLASSIFICATION_ENABLED=1` i `SIF_UC074_CLASSIFICATION_WRITE_ROLES=ROL_FISCAL`. El rol d'aprovació fiscal **és separat** del permís USOC.manage i del permís UC-005 d'emissió. El client de la intranet `SifInternalApiClient::approveFiscalCorrection(..., approvalRequestId)` tramet les dades amb HMAC; cal la mateixa infraestructura CSRF/sessió/actor al proxy que en UC-005 abans d'exposar-ho als botons de la intranet.

Exemple **esquemàtic** de cos signat per aprovar la rectificació de l'alumne (els UUID i els imports han de provenir del cas real; el tipus R l'ha de decidir el responsable fiscal, no el sistema):

```json
{
  "action": "approve_classification",
  "approval_request_id": "uc074-usoc-880-student-001",
  "uuid_factura": "UUID_FACTURA_ALUMNE",
  "correction": {
    "amount": "-75.00",
    "reason": "ANULACIO_TOTAL",
    "mode": "DIFERENCIES",
    "concept": "Baixa USOC · student",
    "detail": "Causa fiscal concreta validada",
    "reference": "USOC|CANCEL|HASH_SHA256_REQUEST_ID_32|ROLE:STUDENT|RECT"
  },
  "classification": {
    "decision": "RECTIFICATION",
    "source_uc": "UC-74",
    "reason_code": "BAIXA_SOLLICITADA",
    "policy_version": "VERSIO_POLITICA_APROVADA",
    "invoice_type": "R4",
    "rectification_mode": "DIFERENCIES"
  },
  "approval_evidence": {
    "legal_basis": "Fonament legal examinat i acreditat per la persona responsable",
    "business_facts": "Fets comprovats que justifiquen la correccio fiscal"
  }
}
```

**R4 és només un valor il·lustratiu**, no una conclusió fiscal que s'atribueixi a les baixes USOC. Cal repetir l'aprovació independentment per l'altra factura amb el seu UUID, import, circumstàncies i criteri R. El camp `reference` de la correcció ha de coincidir exactament amb la clau estable derivada de `request_id` que UC-013 calcula; si difereix, el fingerprint denega l'execució.

L'aprovació verifica que la font és una ALTA fiscal, que el tipus R és compatible amb l'abast declarat, que existeix una justificació legal i factual, i registra `FISCAL_CORRECTION_CLASSIFIED` amb: decisió del responsable fiscal, factura d'origen, actor/rol, `approval_request_id` funcional estable, fingerprint del contingut que es vol corregir i fingerprint de la factura/registre fiscal original. Una nova petició signada pot reutilitzar la mateixa clau funcional sense duplicar l'aprovació si les dades i l'actor són idèntics. El `FiscalCorrectionDecisionResolver` compara també la petjada de la font quan existeix; UC-013 **rebutja** decisions antigues sense aquesta evidència.

### Confirmació fiscal i custòdia

En executar la baixa, UC-013 valida les dues aprovacions **abans** d'emetre la primera R; cada pas després utilitza el comandament UC-005 de `preview` + `confirm(expected_fingerprint)`. El procés conserva `uc005_preview_fingerprint`, `uc74_decision_event_uuid`, `fiscal_invoice_type`, `fiscal_policy_version`, UUID de R i checkpoints abans/després de les crides que confirmen transaccions. Si un pas queda dubtós per timeout/crash, la petició queda retinguda per recuperació, no es repeteix automàticament.

### Proves i límits

S'han afegit `FiscalCorrectionApprovalServiceTest` (aprovar, recuperar mateixa petició funcional amb un transport signat nou, impedir reutilització de dades diferents, requerir justificació i permís, invalidar la font fiscal) al runner `sif/tests/run-uc005-tests.php`. La fixture E2E `UsocCancellationExecutionServiceTest` genera les **aprovacions reals** UC-074 abans de les dues R i comprova que els dos `RECTIFICATION_CONFIRM`, dos `RECTIFICATION_PREVIEW` i sis tasques documentals són creats a l'execució USOC.

**NO-GO explícit**: falta completar l'aplicació visual de l'aprovació fiscal a la intranet, perquè els proxys/cutover UC-001/UC-005 no estan tots acreditats a la ubicació canònica; no inventar cap formulari ni endpoint insegur. L'API USOC incorpora ara `cancellation_fiscal_proposal` (només lectura) que genera la correcció canònica dels dos pagadors abans de l'aprovació, però la seva representació a la UI segura continua pendent. Les proves no s'han executat a MySQL 8 ni AEAT TEST, els workflows no han ofert resultats verificables i no hi ha conciliació externa de devolucions bancàries. No s'ha habilitat cap feature flag ni s'ha desplegat res a `sif_dev`, `sif_test`, `sif_pre` o `factures`.


## 14. Segona auditoria de consistència: saga USOC, concurrency i font bancària (11/10)

### Nova seqüència: totes dues previews abans de la primera R

`validar actor i idempotència → preparar la proposta fiscal read-only UC-013 per a l'aprovador → registrar dues decisions humanes UC-074 amb causes i fingerprints independents → verificar les dues decisions i els seus snapshots fiscals → obtenir i verificar les dues previews UC-005 → preflight dels lots i del payload refund → reservar REQUESTED/claim → confirmar les R amb fingerprint (primer alumne, després entitat) → registrar REFUND+REFUND_EXIT de cada pagador per la pròpia factura → persistir els events i checkpoints → COMPLETED intern amb seguiment bancari pendent`.

Si falla la previsualització de la factura de l'entitat, **no** s'ha emès la de l'alumne: la prova `testInvalidEntityFiscalPreviewBlocksBothRectificationsAndRefunds` comprova que no hi ha R, refunds ni reserva `REQUESTED`. Una invalidació entre preview i confirm continua sent possible en concurrència, però provoca error i checkpoint de recuperació, mai replay fiscal cec.

### Approvacions concurrents UC-074

Al model base, `sif_audit_event.REQUEST_ID` **no és únic i tampoc no tenia un índex específic**. La migració additiva `2026_10_11_000001_index_uc074_approval_lookup.sql` afegeix l'índex no únic `(ACTION, REQUEST_ID, ID)` per fer eficient la consulta idempotent. El nou writer UC-074 fa servir `GET_LOCK('sif:uc074:<SHA-prefix>',5)` a MySQL, manté el lock fins al commit i l'allibera en `finally`; no admet la mateixa clau funcional per altra factura, actor o fingerprint diferent. Això evita una doble aprovació concurrent entre factures amb la mateixa clau en aquest writer; resta pendent test MySQL amb dues connexions simultànies i revisar qualsevol altre writer que insereixi `FISCAL_CORRECTION_CLASSIFIED` directament.

### Banc i prova econòmica real

`payment_transaction(REFUND).ESTAT=CONFIRMED` és un registre intern del SIF; no prova que el banc o TPV hagi liquidat la devolució. Quan qualsevol pagador té `economic_action=REFUND`, el resultat UC-013 inclou `requires_bank_reconciliation=true`, `bank_settlement_verified=false` i `requires_follow_up=true`. Els `operational_event` es marquen `COMPLETED_WITH_PENDING` i la inspecció read-only torna `requires_manual_reconciliation=true`, encara que no existeixi cap discrepància fiscal/ledger. Les conciliacions es mantindran pendents fins a tenir una font externa acreditada i un flux d'aprovació auditat. La inspecció verifica també `REVERSAL` dels lots i refund, titularitat `ID_INSC_DESTI`, moneda EUR i import de provenance `CONSUMES`.

### Superfícies i evidències

- `POST /api/usoc/manage.php`, `action=cancellation_fiscal_proposal`: retorna payload fiscal per estudiant/entitat **sense efectuar cap alta R, REFUND, reserva d'execució ni decisió UC-074**. Manté signatura HMAC i rol USOC.manage. `action=cancellation_recovery_inspection`: consulta read-only del ledger i fiscal, amb comprovació de propietat de l'actor.
- `POST /api/factures/rectify.php`, `action=approve_classification`: rol fiscal UC-074, `approval_request_id` estable, causa legal i fets verificats. `action=preview/confirm`: rol UC-005 amb feature gate separat. **Cap acció no és pública ni desplegada**.
- Control estructural textual fet contra els fitxers del HEAD (no execució de PHP): 20 de 20 invariants esperats presents. Aquesta dada **no** és PHP lint, prova de MySQL ni validació funcional.
- Queden pendents PHP lint del checkout complet, MySQL 8 real, tests de concurrència, AEAT test/validacions fiscals, panell intranet amb autenticació/CSRF i proves bancàries independents. GitHub Actions continua informant errors sense logs disponibles (404 BlobNotFound) en els jobs consultats. **NO-GO / no fusionar**.


## 15. Tancament d'invariants de la segona revisió

- **Dues factures independents:** si `plan.student.invoice_uuid = plan.entity.invoice_uuid`, la baixa i la proposta fiscal es deneguen amb conflicte abans de cap R. La BD de `usoc_financing_case` té índexs UNIQUE separats per columna, però això **no** exclou que les dues columnes de la mateixa fila continguin el mateix UUID. Test dedicat.
- **Índex d'aprovació UC-074:** migració additiva `2026_10_11_000001_index_uc074_approval_lookup.sql` sobre `sif_audit_event (ACTION, REQUEST_ID, ID)`. L'índex **no és UNIQUE**, perquè la taula d'auditoria és transversal a moltes accions. La concurrència del writer d'aprovacions es protegeix amb `GET_LOCK` + revisió del contingut sota transacció. L'índex té un test de `information_schema.STATISTICS`. Aplicar-lo només després de validar el pla en una BD MySQL de prova i abans d'activar la funció.
- **Verificació fiscal a la inspecció:** el diagnòstic no es limita al UUID UC-074, al tipus R i a la factura: ara reconstrueix la mateixa correcció des de `REQUEST_JSON`, resol la decisió UC-074 amb el `correction_fingerprint` i recalcula el `source_fingerprint` de la factura/ALTA. Una mutació posterior invalida `uc74_approval_source_verified` i emet advertiment. Test específic.
- **Devolució registrada ≠ liquidació bancària:** sempre `bank_settlement_verified=false` fins a evidència independent. Un `REFUND` obliga `requires_bank_reconciliation=true`, `requires_follow_up=true` i la inspecció retorna reconciliació pendent, sense emetre automàticament una altra sortida.

**Prova final pendent:** executar `php -l` als fitxers de la PR, `php sif/tests/run-uc005-tests.php`, `php sif/tests/run-tests.php` en BD `sif_test*` aïllada, revisar logs d'error, comprovar que la nova migració s'aplica i és estable i provar preview/confirm i AEAT test amb dos pagadors. Els scripts de test complets poden reinicialitzar `sif_test*`, mai no executar-los contra `sif_pre` o `factures`. El navegador/proxy de la intranet i el banc continuen pendents. **No-GO.**


## 16. Auditoria de regressió UC-013/005/006: bloquejos addicionals (11/10)

### Revisió pendent si l'original ja havia estat rectificada o anul·lada

`UsocLifecyclePlanService::actionForPayer` deixa `invoice_action/economic_action=REVIEW_REQUIRED` quan l'original consta `RECTIFIED` o `CANCELLED`. La primera versió d'UC-013 comprovava el total però **no** vetava explícitament aquests estats. La branca incorpora un veto dins `validateRequestAgainstPlan` tant per a l'execució com per a la proposta read-only: cap nova baixa amb `NO_FISCAL_EFFECT`/cap nova R/REFUND sense reconciliar la història. Test `testAlreadyRectifiedUsocPayerCannotBeCancelledAgainAsNoFiscalEffect`.

### Veto atòmic per rectificació externa entre preview i confirm

Hi havia una cursa funcional: es calculen les dues previews UC-005, després el registre final d'una altra operació pot rectificar la factura original. `RectificationCommandService::fingerprintSnapshot` no inclou `ESTAT_FACTURA` —permetre reintents idempotents és legítim en UC-005 general— i per tant la igualtat de petjada per si sola no és prova que USOC tingui encara l'original sense rectificar.

`UsocCancellationFiscalCommandBridge::confirm` afegeix explícitament `reject_previously_rectified_original=true`. Dins de `RectificationCommandService::confirm`, el callback de transacció, amb l'original bloquejat, llegeix **l'estat anterior a la pròpia rectificació** i rebutja `RECTIFIED/CANCELLED`. Tot el commit de la R nova queda en rollback. Les altres UC-005 sense aquest flag segueixen el seu contracte, però UC-013 no pot repetir una baixa sota una classificació anterior. Test `RectificationCommandServiceTest::testUsocConfirmRefusesAnotherRectificationOfAnAlreadyRectifiedOriginal`.

### Completitud dels moviments d'una devolució

`UsocCancellationRecoveryInspector` ara verifica que cada `REFUND` confirmat internament tingui assignacions `payment_allocation` que sumin **tot l'import** i totes pertanyin a la factura original correcta. També exigeix exactament un `REFUND_EXIT` en aquest cas USOC, amb import total igual al moviment REFUND, sense font diferent, moneda diferent ni reversió. El nou avis `REFUND_ALLOCATION_OR_EXIT_TOTAL_MISMATCH` detecta desviacions que els lots `CONSUMES` sols no detectarien. Test amb alteració controlada de `IMPORT_ASSIGNAT` en la base **aïllada**.

### Fallada del commit final de la saga

Si els dos pagadors ja tenen R/REFUND confirmats en operacions independents i falla el `persistPayerEvent` o `complete` de la transacció final, el servei fa rollback d'aquella transacció i intenta `markReviewRequired(..., FINAL_OPERATIONAL_COMMIT_FAILED)` amb els checkpoints complets dels dos pagadors i `bank_settlement_verified=false`. Si ni tan sols es pot persistir REVIEW_REQUIRED (per exemple, desconnexió de BD), els checkpoints originals del `claim` continuen protegint contra replay, i l'operació exigeix inspecció manual. **Pendent** test amb fallada injectada en la transacció de finalització i doble connexió MySQL real.

### Prova de bloqueig de dues sessions UC-074

`FiscalCorrectionApprovalServiceTest::testConcurrentApprovalKeyFailsClosedWhileHeldByAnotherMysqlSession` obre dues connexions `TestDatabase::connect` sobre la mateixa BD test, manté `GET_LOCK` en la primera i comprova que la segona no aprova ni insereix un esdeveniment fins a alliberar-lo. Aquesta prova requereix el servidor MySQL local per executar-se i pot trigar fins a 5 segons pel timeout deliberat de lock. **No és un PASS fins executar-la.**

### Límits restants

Aquestes mesures no resolen encara tot el catàleg fiscal ni l'automatització bancària: R1/R3/R4 per causa documentada i variants substitutives S han de passar la política UC-074/UC-005; les devolucions requereixen prova externa del banc. Un estat de `COMPLETED` intern **mai** acredita per si mateix liquidació bancària. Pendent UI/proxy fiscal de la intranet, migracions controlades en `sif_dev`/`sif_test`, PHP lint, MySQL tests, AEAT TEST i consolidació de la PR base #545 contra `main`. **NO-GO per desplegament o fusió.**


## 17. Auditoria de permisos econòmics i coherència de les decisions (11/10)

### Separació obligatòria entre gestió, emissió fiscal i registre de devolucions

L'endpoint signat `/api/usoc/manage.php` ja exigia `SIF_USOC_MANAGE_ROLES` per a les operacions USOC, i `SIF_RECTIFICATION_WRITE_ROLES` per a les rectificatives UC-005, però **no** disposava de permisos independents per executar una baixa i registrar un REFUND. Això feia que un rol general de gestió, sense atribucions econòmiques expressament concedides, pogués arribar a executar una baixa sense R però amb sortida REFUND al SIF.

Ara `UsocCancellationExecutionScopeGuard` valida abans de construir els serveis de pagament:

| Acció | Feature flag, desactivat per defecte | Rols independents requerits |
|---|---|---|
| `execute_cancellation` | `SIF_USOC_CANCELLATION_EXECUTION_ENABLED=1` | `SIF_USOC_MANAGE_ROLES` **i** `SIF_USOC_CANCELLATION_WRITE_ROLES` |
| Qualsevol `economic_action=REFUND` dins la baixa | `SIF_USOC_REFUND_REGISTRATION_ENABLED=1` | Els anteriors **i** `SIF_USOC_REFUND_WRITE_ROLES` |
| Qualsevol `fiscal_action=RECTIFY` dins la baixa | `SIF_UC005_RECTIFICATION_ENABLED=1` | Els anteriors **i** `SIF_RECTIFICATION_WRITE_ROLES`, a més de la decisió UC-074 independent |
| `cancellation_fiscal_proposal` de només lectura | No necessita els flags d'execució/REFUND | `SIF_USOC_MANAGE_ROLES` |

Un sol usuari pot posseir diverses funcions només si la política interna ho permet i els rols estan assignats explícitament. No activar aquests interruptors fins verificar l'assignació de rols, la UI, l'autenticació/CSRF, el preflight d'origen i les regressions a MySQL/AEAT. Els valors no es configuren en codi de producció ni al client.

**Proves:** `sif/tests/Unit/UsocCancellationExecutionScopeGuardTest.php` comprova que USOC.manage no autoritza per si sol l'execució, que cancel·lació i REFUND tenen interruptors i rols diferents i que un payload econòmic malformat falla abans de l'execució. Runner independent de BD: `php sif/tests/run-uc013-permissions-no-db.php`. Les proves full-suite `sif/tests/run-tests.php` també detecten la classe per glob. **No s'ha executat el runner al HEAD en un checkout PHP complet.**

### Autorització vs imports executats

L'inspector de recuperació també compara la rectificativa real contra la factura original i l'import fiscal signat de la decisió, i el moviment `REFUND` contra el `refund_amount` de la mateixa decisió emmagatzemada. Una traça d'imports internament coherents **no** prova que l'import estigués autoritzat. Si apareixen R o REFUND per un pagador que havia declarat `NO_FISCAL_EFFECT`, `DEFER_FISCAL`, `NO_REFUND` o `DEFER_REFUND`, s'emet `UNEXPECTED_RECTIFICATION_FOR_DECISION` o `UNEXPECTED_REFUND_FOR_DECISION` i la inspecció exigeix conciliació manual. Els codis nous són `RECTIFICATION_SOURCE_OR_AMOUNT_MISMATCH` i `REFUND_AMOUNT_DIFFERS_FROM_APPROVED_DECISION`. Regressions afegides al test d'integració UC-013, **pendents de MySQL**.

### Runner UC-013 sense base de dades, reparat

`sif/tests/run-uc013-usoc-s-mode-no-db.php` havia quedat desfasat en exigir el normalitzador un `uc74_decision_event_uuid` i una `fiscal_reason` en cada `RECTIFY`. S'han restaurat aquests camps a les fixtures positives i s'han afegit casos negatius per manca de justificació, aprovació absent o UUID incorrecte. Això evita falsos errors del runner pur abans de comprovar la semàntica de les rectificacions per diferències I i el bloqueig S. No afirmar PASS fins a executar-lo.

**NO-GO global:** no habilitar cancel·lacions ni registres de devolucions ni fusionar #608 fins a proves reals en `sif_test`, comprovació del contracte AEAT i prova d'origen i liquidació bancària. #545 i #557 estan tancades sense fusió pròpia, amb aportacions traslladades a `main` i #608 respectivament. L'execució sota preproducció és posterior a aquesta qualificació, no la substitueix.


## 18. Auditoria d'integritat: origen de cada R, tipus de moviment i assignacions REFUND

L'esquema base de `factura_rectificacio` defineix `UNIQUE(UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA)`, no `UNIQUE(UUID_FACTURA_RECTIFICATIVA)`. Per tant, una R amb dos orígens diferents és físicament representable a MySQL. **UC-013 requereix exactament un origen fiscal per cada factura dels dos pagadors**. L'inspector usa ara comptatges i origen determinista; no es basa en un `LEFT JOIN` que triï arbitràriament la primera fila. Si `SOURCE_LINK_COUNT != 1`, origen diferent, sèrie diferent de `R` o import fiscal diferent del delta autoritzat, mostra `RECTIFICATION_SOURCE_OR_AMOUNT_MISMATCH` i bloqueja el diagnòstic net.

Per al pagament de sortida `REFUND`, l'inspector exigeix `payment_transaction.TIPUS_MOVIMENT=REFUND` i `ESTAT=CONFIRMED` (estat **intern**), `payment_allocation.TIPUS_ASSIGNACIO=INVOICE_REFUND` íntegrament atribuït a la factura exacta i un únic `REFUND_EXIT` amb import igual al moviment. Si la clau idempotent del REFUND correspon a un tipus de pagament diferent, l'advertiment és `PAYMENT_MOVEMENT_IS_NOT_REFUND`. Si falla el tipus d'assignació, import o quantitat de sortides, `REFUND_ALLOCATION_OR_EXIT_TOTAL_MISMATCH`. Els imports també han de correspondre a la decisió USOC emmagatzemada, no només quadrar entre taules.

**Regressions afegides però pendents d'execució MySQL:**
- `testInspectorRejectsMultipleOriginalInvoiceLinksForOneUsocRectification`: segon origen fiscal afegit només a la base test aïllada; inspector ha de fallar, encara que un enllaç correcte continuï existint.
- `testInspectorRejectsWrongPaymentAllocationType`: corrupció controlada de `TIPUS_ASSIGNACIO` a `INVOICE_PAYMENT` en un REFUND; no es pot considerar correcte.
- `testInspectorDetectsRectifyingInvoiceWithWrongDeltaAmount`, `testInspectorDetectsRefundDifferingFromRecordedDecision`, `testInspectorFlagsUnexpectedMoneyAndFiscalSideEffects`: origen/import/tipus del moviment versus petició guardada.

Els registres de banc/TPV independents continuen sense consultar-se: `bank_settlement_verified=false` i `requires_bank_reconciliation=true` per a tots els REFUND que aquesta operació registra, malgrat qualsevol PASS intern. **DRAFT NO-GO.**


## 19. Auditories monetàries i ALTA de rectificatives (11/10/2026)

### Precisió decimal exacta; sense conversió flotant

**Defecte detectat:** `UsocCancellationExecutionService::money/signedMoney` i `ManualRefundPayloadBuilder::amount` acceptaven `is_numeric` i feien `(float)` seguit de `number_format(..., 2)`. Per tant un valor `10.005` podia alterar-se silenciosament en el punt de normalització abans d'emetre efectes fiscals/econòmics o calcular fingerprints. Això s'ha substituït per un contracte estricte `DECIMAL(12,2)`: màxim deu dígits enters i dos decimals, valors exactes en forma de **string** (o enter PHP). Exponents, `float` JSON, decimals amb tres xifres, valors negatius de devolució, zero fiscal i overflow són denegats amb 422. `"10.5"` es normalitza a `"10.50"` sense cap arrodoniment.

**Identitat del titular/inscripció:** el builder de refund abans acceptava `source_enrollment_id="10.5"` i l'assignava a `10` amb `(int)`. L'API `/api/usoc/manage.php` feia el mateix amb `ID_INSC` i `IDPAG`. Ara tots aquests identificadors exigeixen enters positius exactes representables en PHP, sense decimals, notació científica ni truncament. Els ID d'inscripció no s'infereixen a partir d'import ni d'assignacions compartides.

- `sif/tests/run-uc013-usoc-s-mode-no-db.php`: regressions sobre precisió decimal, overflow, floats i imports negatius; conserva tests de mode I/S i evidència UC-074.
- `sif/tests/Unit/ManualRefundPayloadBuilderTest.php`: noves proves d'import manual UC-006 sense arrodoniment i `source_enrollment_id` enter exacte.
- `sif/tests/run-uc006-refund-money-no-db.php`: runner pur d'aquests tests sense DB ni side-effects fiscals, creat per executar-lo localment en PHP.

**No s'ha executat cap runner al checkout del HEAD.** Les implementacions i els tests s'han incorporat a la branca i queden pendents de `php -l`, les proves pures i les integracions sobre `sif_test` aïllada.

### Registre fiscal ALTA independent de la factura R

L'inspector `UsocCancellationRecoveryInspector` no es limita a trobar la factura R i el seu enllaç `factura_rectificacio`: consulta el `factura_registres` més recent de la R i comprova `TIPUS_REGISTRE=ALTA`, el format del hash `HASH_FACT` i la presència de `PAYLOAD_JSON.aeat.type=RegistroAlta` i `record`. Un registre invàlid produeix `RECTIFICATION_FISCAL_ALTA_MISSING_OR_INVALID`; el resultat inclou `fiscal_alta_record_verified` i l'`ESTAT_AEAT` intern. **Important:** això no demostra la recepció ni acceptació AEAT; l'estat fiscal extern s'ha de verificar amb evidència del registre de resposta i la cua real.

### Moneda del moviment de devolució

A més dels lots `EXTERNAL_ALLOCATION` en EUR, l'inspector ara comprova que el propi `REFUND_EXIT.CURRENCY=EUR`; si no, adverteix `REFUND_EXIT_WRONG_ORIGIN` i `REFUND_PROVENANCE_INCOMPLETE_OR_WRONG_OWNER`. Hi ha test amb alteració sintètica d'una sortida a USD. Les proves d'origen/suma de lots no substitueixen la conciliació de banca externa.

**Bloqueig:** sense tests MySQL, prova AEAT TEST, confirmació fiscal per causa i prova bancària independent, continua el NO-GO de #608. No activar flags, ni migrar PRE/PROD, ni fusionar.


## 20. Tancament de superfícies econòmiques UC-006/013 (11/10, segona revisió)

### Builder manual de REFUND: coherència del contracte MySQL

La definició real de `payment_transaction.IDEMPOTENCY_KEY` i `PaymentPayloadValidator` imposa **120 caràcters**. `ManualRefundPayloadBuilder` acceptava 160: s'ha corregit el límit a 120 per detectar l'error abans de començar cap inserció. El mateix builder permetia sobrescriure `allocation_type` amb qualsevol cadena, malgrat crear sempre `movement_type=REFUND`. Ara exigeix i normalitza `INVOICE_REFUND` (mai `INVOICE_PAYMENT` ni tipus de crèdit). El camp `source_enrollment_id`, si es proporciona explícitament, no pot ser buit o nul per esquivar inadvertidament la traça dels fons.

Aquestes validacions s'han incorporat a `ManualRefundPayloadBuilderTest` amb `testCannotOverrideFiscalRefundAllocationType`, `testRefundKeyCannotExceedPaymentTransactionColumn` i `testExplicitEmptyEnrollmentIdDoesNotBypassFundLedger`.

### Proveniència dels diners: límit global de consum i cobrament original

L'inspector read-only comprovava la suma de les arestes `CONSUMES` de cada sortida REFUND, però una corrupció posterior de l'import d'un lot original podia mantenir aquesta suma local aparentment correcta. Ara `refundProvenance()` verifica també, **per a cada font consumida**, que:

1. `source.MOVEMENT_TYPE = EXTERNAL_ALLOCATION` i `UUID_FACTURA`, inscripció i moneda EUR corresponen a aquell pagador;
2. `source.UUID_PAYMENT` referencia un pagament original `CHARGE` amb estat **intern** `CONFIRMED`, no una compensació de crèdit, ni un REFUND ni un pagament pendent;
3. el total de les arestes actives `CONSUMES` d'aquella font **no supera `source.IMPORT`**, excloent només els consumidors realment revertits.

S'han escrit proves per a un lot reduït a 74€ després d'un REFUND de 75€ i per a un cobrament d'origen degradat artificialment a `PENDING`; ambdós han de produir `REFUND_PROVENANCE_INCOMPLETE_OR_WRONG_OWNER` i `fund_origin_provenance_verified=false`.

### Precisió en la reconciliació de lots

`EnrollmentCancellationFundReconciliationService::money()` ja no converteix `IMPORT_ASSIGNAT` de MySQL a `float` i posteriorment a `number_format`: normalitza strings decimals conservant directament els cèntims i rebutja precisió superior a dos decimals. La nova suite `EnrollmentCancellationFundReconciliationMoneyTest` es pot executar sense BD juntament amb `ManualRefundPayloadBuilderTest` a `php sif/tests/run-uc006-refund-money-no-db.php`.

### Límits de la validació

Les verificacions del pagament `CHARGE.CONFIRMED` i del REFUND continuen sent **internes al SIF**; sense informació independent de banca/Redsys no es pot certificar liquidació real ni devolució efectiva de diners. Les noves proves de concurrència i integració necessiten MySQL 8 aïllat, i els runners purs necessiten un checkout PHP complet. **NO-GO per fusió, AEAT real, migracions PRE/PROD i desplegament.**


## 21. Tancament de les vies públiques/auditades de REFUND sense procedència (11/10, 17:xx)

**Vies de bypass realment identificades:**

1. `sif/public/api/payments/register.php` era un endpoint HMAC signat d'UC-002 amb rol genèric de pagaments, però acceptava `movement_type=REFUND` passant directament per `PaymentService`. No s'invocava `ManualRefundService` ni `EnrollmentFundMovementRepository`, de manera que podia registrar `payment_transaction(REFUND)` sense `REFUND_EXIT` ni arestes `CONSUMES`. Ara aquesta via **rebutja REFUND amb 403**; `CHARGE` i `COMPENSATION` no canvien per aquesta regla. No s'ha creat cap bypass nou ni activat una API pública de devolucions. Una API futura UC-006 exigirà rol econòmic propi i aprovació, procedència d'inscripció, prova de titular, idempotència, auditoria i conciliació.
2. `sif/scripts/process-manual-refund.php` i `preview-manual-refund.php` prenien imports CLI via `(float)` i `number_format` abans d'invocar el validador exacte. Ara retornen el text literal de l'import i deleguen la validació `DECIMAL(12,2)` al builder, que rebutja decimals de tres xifres, exponents i valors fora d'interval. Els dos scripts **exigeixen `--source-enrollment-id`**, abans d'obrir la connexió fiscal, perquè cap processament CLI oficial pugui sortir pel ramal sense `REFUND_EXIT`.
3. `ManualRefundActionService` permetia un pagament auditat `LINK_REFUND` sense inscripció d'origen. Ara rebutja qualsevol petició sense camp d'origen abans del writer, **dins** del `PaymentActionGateway`. El gateway escriu `REQUESTED` i `FAILED`; el pagament i el moviment de fons no es creen. Els aliases existents `source_enrollment_id`, `id_insc_origin`, `id_insc_origen` passen a la validació estricta del builder.

**Regressions:**

- `ManualRefundActionServiceTest::testAuditedRefundRejectsMissingSourceWithFailedAuditAndNoEconomicSideEffects` comprova els dos esdeveniments d'auditoria i zero `REFUND`/`REFUND_EXIT`.
- `Uc002PaymentApiBoundaryTest::testGenericPaymentApiCannotBypassUc006RefundProvenance` verifica la barrera de l'API abans de construir el servei general.
- `ManualRefundPreproductionScriptTest` i `ManualRefundPreviewScriptTest` comproven els flags CLI i que no s'arrodoneix a `float`.
- El runner sense BD `sif/tests/run-uc006-refund-money-no-db.php` inclou les proves estátiques dels tres scripts/API, així com els tests monetaris del builder i de la reconciliació.

**Límit pendent explícit:** `ManualRefundService` continua essent un servei de baix nivell amb ramal antic sense `source_enrollment_id`, perquè alguns tests i possibles callers històrics no disposen de fons d'inscripció. Les **vies conegudes de processament CLI, API genèrica i accions auditades** ja no poden usar-lo per crear un refund unscoped. Abans de qualificar que qualsevol possible caller futur també compleix el contracte, cal inventari complet de callers i un guard transversal del servei amb una política explícita per a factures sense inscripció (no inventar propietari de diners en factures compartides). No executar/fusionar fins a proves i aprovar la política.

**NO-GO:** cap script s'ha executat contra la BD real; no hi ha evidència de liquidació bancària ni acceptació AEAT. No activar funcions de devolucions en producció fins a prova MySQL/AEAT i autorització formal.


## 22. Port net a main (PR #608)

L'11/10/2026 els **38 fitxers** modificats a #557 s'han portat amb patch de contingut a la branca `sync/uc013-uc006-main-2026-10-11` creada directament de `main`. El runner UC-005 ha preservat els tests recents de PDF/QR del `main` i incorpora `FiscalCorrectionApprovalServiceTest`. #545 tenia els seus 3 blobs idèntics a `main`; es va tancar sense merge explícit. #557 es va tancar com a substituïda per #608, conservant historial. La PR #608 es pot fusionar des del punt de vista dels conflictes Git, però els workflows no estan verds: **cap PASS runtime verificat ni autorització de desplegament**.
