# UC-011 — Rectificatives històriques amb diverses originals i prova de rollback

**Tall 29/10/2026** — #870 previ `3f0ae00d71c57d36bbe852cecd176fc31cdea8b0`; `main@bb95be488c51ab96be01252af434f083fad696b6`; #1410 consultada a `ea80a55d6c8ad7b6cb977abe31b3d71e2ef5ce07`. `AGENTS.md` i contracte SIF existent revisats. **No** s'ha fusionat, desplegat, aplicat SQL, emès factures o creat moviments.

## Implementació en la mateixa autoritat SIF

El dump SIF del 28/10 demostra **145 relacions de rectificació per a 143 R**, amb dues R que rectifiquen cadascuna dues factures A. El writer UC-011 anterior només tenia lloc per una original. Ara **`HistoricalRectificationEvidence::prepare` i `assertPrepared`** accepten un camp opcional `rectification.originals` de **2 a 20 originals**; el format anterior d'una sola original continua intacte.

La via multi exigeix `original_link_verified=true`, ID legacy, UUID, número visible i **referència de revisió diferent per cada original**. El mode i el motiu fiscal són expressos i iguals per a tots els vincles; la llista es normalitza per UUID abans de calcular-ne la identitat material. Rebutja UUID, IDs o SHA de referència repetits, llistes desordenades o parcials, anys/números invàlids i àlies D sense decisió auditada. **No dedueix originals del grup de facturació.**

`HistoricalInvoiceRectificationLinkRepository::reconcile` ja pot comprovar cadascuna de les originals `HISTORICAL/NO_VERIFACTU/MIGRACIO`, amb emissor exacte, UUID i SOURCE_ID i, per a una D, l'auditoria immutable `APPROVED_LEGACY_ALIAS`. Ho fa amb `SELECT ... FOR UPDATE` en ordre canònic. Consulta tots els vincles de la R, rebutja cardinalitat, mode, motiu o prova divergent, i insereix **N files `factura_rectificacio` dins la transacció SIF ja existent**. Reintentar amb exactament la mateixa evidència reutilitza les relacions; un vincle parcial o un mode canviat provoca conflicte. No hi ha segon emissor ni nova taula.

`HistoricalInvoiceLegacyCoveragePreflight::inspect` s'ha endurit amb dos diagnòstics SELECT EXISTS bloquejants: R històrica sense cap original i vincle R amb original òrfena, fiscalitat incompatible, sèrie inesperada, R1–R5 invàlid, motiu o mode no verificable. **Admet** explícitament múltiples originals correctes; mai els col·lapsa. Les condicions de `historical_invoice_legacy_coverage` i el ledger SHA continuen governades per `MigrationRunner` i la #1410.

### Exemple de forma d'evidència (sintètic, NO autorització)

```json
{
  "rectification": {
    "original_link_verified": true,
    "mode_verified": true,
    "reason_verified": true,
    "mode": "DIFERENCIES",
    "reason": "RETORN_PARCIAL",
    "originals": [
      {
        "original_link_verified": true,
        "original_legacy_id": 9123,
        "original_uuid_factura": "11111111-2222-3333-4444-555555555555",
        "original_num_visible": "A2024/101",
        "review_reference": "SYNTHETIC-REVIEW-ORIGINAL-9123"
      },
      {
        "original_link_verified": true,
        "original_legacy_id": 9125,
        "original_uuid_factura": "22222222-3333-4444-5555-666666666666",
        "original_num_visible": "A2024/102",
        "review_reference": "SYNTHETIC-REVIEW-ORIGINAL-9125"
      }
    ]
  }
}
```

Aquests flags de mostra **no** supleixen aprovació humana, document fiscal ni acreditació de l'original. Cada lot real requereix manifest revisat, original SIF existent i preflight net. La `MIGRACIO` d'un `CHARGE` no es considera prova bancària.

## Proves efectivament executades

S'ha muntat un checkout local mínim dels components per reexecució amb PHP 8.4.24 i sense MySQL. SHA comprovats amb `git hash-object` idèntics als blobs GitHub:

| Fitxer fiscal real executat | Git blob |
|---|---|
| `HistoricalRectificationEvidence.php` | `8fb1f021e3195576bd5f3db4ac61cbbab1dd8b9a` |
| `HistoricalInvoiceRectificationLinkRepository.php` | `980ac340201bf2bd228f84829aa4950bf0be62ff` |
| `SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `TransactionRunner.php` | `2d34fbabf9b24c6cebcfb1a848f6b05644347da9` |

**25/25 PASS**: circuit anterior d'original única, repetició, comprovació d'origen A/D, auditoria D, errors i evidències manipulades. **19/19 PASS**: dues originals, ordenació canònica, reintent idempotent, canvi de motiu/mode, mateixa prova duplicada, original absent, original amb emissor o AEAT erroni, D amb/sense auditoria, rollback simulat quan falla el segon INSERT, i commit d'un lot correcte. El rollback s'ha exercitat amb el **`TransactionRunner` real** i PDO simulat. Tot plegat és **44 PASS / 0 FAIL, sense MySQL**.

Les proves versionades al repositori s'han ampliat a `sif/tests/run-uc011-rectification-evidence-no-db.php` i `sif/tests/Integration/HistoricalInvoiceMigrationServiceTest.php`, incloent A+A→R i reintent, així com fallada del segon INSERT i rollback. **Aquests dos runners versionats, com a fitxers complets, encara no s'han executat en el checkout GitHub**, ni la suite MySQL. Els 44 PASS corresponen a dues bateries locals independents sobre les classes de producció exactes.

**Contrast independent del dump 28/10**: 63.977 factures i 145 relacions de `factura_rectificacio` analitzades en lectura; **143 R**, dues amb doble original, 145/145 vincles amb UUID, estat fiscal, sèrie, subtipus, emissor, mode i motiu coherents; 0 orfes o discrepàncies en aquests camps. La comprovació no valida per si sola els justificants fiscals antics ni el mode de les 293 R no vinculades.

## Dependències i estat

- **Codi:** compatible amb originals A i àlies D aprovats, idempotència material de llista de pares, protecció SQL del parent i N vinculacions. **Implementat en #870, no fusionat.**
- **Dades:** 293 R pendents sense prova individual de quina original rectificaven ni del motiu/mode. No fer importacions amb simples candidates per `factura_relacionada`. Altres pendents: 495 orígens de factura sense vincle, cinc dates, 49 atribucions econòmiques i bytes PDF originals.
- **Estructura #1410:** cap taula nova; claims `historical_invoice_legacy_coverage` i ledger/backfill canònics via MigrationRunner, sense alterar #1410.
- **Validació:** falta MySQL8 `sif_test*`, rollback real, reintents concurrents, postflight, cura de documents i E2E. No fer merge ni desplegar.
- **Integració git:** #870 té molta divergència respecte `main` (171 commits ahead, 3.630 behind segons compare). Dels 15 camins crítics inspeccionats, l'única divergència simultània observada al merge-base és `00-control/01-governanca/registre-decisions.md`; l'API compare només retorna els primers 300 camins de main i **no és una auditoria exhaustiva** dels conflictes. No rebasar/fer merge sense resolució i validació de la branca.
