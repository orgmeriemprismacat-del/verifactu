# Auditoria UC-016A / UC-016B — reconciliació 2026-10-08

**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Branca:** `feat/uc-016ab-postissue-2026-10-07`  
**PR apilada:** #234 sobre PR #210  
**Estat:** SIF preview/plan + coordinadors implementats a branca; confirm remot deliberadament desactivat.

## 1. Resultat de la reconciliació

La branca implementa la part SIF necessària per tractar canvis de participants després d'emetre una factura de grup sense editar la factura original:

- preview immutable amb fingerprint;
- decisió explícita de repricing;
- decisió fiscal explícita;
- journal durable de saga;
- steps idempotents;
- factura suplementària per UC-016A quan aquesta via ha estat aprovada;
- rectificativa, refund, saldo i no-retornable per UC-016B;
- API interna signada només de preview/plan;
- preflight que manté `mutation_confirm_ready=false`.

## 2. Evidència del llegat — alta de grup

El flux original de grup viu a `codi-drive/web-actual/DescompteGrup.php`.

`DescompteGrup::enviarDades()`:

1. calcula el tram segons `count(dadesGrup)`;
2. consulta `descomptes_grup`;
3. determina `preuDescompte`;
4. crea un `IDPAG` comú;
5. insereix cada participant a `inscripcions`;
6. grava el mateix `IDPAG` a tots;
7. grava `TIPUS_INSC='G'`;
8. grava `A_PAGAR=preuDescompte`.

Per tant, **afegir un participant després d'emetre no és només afegir una línia fiscal**. La nova inscripció ha de quedar vinculada acadèmicament al mateix grup i la política de `descomptes_grup` ha de decidir si el nou nombre de participants modifica només el nou participant o també obliga a corregir els imports dels existents.

No s'ha localitzat una funció llegada específica equivalent a `aplicaAltaAcademicaSif()`. En conseqüència, no s'ha implementat cap `UPDATE inscripcions` especulatiu.

## 3. Evidència del llegat — baixa acadèmica

Existeix una operació separada i adequada:

`Intranet::aplicaBaixaAcademicaSif(idInsc, motiu, skipLegacyMutation)`.

Aquesta funció:

- llegeix l'estat de la inscripció;
- aplica una sola vegada la baixa local;
- revoca Moodle nou/antic quan correspon;
- tracta cursos perennes;
- retorna estat acadèmic i de Moodle;
- no crea factures;
- no decideix imports;
- no registra refunds;
- no envia correus dins aquesta fase.

El flux `confirmacioBaixaSif_DonarBaixa.php` ja aplica el patró correcte: primer exigeix que la fase econòmica/fiscal del SIF estigui resolta i només després executa la baixa acadèmica.

Això és el model que s'ha de reutilitzar per UC-016B en la integració d'intranet.

## 4. UC-016A — implementat a branca

### Preview

`GroupParticipantAdditionPreviewService`:

- exigeix factura;
- exigeix `ID_INSC`, `IDPAG`, concepte i imports;
- comprova `base - descompte = total`;
- comprova una sola relació GRUP;
- comprova que `IDPAG` coincideix;
- evita participant ja inclòs;
- calcula participants abans/després;
- no modifica la factura original;
- marca repricing i classificació fiscal com a obligatoris.

### Plan

`GroupParticipantAdditionDecisionService` obliga a seleccionar:

- `KEEP_EXISTING_MEMBER_PRICES` o política equivalent admesa;
- acció fiscal explícita;
- review quan el cas no és determinista.

No crea cap cobrament.

### Confirm coordinator

`GroupParticipantAdditionCoordinator`:

- exigeix actor/correlació/idempotència;
- revalida fingerprint;
- persisteix una execució durable;
- executa cada step una sola vegada;
- pot emetre una factura suplementària;
- no crea `CHARGE` fictici;
- pot quedar `WAITING_EXTERNAL`.

### Factura suplementària

`GroupParticipantSupplementalInvoiceService`:

- conserva la factura original;
- comprova que el participant no hi sigui;
- reutilitza el perfil fiscal homogeni de l'original només quan és determinista;
- emet una factura nova només per la nova inscripció;
- la deixa `PENDING`;
- no crea payment.

## 5. UC-016B — implementat a branca

### Preview

`GroupParticipantRemovalPreviewService` separa:

- import facturat;
- fons atribuïts;
- pendent;
- sobre-atribució;
- màxim retornable abans de política;
- participants abans/després;
- moviments del ledger de la factura.

### Plan

`GroupParticipantRemovalDecisionService` exigeix:

- política de repricing;
- acció fiscal;
- import de rectificació;
- import de refund;
- import a saldo;
- import no retornable;
- titular del saldo;
- referència/data de refund;
- motiu explícit per a qualsevol `NON_RETURN_EXIT`.

La suma refund + credit + non-return no pot superar els fons atribuïts.

### Confirm coordinator

`GroupParticipantRemovalCoordinator` té journal durable i replay per step.

La branca actual utilitza les primitives econòmiques vigents del `main`:

- `ManualRefundService` + `REFUND_EXIT`;
- `CreditBalanceService` + `CREDIT_CREATE`;
- `EnrollmentFundMovementRepository::insertOrReuseNonReturnExit()`.

No reutilitza l'antic reversal genèric de la PR #147 per aquests efectes.

`NON_RETURN_EXIT` conserva també `UUID_FACTURA` perquè un preview posterior mantingui l'abast exacte de la factura.

## 6. API exposada

`sif/public/api/groups/participants.php` admet només:

- `preview_add`;
- `plan_add`;
- `preview_remove`;
- `plan_remove`.

Autenticació:

- Internal API signada;
- roles específics preview/manage;
- fail-closed si els roles no estan configurats.

**No existeix acció remota `confirm` en aquesta PR.**

## 7. Preflight

`sif/scripts/preflight-group-participant-change.php` comprova:

- entorn no producció;
- key/secret Internal API;
- signed path;
- roles preview;
- roles manage;
- connectivitat SIF;
- `factura`;
- `factura_linia`;
- `fact_rels`;
- `enrollment_fund_movement`;
- journal d'execucions;
- journal de steps;
- requests Internal API.

Retorna deliberadament:

`mutation_confirm_ready=false`

fins acreditar la integració acadèmica productiva.

## 8. Proves definides

### UC-016A

`GroupParticipantAdditionCoordinatorTest` cobreix:

- alta acadèmica una sola vegada;
- `WAITING_EXTERNAL` sense executor fiscal;
- factura suplementària quan l'executor existeix;
- cap payment fictici;
- replay sense segona alta ni segona factura.

### UC-016B

`GroupParticipantRemovalCoordinatorTest` cobreix:

- factura original + ledger individual;
- rectificativa;
- refund;
- credit;
- non-return;
- saldo de fons final 0;
- preview posterior amb 0 atribuït;
- replay sense duplicats;
- cas parcial que queda `WAITING_EXTERNAL`.

## 9. CI

La PR #234 és `mergeable=true`.

Els workflows GitHub Actions consultats fallen abans de publicar passos:

- `SIF PHP MySQL tests`: `steps=null`;
- `SIF checks`: `steps=null`;
- `UC-005 rectification checks`: `steps=null`.

Això no acredita que la suite passi, però tampoc aporta cap error PHP atribuïble a aquesta branca.

**Classificació:** `TESTS_DEFINED / RUNNER_NOT_EVIDENCED`.

## 10. Bloquejos reals que queden

### UC-016A

1. Implementar una operació acadèmica productiva d'alta/vinculació de la nova inscripció al grup.
2. Validar que la inscripció candidata existeix realment al llegat i pertany a l'edició correcta.
3. Validar places/aforament.
4. Resoldre `descomptes_grup` amb política versionada.
5. Bloquejar/conciliar qualsevol pagament individual en curs del participant nou.
6. Integrar UI intranet.
7. Només llavors habilitar `confirm`.

### UC-016B

1. Integrar el coordinator amb el patró acadèmic ja existent `aplicaBaixaAcademicaSif()`.
2. Fer que l'intranet reporti el resultat acadèmic a l'expedient UC-016B.
3. Integrar UI.
4. Gestionar comunicacions post-commit.
5. Validar política de repricing dels participants restants.
6. Només llavors habilitar `confirm`.

## 11. Dictamen

- **UC-016 base:** PR #210 — implementació de branca, runtime pendent.
- **UC-016A SIF:** implementació avançada; confirm productiu bloquejat per alta acadèmica i política de tram.
- **UC-016B SIF:** implementació avançada; confirm productiu bloquejat per integració amb la fase acadèmica d'intranet.
- **Producció:** NO-GO.


## 12. Reconciliació posterior — pont canònic i procedència de fons

Després de la primera versió d'aquesta auditoria s'ha afegit
`GroupParticipantRemovalCanonicalBridge`.

Aquest servei tradueix la decisió UC-016B al mateix contracte que valida
`EnrollmentCancellationDecisionValidator`, de manera que la baixa de grup
reutilitza UC-027/072 en lloc de mantenir un segon motor productiu de
refund/saldo/no-retorn.

### Regles de handoff

- `RECTIFY_PARTICIPANT_ONLY` només es converteix en
  `RECTIFICATION_COMPLETED` quan existeix l'UUID de la rectificativa.
- `NO_RECTIFICATION_APPROVED` només es converteix en
  `NO_FISCAL_EFFECT` amb evidència UC-74.
- Sense evidència fiscal, el handoff queda `PENDING`.
- `REPRICE_REMAINING_SEPARATELY` bloqueja el handoff fins classificar la
  correcció dels membres restants.
- `plan_remove` retorna `canonical_cancellation` només quan el pla és
  executable.

### Procedència ambigua del ledger

S'ha detectat que `INTERNAL_TRANSFER` no conserva sempre procedència de
factura suficient per atribuir amb certesa el saldo restant a una factura de
grup concreta.

Per tant `GroupParticipantRemovalPreviewService` marca
`fund_scope_ambiguous=true` i el plan retorna
`FUND_SCOPE_RECONCILIATION_REQUIRED` quan hi ha aquesta situació.

No s'intenta “arreglar” la precisió amb una consulta SQL que pugui consumir
fons d'una factura diferent.

### Límit acadèmic corregit

El repositori versiona el punt de crida i també la implementació actual de
`Intranet::aplicaBaixaAcademicaSif()`. El connector `fetch_file` havia
retornat contingut buit perquè el fitxer és gran; la lectura directa del recurs
GitHub i els commits 86928554/d2cb3d5 confirmen el mètode.

La fase acadèmica queda classificada:

`IMPLEMENTED / CODE_AUDITED / RUNTIME_EVIDENCE_PENDING`.

El mètode separa la mutació local dels efectes econòmics/fiscals, revoca Moodle
nou/antic, admet reintent amb `skipLegacyMutation` i transforma fallades
Moodle en `REVIEW_REQUIRED`.

### Proves noves

- `GroupParticipantRemovalCanonicalBridgeTest`;
- prova de contracte amb `EnrollmentCancellationDecisionValidator`;
- `GroupParticipantRemovalDecisionServiceTest`;
- bloqueig de handoff amb procedència ambigua.

## 13. Estat revisat

- **UC-016A:** `PREVIEW_PLAN_IMPLEMENTED / CONFIRM_PRODUCTIVE_BLOCKED`.
- **UC-016B:** `PREVIEW_PLAN_CANONICAL_HANDOFF_IMPLEMENTED / ACADEMIC_CODE_AUDITED / UI_E2E_PENDING`.
- **Producció:** `NO-GO`.


### Reconciliació de seguretat — DIRECT_COORDINATOR_NON_EXECUTOR

El `GroupParticipantRemovalCoordinator` ja no injecta ni pot invocar serveis
de rectificació, refund, saldo, ledger exit o mutació acadèmica.

La seva única responsabilitat és:

1. revalidar fingerprint i decisió;
2. congelar el pla al journal idempotent;
3. exigir `execution_mode=CANONICAL_CANCELLATION`;
4. deixar l'execució en `WAITING_EXTERNAL / CANONICAL_CANCELLATION`.

Els efectes productius passen exclusivament per UC-027/072. Això elimina un
camí alternatiu que podria haver executat la baixa acadèmica abans d'acabar la
fase econòmica/fiscal.

`DIRECT_COORDINATOR_NON_EXECUTOR`
