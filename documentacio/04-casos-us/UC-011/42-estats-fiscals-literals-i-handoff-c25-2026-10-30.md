# UC-011 · Dossier 42 — estats fiscals literals i handoff econòmic C25

**Data:** 30/10/2026. **Fonts:** PR #870 (owner fiscal/econòmic), PR #1410 (esquema/migracions generals, continuació C25) i PR #1432 (composició de preflight, base encara C23). **ESTAT: DRAFT / NO-GO fiscal i operatiu.**

## 1. Reforç de comprovacions de literals fiscals al preflight UC-011

A MySQL una col·lació sense distinció de caixa pot considerar equivalents `historical` / `HISTORICAL`, `migracio` / `MIGRACIO`, `no_verifactu` / `NO_VERIFACTU`, `r4` / `R4` o un mode de rectificació en minúscules. La mateixa equivalència per comparació SQL **no acredita que els bytes de procedència siguin canònics**.

S'han reforçat, dins els **15 grups existents** de `HistoricalInvoiceLegacyCoveragePreflight`, les expressions amb `CAST(COALESCE(...,'') AS BINARY)` i literals explícits per a:

- `factura`: estat històric, canal de migració i estat AEAT, tant des de les relacions d'origen com des dels claims.
- `factura` R: estat, canal, sèrie R, tipus R1–R5 i estat AEAT.
- Originals de R: estat, canal, estat AEAT i sèries A/D.
- `factura_rectificacio.MODE_RECTIFICACIO`: `DIFERENCIES` o `SUBSTITUCIO`.

Es mantenen els controls `NULL` i de UUID literals, els vincles R amb múltiples originals, els imports, la numeració fiscal, el text lliure de motiu i les regles aprovades. No s'ha modificat cap SQL canònic, DDL, ledger o `MigrationRunner`.

**Blobs Git comprovats:** propietari `0940dd948a39f06f407c55c75b836b517ffca40a`; integració C23 `d8bbd6a582d354f4a93e0d39b7b5d4fed5adcd9d`. Els 15 SQL de bloc i el codi de `readyForControlledImport()` són **byte-idèntics** entre owner i integració. El lector de #1410 `MigrationReadOnlyPdo` es manté amb el blob canònic `d9b20a665972abf0f0ba0b160d9c262ec3226887`; SQL de la migració UC-011 segueix `60f5281411f27442afe8833560b9d01886fac6db`.

Els runners fake-PDO tenen ara **49 casos definits** a #870 (blob `3f716ece56bb4a3d3861e4df884c68ad55937bbe`) i **50** a #1432 (blob `87d41f9db1900d8fae9d4f74bcb5844f995108a1`), amb els fragments i el cas R de modalitat actualitzats. **No s'han executat aquests runners PHP complets amb el checkout actual, ni MySQL8.**

**Proves executades en aquest increment:** 11/11 en Python 3 + SQLite `:memory:`, simulació acotada de `NOCASE` vs bytes exactes. El fitxer del test `scripts/migration/tests/test_uc011_fiscal_enum_literal_probe.py` té blob Git **idèntic** al local `24588fe92781bc7ca25bbd611a2048390e1b7d91`. 16/16 comprovacions **estàtiques de codi GitHub** correctes en la comparació de predicats, no proves PHP/MySQL. Reexecutat en el runtime local el runner existent `run-uc011-claims-sqlstate-no-db.php`: **16/16 PHP PASS**, blob del repositori de claims `dac5141b9deb7890f04706b1e02225edd2c6acb1`. Cap d'aquestes proves valida la semàntica completa de MySQL8 ni el servei d'importació real.

## 2. C25 — SUPERADA PARCIALMENT la retenció del manifest de C24

La PR estructural [#1410, continuació C25](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/4bd-migracions-incrementals-2026-10-29/documentacio/05-bases-de-dades/MIGRACIO-TRANSPORT-I-REVISIO-IDENTITAT-UC011-2026-10-30.md) corregeix el criteri de transport, no les identitats materials.

La C24 considerava bloquejants de *transport* cinc DNI amb espai inseparable U+00A0 i un DNI amb tabulador U+0009. El lector propietari `HistoricalStudentHistorySourcePreflight`, però, no exigeix equivalència amb `UPPER/TRIM` de MySQL: admet aquests literals sense alterar-los i conserva identitats no qualificades com a grups individuals de revisió. C25 separa les **dues categories observacionals** de les fallades reals de transport (esquema, claus, imports exactes, pins, continguts i publicació); tots els errors desconeguts continuen bloquejant.

**Estat acreditat a C25** (documentació i rebuts del propietari estructural, no execució nova d'aquest torn): manifest de les 5 projeccions preparat, `exit 0`, estat `PREPARED_OWNER_SOURCE_INPUTS_DATA_REVIEW_REQUIRED` i CSV de 118.703 inscripcions, 63.977 factures, 77.244 relacions filtrades, 12.056 moviments de pagament i 12.056 assignacions. Conserva 284.182 files d'origen al sidecar privat, incloses les 146 relacions no incloses al CSV. El lector `SourcePreflight` accepta tècnicament 118.703 inscripcions en 42.099 grups; identifica **81 files d'identitat no qualificada**. Les 81 no són les sis observacions de transport, ni un cens de persones.

**9/9 pins Git dels fitxers propietaris del reconstructor econòmic** verificats contra #870 a partir del contracte C25 `uc011_student_history_handoff_contract.json` (blob `1237167e804cb9724e5e8bb09018ff64264f0bc4`). El canvi de HEAD de #870 és a altres fitxers, no als 9 del contracte.

**No hi ha identitats corregides, cap importador executat ni validació fiscal implícita.** El manifest C25 és transport, no autorització de dades. Les sis observacions documentals segueixen en revisió (els cinc U+00A0 no permeten deduir una lletra de control; el cas TAB té una coincidència de DNI candidata amb noms/correus diferents). El dossier 41 i el seu resultat REVIEW/exit 2 són **evidència històrica de C24**: la conclusió que el manifest no es podia preparar per aquests dos codis queda **SUPERADA PARCIALMENT per C25**, no els altres bloquejos.

## 3. Integració i NO-GO actual

- #1410 ha avançat fins a `03d523a7705efe3dc6fbd2ac709fa2dcb978ac29` (C25). #1432 encara es basa en C23; cal reconciliar els deltes C24/C25 i tornar a executar la composició després.
- Resten pendents els runners PHP fake-PDO 49/50, recuperació sense BD i MySQL8 real descartable, concurrència, hash del ledger i destí actual.
- La revisió fiscal individual de les **293 R**, **81 A no-SL**, **49 CHARGE sense atribució individual acreditada**, cinc dates discrepants i els originals immutables no ha desaparegut. Les **121 A-SL** continuen excloses; els 17 àlies no s'han de duplicar.
- `ready_for_owner_source_preflight=true` de C25 és només font preparada; `ready_for_import`, `eligible_for_import`, `application_allowed`, `command_enabled` i `invocation_allowed` són **false**.

**Cap SQL sobre BD real, DDL/DML fiscal, claim persistent, factura, pagament, remissió AEAT, FTP, merge o desplegament s'ha fet en aquesta continuació.**

[Evidència tècnica sanititzada](../../05-proves-i-evidencies/UC-011/2026-10-30-enum-literality-and-c25-readiness.json).

## Addició de QA — MySQL8 sintètic i diagnòstic SELECT-only (30/10)

El runner integrat `sif/tests/run-historical-identity-recovery-mysql.php` afegeix quatre casos sintètics, **definits però no executats**, per exigir rebuig de `no_verifactu`, `historical`, `r4` i `diferencies` quan el contracte fiscal requereix els literals exactes; blob Git `186337c8290e97a164de88a10b94ae29e11d8854`. S'executaran només en laboratori aïllat amb socket i UUID de servidor verificats. No substitueixen la revisió material de les 293 R pendents.

El nou diagnòstic [`2026_10_30_uc011_fiscal_literal_tokens_readonly.sql`](../../../sif/database/diagnostics/2026_10_30_uc011_fiscal_literal_tokens_readonly.sql) conserva **tres SELECT agregats, sense identificadors ni dades personals**, per comptar variants dels estats/canals de les factures, els tipus fiscals R i els modes/estats de les originals. Blob `7f77d97a4690be1ef46a9c32c606d9fd65e08827`; **no executat** sobre MySQL.

Nou contrast de codi GitHub **10/10 invariants estàtics PASS**: mateixos 15 blocs SQL i funció readiness en #870/#1432, runners 49/50 casos definits, quatre fixtures de MySQL8 presents, tres SELECT read-only i DDL canònic sense canvis. Aquestes 10 comprovacions són estàtiques; no comptar-les com a proves de runtime ni autorització fiscal.
