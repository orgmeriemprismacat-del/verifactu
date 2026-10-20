# UC-023 — Evidència de primera F1 manual sense suplir Redsys

**Data:** 18/10/2026 · **Propietat:** [PR #929](https://github.com/orgmeriemprismacat-del/verifactu/pull/929), DRAFT/no fusionada. **Main revisat:** `2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. **Altres fronts:** #903 (intranet/consumer/503) i #1130/#1114 (Consulta alumne). No s'ha executat cap factura o cobrament real.

## Font de veritat i precondició

DEC-FRAC-2026-10-11-01..06 (aprovades a main) exigeixen F1 per la part del rebut confirmat sense cobertura fiscal prèvia, sense duplicar cèntims; cap cobrament no pot ser inferit del calendari acadèmic. La classificació fiscal `ADVANCE`/`POST_SERVICE` concreta continua subjecta a validació i a una font de prova autoritativa; la proposta DEC-INT-FRAC-2026-10-11-01 no equival a aprovació d'emissió.

El codi `InvoiceService::issueCourseInstallmentInvoice` i `CommercialCourseInvoiceCoverageRepository::lockAndAssertCanIssue` de main exigeixen **REDSYS** i un `redsys_notification` validat amb signatura, `DS_ORDER`, data econòmica i IDPAG. Això **no** és un atestador manual. Les taules existents `payment_external_receipt_claim` (té FK al pagament ja existent), `manual_shared_receipt_payer_source` (PACK/GRUP i expressament no certifica banc) i `reconciliation_item` (diagnòstica TPV) **no poden provar abans de l'emissió** un abonament bancari per al primer F1 d'una matrícula.

## Correcció defensiva publicada en aquesta PR

La política existent `ManualUncoveredInstallmentPreflight.php` ara rebutja qualsevol `DS_ORDER` no buit també quan s'intenta injectar en el `trustedScope`, el rebut confirmat, l'esborrany fiscal arrel, el bloc `payment` o `relations[0]`, incloses les variants de clau `ds_order`, `dsOrder` i `DS_ORDER`. Aquesta comprovació és anterior a l'ús de `ConfirmedReceiptInvoiceRoutingPolicy` i no obre cap nova ruta d'emissió.

`ManualFirstFractionTrustedReceiptGate.php` també rebutja `DS_ORDER` en la fila de prova bancària encara que matrícula, IDPAG, import, data, referència i hash coincideixin. Conserva: transacció SIF obligatòria, font `BANK_RECONCILIATION`/`ACCOUNTING_RECEIPT_VERIFIED`, matrícula/IDPAG exactes, referència externa immutabilitzada, `evidence_id` i `evidence_sha256`, zero factures anteriors i zero cobrat anterior. Torna **només** `PREPARED_AWAITING_ATOMIC_MANUAL_ISSUER`.

Blobs de codi al tall: `ManualUncoveredInstallmentPreflight.php@b4917578a8a5666d4a5165165945b2541e238a80`, `ManualFirstFractionTrustedReceiptGate.php@50c711fe730199c6f517103adc88d4ab418d5ebd`. Runner `sif/tests/run-uc023-first-manual-evidence-gate-no-db.php@de7388fc6ea411cdb0987191cea9ef5fe03041e5`.

## Regressió de branca i límits

El runner offline s'ha ampliat de **16 a 24 casos definits**: rebut amb ordre inventada, ordre en majúscules, bloc fiscal `payment`, relació, scope comercial, esborrany fiscal arrel i prova comptable, més un cas positiu amb camps `DS_ORDER` nuls o buits. La revisió estàtica dels tres blobs GitHub confirma les cinc capes d'entrada, la capa d'evidència i el nombre de casos. **L'execució PHP nativa dels 24 casos i les suites del checkout complet NO s'ha fet en aquest lot**; no declarar-los PASS.

## Bloqueig executiu no solucionable amb un fallback

Falten **(1)** una font durable i independent d'evidència bancària/comptable amb qui pot certificar-la, com es bloqueja i quina prova immutable s'accepta; **(2)** un emissor manual autenticat que reutilitzi el writer fiscal canònic per fer **F1 + únic CHARGE + assignacions + lots + auditories** en una sola transacció, amb idempotència i recuperació; **(3)** resolució fiscal temporal i prova amb MySQL8/dues sessions. Aquest lot no crea una segona factura o un segon pagament, no usa `issueInvoice` per saltar el guard i no inventa `DS_ORDER`.

**Estat d'aquest increment:** guard de codi IMPLEMENTAT EN BRANCA, runner redactat i estàtica inspeccionada; emissor MANUAL NO IMPLEMENTAT, MySQL/SMTP/AEAT/DEV/PRE NO EXECUTATS, no merge, DDL, flags ni desplegament. No confondre avanç defensiu amb UC-023 tancada.

## Continuació del 18/10 — un rebut extern ja reclamat no pot preparar una altra F1

**Defecte de preflight revalidat:** la versió inicial validava el `loadLockedEvidence` i el pla de primera F1, però no comprovava si aquell mateix rebut bancari ja tenia un `payment_transaction` confirmat amb una altra clau o canal. Un segon `operation_id` no acredita una segona entrada de diners.

**Correcció en la mateixa PR #929**: `ManualFirstFractionTrustedReceiptGate::prepare` utilitza el `PaymentRepository::findByExternalReceipt(..., true)` canònic de `main`, **abans** del planificador fiscal. La consulta reutilitza `payment_external_receipt_claim`, els àlies BANK_REFERENCE/BANK_REF i el fallback de `payment_transaction.REFERENCIA_BANCARIA`, sempre amb `FOR UPDATE`. Si el rebut ja està enregistrat: 409 i cap F1/CHARGE/lot. No s'afegeix una taula, un identificador sintètic o un escriptor paral·lel.

**Límit de concurrència:** el preflight de només lectura NO reserva una referència encara lliure. El futur emissor MANUAL ha de mantenir la mateixa transacció, reclamar atòmicament el rebut quan crea `payment_transaction` (l'escriptor canònic ja té la clau única) i fer rollback de la F1 si competeix una altra alta. No considerar la consulta preflight una prova suficient d'exclusivitat concurrent. Tampoc no converteix una declaració de secretaria en una atestació bancària acceptada.

Blobs del tall: `ManualFirstFractionTrustedReceiptGate.php@a9f4f9d25ef24e6f8b18c49075d0c63cf032cf54` i runner versionat `run-uc023-first-manual-evidence-gate-no-db.php@db57dd0fc3cc19eedcc2663a38943e8a6184441a`. `PaymentRepository` de main es reutilitza sense canvis.

**PASS executat aquí** amb PHP CLI 8.4.24: `php -l` de la classe del gate, i 6 proves locals (6 PASS/0 FAIL) sobre **el fitxer de gate amb Git blob exactament igual al de GitHub**; les dependències `PaymentRepository`, `ManualUncoveredInstallmentPreflight`, `PDO` i atestació eren dobles de prova. Aquests 6 casos acrediten el wiring i les denegacions sense executar SQL físic. El runner de la branca s'ha ampliat de 24 a **26 casos definits**, incloent referència ja reclamada i coincidència històrica, però el runner complet amb repositori real **NO EXECUTAT** en aquest tall.

**SUPERADA PARCIALMENT PER aquest increment en branca:** la manca d'una consulta de consum econòmic anterior al planificador de primera F1. **NO SUPERADA:** manca de font durable aprovada d'atestació manual, emissor F1+CHARGE+lots atòmic, validació fiscal, MySQL/concurrència, proves d'entorn i merge. Cap desplegament, migració de BD, FTP o flag.

## Continuació 18/10 — evitar repetir una F1 fiscal ja emesa

Fins i tot quan no hi ha cap `payment_transaction` per la referència, pot existir una `factura` emesa sota la mateixa clau idempotent després d'un incident d'emissió. La preparació no ha d'intentar una altra F1 ni recrear-ne el pagament automàticament.

**Implementació en la PR propietària #929:** després de `ManualUncoveredInstallmentPreflight` i de l'absència d'un rebut ja reclamat, el gate exigeix `invoice_idempotency_key` no buit i limitat a 100 bytes, i reutilitza `InvoiceRepository::findByIdempotencyKey(PDO, key, true)` de `main`. Si existeix la factura, 409 amb instrucció de reconciliar l'original. No modifica ni publica factura, FISCAL_ORDER, CHARGE, fund lot o notificació. Conservar l'original, inclòs el seu PDF/QR si n'hi ha; cap emissió alternativa.

**SHA i prova:** gate publicat `cc676d215d49f4824616dfb2c5692234e53fd23c`; runner ampliat a **27 escenaris definits** `run-uc023-first-manual-evidence-gate-no-db.php@c5c1c5400f6725cd84a806930c2b2f4558244865`. Verificació PHP CLI 8.4.24 feta aquí sobre el gate **byte-idèntic al blob GitHub**, `php -l` PASS i **7 proves locals PASS / 0 FAIL**, amb `PDO`, `PaymentRepository`, `InvoiceRepository` i preflight simulats, inclosa la nova F1 preexistent. El runner versionat complet i MySQL encara **NO EXECUTATS**.

**SUPERADA PARCIALMENT PER aquest increment en branca:** manca de consulta de F1 fiscal anterior per clau idempotent abans de preparar la primera fracció. No substitueix un emissor amb reclamat atòmic de clau/rebut, atestació oficial, fiscalitat i proves d'InnoDB concurrents; no és un GO per a DEV/PRE/PROD. Sense merge, migracions, activació ni desplegament.
