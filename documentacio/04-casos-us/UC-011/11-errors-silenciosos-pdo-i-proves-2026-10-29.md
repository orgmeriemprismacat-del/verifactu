# UC-011 — Rebuig explícit de fallades SQL silencioses i conciliació de la cadena històrica

**Data:** 29/10/2026. **Responsable del codi:** PR #870 (branca `fix/uc011-audit-payload-boundaries-20261014`). Baseline auditat `main@bb95be488c51ab96be01252af434f083fad696b6`. PR estructural concurrent `#1410@2db11b81894962296133344161753720915a45ed`. Aquest lot **no incorpora DDL ni modifica la PR #1410**.

## Defecte i risc

El repositori fiscal històric tenia `execute()` sobre `factura`, `factura_linia`, `fact_rels` i `factura_documents` sense comprovar que retornés `true`. `HistoricalInvoiceLegacyCoverageRepository::claim()` tampoc validava el resultat de l'INSERT; les consultes de claim/idempotència i les dels originals rectificats podien retornar `false` sense llançar excepció si el PDO no feia `ERRMODE_EXCEPTION`. `HistoricalInvoiceLegacyCoveragePreflight::count()` feia `(int)$stmt->fetchColumn()`: un `false`, `0.5` o una cadena exponencial podrien convertir-se a zero bloquejos.

La configuració estàndard `ConnectionFactory` sí que utilitza `PDO::ERRMODE_EXCEPTION`, però **la seguretat transaccional no pot dependre exclusivament d'aquesta configuració** ni assumir que totes les connexions futures/fakes la mantenen. Un fals positiu d'escriptura o una lectura de claim fallida pot conduir a factures incompletes, reintents equivocats o diagnòstics sense bloquejos.

## Correccions a la implementació canònica

1. `HistoricalInvoiceMigrationRepository`: exigeix `PDOStatement` i `execute() === true` en cerca d'idempotència i en cada INSERT de capçalera, línia, relació i document. Qualsevol fallada rebutja amb `SifException::unavailable` (503) i provoca el rollback del `TransactionRunner`.
2. `HistoricalInvoiceLegacyCoverageRepository`: mateix criteri en claim INSERT i cerca `FOR UPDATE`; no retorna un claim inexistent si el SELECT ha fallat.
3. `HistoricalInvoiceRectificationLinkRepository`: comprova preparació i execució en consulta de l'original, prova d'àlies D `sif_audit_event`, relacions `fact_rels`, vincle preexistent i INSERT `factura_rectificacio`. Mateixa transacció, sense reemetre.
4. `HistoricalInvoiceMigrationPreflight`: comprova preparació i execució dels SELECT de numeració/seqüència, de forma que una lectura fallida no equival a «número disponible».
5. `HistoricalInvoiceLegacyCoveragePreflight`: exigeix COUNT(*) no negatiu i **enter estricte**, sense fraccions, exposicions, booleans o desbordament. Un `fetchColumn() === false` ja no es converteix a zero. No posa el migrador en mode GO per cap error SQL.
6. El motor economic `HistoricalStudentEconomicReconstructor` continua una **projecció read-only**: `MIGRACIO` no acredita moviment bancari; `authoritative_pending_balance_cents` continua `null`.

Cap d'aquests canvis crea una nova font fiscal, una altra taula de claims ni un servei d'emissió. Les rectificatives R requereixen original, UUID, motiu i mode revisats; els àlies D continuen vinculats per `SOURCE_ID + UUID`.

## Proves locals i SHA

| Categoria | Estat | Evidència |
|---|---|---|
| `HistoricalInvoiceLegacyCoverageRepository` | **8/8 PASS** local PHP 8.4.24, FakePDO | `git hash-object` sobre fitxer executat = blob GitHub `2d89ead1df3b64d68a693a2f551cff8c6e61584a`; `SifException` = `666b776e462322f5112b52908a178e9a026cc979` |
| `HistoricalInvoiceMigrationPreflight` | **9/9 PASS** local PHP 8.4.24, FakePDO | Fitxer executat idèntic al blob GitHub `26e7246eecf0cd423b706372a2254a04b2de9223`. Inclou fallades `prepare` i `execute` i casos de col·lisió/checkpoint |
| Regressions combinades 18 casos de fals retorn PDO | **VERSIONADES, NO EXECUTADES AQUEST TALL** | `sif/tests/run-uc011-pdo-false-returns-no-db.php`; exigeix tots els 18 casos |
| Inspector de claims amb dades SQL no enteres | **VERSIONADA, NO REEXECUTADA AQUEST TALL** | `sif/tests/run-uc011-coverage-inspect-fake-pdo.php`, ampliada a 14 casos `false,0.5,1e0,overflow,-1` |
| MySQL 8, transaccions i concurrència | **PENDENT ENTORN REAL DE PROVES** | Només `sif_test*` efímera, després de preparar els guards de migració canònics i perfil #1410 |

Els scripts de proves locals `claim_test.php` i `preflight_test.php` es van executar sobre còpies locals amb el **mateix hash de Git** de les classes de producció; no són una execució del runner integral de GitHub. Els tests integrals addicionals `testHistoricalRectificationPersistsReviewedOriginalAndReusesItOnce` i `testHistoricalPaymentDatePersistsWithoutProvingPayment` estan **versionats però no executats amb MySQL**.

## Bloquejos i matriu operativa

| Front | Estat després d'aquest lot | Bloqueig restant |
|---|---|---|
| Importador SIF i camps decimals/idempotència | **Implementat, guardat** | Suite real MySQL8 i hashes històrics complets |
| Claims `historical_invoice_legacy_coverage` | **Guards de lectura i escriptura complets** | DDL+backfill+ledger canònic i prova de l'estat físic; propietari #1410 / MigrationRunner |
| Aliases d'arxiu D | **Identitat SOURCE_ID/UUID prioritzada** | Validació material de l'aprovació dels 17 casos en entorn actual |
| Rectificatives R | **Camí A→R i replay integrat en codi** | 293 R sense mode/original acreditats; proves MySQL |
| Factures pendents | **Classificació read-only** | 495 orígens sense factura SIF al tall; 121 SL, 3 duplicades, resta revisar per emissor i evidència |
| Dates i cobraments antics | **Dates documentals propagades, no CHARGE** | 5 divergències `DATA_PAGAMENT`, 49 assignacions individuals per revisar, moviments bancaris reals no acreditats |
| Documents PDF antics | **No es presenta PDF regenerat com a original** | Prova d'origen, renderer/versionat i custòdia privada |

**NO-GO de migració fiscal:** no s'ha modificat `sif_dev`, `factures`, `fiscal_queue`, hash fiscal, `payment_transaction`, PDF, permisos, flags ni cap altre servidor. PR #870 continua DRAFT, no fusionada.

## Referències

- [Dossier de precisió, claims i proves anteriors](10-preflight-claims-entrades-cli-2026-10-29.md).
- [PR #1410, matriu SIF i procediment consolidat](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410).
- [PR #870 i proves versionades](https://github.com/orgmeriemprismacat-del/verifactu/pull/870).
