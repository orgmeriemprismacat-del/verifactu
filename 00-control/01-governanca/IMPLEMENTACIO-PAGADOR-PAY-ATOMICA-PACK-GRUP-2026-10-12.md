> **Estat actual, 12/10/2026:** La PR [#788](https://github.com/orgmeriemprismacat-del/verifactu/pull/788) està **fusionada a main** (commit `2def54496d0f3df4559fb358394e2e81146a9461`). Les mencions més avall a "branca", "draft" o "pendent d'integrar" descriuen l'estat de preparació original i no l'estat de GitHub després del merge. **NO-GO de desplegament i d'activació:** proves PHP/MySQL/Redsys/FTP no acreditades, compartit limitat a DEV/TEST sota opt-in i flags OFF. La PR alternativa #782 està tancada com a substituïda; l'excepció de `commercial_operation_party.PAYER` es documenta a [#808](https://github.com/orgmeriemprismacat-del/verifactu/issues/808), i PACK multi-destinatari a [#778](https://github.com/orgmeriemprismacat-del/verifactu/issues/778). Seguiment de proves i activació a [#679](https://github.com/orgmeriemprismacat-del/verifactu/issues/679).

# PACK/GRUP — pagador de PAY vinculat al rebut atòmic (candidata)

**12/10/2026.** Decisions aplicades: DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01, DEC-PAY-BILLING-CONFIRM-2026-10-12-01, DEC-INT-PACK-GRUP-2026-10-12-01. Referències #679, #701, #713, #756, #778 i PR PACK #782.

**Estat:** codi en branca, sense activar flags ni fer desplegaments. **NO-GO PRE/PROD.** Aquesta nota no crea cap decisió funcional addicional i no certifica proves MySQL/AEAT/PDF/QR.

## Font, identitats i frontera de confiança

El checkout PAY confirma **pagador** (`name`, `document`, `source=PAY_CHECKOUT_DECLARED`) i **destinatari fiscal** (`confirmed_billing`) separadament, abans de crear Redsys. La crida PAY→SIF ha d'estar autenticada i el SIF valida i congela les dades a `redsys_payment_intent.SNAPSHOT_JSON`.

A la liquidació, `SharedReceiptWorkerBridge` utilitza el **destinatari congelat** en comptes del receptor provisional reconstruït del legacy. `SharedReceiptCheckoutPayerResolver` rellegeix l'intent `FOR UPDATE` dins de la transacció CHARGE/F1/assignacions/lots. Vincula DS_ORDER, UUID_OPERATION, IDPAG, tipus PACK/GRUP, import exacte, confirmació, abast ordenat d'inscripcions i identitat declarada.

La procedència queda marcada `PAY_CHECKOUT_DECLARED|SHA256:<hash>`, amb referència pseudonimitzada al document i amb una atribució operativa al mateix pagador del rebut. **No és una comprovació de titularitat del compte bancari.** No es creen files `PROVIDER_VERIFIED`, `ACCOUNTING_APPROVED` ni una aprovació manual fictícia. Si hi ha dubte real sobre un tercer titular o un canvi de pagador no autoritzat, continua aplicant REVIEW/conciliació; no reinterpretar `DIRECT` com una certificació bancària.

L'ordre de repartiment continua sent el **numèric d'inscripció** definit en els planificadors SIF: el resolver no accepta repartiments ni ordres del navegador. Un rebut continua donant un CHARGE, N assignacions i lots, factura nova només si hi ha import descobert i replays immutables.

## Compatibilitat i límits

- **GRUP:** ja existeix a main la confirmació PAY/SIF i el `declared_payer` congelat (#756). Es consumeix quan la intenció està completa. La confirmació no canvia automàticament el responsable operatiu `respGrups`.
- **PACK:** aquesta candidata reconcilia els 22 fitxers inicials de #782 (confirmació PAY, política SIF, token, sessió, flags OFF i manifest) amb #788. Continua sense GO: no s'han validat els casos fraccionats/multidestinatari de #778 ni el funcionament al servidor. Els pagadors declarats han de quedar immutables dins de la intenció.
- **Legacy sense confirmació PAY:** es conserva `SharedReceiptVerifiedOwnerResolver` i el requisit preexistent d'evidència autoritzada. Una confirmació **parcial** és conflicte, mai fallback.
- Identitats amb document de tipus PERSON/ENTITY ambigu o estranger: REVIEW fins que el contracte PAY capture explícitament el tipus amb validació. No deduir una escola d'un NIF desconegut.
- La comparació de destinatari fiscal amb la part comercial i la cobertura de diversos destinataris poden fallar tancades en alguns casos; #778 i #679 segueixen obertes. Les factures prèvies no s'han de reemetre.
- El runtime atòmic segueix limitat per `SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1` i `SIF_ENV=DEV/TEST`, només en BD `sif_dev/sif_test*`. Flags OFF per defecte, i sempre NO-GO PRE/PROD.

## Proves

Afegit test pur `SharedReceiptCheckoutPayerResolverTest` al runner `php sif/tests/run-shared-receipt-distribution-pure.php`, amb pagador individual/entitat, PACK parcial, import/abast alterats, matrícula aliena, document ambigu i evidència reproduïble.

**Pendents abans de GO:** executar PHP lint i runner; MySQL8 amb 2 sessions/concurrència, avaluar integritat de `shared_receipt_fund_ownership` sobre COMMIT/rollback/retry; E2E WEB→PAY→SIF→Redsys→worker per GRUP i PACK (després #782), factures ja emeses, 60+20/80, mixt 30+20, descomptes, canvi pagador escola, replays, REVIEWS, outbox i PDF/QR/AEAT. No marcar PASS sense evidència.

## Conciliació de la revisió posterior de #782

Després d'importar la revisió base de #782 (head aab08572), la seva branca ha rebut una modificació posterior de `PackPaymentCommercialStager` (head 5fbdd633) que intenta convertir el rol `commercial_operation_party.PAYER` del destinatari/part antiga en pagador declarat del checkout. **No s'ha incorporat automàticament** aquest delta tardà: `InvoiceService::settleSharedConfirmedReceipt` encara interpreta aquest rol com a receptor fiscal quan materialitza una F1 nova. Adoptar-lo literalment sense separar els rols faria fallar o malinterpretar la prova de destinatari. El pagador declarat sí es vincula al CHARGE i als lots mitjançant `SharedReceiptCheckoutPayerResolver` i `shared_receipt_fund_ownership`.

Abans de migrar el rol comercial cal un nou rol/projecció `PAY_DECLARED_PAYER` amb font explícita sense trencar l'històric ni rellegir dades del navegador. No es fa cap substitució destructiva ni modificació de factures existents.

**No s'han executat PHP/MySQL/Redsys E2E en aquest entorn.** Les fallades actuals de GitHub Actions s'han reportat sense passos visibles; no serveixen com a prova de codi defectuós ni com a PASS. La branca és candidatura per integrar sota gates tancats; desplegament NO-GO.

## Protecció abans d'obrir Redsys: destinatari fiscal congelat

Codi afegit a la mateixa candidata: `SharedCheckoutFiscalRecipientPreflightGuard`.
Quan `SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1` i hi ha confirmació de facturació,
els constructors d'intent `RedsysPackPaymentIntentService` i
`RedsysGroupPaymentIntentService` fan la comprovació **dins la transacció
d'alta de l'intent**, després de llegir cobertura SIF amb locks, abans de
crear `DS_ORDER`/redirigir a Redsys.

Invariants:
- La part `commercial_operation_party.PAYER` continua sent **identitat
  fiscal històrica** en el model compartit actual. No és un titular bancari.
- El `declared_payer` de PAY continua separat i **específic del DS_ORDER**,
  en el snapshot immutable i els lots per rebut, no es reescriu el PAYER ni
  la clau `legacy-nif-sha256:` d'operacions prèvies.
- El destinatari fiscal editable només pot continuar automàticament si
  coincideix (NIF normalitzat i nom) amb la part fiscal/comercial bloquejada
  i amb el `recipient_key` de l'abast fiscal SIF. Si divergeix, **409 abans
  de Redsys** amb reconciliació pendent; no s'autoritzen F1 automàtiques
  amb receptor nou sense contracte fiscal explícit.
- Les factures prèvies continuen immutables. No s'ha substituït la relació
  fiscal ni executat cap migració de dades per canviar el pagador històric.
- Això és una **protecció temporal deliberadament conservadora**, no
  implementació de tots els canvis fiscals de destinatari del PACK/GRUP.

Proves pures afegides al runner compartit:
`SharedCheckoutFiscalRecipientPreflightGuardTest` (pagador diferent
compatible, variació de format NIF, destinatari diferent, factura prèvia,
nom distint i identitat incompleta). La integració de MySQL 8/dues connexions
i la transacció Redsys real **segueixen pendents**. Flags continuen OFF.

## Fail-closed d'alta d'intents compartits sense confirmació

El `SharedAtomicIntentConfirmationGate` exigeix, per a **nous** intents Redsys
PACK/GRUP en mode atòmic DEV/TEST, la confirmació fiscal completa validada pel
SIF i un `declared_payer` de procedència `PAY_CHECKOUT_DECLARED`.
Comprova canal, `IDPAG`, import congelat, identitat fiscal, identificació
del pagador, abast d'inscripcions i timestamp. No accepta combinacions de scopes
PACK i GRUP. Les comprovacions profundes de matrícules continuen a
`PackBillingConfirmationPolicy`/`GroupBillingConfirmationPolicy`.

Si el mode compartit s'activa sense el flag de confirmació de PACK, o la
confirmació de GRUP és absent, la creació de l'intent es rebutja amb 409
**abans** de generar un cobrament Redsys. Això no altera el tractament
d'intents antics ni el drenatge dels seus callbacks signats. El settlement
continua fent comprovacions sota bloqueig i pot derivar a conciliació si
l'estat real ha canviat després de l'intent.

Test pur `SharedAtomicIntentConfirmationGateTest` afegit al runner i
classe inclosa en el manifest PAY/SIF. **No equival a un test E2E ni
habilita cap flag.**

## Diagnòstics d'acceptació MySQL/phpMyAdmin

S'ha afegit `sif/database/diagnostics/2026_10_12_shared_checkout_atomic_readonly.sql`, només amb consultes `SELECT`, per a DEV/TEST. Identifica callbacks validats pendents de conciliació, més d'un CHARGE per DS_ORDER, cobraments que no quadren amb `payment_allocation`, lots `EXTERNAL_ALLOCATION` que no sumen el rebut, manca de `shared_receipt_fund_ownership` i múltiples pagadors operatius dins el mateix rebut. **No s'ha executat en cap BD** i un callback pendent de worker no constitueix necessàriament una incidència definitiva. Executar-lo només quan el codi, les migracions i les dades de prova hagin estat desplegats i revisats.

La comprovació de PACK amb import en cèntims exactes s'ha incorporat selectivament de #782 a `LegacyPackInvoicePayloadBuilder`. El test `PackMoneyExactnessTest` està inscrit a `run-pay-domain-tests.php` però sense resultat d'execució acreditat. El model multi-receptor continua fallant tancat abans de Redsys fins a un acord fiscal i un emissor particionat autoritzat.

## Revalidació de l'estat de la intenció abans del primer CHARGE

Nova barrera `SharedReceiptFirstSettlementIntentGate` dins de
`InvoiceService::settleSharedConfirmedReceipt`, després de consultar sota
`FOR UPDATE` la intenció, la notificació i la possible transacció prèvia.
Quan **encara no hi ha** `payment_transaction` per al `DS_ORDER`, només
l'estat `PENDING` permet construir factura/CHARGE/assignacions/lots. Si
l'intent s'ha revocat o marcat `REVIEW` després de rebre el callback,
no s'emeten nous diners ni factures automàtiques. Si ja hi ha un CHARGE
confirmat, es manté el camí de replay original amb verificació de l'import,
assignacions i traça immutable, sense aplicar novament el guard de primer
cobrament ni calcular un segon CHARGE.

La caducitat temporal de la **primera** autorització ja es controla en
`RedsysCallbackService`; no es rebutja retroactivament un callback legítim
només perquè el worker arribi després de la data de venciment. La
regressió `SharedReceiptFirstSettlementIntentGateTest` es registra al runner
pur compartit. Cal reproduir la carrera callback VALIDATED → revocació
→ worker amb dues sessions MySQL abans del GO. No s'ha executat aquesta
prova E2E ni s'ha activat cap flag.

## Replay de pagador PAY per cada rebut — comprovació immutable de lots

Després de confirmar l'existència d'un únic `payment_transaction` i abans de retornar
un replay `idempotency_reused`, `InvoiceService::settleSharedConfirmedReceipt`
invoca `SharedReceiptCheckoutPayerResolver::assertReplayEvidence`.
El servei rellegeix `enrollment_fund_movement` + `shared_receipt_fund_ownership`
sota els locks de la mateixa transacció i, quan el snapshot porta confirmació
PAY, reconstrueix la identitat esperada **per aquell DS_ORDER**.

Es comproven per cada moviment original: inscripció destí, UUID_OPERATION,
CORRELATION_ID, SOURCE_TYPE, PAYER_TYPE/REF, FUND_OWNER_TYPE/REF,
OWNERSHIP_BASIS i EVIDENCE_REF. La regressió pura verifica dos lots de
factures diferents per una mateixa inscripció, pagador canviat, DS_ORDER
aliè, matrícula aliena i evidència absent. Una discrepància retorna 409 i
requereix revisió; **cap replay no recalcula ni corregeix automàticament
els lots o els pagadors**. Rebut sense confirmació PAY manté la verificació
legacy i no es reclassifica retroactivament.

Aquest canvi està implementat en branca #788, **no provat amb MySQL
ni FTP**. Les consultes read-only de diagnòstic complementen però
no substitueixen l'execució de proves transaccionals. En cap cas
permet activar flags PRE/PROD, reescriure un rebut antic o deduir
titularitat bancària d'una declaració PAY.
