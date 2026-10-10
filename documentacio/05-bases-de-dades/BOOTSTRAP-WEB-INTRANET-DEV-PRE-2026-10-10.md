# Bootstrap de les quatre BDs buides WEB/INTRANET — 10/10/2026

**Nova decisió de modelatge:** per a les quatre BDs buides es recomana utilitzar els [quatre SQL *greenfield* InnoDB/utf8mb4](ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md) en lloc dels bootstraps legacy MyISAM d'aquest document. Els quatre SQL documentats aquí es conserven **com a alternativa de reproducció exacta de l'esquema antic**, no com a opció predeterminada per al desenvolupament nou. No importar ambdues variants; no s'ha executat cap import real.


**Estat del projecte:** SQL de creació de l'estructura preparat i versionat; **no aplicat** als servidors. La responsable del projecte ha confirmat que `web_dev`, `web_pre`, `intra_dev` i `intra_pre` són actualment buides. No s'ha comprovat independentment la connexió/visibilitat/permisos al servidor.

## Orígens reals inspeccionats

| Origen productiu (nom físic) | Fitxer font facilitat 10/10/2026 | MySQL exportat | Taules | Motor | Dades exportades |
| --- | --- | --- | ---: | --- | --- |
| `gestio` (WEB) | `gestio (1).sql` | MySQL 8.0.40 | **80** | MyISAM, tots | **Cap** |
| `intranet_prisma` | `intranet_prisma (2).sql` | MySQL 8.0.40 | **14** | MyISAM, tots | **Cap** |

**Font de veritat física actual:** els dumps `CREATE TABLE` + `ALTER TABLE` de phpMyAdmin (índexs i auto_increment). S'han revisat els 94 `CREATE TABLE`, absència d'INSERT/DELETE/DROP, absència de vistes/triggers explícits i absència de `USE` cap a producció. No s'ha obtingut un `SHOW CREATE TABLE` d'una altra instància, ni el contingut de cap taula. Hashes dels exports originals:

- `gestio (1).sql`: SHA-256 `f336dcebe851b21bfffc910d17ab73077c7362f21786e7d126674ab072c13eae`.
- `intranet_prisma (2).sql`: SHA-256 `6aebb407e5fd5e9a991f14c35423ed7086ae0958e995e9e0fc03cc5bf21e7ecc`.

**Important:** alguns objectes tenen `latin1_spanish_ci`, d'altres `utf8mb4`; `gestio.factures.import` és `FLOAT(10,2)` històric, mentre que els nous imports fiscals del SIF han de ser decimals exactes. **No corregir aquests punts alterant silenciosament la baseline legacy.** Obrir canvis modernitzadors additius i validats més endavant.

## Fitxers d'importació destinats a BDs buides

| Fitxer executable | Destí MySQL fixat amb `USE` | Taules creades |
| --- | --- | ---: |
| [`web_dev_2026-10-10.sql`](../../web/database/bootstrap/web_dev_2026-10-10.sql) | `web_dev` | 80 |
| [`web_pre_2026-10-10.sql`](../../web/database/bootstrap/web_pre_2026-10-10.sql) | `web_pre` | 80 |
| [`intra_dev_2026-10-10.sql`](../../intranet/database/bootstrap/intra_dev_2026-10-10.sql) | `intra_dev` | 14 |
| [`intra_pre_2026-10-10.sql`](../../intranet/database/bootstrap/intra_pre_2026-10-10.sql) | `intra_pre` | 14 |

S'ha preservat **exactament** l'estructura del dump (inclosa configuració de sessió phpMyAdmin i charset). Només s'ha afegit un pròleg amb el destí `USE` explícit i s'ha anotat el nom físic origen. No s'han copiat registres de `gestio` ni de `intranet_prisma`; no hi ha `INSERT`, `DROP TABLE` ni `CREATE DATABASE`.

### Execució manual segura amb phpMyAdmin (sense SSH)

1. Comprovar per separat l'existència de cada BD i l'accés de l'usuari MySQL; executar [preflight SELECT-only](diagnostics/preflight-bootstrap-web-intranet-2026-10-10.sql) i guardar el resultat. **STOP** si el destí no existeix, conté taules, o no és visible. El fet que un compte no la vegi no demostra absència.
2. Seleccionar `web_dev` a phpMyAdmin, revisar que el nom escrit a la primera línia `USE` del fitxer és `web_dev`, i importar `web_dev_2026-10-10.sql`. Repetir amb `intra_dev` i després PRE amb `web_pre`/`intra_pre`.
3. El script NO té `IF NOT EXISTS` als `CREATE TABLE`: si hi ha una taula preexistent o el procés s'interromp, es deté amb error; **NO** tornar a importar automàticament. MySQL DDL fa commits implícits i l'ús de `START TRANSACTION` del dump no garanteix un rollback total.
4. Repetir preflight i conservar: llista de taules (WEB 80, INTRANET 14), motor, `SHOW CREATE TABLE` de les taules centrals, comptatge de files (=0), índexs i integritat de claus primàries.
5. **No** importar aquests fitxers a `gestio`, `intranet_prisma` ni `factures`. No tractar aquests imports com a migracions del motor `sif_schema_migration` (només per PAY/SIF).
6. Guardar evidència de l'hora, entorn, SQL/commit executat, incidències i validació; sense contrasenyes, alumnes, NIFs ni dades personals.

## Què s'ha preparat i què falta per tenir entorns funcionals?

**Fet:** SQL complet de creació de les 94 taules per parella d'entorns; no hi ha taules noves inventades ni intercanvis de propietat de dades entre sistemes.

**Pendent separat**:

- *Seeds de referència:* `gestio` necessita cursos/edicions, preus, descomptes, packs, paràmetres i altres valors no personals; `intranet_prisma` necessita rols, apartats, funcionalitats, paràmetres i usuaris de prova. Els dumps no contenen cap valor, per tant **no es poden inventar els codis/relacions reals**. Cal dissenyar fixtures sintètiques o un extracte mínim revisat i anonimitzat, no importar dades de producció sense anàlisi.
- *Adaptadors WEB/INTRANET → SIF:* inventariar els llocs de codi de `codi-drive` i els bridges reals, i crear **migracions noves només on ho exigeixi el contracte**. Les 94 taules legacy no signifiquen que hi hagi totes les taules del SIF a WEB/INTRANET.
- *Modernització:* MyISAM (sense FK/transaccions InnoDB), múltiples charsets i camps legacy de moneda flotant. Tractar això en un pla per etapes, mantenint compatibilitat d'escriptura i lectura.
- *Proves:* validació del DDL en MySQL 8 aïllat i E2E DEV/PRE. Els fitxers estan **verificats estàticament**, però no s'han executat ara sobre MySQL.
- *Topologia:* `sif_dev`, `sif_test`, `sif_pre`, `factures` són esquemes **separats** i utilitzen el seu motor de migracions; aquest lot no els modifica.

## Relacions de negoci que cal conservar explícitament

Els dumps són MyISAM i les referències són lògiques, no FKs enforced. A WEB hi ha `inscripcions.IDPAG`, `inscripcions.FACTURA_RELACIONADA`, `facts_rels.FACTURA_RELACIONADA`, `factures.factura_relacionada`; no són ni equivalents directes als UUID fiscals del SIF ni autoritzen una conversió de claus sense mapa verificat. `gestio.factures` (taula històrica) **no és** `factures` (BD PAY productiva). A INTRANET, `motiu_canvi.ID_INSC` enllaça funcionalment amb inscripcions WEB i no s'ha d'assumir una FK MySQL entre esquemes.

**No-GO de producció** fins a contrastar codi PHP real, valorar dades inicials i documentar el desplegament amb evidències. Cap script s'ha executat a producció ni als entorns buits.
