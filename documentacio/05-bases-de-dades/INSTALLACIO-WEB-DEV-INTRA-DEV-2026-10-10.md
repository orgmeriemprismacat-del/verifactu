# Instal·lació immediata de les BDs DEV — WEB i INTRANET

**VERSIÓ ACTUAL 11/10/2026:** per a una instal·lació **encara buida**, la INTRANET nova té **15 taules** i ja inclou `intra_apartat_permission`, els índexs i els camps nous de `motiu_canvi`; no s'importen `model_calendaris`, `apartats_` ni `calendari_moduls`. Si ja hi ha taules de l'import anterior, aquest NO és un bootstrap repetible: consultar el [preflight i diagnòstic actual](AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md) i no fer DROP.


**Important per a una instal·lació ja iniciada:** si s'ha importat la versió anterior de 15 taules, NO tornar a importar cap greenfield. Acabar el bootstrap antic, executar el [gate de millores](../../intranet/database/diagnostics/2026_10_10_intra_dev_index_permission_preflight_readonly.sql) i només aleshores la [migració additiva DEV](../../intranet/database/migrations/2026_10_10_000001_add_apartat_permissions_and_query_indexes_dev.sql), que crearà la taula `intra_apartat_permission` i 10 índexs (pot quedar en 16 taules si inclou l'obsoleta `model_calendaris`). [Informe funcional](AUDITORIA-INTRA-DEV-MOTIU-PERMISOS-INDEXOS-2026-10-10.md).


**ATENCIÓ: ESQUEMA CORREGIT DESPRÉS DE L'ERROR #1253.** No importis el paquet anterior: les taules Web usen `COLLATE=utf8mb4_unicode_ci` i s'han exclòs `calendari_moduls` (WEB) i `apartats_` + `calendari_moduls` (INTRA). Si un import anterior ja havia creat taules, **aturar-se i executar el preflight**; no repetir la importació ni fer DROP sense confirmar que és una base DEV descartable i sense dades. A la versió corregida esperem **81 taules Web** i **15 Intranet**.


**Estat:** llest per a **execució manual a phpMyAdmin**. Encara NO s'han creat taules en un servidor real des d'aquest projecte. La responsable ha confirmat que `web_dev` i `intra_dev` són actualment buides. NO es pot assegurar aquesta buidor des de GitHub; la comprova el preflight.

**Objectiu:** construir només les BDs **DEV** a partir dels esquemes greenfield versionats, i deixar PRE/PROD sense canvis.

## 0. Inventari i destinacions fixes

| Sistema | BD de destí | Taules previstes | Esquema executable | Proves abans/després |
| --- | --- | ---: | --- | --- |
| WEB | `web_dev` | **81 InnoDB** | [web_dev greenfield](../../web/database/schema-next/web_dev_greenfield_2026-10-10.sql) | [preflight](diagnostics/web_dev_preflight_before_import_2026-10-10.sql) · [postflight](diagnostics/web_dev_postflight_after_import_2026-10-10.sql) |
| INTRANET | `intra_dev` | **15 InnoDB** | [intra_dev greenfield](../../intranet/database/schema-next/intra_dev_greenfield_2026-10-10.sql) | [preflight](diagnostics/intra_dev_preflight_before_import_2026-10-10.sql) · [postflight](diagnostics/intra_dev_postflight_after_import_2026-10-10.sql) |

**NO fer servir** `web/database/bootstrap/` o `intranet/database/bootstrap/`: són còpies *legacy MyISAM*. NO executar en aquesta fase SQL a `gestio`, `intranet_prisma`, `web_pre`, `intra_pre`, `factures`, `sif_dev` ni cap DB de PAY/SIF.

## Correcció de l'error #1253 i instal·lacions parcials

La causa era una errada als SQL greenfield: el convertidor havia substituït el `CHARSET=latin1` per `CHARSET=utf8mb4` però havia deixat **`COLLATE=latin1_spanish_ci`** a nivell de taula. Les quatre versions DEV/PRE s'han corregit i s'han retirat `calendari_moduls` de WEB, i `apartats_` i `calendari_moduls` d'INTRA. **L'anterior ZIP és invàlid**.

**Si la importació anterior ha fallat:** seleccionar el nom correcte a phpMyAdmin i executar només la inspecció de l'estat físic:

- [Inspecció read-only de WEB DEV](diagnostics/web_dev_partial_import_inspect_2026-10-10.sql).
- [Inspecció read-only d'INTRANET DEV](diagnostics/intra_dev_partial_import_inspect_2026-10-10.sql).

Si torna `EMPTY_CAN_IMPORT_CORRECTED_SQL`, es pot aplicar **el SQL corregit** d'aquesta guia. Si torna `STOP_EXISTING_TABLES_REVIEW_BEFORE_REIMPORT`, **no repetir el script**: guardar la llista de taules existents i l'error original. Les importacions MySQL fan commits implícits, de manera que INTRA podria haver creat `apartats` i `apartats_` abans de fallar a `calendari_moduls`. **No esborreu ni renombreu taules automàticament**; la recuperació es decidirà amb la llista i, si existeixen taules, amb el seu recompte real de registres. Ni `gestio` ni `intranet_prisma` no són una alternativa al destí DEV.

El guard de regressió està disponible a [`scripts/check-greenfield-web-intra-sql.py`](../../scripts/check-greenfield-web-intra-sql.py). Comprova totes les formes de `COLLATE`, inclosa `COLLATE=...`, i les absències de les taules obsoletes. Aquesta verificació és estàtica: no prova l'execució de MySQL 8.

## 1. Execució pas a pas, amb phpMyAdmin

No cal SSH ni credencials compartides en un xat: el compte del panell ha de tenir permisos per crear taules i índexs i, per a INTRANET, referències FK. Les BDs es poden trobar a dos hosts MySQL diferents.

1. **WEB DEV**: obrir phpMyAdmin del host corresponent. Comprovar que existeix exactament `web_dev`. Si no existeix, crear-la des del panell amb `utf8mb4` / `utf8mb4_unicode_ci` (si tens autorització); **no** seleccionar `gestio` en substitució.
2. Seleccionar `web_dev` i executar a la pestanya SQL el [preflight WEB](diagnostics/web_dev_preflight_before_import_2026-10-10.sql). El resultat ha de ser **`READY_IF_USER_HAS_DDL_PRIVILEGES`** i indicar **0 taules/vistes**; si és STOP, **no continuar**.
3. Descarregar el contingut **Raw** de [`web_dev_greenfield_2026-10-10.sql`](../../web/database/schema-next/web_dev_greenfield_2026-10-10.sql) de la branca `main`. Seleccionar `web_dev` a phpMyAdmin → **Importar** → seleccionar el fitxer **sense editar** → executar.
4. Confirmar que no hi ha errors. Executar [postflight WEB](diagnostics/web_dev_postflight_after_import_2026-10-10.sql); ha de mostrar **81 taules**, **81 InnoDB**, col·lacions per defecte **utf8mb4**, cap taula absent/extra; examinar índexs dels dos bridges i `factures.import DECIMAL(12,2)`. Desar resultat.
5. **INTRANET DEV**: obrir phpMyAdmin del seu host i seleccionar `intra_dev`. Executar [preflight INTRA](diagnostics/intra_dev_preflight_before_import_2026-10-10.sql) i continuar només amb resultat READY i **0 taules/vistes**.
6. Importar [`intra_dev_greenfield_2026-10-10.sql`](../../intranet/database/schema-next/intra_dev_greenfield_2026-10-10.sql), exclusivament a `intra_dev`. Executar [postflight INTRA](diagnostics/intra_dev_postflight_after_import_2026-10-10.sql). Esperem **15 taules**, **15 InnoDB**, `utf8mb4`, **7 FK** a les 4 taules normalitzades, **3 CHECK** explícits i 6 columnes noves a `motiu_canvi` en una instal·lació nova.
7. Guardar una evidència breu per cada BD: data/hora, nom del host **sense credencials**, BD, Git commit/SQL importat, captures de preflight/postflight, incidències i estat PASS/BLOCKED. La creació d'estructura no acredita encara l'execució del PHP existent.

## 2. Què fer si l'importació falla

**Aturar-se al primer error.** MySQL confirma implícitament les instruccions DDL, encara que el dump tingui `START TRANSACTION`: és possible que una part de les taules ja s'hagi creat. **No repetir tot el SQL** i **no fer `DROP DATABASE` ni `TRUNCATE` de manera automàtica**. Guardar error literal MySQL, nom de BD, línia/statement i l'inventari read-only de la instal·lació parcial. Analitzar una recuperació específica en una BD DEV i només després d'haver comprovat el destí. En cas de limitació d'hosting (creació de FK, longitud d'índex, charset), solucionar primer el contracte; no desactivar `FOREIGN_KEY_CHECKS` per ocultar errors.

## 3. Proves següents, després de crear les estructures

L'esquema nou introdueix:
- `web_sif_integration_outbox`, `web_sif_resource_link` (WEB); les dades fiscals i de cobraments continuen propietat de PAY/SIF.
- `intra_user_role`, `intra_role_permission`, `intra_sif_action_journal` (INTRANET); no substituir el sistema de permisos històric sense validar.
- `InnoDB`, `utf8mb4`, `DECIMAL(12,2)` i camps de telèfon de text; cal verificar escriptures/consultes PHP i JS abans de donar un cas d'ús per provat.

Com que els dumps de producció són **només estructura**, aquestes BDs DEV no disposaran automàticament de catàlegs, rols, cursos, preus, alumnes ni credencials de test. El pas següent és generar fixtures **sintètiques** sense copiar alumnes ni usuaris reals, adaptar els readers/writers del codi i executar els UC principals contra `sif_dev` en entorn completament aïllat de producció.

## 4. PRE i futura PROD

**Encara no tocar `web_pre` ni `intra_pre`.** Després de validar els UC a DEV, s'importarà a PRE la versió nova estabilitzada i es faran proves E2E. Quan `web_pre` estigui **confirmada físicament**, es promocionarà **només la seva estructura** cap a la futura BD productiva `web` encara buida, amb DDL dedicat, i **després** s'importaran de `gestio` les dades productives necessàries en un procés diferent. Consultar [runbook](TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).

## 5. Limitació d'accés i estat

Els SQL es troben a `main` i els controls s'han inspeccionat estàticament. **No disposem de sessió MySQL/phpMyAdmin per executar-los en nom de la responsable**, ni d'un resultat de postflight emès pel servidor. La instal·lació no és PASS fins que la responsable executi els fitxers i retorni un resultat verificable.
