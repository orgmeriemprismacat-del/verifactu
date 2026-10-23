# UC-023 · Integració revisió humana autoritzada → primer F1+CHARGE atòmic

**Data:** 23/10/2026. **Candidata de codi, NO deploy/merge.** Base exacta [#1228](https://github.com/orgmeriemprismacat-del/verifactu/pull/1228) `52e2118fae2f957852ee4bad4b1209c252645d2b`, que incorpora #929 però no és main. Inclou per blobs exactes els 10 fitxers de #1236 i la decisió #1234, més escriptura nova aquí. No promoure un `original/`, ni codificar una segona caixa econòmica.

## Circuit real de PrisMa

- Transferències revisades directament a la banca per actor autoritzat: BBVA o Caixa, referència original, import, data i confirmació humana explícita.
- «Analitzador TPV» (#916) únicament detecta discrepàncies/reprocessament; `DS_ORDER` i notificació Redsys prevalen sobre qualsevol entrada manual.
- «Passar pagaments»: el lector d'entitats, la pàgina i `efectuarPagament.php` a main romanen amb **503**; el client de #903 i els seus controls GET no es sobreescriuen.

Decisió **ACORDADA**: `DEC-PASSAR-PAGAMENTS-2026-10-23-01`, importada literalment de #1234 i indexada en aquest registre de decisions, amb receptors per pagament (DEC-UC088). Receptor nou exigeix snapshot validat UC069/087. Factura emesa no es reescriu, ni es produeix una segona F1.

## Implementació composta

### Primer pas: acreditació de revisió, **sense facturar ni cobrar**

1. `PassarPagamentsUc023FormPolicy` normalitza UI en servidor: TPV / BBVA / Caixa, import decimal exacte, data, referència, checkbox obligatòria de transferència, autorització d'actor, modal fiscal i receptor guardat per ID. No confia en rols, banc signat o ID fiscal dictats pel navegador.
2. `PassarPagamentsUc023ConsumerAdapter` gestiona només revisió **després** d'haver rebut context comercial SIF congelat d'un lector **fiable**. TPV → UC-025 i `retry_payment=false`; transferència → client HMAC `SifUc023HumanBankReviewClient`, reutilitzant `SifInternalApiClient`.
3. `sif/public/api/payments/human-bank-review.php`: nou punt intern preparat darrere de **503 incondicional** (no es pot invocar operativament fins a acceptació/deploy). El codi intern futur valida POST i signatura HMAC, amb anti-replay de `InternalApiAuthenticator`. No elimina cap 503 d'altres UC.
4. `ManualBankHumanReviewActionGateway`: només rol explícit `SIF_UC023_HUMAN_BANK_REVIEW_WRITE_ROLES`, `SIF_ENV` development/test/preproduction, flag `SIF_UC023_HUMAN_BANK_REVIEW_ENABLED=1`, compte bancari mapat **al servidor** des de `SIF_UC023_BBVA_ACCOUNT_CODE` o `...CAIXA_ACCOUNT_CODE`; cap IBAN, rol, prova ni `verified_at` procedent del navegador. Relectura bloquejant de `CURS_PAYMENT` SIF per UUID_OPERATION + matrícula + IDPAG + import i comprovació d'un CHARGE amb la referència. Per a `CURS` sense vinculació SIF unívoca amb IDPAG, **REVIEW_REQUIRED** en lloc d'acceptar un origen inventat.
5. `ManualHumanBankReceiptReviewPolicy` prepara un **fet d'operador** `OPERATOR_BANK_VIEWED`, no un certificat del banc. `ManualBankHumanReviewRepository` l'insereix amb `UNIQUE(REVIEW_KEY)` i `UNIQUE(COMMAND_ID)`, JSON/hash exactes i `sif_audit_event` amb actor/rol/instant dins la mateixa transacció de registre de revisió. No registra CHARGE/F1. Reintents idèntics recuperen la fila; contradiccions 409/REVIEW.

### Segon pas: emissió atòmica, només amb evidència persistent preexistent

6. `ManualFirstFractionApprovedSettlement::executeHumanReviewed` és un **punt privat del nucli fiscal**, no exposat directament per HTTP. Requereix `SIF_FROZEN_APPROVED`, actor intern autenticat, banc transferència, flag `SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED=1` (OFF) i guardes de #929.
7. `ManualFirstFractionTrustedReceiptGate::withConfiguredHumanReviewedSource` usa `ManualFirstFractionHumanReviewedEvidenceReader`: llegeix en `FOR UPDATE` **exactament un** registre de revisió humana, comprovant dades originals, `REVIEW_KEY`, hash JSON, procedència, import/data/banc, UUID_OPERATION, matrícula/IDPAG, i una **única auditoria SIF de revisió** amb igual digest, actor, rol, entorn, canal, request_id i canvis. Ambigua entre comptes/bancs → 409/REVIEW. No accepta una clau de comprovant del navegador. **No** utilitza el verificador Ed25519 extern, perquè l'origen és diferent.
8. La gate i `ManualFirstFractionFiscalPayloadAssembler` propaguen `evidence_provenance=HUMAN_BANK_REVIEW_CONFIRMED`. L'altra font Ed25519 del col·lector conserva `BANK_RECONCILIATION/ACCOUNTING_RECEIPT_VERIFIED` amb els seus flags independents.
9. `ManualFirstFractionCanonicalIssuer` rellegeix la font correcta **en el mateix PDO i abans de la seqüència fiscal**, comprova ID/digest/import/data/banc/receptor i reusa els repositoris canònics: **F1+ALTA+cadena/cua AEAT, claim comercial, 1 CHARGE, 1 payment_allocation INSTALLMENT_PAYMENT, 1 lot EXTERNAL_ALLOCATION, job PDF i auditoria F1**. Els guards de cobertura, replays, banc i contracte comercial de #1228 continuen. `ManualFirstFractionAtomicHandoff` conserva l'únic COMMIT i postcondicions #929; COMMIT ambigu 503/RECONCILE sense duplicació.
10. Tant l'auditoria de factura com la de pagament inclouen explícitament `evidence_provenance` i `bank_provider_signed=false`; **una comprovació humana no es presenta com a prova criptogràfica originada al banc**.

**La transacció que crea l'evidència de revisió pot haver fet COMMIT abans** de la transacció fiscal: això és deliberat (una revisió no és diners). La transacció F1 + CHARGE + assignacions/lot és **UNA SOLA** propietat del handoff.

## Restriccions i dependències que continuen pendents

- **503 incondicional mantingut** a la nova API i als endpoints històrics. El nou adaptador de Passar pagaments no està muntat a la pàgina activa ni autoritzat a fer POST fins a acceptació conjunta; no s'ha convertit el GET llegat en un escriptor SIF.
- **Snapshot fiscal i operació comercial:** `executeHumanReviewed` exigeix un conjunt SIF congelat i aprovat proporcionat per un consumidor del nucli. Encara cal connectar-hi el **lector fiscal autoritatiu** abans de fer servir aquesta via des de la pàgina, en comptes de confiar en una marca `SIF_FROZEN_APPROVED` dictada per una petició HTTP. L'emissor ja torna a validar contracte comercial i font bancària sota bloqueig.
- **REFERENCIA_BANCARIA global:** el ledger canònic té una claim de referència transversal i no usa necessàriament banc/compte a la mateixa clau. Dues referències idèntiques de bancs diferents són **ambigües** i es deriven a REVIEW; no es resol aquesta col·lisió reescrivint PaymentRepository sense coordinació #903.
- **Entitats:** selector staged per ID i callback de càrrega; ruta `sifFacturaAbansPagarEntitats.php` encara a 503. No donar per carregada ni validada cap entitat sense servidor, permís i confirmació fiscal exacta.
- **Proves d'entorn AJORNADES** expressament: no s'ha aplicat el SQL `2026_10_23_000002_uc023_human_bank_review.sql`, ni MySQL8/dues sessions, API/HMAC real, navegador, banc real, AEAT, PDF/QR, FTP, flags o desplegament. Runners PHP/Node preparats en #1236 i en aquest lot; **no executats en un checkout complet**. La revisió de contractes per fitxers GitHub és **estàtica**, no una prova funcional. NIF/IDOtro/representació de receptor alternatiu: **PENDENT VALIDACIÓ FISCAL**.

## Estat de desenvolupament

**Implementat en branca:** font de revisió humana append-only, consulta/lector per a primera F1, tipificació de procedència, connexió a la gate/callback del mateix PDO i client/endpoint servidor-servidor **staged**. **No integrat/operatiu:** alta de revisió des del web actiu, lector fiscal final per a nou receptor, autorització del cutover, validació física. **UC-023 global = PARCIAL / NO-GO.** No afirmar que la comprovació humana o la font bancària real hagin estat verificades per un test d'entorn.
