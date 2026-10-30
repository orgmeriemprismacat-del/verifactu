# UC-011 · Dossier 41 — UUID literals de rectificatives i encaix del handoff C24

**Data:** 30/10/2026. **Estat:** PRs #870, #1410 i #1432 encara DRAFT; migració física/fiscal **NO-GO**.

## Rectificatives històriques R: claus literals, també amb múltiples originals

El grup canònic `historical_r_lineage_inconsistent_present` de #870 i #1432 comprova ara **igualtat byte a byte** (addicional a l'INNER/LEFT JOIN de MySQL) entre:
- UUID de `factura_rectificacio.UUID_FACTURA_RECTIFICATIVA` i el document R `factura.UUID_FACTURA`.
- UUID de `UUID_FACTURA_RECTIFICADA` i cada document original, sense col·lapsar originals múltiples.
- UUID del vincle `fact_rels` de cada original i el de la factura original.

S'han modificat exactament els dos preflights propietari/integració, **sense cap DDL, migrador nou ni hash de ledger**. Blobs actuals: owner `1fc98a47bff97feb6bc70b4ca1911499dab808f6`; integració C23 `4876749605d16e6d426552eebd28242b7e25c9c0`. Confirmat per lectura de GitHub: els 15 SELECTs i la funció de readiness són byte-idèntics entre ambdues branques. **6/6 comprovacions estructurals PASS**, no equivalen a execució MySQL.

Els runners fake PDO incorporen **3 assercions SQL**: **42 casos definits** a #870 (`0c2cc5912bbec0409c8afe4ca329874819ef3c8a`) i **43 casos definits** a #1432 (`68d074800fe91daebbbe9e36f22f6845c8eaef35`). **Les suites PHP completes encara no s'han executat**. En #1432 hi ha dos casos addicionals al runner real de recuperació MySQL8 amb UUID R/original només diferents per majúscules; blob `cb73540b87dd78ffb65d12dd9df760388a2895f1`, **NO EXECUTAT**.

**Prova efectivament executada:** `scripts/migration/tests/test_uc011_rectification_uuid_literal.py`, font local i fitxer GitHub mateix blob `eaea11a3b42877e90573a902aa1acbfb0d83114d`; Python `sqlite3` en memòria amb `NOCASE`/comparació `BLOB` — **5/5 PASS**. Detecta tres UUID casefolded i conserva vàlid el cas de dues originals. Aquesta equivalència de model **no certifica MySQL8**.

Diagnòstic agregat `sif/database/diagnostics/2026_10_30_uc011_rectification_uuid_literal_readonly.sql`: només SELECT, compta discrepàncies, no retorna identificadors, **no executat encara**. És important revalidar les 145 relacions R de l'snapshot anterior: no s'ha comprovat encara si algun UUID existent difereix literalment, encara que la classificació anterior fos coherent.

## Handoff C24 de #1410: propietari econòmic UC-011 sense duplicar-lo

La nova continuació C24 de #1410 (`fdf9a418182026cfaec9068f500115f749d0e21c`) prepara les cinc projeccions del contracte `UC011-HISTORY-EXPORTS-V1`, **però no invoca el reconstructor, no activa un writer ni genera factures o pagaments**. S'han comparat els **9 blobs Git** del seu contracte `uc011_student_history_handoff_contract.json` (blob `214ad0aad4ae1c0950d347000f68f5536ad198ff`) amb l'última branca owner #870: **9/9 coincidències**, malgrat que l'owner HEAD s'ha mogut. No hi ha derivació d'un nou esquema ni d'una segona implementació.

La prova documentada a C24 sobre dumps històrics queda en **REVIEW, exit 2**, per **5 DNI no ASCII** i **1 DNI amb diferència de tractament d'espais SQL/PHP**. No publicar cap DNI/ID privat, ni transformar-ne el valor automàticament per fer passar el manifest. Els cinc CSV privats són només materials de revisió i **no hi ha manifest acceptat ni autorització del consumidor**. Cal resoldre les sis incidències amb evidència de font i decisió expressa, més la simultaneïtat/frescor de snapshots.

## Bloquejos de sortida, separats

**Tècnics:** revalidar la composició #1432 respecte a C24 (la base havia avançat posteriorment al merge C23), executar 42/43 fake PDO PHP i la recuperació MySQL8 en un host descartable, postflights i snapshots frescos. **Fiscal/material:** revisió individual de 293 R, 81 A no-SL, custòdia d'originals, 49 cobraments sense atribució individual/prova externa i cinc discrepàncies de dates. Les 121 A-SL continuen excloses. **Cap DDL/DML real, ledger, nova factura/CHARGE, AEAT, FTP ni merge a main.**

[Evidència agregada sense dades personals](../../05-proves-i-evidencies/UC-011/2026-10-30-r-uuid-literal-c24-pins.json).
