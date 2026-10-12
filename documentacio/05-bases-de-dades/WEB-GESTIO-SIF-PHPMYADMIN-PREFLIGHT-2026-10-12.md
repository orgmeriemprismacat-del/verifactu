# Checklist de separació WEB/GESTIO/SIF i preflight phpMyAdmin

Data: 12/10/2026 · PR #558 · #697 (WEB informativa) · issue #561 (UC-011).

**Estat:** codi/consultes SQL preparats, **sense accés a phpMyAdmin/FTP o a les BDs reals**. No s'aprova cap migració, importació o cutover. El `main` continua avançant mentre #558 és una branca antiga; **NO fusionar la #558 en bloc** sense reconcilia­ció selectiva dels consumidors i migracions actuals.

## Correccions verificables dins la branca

- El postflight `web/database/diagnostics/2026_10_11_web_domain_split_66_postflight_readonly.sql` ja usa `JSON_TABLE(<json>, '$[*]' COLUMNS(...))` en **les dues** consultes d'inventari. Abans faltava el path i podia fallar a phpMyAdmin.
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
