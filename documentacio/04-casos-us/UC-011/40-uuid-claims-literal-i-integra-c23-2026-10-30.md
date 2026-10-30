# UC-011 · 40 — UUID literal de claims i integració C23 del migrador

**Data:** 30/10/2026. **Fonts vigents:** #870 owner funcional / #1410 owner DDL, ledger i MigrationRunner / #1432 integració DRAFT. **NO-GO d'aplicació fiscal.**

## Què s'ha incorporat

1. La [PR #1432](https://github.com/orgmeriemprismacat-del/verifactu/pull/1432) incorpora el HEAD C23 de #1410 `0695418a536dcb4d5d6a40e72748f667c84e1b99` per un **commit merge real de dos pares** `bed4d76c923941633a4bd43d2e49f03af2dfdf83`. Es conserva un únic MigrationRunner i un únic ledger. La PR queda DRAFT i es modifica **només la branca d'integració**, mai main.
2. Es reforça el **mateix** grup `claim_relation_or_payload_mismatch` en l'owner #870 (blob `109a918ed9835e239cd70cf475170f324d4b871f`) i en la integració amb transport de lectura C23 (blob `543a4a6a1f971bb01f0e4984621d0d52aea8e1f3`). A més de la igualtat compatible amb l'índex/MySQL, es requereix `CAST(claims.UUID_FACTURA AS BINARY) = CAST(f.UUID_FACTURA AS BINARY)` i el mateix criteri per `fact_rels.UUID_FACTURA` contra el claim. Una FK o JOIN que emparella per col·lació case-insensitive **no acredita identitat de bytes**. No canvien taules, índexs, imports ni numeració.
3. Regressions `run-uc011-coverage-inspect-fake-pdo.php`: **39 casos definits** a #870 (blob `49e7200767945ca534add59f12b855ac0894fc89`), **40 casos definits** a #1432-C23 (blob `72f0dc269121ddc60c5ab76cffffbe85e1514688`). Les dues assercions noves busquen els fragments exactes de la consulta; **no acrediten execució MySQL**.
4. El runner MySQL8 sintètic `run-historical-identity-recovery-mysql.php` a #1432 (blob `3bf279529bffbefc5acedb8aa4119810bfd8273b`) incorpora el cas 'case-variant UUID inside an existing claim stays review' després del CREATE i abans del backfill. El servidor MySQL8 requerit per aquest runner **no està disponible en la sessió**: **prova definida i no executada**.
5. El test Python versionat `scripts/migration/tests/test_uc011_claim_uuid_literal_probe.py`, **blob Git exacte** `718174b907c3a10a4c0728dede05734427ffce34`, ha estat **executat localment 4/4 PASS** en SQLite `:memory:` amb `COLLATE NOCASE` i comparació `BLOB`, incloent UUID de claim modificat només en majúscules, UUID de la relació modificat i clau idempotent modificada. És **un model de regressió**, no MySQL8 ni prova del sistema.
6. Diagnòstic [SELECT-only i agregat](../../../sif/database/diagnostics/2026_10_30_uc011_claim_uuid_literal_readonly.sql) per a laboratori MySQL8 **després** d'existir la taula canònica de claims; blob `717c0a3d3d4e9aac7743948a3c7da1ad82089f67`. No retorna UUID, noms, NIF, imports ni files privades.

## Proves conservades i límits

A la prova local PHP del repositori de claims, blobs Git exactes, `run-uc011-claims-sqlstate-no-db.php` continua **16/16 PASS** en PHP 8.4.24 amb dobles PDO, i `php -l` dels dos fitxers retorna sense errors. Aquestes 16 comprovacions no s'han reetiquetat com a MySQL8.

Els **63.977** claims de l'assaig anterior eren projecció SQLite RAM de dumps del 28/10, no DDL ni inserció al SIF actual. **495 factures** sense lligam (293 R; 121 A-SL excloses; 81 A no-SL pendents), **49 CHARGE** ja assignats a factura sense origen d'alumne/prova bancària externa i **5 dates** encara requereixen revisió material; els **17 àlies** no es reimporten. Cap document original ni autorització fiscal individual s'ha obtingut amb aquestes proves.

**Revalidació estàtica sobre els HEADs GitHub:** 13/13 invariants PASS (15 grups byte-idèntics, readiness byte-idèntica, helper C23 i DDL canònic sense divergències, PR fusionable però DRAFT). Són lectures/comparacions de codi, **no l'execució de les suites PHP/MySQL**. Evidència JSON adjunta.

**Pendent abans de qualsevol GO tècnic:** execució real de 39/40 casos al checkout corresponent, suite read-only C23 i recuperació no-DB, laboratori MySQL8 amb comprovació de col·lacions, DDL i replay, snapshots simultanis i destí real. **Pendent abans de GO fiscal:** evidència original, custòdia, validesa d'emissor, modalitat/motiu R, beneficiari/banc i autorització individual.

**No s'ha executat** cap SQL sobre DEV/PRE/PROD, ni DDL, claim real, factura, CHARGE, ledger, AEAT, FTP, desplegament o merge a main.

## Regressió del propi harness de fake PDO: corregida

L'auditoria del runner ha identificat dues anomalies que haurien fet invàlida l'evidència si se n'hagués atribuït un PASS: (a) el cas d'una R incompatible cercava la forma antiga `rr.MODE_RECTIFICACIO NOT IN`, substituïda en el codi funcional per `COALESCE(rr.MODE_RECTIFICACIO, '') NOT IN`, i (b) el cas de claims inexistents injectava un error en el grup de *mismatch* de claims, **no en `unclaimed_legacy_sources`**. El cas `SELECT EXISTS` era massa genèric i podia alterar diversos grups alhora.

**Corregit en ambdós runners**, preservant-ne 39/40 casos definits: cada fixture sintètica de les cinc incidències comprova ara `blocking_count === 1` i el seu grup exacte amb recompte 1. S'ha fet un comprovador de correspondències de fragments contra tots els 15 SELECTs **5/5 PASS** sobre els blobs Git actuals. **Això és verificació estàtica de la injecció, no execució PHP completa ni MySQL.** Blobs actuals owner `49e7200767945ca534add59f12b855ac0894fc89` i integració `72f0dc269121ddc60c5ab76cffffbe85e1514688`.

Continua obligatòria l'execució dels runners complets, recuperació no-DB i MySQL8 amb el checkout coherents abans d'aprovar un GO. No s'han modificat contractes fiscals ni DDL en aquesta correcció de proves.

## Comprovació pre-DDL de UUID de procedència sense taula de claims

S'ha completat el cas de `nonhistorical_target`: el JOIN de `fact_rels.UUID_FACTURA` amb `factura.UUID_FACTURA` conserva l'ús d'índex compatible amb MySQL, però **ara comprova també els bytes amb `CAST(... AS BINARY)`**. Això evita que `ready_for_schema_migration` aprovi una procedència amb UUID discordants literalment abans de crear `historical_invoice_legacy_coverage`. El grup fiscal continua sent el mateix, sense modificar cap dels 15 noms.

Els runners fake-PDO defineixen dos estats complementaris amb taula de claims absent: (a) origen vàlid: estat `NOT_APPLIED` i `ready_for_schema_migration=true`; (b) procedència UUID casefolded: `nonhistorical_target=1`, `blocking_count=1` i `ready_for_schema_migration=false`. S'han comprovat **11/11 invariants estàtics** dels HEADs GitHub: SQL byte-idèntic owner/integració, lector C23, fixtures i DDL immutable. **No són 11 proves PHP/MySQL executades.**

**Blobs Git vigents:** owner preflight `109a918ed9835e239cd70cf475170f324d4b871f`, integració preflight C23 `543a4a6a1f971bb01f0e4984621d0d52aea8e1f3`; runners fake PDO `49e7200767945ca534add59f12b855ac0894fc89` (39 casos definits) i `72f0dc269121ddc60c5ab76cffffbe85e1514688` (40 casos definits). Execució completa/real i MySQL8: **PENDENTS**.
