# Checklist de separació WEB/GESTIO/SIF i preflight phpMyAdmin

Data: 12/10/2026 · PR #558 · #697 (WEB informativa) · issue #561 (UC-011).

**Estat:** codi/consultes SQL preparats, **sense accés a phpMyAdmin/FTP o a les BDs reals**. No s'aprova cap migració, importació o cutover. El `main` continua avançant mentre #558 és una branca antiga; **NO fusionar la #558 en bloc** sense reconcilia­ció selectiva dels consumidors i migracions actuals.

## Correccions verificables dins la branca

- El postflight `web/database/diagnostics/2026_10_11_web_domain_split_66_postflight_readonly.sql` ja usa `JSON_TABLE(<json>, '$[*]' COLUMNS(...))` en **les tres** consultes d'inventari. Abans faltava el path i podia fallar a phpMyAdmin.
- El postflight `gestio/database/diagnostics/2026_10_11_gestio_dev_14_tables_pre_postflight_readonly.sql` inclou `estat` a la llista de 14 taules exigides. Una `legacy_facts_rels_snapshot` **opcional i identificada** no altera el recompte de 14 taules de negoci: després del staging poden ser 15 taules físiques.
- Nou informe ràpid `scripts/migration/2026_10_12_dev_pre_split_quick_preflight_readonly.sql`: esquema, motor/collation, 66 WEB, 14 GESTIO (+ staging opcional), SIF existent, nou pont i taules legacy prohibides a WEB. **Només SELECT sobre metadades**.

## Ordre manual segur via phpMyAdmin

1. Confirmar **entorn i nom de BD** abans de cada operació; usar un compte amb permisos de lectura. Fer backup fora d'aquest procediment.
2. Executar l'**informe ràpid** de la branca. Interpretar `COUNT_ONLY_MATCHES_REQUIRES_DETAILED_POSTFLIGHT` com *comptatge coherent*, no com GO.
3. A `web_dev`: verificar postflight detallat **66**; a `web_pre` usar el mateix només després de preparar PRE amb DDL validat; no substituir `web_pre` per `web_dev`.
4. A `gestio_dev`: verificar postflight detallat **14** de domini i, si ha estat aprovada, **1** taula `legacy_facts_rels_snapshot` aïllada. No copiar la `facts_rels` antiga directament a WEB.
5. A `sif_dev`: consultar esquema i ledger de migracions existents. **No importar el fitxer de bootstrap per BD buida** en un SIF ja inicialitzat. No deduir la presència de registres `HISTORICAL/NO_VERIFACTU` de la presència de les taules.
6. Consultar `DATABASE()`, `CURRENT_USER()`, permisos i columnes (no captures de PII); custodiar l'evidència i versions dels fitxers SQL.
7. En qualsevol error SQL, col·lació/índex absent, recompte diferent, taula inesperada, mismatch d'UUID o projecte SIF desfasat, **STOP**. No fer `DROP/ALTER/CREATE` improvisats.

## Principis fiscals i de dades que NO es poden trencar

- `web.fact_rels`: agrupador operatiu `FACTURA_RELACIONADA` + `SIF_UUID_FACTURA`, sense imports ni atribució exclusiva per inscripció.
- `sif.fact_rels`: procedència granular `SOURCE_TYPE/SOURCE_ID`; autorització individual de factura i cobrament s'ha de resoldre al SIF, no per un `JOIN` de grup.
- `gestio.factures` i `gestio.facts_rels` de producció: origen històric conservat; UC-011 només importar documents revisats com `HISTORICAL/NO_VERIFACTU`, sense reemetre ni encolar AEAT per l'ETL.
- `mailing` i baixes de subscripció continuen a la WEB, amb un sol escriptor mestre en el tall final.
- `estat` es queda a GESTIO; cal adaptar els PHP que actualment esperen `personal` i `estat` en una sola connexió.
- El PHP WEB nou de #697 usa `WEB_DB_NAME=web_dev` i `SIF_ENV=development` en DEV. Sense proves reals d'aquest DSN + dades + permisos, les pàgines segueixen desactivades.

## Gates pendents de GO

- Comparació completa #558 ↔ `main`, escriptures/lectures PHP i dependències acadèmiques, especialment factures, `mailing`, `estat` i IDPAG.
- Proves MySQL 8 reals dels 66/14 esquemes, tipus, constraints i índexs; cap objecte existent d'un altre tall ha de ser sobreescrit.
- Proves UC-011 amb fixtures sintètiques i després mostres fiscalment autoritzades. La còpia massiva de dades personals PROD→DEV no és una etapa automàtica.
- Integració WEB→PAY→SIF i tests del pont; evidències navegador i transferència FTPS separades de les consultes phpMyAdmin.
- Aprovació de la responsable per PRE/PROD després de comprovar rollback/restauració, absència de duplicats i reconciliació.

**Conclusió:** aquests SQL són instruments de diagnòstic, no migracions. #558 roman **DRAFT/NO-GO** i les bases de producció no es toquen.

## 12/10 — reconciliació dels diagnòstics i de l'ETL: integritat transaccional

La validació estàtica posterior va trobar **tres** consultes `JSON_TABLE` al postflight WEB; les dues reparacions anteriors havien deixat incomplet el `PATH '$'` en dos blocs. **Commit `5fac92b8`: reparades les tres expressions** `JSON_TABLE(json, '$[*]' COLUMNS(name VARCHAR(128) PATH '$'))`, preservant les tres llistes exactes de 66 taules.

L'ETL `scripts/migration/copy_web_production_to_development.php` depèn d'una instantània consistent `REPEATABLE READ` a origen i de `ROLLBACK` per cada taula de destí. Amb **MyISAM**, cap de les dues garanties queda assegurada. **Commit `cf962a43`: preflight bloquejant** per a cadascuna de les 80 taules d'origen i de destí, i per a la nova `web_dev.fact_rels`, quan `information_schema.TABLES.ENGINE` no és exactament InnoDB. Codis `SOURCE_ENGINE_NOT_TRANSACTIONAL`, `DESTINATION_ENGINE_NOT_TRANSACTIONAL` i `NEW_WEB_BRIDGE_ENGINE_NOT_TRANSACTIONAL`. Cap fila s'insereix si algun motor no és apte.

S'ha afegit `scripts/migration/tests/web_gestio_split_safety_test.cjs` i el workflow `.github/workflows/web-gestio-split-safety.yml` amb `php -l`, prova estàtica 66 WEB + 14 GESTIO, comprovació de les 3 `JSON_TABLE`, motor InnoDB i absència de mutadors al preflight. **La lògica de la prova estàtica s'ha executat amb les fonts Git actuals en un entorn JS aïllat i ha passat; encara no s'ha executat el workflow real ni MySQL, FTP, PHP CLI complet o cap còpia de dades.**

Aquesta protecció pot aturar un origen legacy amb taules MyISAM: **no relaxar el guard per desbloquejar la còpia**. Revisar un snapshot/transició transaccional autoritzat i reconciliar les dades abans de reprendre. #558 continua DRAFT/NO-GO.

### Garanties addicionals del procés de còpia (12/10)

El preflight `cf962a43` també s'ha ampliat amb dues correccions:

- **`b4c1ed62`** — `tableCopyShape()` confronta `COLUMN_NAME`, `COLUMN_TYPE`, `IS_NULLABLE`, `EXTRA` i `GENERATION_EXPRESSION` a les 80 taules abans de copiar. Una diferència en el tipus, precisió, obligatorietat o columna generada retorna `COLUMN_TYPE_OR_NULLABILITY_DRIFT`. No compara expressament charset/collation perquè el destí ha de passar a `utf8mb4`; això requereix postflight i proves de fidelitat de text específiques.
- **`4976a40f`** — les connexions de **destí DEV**, exclusivament a nivell de sessió, incorporen i revaliden `STRICT_ALL_TABLES` (evitar truncament silenciós) i `NO_AUTO_VALUE_ON_ZERO` (conservar un ID legacy explícit igual a zero). Si no es poden establir, `TARGET_SQL_MODE_UNSAFE` i STOP.

Les verificacions s'han incorporat al contracte estàtic de `scripts/migration/tests/web_gestio_split_safety_test.cjs`. Aquest contracte **ha passat en execució JavaScript aïllada contra el contingut actual de GitHub**. Continua faltant l'execució PHP 8.4 del script complet, la suite CI i les proves PDO/MySQL amb fixtures d'ID=0, precisió decimal, nulls, accents i fallada amb rollback. **No s'ha copiat cap fila.**
