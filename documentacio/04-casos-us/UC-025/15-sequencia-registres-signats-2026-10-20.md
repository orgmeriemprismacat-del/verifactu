# UC-025 — Seqüència de registres del CSV a l'API SIF (20/10/2026)

**Estat:** implementació defensiva de la mateixa branca #916 DRAFT; no integrada a main ni validada en hosting. Sense merge/rebase/DDL/FTP/activació de flags.

## Fets i font

- `main` reconsultat durant el lot: `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. #916 abans de la correcció: `49eebb3b8e23c0737059eee4fe653ac7c29e322f`.
- `TpvStatementParser::MAX_ROWS=5000` i perfil `REDSYS13-EXACT-V2`; la capçalera ocupa el registre 1. Els registres exclosos continuen comptant dins el màxim i deixen buits legítims en els números de font.
- L'API SIF signada comprova les files normalitzades, però abans d'aquesta correcció podia acceptar seqüències amb `source_line` repetit, no ordenat o fora del màxim físic del parser. Això podria generar diagnòstics persistits que no representessin cap CSV canònic complet.

## Contracte C-025-SIGNED-SOURCE-SEQ

- Després de normalitzar totes les files i **abans d'obrir transacció**, `assertSourceLineSequence` exigeix `source_line` enter, estrictament creixent i no superior a 5001. El valor 1 s'admet per compatibilitat amb clients signats que indexen des d'1; el parser INTRANET produeix 2..5001.
- Les files exclosos provoquen salts legítims: `2,4,7` és vàlid; `2,2`, `4,3` o `5002` tornen 422. La validació també s'aplica als reintents idempotents; no es crea `reconciliation_run/item` si falla.
- No es canvia el format del CSV, la clau de revisió, `reconcile.php` propietat de #927, la BD, el pagament, les factures o la custòdia.

## Proves i límits

- `TpvReconciliationContractTest::testSourceLineSequenceRejectsForgedOrReorderedFileRecords` afegeix cobertura de seqüència.
- `sif/tests/run-uc025-source-sequence-no-db.php` executa el mètode pur via Reflection sense MySQL ni HMAC.
- Proves d'entorn i MySQL mantenen NO EXECUTAT expressament; això no certifica que el format bancari real sigui el mateix que el perfil 13 columnes.
- **SUPERADA PARCIALMENT** la suficiència de la validació individual de `source_line` descrita al dossier 10; el seu històric es conserva.


## Proves executades — 20/10/2026

**10 PASS / 0 FAIL**, PHP CLI 8.4.24, al mètode `assertSourceLineSequence()` extret textualment en una classe mínima; 2 `php -l` PASS. El runner copiat de GitHub té blob `eb911f11adb81776f52a8724e24cfc0c8c75382d`, verificat localment via `git hash-object`. **NO EXECUTAT** el servei de producció íntegre ni el test unitari amb autoload oficial, perquè el PHP local no disposa de `mbstring` ni `pdo_sqlite`; no sumar aquests PASS als E2E. [Evidència JSON](../../05-proves-i-evidencies/UC-025/2026-10-20-source-sequence-local.json).
