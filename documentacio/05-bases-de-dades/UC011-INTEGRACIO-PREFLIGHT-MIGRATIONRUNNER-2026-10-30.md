## Actualització 30/10 — 207 PHP i SQLSTATE en recuperació

La candidata #1432 incorpora ara les dues correccions de #1410 als guards compartits: `DirectTriggerMetadataVisibility` (blob `90138723e70275938db8b43508291ec565868759`) i `HistoricalInvoiceIdentityMigrationRecoveryGuard` (blob `25ae8a19f36464bda91b9a0d252a5ffb917fd5ce`). Ambdues exigeixen `SQLSTATE='00000'` després de llegir metadades, prevenint falsos positius amb PDO silenciós. Es conserven els mateixos SQL i el mateix MigrationRunner.

**Actual HEAD:** #1410 `0f7e10a99743b27567215b4638c6c358f2211268`; #1432 `ca48380b3df36713baac7a0ee0578b9c53030c6c`, merge real dos pares, **0 behind, set fitxers de diff, DRAFT**. En la prova negativa del guard de recuperació, el codi antic feia **52 PASS/1 FAIL** i el nou passa el mateix cas. La suite completa integrada de recuperació dona **56/56 PASS** (quatre escenaris afegits de SQLSTATE); la de triggers **13/13 PASS**. Amb les altres tres suites, total **207/207 PHP local** sobre blobs Git verificats, sense connexió a MySQL.

La branca #1410 adapta quatre fixtures antigues per a `errorCode()`; **les suites UC010 no s'han executat íntegrament**. **NO-GO:** tests físics MySQL8 de DDL/claims/replay, destí actual, custòdia i revisió fiscal. [Dossier 45](../../04-casos-us/UC-011/45-sqlstate-recuperacio-claims-i-207-php-2026-10-30.md) · [rebut JSON](../05-proves-i-evidencies/UC-011/2026-10-30-php-207-recovery-sqlstate-evidence.json).

---

> **ESTAT VIGENT 30/10 — C26:** la PR #1432 incorpora **per merge amb dos pares** la branca de #1410 fins a `b97fea8cb561e1a74b7428770bc5e2fd6435fb1e`, commit [`4344aa4ddc9cb465a436e6159c4afd1c881d2de1`](https://github.com/orgmeriemprismacat-del/verifactu/commit/4344aa4ddc9cb465a436e6159c4afd1c881d2de1). GitHub informa zero commits de retard, `mergeable=true`, **DRAFT**, no fusionada a `main`. Els set fitxers funcionals propis de la PR continuen els únics del diff amb C26. **C24/C25/C26 estan INTEGRATS al codi**, però no executats a MySQL ni al hosting; les notes històriques que diuen que la base és C23 estan **SUPERADES per aquest apartat**.

> **C25 de l'owner estructural, 30/10/2026:** #1410 ha avançat a C25 (`03d523a7705efe3dc6fbd2ac709fa2dcb978ac29`): transport del read-model UC-011 compatible amb els sis DNI observats, **sense normalitzar-los** ni autoritzar dades/fiscalitat. #1432 continua basada en C23 i no conté encara C24/C25. El preflight owner/integració incorpora nous `CAST(... AS BINARY)` per estats/canals/enum fiscals; 15 SQL i readiness idèntics, 49/50 casos fake-PDO definits però NO executats; MySQL8 NO-GO. [Dossier owner 42](../../04-casos-us/UC-011/42-estats-fiscals-literals-i-handoff-c25-2026-10-30.md).

> **ACTUALITZACIÓ 30/10 POST-C23:** base #1410-C23 fusionada a la branca d'integració amb commit de dos pares `bed4d76c923941633a4bd43d2e49f03af2dfdf83`; PR #1432 en estat DRAFT i `mergeable=true` a la fotografia de revisió. Preflight integrat `543a4a6a1f971bb01f0e4984621d0d52aea8e1f3`, owner #870 `109a918ed9835e239cd70cf475170f324d4b871f`. Els **15 predicats i readiness** són byte-idèntics; UUID claim/factura/relació s'exigeixen també en comparació binària. Fake-PDO owner 39 / integració 40 casos definits **NO EXECUTATS**; cas MySQL8 additiu definit **NO EXECUTAT**; 4/4 test SQLite conceptual i 13/13 comparacions estàtiques PASS. No s'ha tocat main, DDL, ledger ni dades.

# UC-011 — Integració del preflight fiscal estricte amb el MigrationRunner existent

> **ESTAT VIGENT C23 (substitueix les fotografies intermèdies d'aquest document):** classe composada `0cfa371cbddd9b76a66a3215b01df2c5203a9cda`, lector estructural canònic `d9b20a665972abf0f0ba0b160d9c262ec3226887`, 15 controls SQL i readiness iguals a #870, fake-PDO 40 casos definits no executats (`66f0c8e859eb3e716ca7938abc85f79d54172dee`). Base #1410 C23 avançada; falta rebase, suites i MySQL8; **DRAFT, NO-GO**.

**Data:** 30/10/2026. **Branca candidata:** `integration/uc011-strict-preflight-1410-20261030`. **Base immòbil inicial:** PR #1410 `cfe5eb3ac2688d1285f6f1ac0ca63c5290989ce6`. **Font funcional:** PR #870 `fix/uc011-audit-payload-boundaries-20261014`.

## Abast efectivament integrat

El fitxer `sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php` és **exactament el blob Git** `2af6198a5da3ba370a0a1f12d4976daf14882a96` de la PR #870, sobre el contracte físic de la PR #1410. Conservar una sola classe i una sola via de claims. No crear una taula alternativa de cobertura, un altre importador ni un segon ledger.

Aquesta versió preserva les comprovacions originals de #1410: claims, unicitat d'identitat, SQL de `sif_schema_migration`, migració canònica, hash registrat i classificació del destí. Afegeix tres grups materials bloquejants:

1. `historical_line_source_mismatch_present`: les línies de factures històriques amb procedència `HISTORIC_WEB_FACTURES` han d'enllaçar exactament amb la seva relació fiscal/origen.
2. `historical_r_without_lineage_present`: les R històriques sense vinculació a cap original queden bloquejades.
3. `historical_r_lineage_inconsistent_present`: bloquejar originals inexistents o incompatibles, sèrie, estat AEAT, modalitat, motiu o procedència indeguts.

Alhora `tableExists`, consultes de comptadors i lectura del SHA del ledger comproven `prepare/execute` i `PDOStatement::errorCode() === '00000'`: cap SQL erroni que retorni 0 o una cadena aparentment vàlida pot aprovar una importació.

**Integració amb l'únic MigrationRunner:** no s'ha modificat `sif/src/Database/MigrationRunner.php`, ni `sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php` ni cap SQL original. Ambdós referencien el mateix nom de classe; aquesta candidata incorpora la versió estricta al mateix path. La qualificació física existent (taula InnoDB, columnes, claus, CHECKs, triggers, hash canònic) continua governada per #1410.

## Regressions incloses en aquesta candidata

- `sif/tests/run-uc011-coverage-inspect-fake-pdo.php`: 23 casos de classificació, 503/SQLSTATE, ledger i grups de bloqueig. Aquest runner ve del blob de #870 `dfda741c3a3ecaf6eae36dd446c9b18a6dc44ba4`.
- `sif/tests/run-uc011-coverage-readiness-no-db.php`: 17 casos purs de preparació d'importació. Aquest runner ve del blob de #870 `7f24aa83840c407ca127e986892b950f5a06c964`.
- `sif/tests/run-historical-identity-recovery-no-db.php`: fixture existent de #1410 adaptada per reconèixer els tres SELECT EXISTS nous i retornar SQLSTATE net; afegeix casos que impedeixen superar el guard quan hi ha R sense originals, originals incompatibles, línies sense SOURCE_ID o SQLSTATE erroni.
- `sif/tests/run-historical-identity-recovery-mysql.php`: fixture MySQL 8.0.40 de #1410 corregida perquè modelitzi les columnes fiscals `factura.ESTAT_AEAT`, `TIPUS_SERIE`, `TIPUS_FACTURA`, `factura_linia.SOURCE_ID` i la taula `factura_rectificacio` que el nou preflight consulta. Els INSERT de fixtures passen a declarar columnes explícites. Es conserven els límits `migration_lab_*`, server UUID i mysql socket esperats. S'hi afegeixen tres casos bloquejants amb dades *sintètiques*.

### Comprovacions exigides abans de preparar un merge

En checkout coherent d'aquesta branca, amb PHP CLI 8.4:

```sh
php -l sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php
php -l sif/tests/run-uc011-coverage-inspect-fake-pdo.php
php -l sif/tests/run-historical-identity-recovery-no-db.php
php -l sif/tests/run-historical-identity-recovery-mysql.php
php sif/tests/run-uc011-coverage-inspect-fake-pdo.php
php sif/tests/run-uc011-coverage-readiness-no-db.php
php sif/tests/run-historical-identity-recovery-no-db.php
```

La suite MySQL requereix un **laboratori MySQL8.0.40 aïllat i descartable**, amb `PRISMA_IDENTITY_RECOVERY_MYSQL_SOCKET` i `PRISMA_IDENTITY_RECOVERY_SERVER_UUID` fixats a la màquina de laboratori. Només llavors:

```sh
php sif/tests/run-historical-identity-recovery-mysql.php
```

Aquestes ordres són instruccions reproduïbles, **no una afirmació que s'hagin executat en aquest nou checkout**. Els PASS dels SHA anteriors de #870 i #1410 no es transfereixen a aquesta combinació.

## Criteri d'acceptació i frontera fiscal

**Status d'aquesta branca:** CANDIDATA INTEGRADA DE CODI, NO desplegable encara. El 95/95 de reconstrucció econòmica, 23/23 de numeració i 19/19 de paquet privat R de #870 proven mòduls separats, no la BD real després del merge.

La migració real de UC-011 continua en NO-GO fins que es compleixin tots els elements següents:

- VALIDACIÓ MySQL8 de la combinació i replay/rollback; classificació exacta de les migracions presents, `sif_schema_migration` i origen/claims.
- Revisió fiscal documental **individual** de les 293 R, 495 factures històriques sense vincle SIF, 49 atribucions econòmiques ambigües i cinc discrepàncies de dates. Cap mode/motiu R ni CHARGE s'infereix dels dumps. No reimportar els 17 àlies D.
- Custòdia verificable dels originals (bytes/SHA-256 en ubicació privada, sense PDF històric inventat).
- Snapshot coherent GESTIO/SIF/WEB/INTRA, restauració de prova i conciliació de saldos sense deute fictici.
- Reconciliació selectiva dels 21 fitxers compartits divergents de #870 amb el `main` vigent i acceptació formal d'entorn.

**No executat:** DML/DDL, backfill fiscal real, AEAT, emetre o reemetre factura, CHARGE/REFUND, flags, FTP, merger a main, desplegament.

Aquesta branca s'ha d'utilitzar només per revisar el contracte de preflight amb #1410, sense afegir-hi treball propietari d'altres UCs, sense canviar l'ordre de migracions o hashes històrics i sense suplantar cap decisió fiscal pendent.

## Actualització 30/10 — cap aprovació amb un informe parcial

S'ha trobat una condició de **fals positiu estructural** en `readyForControlledImport()`: podia acceptar un `blocking_group_counts` no buit amb quatre zeros i ometre els tres grups de rectificatives i línies. En aquest cas `blocking_count=0` no acredita que els SELECT essencials s'hagin executat. Aquesta és una manca de completitud de contracte, no prova d'un defecte al dump original.

**Corregit en #870 i en aquesta #1432 amb el mateix SHA de blob** `ae2d11af240c4c7bf62dddaa3de9ec1824db96d8`: comprovació de presència de **15 claus canòniques** (identitat, claims, R, línies, números i procedència) abans de permetre la preparació de l'import. `run-uc011-coverage-readiness-no-db.php` fa ara servir la matriu completa de claus, i afegeix quatre casos de grup obligatori omès; blob a les dues branques `daeade9779d0fd70f83db765bb0dcafab120b737`, **21 casos definits**.

**Proves d'aquest increment:** publicat i inspeccionat per SHA, **no s'atribueix PASS nou fins a executar el runner amb aquests blobs**. La PR d'integració continua DRAFT. Sense MySQL8 combinat, cap DDL/import, merge a #1410 o #870, ni desplegament. Reexecutar `run-uc011-coverage-readiness-no-db.php`, `run-uc011-coverage-inspect-fake-pdo.php` i els dos runners de recuperació de #1410 abans de proposar fusió.

## Actualització final de l'abast provat, 30/10 — 32 omissions i 63.977 claims simulats

La classe owner #870 i candidata #1432 continuen tenint el mateix blob Git `ae2d11af240c4c7bf62dddaa3de9ec1824db96d8`. El runner compartit s'ha reforçat perquè provi l'absència de **cadascun dels 15 grups de comprovacions**, més els 17 casos històrics: **32/32 comprovacions PASS i exit 0**, amb PHP 8.4.24, runner exactament `95afe1ede7b5aabb421d620535f721ecee95e2b4`. **Precisió d'evidència:** el runner s'ha executat sobre els dos mètodes de decisió fiscal (`readyForControlledImport` i `hasAllBlockingGroups`) extrets byte per byte de la classe original, no sobre la classe completa `inspect(PDO)`; aquesta última i el seu SQLSTATE depenen de proves separades.

En paral·lel s'ha fet un *backfill* de laboratori dels **63.977 orígens històrics** del dump tècnic congelat, amb una taula temporal d'identitats **en SQLite RAM**: 63.977 claims, zero divergències i reintent duplicat rebutjat per UNIQUE. **NO equival a executar el backfill canònic MySQL8, ni a un ledger aplicat o imports fiscals**. Fonts de prova SIF i GESTIO de 28/10 separades per aproximadament tres minuts. [Dossier owner 38](https://github.com/orgmeriemprismacat-del/verifactu/blob/fix/uc011-audit-payload-boundaries-20261014/documentacio/04-casos-us/UC-011/38-simulacio-claims-i-llistes-revisio-2026-10-30.md) i [evidència de 169 comprovacions locals amb limitacions](https://github.com/orgmeriemprismacat-del/verifactu/blob/fix/uc011-audit-payload-boundaries-20261014/documentacio/05-proves-i-evidencies/UC-011/2026-10-30-revalidacio-118-19-32-i-worklists.json).

**Continuen no executats:** runner complet de cobertura `run-uc011-coverage-inspect-fake-pdo.php` (23 casos definits), recuperació integral de #1432 amb PDO/MySQL8 real, i postflight contra l'entorn SIF. Les 293 R, les 81 A no-SL, les 49 assignacions, els 17 àlies i cinc dates continuen sense autorització de transformació. No fusionar #1432 a #1410, ni aplicar una migració fiscal a DEV, PRE o PROD fins a revisar aquests elements.

## Actualització tècnica final del 30/10: tres valors SQL i claus literals

El preflight propietari #870 i el consumidor #1432 han quedat **sincronitzats a un únic blob Git** `4940b1a2cb303bee4cba3ddddd9443bda546af8a`. Es detecten els `NULL` d'estat fiscal, tipus/modalitat/motiu de R, relacions d'origen i dades de claims que abans podien escapar als `<>` o `NOT IN` de MySQL. `SOURCE_TYPE` i `IDEMPOTENCY_KEY` de claim es comparen byte a byte, per evitar falsos positius de col·lacions tolerants. El runner fake-PDO canònic ara defineix **35 casos** (23 previs + 12 fragments SQL); blob `f1e757e56d1a04c75dab5c996145b805a7ea1d6a`. **No s'ha executat aquest runner complet en aquest HEAD, ni MySQL8**.

La capa de claims individual de #870 comprova ara SQLSTATE després de `INSERT` i `fetch` en `ERRMODE_SILENT` (blob `dac5141b9deb7890f04706b1e02225edd2c6acb1`). Un runner nou versionat en #870, `sif/tests/run-uc011-claims-sqlstate-no-db.php`, s'ha executat localment amb el blob exacte i `SifException`/autoload Git exactes: **16 PASS / 0 FAIL**, PHP 8.4.24, *PDO simulat*. No modifica el contracte de DDL o `MigrationRunner` de #1410.

Dossier/registre sanititzat de l'owner: [UC-011 39](../../04-casos-us/UC-011/39-sql-null-i-claims-pdo-2026-10-30.md). **Segueixen DRAFT/NO-GO** fins a les proves de MySQL8 de la composició, revisió fiscal documental dels pendents, snapshots actuals, preservació de claims i autorització expressa. Cap base de dades ni ledger real modificat.

## Rectificació de la fotografia anterior: integració del transport C23 de #1410

L'owner estructural #1410 ha avançat fins a la continuació C23 (HEAD observat `0695418a536dcb4d5d6a40e72748f667c84e1b99`) i el seu `MigrationReadOnlyPdo` és el transport canònic per a `SELECT` i `COUNT`, amb SQLSTATE i resultats validats. **Això substitueix l'afirmació temporal anterior que la classe completa tenia el mateix blob en #870 i #1432.**

La candidata #1432 incorpora exactament el blob canònic de la dependència C23 `sif/src/Database/MigrationReadOnlyPdo.php` (`d9b20a665972abf0f0ba0b160d9c262ec3226887`) i utilitza `MigrationReadOnlyPdo::rows()` per al SHA del ledger i `::count()` per a tots els recomptes i `SELECT EXISTS`. **Nou blob de classe integrat** `0cfa371cbddd9b76a66a3215b01df2c5203a9cda` (owner #870 conserva `4940b1a2cb303bee4cba3ddddd9443bda546af8a`). Comparació directa del codi recuperat de GitHub: **els 15 predicats de bloqueig i les funcions de decisió segueixen idèntics byte a byte** a l'owner #870. No s'ha duplicat cap SQL migrador, ledger ni reimplementat el servei de lectura.

Les proves sintètiques de la integració s'han adaptat al lector canònic:
- `run-uc011-coverage-inspect-fake-pdo.php`: **36 casos definits**, inclou rebutjar `COUNT='00'`, preparació obligatòria i `fetchAll(PDO::FETCH_ASSOC)` del ledger. Blob `66f0c8e859eb3e716ca7938abc85f79d54172dee`.
- `run-uc011-coverage-silent-read-no-db.php`: el runner oficial C23 inclòs al candidat s'ha ampliat per reconèixer els tres `SELECT EXISTS` i la taula `factura_rectificacio`; verifica 17/19 lectures qualificades segons hi hagi claims. Blob `786a7dfe234b99f7dd7b41d85613b359fca224d1`.

**Limitació determinant:** els fitxers són de GitHub i se n'ha contrastat l'estructura/identitat, però no hi ha **PASS d'aquests runners nous ni MySQL8** amb els bytes actuals. El HEAD de la base #1410 ha avançat després de crear #1432; cal una revalidació/rebase efectiva contra C23 i registrar el resultat abans de moure-la de DRAFT. El nou helper ja és equivalent byte a byte al de la base; això no garanteix la resolució automàtica de conflictes ni aprova la migració. La classe de #870 continua el propietari funcional i **no adopta el helper C23 fora de la branca d'integració**.

Cap DDL/DML, importació, ledger, AEAT, FTP, merge o desplegament real. **NO-GO fins a proves i aprovació fiscal individual.**

## Estat vigent C26 — integració real de C24/C25/C26, sense GO fiscal

**Integració executable de codi, no desplegament:** la comparació actual C26→#1432 dona només set fitxers de preflight, recuperació, runners i dossier. El `HistoricalInvoiceLegacyCoveragePreflight` de #1432 conserva byte per byte els **15 predicats** i el mètode `readyForControlledImport()` de #870; reutilitza el mateix `MigrationReadOnlyPdo` de #1410 (blob `d9b20a665972abf0f0ba0b160d9c262ec3226887`). SQL canònic de claims `60f5281411f27442afe8833560b9d01886fac6db` no alterat. **7/7 invariants de fonts GitHub verificats**.

**Separació de components propietaris:** el contracte C26 del handoff històric fixa nou fonts propietàries de #870, **9/9 SHA coincidents en la branca owner**, però **vuit no formen part encara del candidat #1432**: runner de reconstrucció econòmica, serveis de reconstructor/preflight/parell de lots, dos diagnòstics SELECT, decisió de governança i fitxa funcional. Només `sif/src/autoload.php` és comú. Això és compatible amb el caràcter acotat de #1432, però **no es pot desplegar la UC-011 econòmica completa a partir d'aquesta PR sola**; cal promoció selectiva amb dependències, tests i autoritat propietària, no una còpia massiva de 180 fitxers.

**Proves reexecutades localment en PHP 8.4.24:** el repositori real de claims UC-011 (Git blob `dac5141b9deb7890f04706b1e02225edd2c6acb1`) supera **16/16 casos amb PDO simulat**; suites sintètiques Python/SQLite sumen **20/20 casos**, no equiparables a MySQL. Els logs amb hash estan registrats a l'evidència C26. **Segueixen no executats:** els runners complets fake PDO 49/50 sobre aquest checkout, la recuperació integrada no-DB, MySQL 8.0.40 aïllat, replay, postflight, dades fiscalment autoritzades i hosting. `pdo_mysql` no està disponible en l'entorn local utilitzat.

**Bloquejos materials:** 293 rectificatives R, 81 A no-SL, 49 assignacions sense atribució individual/prova externa, cinc diferències de dates, originals PDF i conciliació real; les 121 A-SL segueixen excloses. El C26 només prepara cinc CSV i manifest amb revisió; no invoca el propietari ni dona permís per migrar. **NO-GO fiscal i operatiu.** Cap BD, ledger, numeració, AEAT, SMTP, FTP o `main` modificats en aquesta composició.
