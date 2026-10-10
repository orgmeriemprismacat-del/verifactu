# Nova BD WEB productiva `web` — decisió i ordre segur de transició

**Data:** 10/10/2026. **Estat:** planificat, sense crear ni modificar BDs al hosting. Aquesta fitxa actualitza el nom provisional `gestio_next`: **la futura BD productiva WEB es dirà `web`**.

## 1. Matriu de BDs i autoritat

| Base | Estat/propietat | Destí de les dades |
| --- | --- | --- |
| `gestio` | WEB **PROD actual**; legacy | Manté les dades reals fins a cutover autoritzat; després conservar històric i reconciliar |
| `web_dev` | WEB DEV; comunicada buida, SQL greenfield preparat | Fixtures sintètics i proves de programació |
| `web_pre` | WEB PRE; comunicada buida, SQL greenfield preparat | Candidat d'esquema/codi validat; no s'hi pressuposen dades reals |
| **`web`** | **WEB PROD futura**; encara **no creada** | Rebrà el model validat i només les dades de negoci de `gestio` necessàries per al funcionament |
| `factures` | PAY/SIF PROD actual | Única autoritat fiscal / cobraments; mai copiar-la a WEB |
| `intranet_prisma` | INTRANET PROD actual | Sense canvis; futura evolució separada |

No confondre **BD `web`** amb l'aplicació web ni amb **taula `gestio.factures`**. La configuració productiva de PAY/SIF **no** canvia: `factures`.

## 2. Decisió comunicada

**Aclariment explícit de la responsable (10/10/2026):** la còpia serà **l'estructura validada de `web_pre` → la nova BD `web`, només DDL**, **sense copiar dades de preproducció**. El trasllat de les dades productives necessàries de `gestio` cap a `web` és **un procés independent i posterior a la inicialització de l'esquema**. `web` encara no està creada i no s'ha validat físicament `web_pre` al servidor. Aquesta decisió substitueix qualsevol ambigüitat anterior sobre l'origen/destí de la còpia.

## 3. Ordre de treball segur

1. **DEV:** crear `web_dev` a partir del [greenfield](../../web/database/schema-next/web_dev_greenfield_2026-10-10.sql) amb preflight BD buida, validar import MySQL 8, codi PHP/JS, índexs, charset, diners decimals i integració PAY-DEV.
2. **PRE:** validar `web_pre` amb el [greenfield](../../web/database/schema-next/web_pre_greenfield_2026-10-10.sql) i fixtures; comprovar incidències de dades/relacions i proves de recuperació.
3. **Promoció d'estructura PRE → PROD:** **després de validar físicament `web_pre`**, obtenir-ne una instantània d'estructura-only (taules, índexs, auto_increment, FK, CHECK, vistes, triggers i altres objectes que efectivament existeixin). Versionar-ne el DDL i comparar-lo amb el manifest aprovat. Quan la responsable creï `web` **buida**, preparar l'script d'importació adaptat explícitament a `web` i validar destí, DSN, permisos, col·lacions i incompatibilitats. No executar el fitxer de `web_pre` directament, perquè té `USE web_pre`.
4. **Traspàs de dades:** identificar taula a taula de `gestio` quins registres continuen vigents. Importar amb ETL idempotent, convertir `latin1` a `utf8mb4`, convertir `FLOAT` a `DECIMAL` amb evidència, conservar mapes d'IDs i relacions. No importar credencials ni secrets a entorns de prova.
5. **Conciliació:** comparar claus primàries, comptatges i sumes rellevants, inscripcions/packs, cobraments legacy, factures i relacions històriques contra PAY/SIF; verificar per cada pagament la traçabilitat monetària sense inventar equivalències d'IDPAG o ID de factura.
6. **Cutover:** aprovar GO/NO-GO amb backup/restauració provats, aturar/controlar escriptures a `gestio`, capturar deltes, canviar l'única connexió WEB PROD a `web` de manera controlada i vigilar els callbacks i reintents. No fer escriptures simultànies descoordinades a les dues BDs.
7. **Proves de la promoció d'estructura:** contrastar en `information_schema` el recompte de taules, columnes i tipus, charset/collation, índexs, FK, CHECK, vistes i triggers de `web_pre` versus `web` **amb els objectes esperats pel contracte aprovat**. Les dades reals del pas 4 no provenen de `web_pre`. Si `web` ja conté dades quan es decideix importar el DDL, **aturar-se** i utilitzar migracions additives amb preflight, mai una restauració global.

## 4. Contracte de promoció PRE → PROD

Es promou a producció **l'esquema efectivament validat de `web_pre`**, **sense registres de prova**; codi i configuració d'entorn es promouen per processos propis. Exportar amb phpMyAdmin **només estructura**, revisar els objectes reals, registrar-ne el checksum i versionar un fitxer específic amb `USE \`web\`;` (no fer `sed` manual no auditat al phpMyAdmin). Importar-lo únicament a una **BD `web` creada i buida**. Els secrets, usuaris MySQL, dominis, SMTP, passarel·la i mode AEAT són **propis de cada entorn**.

**No hi ha una còpia de dades PRE → PROD** en el procediment acordat: és exclusivament la promoció del DDL confirmat. No executar el dump de preproducció amb `INSERT`, `REPLACE`, `DROP` ni dades de prova; un restore global sobre `web` poblada és **NO-GO**. Si `web_pre` conté dades de prova, exportar exclusivament l'estructura (mai els registres).

## 5. Lliurables pendents i proves

- El nom de la BD `web` és una **decisió de disseny**, no una BD creada o accessible.
- Import MySQL real de `web_dev` i `web_pre` i prova dels nous `CHECK`/FK.
- Auditoria de totes les consultes i escriptures del codi PHP/JS abans de modificar les connexions productives.
- Inventari de **quines dades** són necessàries; els exports del 10/10/2026 són **només estructura**, de manera que encara no es pot elaborar un ETL fiable per files.
- Escriptura de migracions i scripts executables específics de `web` quan s'hagi estabilitzat la versió de PRE; no executar-los abans.
- **Ja concretat:** origen `web_pre`, destí `web`, contingut **només estructura**. Pendent acreditar que `web_pre` ha superat proves i obtenir-ne el DDL final real.
- Proves de seguretat, restauració, reconcil·lació monetària, retencions i permisos.

**Norma:** `web_pre` → `web` significa **només estructura confirmada**, amb promoció abans de transferir registres reals des de `gestio`. Cap canvi sobre `gestio` o `factures`, cap BD `web` creada automàticament i cap migració o còpia de dades sense pas explícit i evidència d'execució.
