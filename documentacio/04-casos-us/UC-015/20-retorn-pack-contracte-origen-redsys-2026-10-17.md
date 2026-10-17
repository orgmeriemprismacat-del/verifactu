# UC-015 — Identitat econòmica Redsys de cada CHARGE (17/10/2026)

**ID:** UC015-REDSYS-CHARGE-ORIGIN-01 · **Repositori:** `orgmeriemprismacat-del/verifactu` · **Base auditada:** PR #1006 `ed5560cd13adf29d67f363ad6429cfe8f54dba02` sobre `main@e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. Exclusivament el retorn de PACK read-only i les proves corresponents, sense alterar el worker o les decisions fiscals.

## Font autoritativa i defecte

`sif/src/Service/InvoiceService.php::settleSharedConfirmedReceipt()` exigeix al camí de replay un CHARGE únic, `METODE=REDSYS`, `SOURCE_CHANNEL=REDSYS` i `PROVIDER_REF=DS_ORDER`, a més d'identitat, import i estat confirmat. En canvi, `RedsysPackPaymentStatusService` no seleccionava aquests tres camps i `PackReturnReceiptStatusPolicy` comprovava només `UUID_PAYMENT`, `DS_ORDER`, `IDPAG`, `TIPUS_MOVIMENT`, `ESTAT` i `IMPORT` més la conciliació fiscal.

Això permetia mostrar un **`CONFIRMED` incorrecte** si un moviment que no provenia de Redsys compartia identificador d'ordre, cèntims i les altres relacions simulades. No prova que això hagi ocorregut en dades reals; és una inconsistència reproduïda del contracte de lectura.

## Canvi de codi real

- La consulta read-only a `payment_transaction` recupera també `METODE`, `SOURCE_CHANNEL` i `PROVIDER_REF`, sense JOIN addicional ni modificacions.
- Per a `CONFIRMED`, la política requereix **estrictament** `METODE = REDSYS`, `SOURCE_CHANNEL = REDSYS` i `PROVIDER_REF = DS_ORDER`. Si qualsevol falta, s'ha substituït o té un altre origen, retorna `REVIEW`.
- Es conserven tots els guards de la PR: custòdia Redsys signada, invoice allocations `INVOICE_PAYMENT`, lots sobre matrícules del snapshot immutable, cèntims en DECIMAL, venciment UTC canònic, recuperació de navegador sense recàrrecs i absència de dades fiscals en HTML/JS.
- No es toca `InvoiceService`, el manifest SIF compartit, `original/`, `codi-drive/` ni els fronts #856/#976.

## Proves executades localment

PHP **8.4.24** i Node **22.16.0**, amb classes i runners **exactes verificats per hashes Git**. Proves sense MySQL real, simulant PDO i servidor:

| Runner original | Resultat |
| --- | --- |
| `php sif/tests/run-uc015-pack-return-no-db.php` | **94/94 PASS** |
| `php sif/tests/run-uc015-pack-status-service-no-db.php` | **49/49 PASS** |
| `node web/tests/uc015_pack_return_browser_test.cjs` | **30/30 PASS** |
| `php sif/tests/run-pay-web-dependencies-parser-test.php` | **16/16 PASS** |
| `node sif/tests/run-uc015-pack-release-no-db.cjs` | **15/15 PASS** |

**Total 204/204 PASS**. `php -l` en els dos PHP de producció i els dos tests PHP, i `node --check` en les peces JS, PASS. **Baseline reproduïda** abans de corregir: amb les noves regressions negatives, la política antiga retornava `CONFIRMED` en lloc de `REVIEW` (cas 89), i el runner del servei detectava que el SQL antic no llegia l'origen.

Les proves negatives afegeixen moviments `METODE=TRANSFER`, `SOURCE_CHANNEL=INTRANET`, `PROVIDER_REF` aliè i absència explícita de cadascun dels tres camps. **No són proves de Redsys real ni un E2E.**

## Estat i dependències

**CODI:** publicat a la candidata #1006; **MAIN:** no fusionat; **RELEASE:** NO-GO. Les proves no cobreixen MySQL8/dues connexions, Redsys sandbox, callback HTTP signat, SMTP/outbox, documents PDF/QR, AEAT, PRE o PROD; totes aquestes necessiten el circuit d'entorn i continuen **NO EXECUTADES**.

Continuen pendents l'emissor multireceptor N F1 / 1 CHARGE i la decisió fiscal (#856/#778/#679), i tres fitxers de retorn PACK absents del manifest `sif/config/pay-domain-deployment.json`, propietat del front #976. Cal mantenir el gate `check-uc015-pack-release.cjs --strict` tancat fins a la seva conciliació, més la comprovació de migracions/permisos del journal signat.

[Evidència estructurada amb tots els SHA i límits](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-redsys-charge-origin-no-db.json). Sense merge, FTP, DDL, flags, enviaments SMTP, cobraments ni desplegament.
