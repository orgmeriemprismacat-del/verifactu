# UC-016 — Preflight immutable del rebut abans del staging GRUP (19/10/2026)

**Origen:** main `2e896a69ed75921cf65d157b1264f8590341eec5`. **Propietària:** [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), **integració selectiva:** [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099). **Estat: en branca, NO-GO, sense merge, DDL, flags ni desplegament.**

## Motiu i abast exacte

El consumidor `RedsysGroupInvoiceService::issueFromIntentSnapshot()` llegia una notificació VALIDATED i reconstruïa el payload/staging comercial **abans** que l'orquestrador transaccional de `InvoiceService::settleSharedConfirmedReceipt()` tornés a comprovar l'intent immutable, signatura, resultat, identificador i import. El nucli compartit sí disposa d'aquests guards i continuen sent l'**autoritat final**; aquest patch no els substitueix ni aprova cap CHARGE.

**Correcció de lectura prèvia en el consumidor canònic** `sif/src/Service/RedsysGroupInvoiceService.php@c07c4cce84da9699c8ebf1b81e8e5069cd4822af`:

- Tant `issueFromIntentSnapshot()` com `issueFromValidatedNotification()` invoquen `assertFrozenReceiptBeforeStaging()` **abans** de `LegacyGroupInvoicePayloadBuilder::build()` i de `stageCommercialPayload()`.
- Rebut: estat `VALIDATED`, `SIGNATURE_VALID=1`, `RESPONSE_CODE` numèric de 1–4 dígits i aprovat (<100), i divisa `978` si el callback en conté una (els registres històrics sense divisa no es reescriuen).
- Scope i diners: `IDPAG` del callback i del `payment.idpag` congelat s'han de correspondre exactament amb identificadors numèrics canònics. L'import del rebut ha de ser un DECIMAL canònic positiu i coincidir literalment amb `payment.amount` congelat (ni subcèntims, ni `float`, ni exponent). `DS_ORDER` prové de `findByDsOrder()` binari del repositori.
- Error abans del staging: 409 per contradicció d'evidència, 422 per entrada monetària o IDPAG malformada. No es crea una operació, factura o assentament fictici per fer passar un replay.
- El worker tornaria a comprovar la signatura i la parella intenció/operació/assignacions sota els locks SIF existents. Cap segon executor, cap escriptura WEB/fiscal legacy, cap SMTP.

## Proves i evidència

- `sif/tests/run-uc016-group-frozen-preflight-no-db.php@cdc32f4ac1bf5a32736fb271fa6f18a79407f577`: **32 comprovacions previstes**, que inclouen 29 vectors de validació del mètode real, lectura de font i dues proves de l'ordre preflight-abans-builder. **NO EXECUTAT com a runner de repo**.
- **Prova real executada localment:** reproducció aïllada dels mateixos mètodes `idpag`, `positiveGroupIdpag`, `amount` i `assertFrozenReceiptBeforeStaging`, PHP CLI i `php -n`, **29/29 PASS** i `php -l` PASS. Això **no** és el test del constructor real ni una prova amb PDO, worker, MySQL o HTTP.
- La part immutable és també reflectida al workflow `uc016-grup-integracio-pura.yml`; cal executar el runner sobre el HEAD versionat quan hi hagi checkout PHP.
- [Evidència delimitada](../../05-proves-i-evidencies/UC-016/2026-10-19-grup-frozen-prestage-local.json).

**Pendents d'entorn:** MySQL 8 dues connexions, signatura Redsys/HMAC i terminal reals, errors després de commit, estat de cues, outbox, PDF/QR, AEAT, DEV/TEST/PRE. Fiscalitat multireceptor i brut/descompte històric continuen `PENDENT VALIDACIÓ FISCAL` o conciliació d'origen segons el cas. No inferir cap GO d'aquest test.
