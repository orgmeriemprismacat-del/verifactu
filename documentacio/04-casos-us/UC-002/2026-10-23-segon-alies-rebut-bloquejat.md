# UC-002 — evitar que un rebut PSP antic adquireixi dos àlies bancaris diferents

**23/10/2026.** Àmbit únic: `CHARGE` ordinari MANUAL/TRANSFERENCIA d'INTRANET contra factura SIF F1/A existent. Propietari #903, candidata #1218. Sense canviar DEC-FRAC, registrar nous moviments, tocar UC-023 ni obrir cap endpoint. **Codi en branca / proves focalitzades PASS / release NO-GO.**

## Defecte i risc

`PaymentService::reuseVerifiedExternalReceipt()` ja preservava mètode, font i les columnes originals de `payment_transaction` quan s'identificava un rebut amb una clau nova. Però un rebut manual històric amb `PROVIDER_REF=PSP-A` i `REFERENCIA_BANCARIA=NULL` podia afegir `BANK_REFERENCE|A` via `payment_external_receipt_claim`. Aquest àlies nou **no modifica** `payment_transaction.REFERENCIA_BANCARIA`; una petició posterior amb `PSP-A + BANK_REFERENCE|B` podia superar la comprovació anterior i reclamar una **segona referència bancària diferent** al mateix `UUID_PAYMENT`, encara que la comptabilitat no tingués un segon CHARGE.

El nou guard `Uc002ManualReceiptAliasConsistency::assert(PDO,payload,UUID_PAYMENT)`, aplicat **només a external-new-key replay**, rellegeix el conjunt de claims del pagament amb `SELECT RECEIPT_TYPE, RECEIPT_VALUE ... WHERE UUID_PAYMENT=? ORDER BY ... LIMIT 51 FOR UPDATE`. El rebut original està bloquejat per `PaymentRepository::findByExternalReceipt(..., true)`; el guard opera en la mateixa transacció i **abans** de `assertSameEconomicReceipt()` i de la reclamació d'àlies. Les lectures fallides, dades incompletes, tipus desconeguts, més de 50 files o múltiples valors per un mateix tipus retornen conflicte. Compara valors de `BANK_REFERENCE`, `PROVIDER_REF`, `DS_ORDER`, admet l'àlies històric `BANK_REF` com el mateix tipus, i **no escriu res**.

Comportament aprovat: el primer àlies bancari d'un rebut només-PSP continua permès; repetir el mateix àlies també. Una segona referència bancària **diferent** o un segon identificador extern del mateix tipus és 409, sense insert de claim, sense segon `CHARGE` ni nova factura. El mateix `command_id` conserva la ruta existent d'idempotència basada en el hash original; no s'hi aplica aquesta nova inspecció.

## Fitxers i prova reproduïble

| Fitxer | Blob Git idèntic #903 / #1218 |
|---|---|
| `sif/src/Service/Uc002ManualReceiptAliasConsistency.php` | `3e80991f6824351beb7ba2a13e47af5ed7fd1e92` |
| `sif/tests/run-uc002-manual-receipt-alias-consistency-offline.php` | `c3fdc7bf5e26959367f6eeb0cf6a00481b05ac17` |
| `sif/src/Service/PaymentService.php` | `b6696210bc4dfe3d23306528d2cb84558201d687` |
| `sif/tests/Integration/Uc002ExternalReceiptIdentityContractTest.php` | `a6ef12049d3f137c3a060ba91722e7533c0481ea` |
| `sif/database/diagnostics/UC002_SIF_PROJECTION_PREFLIGHT_READ_ONLY.sql` | `a4bff78efad4166b93761c3e9b5037e45fa7e779` |

**Natiu executat:** PHP 8.4.24 CLI `php -l` del guard i runner PASS; `php sif/tests/run-uc002-manual-receipt-alias-consistency-offline.php`: **24/24 PASS**, amb `PDO`/`PDOStatement` simulats però mètode real i `SELECT` sota lock comprovat; els dos fitxers locals tenen `git hash-object` igual als blobs GitHub publicats. S'ha ampliat `testProviderOnlyManualReceiptMayAddVerifiedBankAlias()` de MySQL per comprovar primer àlies, replay del mateix i rebuig del segon diferent, sense augmentar `payment_transaction`, `payment_allocation` ni `payment_external_receipt_claim`: **test escrit, encara no executat nativament amb MySQL8**.

La inspecció SQL SIF de només lectura també enumera ara `payment_external_receipt_claim` (motor, camps, índexs i constriccions); no és una migració ni una comprovació de transaccions amb dades reals.

## Composició i NO-GO

L'inventari privat exigeix **21 dependències PAY**. La candidata #1218 conté **1.006** `sifFiles` úniques al manifest de branca, afegint només el nou guard a les 1.005 entrades anteriors; `main` i el manifest del front #903 no han estat modificats amb aquest paquet candidat. El preflight estàtic de #1218 exigeix que el guard d'àlies i el d'identitat s'executin a `reuseVerifiedExternalReceipt` abans d'efectes. Tot això és codi font en DRAFT, **no release**.

**Bloquejos pendents:** MySQL8/dues sessions amb dades sintètiques i COMMIT ambigu, PHP complet del projector, PAY/SIF↔WEB-DEV, ACL/CSRF/HMAC/HTTP/browser i validació de paquet al host. `main` sense merge, 503 de cobrament i 410 dels GET mutadors vigents, flags OFF. Cap FTP, SQL DDL, SMTP, AEAT o cobrament real. **NO-GO.**
