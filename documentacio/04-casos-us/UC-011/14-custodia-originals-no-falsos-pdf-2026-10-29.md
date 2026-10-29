# UC-011 — Custòdia documental sense falsos originals (29/10/2026)

## Problema i contrast del codi

La migració fiscal històrica ha d'importar dades de la factura i preservar-ne el número i origen; **la custòdia d'un PDF és una acció diferent**. A GESTIO la representació podia generar-se a la intranet sota demanda. Al dump `sif_dev (5).zip` del 28/10 consten zero registres de `factura_documents`. El writer acceptava metadades amb un `PATH_FITXER` inventat i un SHA formalment vàlid i les registrava com a `ARCHIVED`, abans de comprovar-ne l'existència. Això és un defecte d'integritat independent de la factura fiscal.

## Codi versionat al propietari #870

| Component | Canvi | Contracte |
|---|---|---|
| `HistoricalInvoiceMigrationRepository` | Rebutja qualsevol `payload.document` no nul amb 422 abans de SQL. Elimina el camí d'INSERT de document a l'importador. | Cap `ARCHIVED` per declaració d'una ruta/hash |
| `HistoricalInvoiceMigrationService` | Rebutja el mateix input abans de la transacció. | Evita intents de facturació parcial i auditoria falsa |
| `HistoricalInvoiceLegacyPayloadAdapter` | No traspassa el camp `document` al writer. `document_custody_pending=true` per totes les factures i `document_evidence_supplied` segons existència de metadades. | Preview separat d'evidència, no de bytes |
| `HistoricalInvoiceDocumentCustodyService` | Verifica SELECT/INSERT/UPDATE i ID assignat; reconeix el cas MySQL `rowCount=0` només si l'estat/ref ja coincidien i després valida bytes. | Reutilitza servei privat canònic existent, idempotent |
| `HistoricalInvoiceRectificationLinkRepository` | Exigeix `ESTAT_AEAT=NO_VERIFACTU` per a l'original. | Mai rectificar una factura AEAT activa com a històrica |

## Flux real i tipus de PDF

1. Per una factura històrica amb dades fiscals revisades, importar capçalera, línies, relacions, claims i auditoria per l'importador únic **sense `document`**.
2. Si apareixen **bytes de l'original**, identificar-ne procedència, emisor, receptor, número, versió i accés privat. El servei `HistoricalInvoiceDocumentCustodyService::custody` ha de custodiar-los després de comprovar bytes i SHA; només aquest resultat pot portar `ARCHIVED`.
3. Si només tenim dades originals i un renderer que genera el PDF **avui**, el resultat és una **còpia reconstruïda**, no els bytes originals emesos en el passat. No introduir-lo en la custòdia d'originals com a document ja emès; requereix contracte/versionat i validació d'aquest tipus documental.
4. No confondre `E_FACT` (electrònica) amb factura anterior al cobrament, ni `data_pagament` amb moviment bancari. No crear `CHARGE`, `REFUND`, `payment_allocation` ni saldo exigible.

## Proves afegides i pendents

- `sif/tests/run-uc011-document-custody-boundary-no-db.php` — sis casos sintètics de ruta/hash falsos: rebutjar abans de la primera consulta SQL.
- `sif/tests/run-uc011-custody-silent-sql-no-db.php` — vuit casos de PDO amb preparació/execució fallides i esborrat del fitxer privat creat després d'error.
- Tests unitaris `HistoricalInvoiceLegacyPayloadAdapterTest` — flag de custòdia pendent amb i sense prova documental disponible i camp `document` no enviat al writer.
- Tests MySQL `HistoricalInvoiceMigrationServiceTest` — rejeció de ruta/hash falsos amb **zero** factures, docs, claims, events i cues; fixtures d'importació històrica sense metadada fake.
- Tests MySQL `HistoricalInvoiceDocumentCustodyServiceTest` — inserir fixture documental preexistent `CREATED` en `sif_test*` i demostrar en custòdia que `PATH_FITXER` antic queda preservat; replay amb bytes perduts i ref idempotent.

**Totes les proves noves estan versionades; no s'han executat contra MySQL8 ni un checkout complet de HEAD.** Les suites antigues no acrediten la nova modificació; cal tornar a executar-les. Cap DDL ni migració real.

## Separació amb #1410 i bloquejos vigents

- #1410 prepara estructura, IDs/refs, proves de coincidència i handoff de fonts. No crear arxius originals artificials ni copiar `gestio.intranet`.
- #870 és l'únic propietari del payload, la custòdia fiscal i la vista econòmica.
- La revisió de 293 rectificatives R pendents, 495 documents sense vincle històric SIF, cinc dates, 49 assignacions individuals, custòdia material i les proves MySQL segueixen **NO-GO**.

[Decisió tècnica documentada](../../../00-control/01-governanca/EXEC-UC011-CUSTODIA-ORIGINAL-2026-10-29-04.md). Estat: IMPLEMENTAT en PR DRAFT, TESTS NO-DB NOVES PENDENTS D'EXECUCIÓ SOBRE CHECKOUT, NO DESPLEGAT, cap merge.

## Continuació: evidència R no eludible i DECIMAL original

El tall posterior ha detectat dos bypasses materials corregits en la mateixa branca:

- L'adaptador GESTIO comparava els totals amb conversió d'enters sense comprovar el rang SQL. `HistoricalInvoiceLegacyPayloadAdapter::moneyCents` ara delega en `HistoricalInvoiceDecimal::cents` (`DECIMAL(12,2)`); imports enormes, notació exponencial i tres decimals es rebutgen abans de validar el total fiscal. Unitats i taxes continuen governades pels validadors precisos del builder SIF.
- Una R enviada directament a `HistoricalInvoiceMigrationService` o `HistoricalInvoiceMigrationRepository` podia aportar un array `rectification` amb camps incomplets sense passar per `HistoricalRectificationEvidence::prepare`. El nou `HistoricalRectificationEvidence::assertPrepared` valida l'ID de la R, ID original diferent i admissible, UUID canònic, sèrie A/D, any/seqüència originals, mode `DIFERENCIES/SUBSTITUCIO`, motiu documentat, SHA-256 de referència de revisió i decisió D oficial quan escau. S'exigeix abans de la transacció al servei i abans de SQL al repositori, i el repositori de vincles ho torna a comprovar. **La forma correcta no substitueix la prova fiscal independent de l'original o del mode**, que continua amb revisió manual i comprovació d'origen físic.

**Regressions versionades (sense atribuir-los execució):** `run-uc011-legacy-original-decimal-no-db.php` (19 casos de decimals i límits), `run-uc011-rectification-evidence-no-db.php` amb casos R preparats i manipulats, `HistoricalInvoiceLegacyPayloadAdapterTest` (sobremida/tercer decimal), `HistoricalInvoiceMigrationServiceTest` (R manipulada sense cap INSERT), i `HistoricalInvoiceDocumentCustodyServiceTest` (referència heretada amb bytes veritables i recuperació de PDF absent).

**Estat de proves d'aquest canvi:** codi implementat i tests afegits a GitHub. **Sense resultats MySQL ni execució de la suite R/custòdia final en el checkout complet**; no es poden reciclar els PASS de SHA anteriors a aquests commits. El `source.channel=MIGRACIO` segueix sense demostrar cap cobrament i `data_pagament` no crea `CHARGE`. Les 143 R vinculades/145 vincles no s'alteren i les 293 R encara pendents no es donen per fiscalment acreditades.

**Separació de propietaris:** no s'ha tocat cap fitxer de la #1410, que continua tractant estructura i ledger. El perfil de fonts owner de #1410 haurà de verificar els SHA nous abans de reclamar suport d'aquests contracts.
